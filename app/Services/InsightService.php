<?php

namespace App\Services;

use App\Models\User;
use App\Models\WeightLog;
use App\Models\WaterLog;
use App\Models\ExerciseLog;
use App\Models\DailyMetric;
use Carbon\Carbon;

/**
 * Derives human-readable insights and chart datasets from a user's logged
 * data. Everything here is read-only and deliberately uses simple, explainable
 * statistics (averages, group comparisons, linear trend) rather than opaque
 * models — these are health numbers a user should be able to reason about.
 */
class InsightService
{
    protected const MOOD_SCORES = ['Bad' => 1, 'Okay' => 2, 'Good' => 3, 'Great' => 4];

    /**
     * @return array{insights: array<int, array{type:string, icon:string, text:string}>, charts: array<string, mixed>}
     */
    public function forUser(User $user): array
    {
        $tz = $user->timezone ?? config('app.timezone');
        $today = Carbon::today($tz);
        $goal = $user->goal;

        return [
            'insights' => $this->buildInsights($user, $today, $goal),
            'charts'   => $this->buildCharts($user, $today),
        ];
    }

    protected function buildInsights(User $user, Carbon $today, $goal): array
    {
        $insights = [];

        // --- Weight trend (last 60 days, linear slope -> kg/week) ---
        $weights = WeightLog::where('user_id', $user->id)
            ->where('date', '>=', $today->copy()->subDays(60)->toDateString())
            ->orderBy('date')
            ->get();

        if ($weights->count() >= 2) {
            $slopePerDay = $this->linearSlope(
                $weights->map(fn ($w) => Carbon::parse($w->date)->timestamp / 86400)->all(),
                $weights->pluck('weight')->map(fn ($v) => (float) $v)->all()
            );
            $perWeek = round($slopePerDay * 7, 2);

            if (abs($perWeek) < 0.05) {
                $insights[] = ['type' => 'neutral', 'icon' => '⚖️', 'text' => 'Your weight has been stable over the past two months.'];
            } else {
                $dir = $perWeek < 0 ? 'losing' : 'gaining';
                $insights[] = [
                    'type' => 'neutral',
                    'icon' => $perWeek < 0 ? '📉' : '📈',
                    'text' => "You're {$dir} about " . abs($perWeek) . ' kg per week on average.',
                ];
            }

            if ($goal && $goal->target_weight) {
                $current = (float) $weights->last()->weight;
                $diff = round($current - (float) $goal->target_weight, 1);
                if (abs($diff) < 0.5) {
                    $insights[] = ['type' => 'positive', 'icon' => '🎯', 'text' => 'You have reached your target weight. Great work!'];
                } else {
                    $word = $diff > 0 ? 'above' : 'below';
                    $insights[] = ['type' => 'neutral', 'icon' => '🎯', 'text' => 'You are ' . abs($diff) . " kg {$word} your target weight."];
                }
            }
        }

        // --- Exercise vs mood correlation (last 60 days) ---
        $since = $today->copy()->subDays(60)->toDateString();
        $metrics = DailyMetric::where('user_id', $user->id)
            ->whereBetween('date', [$since, $today->toDateString()])
            ->whereNotNull('mood')
            ->get();

        if ($metrics->count() >= 6) {
            $exerciseDates = ExerciseLog::where('user_id', $user->id)
                ->whereBetween('date', [$since, $today->toDateString()])
                ->get()
                ->map(fn ($e) => Carbon::parse($e->date)->toDateString())
                ->unique()
                ->flip();

            $withEx = [];
            $withoutEx = [];
            foreach ($metrics as $m) {
                $score = self::MOOD_SCORES[$m->mood] ?? null;
                if ($score === null) {
                    continue;
                }
                if ($exerciseDates->has(Carbon::parse($m->date)->toDateString())) {
                    $withEx[] = $score;
                } else {
                    $withoutEx[] = $score;
                }
            }

            if (count($withEx) >= 3 && count($withoutEx) >= 3) {
                $avgWith = array_sum($withEx) / count($withEx);
                $avgWithout = array_sum($withoutEx) / count($withoutEx);
                if ($avgWith - $avgWithout >= 0.4) {
                    $insights[] = ['type' => 'positive', 'icon' => '💪', 'text' => 'Your mood is noticeably better on days you exercise.'];
                }
            }
        }

        // --- Sleep average (last 7 days) vs goal ---
        $recentSleep = DailyMetric::where('user_id', $user->id)
            ->where('date', '>=', $today->copy()->subDays(7)->toDateString())
            ->whereNotNull('sleep_hours')
            ->pluck('sleep_hours')
            ->map(fn ($v) => (float) $v);

        if ($recentSleep->count() >= 3) {
            $avgSleep = round($recentSleep->avg(), 1);
            $sleepGoal = $goal && $goal->sleep_goal_hours ? (float) $goal->sleep_goal_hours : 7.0;
            if ($avgSleep < $sleepGoal - 0.5) {
                $insights[] = ['type' => 'warning', 'icon' => '😴', 'text' => "You're averaging {$avgSleep}h of sleep — below your {$sleepGoal}h goal."];
            } else {
                $insights[] = ['type' => 'positive', 'icon' => '😴', 'text' => "You're averaging a healthy {$avgSleep}h of sleep this week."];
            }
        }

        // --- Hydration (last 7 days) vs goal ---
        $waterGoal = $goal && $goal->water_goal_glasses ? (int) $goal->water_goal_glasses : 8;
        $recentWater = WaterLog::where('user_id', $user->id)
            ->where('date', '>=', $today->copy()->subDays(7)->toDateString())
            ->pluck('glasses');
        if ($recentWater->count() >= 3) {
            $avgWater = round($recentWater->avg(), 1);
            if ($avgWater < $waterGoal * 0.75) {
                $insights[] = ['type' => 'warning', 'icon' => '💧', 'text' => "You're averaging {$avgWater} glasses of water — try to reach {$waterGoal}."];
            }
        }

        // --- Weekly exercise vs goal ---
        if ($goal && $goal->weekly_exercise_minutes) {
            $weekMinutes = (int) ExerciseLog::where('user_id', $user->id)
                ->where('date', '>=', $today->copy()->startOfWeek()->toDateString())
                ->sum('duration_minutes');
            if ($weekMinutes >= $goal->weekly_exercise_minutes) {
                $insights[] = ['type' => 'positive', 'icon' => '🏆', 'text' => "You've hit your weekly exercise goal of {$goal->weekly_exercise_minutes} minutes!"];
            } else {
                $remaining = $goal->weekly_exercise_minutes - $weekMinutes;
                $insights[] = ['type' => 'neutral', 'icon' => '🏃', 'text' => "{$remaining} more active minutes to hit this week's exercise goal."];
            }
        }

        if (empty($insights)) {
            $insights[] = ['type' => 'neutral', 'icon' => '📊', 'text' => 'Keep logging daily — personalised insights appear once there is enough data.'];
        }

        return $insights;
    }

