<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use App\Support\CacheBypassSettings;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // M1 fix: generate a per-request nonce so inline scripts can be whitelisted
        // without 'unsafe-inline', which would nullify XSS protection.
        $nonce = base64_encode(random_bytes(16));
        View::share('cspNonce', $nonce);

        $response = $next($request);

        // Cloudflare/CDN bypass is configurable from Admin → Cache bypass.
        // It still defaults to the protected Omni Balance paths so old installs are safe.
        if (CacheBypassSettings::shouldBypass($request) || $response->headers->has('Set-Cookie')) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
            $response->headers->set('CDN-Cache-Control', 'no-store');
            $response->headers->set('Cloudflare-CDN-Cache-Control', 'no-store');
            $response->headers->set('Surrogate-Control', 'no-store');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', 'Fri, 01 Jan 1990 00:00:00 GMT');
            $response->headers->set('X-Accel-Expires', '0');
            $response->headers->set('Vary', trim($response->headers->get('Vary') . ', Cookie, Authorization', ', '));

            if (CacheBypassSettings::debugHeaderEnabled()) {
                $response->headers->set('X-OmniBalance-Cache-Bypass', '1');
            }
        }

        // Tell the service worker a genuine login just happened (the resume token is
        // flashed only on the immediate post-login/register response). The SW flips
        // its durable auth-intent to "in" on seeing this, so a stale "out" flag left
        // by a force-stopped logout can never force-logout a user who just logged in.
        if (session()->has('pwa_resume_token')) {
            $response->headers->set('X-PWA-Auth', 'fresh');
        }

        // Prevent clickjacking
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // Prevent MIME-type sniffing
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Enable XSS protection in older browsers
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        // Control referrer information
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // Restrict browser features
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // H1 fix: emit HSTS only over HTTPS requests so local/plain HTTP origins are not broken
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Remove PHP runtime disclosure header when supported
        $response->headers->remove('X-Powered-By');

        // M2 fix: prevent cross-origin window/frame leakage and resource embedding
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');

        // M1 fix: nonce-based CSP — 'unsafe-inline' removed from script-src.
        // CDN scripts pinned to specific SRI-hashed versions (see app.blade.php / analytics.blade.php).
        // cdn.tailwindcss.com is required for the installer wizard only.
        // 'unsafe-inline' retained on style-src only (Tailwind utility classes inject inline styles).
        //
        // script-src-attr 'unsafe-inline': the UI relies on inline event-handler
        // attributes (onclick / onchange / onsubmit) throughout the Blade views
        // (water/prayer/fasting toggles, quick-add exercise, modals, copy buttons,
        // delete confirmations, the "Send test notification" button, etc.). When a
        // nonce is present in script-src, browsers IGNORE 'unsafe-inline' for that
        // directive, so those handlers were being blocked outright — buttons did
        // nothing. script-src-attr governs event-handler attributes separately, so
        // allowing 'unsafe-inline' here re-enables them WITHOUT weakening the nonce
        // gate on inline <script> elements (the primary XSS vector, still protected).
        $turnstileEnabled = \App\Models\Setting::getBool('turnstile_enabled', false)
            && !empty(\App\Models\Setting::getValue('turnstile_site_key') ?: config('services.turnstile.site_key', ''));
        $turnstileScriptSrc = $turnstileEnabled ? ' https://challenges.cloudflare.com' : '';
        $turnstileFrameSrc = $turnstileEnabled ? " frame-src 'self' https://challenges.cloudflare.com;" : '';
        $installerScriptSrc = $request->is('install*') ? ' https://cdn.tailwindcss.com' : '';

        $response->headers->set('Content-Security-Policy',
            "default-src 'self'; " .
            "script-src 'self' 'nonce-{$nonce}' https://cdn.jsdelivr.net{$installerScriptSrc}{$turnstileScriptSrc}; " .
            "script-src-attr 'unsafe-inline'; " .
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
            "font-src 'self' https://fonts.gstatic.com; " .
            "img-src 'self' data: blob:; " .
            "connect-src 'self'; " .
            "frame-ancestors 'self'; " .
            "base-uri 'self'; " .
            "object-src 'none'; " .
            $turnstileFrameSrc .
            "worker-src 'self' blob:; " .
            "manifest-src 'self';"
        );

        return $response;
    }
}
