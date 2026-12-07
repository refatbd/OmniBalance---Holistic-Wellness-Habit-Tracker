# OmniBalance Cron / PHP-FPM Audit

## Result

The project had the same unsafe URL-cron pattern found in the other audited Laravel projects.

The original `/cron/run` route called:

```php
Artisan::call('schedule:run');
```

inside the HTTP request. Therefore a curl/wget request could keep one PHP-FPM worker occupied while Laravel performed database scans, sent Web Push notifications, or ran backups.

## Confirmed risks

1. **Scheduler executed inside PHP-FPM**
   - File: `routes/web.php`
   - The request did not return until `schedule:run` completed.

2. **Synchronous notification work ran during that web request**
   - File: `routes/console.php`
   - Water reminders, low-stock alerts, and item reminders query users/items and send Web Push notifications synchronously.
   - A slow push provider or large user/item set could make the web cron request long-running.

3. **No outer full-run lock**
   - Repeated cron requests could start multiple scheduler ticks.

4. **No per-task overlap protection**
   - The three every-minute callback events did not use named `withoutOverlapping()` locks.
   - Backup tasks also lacked overlap protection.

5. **Generated curl command was incomplete**
   - It had no connection timeout, no total timeout, and used the old `X-Cron-Token` header.

6. **Generated plain URL exposed the token**
   - The admin panel offered `?token=...`, which can appear in access logs and proxy/CDN logs.

7. **No safe wget command was generated**
   - The UI did not provide a complete timeout/retry-protected wget alternative.

## Fix architecture

The new URL-cron flow is:

```text
curl/wget request
→ Authorization Bearer token validation
→ short duplicate-launch gate
→ detached PHP CLI process
→ immediate HTTP 202 response
→ php artisan cron:run
→ full scheduler tick outside PHP-FPM
```

The endpoint no longer executes scheduler work itself.

## Protections added

- `CronRunController` for the safe HTTP bridge.
- `BackgroundArtisan` with `exec`, `proc_open`, and `shell_exec` fallbacks.
- Explicit `HTTP 503` when safe detached execution is unavailable.
- Dynamic/configurable PHP CLI binary with Webuzo auto-detection.
- `cron:run` command with an outer cache lock.
- Named `withoutOverlapping()` locks for every-minute reminder tasks.
- Overlap protection for backup tasks.
- Bearer-token authentication for newly generated commands.
- Legacy `X-Cron-Token` and query-token support retained only for migration.
- No-store/no-cache/CDN-bypass headers on every cron response.
- Copy-ready curl and wget commands with timeout, retry, and output handling.
- Background output in `storage/logs/background-artisan.log`.

## Copy-ready URL cron

The admin panel now generates a command in this form:

```cron
* * * * * curl -fsS --connect-timeout 10 --max-time 20 -o /dev/null -H "Authorization: Bearer YOUR_TOKEN" "https://your-domain.com/cron/run" > /dev/null 2>&1
```

## Deployment

```bash
cd /path/to/OmniBalance
/usr/local/apps/php84/bin/php artisan optimize:clear
```

Optional Webuzo `.env` override:

```env
PHP_CLI_BINARY=/usr/local/apps/php84/bin/php
```

Then open Admin → Global Settings → Cron Job Setup and copy exactly one method.
Do not enable PHP CLI, curl, and wget simultaneously.

## Test

```bash
curl -sS --connect-timeout 10 --max-time 20 -o /dev/null \
  -w 'HTTP status: %{http_code}\n' \
  -H "Authorization: Bearer YOUR_TOKEN" \
  "https://your-domain.com/cron/run"
```

Expected:

```text
HTTP status: 202
```

Background log:

```bash
tail -n 100 storage/logs/background-artisan.log
```

Expected output includes:

```text
Cron maintenance started ...
Cron maintenance complete.
```

## Validation performed

All 131 PHP files passed `php -l` syntax validation. The full Laravel test suite could not be run because the uploaded archive does not include `vendor/`.
