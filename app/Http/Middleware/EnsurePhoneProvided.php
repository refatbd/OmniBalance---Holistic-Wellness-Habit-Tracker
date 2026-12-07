<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePhoneProvided
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Setting::getBool('require_phone_completion', true)) {
            return $next($request);
        }

        $user = $request->user();

        if ($user && !$user->isAdmin() && empty($user->phone)) {
            $exemptRoutes = [
                'phone.complete',
                'phone.store',
                'logout',
                'lang.switch',
                'pwa.resume',
                'verification.notice',
                'verification.verify',
                'verification.send',
            ];

            if (!$request->routeIs($exemptRoutes) && !$request->is('admin*')) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Mobile phone number is required to continue.',
                        'redirect' => route('phone.complete'),
                    ], 403);
                }

                return redirect()->route('phone.complete');
            }
        }

        return $next($request);
    }
}
