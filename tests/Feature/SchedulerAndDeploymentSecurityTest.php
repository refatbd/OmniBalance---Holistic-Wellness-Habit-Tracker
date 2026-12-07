<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SystemZipUpdater;
use App\Support\Cron\SchedulerHealth;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SchedulerAndDeploymentSecurityTest extends TestCase
{
    public function test_scheduler_health_tracks_running_stale_and_never_recorded_states(): void
    {
        $health = app(SchedulerHealth::class);
        $now = CarbonImmutable::parse('2026-12-07T12:00:00Z');

        $this->assertSame('never_recorded', $health->status($now)['state']);

        // Simulate unattended heartbeat 40s ago -> Running (threshold = 150s)
        CarbonImmutable::setTestNow($now->subSeconds(40));
        $health->recordTick(false, 'schedule');
        CarbonImmutable::setTestNow();

        $running = $health->status($now);
        $this->assertSame('running', $running['state']);
        $this->assertSame(40, $running['age_seconds']);

        // Check 200s later -> Stale
        $stale = $health->status($now->addSeconds(160));
        $this->assertSame('stale', $stale['state']);
        $this->assertSame(200, $stale['age_seconds']);

        // Running admin UI health JSON & pages
        $admin = User::factory()->admin()->create(['email_verified_at' => now()]);
        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get('/admin')->assertOk()->assertSee('Scheduler Health');
        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get('/admin/settings')->assertOk()
            ->assertSee('Scheduler Health')
            ->assertSee('Direct URL (External Cron Services / No-Header Fallback)')
            ->assertSee('test-cron-secret');
        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->getJson('/admin/scheduler/health')
            ->assertOk()
            ->assertJsonStructure(['state', 'label', 'threshold_seconds', 'cadence_seconds', 'grace_seconds']);
    }

    public function test_installer_requires_private_server_token_before_database_or_admin_steps(): void
    {
        $originalStorage = $this->app->storagePath();
        $tmpStorage = sys_get_temp_dir().DIRECTORY_SEPARATOR.'omni_test_storage_'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($tmpStorage.'/app/private');
        File::ensureDirectoryExists($tmpStorage.'/framework/sessions');
        File::ensureDirectoryExists($tmpStorage.'/framework/views');
        $this->app->useStoragePath($tmpStorage);

        try {
            // Direct visit to step 2 without token authorization redirects back to /install
            $this->get('/install/database')->assertRedirect(route('installer.index'));
            $this->postJson('/install/database/test', ['db_connection' => 'sqlite'])->assertStatus(403);

            // Step 0 creates private token file without disclosing it in HTML
            $res = $this->get('/install')->assertOk()->assertSee('storage/app/private/installer-token');
            $tokenPath = $tmpStorage.'/app/private/installer-token';
            $this->assertFileExists($tokenPath);
            $token = trim((string) File::get($tokenPath));
            $this->assertNotEmpty($token);
            $res->assertDontSee($token);

            // Wrong token rejected
            $this->post('/install/authorize', ['setup_token' => 'wrong-token'])
                ->assertSessionHasErrors('setup_token');
            $this->get('/install/database')->assertRedirect(route('installer.index'));

            // Correct token unlocks installer steps
            $this->post('/install/authorize', ['setup_token' => $token])
                ->assertRedirect(route('installer.index'));
            $this->get('/install/database')->assertOk();
        } finally {
            $this->app->useStoragePath($originalStorage);
            File::deleteDirectory($tmpStorage);
        }
    }

    public function test_security_headers_scope_hsts_to_https_and_tailwind_cdn_to_installer(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'phone' => '1712345678']);

        $httpRes = $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->assertNull($httpRes->headers->get('Strict-Transport-Security'));
        $this->assertStringNotContainsString('cdn.tailwindcss.com', (string) $httpRes->headers->get('Content-Security-Policy'));

        $httpsRes = $this->actingAs($user)->get('https://localhost/dashboard')->assertOk();
        $this->assertSame('max-age=31536000; includeSubDomains', $httpsRes->headers->get('Strict-Transport-Security'));
    }

    public function test_mode_c_updater_guard_blocks_single_half_updates(): void
    {
        config(['app.deployment_mode' => 'mode_c']);
        $this->assertTrue(app(SystemZipUpdater::class)->modeCDisabled());
        config(['app.deployment_mode' => '']);
    }
}
