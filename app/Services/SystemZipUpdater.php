<?php

namespace App\Services;

use App\Support\Cron\BackgroundArtisan;
use App\Support\DeploymentMode;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

class SystemZipUpdater
{
    private const MAX_FILES = 25000;
    private const MAX_UNCOMPRESSED_BYTES = 512 * 1024 * 1024;
    private const MAX_UPLOAD_KB = 512000; // 500 MB browser-side guard.

    /** Runtime/user data that an update package must never overwrite. */
    private const PROTECTED_EXACT = [
        '.env',
        '.env.backup',
        'database/database.sqlite',
        'storage/installed',
        'storage/installed.lock',
        'storage/framework/install-finished.flag',
        'storage/app/private/installer-token',
        'SECURITY_REVIEW.md',
    ];

    private const PROTECTED_PREFIXES = [
        '.git/',
        '.github/',
        'node_modules/',
        'storage/',
        'public/storage/',
        'bootstrap/cache/',
        'public/update-progress/',
        'update-progress/',
    ];

    /** Ordered 14-step execution pipeline for Control 34 live tracker. */
    public const PROGRESS_STEPS = [
        'lock' => 'Acquiring exclusive install lock',
        'inspect' => 'Inspecting ZIP package & manifest',
        'code_backup' => 'Creating pre-update code snapshot',
        'db_backup' => 'Creating automated database snapshot',
        'extract' => 'Extracting update archive safely',
        'maintenance' => 'Enabling maintenance mode',
        'copy' => 'Copying verified application files',
        'permissions' => 'Checking runtime directory permissions',
        'autoload' => 'Refreshing autoloader & optimization',
        'bootstrap_check' => 'Verifying booted PHP runtime',
        'migrate' => 'Running database migrations',
        'caches' => 'Rebuilding production caches',
        'finalize' => 'Disabling maintenance mode & cleaning temp',
        'done' => 'Recording update audit & completion',
    ];

    /** @var resource|null */
    private $lockHandle = null;
    private ?string $activeLockPath = null;

    public function updatesDirectory(): string
    {
        $dir = storage_path('app/updates');
        File::ensureDirectoryExists($dir);
        File::ensureDirectoryExists($dir . '/packages');
        File::ensureDirectoryExists($dir . '/backups');
        File::ensureDirectoryExists($dir . '/db-backups');
        File::ensureDirectoryExists($dir . '/logs');
        File::ensureDirectoryExists($dir . '/runs');
        File::ensureDirectoryExists($dir . '/tmp');

        return $dir;
    }

    public function maxUploadKilobytes(): int
    {
        return self::MAX_UPLOAD_KB;
    }

