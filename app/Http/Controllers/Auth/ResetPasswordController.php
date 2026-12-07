<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\OneId\OneIdProvisioningService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class ResetPasswordController extends Controller
{
    public function showResetForm(Request $request, $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->email,
        ]);
    }

    public function reset(Request $request, OneIdProvisioningService $oneIdProvisioning)
    {
        $request->validate([
            'token'    => ['required'],
            'email'    => ['required', 'email'],
            // M9 fix: enforce complexity at password reset too
            'password' => ['required', 'confirmed', PasswordRule::min(8)->mixedCase()->numbers()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) use ($request, $oneIdProvisioning) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();
                $user->revokeAllPersistence();

                if ($user->oneid_sub && !$user->isAdmin()) {
                    $oneIdProvisioning->updatePassword($user, $password);
                }

                event(new PasswordReset($user));

                // H5 fix: log password reset
                Log::info('Password reset completed', ['user_id' => $user->id, 'ip' => $request->ip()]);
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('success', 'Your password has been reset. Please sign in.');
        }

        return back()->withErrors(['email' => __($status)]);
    }
}
