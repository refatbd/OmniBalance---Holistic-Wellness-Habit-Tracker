<?php

namespace App\Support;

class MailConfig
{
    /**
     * The setting keys used to store SMTP configuration in the settings table.
     */
    public static function keys(): array
    {
        return [
            'mail_host',
            'mail_port',
            'mail_username',
            'mail_password',
            'mail_encryption',
            'mail_from_address',
            'mail_from_name',
        ];
    }

    /**
     * Map a flat settings array (key => value) onto the Laravel mail.* config
     * overrides. Shared by AppServiceProvider (live config) and the admin
     * "send test email" action so both behave identically.
     */
    public static function toConfigArray(array $s): array
    {
        $encryption = $s['mail_encryption'] ?? 'tls';

        return [
            'mail.default'                => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host'      => $s['mail_host'] ?? '127.0.0.1',
            'mail.mailers.smtp.port'      => (int) ($s['mail_port'] ?? 587),
            'mail.mailers.smtp.username'  => $s['mail_username'] ?? null,
            'mail.mailers.smtp.password'  => $s['mail_password'] ?? null,
            // Laravel 11/12 resolves TLS from "scheme"; "encryption" is kept as a
            // backward-compatible hint. ssl => implicit TLS (smtps, port 465),
            // tls => STARTTLS (port 587), none => plain.
            'mail.mailers.smtp.scheme'     => $encryption === 'ssl' ? 'smtps' : null,
            'mail.mailers.smtp.encryption' => $encryption === 'none' ? null : $encryption,
            'mail.from.address'           => $s['mail_from_address'] ?: 'noreply@example.com',
            'mail.from.name'              => $s['mail_from_name'] ?: config('app.name', 'OmniBalance'),
        ];
    }
}
