<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\CheckAccountRevocation;
use App\Http\Middleware\CheckInstallation;
use App\Http\Middleware\EnsureAdminMfaEnrolled;
use App\Http\Middleware\EnsureInstallerAuthorized;
use App\Http\Middleware\EnsurePhoneProvided;
use App\Http\Middleware\IsAdmin;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetUserTimezone;
use App\Http\Middleware\SecurityHeaders;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Register aliases
        $middleware->alias([
            'check.installation'   => CheckInstallation::class,
            'installer.check'      => CheckInstallation::class,
            'installer.authorized' => EnsureInstallerAuthorized::class,
            'is_admin'             => IsAdmin::class,
            'admin.mfa'            => EnsureAdminMfaEnrolled::class,
            'phone.provided'       => EnsurePhoneProvided::class,
            'set.locale'           => SetLocale::class,
            'set.timezone'         => SetUserTimezone::class,
        ]);

        $trustedProxiesRaw = trim((string) ($_ENV['TRUSTED_PROXIES'] ?? $_SERVER['TRUSTED_PROXIES'] ?? ''));
        if ($trustedProxiesRaw === '' && is_readable(dirname(__DIR__) . '/.env')) {
            $envLines = @file(dirname(__DIR__) . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($envLines as $envLine) {
                $trimmedLine = trim($envLine);
                if ($trimmedLine === '' || str_starts_with($trimmedLine, '#')) {
                    continue;
                }
                if (preg_match('/^TRUSTED_PROXIES\s*=\s*(.*)$/', $trimmedLine, $m) === 1) {
                    $trustedProxiesRaw = trim($m[1], " \t\n\r\0\x0B\"'");
                    break;
                }
            }
        }
        if ($trustedProxiesRaw === '*') {
            $middleware->trustProxies(at: '*');
        } else {
            // Always trust local loopback proxies (Cloudflare Tunnels, local Nginx-to-Apache)
            // plus any explicitly configured TRUSTED_PROXIES CIDRs/IPs.
            $extraProxies = $trustedProxiesRaw !== ''
                ? array_values(array_filter(array_map('trim', explode(',', $trustedProxiesRaw))))
                : [];
            $proxies = array_values(array_unique(array_merge(['127.0.0.1', '::1'], $extraProxies)));
            $middleware->trustProxies(at: $proxies);
        }

        // Append to web group: timezone + revocation kill-switch + security headers on every response
        $middleware->appendToGroup('web', [
            SetUserTimezone::class,
            CheckAccountRevocation::class,
            SecurityHeaders::class,
        ]);

        // Exempt logout from CSRF verification. In the installed PWA the logout
        // form can be submitted from a page that was served (or cache-warmed) with
        // a CSRF token that no longer matches the current session cookie token —
        // producing a 419 "page expired" on logout. Logout is a low-risk action to
        // exempt (worst case: a forged request logs the user out, exposing nothing),
        // so dropping CSRF here removes the 419 without weakening real protection.
        $middleware->validateCsrfTokens(except: [
            'logout',
            // The resume token carries its own high-entropy, single-use credential
            // and runs with no session yet, so there is no CSRF token to send.
            'pwa/resume',
            'api/webhooks/oneid',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

// Mode-aware public path resolution (Mode A public/, Mode B root, or Mode C sibling public_html)
$app->usePublicPath(
    defined('OMNIBALANCE_PUBLIC_PATH')
        ? constant('OMNIBALANCE_PUBLIC_PATH')
        : (is_dir(dirname(__DIR__).'/public') ? dirname(__DIR__).'/public' : dirname(__DIR__))
);

return $app;
