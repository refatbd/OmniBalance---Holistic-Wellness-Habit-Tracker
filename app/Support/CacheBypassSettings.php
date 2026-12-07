<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class CacheBypassSettings
{
    /** @return array<string, string> */
    public static function pathOptions(): array
    {
        return [
            '/' => 'Homepage / welcome page',
            'login' => 'Login page',
            'register' => 'Registration page',
            'forgot-password*' => 'Forgot password',
            'reset-password*' => 'Reset password',
            'email/verify*' => 'Email verification',
            'auth/oneid/*' => 'OneID OIDC redirect & callback',
            'auth/complete-phone*' => 'Mandatory phone completion',
            'api/webhooks/oneid*' => 'OneID revocation webhook',
            'logout' => 'Logout',
            'dashboard*' => 'User dashboard',
            'profile*' => 'Profile page',
            'items*' => 'Food/items and stock pages',
            'activities*' => 'Activities / habit tracking',
            'analytics*' => 'Analytics and exports',
            'goals*' => 'Goals',
            'journal*' => 'Journal',
            'toggle-log*' => 'Consumption toggle actions',
            'toggle-water*' => 'Water tracking actions',
            'toggle-prayer*' => 'Prayer tracking actions',
            'log-weight*' => 'Weight logging actions',
            'log-exercise*' => 'Exercise logging actions',
            'update-metrics*' => 'Daily metric updates',
            'push-subscriptions*' => 'PWA push subscription endpoint',
            'pwa/resume*' => 'PWA auth resume endpoint',
            'cron/run*' => 'Secure cron endpoint',
            'update-progress/*' => 'System updater live progress JSON',
            'admin*' => 'Admin panel',
            'users*' => 'Admin user management',
            'install*' => 'Installer',
            'sw.js' => 'PWA service worker',
            'manifest*' => 'PWA manifest',
        ];
    }

    /** @return array<int, string> */
    public static function defaultPaths(): array
    {
        return array_keys(self::pathOptions());
    }

    /** @return array{enabled:bool,bypass_authenticated:bool,bypass_session_cookies:bool,debug_header:bool,default_paths:array<int,string>,custom_paths:string} */
    public static function get(): array
    {
        return [
            'enabled' => self::bool('cache_bypass_enabled', true),
            'bypass_authenticated' => self::bool('cache_bypass_authenticated', true),
            'bypass_session_cookies' => self::bool('cache_bypass_session_cookies', true),
            'debug_header' => self::bool('cache_bypass_debug_header', false),
            'default_paths' => self::jsonArray('cache_bypass_default_paths', self::defaultPaths()),
            'custom_paths' => (string) Setting::get('cache_bypass_custom_paths', "livewire/*\napi/*"),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function save(array $data): void
    {
        self::set('cache_bypass_enabled', ! empty($data['enabled']) ? '1' : '0');
        self::set('cache_bypass_authenticated', ! empty($data['bypass_authenticated']) ? '1' : '0');
        self::set('cache_bypass_session_cookies', ! empty($data['bypass_session_cookies']) ? '1' : '0');
        self::set('cache_bypass_debug_header', ! empty($data['debug_header']) ? '1' : '0');

        $selected = array_values(array_filter((array) ($data['default_paths'] ?? []), fn ($path) => is_string($path) && $path !== ''));
        $allowed = array_keys(self::pathOptions());
        $selected = array_values(array_intersect($selected, $allowed));
        self::set('cache_bypass_default_paths', (string) json_encode($selected, JSON_UNESCAPED_SLASHES));

        self::set('cache_bypass_custom_paths', self::cleanPatterns((string) ($data['custom_paths'] ?? '')));
    }

    public static function shouldBypass(Request $request): bool
    {
        try {
            $settings = self::get();
            if (! $settings['enabled']) {
                return false;
            }

            if (self::isStaticAsset($request)) {
                return false;
            }

            if (! $request->isMethodCacheable()) {
                return true;
            }

            if ($settings['bypass_authenticated'] && $request->user() !== null) {
                return true;
            }

            if ($settings['bypass_session_cookies'] && self::hasSessionCookie($request)) {
                return true;
            }

            $adminLoginPath = trim((string) Setting::get('admin_login_path', 'secret-admin-portal'), '/');
            $patterns = array_merge(
                $settings['default_paths'],
                $adminLoginPath !== '' ? [$adminLoginPath . '*'] : [],
                self::splitPatterns($settings['custom_paths'])
            );

            return self::pathMatches($request, $patterns);
        } catch (Throwable) {
            if (self::isStaticAsset($request)) {
                return false;
            }

            return ! $request->isMethodCacheable()
                || self::pathMatches($request, ['/', 'login', 'register', 'auth/*', 'api/webhooks/oneid*', 'dashboard*', 'profile*', 'items*', 'analytics*', 'admin*', 'users*']);
        }
    }

    public static function debugHeaderEnabled(): bool
    {
        try {
            return self::bool('cache_bypass_debug_header', false);
        } catch (Throwable) {
            return false;
        }
    }

    private static function isStaticAsset(Request $request): bool
    {
        return $request->is(
            'build/*',
            'assets/*',
            'favicon.ico',
            'robots.txt',
            'sitemap.xml',
            'storage/*',
        );
    }

    /** @return array<int, string> */
    public static function splitPatterns(string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $value) ?: [])));
    }

    private static function cleanPatterns(string $value): string
    {
        return implode("\n", array_values(array_unique(self::splitPatterns($value))));
    }

    /** @param array<int, string> $patterns */
    private static function pathMatches(Request $request, array $patterns): bool
    {
        $path = trim($request->path(), '/');
        $path = $path === '' ? '/' : $path;

        foreach ($patterns as $pattern) {
            $pattern = trim((string) $pattern);
            if ($pattern === '') {
                continue;
            }

            $pattern = trim($pattern, '/');
            $pattern = $pattern === '' ? '/' : $pattern;

            if ($pattern === '/' && $path === '/') {
                return true;
            }

            if (Str::is($pattern, $path) || Str::is($pattern, '/' . $path)) {
                return true;
            }
        }

        return false;
    }

    private static function hasSessionCookie(Request $request): bool
    {
        $sessionCookie = strtolower((string) config('session.cookie'));
        foreach ($request->cookies->keys() as $name) {
            $lower = strtolower((string) $name);
            if ($sessionCookie !== '' && hash_equals($sessionCookie, $lower)) {
                return true;
            }
            if (str_contains($lower, 'laravel_session') || str_contains($lower, 'remember_web_') || str_contains($lower, 'xsrf-token')) {
                return true;
            }
        }

        return false;
    }

    private static function bool(string $key, bool $default): bool
    {
        $value = Setting::get($key, $default ? '1' : '0');
        return in_array((string) $value, ['1', 'true', 'on', 'yes'], true);
    }

    /** @param array<int, string> $default @return array<int, string> */
    private static function jsonArray(string $key, array $default): array
    {
        $raw = Setting::get($key, null);
        if ($raw === null || $raw === '') {
            return $default;
        }

        $decoded = json_decode((string) $raw, true);
        if (! is_array($decoded)) {
            return $default;
        }

        return array_values(array_filter($decoded, 'is_string'));
    }

    private static function set(string $key, string $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
