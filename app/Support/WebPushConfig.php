<?php

namespace App\Support;

class WebPushConfig
{
    /**
     * The setting keys used to store the VAPID push configuration in the
     * settings table (mirrors MailConfig so push can be configured entirely
     * from the admin panel, with no .env editing).
     */
    public static function keys(): array
    {
        return [
            'vapid_public_key',
            'vapid_private_key',
            'vapid_subject',
        ];
    }

    /**
     * Map a flat settings array (key => value) onto the webpush.vapid.* config
     * overrides. Shared by AppServiceProvider (live config) so the subscribe
     * flow in the layout and the notification sender both read the same keys.
     */
    public static function toConfigArray(array $s): array
    {
        // VAPID requires a "subject": an https URL or a mailto: address. We store
        // one when keys are generated; fall back to a mailto built from the app
        // URL host so sending never fails on a missing subject.
        $subject = $s['vapid_subject'] ?? null;
        if (empty($subject)) {
            $subject = 'mailto:admin@' . (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'example.com');
        }

        return [
            'webpush.vapid.subject'     => $subject,
            'webpush.vapid.public_key'  => $s['vapid_public_key'] ?? null,
            'webpush.vapid.private_key' => $s['vapid_private_key'] ?? null,
        ];
    }
}
