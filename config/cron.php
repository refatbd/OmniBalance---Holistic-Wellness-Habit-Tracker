<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Safe URL-cron bridge
    |--------------------------------------------------------------------------
    |
    | A curl/wget hit must never execute the Laravel scheduler inside PHP-FPM.
    | The endpoint authenticates, applies a short launch gate, starts this CLI
    | command in a detached low-priority process, and immediately returns HTTP 202.
    |
    */
    'command' => env('CRON_ARTISAN_COMMAND', 'cron:run'),

    // Optional explicit PHP CLI path. Webuzo example:
    // /usr/local/apps/php84/bin/php
    'php_binary' => env('PHP_CLI_BINARY', ''),

    // Relative paths are resolved from the project root.
    'background_log' => env('CRON_BACKGROUND_LOG', 'storage/logs/background-artisan.log'),

    // 50s default gate avoids duplicate launches within a 1-minute cron tick.
    'launch_gate_seconds' => max(5, (int) env('CRON_LAUNCH_GATE_SECONDS', 50)),
    'run_lock_seconds' => max(60, (int) env('CRON_RUN_LOCK_SECONDS', 1800)),

    // Opt-in cpulimit wrapper (disabled by default: cpulimit crashes with SIGSEGV on some shared hosts).
    'use_cpulimit' => (bool) env('CRON_USE_CPULIMIT', false),
    'cpulimit_percent' => max(5, min(100, (int) env('CRON_CPULIMIT_PERCENT', 20))),

    // Scheduler health defaults (overridable in Admin Settings UI).
    'cadence_seconds' => max(30, (int) env('CRON_CADENCE_SECONDS', 60)),
    'grace_seconds' => max(15, (int) env('CRON_GRACE_SECONDS', 90)),

    // Manual execution marker inside a single CLI scheduler process.
    'manual_tick' => false,

    // Copy-ready curl/wget defaults shown in the admin panel.
    'http_connect_timeout' => max(1, (int) env('CRON_HTTP_CONNECT_TIMEOUT', 10)),
    'http_max_time' => max(5, (int) env('CRON_HTTP_MAX_TIME', 20)),
];
