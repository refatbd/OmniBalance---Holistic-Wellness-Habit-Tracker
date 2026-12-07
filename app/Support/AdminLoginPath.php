<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

class AdminLoginPath
{
    public const DEFAULT_PATH = 'secret-admin-portal';
    public const SETTING_KEY = 'admin_login_path';
    public const RETIRED_KEY = 'retired_admin_login_paths';

    public const RESERVED_PATHS = [
        'admin', 'admin/login', 'admin/logout', 'login', 'register', 'logout',
        'forgot-password', 'reset-password', 'email', 'dashboard', 'items',
        'foods', 'activities', 'analytics', 'goals', 'journal', 'profile',
        'install', 'cron', 'auth', 'api', 'pwa', 'up', 'push-subscriptions',
        'livewire', 'storage', 'update-progress', 'build', 'assets', 'sanctum',
    ];

    public static function currentPath(): string
    {
        try {
            $path = trim((string) Setting::get(self::SETTING_KEY, self::DEFAULT_PATH), '/');

            return $path !== '' ? strtolower($path) : self::DEFAULT_PATH;
        } catch (Throwable) {
            return self::DEFAULT_PATH;
        }
    }

    /** @return array<int, string> */
    public static function retiredPaths(): array
    {
        try {
            $raw = (string) Setting::get(self::RETIRED_KEY, '[]');
            $decoded = json_decode($raw, true);

            return is_array($decoded)
                ? array_values(array_unique(array_filter(array_map(
                    static fn ($v): string => strtolower(trim((string) $v, '/')),
                    $decoded
                ))))
                : [];
        } catch (Throwable) {
            return [];
        }
    }

    public static function hasCollision(string $candidate): bool
    {
        $normalized = strtolower(trim($candidate, '/'));
        if ($normalized === '' || str_contains($normalized, '..')) {
            return true;
        }

        $firstSegment = explode('/', $normalized)[0];
        if (in_array($normalized, self::RESERVED_PATHS, true) || in_array($firstSegment, self::RESERVED_PATHS, true)) {
            return true;
        }

        $current = self::currentPath();
        foreach (Route::getRoutes() as $route) {
            $uri = strtolower(trim($route->uri(), '/'));
            if ($uri === $current || $uri === 'admin/login') {
                continue;
            }
            if ($uri === $normalized || str_starts_with($uri, $normalized.'/') || str_starts_with($normalized, $uri.'/')) {
                return true;
            }
        }

        return false;
    }

    public static function updatePath(string $newPath): void
    {
        $normalized = strtolower(trim($newPath, '/'));
        $old = self::currentPath();

        if ($old !== '' && $old !== $normalized) {
            $retired = self::retiredPaths();
            if (! in_array($old, $retired, true)) {
                $retired[] = $old;
            }
            // Remove the new path if previously retired.
            $retired = array_values(array_filter($retired, static fn (string $p): bool => $p !== $normalized));
            Setting::setValue(self::RETIRED_KEY, (string) json_encode(array_slice($retired, -25)));
        }

        Setting::setValue(self::SETTING_KEY, $normalized);
    }

    public static function generateRandomPath(): string
    {
        return 'portal-'.Str::lower(Str::random(10));
    }
}
