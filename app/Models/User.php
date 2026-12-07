<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use App\Mail\VerifyEmailMail;
use App\Mail\ResetPasswordMail;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable, HasPushSubscriptions;

    protected $fillable = [
        'oneid_sub',
        'name',
        'email',
        'phone_country_code',
        'phone',
        'country',
        'password',
        'language',
        'timezone',
        'water_reminder_interval',
        'receive_bedtime_notifications',
        'last_water_reminder_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_suspended' => 'boolean',
            'receive_bedtime_notifications' => 'boolean',
            'last_water_reminder_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function hasTwoFactorEnabled(): bool
    {
        return ! empty($this->two_factor_secret) && ! is_null($this->two_factor_confirmed_at);
    }

    // Relationships
    public function items()
    {
        return $this->hasMany(Item::class);
    }

    public function logs()
    {
        return $this->hasMany(ConsumptionLog::class);
    }

    // Existing Relationships for Water and Weight
    public function waterLogs()
    {
        return $this->hasMany(WaterLog::class);
    }

    public function weightLogs()
    {
        return $this->hasMany(WeightLog::class);
    }

    // --- NEW: Relationships for Habit & Life Tracking ---
    public function prayerLogs()
    {
        return $this->hasMany(PrayerLog::class);
    }

    public function exerciseLogs()
    {
        return $this->hasMany(ExerciseLog::class);
    }

    public function dailyMetrics()
    {
        return $this->hasMany(DailyMetric::class);
    }

    // --- NEW: Relationship for Quick Add / Default Activities ---
    public function activities()
    {
        return $this->hasMany(UserActivity::class);
    }

    public function foods()
    {
        return $this->hasMany(UserFood::class);
    }

    public function mealLogs()
    {
        return $this->hasMany(MealLog::class);
    }

    // --- NEW: Personal goals / targets (one row per user) ---
    public function goal()
    {
        return $this->hasOne(UserGoal::class);
    }

    // Helpers
    public function isAdmin()
    {
        return $this->role === 'admin';
    }

    /**
     * Send the email verification notification using our custom, branded HTML email
     * (App\Mail\VerifyEmailMail) instead of Laravel's default plain notification.
     * The signed URL is built exactly as the framework's default does, so the
     * existing 'verification.verify' route validates it unchanged.
     */
    public function sendEmailVerificationNotification()
    {
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            Carbon::now()->addMinutes((int) config('auth.verification.expire', 60)),
            ['id' => $this->getKey(), 'hash' => sha1($this->getEmailForVerification())]
        );

        Mail::to($this->getEmailForVerification())->send(new VerifyEmailMail($this, $verificationUrl));
    }

    /**
     * Send the password-reset notification using our custom, branded HTML email.
     * The reset URL matches the framework default (token in path, email in query),
     * so the existing 'password.reset' route + ResetPasswordController work unchanged.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token)
    {
        $resetUrl = route('password.reset', [
            'token' => $token,
            'email' => $this->getEmailForPasswordReset(),
        ]);

        Mail::to($this->getEmailForPasswordReset())->send(new ResetPasswordMail($this, $resetUrl));
    }

    /**
     * Revoke all active persistence credentials (sessions, remember_token, PWA resume tokens)
     * across password resets/changes, logouts, suspensions, and administrative edits.
     */
    public function revokeAllPersistence(?string $exceptSessionId = null, bool $purgePushSubscriptions = false): void
    {
        $this->forceFill([
            'remember_token' => Str::random(60),
        ])->save();

        if (Schema::hasTable('sessions')) {
            $query = DB::table('sessions')->where('user_id', $this->id);
            if ($exceptSessionId !== null && $exceptSessionId !== '') {
                $query->where('id', '!=', $exceptSessionId);
            }
            $query->delete();
        }

        if (Schema::hasTable('pwa_resume_tokens')) {
            DB::table('pwa_resume_tokens')->where('user_id', $this->id)->delete();
        }

        if ($purgePushSubscriptions && Schema::hasTable('push_subscriptions')) {
            DB::table('push_subscriptions')
                ->where('subscribable_type', self::class)
                ->where('subscribable_id', $this->id)
                ->delete();
        }
    }

    /**
     * The user's most recently logged body weight in kg, or null.
     * Used by the calorie-burn estimator.
     */
    public function latestWeight()
    {
        return optional(
            $this->weightLogs()->orderByDesc('date')->first()
        )->weight;
    }
}