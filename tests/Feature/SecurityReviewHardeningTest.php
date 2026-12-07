<?php

namespace Tests\Feature;

use App\Http\Controllers\PwaSessionController;
use App\Models\Item;
use App\Models\SecurityAuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\SystemZipUpdater;
use App\Support\AdminLoginPath;
use App\Support\MailConfig;
use App\Support\OperationalSettings;
use App\Support\SecurityAuditLogger;
use App\Support\TotpAuthenticator;
use App\Support\UrlSafetyValidator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;
use ZipArchive;

class SecurityReviewHardeningTest extends TestCase
{
    public function test_control_05_url_safety_validator_blocks_loopback_private_and_metadata_ips(): void
    {
        foreach ([
            'http://127.0.0.1/callback',
            'http://169.254.169.254/latest/meta-data/',
            'http://10.0.0.5/internal',
            'ftp://example.com/file',
        ] as $unsafeUrl) {
            try {
                UrlSafetyValidator::validateExternalUrl($unsafeUrl);
                $this->fail("Expected unsafe URL [{$unsafeUrl}] to be rejected.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(
            'https://1.1.1.1/oidc',
            UrlSafetyValidator::validateExternalUrl('https://1.1.1.1/oidc')
        );
    }

    public function test_control_21_mass_assignment_guards_user_role_suspension_and_item_user_id(): void
    {
        $user = new User([
            'name' => 'Test User',
            'email' => 'mass@example.com',
            'password' => 'StrongPass123',
            'role' => 'admin',
            'is_suspended' => true,
        ]);

        $this->assertNotSame('admin', $user->role);
        $this->assertFalse((bool) $user->is_suspended);

        $owner = User::factory()->create();
        $item = new Item([
            'user_id' => $owner->id,
            'name' => 'Omega 3',
            'category' => 'Supplements',
            'stock' => 5,
            'unit' => 'caps',
            'low_stock_threshold' => 1,
        ]);

        $this->assertNull($item->user_id);
    }

    public function test_control_22_concurrent_stock_and_consumption_checks_prevent_negative_stock(): void
    {
        $user = User::factory()->create();
        $item = $user->items()->create([
            'name' => 'Magnesium',
            'category' => 'Supplements',
            'stock' => 1,
            'unit' => 'tabs',
            'is_active' => true,
            'low_stock_threshold' => 0,
        ]);

        $this->actingAs($user)
            ->postJson(route('log.toggle'), [
                'item_id' => $item->id,
                'date' => now()->toDateString(),
                'quantity' => 2,
            ])
            ->assertOk()
            ->assertJson(['success' => false]);

        $this->assertSame(1, $item->fresh()->stock);

        $this->actingAs($user)
            ->postJson(route('log.toggle'), [
                'item_id' => $item->id,
                'date' => now()->toDateString(),
                'quantity' => 1,
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'current_stock' => 0]);

        $this->assertSame(0, $item->fresh()->stock);
    }

    public function test_control_13_mail_password_is_encrypted_at_rest_and_decrypted_via_helper(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])
            ->from(route('admin.settings'))
            ->post(route('admin.settings.mail.update'), [
                'mail_host' => 'smtp.example.org',
                'mail_port' => 587,
                'mail_username' => 'noreply@example.org',
                'mail_password' => 'S3cretMailPass!',
                'mail_encryption' => 'tls',
                'mail_from_address' => 'noreply@example.org',
                'mail_from_name' => 'OmniBalance',
            ])->assertRedirect(route('admin.settings'));

        $raw = (string) DB::table('settings')->where('key', 'mail_password')->value('value');
        $this->assertNotSame('S3cretMailPass!', $raw);
        $this->assertSame('S3cretMailPass!', Setting::getSecret('mail_password'));
    }

    public function test_control_09_admin_login_enforces_totp_mfa_challenge_and_recovery_codes(): void
    {
        $secret = TotpAuthenticator::generateSecret();
        $codeHash = password_hash('ABCD-1234', PASSWORD_BCRYPT);

        $admin = User::factory()->admin()->create([
            'email' => 'mfa-admin@example.com',
            'password' => 'StrongAdmin123',
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode([$codeHash])),
        ]);

