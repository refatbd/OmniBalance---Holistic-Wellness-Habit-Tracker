<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PwaSessionController;
use App\Models\Setting;
use App\Models\User;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administrative Authentication: 100% Native Local Database Only.
 *
 * Enforces TOTP MFA challenge when enrolled and guides first-time setup
 * when admin MFA enforcement is enabled.
 */
class AdminLoginController extends Controller
{
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check() && Auth::user()->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email'    => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $admin = User::where('email', $credentials['email'])
            ->where('role', 'admin')
            ->first();

        if (! $admin || ! Hash::check($credentials['password'], (string) $admin->password)) {
            Log::warning('Failed admin portal login attempt', [
                'email_masked' => SecurityAuditLogger::maskEmail((string) $request->email),
                'ip' => $request->ip(),
            ]);
            SecurityAuditLogger::record('admin.login.failed', 'failure', null, 'user', null, [
                'email_masked' => SecurityAuditLogger::maskEmail((string) $request->email),
            ], $request);

            throw ValidationException::withMessages([
                'email' => 'These administrative credentials do not match our records.',
            ]);
        }

        if ($admin->is_suspended) {
            SecurityAuditLogger::record('admin.login.suspended', 'failure', $admin->id, 'user', $admin->id, [], $request);
            throw ValidationException::withMessages([
                'email' => 'This administrator account is suspended.',
            ]);
        }

        $remember = $request->boolean('remember', true);

        if ($admin->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put([
                'admin_mfa_pending_user_id' => $admin->id,
                'admin_mfa_remember' => $remember,
            ]);

            return redirect()->route('admin.mfa.challenge');
        }

        Auth::guard('web')->login($admin, $remember);
        $request->session()->regenerate();
        $request->session()->put('auth.password_confirmed_at', time());
        $request->session()->forget('admin_mfa_verified');

        Log::info('Admin portal login', ['admin_id' => $admin->id, 'ip' => $request->ip()]);
        SecurityAuditLogger::record('admin.login', 'success', $admin->id, 'user', $admin->id, ['mfa' => false], $request);

        if (Setting::getBool('admin_mfa_required', true)) {
            return redirect()->route('admin.mfa.setup')
                ->with('warning', 'Configure Two-Factor Authentication to complete administrator setup.');
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            $admin = Auth::user();
            SecurityAuditLogger::record('admin.logout', 'success', $admin->id, 'user', $admin->id, [], $request);
            $admin->revokeAllPersistence($request->session()->getId());
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
