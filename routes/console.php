<?php

use App\Models\ConsumptionLog;
use App\Models\Item;
use App\Models\User;
use App\Notifications\DailyReminder;
use App\Notifications\ItemReminder;
use App\Notifications\LowStockAlert;
use App\Support\Cron\SchedulerHealth;
use App\Support\OperationalSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Protected cron runner
|--------------------------------------------------------------------------
| URL cron launches this command in detached low-priority PHP CLI. Direct
| server cron may call it as well. The outer lock prevents two full scheduler
| ticks from running at the same time.
|--------------------------------------------------------------------------
*/
Artisan::command('cron:run {--force : Ignore the outer cron-run lock} {--manual : Record manual test tick instead of unattended scheduler heartbeat}', function () {
    $seconds = max(60, (int) config('cron.run_lock_seconds', 1800));
    $key = 'omnibalance:cron-run:'.sha1(base_path());
    $lock = null;
    $acquired = false;
    $isManual = (bool) $this->option('manual');

    if (! $this->option('force')) {
        try {
            $lock = Cache::lock($key, $seconds);
            $acquired = $lock->get();
        } catch (Throwable $e) {
            Log::error('Cron run lock is unavailable.', ['exception' => $e]);
            $this->error('Cron cannot start because the cache lock is unavailable.');

            return 1;
        }
    }

    if (! $this->option('force') && ! $acquired) {
        $this->line('Cron maintenance already running; skipped.');
        Log::info('Cron maintenance skipped because the run lock is active.');

        return 0;
    }

    $previousManual = (bool) config('cron.manual_tick', false);
    config(['cron.manual_tick' => $isManual]);

    try {
        $this->line('Cron maintenance started at '.now()->toDateTimeString().($isManual ? ' [manual]' : '').'.');
        Log::info('Cron maintenance started.', ['source' => $isManual ? 'manual' : 'cron:run']);

        $status = Artisan::call('schedule:run');
        $output = trim(Artisan::output());
        if ($output !== '') {
            $this->line($output);
        }

        if ($status !== 0) {
            Log::error('Cron maintenance failed.', ['exit_code' => $status]);
            $this->error('Scheduler exited with code '.$status.'.');

            return $status;
        }

        $this->line('Cron maintenance complete.');
        Log::info('Cron maintenance completed.');

        return 0;
    } catch (Throwable $e) {
        Log::error('Cron maintenance crashed.', ['exception' => $e]);
        $this->error($e->getMessage());

        return 1;
    } finally {
        config(['cron.manual_tick' => $previousManual]);
        if ($acquired && $lock !== null) {
            $lock->release();
        }
    }
})->purpose('Run one overlap-protected scheduler tick outside PHP-FPM');

/*
|--------------------------------------------------------------------------
| Scheduler Heartbeat (runs every tick, even when no business jobs are due)
|--------------------------------------------------------------------------
*/
Schedule::call(function () {
    $isManual = (bool) config('cron.manual_tick', false);
    app(SchedulerHealth::class)->recordTick($isManual, $isManual ? 'manual' : 'schedule');
})
    ->name('omnibalance:heartbeat')
    ->everyMinute()
    ->evenInMaintenanceMode();

/*
|--------------------------------------------------------------------------
| Zero-Idle Guarded Queue Worker
|--------------------------------------------------------------------------
| Spawns `queue:work --stop-when-empty` ONLY when runnable jobs (unreserved
| due jobs OR expired reservations) exist on the configured database queue.
|--------------------------------------------------------------------------
*/
Schedule::command('queue:work --stop-when-empty --max-time=50 --timeout=60 --tries=3 --memory=128')
    ->name('omnibalance:queue-worker')
    ->everyMinute()
    ->when(function () {
        $default = (string) config('queue.default', 'sync');
        if ($default === 'sync') {
            return false;
        }

        if ($default !== 'database') {
            return true;
        }

        $connection = config('queue.connections.database.connection') ?: config('database.default');
        $table = (string) config('queue.connections.database.table', 'jobs');
        $queue = (string) config('queue.connections.database.queue', 'default');
        $retryAfter = max(65, (int) config('queue.connections.database.retry_after', 90));

        if (! Schema::connection($connection)->hasTable($table)) {
            return false;
        }

        $nowTs = time();

        return DB::connection($connection)
            ->table($table)
            ->where('queue', $queue)
            ->where('available_at', '<=', $nowTs)
            ->where(function ($q) use ($nowTs, $retryAfter) {
                $q->whereNull('reserved_at')
                  ->orWhere('reserved_at', '<=', $nowTs - $retryAfter);
            })
            ->exists();
    })
    ->withoutOverlapping(5)
    ->runInBackground();

