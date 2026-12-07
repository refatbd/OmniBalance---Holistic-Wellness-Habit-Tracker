<?php

namespace App\Support;

use App\Models\SecurityAuditLog;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

class OperationalSettings
{
    public static function auditLogRetentionDays(): int
    {
        return self::int('audit_log_retention_days', 90, 7, 3650);
    }

    public static function backupRetentionDays(): int
    {
        return self::int('backup_retention_days', 30, 1, 365);
    }

    public static function failedJobsRetentionDays(): int
    {
        return self::int('failed_jobs_retention_days', 14, 1, 365);
    }

    public static function autoPruneEnabled(): bool
    {
        return self::bool('auto_prune_enabled', true);
    }

    public static function backupRunTime(): string
    {
        return self::time('backup_run_time', '02:00');
    }

    public static function backupCleanTime(): string
    {
        return self::time('backup_clean_time', '02:30');
    }

    public static function lowStockCooldownHours(): int
    {
        return self::int('low_stock_cooldown_hours', 24, 1, 168);
    }

    public static function schedulerChunkSize(): int
    {
        return self::int('scheduler_chunk_size', 200, 25, 1000);
    }

    public static function pwaTokenTtlDays(): int
    {
        return self::int('pwa_token_ttl_days', 365, 1, 730);
    }

    public static function pwaMaxTokensPerUser(): int
    {
        return self::int('pwa_max_tokens_per_user', 5, 1, 20);
    }

    public static function sessionLifetimeMinutes(): int
    {
        $default = max(15, (int) config('session.lifetime', 120));

        return self::int('session_lifetime_minutes', $default, 15, 43200);
    }

    /** @return array<string, int|string|bool> */
    public static function all(): array
    {
        return [
            'audit_log_retention_days' => self::auditLogRetentionDays(),
            'backup_retention_days' => self::backupRetentionDays(),
            'failed_jobs_retention_days' => self::failedJobsRetentionDays(),
            'auto_prune_enabled' => self::autoPruneEnabled(),
            'backup_run_time' => self::backupRunTime(),
            'backup_clean_time' => self::backupCleanTime(),
            'low_stock_cooldown_hours' => self::lowStockCooldownHours(),
            'scheduler_chunk_size' => self::schedulerChunkSize(),
            'pwa_token_ttl_days' => self::pwaTokenTtlDays(),
            'pwa_max_tokens_per_user' => self::pwaMaxTokensPerUser(),
            'session_lifetime_minutes' => self::sessionLifetimeMinutes(),
        ];
    }

    /** @return array{audit_logs:int,pwa_tokens:int,failed_jobs:int,backup_files:int} */
    public static function pruneExpiredOperationalData(): array
    {
        $deleted = [
            'audit_logs' => 0,
            'pwa_tokens' => 0,
            'failed_jobs' => 0,
            'backup_files' => 0,
        ];

        $deleted['audit_logs'] = SecurityAuditLog::pruneOlderThan(self::auditLogRetentionDays());

        if (Schema::hasTable('pwa_resume_tokens')) {
            $deleted['pwa_tokens'] = DB::table('pwa_resume_tokens')
                ->where('expires_at', '<', now())
                ->delete();
        }

        if (Schema::hasTable('failed_jobs')) {
            $cutoff = now()->subDays(self::failedJobsRetentionDays());
            $deleted['failed_jobs'] = DB::table('failed_jobs')
                ->where('failed_at', '<', $cutoff)
                ->delete();
        }

        $backupCutoffTs = now()->subDays(self::backupRetentionDays())->getTimestamp();
        foreach ([storage_path('app/updates/db-backups'), storage_path('app/updates/logs')] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            foreach (File::files($dir) as $file) {
                if ($file->getMTime() < $backupCutoffTs && @unlink($file->getPathname())) {
                    $deleted['backup_files']++;
                }
            }
        }

        return $deleted;
    }

    private static function int(string $key, int $default, int $min, int $max): int
    {
        try {
            $raw = Setting::get($key, null);
            if ($raw === null || $raw === '' || ! is_numeric($raw)) {
                return $default;
            }

            return max($min, min($max, (int) $raw));
        } catch (Throwable) {
            return $default;
        }
    }

    private static function bool(string $key, bool $default): bool
    {
        try {
            $raw = Setting::get($key, null);
            if ($raw === null || $raw === '') {
                return $default;
            }

            return in_array((string) $raw, ['1', 'true', 'on', 'yes'], true);
        } catch (Throwable) {
            return $default;
        }
    }

    private static function time(string $key, string $default): string
    {
        try {
            $raw = trim((string) Setting::get($key, $default));
            if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $raw)) {
                return $raw;
            }
        } catch (Throwable) {
            // Keep default when settings table is unavailable.
        }

        return $default;
    }
}
