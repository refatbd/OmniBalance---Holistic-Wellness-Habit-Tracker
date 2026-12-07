<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\SecurityAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SecurityAuditLogger
{
    private const REDACTED_KEYS = [
        'password', 'current_password', 'new_password', 'token', 'secret',
        'client_secret', 'setup_token', 'admin_login_path', 'new_path', 'old_path',
        'recovery_code', 'two_factor_secret', 'code', 'otp', 'authorization',
        'api_key', 'apikey', 'private_key', 'bearer',
    ];

    /** @param array<string, mixed> $metadata */
    public static function record(
        string $eventType,
        string $status = 'success',
        ?int $actorUserId = null,
        ?string $targetType = null,
        string|int|null $targetId = null,
        array $metadata = [],
        ?Request $request = null,
    ): void {
        try {
            if (! Schema::hasTable('security_audit_logs')) {
                return;
            }

            $req = $request ?? (app()->bound('request') ? app('request') : null);
            $actorId = $actorUserId ?? Auth::id();

            SecurityAuditLog::create([
                'actor_user_id' => $actorId,
                'event_type' => substr($eventType, 0, 100),
                'target_type' => $targetType ? substr($targetType, 0, 100) : null,
                'target_id' => $targetId !== null ? substr((string) $targetId, 0, 64) : null,
                'ip_address' => $req instanceof Request ? substr((string) $req->ip(), 0, 45) : null,
                'user_agent' => $req instanceof Request ? substr((string) $req->userAgent(), 0, 500) : null,
                'status' => in_array($status, ['success', 'failure'], true) ? $status : 'success',
                'metadata' => self::redact($metadata),
                'created_at' => now('UTC'),
            ]);
        } catch (Throwable) {
            // Never crash application flow when DB is bootstrapping/unmigrated.
        }
    }

    public static function maskEmail(?string $email): string
    {
        $email = trim((string) $email);
        if ($email === '' || ! str_contains($email, '@')) {
            return '[redacted]';
        }
        [$local, $domain] = explode('@', $email, 2);
        $prefix = substr($local, 0, 2);

        return $prefix.'***@'.$domain;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function redact(array $data): array
    {
        $clean = [];
        foreach ($data as $k => $v) {
            $lower = strtolower((string) $k);
            $isSecret = false;
            foreach (self::REDACTED_KEYS as $needle) {
                if (str_contains($lower, $needle)) {
                    $isSecret = true;
                    break;
                }
            }
            if ($isSecret) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = self::redact($v);
            } else {
                $clean[$k] = $v;
            }
        }

        return $clean;
    }
}
