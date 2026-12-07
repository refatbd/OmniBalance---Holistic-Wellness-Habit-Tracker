# Deployment Security Probes (Post-Deploy Verification)

Run non-destructive HEAD/GET checks after deploying or upgrading Mode A, Mode B, or Mode C:

```bash
curl -sS -D - -o /dev/null https://example.com/
curl -sS -D - -o /dev/null https://example.com/.env
curl -sS -D - -o /dev/null https://example.com/composer.json
curl -sS -D - -o /dev/null https://example.com/vendor/autoload.php
curl -sS -D - -o /dev/null https://example.com/storage/logs/laravel.log
curl -sS -D - -o /dev/null https://example.com/storage/app/private/installer-token
```

Expected:
- `/` returns `HTTP 200` (or `302` to `/install` before setup).
- Every sensitive path above returns `HTTP 403` or `HTTP 404` with zero leaked secrets.
- `sw.js` and `manifest.json` carry `no-store`/`no-cache`; hashed `/build/*` assets return `HTTP 200`.
