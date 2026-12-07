<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class SecurityAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'security_audit_logs';

    protected $fillable = [
        'actor_user_id',
        'event_type',
        'target_type',
        'target_id',
        'ip_address',
        'user_agent',
        'status',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    private static bool $allowRetentionPrune = false;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Security audit log entries are immutable and cannot be modified.');
        });

        static::deleting(function (): void {
            if (! self::$allowRetentionPrune) {
                throw new LogicException('Security audit log entries cannot be deleted directly.');
            }
        });
    }

    public static function pruneOlderThan(int $days): int
    {
        $cutoff = now()->subDays(max(1, $days));
        self::$allowRetentionPrune = true;

        try {
            return (int) self::where('created_at', '<', $cutoff)->delete();
        } finally {
            self::$allowRetentionPrune = false;
        }
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
