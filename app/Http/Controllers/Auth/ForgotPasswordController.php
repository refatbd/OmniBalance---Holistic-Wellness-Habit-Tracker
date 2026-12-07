<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\TurnstileRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    public function showLinkRequestForm()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request)
    {
        $request->validate([
            'email'                 => ['required', 'email'],
            'cf-turnstile-response' => ['nullable', new TurnstileRule()],
        ]);

        $status = Password::sendResetLink($request->only('email'));

        // H5 fix: log password reset request (use warning level since it could indicate credential stuffing)
        Log::info('Password reset requested', ['email' => $request->email, 'ip' => $request->ip()]);

        // Always report success-style messaging to avoid leaking which emails exist.
        if ($status === Password::RESET_LINK_SENT) {
            return back()->with('success', __($status));
        }

        return back()->with('success', 'If that email is registered, a reset link has been sent.');
    }
}