/*
|--------------------------------------------------------------------------
| Daily automated backup
|--------------------------------------------------------------------------
*/
if (class_exists(\Spatie\Backup\BackupServiceProvider::class)) {
    Schedule::command('backup:run --only-db')
        ->dailyAt(OperationalSettings::backupRunTime())
        ->withoutOverlapping(180)
        ->appendOutputTo(storage_path('logs/backup.log'));

    Schedule::command('backup:clean')
        ->dailyAt(OperationalSettings::backupCleanTime())
        ->withoutOverlapping(180)
        ->appendOutputTo(storage_path('logs/backup.log'));
}

/*
|--------------------------------------------------------------------------
| Automated Retention & Hygiene Pruning (Control 36)
|--------------------------------------------------------------------------
*/
Artisan::command('omnibalance:prune-operational-data', function () {
    $result = OperationalSettings::pruneExpiredOperationalData();
    $this->info('Pruned audit_logs=' . $result['audit_logs'] . ', pwa_tokens=' . $result['pwa_tokens'] . ', failed_jobs=' . $result['failed_jobs'] . ', backup_files=' . $result['backup_files']);

    return 0;
})->purpose('Prune expired audit logs, PWA tokens, failed jobs, and stale backup archives according to configured retention days');

Artisan::command('omnibalance:stage-public {target : Absolute or relative path to the public_html web root}', function (string $target) {
    $sourcePublic = base_path('public');
    $dest = str_starts_with($target, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $target)
        ? $target
        : base_path($target);

    if (! is_dir($dest) && ! @mkdir($dest, 0775, true) && ! is_dir($dest)) {
        $this->error("Could not create destination public directory: {$dest}");

        return 1;
    }

    foreach (['index.php', '.htaccess', 'manifest.json', 'robots.txt', 'sw.js', 'favicon.ico'] as $file) {
        if (is_file($sourcePublic . DIRECTORY_SEPARATOR . $file)) {
            copy($sourcePublic . DIRECTORY_SEPARATOR . $file, $dest . DIRECTORY_SEPARATOR . $file);
        }
    }

    foreach (['build', 'assets'] as $dir) {
        if (is_dir($sourcePublic . DIRECTORY_SEPARATOR . $dir)) {
            \Illuminate\Support\Facades\File::copyDirectory($sourcePublic . DIRECTORY_SEPARATOR . $dir, $dest . DIRECTORY_SEPARATOR . $dir);
        }
    }

    file_put_contents($dest . DIRECTORY_SEPARATOR . '.omnibalance-root', base_path() . PHP_EOL);
    @chmod($dest . DIRECTORY_SEPARATOR . '.omnibalance-root', 0640);
    $this->info("Staged public assets and dynamic Mode C entrypoint to {$dest}");

    return 0;
})->purpose('Publish public_html files cleanly when hosting OmniBalance outside the web root (Mode C)');

Schedule::command('omnibalance:prune-operational-data')
    ->dailyAt('03:15')
    ->when(fn () => OperationalSettings::autoPruneEnabled())
    ->withoutOverlapping(60);

/*
|--------------------------------------------------------------------------
| Automated water reminders (Chunked + Zero N+1 + Throttled)
|--------------------------------------------------------------------------
*/
Schedule::call(function () {
    User::where('is_suspended', false)
        ->whereNotNull('water_reminder_interval')
        ->whereHas('pushSubscriptions')
        ->chunkById(OperationalSettings::schedulerChunkSize(), function ($users) {
            foreach ($users as $user) {
                $tz = $user->timezone ?: config('app.timezone', 'UTC');
                $userTime = Carbon::now($tz);
                $isBedtime = $userTime->hour >= 22 || $userTime->hour < 8;

                if ($isBedtime && ! $user->receive_bedtime_notifications) {
                    continue;
                }

                $lastReminder = $user->last_water_reminder_at
                    ? Carbon::parse($user->last_water_reminder_at)
                    : null;
                $interval = (int) $user->water_reminder_interval;

                if ($interval > 0 && (! $lastReminder || $lastReminder->diffInMinutes(now()) >= $interval)) {
                    $user->notify(new DailyReminder());
                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['last_water_reminder_at' => now()]);
                    usleep(10000);
                }
            }
            unset($users);
            gc_collect_cycles();
        });
})
    ->name('omnibalance:water-reminders')
    ->everyMinute()
    ->withoutOverlapping(10);

