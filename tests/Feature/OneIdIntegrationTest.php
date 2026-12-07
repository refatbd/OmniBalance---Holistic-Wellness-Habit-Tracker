<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Rules\TurnstileRule;
use App\Services\DisposableEmailService;
use App\Services\Geo\CountryData;
use App\Services\OneId\OneIdProvisioningService;
use App\Services\OneId\OneIdService;
use App\Support\CacheBypassSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class OneIdIntegrationTest extends TestCase
{
    public function test_users_table_has_oneid_and_phone_columns_with_nullable_password(): void
    {
        $this->assertTrue(Schema::hasColumns('users', [
            'oneid_sub',
            'phone_country_code',
            'phone',
            'country',
        ]));

        $ssoUser = User::create([
            'oneid_sub'          => 'sub-uuid-1234',
            'name'               => 'SSO User',
            'email'              => 'sso-user@example.com',
            'phone_country_code' => '+880',
            'phone'              => '1712345678',
            'country'            => 'BD',
            'role'               => 'user',
            'password'           => null,
        ]);

        $this->assertDatabaseHas('users', [
            'id'        => $ssoUser->id,
            'oneid_sub' => 'sub-uuid-1234',
            'password'  => null,
        ]);
    }

    public function test_settings_encrypts_secrets_and_reads_plaintext_transparently(): void
    {
        Setting::setSecret('oneid_client_secret', 'super-secret-64-char-token');

        $raw = DB::table('settings')->where('key', 'oneid_client_secret')->value('value');
        $this->assertNotSame('super-secret-64-char-token', $raw);
        $this->assertSame('super-secret-64-char-token', Setting::getSecret('oneid_client_secret'));
    }

    public function test_country_data_has_250_countries_and_respects_cloudflare_geoip_setting(): void
    {
        $this->assertGreaterThanOrEqual(248, count(CountryData::all()));
        $this->assertSame('+880', CountryData::getDialCode('BD'));
        $this->assertSame('🇧🇩', CountryData::getFlag('BD'));
        $this->get('/register')->assertOk()->assertSee('🇧🇩')->assertSee('Bangladesh');

        Setting::setValue('cloudflare_geoip_enabled', 'true');
        $reqBd = Request::create('/register', 'GET', [], [], [], ['HTTP_CF_IPCOUNTRY' => 'US']);
        $this->assertSame('US', CountryData::detectVisitorCountry($reqBd, 'BD'));

        // Tor / Unknown edge tokens must fall back safely
        $reqTor = Request::create('/register', 'GET', [], [], [], ['HTTP_CF_IPCOUNTRY' => 'T1']);
        $this->assertSame('BD', CountryData::detectVisitorCountry($reqTor, 'BD'));

        Setting::setValue('cloudflare_geoip_enabled', 'false');
        $this->assertSame('BD', CountryData::detectVisitorCountry($reqBd, 'BD'));
    }

    public function test_disposable_email_service_blocks_builtin_and_custom_domains(): void
    {
        $service = new DisposableEmailService();

        $this->assertTrue($service->isBlocked('bot@tempmail.com'));
        $this->assertTrue($service->isBlocked('spammer@10minutemail.com'));
        $this->assertFalse($service->isBlocked('realuser@gmail.com'));

        Setting::setValue('blocked_email_domains', "custom-spam.xyz\nthrowaway.test");
        $this->assertTrue($service->isBlocked('user@custom-spam.xyz'));
    }

    public function test_oneid_discovery_caches_social_providers_and_respects_strategy(): void
    {
        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('auth_strategy', 'hybrid');
        Setting::setValue('oneid_base_url', 'https://id.example.com');

        Http::fake([
            'https://id.example.com/.well-known/openid-configuration' => Http::response([
                'issuer' => 'https://id.example.com',
                'idp_hint_providers_supported' => ['google', 'github'],
                'idp_hint_providers_details' => [
                    ['key' => 'google', 'name' => 'Google', 'icon' => 'google'],
                    ['key' => 'github', 'name' => 'GitHub', 'icon' => 'github'],
                ],
            ], 200),
        ]);

        $service = app(OneIdService::class);
        $this->assertSame(['google', 'github'], $service->getSupportedSocialProviders());
        $this->assertTrue($service->isSocialProviderAvailable('google'));
        $this->assertCount(2, $service->getSupportedSocialProviderDetails());
        Http::assertSentCount(1);

        // Cached on second call
        $this->assertSame(['google', 'github'], $service->getSupportedSocialProviders());
        Http::assertSentCount(1);

        // local_only returns empty
        Setting::setValue('auth_strategy', 'local_only');
        $this->assertSame([], $service->getSupportedSocialProviders());
    }

    public function test_oneid_provisioning_service_syncs_users_and_profiles(): void
    {
        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('auth_strategy', 'hybrid');
        Setting::setValue('oneid_sync_local_to_oneid', 'true');
        Setting::setValue('oneid_base_url', 'https://id.example.com');
        Setting::setValue('oneid_client_id', 'omni_client');
        Setting::setSecret('oneid_client_secret', 'omni_secret');

        Http::fake([
            'https://id.example.com/api/v1/provisioning/users' => Http::response([
                'success' => true,
                'data'    => ['sub' => 'uuid-sub-999'],
            ], 201),
            'https://id.example.com/api/v1/provisioning/users/uuid-sub-999*' => Http::response([
                'success' => true,
            ], 200),
        ]);

        $user = User::factory()->create([
            'phone'              => '1712345678',
            'phone_country_code' => '+880',
            'country'            => 'BD',
        ]);

        $provisioning = app(OneIdProvisioningService::class);
        $res = $provisioning->syncLocalUserToOneId($user, 'Secret123');
        $this->assertTrue($res['synced']);
        $this->assertSame('uuid-sub-999', $user->fresh()->oneid_sub);

        $this->assertTrue($provisioning->updateProfile($user->fresh()));
        $this->assertTrue($provisioning->updatePassword($user->fresh(), 'NewSecret123'));
        $this->assertTrue($provisioning->suspend($user->fresh()));
        $this->assertTrue($provisioning->unsuspend($user->fresh()));
        $this->assertTrue($provisioning->delete($user->fresh()));

        Http::assertSent(fn ($req) => $req->hasHeader('X-Client-ID', 'omni_client')
            && $req->hasHeader('X-Client-Secret', 'omni_secret'));
    }

    public function test_turnstile_rule_validates_tokens_and_bypasses_dummy_test_key(): void
    {
        Setting::setValue('turnstile_enabled', '1');
        Setting::setSecret('turnstile_secret_key', 'real-secret-key');

        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::sequence()
                ->push(['success' => true], 200)
                ->push(['success' => false], 200),
        ]);

        $passValidator = Validator::make(['cf-turnstile-response' => 'valid-token'], [
            'cf-turnstile-response' => [new TurnstileRule()],
        ]);
        $this->assertFalse($passValidator->fails());

        $failValidator = Validator::make(['cf-turnstile-response' => 'bad-token'], [
            'cf-turnstile-response' => [new TurnstileRule()],
        ]);
        $this->assertTrue($failValidator->fails());

        // Universal dummy key bypasses external HTTP verification
        Setting::setSecret('turnstile_secret_key', '1x0000000000000000000000000000000AA');
        $dummyValidator = Validator::make(['cf-turnstile-response' => ''], [
            'cf-turnstile-response' => [new TurnstileRule()],
        ]);
        $this->assertFalse($dummyValidator->fails());
    }

    public function test_cache_bypass_covers_oneid_routes_and_csp_allows_turnstile_when_enabled(): void
    {
        $this->assertTrue(CacheBypassSettings::shouldBypass(Request::create('/auth/oneid/callback', 'GET')));
        $this->assertTrue(CacheBypassSettings::shouldBypass(Request::create('/auth/oneid/redirect', 'GET')));
        $this->assertTrue(CacheBypassSettings::shouldBypass(Request::create('/api/webhooks/oneid', 'POST')));

        Setting::setValue('turnstile_enabled', '1');
        Setting::setValue('turnstile_site_key', 'site-key-123');

        $response = $this->get('/login');
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://challenges.cloudflare.com', $csp);
        $this->assertStringContainsString('frame-src', $csp);
    }

    public function test_admin_login_endpoint_returns_404_and_secret_portal_works_in_oneid_only(): void
    {
        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('auth_strategy', 'oneid_only');
        Setting::setValue('oneid_base_url', 'https://unreachable.invalid');

        $this->get('/admin/login')->assertNotFound();

        $admin = User::factory()->admin()->create([
            'email'             => 'root-admin@example.com',
            'email_verified_at' => now(),
            'password'          => 'AdminPass123',
        ]);

        $customer = User::factory()->create([
            'email'             => 'cust@example.com',
            'email_verified_at' => now(),
            'password'          => 'CustPass123',
        ]);

        $this->get('/secret-admin-portal')
            ->assertOk()
            ->assertDontSee('oneid')
            ->assertDontSee('Continue with Google');

        // Customer credentials rejected at secret admin portal
        $this->post('/secret-admin-portal', [
            'email'    => 'cust@example.com',
            'password' => 'CustPass123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Admin authenticates locally even in oneid_only with unreachable OneID (and completes TOTP MFA challenge)
        $this->post('/secret-admin-portal', [
            'email'    => 'root-admin@example.com',
            'password' => 'AdminPass123',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $this->post(route('admin.mfa.challenge.verify'), [
            'code' => \App\Support\TotpAuthenticator::currentCode('JBSWY3DPEHPK3PXP'),
        ])->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_admin_can_save_oneid_settings_with_collision_defense_and_run_test_connection(): void
    {
        $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
        Setting::setValue('admin_mfa_required', '0');

        // Route collision defense: 'dashboard' or 'admin/users' must be rejected (requires Sudo session)
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time(), 'admin_mfa_verified' => true])
            ->post(route('admin.settings.oneid.update'), [
                'auth_strategy'    => 'hybrid',
                'admin_login_path' => 'dashboard',
            ])->assertSessionHasErrors('admin_login_path');

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time(), 'admin_mfa_verified' => true])
            ->post(route('admin.settings.oneid.update'), [
            'oneid_enabled'            => '1',
            'auth_strategy'            => 'hybrid',
            'oneid_base_url'           => 'https://id.example.com/',
            'oneid_client_id'          => 'omni_app',
            'oneid_client_secret'      => 'secret-token-xyz',
            'oneid_redirect_uri'       => 'http://127.0.0.1:8000/auth/oneid/callback',
            'oneid_sync_local_to_oneid'=> '1',
            'oneid_login_title'        => 'OmniBalance SSO',
            'oneid_login_subtitle'     => 'Sign in securely',
            'oneid_btn_text'           => 'Continue with OneID',
            'admin_login_path'         => 'staff-vault-99',
            'cloudflare_geoip_enabled' => '1',
            'require_phone_completion' => '1',
            'block_disposable_emails'  => '1',
            'turnstile_enabled'        => '0',
        ])->assertRedirect();

        $this->assertSame('secret-token-xyz', Setting::getSecret('oneid_client_secret'));
        $this->assertSame('staff-vault-99', Setting::getValue('admin_login_path'));

        Http::fake([
            'https://id.example.com/.well-known/openid-configuration' => Http::response(['issuer' => 'https://id.example.com'], 200),
            'https://id.example.com/api/v1/provisioning/test-connection' => Http::response([
                'success' => true,
                'server'  => ['issuer' => 'https://id.example.com'],
            ], 200),
        ]);

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->postJson(route('admin.settings.oneid.test'))
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_admin_user_lifecycle_syncs_with_oneid_when_enabled(): void
    {
        $admin = User::factory()->admin()->create(['email_verified_at' => now()]);

        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('auth_strategy', 'hybrid');
        Setting::setValue('oneid_sync_local_to_oneid', 'true');
        Setting::setValue('oneid_base_url', 'https://id.example.com');
        Setting::setValue('oneid_client_id', 'omni_app');
        Setting::setSecret('oneid_client_secret', 'secret-token-xyz');

        Http::fake([
            'https://id.example.com/api/v1/provisioning/users' => Http::response([
                'success' => true,
                'data'    => ['sub' => 'admin-created-sub'],
            ], 201),
            'https://id.example.com/api/v1/provisioning/users/admin-created-sub*' => Http::response([
                'success' => true,
            ], 200),
        ]);

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->post(route('users.store'), [
            'name'               => 'Managed User',
            'email'              => 'managed@example.com',
            'phone_country_code' => '+880',
            'phone'              => '1711112222',
            'country'            => 'BD',
            'password'           => 'ManagedPass123',
        ])->assertRedirect(route('users.index'));

        $managed = User::where('email', 'managed@example.com')->firstOrFail();
        $this->assertSame('admin-created-sub', $managed->oneid_sub);

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->post(route('admin.users.suspend', $managed->id))->assertRedirect();
        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->delete(route('users.destroy', $managed->id))->assertRedirect();

        Http::assertSent(fn ($r) => str_contains($r->url(), '/api/v1/provisioning/users/admin-created-sub/suspend'));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/api/v1/provisioning/users/admin-created-sub'));
    }

    public function test_tri_mode_login_and_register_respect_strategy_and_hide_admin_urls(): void
    {
        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('oneid_base_url', 'https://id.example.com');
        Setting::setValue('oneid_client_id', 'omni_app');
        Setting::setValue('oneid_redirect_uri', 'http://127.0.0.1:8000/auth/oneid/callback');
        Setting::setValue('oneid_login_title', 'Custom Enterprise SSO');
        Setting::setValue('oneid_login_subtitle', 'Use your OneID account.');
        Setting::setValue('oneid_btn_text', 'Sign in via OneID');
        Setting::setValue('admin_login_path', 'secret-admin-portal');

        Http::fake([
            'https://id.example.com/.well-known/openid-configuration' => Http::response([
                'idp_hint_providers_supported' => ['google', 'facebook'],
                'idp_hint_providers_details'   => [
                    ['key' => 'google', 'name' => 'Google', 'icon' => 'google'],
                    ['key' => 'facebook', 'name' => 'Facebook', 'icon' => 'facebook'],
                ],
            ], 200),
        ]);

        // Hybrid mode renders both local form + dynamic OneID & social buttons, never admin URL
        Setting::setValue('auth_strategy', 'hybrid');
        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in via OneID')
            ->assertSee('Continue with Google')
            ->assertSee('Continue with Facebook')
            ->assertSee(route('login.submit'))
            ->assertDontSee('secret-admin-portal');

        // oneid_only hides local password form & blocks local POST login/register
        Setting::setValue('auth_strategy', 'oneid_only');
        $this->get('/login')
            ->assertOk()
            ->assertSee('Custom Enterprise SSO')
            ->assertSee('Use your OneID account.')
            ->assertSee('Sign in via OneID')
            ->assertDontSee(route('login.submit'))
            ->assertDontSee('secret-admin-portal');

        $this->post('/login', ['email' => 'x@example.com', 'password' => 'Pass1234'])
            ->assertStatus(403);
        $this->post('/register', ['name' => 'X'])
            ->assertStatus(403);

        // Auto-redirect in oneid_only jumps straight to OIDC redirect
        Setting::setValue('oneid_auto_redirect', '1');
        $this->get('/login')->assertRedirect(route('auth.oneid.redirect'));
    }

    public function test_oidc_pkce_redirect_social_hint_and_callback_jit_provisioning(): void
    {
        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('auth_strategy', 'hybrid');
        Setting::setValue('oneid_base_url', 'https://id.example.com');
        Setting::setValue('oneid_client_id', 'omni_app');
        Setting::setSecret('oneid_client_secret', 'omni_secret');
        Setting::setValue('oneid_redirect_uri', 'http://127.0.0.1:8000/auth/oneid/callback');
        Setting::setValue('require_phone_completion', '1');

        $socialRedirect = $this->get(route('auth.oneid.social', ['provider' => 'google']));
        $socialRedirect->assertRedirect();
        $targetUrl = $socialRedirect->headers->get('Location');
        $this->assertStringContainsString('https://id.example.com/oauth/authorize', $targetUrl);
        $this->assertStringContainsString('provider=google', $targetUrl);
        $this->assertStringContainsString('code_challenge_method=S256', $targetUrl);

        parse_str((string) parse_url($targetUrl, PHP_URL_QUERY), $query);
        $state = $query['state'] ?? '';
        $this->assertNotEmpty($state);

        // Invalid state rejected with 403
        $this->get('/auth/oneid/callback?code=abc&state=wrong-state')->assertStatus(403);

        // Valid callback provisions JIT user without phone -> redirects to /auth/complete-phone
        Http::fake([
            'https://id.example.com/oauth/token' => Http::response(['access_token' => 'tok-123'], 200),
            'https://id.example.com/oauth/userinfo' => Http::response([
                'sub'            => 'jit-sub-001',
                'name'           => 'Nadia Islam',
                'email'          => 'nadia@example.com',
                'email_verified' => true,
            ], 200),
        ]);

        $cbRes = $this->get('/auth/oneid/callback?code=auth-code-1&state=' . urlencode($state));
        $cbRes->assertRedirect(route('phone.complete'));

        $nadia = User::where('email', 'nadia@example.com')->firstOrFail();
        $this->assertSame('jit-sub-001', $nadia->oneid_sub);
        $this->assertGreaterThan(0, $nadia->items()->count());
        $this->assertGreaterThan(0, $nadia->foods()->count());
        $this->assertAuthenticatedAs($nadia);
    }

    public function test_universal_mandatory_phone_gate_and_reverse_sync(): void
    {
        Setting::setValue('require_phone_completion', '1');
        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('oneid_base_url', 'https://id.example.com');
        Setting::setValue('oneid_client_id', 'omni_app');
        Setting::setSecret('oneid_client_secret', 'omni_secret');

        $noPhoneUser = User::factory()->create([
            'oneid_sub'         => 'sub-phone-sync',
            'email_verified_at' => now(),
            'phone'             => null,
        ]);

        // Blocked in all 3 modes until phone is completed
        foreach (['local_only', 'hybrid', 'oneid_only'] as $mode) {
            Setting::setValue('auth_strategy', $mode);
            $this->actingAs($noPhoneUser)->get(route('dashboard'))
                ->assertRedirect(route('phone.complete'));
        }

        // Admin without phone is never locked out of /admin
        $admin = User::factory()->admin()->create(['email_verified_at' => now(), 'phone' => null]);
        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get(route('admin.dashboard'))->assertOk();

        // Completing phone in hybrid mode reverse-syncs to OneID
        Setting::setValue('auth_strategy', 'hybrid');
        Http::fake([
            'https://id.example.com/api/v1/provisioning/users/sub-phone-sync' => Http::response(['success' => true], 200),
        ]);

        $this->actingAs($noPhoneUser)->post(route('phone.store'), [
            'country'            => 'bd',
            'phone_country_code' => '+880',
            'phone'              => '01712-345678',
        ])->assertRedirect('/dashboard');

        $this->assertSame('01712345678', $noPhoneUser->fresh()->phone);
        $this->assertSame('BD', $noPhoneUser->fresh()->country);
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_contains($r->url(), 'sub-phone-sync'));

        $this->actingAs($noPhoneUser->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_register_blocks_disposable_email_and_hybrid_shadow_syncs_on_login_and_password_update(): void
    {
        Setting::setValue('oneid_enabled', '1');
        Setting::setValue('auth_strategy', 'hybrid');
        Setting::setValue('oneid_sync_local_to_oneid', 'true');
        Setting::setValue('block_disposable_emails', '1');
        Setting::setValue('oneid_base_url', 'https://id.example.com');
        Setting::setValue('oneid_client_id', 'omni_app');
        Setting::setSecret('oneid_client_secret', 'omni_secret');

        $this->post('/register', [
            'name'                  => 'Bot',
            'email'                 => 'bot@tempmail.com',
            'country'               => 'BD',
            'phone_country_code'    => '+880',
            'phone'                 => '1712345678',
            'timezone'              => 'Asia/Dhaka',
            'password'              => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertSessionHasErrors('email');

        Http::fake([
            'https://id.example.com/api/v1/provisioning/users*' => Http::response([
                'success' => true,
                'data'    => ['sub' => 'shadow-sub-77'],
            ], 200),
        ]);

        $localUser = User::factory()->create([
            'email'             => 'shadow@example.com',
            'password'          => 'Secret123',
            'phone'             => '1712345678',
            'email_verified_at' => now(),
            'oneid_sub'         => null,
        ]);

        $this->post('/login', [
            'email'    => 'shadow@example.com',
            'password' => 'Secret123',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame('shadow-sub-77', $localUser->fresh()->oneid_sub);

        $this->actingAs($localUser->fresh())->post(route('profile.update'), [
            'name'                      => 'Shadow Updated',
            'email'                     => 'shadow@example.com',
            'timezone'                  => 'Asia/Dhaka',
            'language'                  => 'en',
            'current_password'          => 'Secret123',
            'new_password'              => 'NewSecret456',
            'new_password_confirmation' => 'NewSecret456',
        ])->assertRedirect();

        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_contains($r->url(), 'shadow-sub-77'));
    }

    public function test_oneid_webhook_verifies_hmac_and_triggers_instant_kill_switch(): void
    {
        Setting::setSecret('oneid_client_secret', 'webhook-hmac-secret');

        $user = User::factory()->create([
            'oneid_sub'         => 'revoke-sub-123',
            'phone'             => '1712345678',
            'email_verified_at' => now(),
        ]);

        $resumeToken = \App\Http\Controllers\PwaSessionController::issueFor($user);

        $payload = json_encode([
            'event' => 'session.revoked',
            'data'  => ['sub' => 'revoke-sub-123'],
        ]);

        // Bad signature rejected with 401
        $this->postJson('/api/webhooks/oneid', json_decode($payload, true), [
            'X-OneID-Signature' => 'invalid-sig',
        ])->assertStatus(401);

        // Valid HMAC-SHA256 signature accepted (CSRF exempt)
        $sig = hash_hmac('sha256', $payload, 'webhook-hmac-secret');
        $this->call('POST', '/api/webhooks/oneid', [], [], [], [
            'HTTP_X-OneID-Signature' => $sig,
            'HTTP_X-OneID-Timestamp' => (string) time(),
            'CONTENT_TYPE'           => 'application/json',
        ], $payload)->assertOk()->assertJsonPath('received', true);

        // PWA resume token purged & rejected
        $this->assertSame(0, DB::table('pwa_resume_tokens')->where('user_id', $user->id)->count());
        $this->postJson(route('pwa.resume'), ['token' => $resumeToken])->assertStatus(401);

        // Subsequent authenticated request is severed immediately with 403
        $this->actingAs($user)->get(route('dashboard'))->assertStatus(403);
        $this->assertGuest();
    }

    public function test_modern_select_assets_rendered_across_user_auth_and_admin_views(): void
    {
        Setting::setValue('allow_registration', '1');
        Setting::setValue('auth_strategy', 'hybrid');

        $this->get('/register')
            ->assertOk()
            ->assertSee('omni-select-trigger', false)
            ->assertSee('OmniModernSelect', false);

        $user = User::factory()->create([
            'role'              => 'user',
            'phone'             => '1712345678',
            'email_verified_at' => now(),
        ]);

        foreach (['/dashboard', '/foods', '/items', '/profile'] as $path) {
            $this->actingAs($user)->get($path)
                ->assertOk()
                ->assertSee('omni-select-popover', false)
                ->assertSee('OmniModernSelect', false);
        }

        $admin = User::factory()->admin()->create([
            'phone'             => '1712345679',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get('/admin/settings')
            ->assertOk()
            ->assertSee('omni-select-popover', false)
            ->assertSee('OmniModernSelect', false)
            ->assertSee('auth_strategy', false);

        $installerHtml = view('installer.database')->render();
        $this->assertStringContainsString('omni-select-popover', $installerHtml);
        $this->assertStringContainsString('OmniModernSelect', $installerHtml);
    }
}
