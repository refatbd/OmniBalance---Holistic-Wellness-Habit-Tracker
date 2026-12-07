<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\CronRunController;
use App\Http\Controllers\WelcomeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\FoodController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\OneIdCallbackController;
use App\Http\Controllers\Auth\PhoneCompletionController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Support\AdminLoginPath;

// Admin Controllers
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\AdminMfaController;
use App\Http\Controllers\Admin\OneIdSettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SystemUpdateController;
use App\Http\Controllers\Admin\CacheBypassController;
use App\Http\Controllers\Admin\SecurityAuditLogController;
use App\Http\Controllers\Admin\QueueMonitorController;
use App\Http\Controllers\Admin\BackupManagerController;
use App\Http\Controllers\Admin\SessionTokenController;
use App\Http\Controllers\Api\OneIdWebhookController;

/*
|--------------------------------------------------------------------------
| Safe URL Cron Route
|--------------------------------------------------------------------------
| The endpoint authenticates the request, applies a duplicate-launch gate,
| starts detached PHP CLI, and returns HTTP 202 immediately. The Laravel
| scheduler never runs inside the PHP-FPM web request.
|--------------------------------------------------------------------------
*/
Route::get('/cron/run', CronRunController::class)
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        \App\Http\Middleware\SetUserTimezone::class,
        \App\Http\Middleware\CheckAccountRevocation::class,
    ])
    ->name('cron.run');

/*
|--------------------------------------------------------------------------
| Language Switcher
|--------------------------------------------------------------------------
*/
// L9 fix: converted from GET to POST+CSRF so locale changes can't be triggered
// by embedding a link on a third-party page (state-changing GET is a CSRF risk).
Route::post('lang', function (\Illuminate\Http\Request $request) {
    $locale = $request->input('locale');
    if (in_array($locale, ['en', 'bn'])) {
        session()->put('locale', $locale);
        if (auth()->check()) {
            auth()->user()->update(['language' => $locale]);
        }
    }
    return redirect()->back();
})->name('lang.switch');

/*
|--------------------------------------------------------------------------
| Installer Routes
|--------------------------------------------------------------------------
*/
Route::group(['prefix' => 'install', 'middleware' => 'installer.check'], function () {
    Route::get('/', [InstallerController::class, 'index'])->name('installer.index');
    Route::post('/authorize', [InstallerController::class, 'authorizeSetup'])->middleware('throttle:installer')->name('installer.authorize');

    Route::group(['middleware' => 'installer.authorized'], function () {
        Route::get('/database', [InstallerController::class, 'database'])->name('installer.database');
        Route::post('/database/test', [InstallerController::class, 'testConnection'])->middleware('throttle:20,1')->name('installer.database.test');
        Route::post('/database', [InstallerController::class, 'processDatabase'])->name('installer.process');
        Route::get('/admin', [InstallerController::class, 'adminSetup'])->name('installer.admin');
        Route::post('/admin', [InstallerController::class, 'processAdminSetup'])->name('installer.admin.process');
    });
});