    public function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return (int) match ($unit) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    public function humanBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return 'unlimited/unknown';
        }

        foreach (['GB' => 1024 * 1024 * 1024, 'MB' => 1024 * 1024, 'KB' => 1024] as $unit => $size) {
            if ($bytes >= $size) {
                return number_format($bytes / $size, $unit === 'KB' ? 0 : 2) . ' ' . $unit;
            }
        }

        return $bytes . ' B';
    }

    public function modeCDisabled(): bool
    {
        return DeploymentMode::isModeC();
    }

    /** @return array<string, mixed> */
    public function diagnostics(): array
    {
        $uploadBytes = $this->iniBytes((string) ini_get('upload_max_filesize'));
        $postBytes = $this->iniBytes((string) ini_get('post_max_size'));
        $memoryBytes = $this->iniBytes((string) ini_get('memory_limit'));
        $browserBytes = self::MAX_UPLOAD_KB * 1024;
        $effectiveBytes = min(array_filter([$uploadBytes, $postBytes, $browserBytes], fn (int $v) => $v > 0)) ?: $browserBytes;
        $tmpDir = ini_get('upload_tmp_dir') ?: sys_get_temp_dir();
        $tmpWritable = is_string($tmpDir) && $tmpDir !== '' && is_writable($tmpDir);
        $freeSpace = @disk_free_space(base_path());
        $freeBytes = is_numeric($freeSpace) ? (int) $freeSpace : 0;
        $disabled = strtolower((string) ini_get('disable_functions'));
        $procOpenAvailable = function_exists('proc_open') && ! str_contains($disabled, 'proc_open');
        $cliPhp = app(BackgroundArtisan::class)->resolvePhpBinary();

        return [
            'zip' => class_exists(ZipArchive::class),
            'base_writable' => is_writable(base_path()),
            'storage_writable' => is_writable(storage_path()),
            'tmp_writable' => $tmpWritable,
            'upload_tmp_dir' => $tmpDir ?: 'system default',
            'upload_max_filesize' => ini_get('upload_max_filesize') ?: 'unknown',
            'post_max_size' => ini_get('post_max_size') ?: 'unknown',
            'memory_limit' => ini_get('memory_limit') ?: 'unknown',
            'max_execution_time' => ini_get('max_execution_time') ?: '0',
            'max_input_time' => ini_get('max_input_time') ?: 'unknown',
            'effective_upload_bytes' => $effectiveBytes,
            'effective_upload_human' => $this->humanBytes($effectiveBytes),
            'max_browser_upload_kb' => self::MAX_UPLOAD_KB,
            'composer' => $this->composerAvailable(),
            'free_space_bytes' => $freeBytes,
            'free_space_human' => $freeBytes > 0 ? $this->humanBytes($freeBytes) : 'unknown',
            'proc_open_available' => $procOpenAvailable,
            'cli_php_available' => $cliPhp !== null,
            'cli_php_binary' => $cliPhp,
            'lock_active' => $this->isLockActive(),
            'mode_c_disabled' => $this->modeCDisabled(),
            'deployment_mode' => DeploymentMode::label(),
            'warnings' => $this->diagnosticWarnings($uploadBytes, $postBytes, $memoryBytes, $tmpWritable, $freeBytes, $procOpenAvailable, $cliPhp),
        ];
    }

    /** @return array<int, string> */
    private function diagnosticWarnings(
        int $uploadBytes,
        int $postBytes,
        int $memoryBytes,
        bool $tmpWritable,
        int $freeBytes = 0,
        bool $procOpenAvailable = true,
        ?string $cliPhp = null
    ): array {
        $warnings = [];

        if ($uploadBytes > 0 && $postBytes > 0 && $postBytes < $uploadBytes) {
            $warnings[] = 'post_max_size is smaller than upload_max_filesize, so PHP may reject larger ZIPs before Laravel can read them.';
        }
        if ($memoryBytes > 0 && $memoryBytes < 128 * 1024 * 1024) {
            $warnings[] = 'memory_limit is below 128M. ZIP inspection and backup creation can fail on larger updates.';
        }
        if ((int) ini_get('max_execution_time') > 0 && (int) ini_get('max_execution_time') < 120) {
            $warnings[] = 'max_execution_time is low. Large updates may stop midway; 180 seconds or more is safer.';
        }
        if (! $tmpWritable) {
            $warnings[] = 'PHP upload_tmp_dir is not writable. File uploads may fail before reaching the updater.';
        }
        if ($freeBytes > 0 && $freeBytes < 250 * 1024 * 1024) {
            $warnings[] = 'Low disk free space (' . $this->humanBytes($freeBytes) . '). Ensure at least 250 MB free for code & database snapshots before updating.';
        }
        if (! $procOpenAvailable || $cliPhp === null) {
            $warnings[] = 'Detached CLI execution is restricted (proc_open/CLI PHP missing). Browser updates will fall back or require SSH execution.';
        }

        return $warnings;
    }

    public function storeUploadedPackage(UploadedFile $file): string
    {
        if ($this->modeCDisabled()) {
            throw new RuntimeException('In-app ZIP updates are disabled in Mode C (Separate public_html) because both the private app directory and public_html shim/assets must be published as a matched pair.');
        }

        $this->assertZipAvailable();
        $this->updatesDirectory();

        if (! $file->isValid()) {
            throw new RuntimeException('Upload failed before Laravel received the file. Check upload_max_filesize, post_max_size, temporary upload-folder permissions, and web server request-size limits.');
        }

        $originalName = (string) $file->getClientOriginalName();
        if (! str_ends_with(strtolower($originalName), '.zip')) {
            throw new RuntimeException('Only .zip update packages are supported. Export the update as a ZIP and try again.');
        }

        $baseName = pathinfo($originalName, PATHINFO_FILENAME) ?: 'omnibalance-update';
        $safeName = Str::slug($baseName) ?: 'omnibalance-update';
        $fileName = 'update-' . now()->format('Ymd_His') . '-' . Str::lower(Str::random(6)) . '-' . $safeName . '.zip';
        $targetDir = $this->updatesDirectory() . '/packages';
        File::ensureDirectoryExists($targetDir);

        $moved = $file->move($targetDir, $fileName);
        $path = $moved->getPathname();
        @chmod($path, 0640);

        try {
            $this->inspectPackage($path);
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }

        return 'updates/packages/' . $fileName;
    }

    /** @return array<int, array{name:string,path:string,size:int,modified:int}> */
    public function uploadedPackages(): array
    {
        $this->updatesDirectory();
        $files = [];

        foreach (File::glob($this->updatesDirectory() . '/packages/*.zip') ?: [] as $path) {
            $files[] = [
                'name' => basename($path),
                'path' => 'updates/packages/' . basename($path),
                'size' => (int) filesize($path),
                'modified' => (int) filemtime($path),
            ];
        }

        foreach (File::glob(storage_path('app/private/system-updates/*/package.zip')) ?: [] as $path) {
            $files[] = [
                'name' => basename(dirname($path)) . '-legacy-package.zip',
                'path' => $path,
                'size' => (int) filesize($path),
                'modified' => (int) filemtime($path),
            ];
        }

        usort($files, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return $files;
    }

    /** @return array{name:string,path:string,size:int,modified:int}|null */
    public function latestUploadedPackage(): ?array
    {
        return $this->uploadedPackages()[0] ?? null;
    }

    public function storedPackageExists(string $storedPath): bool
    {
        return is_file($this->absolutePathForStoredPackage($storedPath));
    }

    public function deleteStoredPackage(string $storedPath): ?string
    {
        $path = $this->absolutePathForStoredPackage($storedPath);
        if (! is_file($path)) {
            return null;
        }

        $real = realpath($path);
        if ($real === false || ! str_ends_with(strtolower($real), '.zip')) {
            throw new RuntimeException('Only stored ZIP update packages can be deleted from this screen.');
        }

        $allowedDirectories = array_filter([
            realpath($this->updatesDirectory() . '/packages'),
        ]);

        $allowed = false;
        foreach ($allowedDirectories as $directory) {
            if (str_starts_with($real, rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
                $allowed = true;
                break;
            }
        }

        if (! $allowed) {
            throw new RuntimeException('Refused to delete a file outside the updater packages directory.');
        }

        File::delete($real);

        return basename($real);
    }

    /** @return array<string, mixed> */
    public function inspectStoredPackage(string $storedPath): array
    {
        return $this->inspectPackage($this->absolutePathForStoredPackage($storedPath));
    }

    /** @return array<string, mixed> */
    public function inspectPackage(string $zipPath): array
    {
        $this->assertZipAvailable();
        $zipPath = $this->realPackagePath($zipPath);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Could not open the ZIP file. Please upload a valid .zip update package.');
        }

        $entries = [];
        $fileCount = 0;
        $directoryCount = 0;
        $totalSize = 0;
        $protected = [];
        $dangerous = [];
        $roots = [''];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $rawName = (string) ($stat['name'] ?? '');
            if ($rawName === '') {
                continue;
            }

            $name = $this->normalizeZipPath($rawName);
            if ($this->isDangerousZipPath($name)) {
                $dangerous[] = $rawName;
                continue;
            }

            if (str_starts_with($name, '__MACOSX/') || str_ends_with($name, '/.DS_Store') || $name === '.DS_Store') {
                continue;
            }

            $isDir = str_ends_with($name, '/');
            $size = (int) ($stat['size'] ?? 0);

            $trimmed = trim($name, '/');
            if ($trimmed !== '') {
                $first = Str::before($trimmed, '/');
                if ($first !== '' && ! in_array($first . '/', $roots, true)) {
                    $roots[] = $first . '/';
                }
            }

            if ($isDir) {
                $directoryCount++;
            } else {
                $fileCount++;
                $totalSize += $size;
            }

            $entries[] = [
                'name' => $name,
                'is_dir' => $isDir,
                'size' => $size,
            ];
        }

        $zip->close();

        if ($dangerous !== []) {
            throw new RuntimeException('The ZIP contains unsafe absolute/traversal paths. Remove those entries before uploading.');
        }
        if ($fileCount < 1) {
            throw new RuntimeException('The ZIP package is empty.');
        }
        if ($fileCount > self::MAX_FILES) {
            throw new RuntimeException('The ZIP package contains too many files for a safe browser update.');
        }
        if ($totalSize > self::MAX_UNCOMPRESSED_BYTES) {
            throw new RuntimeException('The ZIP package is too large after extraction. Use SSH/manual deployment for very large releases.');
        }

        $root = $this->detectProjectRoot($entries, $roots);
        $relativeFiles = [];

        foreach ($entries as $entry) {
            $relative = $this->stripRoot($entry['name'], $root);
            if ($relative === '' || $entry['is_dir']) {
                continue;
            }
            $relativeFiles[] = $relative;
            if ($this->isProtectedPath($relative)) {
                $protected[] = $relative;
            }
        }

        if (! $this->looksLikeLaravelUpdate($relativeFiles)) {
            throw new RuntimeException('This does not look like an Omni Balance/Laravel update package. Expected Laravel project files such as artisan, composer.json, routes/web.php, app/, resources/, config/, database/migrations/, or public/build/.');
        }

        $warnings = [];
        if (! in_array('public/build/manifest.json', $relativeFiles, true) && ! in_array('build/manifest.json', $relativeFiles, true)) {
            $warnings[] = 'No frontend build manifest found. This is fine for a backend-only patch, but full production ZIPs should include built assets.';
        }
        if (! in_array('vendor/autoload.php', $relativeFiles, true)) {
            $warnings[] = 'No vendor/autoload.php found. This is okay for a small patch, but full shared-hosting packages should include vendor/ when dependencies changed.';
        }
        if ($protected !== []) {
            $warnings[] = 'Protected live files/folders will be skipped automatically: ' . implode(', ', array_slice(array_values(array_unique($protected)), 0, 12)) . (count($protected) > 12 ? '…' : '');
        }

        return [
            'path' => $zipPath,
            'filename' => basename($zipPath),
            'root' => $root,
            'files' => $fileCount,
            'directories' => $directoryCount,
            'size' => $totalSize,
            'protected_count' => count(array_unique($protected)),
            'warnings' => $warnings,
            'ready' => true,
        ];
    }

    /** Backward-compatible one-step install API used by older settings pages. */
    public function install(UploadedFile $zipFile, bool $createBackup = true, bool $runMigrations = true): array
    {
        $storedPath = $this->storeUploadedPackage($zipFile);
        $result = $this->applyStoredPackage($storedPath, [
            'backup_first' => $createBackup,
            'run_migrations' => $runMigrations,
            'clear_caches' => true,
            'dump_autoload' => false,
        ]);

        return [
            'applied_count' => $result['copied'] ?? 0,
            'new_count' => 0,
            'skipped_count' => $result['skipped'] ?? 0,
            'applied_preview' => [],
            'skipped_preview' => [],
            'backup_path' => $result['code_backup'] ? $this->updatesDirectory() . '/backups/' . $result['code_backup'] : null,
            'maintenance' => $result['maintenance'] ?? [],
            'root_prefix' => $result['root'] ?? '',
            'log_name' => $result['log_name'] ?? null,
        ];
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    public function applyStoredPackage(string $storedPath, array $options = []): array
    {
        if ($this->modeCDisabled()) {
            throw new RuntimeException('In-app ZIP updates are disabled in Mode C (Separate public_html) because both halves must be deployed together.');
        }

        return $this->applyPackage($this->absolutePathForStoredPackage($storedPath), $options);
    }

    /** @param array<string, bool> $options @return array<string, mixed> */
    public function startBackgroundUpdate(string $storedPath, array $options = [], bool $allowSyncFallback = false): array
    {
        if ($this->modeCDisabled()) {
            throw new RuntimeException('In-app ZIP updates are disabled in Mode C (Separate public_html) because both halves must be deployed together.');
        }

        $this->assertZipAvailable();
        $this->updatesDirectory();

        if ($this->isLockActive()) {
            throw new RuntimeException('Another system update appears to be running. Wait until the active lock clears before starting another update.');
        }

        $zipPath = $this->absolutePathForStoredPackage($storedPath);
        $inspection = $this->inspectPackage($zipPath);

        $normalizedOptions = [
            'backup_first' => (bool) ($options['backup_first'] ?? true),
            'run_migrations' => (bool) ($options['run_migrations'] ?? true),
            'clear_caches' => (bool) ($options['clear_caches'] ?? true),
            'dump_autoload' => (bool) ($options['dump_autoload'] ?? false),
        ];

        $runId = bin2hex(random_bytes(20));
        $progress = $this->initialProgressPayload($runId, (string) $inspection['filename'], $storedPath, $normalizedOptions);
        $this->writeProgressPayload($runId, $progress, setActive: true);

        $workerLog = $this->updatesDirectory() . '/logs/' . $runId . '-worker.log';
        $launch = app(BackgroundArtisan::class)->launchScript(
            'scripts/project-update.php',
            [$runId, $storedPath, (string) json_encode($normalizedOptions, JSON_UNESCAPED_SLASHES)],
            $workerLog
        );

        try {
            SecurityAuditLogger::record(
                'system.update.queued',
                'success',
                null,
                'system_update',
                $runId,
                [
                    'package' => $inspection['filename'],
                    'mode' => $launch['ok'] ? 'background' : ($allowSyncFallback ? 'sync_fallback' : 'failed'),
                    'method' => $launch['method'],
                ]
            );
        } catch (Throwable) {
            // Never fail update queuing if audit logging encounters a busy SQLite write.
        }

        if ($launch['ok']) {
            return [
                'queued' => true,
                'run_id' => $runId,
                'mode' => 'background',
                'method' => $launch['method'],
                'pid' => $launch['pid'],
                'progress' => $progress,
            ];
        }

        if ($allowSyncFallback) {
            $result = $this->applyPackage($zipPath, $normalizedOptions, $runId);
            return [
                'queued' => false,
                'run_id' => $runId,
                'mode' => 'sync_fallback',
                'result' => $result,
            ];
        }

        $progress['status'] = 'failed';
        $progress['failed'] = 'Could not spawn detached CLI update worker (' . ($launch['message'] ?? 'unavailable') . '). Deploy via SSH or enable proc_open/CLI PHP.';
        $progress['finished_at'] = now()->toIso8601String();
        $progress['heartbeat_at'] = now()->toIso8601String();
        $this->writeProgressPayload($runId, $progress, setActive: false);
        $this->clearActiveRunMarker($runId);

        throw new RuntimeException($progress['failed']);
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    public function executeBackgroundRun(string $runId, string $storedPath, array $options = []): array
    {
        $zipPath = $this->absolutePathForStoredPackage($storedPath);

        return $this->applyPackage($zipPath, $options, $runId);
    }

    /** @param array<string, bool> $options @return array<string, mixed> */
    public function applyPackage(string $zipPath, array $options = [], ?string $runId = null): array
    {
        $this->assertZipAvailable();
        $startedAt = now();
        $stamp = $startedAt->format('Ymd_His');
        $log = [];
        $maintenance = [];
        $runId = $runId ?: ('upd-' . $stamp . '-' . Str::lower(Str::random(6)));
        $result = [
            'ok' => false,
            'run_id' => $runId,
            'started_at' => $startedAt->toIso8601String(),
            'log_name' => 'update-' . $stamp . '.log',
            'code_backup' => null,
            'database_backup' => null,
            'rolled_back' => false,
            'copied' => 0,
            'skipped' => 0,
            'failed' => null,
            'maintenance' => [],
            'root' => '',
        ];

        $this->updatesDirectory();
        $lockPath = storage_path('framework/install.lock');
        $logPath = $this->updatesDirectory() . '/logs/' . $result['log_name'];
        $tempDir = $this->updatesDirectory() . '/tmp/update-' . $stamp . '-' . Str::lower(Str::random(8));
        $options = array_merge([
            'backup_first' => true,
            'run_migrations' => true,
            'clear_caches' => true,
            'dump_autoload' => false,
        ], $options);

        $progress = $this->readRunProgress($runId) ?? $this->initialProgressPayload($runId, basename($zipPath), $zipPath, $options);
        $progress['status'] = 'running';
        $progress['log_name'] = $result['log_name'];
        $this->writeProgressPayload($runId, $progress, setActive: true);

        $filesCopied = false;
        $maintenanceActive = false;

        try {
            $this->stepStart($runId, $progress, 'lock');
            $this->acquireLock($lockPath);
            $this->stepComplete($runId, $progress, 'lock', 'Exclusive flock acquired.');

            $this->stepStart($runId, $progress, 'inspect');
            $zipPath = $this->realPackagePath($zipPath);
            $this->line($log, 'Starting system update (' . $runId . ') at ' . $startedAt->toDayDateTimeString() . '.');
            $this->line($log, 'Package: ' . basename($zipPath));

            $inspection = $this->inspectPackage($zipPath);
            $result['root'] = (string) $inspection['root'];
            $this->line($log, 'Package verified: ' . $inspection['files'] . ' files, root [' . ($inspection['root'] ?: 'archive root') . '].');
            foreach ($inspection['warnings'] as $warning) {
                $this->line($log, 'Warning: ' . $warning);
            }
            $this->stepComplete($runId, $progress, 'inspect', $inspection['files'] . ' files verified.');

            $this->stepStart($runId, $progress, 'code_backup');
            if ($options['backup_first']) {
                $result['code_backup'] = $this->createCodeBackup($stamp, $log);
                $progress['code_backup'] = $result['code_backup'];
                $this->stepComplete($runId, $progress, 'code_backup', $result['code_backup']);
            } else {
                $this->stepSkip($runId, $progress, 'code_backup', 'Code snapshot skipped by operator.');
            }

            $this->stepStart($runId, $progress, 'db_backup');
            if ($options['backup_first'] || $options['run_migrations']) {
                $result['database_backup'] = $this->createDatabaseBackup($stamp, $log);
                $progress['database_backup'] = $result['database_backup'];
                $this->stepComplete($runId, $progress, 'db_backup', $result['database_backup']);
            } else {
                $this->stepSkip($runId, $progress, 'db_backup', 'Database snapshot not requested.');
            }

            $this->stepStart($runId, $progress, 'extract');
            File::ensureDirectoryExists($tempDir);
            $this->extractPackage($zipPath, $tempDir, $log);
            $sourceRoot = rtrim($tempDir . '/' . $inspection['root'], '/');
            if (! is_dir($sourceRoot)) {
                $sourceRoot = rtrim($tempDir, '/');
            }
            $this->stepComplete($runId, $progress, 'extract', 'Archive extracted cleanly.');

            $this->stepStart($runId, $progress, 'maintenance');
            $maintenance[] = $this->runArtisan('down', [], $log, false);
            $maintenanceActive = true;
            $this->stepComplete($runId, $progress, 'maintenance', 'Application placed in maintenance mode.');

            $this->stepStart($runId, $progress, 'copy');
            [$copied, $skipped] = $this->copyProjectFiles($sourceRoot, base_path(), $log);
            $filesCopied = true;
            $result['copied'] = $copied;
            $result['skipped'] = $skipped;
            $progress['copied'] = $copied;
            $progress['skipped'] = $skipped;
            $this->line($log, "Copied {$copied} file(s); skipped {$skipped} protected file(s).");
            $this->stepComplete($runId, $progress, 'copy', "{$copied} copied, {$skipped} protected skipped.");

            $this->stepStart($runId, $progress, 'permissions');
            $this->ensureRuntimePermissions($log);
            $this->stepComplete($runId, $progress, 'permissions', 'Runtime directories verified.');

            $this->stepStart($runId, $progress, 'autoload');
            if ($options['dump_autoload']) {
                $this->runComposerDumpAutoload($log);
                $this->stepComplete($runId, $progress, 'autoload', 'Composer autoload refreshed.');
            } else {
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
                $this->stepComplete($runId, $progress, 'autoload', 'OPcache cleared (bundled autoloader active).');
            }

            $this->stepStart($runId, $progress, 'bootstrap_check');
            $this->verifyBootstrappedRuntime($log);
            $this->stepComplete($runId, $progress, 'bootstrap_check', 'Fresh PHP runtime booted cleanly.');

            $this->stepStart($runId, $progress, 'migrate');
            if ($options['run_migrations']) {
                $maintenance[] = $this->runArtisan('migrate', ['--force' => true], $log, true);
                $this->stepComplete($runId, $progress, 'migrate', 'Database migrations applied.');
            } else {
                $this->stepSkip($runId, $progress, 'migrate', 'Migrations skipped by operator.');
            }

            $this->stepStart($runId, $progress, 'caches');
            if ($options['clear_caches']) {
                foreach (['optimize:clear', 'config:clear', 'cache:clear', 'view:clear', 'route:clear'] as $command) {
                    $maintenance[] = $this->runArtisan($command, [], $log, false);
                }
                $this->stepComplete($runId, $progress, 'caches', 'Framework caches cleared.');
            } else {
                $this->stepSkip($runId, $progress, 'caches', 'Cache refresh skipped.');
            }

            $this->stepStart($runId, $progress, 'finalize');
            $maintenance[] = $this->runArtisan('up', [], $log, false);
            $maintenanceActive = false;
            $this->stepComplete($runId, $progress, 'finalize', 'Maintenance mode disabled.');

            $this->stepStart($runId, $progress, 'done');
            $result['maintenance'] = $maintenance;
            $result['ok'] = true;
            $this->line($log, 'Update completed successfully.');
            $this->stepComplete($runId, $progress, 'done', 'Update completed successfully.');
            $progress['status'] = 'completed';
            $progress['finished_at'] = now()->toIso8601String();
            $this->writeProgressPayload($runId, $progress, setActive: false);
        } catch (Throwable $e) {
            $safeMessage = $this->sanitizePublicError($e->getMessage());
            $result['failed'] = $safeMessage;
            $result['maintenance'] = $maintenance;
            $this->line($log, 'UPDATE FAILED: ' . $e->getMessage());
            Log::error('System ZIP update failed', [
                'run_id' => $runId,
                'error' => $e->getMessage(),
                'log' => $result['log_name'],
                'code_backup' => $result['code_backup'],
                'database_backup' => $result['database_backup'],
            ]);

            if ($filesCopied && ! empty($result['code_backup'])) {
                try {
                    $this->restoreCodeBackup((string) $result['code_backup'], $log);
                    $result['rolled_back'] = true;
                    $progress['rolled_back'] = true;
                } catch (Throwable $rollbackException) {
                    $this->line($log, 'ROLLBACK WARNING: ' . $rollbackException->getMessage());
                }
            }

            if ($maintenanceActive) {
                try {
                    $this->runArtisan('up', [], $log, false);
                } catch (Throwable) {
                    // Best effort only.
                }
            }

            $progress['status'] = 'failed';
            $progress['failed'] = $safeMessage . ($result['rolled_back'] ? ' (Previous code snapshot was automatically restored.)' : '');
            $progress['finished_at'] = now()->toIso8601String();
            $this->markRunningStepFailed($progress, $progress['failed']);
            $this->writeProgressPayload($runId, $progress, setActive: false);
        } finally {
            if (is_dir($tempDir)) {
                File::deleteDirectory($tempDir);
            }
            File::put($logPath, implode(PHP_EOL, $log) . PHP_EOL);
            $this->recordHistory($result);
            try {
                SecurityAuditLogger::record(
                    $result['ok'] ? 'system.update.completed' : 'system.update.failed',
                    $result['ok'] ? 'success' : 'failure',
                    null,
                    'system_update',
                    $runId,
                    [
                        'copied' => $result['copied'],
                        'rolled_back' => $result['rolled_back'],
                        'code_backup' => $result['code_backup'],
                        'database_backup' => $result['database_backup'],
                        'error' => $result['failed'],
                    ]
                );
            } catch (Throwable) {
                // Keep finally block exception-safe.
            }
            $this->clearActiveRunMarker($runId);
            $this->releaseLock();
            clearstatcache();
        }

        return $result;
    }

    /** @return array<int, array<string, mixed>> */
    public function recentHistory(int $limit = 10): array
    {
        return array_slice($this->decorateHistoryItems($this->historyItems()), 0, $limit);
    }

    /** @return array<int, array{name:string,size:int,modified:int}> */
    public function logs(): array
    {
        $this->updatesDirectory();
        $files = [];
        foreach (File::glob($this->updatesDirectory() . '/logs/update-*.log') ?: [] as $path) {
            $files[] = ['name' => basename($path), 'size' => (int) filesize($path), 'modified' => (int) filemtime($path)];
        }
        usort($files, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return $files;
    }

    /** @return array<int, array{name:string,size:int,modified:int}> */
    public function codeBackups(): array
    {
        $this->updatesDirectory();
        $files = [];
        foreach (File::glob($this->updatesDirectory() . '/backups/code-backup-*.zip') ?: [] as $path) {
            $files[] = ['name' => basename($path), 'size' => (int) filesize($path), 'modified' => (int) filemtime($path)];
        }
        usort($files, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return $files;
    }

    /** @return array<int, array{name:string,size:int,modified:int,driver:string}> */
    public function databaseBackups(): array
    {
        $this->updatesDirectory();
        $files = [];
        foreach (File::glob($this->updatesDirectory() . '/db-backups/*') ?: [] as $path) {
            if (! is_file($path)) {
                continue;
            }
            $name = basename($path);
            if (! preg_match('/\.(sqlite|sqlite3|sql|sql\.gz)$/i', $name)) {
                continue;
            }
            $files[] = [
                'name' => $name,
                'size' => (int) filesize($path),
                'modified' => (int) filemtime($path),
                'driver' => str_ends_with(strtolower($name), '.sqlite') || str_ends_with(strtolower($name), '.sqlite3') ? 'sqlite' : 'sql',
            ];
        }
        usort($files, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return $files;
    }

    public function databaseBackupPath(string $name): ?string
    {
        $path = $this->updatesDirectory() . '/db-backups/' . basename($name);

        return is_file($path) ? $path : null;
    }

    public function deleteDatabaseBackupFile(string $name): bool
    {
        $path = $this->databaseBackupPath($name);

        return $path !== null && File::delete($path);
    }

    public function deleteAllDatabaseBackupFiles(): int
    {
        $deleted = 0;
        foreach ($this->databaseBackups() as $backup) {
            if ($this->deleteDatabaseBackupFile((string) $backup['name'])) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @return array{name:string,size:int,driver:string} */
    public function createStandaloneDatabaseBackup(string $prefix = 'manual'): array
    {
        $this->updatesDirectory();
        $stamp = Str::slug($prefix) . '-' . now()->format('Ymd_His');
        $log = [];
        $name = $this->createDatabaseBackup($stamp, $log);
        $path = $this->databaseBackupPath($name);

        return [
            'name' => $name,
            'size' => $path ? (int) filesize($path) : 0,
            'driver' => str_ends_with(strtolower($name), '.sqlite') ? 'sqlite' : 'sql',
        ];
    }

    /** @return array<string, mixed>|null */
    public function activeRun(): ?array
    {
        $markerPath = $this->updatesDirectory() . '/active-run.json';
        if (! is_file($markerPath)) {
            return null;
        }

        $marker = json_decode((string) File::get($markerPath), true);
        if (! is_array($marker) || empty($marker['run_id'])) {
            return null;
        }

        $progress = $this->readRunProgress((string) $marker['run_id']);
        if ($progress === null) {
            return null;
        }

        $progress['lock_active'] = $this->isLockActive();

        return $progress;
    }

    /** @return array<string, mixed>|null */
    public function readRunProgress(string $runId): ?array
    {
        $cleanId = preg_replace('/[^A-Za-z0-9._-]/', '', $runId) ?: '';
        if ($cleanId === '') {
            return null;
        }

        foreach ([$this->updatesDirectory() . '/runs/' . $cleanId . '.json', public_path('update-progress/' . $cleanId . '.json')] as $path) {
            if (is_file($path)) {
                $decoded = json_decode((string) File::get($path), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function archiveStaleRun(?string $runId = null): array
    {
        if ($this->isLockActive()) {
            throw new RuntimeException('Cannot archive while the install lock is actively held by a running update worker.');
        }

        $active = $this->activeRun();
        $targetId = $runId ?: ($active['run_id'] ?? null);
        if (! is_string($targetId) || $targetId === '') {
            throw new RuntimeException('No stale update run found to archive.');
        }

        $progress = $this->readRunProgress($targetId) ?? [
            'run_id' => $targetId,
            'steps' => [],
        ];
        $progress['status'] = 'archived';
        $progress['archived_at'] = now()->toIso8601String();
        $progress['heartbeat_at'] = now()->toIso8601String();
        $progress['failed'] = $progress['failed'] ?? 'Archived stale worker report by administrator.';

        $this->writeProgressPayload($targetId, $progress, setActive: false);
        $this->clearActiveRunMarker($targetId);

        return $progress;
    }

    public function packagePath(string $storedPath): ?string
    {
        $path = $this->absolutePathForStoredPackage($storedPath);
        $real = realpath($path);
        if ($real === false || ! is_file($real)) {
            return null;
        }

        $packagesDir = realpath($this->updatesDirectory() . '/packages');
        if ($packagesDir === false || ! str_starts_with($real, rtrim($packagesDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $real;
    }

    public function logPath(string $name): ?string
    {
        $path = $this->updatesDirectory() . '/logs/' . basename($name);

        return is_file($path) ? $path : null;
    }

    public function codeBackupPath(string $name): ?string
    {
        $path = $this->updatesDirectory() . '/backups/' . basename($name);

        return is_file($path) ? $path : null;
    }

    public function deleteLogFile(string $name): bool
    {
        $path = $this->logPath($name);
        return $path !== null && File::delete($path);
    }

    public function deleteCodeBackupFile(string $name): bool
    {
        $path = $this->codeBackupPath($name);
        return $path !== null && File::delete($path);
    }

    /** @return array{removed:bool,deleted_logs:int,deleted_code_backups:int} */
    public function deleteHistoryEntry(string $startedAt): array
    {
        $items = $this->historyItems();
        $remaining = [];
        $removed = false;
        $deletedLogs = 0;
        $deletedCodeBackups = 0;

        foreach ($items as $item) {
            if (($item['started_at'] ?? null) !== $startedAt) {
                $remaining[] = $item;
                continue;
            }

            $removed = true;
            if (! empty($item['log_name']) && $this->deleteLogFile((string) $item['log_name'])) {
                $deletedLogs++;
            }
            if (! empty($item['code_backup']) && $this->deleteCodeBackupFile((string) $item['code_backup'])) {
                $deletedCodeBackups++;
            }
        }

        if ($removed) {
            $this->writeHistoryItems($remaining);
        }

        return [
            'removed' => $removed,
            'deleted_logs' => $deletedLogs,
            'deleted_code_backups' => $deletedCodeBackups,
        ];
    }

    /** @return array{history:int,logs:int,code_backups:int} */
    public function clearUpdateHistoryFiles(): array
    {
        $items = $this->historyItems();
        $deletedLogs = 0;
        $deletedCodeBackups = 0;

        foreach ($items as $item) {
            if (! empty($item['log_name']) && $this->deleteLogFile((string) $item['log_name'])) {
                $deletedLogs++;
            }
            if (! empty($item['code_backup']) && $this->deleteCodeBackupFile((string) $item['code_backup'])) {
                $deletedCodeBackups++;
            }
        }

        $this->writeHistoryItems([]);

        return [
            'history' => count($items),
            'logs' => $deletedLogs,
            'code_backups' => $deletedCodeBackups,
        ];
    }

    public function deleteAllLogFiles(): int
    {
        $deleted = 0;
        foreach ($this->logs() as $log) {
            if ($this->deleteLogFile((string) $log['name'])) {
                $deleted++;
            }
        }

        return $deleted;
    }

    public function deleteAllCodeBackupFiles(): int
    {
        $deleted = 0;
        foreach ($this->codeBackups() as $backup) {
            if ($this->deleteCodeBackupFile((string) $backup['name'])) {
                $deleted++;
            }
        }

        return $deleted;
    }

    private function assertZipAvailable(): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required for browser updates. Enable the zip PHP extension first.');
        }
    }

    private function acquireLock(string $lockPath): void
    {
        File::ensureDirectoryExists(dirname($lockPath), 0755, true);

        $handle = @fopen($lockPath, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Unable to open system update lock file.');
        }

        if (! @flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            throw new RuntimeException('Another system update is currently running. Wait until it completes.');
        }

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string) json_encode([
            'started_at' => now()->toIso8601String(),
            'pid' => getmypid(),
        ], JSON_PRETTY_PRINT));
        fflush($handle);

        $this->lockHandle = $handle;
        $this->activeLockPath = $lockPath;
    }

    private function releaseLock(): void
    {
        if (is_resource($this->lockHandle)) {
            @flock($this->lockHandle, LOCK_UN);
            @fclose($this->lockHandle);
        }
        $this->lockHandle = null;

        if ($this->activeLockPath !== null && is_file($this->activeLockPath)) {
            @unlink($this->activeLockPath);
        }
        $this->activeLockPath = null;
    }

    public function isLockActive(): bool
    {
        $lockPath = storage_path('framework/install.lock');
        if (! is_file($lockPath)) {
            return false;
        }

        $handle = @fopen($lockPath, 'c+');
        if ($handle === false) {
            return true;
        }

        $locked = ! @flock($handle, LOCK_EX | LOCK_NB);
        if (! $locked) {
            @flock($handle, LOCK_UN);
        }
        @fclose($handle);

        return $locked;
    }

    private function realPackagePath(string $zipPath): string
    {
        $path = realpath($zipPath);
        if ($path === false || ! is_file($path)) {
            throw new RuntimeException('Update package not found. Please upload the ZIP again.');
        }
        if (! str_ends_with(strtolower($path), '.zip')) {
            throw new RuntimeException('Only .zip update packages are supported.');
        }

        return $path;
    }

    private function absolutePathForStoredPackage(string $storedPath): string
    {
        $normalized = str_replace('\\', '/', trim($storedPath));
        if ($normalized === '' || str_contains($normalized, "\0") || str_contains($normalized, '..')) {
            throw new RuntimeException('Invalid update package path.');
        }

        $allowedBases = array_values(array_filter([
            realpath(storage_path('app/updates/packages')),
            realpath(storage_path('app/private/updates/packages')),
        ]));

        $isInsidePackages = static function (string $realPath) use ($allowedBases): bool {
            foreach ($allowedBases as $base) {
                $prefix = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
                if (str_starts_with($realPath, $prefix)) {
                    return true;
                }
            }
            return false;
        };

        if (is_file($normalized)) {
            $real = realpath($normalized);
            if ($real !== false && $isInsidePackages($real)) {
                return $real;
            }
            throw new RuntimeException('Update package path must reside inside updates/packages.');
        }

        $relative = ltrim($normalized, '/');
        $candidates = [
            storage_path('app/' . $relative),
            storage_path('app/private/' . $relative),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $real = realpath($candidate);
                if ($real !== false && $isInsidePackages($real)) {
                    return $real;
                }
                throw new RuntimeException('Update package path must reside inside updates/packages.');
            }
        }

        throw new RuntimeException('Update package not found inside updates/packages.');
    }

    private function normalizeZipPath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#/+#', '/', $path) ?: $path;
        while (str_starts_with($path, './')) {
            $path = substr($path, 2);
        }

        return $path;
    }

    private function isDangerousZipPath(string $path): bool
    {
        return str_contains($path, "\0")
            || str_starts_with($path, '/')
            || preg_match('#(^|/)\.\.(/|$)#', $path) === 1
            || preg_match('#^[A-Za-z]:/#', $path) === 1;
    }

    /** @param array<int, array{name:string,is_dir:bool,size:int}> $entries @param array<int, string> $roots */
    private function detectProjectRoot(array $entries, array $roots): string
    {
        $names = array_column($entries, 'name');
        foreach ($roots as $root) {
            $markers = 0;
            foreach (['artisan', 'composer.json', 'routes/web.php', 'app/Http/'] as $marker) {
                if (in_array($root . $marker, $names, true) || $this->anyPathStartsWith($names, $root . $marker)) {
                    $markers++;
                }
            }
            if ($markers >= 2) {
                return $root;
            }
        }

        return '';
    }

    /** @param array<int, string> $paths */
    private function anyPathStartsWith(array $paths, string $prefix): bool
    {
        foreach ($paths as $path) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }

    private function stripRoot(string $path, string $root): string
    {
        if ($root !== '' && str_starts_with($path, $root)) {
            return substr($path, strlen($root));
        }

        return $path;
    }

    /** @param array<int, string> $relativeFiles */
    private function looksLikeLaravelUpdate(array $relativeFiles): bool
    {
        $markers = [
            'artisan',
            'composer.json',
            'routes/web.php',
            'app/Http/',
            'app/Models/',
            'resources/views/',
            'config/app.php',
            'database/migrations/',
            'public/build/',
            'assets/css/',
            'assets/js/',
        ];

        $hits = 0;
        foreach ($markers as $marker) {
            foreach ($relativeFiles as $file) {
                if ($file === rtrim($marker, '/') || str_starts_with($file, $marker)) {
                    $hits++;
                    break;
                }
            }
        }

        return $hits >= 1;
    }

    private function isProtectedPath(string $relative): bool
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        if (in_array($relative, self::PROTECTED_EXACT, true)) {
            return true;
        }
        foreach (self::PROTECTED_PREFIXES as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, string> $log */
    private function extractPackage(string $zipPath, string $destination, array &$log): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Could not open the update package for extraction.');
        }

        $destReal = realpath($destination);
        if ($destReal === false) {
            $zip->close();
            throw new RuntimeException('Extraction destination directory is invalid.');
        }
        $destPrefix = rtrim($destReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        $totalRead = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! is_array($stat)) {
                    continue;
                }
                $entryName = $this->normalizeZipPath((string) ($stat['name'] ?? ''));
                if ($entryName === '' || str_contains($entryName, '..') || str_starts_with($entryName, '/') || preg_match('#^[A-Za-z]:#', $entryName) === 1) {
                    throw new RuntimeException('Update package contains an unsafe archive path.');
                }

                // Block POSIX symlinks inside ZIP archives
                $mode = (((int) ($stat['external_attributes'] ?? 0)) >> 16) & 0170000;
                if ($mode === 0120000) {
                    throw new RuntimeException('Symbolic links inside update archives are not permitted.');
                }

                $targetPath = $destReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, rtrim($entryName, '/'));
                if (str_ends_with($entryName, '/')) {
                    File::ensureDirectoryExists($targetPath, 0755, true);
                    continue;
                }

                $parentDir = dirname($targetPath);
                File::ensureDirectoryExists($parentDir, 0755, true);
                $parentReal = realpath($parentDir);
                if ($parentReal === false || (! str_starts_with($parentReal . DIRECTORY_SEPARATOR, $destPrefix) && $parentReal !== $destReal)) {
                    throw new RuntimeException('Extraction path escaped destination boundary.');
                }

                $stream = $zip->getStream((string) $stat['name']);
                if ($stream === false) {
                    throw new RuntimeException("Unable to read entry {$entryName} from archive.");
                }
                $out = @fopen($targetPath, 'wb');
                if ($out === false) {
                    fclose($stream);
                    throw new RuntimeException("Unable to write extracted file {$entryName}.");
                }

                try {
                    while (! feof($stream)) {
                        $chunk = fread($stream, 65536);
                        if ($chunk === false) {
                            throw new RuntimeException("Failed while streaming {$entryName}.");
                        }
                        $totalRead += strlen($chunk);
                        if ($totalRead > self::MAX_UNCOMPRESSED_BYTES) {
                            throw new RuntimeException('Decompressed archive size exceeds the 512 MB safety limit.');
                        }
                        if ($chunk !== '' && fwrite($out, $chunk) === false) {
                            throw new RuntimeException("Failed writing {$entryName} to disk.");
                        }
                    }
                } finally {
                    fclose($out);
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }

        $this->line($log, 'Package extracted safely with streaming byte-limit verification.');
    }

    /** @param array<int, string> $log @return array{0:int,1:int} */
    private function copyProjectFiles(string $sourceRoot, string $targetRoot, array &$log): array
    {
        $copied = 0;
        $skipped = 0;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $source = $item->getPathname();
            $relative = ltrim(str_replace('\\', '/', substr($source, strlen($sourceRoot))), '/');
            if ($relative === '') {
                continue;
            }

            if ($this->isProtectedPath($relative)) {
                $skipped++;
                continue;
            }

            if ($item->isLink()) {
                $skipped++;
                $this->line($log, 'Skipped symlink: ' . $relative);
                continue;
            }

            $target = rtrim($targetRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if ($item->isDir()) {
                File::ensureDirectoryExists($target);
                continue;
            }

            File::ensureDirectoryExists(dirname($target));
            if (! @copy($source, $target)) {
                throw new RuntimeException('Failed to copy ' . $relative . '. Check file permissions.');
            }
            @chmod($target, fileperms($source) ?: 0644);
            $copied++;
        }

        return [$copied, $skipped];
    }

    /** @param array<int, string> $log */
    private function createCodeBackup(string $stamp, array &$log): string
    {
        $this->assertZipAvailable();
        $name = 'code-backup-' . $stamp . '.zip';
        $path = $this->updatesDirectory() . '/backups/' . $name;
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the code backup ZIP. Check storage permissions.');
        }

        $base = rtrim(base_path(), DIRECTORY_SEPARATOR);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->isLink()) {
                continue;
            }
            $relative = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($base))), '/');
            if ($this->shouldSkipCodeBackupPath($relative)) {
                continue;
            }
            $zip->addFile($file->getPathname(), $relative);
        }

        $zip->addFromString('__backup_manifest.json', json_encode([
            'created_at' => now()->toIso8601String(),
            'base_path' => base_path(),
            'type' => 'pre-update code snapshot',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->close();
        $this->line($log, 'Code backup created: ' . $name);

        return $name;
    }

    private function shouldSkipCodeBackupPath(string $relative): bool
    {
        $skipPrefixes = ['.git/', '.github/', 'node_modules/', 'storage/', 'public/storage/', 'bootstrap/cache/'];
        $skipExact = ['.env', 'database/database.sqlite'];
        $base = strtolower(basename($relative));

        if (in_array($relative, $skipExact, true)) {
            return true;
        }
        if (str_starts_with($base, '.env') || str_ends_with($base, '.sqlite') || str_ends_with($base, '.sqlite3')) {
            return true;
        }
        foreach ($skipPrefixes as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, string> $log */
    private function runArtisan(string $command, array $parameters, array &$log, bool $required): array
    {
        try {
            $exit = Artisan::call($command, $parameters);
            $output = trim(Artisan::output());
            $this->line($log, "artisan {$command}: exit {$exit}" . ($output !== '' ? "\n{$output}" : ''));
            if ($required && $exit !== 0) {
                throw new RuntimeException("artisan {$command} failed.");
            }

            return [
                'command' => $command,
                'ok' => $exit === 0,
                'output' => $output,
            ];
        } catch (Throwable $e) {
            $this->line($log, "artisan {$command} failed: " . $e->getMessage());
            if ($required) {
                throw $e;
            }

            return [
                'command' => $command,
                'ok' => false,
                'output' => $e->getMessage(),
            ];
        }
    }

    /** @param array<int, string> $log */
    private function runComposerDumpAutoload(array &$log): void
    {
        $disabled = (string) ini_get('disable_functions');
        if (! function_exists('shell_exec') || Str::contains($disabled, 'shell_exec')) {
            $this->line($log, 'Composer dump-autoload skipped: shell_exec is disabled.');
            return;
        }
        if (! function_exists('proc_open') || Str::contains($disabled, 'proc_open')) {
            $this->line($log, 'Composer dump-autoload skipped: proc_open is disabled.');
            return;
        }

        $composer = null;
        foreach (['composer', '/usr/local/bin/composer', '/usr/bin/composer'] as $candidate) {
            $output = @shell_exec('command -v ' . escapeshellarg($candidate) . ' 2>/dev/null');
            if (is_string($output) && trim($output) !== '') {
                $composer = trim($output);
                break;
            }
            if (is_file($candidate) && is_executable($candidate)) {
                $composer = $candidate;
                break;
            }
        }

        if (! $composer) {
            $this->line($log, 'Composer dump-autoload skipped: composer binary was not found.');
            return;
        }

        $cmd = escapeshellcmd($composer) . ' dump-autoload --no-dev --optimize 2>&1';
        $output = @shell_exec('cd ' . escapeshellarg(base_path()) . ' && ' . $cmd);
        $this->line($log, 'composer dump-autoload output:' . "\n" . trim((string) $output));
    }

    private function composerAvailable(): bool
    {
        if (! function_exists('shell_exec') || Str::contains((string) ini_get('disable_functions'), 'shell_exec')) {
            return false;
        }

        $output = @shell_exec('command -v composer 2>/dev/null');
        return is_string($output) && trim($output) !== '';
    }

    /** @param array<int, string> $log */
    private function line(array &$log, string $message): void
    {
        $log[] = '[' . now()->format('Y-m-d H:i:s') . '] ' . $message;
    }

    /** @param array<string, mixed> $result */
    private function recordHistory(array $result): void
    {
        $items = $this->historyItems();
        array_unshift($items, [
            'started_at' => $result['started_at'] ?? now()->toIso8601String(),
            'run_id' => $result['run_id'] ?? null,
            'ok' => (bool) ($result['ok'] ?? false),
            'rolled_back' => (bool) ($result['rolled_back'] ?? false),
            'log_name' => $result['log_name'] ?? null,
            'code_backup' => $result['code_backup'] ?? null,
            'database_backup' => $result['database_backup'] ?? null,
            'copied' => $result['copied'] ?? 0,
            'skipped' => $result['skipped'] ?? 0,
            'failed' => $result['failed'] ?? null,
        ]);

        $this->writeHistoryItems(array_slice($items, 0, 25));
    }

    /** @param array<int, array<string, mixed>> $items @return array<int, array<string, mixed>> */
    private function decorateHistoryItems(array $items): array
    {
        return array_map(function (array $item): array {
            $logName = ! empty($item['log_name']) ? (string) $item['log_name'] : null;
            $codeBackup = ! empty($item['code_backup']) ? (string) $item['code_backup'] : null;
            $dbBackup = ! empty($item['database_backup']) ? (string) $item['database_backup'] : null;
            $item['log_exists'] = $logName !== null && $this->logPath($logName) !== null;
            $item['code_backup_exists'] = $codeBackup !== null && $this->codeBackupPath($codeBackup) !== null;
            $item['database_backup_exists'] = $dbBackup !== null && $this->databaseBackupPath($dbBackup) !== null;

            return $item;
        }, $items);
    }

    /** @param array<int, string> $log */
    private function createDatabaseBackup(string $stamp, array &$log): string
    {
        $connection = (string) config('database.default', 'sqlite');
        $config = (array) config("database.connections.{$connection}", []);
        $driver = (string) ($config['driver'] ?? $connection);
        $backupDir = $this->updatesDirectory() . '/db-backups';
        File::ensureDirectoryExists($backupDir, 0755, true);

        if ($driver === 'sqlite') {
            $dbPath = (string) ($config['database'] ?? database_path('database.sqlite'));
            if ($dbPath === ':memory:') {
                $name = 'db-backup-' . $stamp . '.sqlite';
                $target = $backupDir . '/' . $name;
                File::put($target, '-- in-memory test sqlite snapshot');
                $this->line($log, 'Database snapshot created (in-memory sqlite marker): ' . $name);
                return $name;
            }
            if (! is_file($dbPath)) {
                throw new RuntimeException('SQLite database file not found for pre-update snapshot.');
            }

            $name = 'db-backup-' . $stamp . '.sqlite';
            $target = $backupDir . '/' . $name;

            if (class_exists(\SQLite3::class)) {
                $sourceDb = new \SQLite3($dbPath, SQLITE3_OPEN_READONLY);
                $destDb = new \SQLite3($target, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
                $backedUp = $sourceDb->backup($destDb);
                $sourceDb->close();
                $destDb->close();
                if (! $backedUp || ! is_file($target) || filesize($target) === 0) {
                    throw new RuntimeException('SQLite backup API failed to create pre-update database snapshot.');
                }
            } else {
                if (! File::copy($dbPath, $target)) {
                    throw new RuntimeException('Failed to copy SQLite database for pre-update snapshot.');
                }
            }

            @chmod($target, 0640);
            $this->line($log, 'Database snapshot created (SQLite): ' . $name);

            return $name;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $name = 'db-backup-' . $stamp . '.sql';
            $target = $backupDir . '/' . $name;
            $this->dumpMysqlViaPdo($connection, $target);
            if (! is_file($target) || filesize($target) === 0) {
                throw new RuntimeException('MySQL pre-update database dump produced an empty file.');
            }
            @chmod($target, 0640);
            $this->line($log, 'Database snapshot created (SQL dump): ' . $name);

            return $name;
        }

        throw new RuntimeException('Unsupported database driver [' . $driver . '] for automated pre-update snapshot.');
    }

    private function dumpMysqlViaPdo(string $connection, string $targetPath): void
    {
        $pdo = DB::connection($connection)->getPdo();
        $handle = @fopen($targetPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('Unable to write database snapshot file.');
        }

        try {
            fwrite($handle, "-- OmniBalance Automated Pre-Update Database Snapshot\n");
            fwrite($handle, "-- Generated: " . now()->toIso8601String() . "\n");
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");

            $tables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(\PDO::FETCH_NUM);
            foreach ($tables as $row) {
                $table = (string) $row[0];
                $quoted = '`' . str_replace('`', '``', $table) . '`';
                $createRow = $pdo->query("SHOW CREATE TABLE {$quoted}")->fetch(\PDO::FETCH_NUM);
                fwrite($handle, "DROP TABLE IF EXISTS {$quoted};\n" . ($createRow[1] ?? '') . ";\n\n");

                $stmt = $pdo->query("SELECT * FROM {$quoted}");
                while ($record = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $cols = array_map(fn ($c) => '`' . str_replace('`', '``', (string) $c) . '`', array_keys($record));
                    $vals = array_map(function ($v) use ($pdo) {
                        if ($v === null) {
                            return 'NULL';
                        }
                        return $pdo->quote((string) $v);
                    }, array_values($record));
                    fwrite($handle, "INSERT INTO {$quoted} (" . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ");\n");
                }
                fwrite($handle, "\n");
            }
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($handle);
        }
    }

    /** @param array<int, string> $log */
    private function ensureRuntimePermissions(array &$log): void
    {
        foreach ([
            storage_path('app'),
            storage_path('framework'),
            storage_path('framework/cache'),
            storage_path('framework/sessions'),
            storage_path('framework/views'),
            storage_path('logs'),
            base_path('bootstrap/cache'),
            public_path('update-progress'),
        ] as $dir) {
            File::ensureDirectoryExists($dir, 0755, true);
            if (! is_writable($dir)) {
                throw new RuntimeException('Runtime directory is not writable after update copy: ' . basename($dir));
            }
        }
        $this->line($log, 'Verified runtime directory writability.');
    }

    /** @param array<int, string> $log */
    private function verifyBootstrappedRuntime(array &$log): void
    {
        $php = app(BackgroundArtisan::class)->resolvePhpBinary();
        if ($php === null || ! function_exists('proc_open') || str_contains(strtolower((string) ini_get('disable_functions')), 'proc_open')) {
            if (! is_file(base_path('vendor/autoload.php')) || ! is_file(base_path('bootstrap/app.php'))) {
                throw new RuntimeException('Core autoload or bootstrap file missing after package extraction.');
            }
            $this->line($log, 'Bootstrap subprocess skipped (proc_open/CLI PHP unavailable); core bootstrap files verified.');
            return;
        }

        $code = "require 'vendor/autoload.php'; \$app = require 'bootstrap/app.php'; \$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); echo 'BOOT_OK';";
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open([$php, '-r', $code], $descriptors, $pipes, base_path());
        if (! is_resource($proc)) {
            throw new RuntimeException('Failed to spawn PHP verification process after file copy.');
        }

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        if ($exit !== 0 || ! str_contains($stdout, 'BOOT_OK')) {
            throw new RuntimeException('Post-copy PHP bootstrap check failed. Rolling back to pre-update code snapshot. Details: ' . trim($stderr ?: $stdout));
        }

        $this->line($log, 'Bootstrapped runtime check passed (BOOT_OK).');
    }

    /** @param array<int, string> $log */
    private function restoreCodeBackup(string $codeBackupName, array &$log): void
    {
        $backupZip = $this->codeBackupPath($codeBackupName);
        if ($backupZip === null) {
            throw new RuntimeException('Pre-update code snapshot is missing for rollback.');
        }

        $restoreTemp = $this->updatesDirectory() . '/tmp/rollback-' . now()->format('Ymd_His') . '-' . Str::lower(Str::random(6));
        File::ensureDirectoryExists($restoreTemp);
        try {
            $zip = new ZipArchive();
            if ($zip->open($backupZip) !== true) {
                throw new RuntimeException('Failed to open code snapshot ZIP for rollback.');
            }
            $zip->extractTo($restoreTemp);
            $zip->close();
            $manifest = $restoreTemp . '/__backup_manifest.json';
            if (is_file($manifest)) {
                File::delete($manifest);
            }
            [$restored] = $this->copyProjectFiles($restoreTemp, base_path(), $log);
            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            $this->line($log, "Automatic rollback restored {$restored} file(s) from {$codeBackupName}.");
        } finally {
            if (is_dir($restoreTemp)) {
                File::deleteDirectory($restoreTemp);
            }
        }
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    private function initialProgressPayload(string $runId, string $packageName, string $storedPath, array $options): array
    {
        $steps = [];
        foreach (self::PROGRESS_STEPS as $key => $label) {
            $steps[$key] = [
                'key' => $key,
                'label' => $label,
                'status' => 'pending',
                'detail' => null,
                'updated_at' => null,
            ];
        }

        return [
            'run_id' => $runId,
            'package' => $packageName,
            'stored_path' => $storedPath,
            'status' => 'queued',
            'started_at' => now()->toIso8601String(),
            'heartbeat_at' => now()->toIso8601String(),
            'finished_at' => null,
            'current_step' => 'lock',
            'percent' => 0,
            'code_backup' => null,
            'database_backup' => null,
            'rolled_back' => false,
            'copied' => 0,
            'skipped' => 0,
            'log_name' => null,
            'failed' => null,
            'options' => $options,
            'steps' => $steps,
        ];
    }

    /** @param array<string, mixed> $progress */
    private function stepStart(string $runId, array &$progress, string $stepKey): void
    {
        if (isset($progress['steps'][$stepKey])) {
            $progress['steps'][$stepKey]['status'] = 'running';
            $progress['steps'][$stepKey]['updated_at'] = now()->toIso8601String();
        }
        $progress['current_step'] = $stepKey;
        $progress['heartbeat_at'] = now()->toIso8601String();
        $this->recalculatePercent($progress);
        $this->writeProgressPayload($runId, $progress, setActive: true);
    }

    /** @param array<string, mixed> $progress */
    private function stepComplete(string $runId, array &$progress, string $stepKey, ?string $detail = null): void
    {
        if (isset($progress['steps'][$stepKey])) {
            $progress['steps'][$stepKey]['status'] = 'completed';
            $progress['steps'][$stepKey]['detail'] = $detail;
            $progress['steps'][$stepKey]['updated_at'] = now()->toIso8601String();
        }
        $progress['heartbeat_at'] = now()->toIso8601String();
        $this->recalculatePercent($progress);
        $this->writeProgressPayload($runId, $progress, setActive: true);
    }

    /** @param array<string, mixed> $progress */
    private function stepSkip(string $runId, array &$progress, string $stepKey, ?string $detail = null): void
    {
        if (isset($progress['steps'][$stepKey])) {
            $progress['steps'][$stepKey]['status'] = 'skipped';
            $progress['steps'][$stepKey]['detail'] = $detail;
            $progress['steps'][$stepKey]['updated_at'] = now()->toIso8601String();
        }
        $progress['heartbeat_at'] = now()->toIso8601String();
        $this->recalculatePercent($progress);
        $this->writeProgressPayload($runId, $progress, setActive: true);
    }

    /** @param array<string, mixed> $progress */
    private function markRunningStepFailed(array &$progress, string $detail): void
    {
        foreach ($progress['steps'] as &$step) {
            if (($step['status'] ?? '') === 'running') {
                $step['status'] = 'failed';
                $step['detail'] = $detail;
                $step['updated_at'] = now()->toIso8601String();
            }
        }
        $progress['heartbeat_at'] = now()->toIso8601String();
    }

    /** @param array<string, mixed> $progress */
    private function recalculatePercent(array &$progress): void
    {
        $total = max(1, count($progress['steps'] ?? []));
        $done = 0;
        foreach ($progress['steps'] ?? [] as $step) {
            if (in_array($step['status'] ?? '', ['completed', 'skipped'], true)) {
                $done++;
            }
        }
        $progress['percent'] = (int) round(($done / $total) * 100);
    }

    /** @param array<string, mixed> $progress */
    private function writeProgressPayload(string $runId, array $progress, bool $setActive): void
    {
        $cleanId = preg_replace('/[^A-Za-z0-9._-]/', '', $runId) ?: 'run';
        $encoded = (string) json_encode($progress, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $publicPayload = [
            'run_id' => $progress['run_id'] ?? $cleanId,
            'status' => $progress['status'] ?? 'running',
            'step' => $progress['step'] ?? null,
            'percent' => $progress['percent'] ?? 0,
            'message' => $progress['message'] ?? '',
            'started_at' => $progress['started_at'] ?? null,
            'finished_at' => $progress['finished_at'] ?? null,
            'heartbeat_at' => $progress['heartbeat_at'] ?? null,
            'steps' => $progress['steps'] ?? [],
        ];
        $encodedPublic = (string) json_encode($publicPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $publicDir = public_path('update-progress');
        $storageRunDir = $this->updatesDirectory() . '/runs';
        File::ensureDirectoryExists($publicDir, 0755, true);
        File::ensureDirectoryExists($storageRunDir, 0755, true);

        foreach ([
            [$publicDir . '/' . $cleanId . '.json', $encodedPublic],
            [$storageRunDir . '/' . $cleanId . '.json', $encoded],
        ] as [$target, $payloadBytes]) {
            $tmp = $target . '.tmp.' . Str::lower(Str::random(6));
            File::put($tmp, $payloadBytes);
            @chmod($tmp, 0644);
            @rename($tmp, $target);
        }

        // Purge stale public progress feeds older than 1 hour
        foreach (glob($publicDir . '/*.json') ?: [] as $staleFile) {
            if (basename($staleFile) !== $cleanId . '.json' && @filemtime($staleFile) < time() - 3600) {
                @unlink($staleFile);
            }
        }

        if ($setActive) {
            $activeTarget = $this->updatesDirectory() . '/active-run.json';
            $tmpActive = $activeTarget . '.tmp.' . Str::lower(Str::random(6));
            File::put($tmpActive, (string) json_encode([
                'run_id' => $cleanId,
                'status' => $progress['status'] ?? 'running',
                'started_at' => $progress['started_at'] ?? now()->toIso8601String(),
                'heartbeat_at' => $progress['heartbeat_at'] ?? now()->toIso8601String(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            @rename($tmpActive, $activeTarget);
        }
    }

    private function clearActiveRunMarker(string $runId): void
    {
        $markerPath = $this->updatesDirectory() . '/active-run.json';
        if (! is_file($markerPath)) {
            return;
        }
        $marker = json_decode((string) File::get($markerPath), true);
        if (is_array($marker) && ($marker['run_id'] ?? null) === $runId) {
            @unlink($markerPath);
        }
    }

    private function sanitizePublicError(string $message): string
    {
        $base = str_replace('\\', '/', base_path());
        $cleaned = str_replace(['\\', $base], ['/', '[app]'], $message);
        $cleaned = preg_replace('/\s+/', ' ', trim($cleaned)) ?: 'System update failed.';

        return Str::limit($cleaned, 240);
    }

    /** @return array<int, array<string, mixed>> */
    private function historyItems(): array
    {
        $path = $this->historyPath();
        if (! is_file($path)) {
            return [];
        }

        $items = json_decode((string) File::get($path), true);
        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    /** @param array<int, array<string, mixed>> $items */
    private function writeHistoryItems(array $items): void
    {
        File::put($this->historyPath(), (string) json_encode(array_values($items), JSON_PRETTY_PRINT));
    }

    private function historyPath(): string
    {
        return $this->updatesDirectory() . '/history.json';
    }
}
