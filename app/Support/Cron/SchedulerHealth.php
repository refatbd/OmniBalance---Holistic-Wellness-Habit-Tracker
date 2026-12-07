<?php

declare(strict_types=1);

namespace App\Support\Cron;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Throwable;

class SchedulerHealth
{
    public const KEY_LAST_TICK = 'scheduler_last_tick_at';
    public const KEY_LAST_SOURCE = 'scheduler_last_source';
    public const KEY_MANUAL_TEST = 'scheduler_manual_test_at';
    public const KEY_CADENCE = 'scheduler_cadence_seconds';
    public const KEY_GRACE = 'scheduler_grace_seconds';

    public function recordTick(bool $manual = false, string $source = 'schedule'): void
    {
        $nowUtc = CarbonImmutable::now('UTC')->toIso8601String();

        if ($manual) {
            Setting::updateOrCreate(['key' => self::KEY_MANUAL_TEST], ['value' => $nowUtc]);

            return;
        }

        Setting::updateOrCreate(['key' => self::KEY_LAST_TICK], ['value' => $nowUtc]);
        Setting::updateOrCreate(['key' => self::KEY_LAST_SOURCE], ['value' => $source]);
    }

    public function saveThresholds(int $cadenceSeconds, int $graceSeconds): void
    {
        $cadence = max(30, min(86400, $cadenceSeconds));
        $grace = max(15, min(86400, $graceSeconds));

        Setting::updateOrCreate(['key' => self::KEY_CADENCE], ['value' => (string) $cadence]);
        Setting::updateOrCreate(['key' => self::KEY_GRACE], ['value' => (string) $grace]);
    }

    /**
     * @return array{
     *   state: string,
     *   label: string,
     *   cadence_seconds: int,
     *   grace_seconds: int,
     *   threshold_seconds: int,
     *   age_seconds: int|null,
     *   last_tick_utc: string|null,
     *   last_tick_display: string|null,
     *   last_source: string|null,
     *   manual_test_utc: string|null,
     *   manual_test_display: string|null,
     *   timezone: string,
     *   is_paused: bool,
     *   in_maintenance: bool
     * }
     */
    public function status(?CarbonImmutable $now = null, ?string $displayTimezone = null): array
    {
        $nowUtc = ($now ?? CarbonImmutable::now('UTC'))->setTimezone('UTC');
        $tz = $displayTimezone ?: (string) config('app.timezone', 'UTC');

        try {
            $cadence = max(30, (int) (Setting::get(self::KEY_CADENCE) ?: config('cron.cadence_seconds', 60)));
            $grace = max(15, (int) (Setting::get(self::KEY_GRACE) ?: config('cron.grace_seconds', 90)));
            $lastTickRaw = trim((string) Setting::get(self::KEY_LAST_TICK, ''));
            $manualRaw = trim((string) Setting::get(self::KEY_MANUAL_TEST, ''));
            $lastSource = trim((string) Setting::get(self::KEY_LAST_SOURCE, '')) ?: null;
        } catch (Throwable) {
            $cadence = max(30, (int) config('cron.cadence_seconds', 60));
            $grace = max(15, (int) config('cron.grace_seconds', 90));
            $lastTickRaw = '';
            $manualRaw = '';
            $lastSource = null;
        }

        $threshold = $cadence + $grace;
        $lastTickUtc = $this->parseUtc($lastTickRaw);
        $manualUtc = $this->parseUtc($manualRaw);

        $ageSeconds = null;
        $state = 'never_recorded';
        $label = 'Never recorded';

        if ($lastTickUtc !== null) {
            $ageSeconds = max(0, (int) $lastTickUtc->diffInSeconds($nowUtc, false));
            if ($ageSeconds <= $threshold) {
                $state = 'running';
                $label = 'Running';
            } else {
                $state = 'stale';
                $label = 'Stale';
            }
        }

        return [
            'state' => $state,
            'label' => $label,
            'cadence_seconds' => $cadence,
            'grace_seconds' => $grace,
            'threshold_seconds' => $threshold,
            'age_seconds' => $ageSeconds,
            'last_tick_utc' => $lastTickUtc?->toIso8601String(),
            'last_tick_display' => $lastTickUtc?->setTimezone($tz)->format('Y-m-d H:i:s T'),
            'last_source' => $lastSource,
            'manual_test_utc' => $manualUtc?->toIso8601String(),
            'manual_test_display' => $manualUtc?->setTimezone($tz)->format('Y-m-d H:i:s T'),
            'timezone' => $tz,
            'is_paused' => false,
            'in_maintenance' => file_exists(storage_path('framework/down')),
        ];
    }

    private function parseUtc(string $raw): ?CarbonImmutable
    {
        if ($raw === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw, 'UTC')->setTimezone('UTC');
        } catch (Throwable) {
            return null;
        }
    }
}
