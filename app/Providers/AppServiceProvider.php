<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use App\Models\Setting;
use App\Support\MailConfig;
use App\Support\WebPushConfig;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        if (defined('OMNIBALANCE_PUBLIC_PATH')) {
            $this->app->usePublicPath((string) constant('OMNIBALANCE_PUBLIC_PATH'));
        }

        // Before installation the database is not configured yet (the .env still
        // carries the placeholder DB_USERNAME from .env.example). The default
        // SESSION_DRIVER=database would make StartSession hit the DB on the very
        // first request and throw a 1045 "Access denied" 500 — before the
        // CheckInstallation middleware can redirect to the installer. Force
        // file/array based drivers until the install marker exists so the
        // installer pages render without any DB access.
        if (!file_exists(storage_path('installed'))) {
            config([
                'session.driver' => 'file',
                'cache.default'  => 'file',
                'queue.default'  => 'sync',
            ]);
        }
    }

    public function boot(): void
    {
        RateLimiter::for('installer', function (Request $request) {
            return Limit::perMinutes(15, 5)->by($request->ip());
        });

        // Fix DomPDF public path to match active deployment mode (Mode A/B/C)
        config(['dompdf.public_path' => public_path()]);

        if (! $this->app->runningInConsole() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        config(['session.same_site' => 'lax']);
        config(['session.secure' => str_starts_with((string) config('app.url'), 'https')]);

        $sessionDriver = env('SESSION_DRIVER', 'database');
        if (file_exists(storage_path('installed'))) {
            try {
                if ($sessionDriver === 'database' && ! Schema::hasTable('sessions')) {
                    $sessionDriver = 'cookie';
                }
            } catch (\Throwable) {
                $sessionDriver = 'cookie';
            }
        } else {
            $sessionDriver = 'file';
        }

        $configuredLifetime = (int) (Setting::get('session_lifetime_minutes') ?: 10080);
        config([
            'session.lifetime'        => max(15, min(525600, $configuredLifetime)),
            'session.expire_on_close' => false,
            'session.driver'          => $sessionDriver,
        ]);

        // Apply the admin-configured SMTP settings (stored in the settings table)
        // over the .env defaults, so mail can be configured entirely from the UI.
        $this->applyMailSettingsFromDatabase();

        // Apply the admin-generated VAPID push keys (settings table) over the
        // .env defaults, so push notifications can be enabled entirely from the
        // admin panel without editing .env or running an artisan command.
        $this->applyWebPushSettingsFromDatabase();
    }

    /**
     * Load SMTP settings saved by the admin and push them into the mail config at
     * runtime. Guarded so it never breaks boot before install or when the DB/table
     * is unavailable — in those cases we silently keep the .env mail config.
     */
    private function applyMailSettingsFromDatabase(): void
    {
        if (!file_exists(storage_path('installed'))) {
            return;
        }

        try {
            if (!Schema::hasTable('settings')) {
                return;
            }

            $settings = Setting::whereIn('key', MailConfig::keys())->pluck('value', 'key')->all();
            if (! empty($settings['mail_password'])) {
                $settings['mail_password'] = Setting::getSecret('mail_password');
            }

            // Only override if an SMTP host has actually been configured.
            if (empty($settings['mail_host'])) {
                return;
            }

            config(MailConfig::toConfigArray($settings));
        } catch (\Throwable $e) {
            // Fall back to .env mail configuration.
        }
    }

    /**
     * Load VAPID keys saved by the admin and push them into the webpush config at
     * runtime. Guarded so it never breaks boot before install or when the DB/table
     * is unavailable — in those cases we silently keep the .env webpush config.
     */
    private function applyWebPushSettingsFromDatabase(): void
    {
        if (!file_exists(storage_path('installed'))) {
            return;
        }

        try {
            if (!Schema::hasTable('settings')) {
                return;
            }

            $settings = Setting::whereIn('key', WebPushConfig::keys())->pluck('value', 'key')->all();

            // Only override if a key pair has actually been generated.
            if (empty($settings['vapid_public_key']) || empty($settings['vapid_private_key'])) {
                return;
            }

            config(WebPushConfig::toConfigArray($settings));
        } catch (\Throwable $e) {
            // Fall back to .env webpush configuration.
        }
    }
}