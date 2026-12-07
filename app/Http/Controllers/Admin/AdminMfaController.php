<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PwaSessionController;
use App\Models\User;
use App\Support\SecurityAuditLogger;
use App\Support\TotpAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AdminMfaController extends Controller
{
    public function showSetup(Request $request): View
    {
        $user = Auth::user();
        $secret = (string) $request->session()->get('admin_mfa_pending_secret', '');

        if ($secret === '') {
            if ($user->hasTwoFactorEnabled()) {
                $secret = Crypt::decryptString((string) $user->two_factor_secret);
            } else {
                $secret = TotpAuthenticator::generateSecret();
                $request->session()->put('admin_mfa_pending_secret', $secret);
            }
        }

        $uri = TotpAuthenticator::provisioningUri(
            (string) config('app.name', 'OmniBalance'),
            (string) $user->email,
            $secret,
        );

        return view('admin.auth.mfa-setup', [
            'user' => $user,
            'secret' => $secret,
            'provisioningUri' => $uri,
            'recoveryCodes' => $request->session()->get('admin_mfa_fresh_recovery_codes', []),
        ]);
    }

    public function confirmSetup(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $user = Auth::user();
        $secret = (string) $request->session()->get('admin_mfa_pending_secret', '');
        if ($secret === '') {
            return back()->withErrors(['code' => 'Setup session expired. Refresh to generate a new secret key.']);
        }

        if (! TotpAuthenticator::verifyCode($secret, (string) $request->input('code'))) {
            SecurityAuditLogger::record('admin.mfa.setup_failed', 'failure', $user->id, 'user', $user->id, [], $request);

            return back()->withErrors(['code' => 'Invalid 6-digit authenticator code. Verify your device clock and try again.']);
        }

        $recovery = TotpAuthenticator::generateRecoveryCodes();

        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode($recovery['hashed'])),
            'two_factor_confirmed_at' => now('UTC'),
        ])->save();

        $request->session()->forget('admin_mfa_pending_secret');
        $request->session()->put('admin_mfa_verified', true);
        $request->session()->flash('admin_mfa_fresh_recovery_codes', $recovery['plain']);

        SecurityAuditLogger::record('admin.mfa.enabled', 'success', $user->id, 'user', $user->id, [], $request);

        return redirect()->route('admin.mfa.setup')
            ->with('success', 'Two-factor authentication is now enabled. Save your recovery codes below securely.');
    }

    public function showChallenge(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('admin_mfa_pending_user_id')) {
            return redirect()->route('admin.login');
        }

        return view('admin.auth.mfa-challenge');
    }

    public function verifyChallenge(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $userId = (int) $request->session()->get('admin_mfa_pending_user_id', 0);
        $admin = User::find($userId);

        if (! $admin || ! $admin->isAdmin() || ! $admin->hasTwoFactorEnabled()) {
            $request->session()->forget(['admin_mfa_pending_user_id', 'admin_mfa_remember']);

            return redirect()->route('admin.login')->withErrors(['email' => 'Authentication session expired. Please sign in again.']);
        }

        $input = trim((string) $request->input('code'));
        $secret = Crypt::decryptString((string) $admin->two_factor_secret);
        $verified = TotpAuthenticator::verifyCode($secret, $input);

        if ($verified) {
            $normalizedStep = (int) floor(time() / 30);
            $replayKey = "omnibalance.totp_used.{$admin->id}.{$normalizedStep}." . hash('sha256', $input);
            if (! Cache::add($replayKey, true, 120)) {
                $verified = false;
            }
        }

        if (! $verified && ! empty($admin->two_factor_recovery_codes)) {
            $verified = DB::transaction(function () use ($admin, $input): bool {
                $lockedAdmin = User::whereKey($admin->id)->lockForUpdate()->first();
                if (! $lockedAdmin || empty($lockedAdmin->two_factor_recovery_codes)) {
                    return false;
                }
                $hashedCodes = json_decode(Crypt::decryptString((string) $lockedAdmin->two_factor_recovery_codes), true) ?: [];
                foreach ($hashedCodes as $idx => $hashed) {
                    if (Hash::check(strtoupper($input), (string) $hashed)) {
                        unset($hashedCodes[$idx]);
                        $lockedAdmin->forceFill([
                            'two_factor_recovery_codes' => Crypt::encryptString((string) json_encode(array_values($hashedCodes))),
                        ])->save();
                        return true;
                    }
                }
                return false;
            });
        }

        if (! $verified) {
            SecurityAuditLogger::record('admin.mfa.challenge_failed', 'failure', $admin->id, 'user', $admin->id, [], $request);

            return back()->withErrors(['code' => 'Invalid authenticator or recovery code.']);
        }

        $remember = (bool) $request->session()->get('admin_mfa_remember', true);
        $request->session()->forget(['admin_mfa_pending_user_id', 'admin_mfa_remember']);

        Auth::guard('web')->login($admin, $remember);
        $request->session()->regenerate();
        $request->session()->put('auth.password_confirmed_at', time());
        $request->session()->put('admin_mfa_verified', true);

        SecurityAuditLogger::record('admin.login', 'success', $admin->id, 'user', $admin->id, ['mfa' => true], $request);

        return redirect()->intended(route('admin.dashboard'));
    }
}
