# Modified Files

## Added

- `app/Http/Controllers/CronRunController.php`
  - Safe URL-cron controller with Bearer authentication, launch gate, HTTP 202, HTTP 503 failure handling, and no-cache headers.

- `app/Support/Cron/BackgroundArtisan.php`
  - Detached PHP CLI launcher with Webuzo PHP detection and `exec` / `proc_open` / `shell_exec` fallbacks.

- `app/Support/Cron/CronCommandGenerator.php`
  - Generates complete copy-ready PHP CLI, curl, and wget cron commands.

- `config/cron.php`
  - Cron command, PHP CLI path, lock durations, log path, and HTTP timeout defaults.

- `CRON_FPM_AUDIT.md`
  - Full findings, fixes, deployment, and test guide.

- `CHANGED_FILES.md`
  - This file.

## Modified

- `routes/web.php`
  - Replaced inline `Artisan::call('schedule:run')` route with `CronRunController`.

- `routes/console.php`
  - Added `cron:run` outer lock command.
  - Added overlap protection to backups and all every-minute reminder callbacks.

- `app/Http/Controllers/Admin/SettingController.php`
  - Injects copy-ready cron commands into the settings page.

- `resources/views/admin/settings.blade.php`
  - Replaced unsafe/incomplete cron examples with complete PHP CLI, curl, and wget commands.
  - Added safe architecture and HTTP 202/503 explanations.

- `.env.example`
  - Added PHP CLI, timeout, launch-gate, run-lock, and log configuration examples.

- `config/app.php`
  - Updated cron-secret documentation.

- `README.md`
  - Documented the PHP-FPM-safe URL-cron architecture.

- `tests/Feature/CronEndpointTest.php`
  - Updated tests for Bearer auth, detached-launch success, legacy migration support, HTTP 202, and HTTP 503 failure behavior.
