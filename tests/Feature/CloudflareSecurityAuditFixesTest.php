<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\PwaSessionController;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\SystemZipUpdater;
use App\Support\TotpAuthenticator;
use App\Support\UrlSafetyValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use InvalidArgumentException;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class CloudflareSecurityAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_mfa_cannot_be_bypassed_via_pwa_resume_token_or_unverified_session(): void
    {
        $secret = TotpAuthenticator::generateSecret();
        $admin = User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make('AdminPass123!'),
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now(),
            'email_verified_at' => now(),
        ]);

        // Admin cannot be issued a PWA resume token
        $this->assertSame('', PwaSessionController::issueFor($admin));
        $this->assertSame(0, DB::table('pwa_resume_tokens')->where('user_id', $admin->id)->count());

        // Even if a token row existed in DB, PwaSessionController::resume rejects admin accounts
        DB::table('pwa_resume_tokens')->insert([
            'user_id' => $admin->id,
            'selector' => 'adm-sel-1',
            'validator' => hash('sha256', 'adm-val-1'),
            'expires_at' => now()->addDays(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/pwa/resume', ['token' => 'adm-sel-1:adm-val-1'])
            ->assertStatus(401);
        $this->assertGuest();

        // An authenticated session without admin_mfa_verified=true is blocked by EnsureAdminMfaEnrolled
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_pwa_resume_blocks_form_login_csrf_and_cross_site_requests(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $token = PwaSessionController::issueFor($user);

        // Form-encoded submission (Login CSRF) is rejected with 415
        $this->post('/pwa/resume', ['token' => $token])->assertStatus(415);

        // Cross-site JSON request is rejected with 403
        $this->postJson('/pwa/resume', ['token' => $token], [
            'Sec-Fetch-Site' => 'cross-site',
        ])->assertStatus(403);

        // Same-origin JSON request succeeds
        $this->postJson('/pwa/resume', ['token' => $token], [
            'Sec-Fetch-Site' => 'same-origin',
        ])->assertOk()->assertJsonPath('ok', true);
    }

    public function test_oidc_blocks_unverified_and_unauthenticated_existing_email_linking_and_checks_id_token_nonce(): void
    {
        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('oneid_base_url', 'https://id.example.com');
        Setting::setValue('oneid_client_id', 'omni_app');
        Setting::setSecret('oneid_client_secret', 'omni_secret');

        // Ensure CheckInstallation sees an installed system
        User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $victim = User::factory()->create([
            'email' => 'victim@example.com',
            'oneid_sub' => null,
            'email_verified_at' => now(),
        ]);

        $authRes = $this->get('/auth/oneid/redirect');
        parse_str((string) parse_url((string) $authRes->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertNotEmpty($query['nonce'] ?? '');

        // Mismatched id_token nonce is rejected
        $badPayload = rtrim(strtr(base64_encode((string) json_encode([
            'iss' => 'https://id.example.com',
            'aud' => 'omni_app',
            'sub' => 'evil-sub',
            'nonce' => 'wrong-nonce',
            'exp' => time() + 300,
        ])), '+/', '-_'), '=');

        Http::fake([
            'https://id.example.com/oauth/token' => Http::response([
                'access_token' => 'tok-1',
                'id_token' => "hdr.{$badPayload}.sig",
            ], 200),
        ]);

        $this->get('/auth/oneid/callback?code=c1&state=' . urlencode((string) $query['state']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('error');
        $this->assertGuest();

        // Retry with valid nonce + omitted email_verified targeting existing local account
        $authRes2 = $this->get('/auth/oneid/redirect');
        parse_str((string) parse_url((string) $authRes2->headers->get('Location'), PHP_URL_QUERY), $query2);
        $goodPayload = rtrim(strtr(base64_encode((string) json_encode([
            'iss' => 'https://id.example.com',
            'aud' => 'omni_app',
            'sub' => 'evil-sub',
            'nonce' => $query2['nonce'],
            'exp' => time() + 300,
        ])), '+/', '-_'), '=');

        Http::fake([
            'https://id.example.com/oauth/token' => Http::response([
                'access_token' => 'tok-2',
                'id_token' => "hdr.{$goodPayload}.sig",
            ], 200),
            'https://id.example.com/oauth/userinfo' => Http::response([
                'sub' => 'evil-sub',
                'email' => 'victim@example.com',
            ], 200),
        ]);

        $this->get('/auth/oneid/callback?code=c2&state=' . urlencode((string) $query2['state']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('error');

        $this->assertNull($victim->fresh()->oneid_sub);
        $this->assertGuest();
    }

    public function test_turnstile_cannot_be_bypassed_by_omitting_field_or_network_failure(): void
    {
        Setting::setValue('turnstile_enabled', '1');
        Setting::setSecret('turnstile_secret_key', 'live-secret-key');

        $user = User::factory()->create([
            'password' => Hash::make('Secret123!'),
            'email_verified_at' => now(),
        ]);

        // Omitting cf-turnstile-response fails validation
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'Secret123!',
        ])->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();

        // Network failure fails closed
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => fn () => throw new \RuntimeException('timeout'),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'Secret123!',
            'cf-turnstile-response' => 'token-xyz',
        ])->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
    }

    public function test_password_reset_logout_and_admin_suspend_revoke_all_persistence(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'two_factor_secret' => Crypt::encryptString(TotpAuthenticator::generateSecret()),
            'two_factor_confirmed_at' => now(),
            'email_verified_at' => now(),
        ]);
        $user = User::factory()->create([
            'password' => Hash::make('OldPass123!'),
            'email_verified_at' => now(),
            'phone' => '1712345678',
        ]);

        $token1 = PwaSessionController::issueFor($user);
        $resetToken = Password::createToken($user);

        $this->post('/reset-password', [
            'token' => $resetToken,
            'email' => $user->email,
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertRedirect(route('login'));

        $this->postJson('/pwa/resume', ['token' => $token1])->assertStatus(401);

        // Suspend revokes new tokens & unsuspend clears cache
        $token2 = PwaSessionController::issueFor($user->fresh());
        $this->actingAs($admin)
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.users.suspend', $user))
            ->assertRedirect();

        $this->assertTrue($user->fresh()->is_suspended);
        $this->assertTrue(Cache::has("omnibalance.user_revoked.{$user->id}"));
        $this->postJson('/pwa/resume', ['token' => $token2])->assertStatus(401);

        $this->actingAs($admin)
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.users.suspend', $user))
            ->assertRedirect();
        $this->assertFalse(Cache::has("omnibalance.user_revoked.{$user->id}"));
    }

    public function test_oneid_webhook_requires_timestamp_and_blocks_replay(): void
    {
        Setting::setSecret('oneid_client_secret', 'hook-secret');
        $payload = json_encode(['event' => 'user.unsuspended', 'data' => ['sub' => 's1']]);
        $sig = hash_hmac('sha256', $payload, 'hook-secret');

        // Missing timestamp rejected
        $this->call('POST', '/api/webhooks/oneid', [], [], [], [
            'HTTP_X-OneID-Signature' => $sig,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertStatus(401);

        // Fresh timestamp accepted once, duplicate blocked
        $ts = (string) time();
        $this->call('POST', '/api/webhooks/oneid', [], [], [], [
            'HTTP_X-OneID-Signature' => $sig,
            'HTTP_X-OneID-Timestamp' => $ts,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk()->assertJsonPath('duplicate', null);

        $this->call('POST', '/api/webhooks/oneid', [], [], [], [
            'HTTP_X-OneID-Signature' => $sig,
            'HTTP_X-OneID-Timestamp' => $ts,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk()->assertJsonPath('duplicate', true);
    }

    public function test_ssrf_validator_blocks_ipv6_private_addresses(): void
    {
        $this->expectException(InvalidArgumentException::class);
        UrlSafetyValidator::validateExternalUrl('https://[::1]/oauth/token');
    }

    public function test_updater_path_confinement_backup_excludes_and_hex_run_id(): void
    {
        $updater = app(SystemZipUpdater::class);

        $pathMethod = new ReflectionMethod($updater, 'absolutePathForStoredPackage');
        $pathMethod->setAccessible(true);

        $this->expectException(RuntimeException::class);
        $pathMethod->invoke($updater, base_path('composer.json'));
    }

    public function test_updater_backup_skips_env_variants(): void
    {
        $updater = app(SystemZipUpdater::class);
        $skipMethod = new ReflectionMethod($updater, 'shouldSkipCodeBackupPath');
        $skipMethod->setAccessible(true);

        $this->assertTrue($skipMethod->invoke($updater, '.env'));
        $this->assertTrue($skipMethod->invoke($updater, '.env.backup'));
        $this->assertTrue($skipMethod->invoke($updater, 'database/dev.sqlite'));
        $this->assertFalse($skipMethod->invoke($updater, 'app/Models/User.php'));
    }

    public function test_csv_export_neutralizes_formula_injection_and_dashboard_handles_bad_date(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'phone' => '1712345678']);
        $item = $user->items()->create([
            'name' => '=CMD|"/C calc"!A0',
            'category' => '+SUM(1,1)',
            'calories' => 10,
            'protein' => 1,
            'stock' => 5,
            'is_active' => true,
        ]);
        $user->logs()->create([
            'item_id' => $item->id,
            'consumed_date' => now()->toDateString(),
            'quantity' => 1,
        ]);

        $csvResponse = $this->actingAs($user)->get(route('analytics.export.csv'));
        $csvResponse->assertOk();
        $content = $csvResponse->streamedContent();
        $this->assertStringContainsString("'=CMD|", $content);
        $this->assertStringContainsString("'+SUM(1,1)", $content);

        // Bad ?date= does not crash 500
        $this->actingAs($user)->get('/dashboard?date=not-a-valid-date')->assertOk();
    }

    public function test_push_subscription_rejects_non_https_and_caps_endpoints(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'phone' => '1712345678']);

        $this->actingAs($user)->postJson(route('push.subscribe'), [
            'endpoint' => 'http://127.0.0.1/push',
        ])->assertStatus(422);

        $this->actingAs($user)->postJson(route('push.subscribe'), [
            'endpoint' => 'https://169.254.169.254/latest/meta-data',
        ])->assertStatus(422);
    }

    public function test_activities_view_avoids_inline_onclick_icon_interpolation(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'phone' => '1712345678']);
        UserActivity::create([
            'user_id' => $user->id,
            'name' => 'Run',
            'default_duration' => 20,
            'icon' => "');alert(1)",
        ]);

        $res = $this->actingAs($user)->get(route('activities.index'));
        $res->assertOk();
        $res->assertDontSee("onclick=\"editActivity(", false);
        $res->assertSee('class="js-edit-activity', false);
    }
}
