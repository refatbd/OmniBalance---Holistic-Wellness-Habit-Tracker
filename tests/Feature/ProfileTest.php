<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_a_user_can_export_their_data_as_json(): void
    {
        $user = User::factory()->create(['email' => 'export@example.com']);
        $user->items()->create([
            'name' => 'Fish Oil', 'category' => 'Supplements', 'stock' => 5,
            'unit' => 'pcs', 'is_active' => true, 'low_stock_threshold' => 1,
        ]);

        $response = $this->actingAs($user)->get(route('profile.export'));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/json');
        $response->assertSee('export@example.com');
        $response->assertSee('Fish Oil');
        $response->assertSee('exported_at');
    }

    public function test_account_deletion_requires_the_correct_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile'))
            ->delete(route('profile.destroy'), ['password' => 'wrong-password'])
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('password');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertAuthenticated();
    }

    public function test_a_user_can_delete_their_account_and_data_cascades(): void
    {
        $user = User::factory()->create();
        $item = $user->items()->create([
            'name' => 'Magnesium', 'category' => 'Supplements', 'stock' => 5,
            'unit' => 'pcs', 'is_active' => true, 'low_stock_threshold' => 1,
        ]);
        $user->waterLogs()->create(['date' => now()->toDateString(), 'glasses' => 3]);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('items', ['id' => $item->id]);          // FK cascade
        $this->assertDatabaseMissing('water_logs', ['user_id' => $user->id]); // FK cascade
    }

    public function test_the_last_admin_cannot_delete_their_account(): void
    {
        // The base TestCase seeds exactly one admin.
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->assertSame(1, User::where('role', 'admin')->count());

        $this->actingAs($admin)
            ->from(route('profile'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile'))
            ->assertSessionHasErrors('password');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