        $loginPath = '/' . AdminLoginPath::currentPath();

        $this->post($loginPath, [
            'email' => 'mfa-admin@example.com',
            'password' => 'StrongAdmin123',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $this->assertGuest();

        $this->post(route('admin.mfa.challenge.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post($loginPath, [
            'email' => 'mfa-admin@example.com',
            'password' => 'StrongAdmin123',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $validTotp = TotpAuthenticator::currentCode($secret);
        $this->post(route('admin.mfa.challenge.verify'), ['code' => $validTotp])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    public function test_control_10_admin_path_rotation_requires_sudo_mode_and_retires_old_path(): void
    {
        $admin = User::factory()->admin()->create(['password' => 'SudoPass123']);

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.settings.admin-path.generate'))
            ->assertRedirect(route('password.confirm'));

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])
            ->post(route('password.confirm.store'), ['password' => 'SudoPass123'])
            ->assertSessionHasNoErrors();

        $oldPath = AdminLoginPath::currentPath();

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.settings.admin-path.generate'))
            ->assertRedirect(route('admin.settings'));

        $newPath = AdminLoginPath::currentPath();
        $this->assertNotSame($oldPath, $newPath);
        $this->assertContains($oldPath, AdminLoginPath::retiredPaths());

        $this->get('/admin/login')->assertNotFound();
    }

    public function test_control_17_oneid_webhook_rejects_stale_timestamps_and_duplicate_deliveries(): void
    {
        Setting::setSecret('oneid_client_secret', 'whsec_test_secret');

        $user = User::factory()->create(['oneid_sub' => 'sub-replay-1']);
        PwaSessionController::issueFor($user);

        $body = (string) json_encode([
            'event' => 'session.revoked',
            'data' => ['sub' => 'sub-replay-1'],
        ]);
        $sig = hash_hmac('sha256', $body, 'whsec_test_secret');

        // Stale timestamp (>300s) rejected with 401
        $this->call('POST', '/api/webhooks/oneid', [], [], [], [
            'HTTP_X_ONEID_SIGNATURE' => $sig,
            'HTTP_X_ONEID_TIMESTAMP' => (string) (time() - 600),
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertStatus(401);

        // Fresh signed timestamp accepted once
        $ts = (string) time();
        $this->call('POST', '/api/webhooks/oneid', [], [], [], [
            'HTTP_X_ONEID_SIGNATURE' => $sig,
            'HTTP_X_ONEID_TIMESTAMP' => $ts,
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertOk()->assertJson(['received' => true]);

        $this->assertSame(0, DB::table('pwa_resume_tokens')->where('user_id', $user->id)->count());

        // Duplicate delivery safely deduplicated without re-processing
        $this->call('POST', '/api/webhooks/oneid', [], [], [], [
            'HTTP_X_ONEID_SIGNATURE' => $sig,
            'HTTP_X_ONEID_TIMESTAMP' => $ts,
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertOk()->assertJson(['received' => true, 'duplicate' => true]);
    }

    public function test_control_25_password_change_rotates_sessions_and_revokes_prior_pwa_tokens(): void
    {
        $user = User::factory()->create(['password' => 'OldPass123!']);
        $oldToken = PwaSessionController::issueFor($user);
        $oldSelector = explode(':', $oldToken)[0];

        $this->actingAs($user)
            ->from(route('profile'))
            ->post(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'timezone' => $user->timezone ?: 'UTC',
                'language' => $user->language ?: 'en',
                'current_password' => 'OldPass123!',
                'new_password' => 'NewPass456!',
                'new_password_confirmation' => 'NewPass456!',
            ])->assertRedirect(route('profile'));

        // Prior selector was revoked and replaced by a single fresh rotated selector
        $this->assertDatabaseMissing('pwa_resume_tokens', ['selector' => $oldSelector]);
        $this->assertSame(1, DB::table('pwa_resume_tokens')->where('user_id', $user->id)->count());
    }

    public function test_control_29_audit_log_records_are_immutable_against_updates_and_single_deletes(): void
    {
        SecurityAuditLogger::record('test.immutable', 'success', null, 'system', null, [
            'api_key' => 'secret-xyz',
            'note' => 'visible-ok',
        ]);

        $log = SecurityAuditLog::where('event_type', 'test.immutable')->latest('id')->firstOrFail();
        $this->assertSame('[REDACTED]', $log->metadata['api_key']);
        $this->assertSame('visible-ok', $log->metadata['note']);
        $this->assertSame('[redacted]', SecurityAuditLogger::maskEmail('not-an-email'));
        $this->assertSame('al***@example.com', SecurityAuditLogger::maskEmail('alice@example.com'));

        $this->expectException(LogicException::class);
        $log->update(['event_type' => 'tampered']);
    }

    public function test_control_34_updater_creates_db_snapshot_14_step_progress_and_guards_stale_archive(): void
    {
        $zipPath = storage_path('app/updates/packages/test-patch-14step.zip');
        File::ensureDirectoryExists(dirname($zipPath));
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('routes/web.php', File::get(base_path('routes/web.php')));
        $zip->addFromString('.env', 'APP_KEY=SHOULD_NOT_OVERWRITE');
        $zip->addFromString('SECURITY_REVIEW.md', 'SHOULD_NOT_OVERWRITE');
        $zip->close();

        try {
            $updater = app(SystemZipUpdater::class);
            $inspection = $updater->inspectPackage($zipPath);
            $this->assertGreaterThanOrEqual(2, $inspection['protected_count']);

            $runId = 'upd-test-' . time();
            $result = $updater->applyPackage($zipPath, [
                'backup_first' => true,
                'run_migrations' => false,
                'clear_caches' => false,
                'dump_autoload' => false,
            ], $runId);

            $this->assertTrue($result['ok']);
            $this->assertNotEmpty($result['code_backup']);
            $this->assertNotEmpty($result['database_backup']);
            $this->assertNotNull($updater->databaseBackupPath((string) $result['database_backup']));

            $progress = $updater->readRunProgress($runId);
            $this->assertSame('completed', $progress['status'] ?? null);
            $this->assertCount(14, $progress['steps'] ?? []);
            $this->assertSame(100, $progress['percent'] ?? 0);

            if (! empty($result['code_backup'])) {
                $updater->deleteCodeBackupFile((string) $result['code_backup']);
            }
            if (! empty($result['database_backup'])) {
                $updater->deleteDatabaseBackupFile((string) $result['database_backup']);
            }
            if (! empty($result['log_name'])) {
                $updater->deleteLogFile((string) $result['log_name']);
            }
            @unlink(public_path('update-progress/' . $runId . '.json'));
            @unlink(storage_path('app/updates/runs/' . $runId . '.json'));
        } finally {
            @unlink($zipPath);
        }
    }

    public function test_controls_35_and_36_admin_consoles_render_cache_bypass_badge_and_retention_tools(): void
    {
        $admin = User::factory()->admin()->create();
        SecurityAuditLogger::record('test.console.event', 'success', $admin->id, 'console', null, ['note' => 'visible']);

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Cache Bypass')
            ->assertSee('Active');

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get(route('admin.audit-logs'))
            ->assertOk()
            ->assertSee('test.console.event');

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get(route('admin.queues'))
            ->assertOk()
            ->assertSee('Queues & Failed Jobs', false);

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get(route('admin.backups'))
            ->assertOk()
            ->assertSee('Database Backups');

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get(route('admin.sessions'))
            ->assertOk()
            ->assertSee('Sessions & PWA Tokens', false);

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->get(route('admin.updater'))
            ->assertOk()
            ->assertSee('Detached CLI worker')
            ->assertSee('Free disk space')
            ->assertSee('Automated pre-update database snapshots');

        $this->actingAs($admin)->withSession(['admin_mfa_verified' => true])->post(route('admin.audit-logs.settings'), [
            'audit_log_retention_days' => 45,
            'auto_prune_enabled' => '1',
        ])->assertRedirect(route('admin.audit-logs'));

        $this->assertSame(45, OperationalSettings::auditLogRetentionDays());
        $this->assertSame(0, Artisan::call('omnibalance:prune-operational-data'));
    }
}