    protected function buildCharts(User $user, Carbon $today): array
    {
        // Weight — last 30 days
        $weightLogs = WeightLog::where('user_id', $user->id)
            ->where('date', '>=', $today->copy()->subDays(30)->toDateString())
            ->orderBy('date')
            ->get();

        $weightChart = [
            'labels' => $weightLogs->map(fn ($w) => Carbon::parse($w->date)->format('M d'))->values(),
            'data'   => $weightLogs->map(fn ($w) => (float) $w->weight)->values(),
        ];

        // Active minutes — last 7 days
        $exerciseByDay = ExerciseLog::where('user_id', $user->id)
            ->where('date', '>=', $today->copy()->subDays(6)->toDateString())
            ->get()
            ->groupBy(fn ($e) => Carbon::parse($e->date)->toDateString());

        $exLabels = [];
        $exData = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $exLabels[] = $d->format('D');
            $exData[] = isset($exerciseByDay[$d->toDateString()])
                ? (int) $exerciseByDay[$d->toDateString()]->sum('duration_minutes')
                : 0;
        }

        // Water — last 7 days
        $waterByDay = WaterLog::where('user_id', $user->id)
            ->where('date', '>=', $today->copy()->subDays(6)->toDateString())
            ->get()
            ->keyBy(fn ($w) => Carbon::parse($w->date)->toDateString());

        $waterLabels = [];
        $waterData = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $waterLabels[] = $d->format('D');
            $waterData[] = isset($waterByDay[$d->toDateString()]) ? (int) $waterByDay[$d->toDateString()]->glasses : 0;
        }

        return [
            'weight'   => $weightChart,
            'exercise' => ['labels' => $exLabels, 'data' => $exData],
            'water'    => ['labels' => $waterLabels, 'data' => $waterData],
        ];
    }

    /**
     * Ordinary least-squares slope of y over x.
     */
    protected function linearSlope(array $x, array $y): float
    {
        $n = count($x);
        if ($n < 2) {
            return 0.0;
        }
        $meanX = array_sum($x) / $n;
        $meanY = array_sum($y) / $n;
        $num = 0.0;
        $den = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $num += ($x[$i] - $meanX) * ($y[$i] - $meanY);
            $den += ($x[$i] - $meanX) ** 2;
        }
        return $den == 0.0 ? 0.0 : $num / $den;
    }
}
