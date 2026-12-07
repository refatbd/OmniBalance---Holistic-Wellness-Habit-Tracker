<?php

namespace Tests\Feature;

use App\Support\Cron\BackgroundArtisan;
use App\Support\Cron\CronCommandGenerator;
use App\Support\Cron\SchedulerHealth;
use Mockery;
use Tests\TestCase;

class CronEndpointTest extends TestCase
{
    public function test_it_returns_stealth_404_and_noindex_with_no_or_wrong_token(): void
    {
        $resNoToken = $this->get('/cron/run');
        $resNoToken->assertNotFound()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertEmpty($resNoToken->headers->getCookies());

        $this->get('/cron/run?token=nope')->assertNotFound();
        $this->withHeaders(['Authorization' => 'Bearer nope'])
            ->get('/cron/run')
            ->assertNotFound();
    }

    public function test_it_accepts_the_correct_bearer_token_and_queues_detached_cli(): void
    {
        $this->mockSuccessfulLauncher('cron:run');

        $response = $this->withHeaders(['Authorization' => 'Bearer test-cron-secret'])
            ->get('/cron/run')
            ->assertStatus(202)
            ->assertSeeText('ACCEPTED')
            ->assertHeader('Cache-Control')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        // Stateless cron endpoint must not mint orphan session/CSRF cookies.
        $this->assertEmpty($response->headers->getCookies());
    }

    public function test_it_enforces_50s_duplicate_launch_gate(): void
    {
        $this->mockSuccessfulLauncher('cron:run');

        $this->withHeaders(['Authorization' => 'Bearer test-cron-secret'])
            ->get('/cron/run')
            ->assertStatus(202)
            ->assertSeeText('ACCEPTED');

        $this->withHeaders(['Authorization' => 'Bearer test-cron-secret'])
            ->get('/cron/run')
            ->assertStatus(202)
            ->assertSeeText('ALREADY QUEUED');
    }

    public function test_manual_mode_header_runs_manual_flag_and_does_not_falsify_scheduled_health(): void
    {
        $this->mockSuccessfulLauncher('cron:run --manual');

        $this->withHeaders([
            'Authorization' => 'Bearer test-cron-secret',
            'X-Cron-Mode' => 'manual',
        ])
            ->get('/cron/run')
            ->assertStatus(202)
            ->assertSeeText('ACCEPTED');

        $this->artisan('cron:run', ['--manual' => true, '--force' => true])->assertExitCode(0);

        $status = app(SchedulerHealth::class)->status();
        $this->assertSame('never_recorded', $status['state']);
        $this->assertNotNull($status['manual_test_utc']);
    }

    public function test_it_keeps_the_old_header_during_migration(): void
    {
        $this->mockSuccessfulLauncher('cron:run');

        $this->withHeaders(['X-Cron-Token' => 'test-cron-secret'])
            ->get('/cron/run')
            ->assertStatus(202)
            ->assertSeeText('ACCEPTED');
    }

    public function test_it_keeps_the_query_token_during_migration(): void
    {
        $this->mockSuccessfulLauncher('cron:run');

        $this->get('/cron/run?token=test-cron-secret')
            ->assertStatus(202)
            ->assertSeeText('ACCEPTED');
    }

    public function test_it_returns_503_instead_of_fake_success_when_cli_cannot_launch(): void
    {
        $launcher = Mockery::mock(BackgroundArtisan::class);
        $launcher->shouldReceive('launch')
            ->once()
            ->with('cron:run')
            ->andReturn([
                'ok' => false,
                'method' => null,
                'pid' => null,
                'message' => 'No process launcher is available.',
            ]);
        $this->app->instance(BackgroundArtisan::class, $launcher);

        $this->withHeaders(['Authorization' => 'Bearer test-cron-secret'])
            ->get('/cron/run')
            ->assertStatus(503)
            ->assertSeeText('CRON LAUNCH FAILED');
    }

    public function test_command_generator_renders_live_token_and_all_four_terminal_plus_crontab_methods(): void
    {
        $cmds = app(CronCommandGenerator::class)->commands();

        $this->assertTrue($cmds['has_token']);
        $this->assertStringContainsString('schedule:run >> storage/logs/scheduler.log', $cmds['cli']);
        $this->assertStringContainsString('Authorization: Bearer test-cron-secret', $cmds['curl']);
        $this->assertStringContainsString('Authorization: Bearer test-cron-secret', $cmds['wget']);
        $this->assertStringContainsString('?token=test-cron-secret', $cmds['direct_url']);
        $this->assertStringContainsString('schedule:run -v', $cmds['terminal']['cli']);
        $this->assertStringContainsString('--fail-with-body', $cmds['terminal']['curl']);
        $this->assertStringContainsString('--server-response', $cmds['terminal']['wget']);
    }

    private function mockSuccessfulLauncher(string $expectedCommand): void
    {
        $launcher = Mockery::mock(BackgroundArtisan::class);
        $launcher->shouldReceive('launch')
            ->once()
            ->with($expectedCommand)
            ->andReturn([
                'ok' => true,
                'method' => 'exec',
                'pid' => 12345,
                'message' => 'Detached PHP CLI process started.',
            ]);
        $this->app->instance(BackgroundArtisan::class, $launcher);
    }
}
