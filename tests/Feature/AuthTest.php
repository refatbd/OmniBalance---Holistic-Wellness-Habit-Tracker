<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_a_visitor_can_register_and_gets_starter_data(): void
    {
        $response = $this->post('/register', [
            'name'                  => 'Aisha Rahman',
            'email'                 => 'aisha@example.com',
            'phone_country_code'    => '+880',
            'phone'                 => '1712345678',
            'timezone'              => 'Asia/Dhaka',
            'password'              => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', 'aisha@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('user', $user->role);

        // Registration seeds starter items and activities.
        $this->assertGreaterThan(0, $user->items()->count());
        $this->assertGreaterThan(0, $user->activities()->count());
    }

    public function test_a_user_can_log_in_with_correct_credentials(): void
    {
        $user = User::factory()->create(['email' => 'login@example.com']);

        $response = $this->post('/login', [
            'email'    => 'login@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create(['email' => 'wrong@example.com']);

        $response = $this->from('/login')->post('/login', [
            'email'    => 'wrong@example.com',
            'password' => 'not-the-password',
        ]);

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_suspended_users_cannot_log_in(): void
    {
        User::factory()->suspended()->create(['email' => 'banned@example.com']);

        $response = $this->from('/login')->post('/login', [
            'email'    => 'banned@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_admins_are_redirected_to_the_admin_dashboard(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'boss@example.com']);

        $response = $this->post('/login', [
            'email'    => 'boss@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }
}