/*
|--------------------------------------------------------------------------
| Automated low-stock alerts (Chunked + Zero N+1 + Throttled)
|--------------------------------------------------------------------------
*/
Schedule::call(function () {
    $cooldownHours = OperationalSettings::lowStockCooldownHours();
    Item::with('user')
        ->where('is_active', true)
        ->whereColumn('stock', '<=', 'low_stock_threshold')
        ->whereHas('user', fn ($q) => $q->where('is_suspended', false)->whereHas('pushSubscriptions'))
        ->chunkById(OperationalSettings::schedulerChunkSize(), function ($items) use ($cooldownHours) {
            foreach ($items as $item) {
                $user = $item->user;
                if (! $user) {
                    continue;
                }

                $lastAlert = $item->last_low_stock_alert_at
                    ? Carbon::parse($item->last_low_stock_alert_at)
                    : null;

                if (! $lastAlert || $lastAlert->diffInHours(now()) >= $cooldownHours) {
                    $user->notify(new LowStockAlert($item));
                    DB::table('items')
                        ->where('id', $item->id)
                        ->update(['last_low_stock_alert_at' => now()]);
                    usleep(10000);
                }
            }
            unset($items);
            gc_collect_cycles();
        });
})
    ->name('omnibalance:low-stock-alerts')
    ->everyMinute()
    ->withoutOverlapping(10);

/*
|--------------------------------------------------------------------------
| Automated item / medication reminders (Chunked + Index-friendly + Zero N+1)
|--------------------------------------------------------------------------
*/
Schedule::call(function () {
    Item::with('user')
        ->where('is_active', true)
        ->whereNotNull('reminder_time')
        ->whereHas('user', fn ($q) => $q->where('is_suspended', false)->whereHas('pushSubscriptions'))
        ->chunkById(OperationalSettings::schedulerChunkSize(), function ($items) {
            $dueCandidates = [];
            $userDates = [];

            foreach ($items as $item) {
                $user = $item->user;
                if (! $user) {
                    continue;
                }

                $tz = $user->timezone ?: config('app.timezone', 'UTC');
                $userNow = Carbon::now($tz);
                $today = $userNow->toDateString();

                if ($userNow->format('H:i') !== Carbon::parse($item->reminder_time)->format('H:i')) {
                    continue;
                }

                if ($item->last_reminder_at
                    && Carbon::parse($item->last_reminder_at)->setTimezone($tz)->toDateString() === $today) {
                    continue;
                }

                $dueCandidates[] = ['item' => $item, 'user' => $user, 'today' => $today];
                $userDates[$today][$user->id] = true;
            }

            if ($dueCandidates === []) {
                unset($items);
                gc_collect_cycles();

                return;
            }

            // Batch lookup using the indexed (user_id, item_id, consumed_date) columns directly.
            $loggedLookup = [];
            foreach ($userDates as $dateStr => $userIdSet) {
                $logs = ConsumptionLog::query()
                    ->where('consumed_date', $dateStr)
                    ->whereIn('user_id', array_keys($userIdSet))
                    ->get(['user_id', 'item_id']);

                foreach ($logs as $log) {
                    $loggedLookup[$dateStr.':'.$log->user_id.':'.$log->item_id] = true;
                }
            }

            foreach ($dueCandidates as $candidate) {
                $item = $candidate['item'];
                $user = $candidate['user'];
                $dateStr = $candidate['today'];

                if (isset($loggedLookup[$dateStr.':'.$user->id.':'.$item->id])) {
                    continue;
                }

                $user->notify(new ItemReminder($item));
                DB::table('items')
                    ->where('id', $item->id)
                    ->update(['last_reminder_at' => now()]);
                usleep(10000);
            }

            unset($items, $dueCandidates, $userDates, $loggedLookup);
            gc_collect_cycles();
        });
})
    ->name('omnibalance:item-reminders')
    ->everyMinute()
    ->withoutOverlapping(10);