/*
|--------------------------------------------------------------------------
| Public & Auth Routes
|--------------------------------------------------------------------------
*/
Route::group(['middleware' => ['check.installation', 'set.locale', 'set.timezone']], function () {

    // Public Welcome Page
    Route::get('/', [WelcomeController::class, 'index'])->name('welcome');

    // Guest Auth — rate limited to 10 attempts per minute per IP
    Route::group(['middleware' => ['guest', 'throttle:10,1']], function () {
        Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
        Route::get('/register', [AuthController::class, 'showRegistrationForm'])->name('register');
        Route::post('/register', [AuthController::class, 'register'])->name('register.submit');

        // OneID OIDC Initiation & Social Brokering (IdP Hinting)
        Route::get('/auth/oneid/redirect', [AuthController::class, 'redirectToOneId'])->name('auth.oneid.redirect');
        Route::get('/auth/oneid/social/{provider}', [AuthController::class, 'redirectToSocial'])->name('auth.oneid.social');

        // Password Reset
        Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
        Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email');
        Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
        Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('password.update');
    });

    // OneID OIDC Callback (never cached, session-bound CSRF state + PKCE)
    Route::get('/auth/oneid/callback', [OneIdCallbackController::class, 'handle'])->name('auth.oneid.callback');

    // Mandatory Mobile Phone Gate routes (session-authenticated)
    Route::group(['middleware' => ['auth']], function () {
        Route::get('/auth/complete-phone', [PhoneCompletionController::class, 'show'])->name('phone.complete');
        Route::post('/auth/complete-phone', [PhoneCompletionController::class, 'store'])->name('phone.store');
    });

    // H2 fix: email verification routes (requires User implements MustVerifyEmail)
    Route::get('/email/verify', function () {
        return view('auth.verify-email');
    })->middleware('auth')->name('verification.notice');

    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();
        return redirect()->route('dashboard')->with('success', 'Email address verified successfully!');
    })->middleware(['auth', 'signed'])->name('verification.verify');

    Route::post('/email/verification-notification', function (\Illuminate\Http\Request $request) {
        $request->user()->sendEmailVerificationNotification();
        return back()->with('success', 'A new verification link has been sent to your email address.');
    })->middleware(['auth', 'throttle:6,1'])->name('verification.send');

    // Logout is auth-only (not verified) so an unverified user can still sign out
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

    // PWA durable session resume — replays an IndexedDB-stored token to restore a
    // login whose cookies were lost to an Android Force-Stop. No `auth` (the
    // session is what's missing) and CSRF-exempt (the token is the credential);
    // rate-limited to blunt guessing. See PwaSessionController.
    Route::post('/pwa/resume', [\App\Http\Controllers\PwaSessionController::class, 'resume'])
        ->middleware('throttle:20,1')->name('pwa.resume');

    // Authenticated + verified + phone-completed customer routes
    Route::group(['middleware' => ['auth', 'verified', 'phone.provided']], function () {

        // User Dashboard & Items
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        // M8 fix: rate limit high-frequency AJAX toggle/log endpoints to prevent abuse
        Route::post('/toggle-log', [DashboardController::class, 'toggleLog'])->middleware('throttle:60,1')->name('log.toggle');

        // Profile Routes (View and Update)
        Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
        Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::post('/profile/test-notification', [ProfileController::class, 'testNotification'])->name('profile.test-notification');

        // Account data export (JSON) & self-service deletion
        Route::get('/profile/export', [ProfileController::class, 'exportData'])
            ->middleware('throttle:10,1')
            ->name('profile.export');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

        // Goals & Targets
        Route::get('/goals', [GoalController::class, 'index'])->name('goals.index');
        Route::post('/goals', [GoalController::class, 'update'])->name('goals.update');

        // Journal (mood + notes timeline)
        Route::get('/journal', [JournalController::class, 'index'])->name('journal.index');

        // Water & Weight — M8 fix: throttled
        Route::post('/toggle-water', [DashboardController::class, 'toggleWater'])->middleware('throttle:60,1')->name('water.toggle');
        Route::post('/log-weight', [DashboardController::class, 'logWeight'])->middleware('throttle:30,1')->name('weight.log');

        // Habit Tracker — M8 fix: throttled
        Route::post('/toggle-prayer', [DashboardController::class, 'togglePrayer'])->middleware('throttle:60,1')->name('prayer.toggle');
        Route::post('/log-exercise', [DashboardController::class, 'logExercise'])->middleware('throttle:30,1')->name('exercise.log');
        Route::post('/delete-exercise/{id}', [DashboardController::class, 'deleteExercise'])->middleware('throttle:30,1')->name('exercise.delete');
        Route::post('/update-metrics', [DashboardController::class, 'updateMetrics'])->middleware('throttle:30,1')->name('metrics.update');

        // 5-Slot Meal & Snack Tracker
        Route::post('/log-meal', [DashboardController::class, 'logMeal'])->middleware('throttle:60,1')->name('meal.log');
        Route::post('/delete-meal/{id}', [DashboardController::class, 'deleteMeal'])->middleware('throttle:30,1')->name('meal.delete');

        // Saved Activities / Quick Add Management
        Route::resource('activities', ActivityController::class);

        // Saved Foods / Meal Presets Management
        Route::resource('foods', FoodController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::patch('foods/{id}/toggle-active', [FoodController::class, 'toggleActive'])->name('foods.toggle');

        Route::resource('items', ItemController::class);
        Route::patch('items/{id}/toggle-active', [ItemController::class, 'toggleActive'])->name('items.toggle');
        Route::post('items/{id}/stock', [StockController::class, 'update'])->name('stock.update');

        // Analytics & Exports
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
        Route::get('/analytics/export/csv', [AnalyticsController::class, 'exportCsv'])
            ->middleware('throttle:10,1')
            ->name('analytics.export.csv');
        Route::get('/analytics/export/pdf', [AnalyticsController::class, 'exportPdf'])->name('analytics.export.pdf');

        // PWA Push Subscriptions
        Route::post('/push-subscriptions', [\App\Http\Controllers\PushSubscriptionController::class, 'update'])
            ->middleware('throttle:20,1')
            ->name('push.subscribe');
    });

    // Sudo-mode password confirmation
    Route::middleware('auth')->group(function () {
        Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
        Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:10,1')->name('password.confirm.store');
    });

    // Admin Routes (Enforces MFA enrollment when admin_mfa_required is active)
    Route::group(['prefix' => 'admin', 'middleware' => ['auth', 'verified', 'is_admin']], function () {
        Route::get('/mfa/setup', [AdminMfaController::class, 'showSetup'])->name('admin.mfa.setup');
        Route::post('/mfa/setup', [AdminMfaController::class, 'confirmSetup'])->name('admin.mfa.confirm');
    });

    Route::group(['prefix' => 'admin', 'middleware' => ['auth', 'verified', 'is_admin', 'admin.mfa']], function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('admin.dashboard');
        Route::resource('users', UserController::class);
        Route::post('users/{user}/suspend', [UserController::class, 'toggleSuspend'])->name('admin.users.suspend');
        Route::post('users/{user}/verify', [UserController::class, 'toggleVerified'])->name('admin.users.verify');
        Route::get('/settings', [SettingController::class, 'index'])->name('admin.settings');
        Route::post('/settings', [SettingController::class, 'update'])->name('admin.settings.update');
        Route::post('/settings/oneid', [OneIdSettingsController::class, 'update'])->name('admin.settings.oneid.update');
        Route::post('/settings/admin-login-path/generate', [OneIdSettingsController::class, 'generateAdminPath'])->middleware('password.confirm')->name('admin.settings.admin-path.generate');
        Route::post('/settings/oneid/test-connection', [OneIdSettingsController::class, 'testConnection'])->name('admin.settings.oneid.test');
        Route::post('/settings/regenerate-cron-secret', [SettingController::class, 'regenerateCronSecret'])->name('admin.settings.regenerate-cron');
        Route::get('/scheduler/health', [SettingController::class, 'schedulerHealth'])->name('admin.scheduler.health');
        Route::post('/settings/scheduler', [SettingController::class, 'updateSchedulerThresholds'])->name('admin.settings.scheduler.update');
        Route::post('/settings/generate-vapid', [SettingController::class, 'generateVapidKeys'])->name('admin.settings.generate-vapid');
        Route::post('/settings/mail', [SettingController::class, 'updateMail'])->name('admin.settings.mail.update');
        Route::post('/settings/mail/test', [SettingController::class, 'testMail'])->name('admin.settings.mail.test');

        Route::get('/updater', [SystemUpdateController::class, 'index'])->name('admin.updater');
        Route::post('/updater/packages/upload', [SystemUpdateController::class, 'upload'])->name('admin.updater.packages.upload');
        Route::post('/updater/packages/select', [SystemUpdateController::class, 'selectPackage'])->name('admin.updater.packages.select');
        Route::post('/updater/packages/delete', [SystemUpdateController::class, 'deletePackage'])->name('admin.updater.packages.delete');
        Route::get('/updater/packages/download', [SystemUpdateController::class, 'downloadPackage'])->name('admin.updater.packages.download');
        Route::post('/updater/inspect', [SystemUpdateController::class, 'inspect'])->name('admin.updater.inspect');
        Route::post('/updater/install', [SystemUpdateController::class, 'install'])->name('admin.updater.install');
        Route::get('/updater/progress/{runId}', [SystemUpdateController::class, 'progress'])->where('runId', '[A-Za-z0-9._-]+')->name('admin.updater.progress');
        Route::post('/updater/archive-stale', [SystemUpdateController::class, 'archiveStale'])->name('admin.updater.archive-stale');
        Route::get('/updater/logs/{name}', [SystemUpdateController::class, 'downloadLog'])->where('name', '[^/]+')->name('admin.updater.logs.download');
        Route::post('/updater/logs/delete', [SystemUpdateController::class, 'deleteLog'])->name('admin.updater.logs.delete');
        Route::post('/updater/logs/delete-all', [SystemUpdateController::class, 'deleteAllLogs'])->name('admin.updater.logs.delete-all');
        Route::get('/updater/code-backups/{name}', [SystemUpdateController::class, 'downloadCodeBackup'])->where('name', '[^/]+')->name('admin.updater.code-backups.download');
        Route::post('/updater/code-backups/delete', [SystemUpdateController::class, 'deleteCodeBackup'])->name('admin.updater.code-backups.delete');
        Route::post('/updater/code-backups/delete-all', [SystemUpdateController::class, 'deleteAllCodeBackups'])->name('admin.updater.code-backups.delete-all');
        Route::get('/updater/db-backups/{name}', [SystemUpdateController::class, 'downloadDbBackup'])->where('name', '[^/]+')->name('admin.updater.db-backups.download');
        Route::post('/updater/db-backups/delete', [SystemUpdateController::class, 'deleteDbBackup'])->name('admin.updater.db-backups.delete');
        Route::post('/updater/db-backups/delete-all', [SystemUpdateController::class, 'deleteAllDbBackups'])->name('admin.updater.db-backups.delete-all');
        Route::post('/updater/history/delete', [SystemUpdateController::class, 'deleteHistory'])->name('admin.updater.history.delete');
        Route::post('/updater/history/clear', [SystemUpdateController::class, 'clearHistory'])->name('admin.updater.history.clear');

        Route::get('/cache-bypass', [CacheBypassController::class, 'index'])->name('admin.cache-bypass');
        Route::post('/cache-bypass', [CacheBypassController::class, 'update'])->name('admin.cache-bypass.update');

        // Security Audit Logs Viewer & Retention
        Route::get('/audit-logs', [SecurityAuditLogController::class, 'index'])->name('admin.audit-logs');
        Route::post('/audit-logs/settings', [SecurityAuditLogController::class, 'updateSettings'])->name('admin.audit-logs.settings');
        Route::post('/audit-logs/prune', [SecurityAuditLogController::class, 'prune'])->name('admin.audit-logs.prune');

        // Queues & Failed Jobs Monitor
        Route::get('/queues', [QueueMonitorController::class, 'index'])->name('admin.queues');
        Route::post('/queues/retry/{uuid}', [QueueMonitorController::class, 'retryFailed'])->where('uuid', '[A-Za-z0-9-]+')->name('admin.queues.retry');
        Route::post('/queues/retry-all', [QueueMonitorController::class, 'retryAll'])->name('admin.queues.retry-all');
        Route::post('/queues/forget/{uuid}', [QueueMonitorController::class, 'forgetFailed'])->where('uuid', '[A-Za-z0-9-]+')->name('admin.queues.forget');
        Route::post('/queues/flush', [QueueMonitorController::class, 'flushFailed'])->name('admin.queues.flush');
        Route::post('/queues/settings', [QueueMonitorController::class, 'updateSettings'])->name('admin.queues.settings');

        // Database Backups Manager
        Route::get('/backups', [BackupManagerController::class, 'index'])->name('admin.backups');
        Route::post('/backups/create', [BackupManagerController::class, 'create'])->name('admin.backups.create');
        Route::get('/backups/download', [BackupManagerController::class, 'download'])->name('admin.backups.download');
        Route::post('/backups/delete', [BackupManagerController::class, 'delete'])->name('admin.backups.delete');
        Route::post('/backups/settings', [BackupManagerController::class, 'updateSettings'])->name('admin.backups.settings');

        // Sessions & PWA Resume Tokens Manager
        Route::get('/sessions', [SessionTokenController::class, 'index'])->name('admin.sessions');
        Route::post('/sessions/tokens/{id}/revoke', [SessionTokenController::class, 'revokeToken'])->whereNumber('id')->name('admin.sessions.tokens.revoke');
        Route::post('/sessions/tokens/purge', [SessionTokenController::class, 'purgeExpiredTokens'])->name('admin.sessions.tokens.purge');
        Route::post('/sessions/terminate/{id}', [SessionTokenController::class, 'revokeSession'])->where('id', '[A-Za-z0-9_-]+')->name('admin.sessions.terminate');
        Route::post('/sessions/settings', [SessionTokenController::class, 'updateSettings'])->name('admin.sessions.settings');
    });
});

