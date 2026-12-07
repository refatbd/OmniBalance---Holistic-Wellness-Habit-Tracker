<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\SystemZipUpdater;
use App\Support\OperationalSettings;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BackupManagerController extends Controller
{
    public function index(SystemZipUpdater $updater): View
    {
        $dbBackups = $updater->databaseBackups();
        $privateBackups = $this->privateBackups();

        return view('admin.backups', [
            'dbBackups' => $dbBackups,
            'privateBackups' => $privateBackups,
            'codeBackups' => $updater->codeBackups(),
            'backupRetentionDays' => OperationalSettings::backupRetentionDays(),
            'backupRunTime' => OperationalSettings::backupRunTime(),
            'backupCleanTime' => OperationalSettings::backupCleanTime(),
            'autoPruneEnabled' => OperationalSettings::autoPruneEnabled(),
            'dbDriver' => (string) config('database.default', 'sqlite'),
        ]);
    }

    public function create(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        try {
            $snapshot = $updater->createStandaloneDatabaseBackup('manual');
            SecurityAuditLogger::record('admin.backup.created', 'success', Auth::id(), 'backup', $snapshot['name'], [
                'size' => $snapshot['size'],
                'driver' => $snapshot['driver'],
            ], $request);

            return redirect()->route('admin.backups')->with('success', 'Database snapshot created: ' . $snapshot['name']);
        } catch (Throwable $e) {
            return redirect()->route('admin.backups')->with('error', 'Backup failed: ' . $e->getMessage());
        }
    }

    public function download(Request $request, SystemZipUpdater $updater): BinaryFileResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'in:db,private'],
            'name' => ['required', 'string'],
        ]);

        $path = $this->resolveAllowedPath($validated['scope'], $validated['name'], $updater);
        abort_unless($path !== null, 404);

        return response()->download($path, basename($path));
    }

    public function delete(Request $request, SystemZipUpdater $updater): RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'in:db,private'],
            'name' => ['required', 'string'],
        ]);

        $path = $this->resolveAllowedPath($validated['scope'], $validated['name'], $updater);
        abort_unless($path !== null, 404);

        $deleted = File::delete($path);
        if ($deleted) {
            SecurityAuditLogger::record('admin.backup.deleted', 'success', Auth::id(), 'backup', basename($path), [
                'scope' => $validated['scope'],
            ], $request);
        }

        return redirect()->route('admin.backups')->with('success', $deleted ? 'Backup archive deleted.' : 'Backup file could not be deleted.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'backup_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'backup_run_time' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'backup_clean_time' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'auto_prune_enabled' => ['nullable', 'boolean'],
        ]);

        Setting::updateOrCreate(['key' => 'backup_retention_days'], ['value' => (string) $validated['backup_retention_days']]);
        Setting::updateOrCreate(['key' => 'backup_run_time'], ['value' => $validated['backup_run_time']]);
        Setting::updateOrCreate(['key' => 'backup_clean_time'], ['value' => $validated['backup_clean_time']]);
        Setting::updateOrCreate(['key' => 'auto_prune_enabled'], ['value' => $request->boolean('auto_prune_enabled') ? '1' : '0']);

        SecurityAuditLogger::record('admin.backup.settings_updated', 'success', Auth::id(), 'settings', 'backups', $validated, $request);

        return redirect()->route('admin.backups')->with('success', 'Backup schedule and retention settings updated.');
    }

    /** @return array<int, array{name:string,size:int,modified:int}> */
    private function privateBackups(): array
    {
        $dir = storage_path('app/private/backups');
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        foreach (File::files($dir) as $file) {
            if (! preg_match('/\.(zip|sql|sqlite|sqlite3|gz)$/i', $file->getFilename())) {
                continue;
            }
            $files[] = [
                'name' => $file->getFilename(),
                'size' => $file->getSize(),
                'modified' => $file->getMTime(),
            ];
        }
        usort($files, fn ($a, $b) => $b['modified'] <=> $a['modified']);

        return $files;
    }

    private function resolveAllowedPath(string $scope, string $name, SystemZipUpdater $updater): ?string
    {
        if ($scope === 'db') {
            return $updater->databaseBackupPath($name);
        }

        $base = realpath(storage_path('app/private/backups'));
        if ($base === false) {
            return null;
        }
        $candidate = realpath($base . DIRECTORY_SEPARATOR . basename($name));
        if ($candidate === false || ! is_file($candidate)) {
            return null;
        }
        if (! str_starts_with($candidate, rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $candidate;
    }
}
