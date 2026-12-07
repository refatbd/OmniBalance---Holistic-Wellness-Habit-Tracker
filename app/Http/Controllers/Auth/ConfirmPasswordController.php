<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ConfirmPasswordController extends Controller
{
    public function show(): View
    {
        return view('auth.confirm-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = Auth::user();
        if (! $user || ! Hash::check((string) $request->input('password'), (string) $user->password)) {
            SecurityAuditLogger::record('auth.sudo.failed', 'failure', $user?->id, 'user', $user?->id, [], $request);

            return back()->withErrors(['password' => 'The provided password is incorrect.']);
        }

        $request->session()->put('auth.password_confirmed_at', time());
        SecurityAuditLogger::record('auth.sudo.confirmed', 'success', $user->id, 'user', $user->id, [], $request);

        return redirect()->intended(route('admin.settings'));
    }
}
