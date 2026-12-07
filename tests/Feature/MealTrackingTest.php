<?php

namespace Tests\Feature;

use App\Models\MealLog;
use App\Models\User;
use App\Models\UserFood;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MealTrackingTest extends TestCase
{
    private function verifiedUser(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'email_verified_at'  => now(),
            'timezone'           => 'Asia/Dhaka',
            'phone_country_code' => '+880',
            'phone'              => '1712345678',
            'country'            => 'BD',
        ], $overrides));
    }

    public function test_default_bangladeshi_foods_are_seeded_on_registration(): void
    {
        $this->post('/register', [
            'name'                  => 'Tariq Hasan',
            'email'                 => 'tariq@example.com',
            'country'               => 'BD',
            'phone_country_code'    => '+880',
            'phone'                 => '1712345678',
            'timezone'              => 'Asia/Dhaka',
            'password'              => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertRedirect();

        $user = User::where('email', 'tariq@example.com')->firstOrFail();

        $this->assertGreaterThan(10, $user->foods()->count());
        $this->assertDatabaseHas('user_foods', ['user_id' => $user->id, 'name' => 'ভাত']);
        $this->assertDatabaseHas('user_foods', ['user_id' => $user->id, 'name' => 'মুরগির মাংস']);
        $this->assertDatabaseHas('user_foods', ['user_id' => $user->id, 'name' => 'গরুর মাংস']);
        $this->assertDatabaseHas('user_foods', ['user_id' => $user->id, 'name' => 'দুধ চা / রঙ চা']);
    }

    public function test_deleting_user_food_preserves_meal_log_history(): void
    {
        $user = $this->verifiedUser();

        $food = UserFood::create([
            'user_id'         => $user->id,
            'name'            => 'ভাত',
            'icon'            => '🍚',
            'default_slot'    => 'lunch',
            'default_portion' => '১ প্লেট',
            'calories'        => 260,
            'protein'         => 5,
            'carbs'           => 56,
            'fats'            => 0.5,
            'is_active'       => true,
        ]);

        $log = MealLog::create([
            'user_id'      => $user->id,
            'user_food_id' => $food->id,
            'date'         => Carbon::today('Asia/Dhaka')->toDateString(),
            'meal_slot'    => 'lunch',
            'food_name'    => $food->name,
            'portion'      => $food->default_portion,
            'quantity'     => 1,
            'calories'     => 260,
        ]);

        $food->delete();

        $this->assertDatabaseMissing('user_foods', ['id' => $food->id]);
        $this->assertDatabaseHas('meal_logs', [
            'id'           => $log->id,
            'user_food_id' => null,
            'food_name'    => 'ভাত',
            'calories'     => 260,
        ]);
    }

    public function test_user_can_log_saved_food_into_multiple_slots_same_day(): void
    {
        $user = $this->verifiedUser();
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        $item = $user->items()->create([
            'name'                => 'হাঁসের ডিম',
            'category'            => 'Meals',
            'stock'               => 10,
            'unit'                => 'পিস',
            'is_active'           => true,
            'low_stock_threshold' => 2,
        ]);

        $food = $user->foods()->create([
            'name'            => 'রুটি',
            'icon'            => '🫓',
            'default_slot'    => 'breakfast',
            'default_portion' => '২ পিস',
            'calories'        => 210,
            'protein'         => 6,
            'carbs'           => 42,
            'fats'            => 1.5,
            'is_active'       => true,
        ]);

        $this->actingAs($user)->postJson(route('meal.log'), [
            'date'         => $date,
            'meal_slot'    => 'breakfast',
            'user_food_id' => $food->id,
        ])->assertOk()->assertJsonPath('success', true);

        $this->actingAs($user)->postJson(route('meal.log'), [
            'date'         => $date,
            'meal_slot'    => 'dinner',
            'user_food_id' => $food->id,
            'quantity'     => 2,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame(2, MealLog::where('user_id', $user->id)->where('user_food_id', $food->id)->count());
        $this->assertDatabaseHas('meal_logs', [
            'user_id'   => $user->id,
            'meal_slot' => 'dinner',
            'calories'  => 420,
            'protein'   => 12,
        ]);
        $this->assertSame(10, $item->fresh()->stock);
        $this->assertSame(0, $user->logs()->count());
    }

    public function test_user_can_quick_log_one_off_food_with_only_name_and_optional_save_to_presets(): void
    {
        $user = $this->verifiedUser();
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        $this->actingAs($user)->postJson(route('meal.log'), [
            'date'      => $date,
            'meal_slot' => 'mid_morning',
            'food_name' => 'সিঙ্গারা ২টা',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('meal_logs', [
            'user_id'      => $user->id,
            'user_food_id' => null,
            'meal_slot'    => 'mid_morning',
            'food_name'    => 'সিঙ্গারা ২টা',
            'portion'      => null,
            'calories'     => null,
        ]);
        $this->assertSame(0, $user->foods()->count());

        $this->actingAs($user)->postJson(route('meal.log'), [
            'date'            => $date,
            'meal_slot'       => 'evening_snack',
            'food_name'       => 'ঝালমুড়ি',
            'portion'         => '১ ঠোঙ্গা',
            'calories'        => 180,
            'save_to_presets' => true,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('user_foods', [
            'user_id'         => $user->id,
            'name'            => 'ঝালমুড়ি',
            'default_slot'    => 'evening_snack',
            'default_portion' => '১ ঠোঙ্গা',
            'calories'        => 180,
        ]);
    }

    public function test_meal_macros_add_to_dashboard_daily_macros_and_goal_progress(): void
    {
        $user = $this->verifiedUser();
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        $user->goal()->create([
            'daily_calorie_target' => 2000,
            'daily_protein_target' => 100,
            'water_goal_glasses'   => 8,
            'daily_prayer_goal'    => 5,
        ]);

        $item = $user->items()->create([
            'name'                => 'হাঁসের ডিম',
            'category'            => 'Meals',
            'stock'               => 5,
            'unit'                => 'পিস',
            'calories'            => 130,
            'protein'             => 9,
            'carbs'               => 1,
            'fats'                => 9.6,
            'is_active'           => true,
            'low_stock_threshold' => 1,
        ]);

        $user->logs()->create([
            'item_id'       => $item->id,
            'consumed_date' => $date,
            'quantity'      => 1,
        ]);

        MealLog::create([
            'user_id'   => $user->id,
            'date'      => $date,
            'meal_slot' => 'lunch',
            'food_name' => 'ভাত ও মুরগি',
            'calories'  => 500,
            'protein'   => 31,
            'carbs'     => 60,
            'fats'      => 13.5,
        ]);

        $response = $this->actingAs($user)->get(route('dashboard', ['date' => $date]));
        $response->assertOk();
        $response->assertViewHas('macros', function (array $macros) {
            return abs($macros['calories'] - 630.0) < 0.01
                && abs($macros['protein'] - 40.0) < 0.01
                && abs($macros['carbs'] - 61.0) < 0.01
                && abs($macros['fats'] - 23.1) < 0.01;
        });
        $response->assertViewHas('goalProgress', function (array $gp) {
            return abs($gp['calories']['value'] - 630.0) < 0.01
                && abs($gp['protein']['value'] - 40.0) < 0.01;
        });
    }

    public function test_meal_logging_rejects_future_date_in_user_timezone(): void
    {
        $user = $this->verifiedUser(['timezone' => 'Asia/Dhaka']);
        $tomorrow = Carbon::tomorrow('Asia/Dhaka')->toDateString();

        $this->actingAs($user)->postJson(route('meal.log'), [
            'date'      => $tomorrow,
            'meal_slot' => 'breakfast',
            'food_name' => 'রুটি',
        ])->assertStatus(422);
    }

    public function test_user_cannot_log_another_users_food_or_delete_another_users_meal_log(): void
    {
        $owner = $this->verifiedUser();
        $attacker = $this->verifiedUser();
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        $ownersFood = $owner->foods()->create(['name' => 'গোপন খাবার', 'is_active' => true]);
        $ownersLog = MealLog::create([
            'user_id'   => $owner->id,
            'date'      => $date,
            'meal_slot' => 'lunch',
            'food_name' => 'ভাত',
        ]);

        $this->actingAs($attacker)->postJson(route('meal.log'), [
            'date'         => $date,
            'meal_slot'    => 'lunch',
            'user_food_id' => $ownersFood->id,
        ])->assertNotFound();

        $this->actingAs($attacker)->postJson(route('meal.delete', $ownersLog->id))
            ->assertNotFound();

        $this->assertDatabaseHas('meal_logs', ['id' => $ownersLog->id]);
    }

    public function test_user_can_delete_own_meal_log(): void
    {
        $user = $this->verifiedUser();
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        $log = MealLog::create([
            'user_id'   => $user->id,
            'date'      => $date,
            'meal_slot' => 'evening_snack',
            'food_name' => 'চা',
        ]);

        $this->actingAs($user)->postJson(route('meal.delete', $log->id))
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('meal_logs', ['id' => $log->id]);
    }

    public function test_saved_foods_page_renders_for_verified_user(): void
    {
        $user = $this->verifiedUser();
        $user->foods()->create(['name' => 'ভাত', 'icon' => '🍚', 'is_active' => true]);

        $this->actingAs($user)->get(route('foods.index'))
            ->assertOk()
            ->assertSee('ভাত');
    }

    public function test_user_can_create_update_toggle_and_delete_saved_food(): void
    {
        $user = $this->verifiedUser();

        $this->actingAs($user)->post(route('foods.store'), [
            'icon'            => '🍛',
            'name'            => 'তেহারি',
            'default_slot'    => 'lunch',
            'default_portion' => '১ প্লেট',
            'calories'        => 480,
            'protein'         => 22,
            'carbs'           => 55,
            'fats'            => 18,
        ])->assertRedirect(route('foods.index'));

        $food = UserFood::where('user_id', $user->id)->where('name', 'তেহারি')->firstOrFail();

        $this->actingAs($user)->put(route('foods.update', $food->id), [
            'icon'            => '🍛',
            'name'            => 'বিফ তেহারি',
            'default_slot'    => 'dinner',
            'default_portion' => '১ বাটি',
            'calories'        => 520,
        ])->assertRedirect(route('foods.index'));

        $this->assertDatabaseHas('user_foods', [
            'id'           => $food->id,
            'name'         => 'বিফ তেহারি',
            'default_slot' => 'dinner',
            'calories'     => 520,
        ]);

        $this->actingAs($user)->patch(route('foods.toggle', $food->id))
            ->assertRedirect(route('foods.index'));
        $this->assertFalse($food->fresh()->is_active);

        $this->actingAs($user)->delete(route('foods.destroy', $food->id))
            ->assertRedirect(route('foods.index'));
        $this->assertDatabaseMissing('user_foods', ['id' => $food->id]);
    }

    public function test_user_cannot_modify_or_delete_another_users_saved_food(): void
    {
        $owner = $this->verifiedUser();
        $attacker = $this->verifiedUser();
        $food = $owner->foods()->create(['name' => 'খাসির রেজালা', 'is_active' => true]);

        $this->actingAs($attacker)->put(route('foods.update', $food->id), ['name' => 'Hacked'])
            ->assertNotFound();
        $this->actingAs($attacker)->patch(route('foods.toggle', $food->id))
            ->assertNotFound();
        $this->actingAs($attacker)->delete(route('foods.destroy', $food->id))
            ->assertNotFound();

        $this->assertDatabaseHas('user_foods', ['id' => $food->id, 'name' => 'খাসির রেজালা', 'is_active' => true]);
    }

    public function test_dashboard_renders_five_meal_slots_saved_foods_and_logged_meals(): void
    {
        $user = $this->verifiedUser(['language' => 'bn']);
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        $user->foods()->create([
            'icon'            => '🍚',
            'name'            => 'ভাত',
            'default_slot'    => 'lunch',
            'default_portion' => '১ প্লেট',
            'calories'        => 260,
            'is_active'       => true,
        ]);

        MealLog::create([
            'user_id'   => $user->id,
            'date'      => $date,
            'meal_slot' => 'evening_snack',
            'food_name' => 'সিঙ্গারা ও চা',
            'portion'   => '২ পিস',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard', ['date' => $date]))
            ->assertOk()
            ->assertSee(route('meal.log'))
            ->assertSee(route('foods.index'))
            ->assertSee('সকাল')
            ->assertSee('১১–১২টা')
            ->assertSee('দুপুর')
            ->assertSee('সন্ধ্যা')
            ->assertSee('রাত')
            ->assertSee('ভাত')
            ->assertSee('সিঙ্গারা ও চা');
    }

    public function test_profile_export_includes_saved_foods_and_meal_logs(): void
    {
        $user = $this->verifiedUser();
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        $user->foods()->create(['name' => 'রুটি', 'default_portion' => '২ পিস']);
        MealLog::create([
            'user_id'   => $user->id,
            'date'      => $date,
            'meal_slot' => 'breakfast',
            'food_name' => 'রুটি',
            'portion'   => '২ পিস',
        ]);

        $response = $this->actingAs($user)->get(route('profile.export'));
        $response->assertOk();
        $data = json_decode($response->getContent(), true);

        $this->assertArrayHasKey('user_foods', $data);
        $this->assertArrayHasKey('meal_logs', $data);
        $this->assertCount(1, $data['user_foods']);
        $this->assertCount(1, $data['meal_logs']);
    }

    public function test_analytics_csv_and_pdf_exports_include_meal_logs(): void
    {
        $user = $this->verifiedUser();
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        MealLog::create([
            'user_id'   => $user->id,
            'date'      => $date,
            'meal_slot' => 'lunch',
            'food_name' => 'ভাত ও মাছ',
            'portion'   => '১ প্লেট',
            'calories'  => 450,
            'protein'   => 27,
        ]);

        $csvRes = $this->actingAs($user)->get(route('analytics.export.csv'));
        $csvRes->assertOk();
        $csvContent = $csvRes->streamedContent();
        $this->assertStringContainsString('Source', $csvContent);
        $this->assertStringContainsString('Meal Slot', $csvContent);
        $this->assertStringContainsString('ভাত ও মাছ', $csvContent);
        $this->assertStringContainsString('Meal', $csvContent);

        $pdfRes = $this->actingAs($user)->get(route('analytics.export.pdf'));
        $pdfRes->assertOk();
    }

    public function test_log_meal_rejects_non_ymd_date_format(): void
    {
        $user = $this->verifiedUser();

        $this->actingAs($user)->postJson(route('meal.log'), [
            'date'      => '2026/12/07',
            'meal_slot' => 'lunch',
            'food_name' => 'ভাত',
        ])->assertStatus(422);
    }

    public function test_log_meal_and_delete_meal_return_goal_progress_in_json(): void
    {
        $user = $this->verifiedUser();
        $date = Carbon::today('Asia/Dhaka')->toDateString();

        $user->goal()->create([
            'daily_calorie_target' => 2000,
            'daily_protein_target' => 100,
            'water_goal_glasses'   => 8,
            'daily_prayer_goal'    => 5,
        ]);

        $logRes = $this->actingAs($user)->postJson(route('meal.log'), [
            'date'      => $date,
            'meal_slot' => 'lunch',
            'food_name' => 'ভাত ও মুরগি',
            'calories'  => 500,
            'protein'   => 30,
        ])->assertOk();

        $logRes->assertJsonPath('goalProgress.calories.value', 500)
            ->assertJsonPath('goalProgress.calories.target', 2000)
            ->assertJsonPath('goalProgress.protein.value', 30)
            ->assertJsonPath('goalProgress.protein.target', 100);

        $logId = $logRes->json('log.id');

        $this->actingAs($user)->postJson(route('meal.delete', $logId))
            ->assertOk()
            ->assertJsonPath('goalProgress.calories.value', 0)
            ->assertJsonPath('goalProgress.protein.value', 0);
    }
}
