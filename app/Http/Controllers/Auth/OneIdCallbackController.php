<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PwaSessionController;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DefaultActivitySeeder;
use Database\Seeders\DefaultFoodSeeder;
use Database\Seeders\DefaultItemSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OneIdCallbackController extends Controller
{
    public function handle(Request $request): RedirectResponse
    {
        if (!Setting::getBool('oneid_enabled', false)) {
            abort(404);
        }

        $code = $request->query('code');
        $state = $request->query('state');

        if (!$state || $state !== session('oidc_state')) {
            abort(403, 'Invalid or expired OIDC state parameter.');
        }
        session()->forget('oidc_state');

        if (!$code) {
            return redirect()->route('login')->withErrors(['error' => 'Authorization code was not returned by OneID.']);
        }

        $baseUrl = rtrim((string) Setting::getValue('oneid_base_url', ''), '/');
        $clientId = (string) Setting::getValue('oneid_client_id', '');
        $clientSecret = Setting::getSecret('oneid_client_secret');
        $redirectUri = (string) Setting::getValue('oneid_redirect_uri', url('/auth/oneid/callback'));
        $codeVerifier = (string) session()->pull('oidc_code_verifier', '');
        $expectedNonce = (string) session()->pull('oidc_nonce', '');

        try {
            $tokenRes = Http::timeout(8)->withOptions(['allow_redirects' => false])->asForm()->post("{$baseUrl}/oauth/token", [
                'grant_type'    => 'authorization_code',
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri'  => $redirectUri,
                'code'          => $code,
                'code_verifier' => $codeVerifier,
            ]);
        } catch (Throwable $e) {
            Log::error('OneID token exchange exception: ' . $e->getMessage());
            return redirect()->route('login')->withErrors(['error' => 'Unable to reach OneID token endpoint.']);
        }

        if (!$tokenRes->successful()) {
            return redirect()->route('login')->withErrors(['error' => 'Failed to retrieve access token from OneID.']);
        }

        $accessToken = (string) $tokenRes->json('access_token', '');
        if ($accessToken === '') {
            return redirect()->route('login')->withErrors(['error' => 'Missing access token in OneID response.']);
        }

        $idToken = (string) $tokenRes->json('id_token', '');
        $idTokenClaims = null;
        if ($idToken !== '') {
            $parts = explode('.', $idToken);
            if (count($parts) !== 3) {
                return redirect()->route('login')->withErrors(['error' => 'Malformed OIDC id_token returned by OneID.']);
            }
            $payloadJson = base64_decode(strtr($parts[1], '-_', '+/'), true);
            $idTokenClaims = is_string($payloadJson) ? json_decode($payloadJson, true) : null;
            if (! is_array($idTokenClaims)) {
                return redirect()->route('login')->withErrors(['error' => 'Unreadable OIDC id_token claims.']);
            }
            $aud = $idTokenClaims['aud'] ?? null;
            $audOk = is_array($aud) ? in_array($clientId, $aud, true) : ($aud === $clientId);
            $expOk = isset($idTokenClaims['exp']) && is_numeric($idTokenClaims['exp']) && ((int) $idTokenClaims['exp'] >= time() - 30);
            $issOk = empty($idTokenClaims['iss']) || str_starts_with(rtrim((string) $idTokenClaims['iss'], '/'), $baseUrl);
            $nonceOk = $expectedNonce === '' || hash_equals($expectedNonce, (string) ($idTokenClaims['nonce'] ?? ''));
            if (! $audOk || ! $expOk || ! $issOk || ! $nonceOk) {
                return redirect()->route('login')->withErrors(['error' => 'OIDC id_token claim validation failed.']);
            }
        }

        try {
            $userInfoRes = Http::timeout(8)->withToken($accessToken)->get("{$baseUrl}/oauth/userinfo");
        } catch (Throwable $e) {
            Log::error('OneID userinfo exception: ' . $e->getMessage());
            return redirect()->route('login')->withErrors(['error' => 'Unable to reach OneID userinfo endpoint.']);
        }

        if (!$userInfoRes->successful()) {
            return redirect()->route('login')->withErrors(['error' => 'Failed to retrieve user claims from OneID.']);
        }

        $claims = $userInfoRes->json() ?? [];
        $sub = (string) ($claims['sub'] ?? '');
        $email = (string) ($claims['email'] ?? '');

        if ($sub === '' || $email === '') {
            return redirect()->route('login')->withErrors(['error' => 'Incomplete identity claims returned by OneID.']);
        }

        if (is_array($idTokenClaims) && isset($idTokenClaims['sub']) && (string) $idTokenClaims['sub'] !== $sub) {
            return redirect()->route('login')->withErrors(['error' => 'OIDC subject mismatch between id_token and userinfo.']);
        }

        $emailVerified = ($claims['email_verified'] ?? false) === true;
        $user = User::where('oneid_sub', $sub)->first();

        if (!$user) {
            $existingByEmail = User::where('email', $email)->first();

            if ($existingByEmail) {
                // Zero-OneID Mandate for Admins: external SSO can never escalate into an admin account.
                if ($existingByEmail->isAdmin()) {
                    abort(403, 'Administrative accounts must sign in locally via the native admin portal.');
                }

                // Never silently link an unauthenticated OIDC login to an existing password account
                // unless email_verified is strictly true AND the caller already proved local ownership.
                if (! $emailVerified || ! Auth::check() || Auth::id() !== $existingByEmail->id) {
                    return redirect()->route('login')->withErrors([
                        'error' => 'An account with this email already exists. Please sign in with your password first to link OneID.',
                    ]);
                }

                $user = $existingByEmail;
                $user->update([
                    'oneid_sub'          => $sub,
                    'phone'              => $user->phone ?: ($claims['phone'] ?? null),
                    'phone_country_code' => $user->phone_country_code ?: ($claims['phone_country_code'] ?? '+880'),
                    'country'            => $user->country ?: ($claims['country'] ?? 'BD'),
                    'email_verified_at'  => $user->email_verified_at ?: now(),
                ]);
            } else {
                $user = new User([
                    'oneid_sub'          => $sub,
                    'name'               => $claims['name'] ?? explode('@', $email)[0],
                    'email'              => $email,
                    'phone'              => $claims['phone'] ?? null,
                    'phone_country_code' => $claims['phone_country_code'] ?? '+880',
                    'country'            => strtoupper((string) ($claims['country'] ?? 'BD')),
                    'language'           => session('locale', 'bn'),
                    'timezone'           => 'Asia/Dhaka',
                ]);
                $user->forceFill([
                    'role'              => 'user',
                    'email_verified_at' => $emailVerified ? now() : null,
                ])->save();

                foreach (DefaultItemSeeder::getDefaultItems() as $item) {
                    $user->items()->create(array_merge($item, ['stock' => 50]));
                }
                foreach (DefaultActivitySeeder::getDefaultActivities() as $activity) {
                    $user->activities()->create($activity);
                }
                foreach (DefaultFoodSeeder::getDefaultFoods() as $food) {
                    $user->foods()->create($food);
                }
            }
        } elseif ($user->isAdmin()) {
            abort(403, 'Administrative accounts must sign in locally via the native admin portal.');
        }

        if ($user->is_suspended || Cache::has("omnibalance.user_revoked.{$user->id}")) {
            return redirect()->route('login')->withErrors(['error' => 'Your account has been suspended or revoked.']);
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->flash('pwa_resume_token', PwaSessionController::issueFor($user));

        if (Setting::getBool('require_phone_completion', true) && empty($user->phone)) {
            return redirect()->route('phone.complete');
        }

        return redirect()->intended(route('dashboard'));
    }
}
