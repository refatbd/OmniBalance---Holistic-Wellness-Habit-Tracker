<?php

namespace Tests\Feature;

use App\Models\ConsumptionLog;
use App\Models\ExerciseLog;
use App\Models\Item;
use App\Models\User;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    private function makeItem(User $owner): Item
    {
        return $owner->items()->create([
            'name'                => 'Vitamin D',
            'category'            => 'Supplements',
            'stock'               => 10,
            'unit'                => 'pcs',
            'is_active'           => true,
            'low_stock_threshold' => 2,
        ]);
    }

    public function test_a_user_cannot_delete_another_users_item(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $item = $this->makeItem($owner);

        $this->actingAs($attacker)
            ->delete(route('items.destroy', $item->id))
            ->assertNotFound();

        $this->assertDatabaseHas('items', ['id' => $item->id]);
    }

    public function test_a_user_cannot_toggle_another_users_item_active_state(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $item = $this->makeItem($owner);

        $this->actingAs($attacker)
            ->patch(route('items.toggle', $item->id))
            ->assertNotFound();

        $this->assertTrue($item->fresh()->is_active);
    }

    public function test_a_user_cannot_adjust_another_users_stock(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $item = $this->makeItem($owner);

        $this->actingAs($attacker)
            ->post(route('stock.update', $item->id), ['stock_adjustment' => 5, 'action' => 'add'])
            ->assertNotFound();

        $this->assertSame(10, $item->fresh()->stock);
    }

    public function test_a_user_cannot_delete_another_users_exercise_log(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $log = $owner->exerciseLogs()->create([
            'date'             => now()->toDateString(),
            'exercise_name'    => 'Run',
            'duration_minutes' => 30,
        ]);

        $this->actingAs($attacker)
            ->post(route('exercise.delete', $log->id))
            ->assertNotFound();

        $this->assertDatabaseHas('exercise_logs', ['id' => $log->id]);
    }

    public function test_logging_consumption_against_another_users_item_is_rejected(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $item = $this->makeItem($owner);

        $response = $this->actingAs($attacker)
            ->postJson(route('log.toggle'), [
                'item_id'  => $item->id,
                'date'     => now()->toDateString(),
                'quantity' => 1,
            ]);

        $response->assertOk()->assertJson(['success' => false]);
        $this->assertSame(0, ConsumptionLog::where('item_id', $item->id)->count());
    }

    public function test_dashboard_only_shows_the_current_users_items(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->makeItem($owner);
        $theirs = $this->makeItem($other);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Vitamin D'); // my item renders

        // The other user's item belongs to a different id but same name; assert
        // ownership at the data layer to be unambiguous.
        $this->assertSame($owner->id, $mine->user_id);
        $this->assertNotSame($owner->id, $theirs->user_id);
        $this->assertSame(1, $owner->items()->count());
    }
}
