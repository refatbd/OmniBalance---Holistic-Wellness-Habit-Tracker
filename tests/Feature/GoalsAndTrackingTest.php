<?php

namespace Tests\Feature;

use App\Models\DailyMetric;
use App\Models\ExerciseLog;
use App\Models\User;
use App\Models\WaterLog;
use Tests\TestCase;

class GoalsAndTrackingTest extends TestCase
{
    public function test_a_user_can_save_personal_goals(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('goals.update'), [
            'target_weight'           => 68.5,
            'daily_calorie_target'    => 2000,
            'daily_protein_target'    => 120,
            'water_goal_glasses'      => 10,
            'weekly_exercise_minutes' => 150,
            'daily_prayer_goal'       => 5,
            'sleep_goal_hours'        => 8,
        ])->assertRedirect(route('goals.index'));

        $this->assertDatabaseHas('user_goals', [
            'user_id'            => $user->id,
            'water_goal_glasses' => 10,
            'daily_calorie_target' => 2000,
        ]);
    }

    public function test_water_logging_is_capped_at_the_users_goal(): void
    {
        $user = User::factory()->create();
        $user->goal()->create(['water_goal_glasses' => 3, 'daily_prayer_goal' => 5]);
        $date = now()->toDateString();

        // Try to add 5 glasses; only 3 should stick.
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->postJson(route('water.toggle'), ['date' => $date, 'action' => 'add']);
        }

        $log = WaterLog::where('user_id', $user->id)->whereDate('date', $date)->first();
        $this->assertNotNull($log);
        $this->assertSame(3, $log->glasses);
    }

    public function test_sleep_hours_are_derived_from_bed_and_wake_times(): void
    {
        $user = User::factory()->create();
        $date = now()->toDateString();

        $this->actingAs($user)->postJson(route('metrics.update'), [
            'date'      => $date,
            'bed_time'  => '23:00',
            'wake_time' => '07:00',
        ])->assertOk();

        $metric = DailyMetric::where('user_id', $user->id)->whereDate('date', $date)->first();
        $this->assertNotNull($metric);
        $this->assertEquals(8.0, (float) $metric->sleep_hours);
    }

    public function test_exercise_calories_are_estimated_when_not_provided(): void
    {
        $user = User::factory()->create(); // no weight logged => 70kg default
        $date = now()->toDateString();

        $this->actingAs($user)->post(route('exercise.log'), [
            'date'             => $date,
            'exercise_name'    => 'Run',
            'duration_minutes' => 30,
        ])->assertRedirect();

        $log = ExerciseLog::where('user_id', $user->id)->first();
        // Run MET 9.8, 70kg, 30 min => 360 kcal
        $this->assertSame(360, $log->calories_burned);
    }

    public function test_manual_calories_are_respected_over_the_estimate(): void
    {
        $user = User::factory()->create();
        $date = now()->toDateString();

        $this->actingAs($user)->post(route('exercise.log'), [
            'date'             => $date,
            'exercise_name'    => 'Run',
            'duration_minutes' => 30,
            'calories_burned'  => 999,
        ])->assertRedirect();

        $this->assertSame(999, ExerciseLog::where('user_id', $user->id)->first()->calories_burned);
    }
}
