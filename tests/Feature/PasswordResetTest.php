<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    public function test_a_reset_link_is_sent_for_a_known_email(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'forgot@example.com']);

        $this->post(route('password.email'), ['email' => 'forgot@example.com'])
            ->assertSessionHas('success');

        Mail::assertSent(ResetPasswordMail::class, fn ($mail) => $mail->hasTo('forgot@example.com'));
    }

    public function test_a_user_can_reset_their_password_with_a_valid_token(): void
    {
        $user = User::factory()->create(['email' => 'reset@example.com']);
        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token'                 => $token,
            'email'                 => 'reset@example.com',
            'password'              => 'BrandNewPass123',
            'password_confirmation' => 'BrandNewPass123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('BrandNewPass123', $user->fresh()->password));
    }

    public function test_reset_fails_with_an_invalid_token(): void
    {
        $user = User::factory()->create(['email' => 'badtoken@example.com']);

        $this->from(route('password.reset', 'bogus'))
            ->post(route('password.update'), [
                'token'                 => 'bogus-token',
                'email'                 => 'badtoken@example.com',
                'password'              => 'BrandNewPass123',
                'password_confirmation' => 'BrandNewPass123',
            ])->assertSessionHasErrors('email');

        $this->assertFalse(Hash::check('BrandNewPass123', $user->fresh()->password));
    }
}
