<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * Smoke tests: every page must compile and return 200/redirect. This catches
 * Blade syntax errors and missing view variables that only surface at render.
 */
class PageRenderTest extends TestCase
{
    public function test_authenticated_pages_render(): void
    {
        $user = User::factory()->create([
            'phone' => '1712345678',
            'email_verified_at' => now(),
        ]);
        // Seed a bit of data so goal cards, charts and lists all render their branches.
        $user->goal()->create(['water_goal_glasses' => 6, 'daily_prayer_goal' => 5, 'daily_calorie_target' => 2000, 'weekly_exercise_minutes' => 150]);
        $user->items()->create(['name' => 'Oats', 'category' => 'Meals', 'stock' => 5, 'unit' => 'bowl', 'is_active' => true, 'low_stock_threshold' => 1]);
        $user->weightLogs()->create(['date' => now()->subDays(2)->toDateString(), 'weight' => 70]);
        $user->weightLogs()->create(['date' => now()->toDateString(), 'weight' => 69.5]);
        $user->exerciseLogs()->create(['date' => now()->toDateString(), 'exercise_name' => 'Run', 'duration_minutes' => 20, 'calories_burned' => 200]);
        $user->dailyMetrics()->create(['date' => now()->toDateString(), 'mood' => 'Good', 'notes' => 'Felt great', 'sleep_hours' => 7.5]);
        $user->activities()->create(['name' => 'Run', 'default_duration' => 20, 'target_per_week' => 3]);

        foreach ([
            route('dashboard'),
            route('analytics'),
            route('goals.index'),
            route('journal.index'),
            route('profile'),
            route('items.index'),
            route('activities.index'),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }

    public function test_guest_auth_pages_render(): void
    {
        $this->get(route('login'))->assertOk();
        $this->get(route('register'))->assertOk();
        $this->get(route('password.request'))->assertOk();
        $this->get(route('password.reset', 'some-token'))->assertOk();
    }
}