// Dedicated Native Admin Authentication (Zero OneID Dependency; configurable secret path + TOTP MFA)
Route::group(['middleware' => ['check.installation', 'set.locale', 'set.timezone']], function () {
    $adminLoginPath = AdminLoginPath::currentPath();

    Route::get('/' . $adminLoginPath, [AdminLoginController::class, 'showLoginForm'])->name('admin.login');
    Route::post('/' . $adminLoginPath, [AdminLoginController::class, 'login'])->middleware('throttle:5,1')->name('admin.login.submit');
    Route::get('/admin/mfa/challenge', [AdminMfaController::class, 'showChallenge'])->name('admin.mfa.challenge');
    Route::post('/admin/mfa/challenge', [AdminMfaController::class, 'verifyChallenge'])->middleware('throttle:5,1')->name('admin.mfa.challenge.verify');
    Route::post('/admin/logout', [AdminLoginController::class, 'logout'])->middleware('auth')->name('admin.logout');

    // Ordinary silent 404 on predictable /admin/login and all retired paths
    Route::any('/admin/login', fn () => abort(404));
    foreach (AdminLoginPath::retiredPaths() as $retiredPath) {
        if ($retiredPath !== $adminLoginPath && $retiredPath !== 'admin/login') {
            Route::any('/' . $retiredPath, fn () => abort(404));
        }
    }
});

// Central OneID Revocation Webhook Receiver (HMAC-SHA256 verified, CSRF-exempt)
Route::post('/api/webhooks/oneid', [OneIdWebhookController::class, 'handle'])
    ->middleware('throttle:60,1')
    ->name('webhooks.oneid');
