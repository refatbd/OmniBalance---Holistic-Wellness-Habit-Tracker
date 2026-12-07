<?php

namespace App\Services;

/**
 * Estimates calories burned for an activity using the standard MET formula:
 *
 *     kcal = MET * 3.5 * weightKg / 200 * minutes
 *
 * If no explicit MET is supplied we infer one from keywords in the activity
 * name, falling back to a moderate default. Weight falls back to 70 kg when the
 * user has never logged a body weight.
 */
class CalorieEstimator
{
    /** Default body weight (kg) when the user has no weight logs. */
    public const DEFAULT_WEIGHT_KG = 70.0;

    /** Default MET for an unrecognised activity (light-moderate effort). */
    public const DEFAULT_MET = 4.0;

    /**
     * Keyword => MET. First matching keyword (substring, case-insensitive) wins,
     * so list more specific terms before generic ones.
     */
    protected const MET_MAP = [
        'run'        => 9.8,
        'jog'        => 7.0,
        'sprint'     => 11.0,
        'cycl'       => 7.5,
        'bike'       => 7.5,
        'swim'       => 8.0,
        'hiit'       => 8.0,
        'jump'       => 8.0,
        'skip'       => 8.0,
        'gym'        => 6.0,
        'weight'     => 6.0,
        'strength'   => 6.0,
        'home workout' => 5.0, // must precede 'workout' (substring match)
        'workout'    => 6.0,
        'football'   => 7.0,
        'soccer'     => 7.0,
        'basketball' => 6.5,
        'brisk'      => 5.0,
        'hike'       => 6.0,
        'walk'       => 3.5,
        'cricket'    => 5.0,
        'dance'      => 5.5,
        'yoga'       => 3.0,
        'stretch'    => 2.5,
        'pilates'    => 3.0,
        'kegel'      => 2.0,
        'medita'     => 1.3,
        'breath'     => 1.3,
        'read'       => 1.3,
        'quran'      => 1.3,
        'journal'    => 1.3,
        'reflect'    => 1.3,
    ];

    /**
     * Estimate calories burned.
     *
     * @param string     $activityName  Free-text name (e.g. "Brisk Walking").
     * @param int        $minutes       Duration in minutes.
     * @param float|null $weightKg      User body weight; null => default.
     * @param float|null $met           Explicit MET override; null => infer.
     */
    public function estimate(string $activityName, int $minutes, ?float $weightKg = null, ?float $met = null): int
    {
        $met = $met ?: $this->metForActivity($activityName);
        $weightKg = $weightKg ?: self::DEFAULT_WEIGHT_KG;

        $calories = $met * 3.5 * $weightKg / 200 * max(0, $minutes);

        return (int) round($calories);
    }

    /**
     * Infer a MET value from the activity name.
     */
    public function metForActivity(string $activityName): float
    {
        $name = mb_strtolower(trim($activityName));

        foreach (self::MET_MAP as $keyword => $met) {
            if ($keyword !== '' && str_contains($name, $keyword)) {
                return $met;
            }
        }

        return self::DEFAULT_MET;
    }
}
