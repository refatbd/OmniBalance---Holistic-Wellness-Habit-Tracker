<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\MailConfig;
use App\Support\SecurityAuditLogger;
use App\Support\WebPushConfig;
use App\Support\Cron\CronCommandGenerator;
use App\Support\Cron\SchedulerHealth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\VAPID;

class SettingController extends Controller
{
    public function index(CronCommandGenerator $cronCommandGenerator, SchedulerHealth $health)
    {
        $appName           = Setting::get('app_name', 'Nutrition Tracker');
        $enableRegistration = Setting::get('enable_registration', '1');

        // M12 fix: pass URL and token separately so the token is not embedded in server-logged URLs
        $cronSecret      = config('app.cron_secret');
        $cronBaseUrl     = route('cron.run');
        $cronCommands    = $cronCommandGenerator->commands();
        $schedulerHealth = $health->status(null, auth()->user()?->timezone ?: config('app.timezone'));

        // SMTP settings (never expose raw decrypted password back into HTML)
        $mail = Setting::whereIn('key', MailConfig::keys())->pluck('value', 'key');
        $mail['has_mail_password'] = Setting::getSecret('mail_password') !== '';
        $mail['mail_password'] = '';

        $vapidPublicKey = Setting::get('vapid_public_key', '');

        $oneid = [
            'oneid_enabled'             => Setting::getBool('oneid_enabled', false),
            'auth_strategy'             => Setting::getValue('auth_strategy', 'local_only'),
            'oneid_auto_redirect'       => Setting::getBool('oneid_auto_redirect', false),
            'oneid_base_url'            => Setting::getValue('oneid_base_url', ''),
            'oneid_client_id'           => Setting::getValue('oneid_client_id', ''),
            'has_oneid_secret'          => Setting::getSecret('oneid_client_secret') !== '',
            'oneid_redirect_uri'        => Setting::getValue('oneid_redirect_uri', url('/auth/oneid/callback')),
            'oneid_sync_local_to_oneid' => Setting::getBool('oneid_sync_local_to_oneid', false),
            'oneid_login_title'         => Setting::getValue('oneid_login_title', ''),
            'oneid_login_subtitle'      => Setting::getValue('oneid_login_subtitle', ''),
            'oneid_btn_text'            => Setting::getValue('oneid_btn_text', ''),
            'admin_login_path'          => \App\Support\AdminLoginPath::currentPath(),
            'admin_mfa_required'        => Setting::getBool('admin_mfa_required', true),
            'cloudflare_geoip_enabled'  => Setting::getBool('cloudflare_geoip_enabled', true),
            'require_phone_completion'  => Setting::getBool('require_phone_completion', true),
            'block_disposable_emails'   => Setting::getBool('block_disposable_emails', true),
            'blocked_email_domains'     => Setting::getValue('blocked_email_domains', ''),
            'turnstile_enabled'         => Setting::getBool('turnstile_enabled', false),
            'turnstile_site_key'        => Setting::getValue('turnstile_site_key', ''),
            'has_turnstile_secret'      => Setting::getSecret('turnstile_secret_key') !== '',
            'turnstile_theme'           => Setting::getValue('turnstile_theme', 'auto'),
        ];

        return view('admin.settings', compact(
            'appName', 'enableRegistration', 'cronBaseUrl', 'cronSecret', 'cronCommands', 'mail', 'vapidPublicKey', 'oneid', 'schedulerHealth'
        ));
    }

    public function schedulerHealth(SchedulerHealth $health)
    {
        return response()->json(
            $health->status(null, auth()->user()?->timezone ?: config('app.timezone'))
        );
    }

    public function updateSchedulerThresholds(Request $request, SchedulerHealth $health)
    {
        $validated = $request->validate([
            'cadence_seconds' => 'required|integer|min:30|max:86400',
            'grace_seconds' => 'required|integer|min:15|max:86400',
        ]);

        $health->saveThresholds((int) $validated['cadence_seconds'], (int) $validated['grace_seconds']);
        SecurityAuditLogger::record('admin.scheduler.thresholds_updated', 'success', Auth::id(), 'settings', 'scheduler', $validated, $request);

        return back()->with('success', 'Scheduler health thresholds updated.');
    }

    /**
     * Generate a fresh VAPID key pair and store it in the settings table so push
     * notifications can be enabled entirely from the admin panel (no .env edit).
     * AppServiceProvider applies these keys to the webpush config at runtime.
     */
    public function generateVapidKeys(Request $request)
    {
        $keys    = VAPID::createVapidKeys();
        $hadKeys = !empty(Setting::get('vapid_public_key'));

        Setting::updateOrCreate(['key' => 'vapid_public_key'],  ['value' => $keys['publicKey']]);
        Setting::updateOrCreate(['key' => 'vapid_private_key'], ['value' => $keys['privateKey']]);

        // VAPID subject must be a URL or mailto:. Prefer the configured From
        // address; fall back to the app URL host. Always a valid mailto:.
        $contact = Setting::get('mail_from_address') ?: ('admin@' . (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'example.com'));
        Setting::updateOrCreate(['key' => 'vapid_subject'], ['value' => 'mailto:' . $contact]);

        // Changing the key pair invalidates every existing browser subscription
        // (they were signed against the old public key), so clear them — devices
        // re-subscribe automatically with the new key on their next visit.
        if ($hadKeys) {
            DB::table(config('webpush.table_name', 'push_subscriptions'))->delete();
        }

        SecurityAuditLogger::record('admin.vapid.regenerated', 'success', Auth::id(), 'settings', 'vapid', ['had_keys' => $hadKeys], $request);

        return back()->with('success', $hadKeys
            ? 'New VAPID keys generated. Existing push subscriptions were reset — users will re-subscribe automatically next time they open the app.'
            : 'VAPID keys generated successfully. Push notifications are now enabled.');
    }

