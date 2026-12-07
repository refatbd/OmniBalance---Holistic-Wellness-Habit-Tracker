<?php

declare(strict_types=1);

namespace App\Support\Cron;

use RuntimeException;
use Throwable;

/**
 * Starts an Artisan command in a detached, low-priority PHP CLI process.
 *
 * fastcgi_finish_request() is intentionally not used as a background mechanism:
 * it can finish the browser response while the same PHP-FPM worker remains busy.
 */
class BackgroundArtisan
{
    public function resolvePhpBinary(): ?string
    {
        try {
            return $this->phpBinary();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{ok: bool, method: string|null, pid: int|null, message: string}
     */
    public function launch(string $artisanCommand, ?string $logPath = null): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return $this->failure('Detached URL-cron launching is not supported on Windows. Use php artisan cron:run directly.');
        }

        try {
            $php = $this->phpBinary();
            $artisan = base_path('artisan');
            $log = $this->resolveLogPath($logPath ?? (string) config('cron.background_log'));

            if (! is_file($artisan)) {
                throw new RuntimeException('The Artisan executable was not found.');
            }

            $directory = dirname($log);
            if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
                throw new RuntimeException('The background log directory could not be created.');
            }

            if (! is_writable($directory)) {
                throw new RuntimeException('The background log directory is not writable.');
            }

            $nohup = $this->nohupBinary();
            $priorityPrefix = $this->priorityWrapperPrefix();
            $command = sprintf(
                'cd %s && %s %s%s %s %s >> %s 2>&1 < /dev/null & echo $!',
                escapeshellarg(base_path()),
                escapeshellarg($nohup),
                $priorityPrefix,
                escapeshellarg($php),
                escapeshellarg($artisan),
                $this->escapeArtisanCommand($artisanCommand),
                escapeshellarg($log),
            );

            foreach (['exec', 'proc_open', 'popen', 'shell_exec'] as $method) {
                if (! $this->functionAvailable($method)) {
                    continue;
                }

                $pid = match ($method) {
                    'exec' => $this->launchWithExec($command),
                    'proc_open' => $this->launchWithProcOpen($command),
                    'popen' => $this->launchWithPopen($command),
                    'shell_exec' => $this->launchWithShellExec($command),
                };

                if ($pid !== null) {
                    return [
                        'ok' => true,
                        'method' => $method,
                        'pid' => $pid,
                        'message' => 'Detached PHP CLI process started.',
                    ];
                }
            }

            return $this->failure(
                'Unable to start a detached PHP CLI process. Enable at least one of exec, proc_open, popen, or shell_exec.',
            );
        } catch (Throwable $e) {
            return $this->failure($e->getMessage());
        }
    }

    /**
     * Launch a standalone PHP CLI worker script inside base_path() detached from PHP-FPM.
     *
     * @param  array<int, string>  $args
     * @return array{ok: bool, method: string|null, pid: int|null, message: string}
     */
    public function launchScript(string $scriptRelativePath, array $args = [], ?string $logPath = null): array
    {
        try {
            $script = base_path(ltrim($scriptRelativePath, '/\\'));
            if (! is_file($script)) {
                throw new RuntimeException('Worker script was not found.');
            }

            $php = $this->phpBinary();
            $log = $this->resolveLogPath($logPath ?? (string) config('cron.background_log'));
            $directory = dirname($log);
            if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
                throw new RuntimeException('Worker log directory could not be created.');
            }

            $escapedArgs = implode(' ', array_map('escapeshellarg', $args));

            if (PHP_OS_FAMILY === 'Windows') {
                if (! $this->functionAvailable('proc_open') && ! $this->functionAvailable('popen')) {
                    throw new RuntimeException('proc_open or popen is required to start the detached worker.');
                }

                $cmd = sprintf(
                    'cmd /c start "" /B %s %s %s >> %s 2>&1',
                    escapeshellarg($php),
                    escapeshellarg($script),
                    $escapedArgs,
                    escapeshellarg($log),
                );

                if ($this->functionAvailable('popen')) {
                    $h = @popen($cmd, 'r');
                    if (is_resource($h)) {
                        pclose($h);

                        return ['ok' => true, 'method' => 'popen-win', 'pid' => null, 'message' => 'Detached Windows PHP worker started.'];
                    }
                }

                $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                if (is_resource($proc)) {
                    fclose($pipes[0]);
                    fclose($pipes[1]);
                    fclose($pipes[2]);
                    proc_close($proc);

                    return ['ok' => true, 'method' => 'proc_open-win', 'pid' => null, 'message' => 'Detached Windows PHP worker started.'];
                }

                throw new RuntimeException('Could not start detached Windows PHP worker.');
            }

            $nohup = $this->nohupBinary();
            $priorityPrefix = $this->priorityWrapperPrefix();
            $command = sprintf(
                'cd %s && %s %s%s %s %s >> %s 2>&1 < /dev/null & echo $!',
                escapeshellarg(base_path()),
                escapeshellarg($nohup),
                $priorityPrefix,
                escapeshellarg($php),
                escapeshellarg($script),
                $escapedArgs,
                escapeshellarg($log),
            );

            foreach (['proc_open', 'exec', 'popen', 'shell_exec'] as $method) {
                if (! $this->functionAvailable($method)) {
                    continue;
                }

                $pid = match ($method) {
                    'proc_open' => $this->launchWithProcOpen($command),
                    'exec' => $this->launchWithExec($command),
                    'popen' => $this->launchWithPopen($command),
                    'shell_exec' => $this->launchWithShellExec($command),
                };

                if ($pid !== null) {
                    return [
                        'ok' => true,
                        'method' => $method,
                        'pid' => $pid,
                        'message' => 'Detached PHP CLI worker started.',
                    ];
                }
            }

            return $this->failure('Unable to launch detached PHP CLI worker.');
        } catch (Throwable $e) {
            return $this->failure($e->getMessage());
        }
    }

    public function phpBinary(): string
    {
        $configured = trim((string) config('cron.php_binary', ''));
        $versionedWebuzo = sprintf(
            '/usr/local/apps/php%d%d/bin/php',
            PHP_MAJOR_VERSION,
            PHP_MINOR_VERSION,
        );

        $candidates = array_values(array_unique(array_filter([
            $configured,
            $versionedWebuzo,
            PHP_BINDIR.DIRECTORY_SEPARATOR.'php',
            $this->isCliBinary(PHP_BINARY) ? PHP_BINARY : null,
            '/usr/bin/php',
            '/usr/local/bin/php',
        ], static fn (?string $path): bool => is_string($path) && $path !== '')));

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException(
            'No usable PHP CLI binary was found. Set PHP_CLI_BINARY, for example /usr/local/apps/php84/bin/php.',
        );
    }

    private function nohupBinary(): string
    {
        foreach (['/usr/bin/nohup', '/bin/nohup'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('The nohup command is required for safe detached URL-cron execution.');
    }

    /**
     * Apply low OS CPU/IO priority when available; keep cpulimit opt-in only.
     */
    private function priorityWrapperPrefix(): string
    {
        $parts = [];

        $nice = $this->firstExecutable(['/usr/bin/nice', '/bin/nice']);
        if ($nice !== null) {
            $parts[] = escapeshellarg($nice).' -n 19';
        }

        $ionice = $this->firstExecutable(['/usr/bin/ionice', '/bin/ionice']);
        if ($ionice !== null) {
            $parts[] = escapeshellarg($ionice).' -c 3';
        }

        if ((bool) config('cron.use_cpulimit', false)) {
            $cpulimit = $this->firstExecutable(['/usr/bin/cpulimit', '/bin/cpulimit']);
            if ($cpulimit !== null) {
                $limit = max(5, min(100, (int) config('cron.cpulimit_percent', 20)));
                $parts[] = escapeshellarg($cpulimit).' -q -l '.$limit.' --';
            }
        }

        return $parts !== [] ? implode(' ', $parts).' ' : '';
    }

    /** @param array<int, string> $candidates */
    private function firstExecutable(array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isCliBinary(string $path): bool
    {
        $name = strtolower(basename($path));

        return $path !== '' && ! str_contains($name, 'php-fpm');
    }

    private function resolveLogPath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            $path = 'storage/logs/background-artisan.log';
        }

        if (str_starts_with($path, DIRECTORY_SEPARATOR)) {
            return $path;
        }

        return base_path($path);
    }

    private function escapeArtisanCommand(string $command): string
    {
        $parts = preg_split('/\s+/', trim($command)) ?: [];
        $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));

        if ($parts === []) {
            throw new RuntimeException('The background Artisan command is empty.');
        }

        return implode(' ', array_map('escapeshellarg', $parts));
    }

    private function functionAvailable(string $name): bool
    {
        if (! function_exists($name)) {
            return false;
        }

        $disabled = array_filter(array_map(
            static fn (string $item): string => trim(strtolower($item)),
            explode(',', (string) ini_get('disable_functions')),
        ));

        return ! in_array(strtolower($name), $disabled, true);
    }

    private function launchWithExec(string $command): ?int
    {
        $output = [];
        $exitCode = 1;
        @exec($command, $output, $exitCode);

        if ($exitCode !== 0) {
            return null;
        }

        return $this->parsePid(implode("\n", $output));
    }

    private function launchWithShellExec(string $command): ?int
    {
        $output = @shell_exec($command);

        return is_string($output) ? $this->parsePid($output) : null;
    }

    private function launchWithPopen(string $command): ?int
    {
        $handle = @popen($command, 'r');
        if (! is_resource($handle)) {
            return null;
        }

        $output = stream_get_contents($handle);
        $exitCode = pclose($handle);

        if ($exitCode !== 0) {
            return null;
        }

        return is_string($output) ? $this->parsePid($output) : null;
    }

    private function launchWithProcOpen(string $command): ?int
    {
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open(['/bin/sh', '-c', $command], $descriptorSpec, $pipes);
        if (! is_resource($process)) {
            return null;
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            return null;
        }

        return is_string($stdout) ? $this->parsePid($stdout) : null;
    }

    private function parsePid(string $output): ?int
    {
        if (preg_match('/\b(\d+)\b/', trim($output), $matches) !== 1) {
            return null;
        }

        $pid = (int) $matches[1];

        return $pid > 0 ? $pid : null;
    }

    /** @return array{ok: false, method: null, pid: null, message: string} */
    private function failure(string $message): array
    {
        return [
            'ok' => false,
            'method' => null,
            'pid' => null,
            'message' => $message,
        ];
    }
}
