<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminMfaEnrolled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user || ! $user->isAdmin()) {
            return $next($request);
        }

        if ($request->routeIs('admin.mfa.*', 'admin.logout')) {
            return $next($request);
        }

        if (Setting::getBool('admin_mfa_required', true) && ! $user->hasTwoFactorEnabled()) {
            return redirect()->route('admin.mfa.setup')
                ->with('warning', 'Multi-Factor Authentication (2FA) is required for administrator accounts.');
        }

        // Enforce per-session TOTP verification whenever 2FA is enabled on the admin record.
        if ($user->hasTwoFactorEnabled() && $request->session()->get('admin_mfa_verified') !== true) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Multi-factor authentication verification is required for this session.']);
        }

        return $next($request);
    }
}