    /**
     * Validation rules shared by the "save SMTP" and "send test" actions.
     */
    private function mailRules(array $extra = []): array
    {
        return array_merge([
            'mail_host'         => 'required|string|max:255',
            'mail_port'         => 'required|integer|min:1|max:65535',
            'mail_username'     => 'nullable|string|max:255',
            'mail_password'     => 'nullable|string|max:255',
            'mail_encryption'   => 'required|in:tls,ssl,none',
            'mail_from_address' => 'required|email|max:255',
            'mail_from_name'    => 'required|string|max:255',
        ], $extra);
    }

    /**
     * Build the flat settings map from the request, keeping the previously saved
     * password when the password field is left blank (so admins don't have to
     * retype it every time they tweak another field).
     */
    private function mailSettingsFromRequest(Request $request): array
    {
        $password = $request->input('mail_password');
        if ($password === null || $password === '') {
            $password = Setting::getSecret('mail_password', '');
        }

        return [
            'mail_host'         => $request->input('mail_host'),
            'mail_port'         => $request->input('mail_port'),
            'mail_username'     => $request->input('mail_username'),
            'mail_password'     => $password,
            'mail_encryption'   => $request->input('mail_encryption'),
            'mail_from_address' => $request->input('mail_from_address'),
            'mail_from_name'    => $request->input('mail_from_name'),
        ];
    }

    /**
     * Save the SMTP configuration to the settings table.
     */
    public function updateMail(Request $request)
    {
        $request->validate($this->mailRules());

        $settings = $this->mailSettingsFromRequest($request);
        foreach ($settings as $key => $value) {
            if ($key === 'mail_password') {
                Setting::setSecret('mail_password', (string) $value);
                continue;
            }
            Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        SecurityAuditLogger::record('admin.mail.updated', 'success', Auth::id(), 'settings', 'mail', [], $request);

        return back()->with('success', 'SMTP settings saved. New emails will use this server.');
    }

    /**
     * AJAX: apply the submitted SMTP settings at runtime and send a test email.
     * Nothing is persisted — this lets the admin verify before saving.
     */
    public function testMail(Request $request)
    {
        $validator = validator($request->all(), $this->mailRules([
            'test_recipient' => 'required|email',
        ]));

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->errors()->first()]);
        }

        config(MailConfig::toConfigArray($this->mailSettingsFromRequest($request)));
        Mail::purge('smtp');

        try {
            $recipient = $request->input('test_recipient');
            Mail::mailer('smtp')->raw(
                'This is a test email from ' . config('app.name', 'OmniBalance') . '. If you received this, your SMTP settings are working correctly. 🎉',
                function ($message) use ($recipient) {
                    $message->to($recipient)->subject(config('app.name', 'OmniBalance') . ' — SMTP test email');
                }
            );

            return response()->json([
                'success' => true,
                'message' => 'Test email sent to ' . $recipient . '. Check the inbox (and spam folder).',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to send: ' . $e->getMessage(),
            ]);
        }
    }

    public function update(Request $request)
    {
        $request->validate([
            'app_name'            => 'required|string|max:100',
            'enable_registration' => 'required|in:0,1',
        ]);

        Setting::updateOrCreate(['key' => 'app_name'],            ['value' => $request->app_name]);
        Setting::updateOrCreate(['key' => 'enable_registration'], ['value' => $request->enable_registration]);
        SecurityAuditLogger::record('admin.settings.updated', 'success', Auth::id(), 'settings', 'global', [], $request);

        return back()->with('success', 'Settings updated successfully.');
    }

    /**
     * Regenerate the CRON_SECRET token and write it to .env
     */
    public function regenerateCronSecret(Request $request)
    {
        $newSecret = Str::random(48);
        $this->setEnvValue('CRON_SECRET', $newSecret);
        SecurityAuditLogger::record('admin.cron_secret.regenerated', 'success', Auth::id(), 'settings', 'cron_secret', [], $request);

        return back()->with('success', 'Cron secret regenerated. Copy the new cron command below.');
    }

    // Helper: safely write a key=value pair to the .env file
    private function setEnvValue(string $key, string $value): void
    {
        $path = base_path('.env');

        if (!File::exists($path)) {
            return;
        }

        $envContent   = file_get_contents($path);
        $escapedValue = str_replace("'", "\'", $value);
        $newLine      = "{$key}='{$escapedValue}'";

        if (preg_match("/^{$key}=/m", $envContent)) {
            $envContent = preg_replace_callback("/^{$key}=.*/m", function () use ($newLine) {
                return $newLine;
            }, $envContent);
        } else {
            $envContent .= "\n" . $newLine;
        }

        file_put_contents($path, $envContent);
    }
}
