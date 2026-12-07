<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use App\Models\User;
use App\Models\Setting;
use App\Rules\NotDisposableEmail;
use App\Rules\TurnstileRule;
use App\Services\Geo\CountryData;
use App\Services\OneId\OneIdProvisioningService;
use App\Services\OneId\OneIdService;
use App\Support\SecurityAuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Database\Seeders\DefaultItemSeeder;
use Database\Seeders\DefaultActivitySeeder;
use Database\Seeders\DefaultFoodSeeder;

class AuthController extends Controller
{
    public function showLoginForm(OneIdService $oneIdService)
    {
        $strategy = Setting::getValue('auth_strategy', 'local_only');
        $oneIdEnabled = Setting::getBool('oneid_enabled', false);

        if ($oneIdEnabled && $strategy === 'oneid_only' && Setting::getBool('oneid_auto_redirect', false)) {
            return redirect()->route('auth.oneid.redirect');
        }

        $socialProviders = [];
        if ($oneIdEnabled && in_array($strategy, ['hybrid', 'oneid_only'], true)) {
            foreach ($oneIdService->getSupportedSocialProviderDetails() as $provider) {
                $pKey = strtolower((string) ($provider['key'] ?? ''));
                if ($pKey === '') {
                    continue;
                }
                $socialProviders[] = [
                    'key'  => $pKey,
                    'name' => $provider['name'] ?? ucfirst($pKey),
                    'url'  => route('auth.oneid.social', ['provider' => $pKey]),
                ];
            }
        }

        $ssoTitle = Setting::getValue('oneid_login_title') ?: __('Single Sign-On');
        $ssoSubtitle = Setting::getValue('oneid_login_subtitle') ?: __('Direct password login is disabled. Please sign in via OneID.');
        $ssoBtnText = Setting::getValue('oneid_btn_text') ?: __('Continue with OneID');

        return view('auth.login', [
            'strategy'        => $strategy,
            'oneIdEnabled'    => $oneIdEnabled,
            'showOneIdButton' => $oneIdEnabled && in_array($strategy, ['hybrid', 'oneid_only'], true),
            'showLocalForm'   => !($oneIdEnabled && $strategy === 'oneid_only'),
            'socialProviders' => $socialProviders,
            'ssoTitle'        => $ssoTitle,
            'ssoSubtitle'     => $ssoSubtitle,
            'ssoBtnText'      => $ssoBtnText,
        ]);
    }

    public function redirectToOneId()
    {
        return $this->buildOidcRedirect();
    }

    public function redirectToSocial(string $provider)
    {
        $allowedProviders = ['google', 'facebook', 'github', 'apple', 'microsoft', 'discord', 'x', 'gitlab', 'linkedin'];
        $key = strtolower(trim($provider));

        if (!in_array($key, $allowedProviders, true)) {
            return redirect()->route('login')->withErrors(['error' => "Unsupported social provider [{$provider}]."]);
        }

        return $this->buildOidcRedirect(['provider' => $key]);
    }

    protected function buildOidcRedirect(array $extraParams = [])
    {
        if (!Setting::getBool('oneid_enabled', false)) {
            return redirect()->route('login')->withErrors(['error' => 'OneID authentication is currently disabled.']);
        }

        $baseUrl = rtrim((string) Setting::getValue('oneid_base_url', ''), '/');
        $clientId = trim((string) Setting::getValue('oneid_client_id', ''));
        $redirectUri = trim((string) Setting::getValue('oneid_redirect_uri', url('/auth/oneid/callback'))) ?: url('/auth/oneid/callback');

        if ($baseUrl === '' || $clientId === '') {
            return redirect()->route('login')->withErrors(['error' => 'OneID Base URL and Client ID are not configured yet.']);
        }

        $state = Str::random(40);
        $nonce = Str::random(40);
        session()->put('oidc_state', $state);
        session()->put('oidc_nonce', $nonce);

        $codeVerifier = Str::random(64);
        session()->put('oidc_code_verifier', $codeVerifier);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        $params = array_merge([
            'client_id'             => $clientId,
            'redirect_uri'          => $redirectUri,
            'response_type'         => 'code',
            'scope'                 => 'openid profile email phone country',
            'state'                 => $state,
            'nonce'                 => $nonce,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
        ], $extraParams);

        return redirect()->away("{$baseUrl}/oauth/authorize?" . http_build_query($params));
    }

    public function login(Request $request, OneIdProvisioningService $oneIdProvisioning)
    {
        $strategy = Setting::getValue('auth_strategy', 'local_only');
        if (Setting::getBool('oneid_enabled', false) && $strategy === 'oneid_only') {
            abort(403, 'Direct password login is disabled for customers.');
        }

        $credentials = $request->validate([
            'email'                 => 'required|email',
            'password'              => 'required',
            'cf-turnstile-response' => [new TurnstileRule()],
        ]);

        if (Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password']], $request->boolean('remember', true))) {
            if (Auth::user()->is_suspended) {
                $userId = Auth::id();
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                Log::warning('Login attempt by suspended user', ['user_id' => $userId, 'ip' => $request->ip()]);
                return back()->withErrors(['email' => 'Your account has been suspended by the administrator.']);
            }

            $request->session()->regenerate();
            $user = Auth::user();
            $request->session()->flash('pwa_resume_token', PwaSessionController::issueFor($user));

            if (!$user->isAdmin() && empty($user->oneid_sub) && $strategy === 'hybrid') {
                try {
                    $oneIdProvisioning->provisionWithPassword($user, $credentials['password']);
                } catch (\Throwable) {
                    // Shadow sync failures must never block immediate login
                }
            }

            Log::info('User login', ['user_id' => Auth::id(), 'ip' => $request->ip()]);
            SecurityAuditLogger::record('auth.login', 'success', $user->id, 'user', $user->id, [], $request);

            if ($user->isAdmin()) {
                return redirect()->route('admin.dashboard');
            }

            if (Setting::getBool('require_phone_completion', true) && empty($user->phone)) {
                return redirect()->route('phone.complete');
            }

            return redirect()->route('dashboard');
        }

        Log::warning('Failed login attempt', [
            'email_masked' => SecurityAuditLogger::maskEmail((string) $request->email),
            'ip' => $request->ip(),
        ]);
        SecurityAuditLogger::record('auth.login.failed', 'failure', null, 'user', null, [
            'email_masked' => SecurityAuditLogger::maskEmail((string) $request->email),
        ], $request);

        return back()->withErrors(['email' => 'The provided credentials do not match our records.'])->onlyInput('email');
    }

    public function showRegistrationForm(Request $request)
    {
        if (Setting::get('enable_registration', '1') !== '1') {
            abort(403, 'Registration is currently disabled.');
        }

        $strategy = Setting::getValue('auth_strategy', 'local_only');
        if (Setting::getBool('oneid_enabled', false) && $strategy === 'oneid_only') {
            return redirect()->route('login');
        }

        $countries = CountryData::all();
        $defaultCountry = CountryData::detectVisitorCountry($request, 'BD');
        $defaultDialCode = CountryData::getDialCode($defaultCountry, '+880');
        $cloudflareDetected = Setting::getBool('cloudflare_geoip_enabled', true)
            && !empty($request->header('CF-IPCountry'))
            && CountryData::has((string) $request->header('CF-IPCountry'));

        return view('auth.register', compact('countries', 'defaultCountry', 'defaultDialCode', 'cloudflareDetected'));
    }

    public function register(Request $request, OneIdProvisioningService $oneIdProvisioning)
    {
        if (Setting::get('enable_registration', '1') !== '1') {
            abort(403, 'Registration is currently disabled.');
        }

        $strategy = Setting::getValue('auth_strategy', 'local_only');
        if (Setting::getBool('oneid_enabled', false) && $strategy === 'oneid_only') {
            abort(403, 'Local registration is disabled.');
        }

        $phoneRule = Setting::getBool('require_phone_completion', true)
            ? ['required', 'string', 'min:6', 'max:25', 'regex:/^[0-9\-\s\(\)]+$/']
            : ['nullable', 'string', 'min:6', 'max:25', 'regex:/^[0-9\-\s\(\)]+$/'];

        $request->validate([
            'name'                  => 'required|string|max:255',
            'email'                 => ['required', 'string', 'email', 'max:255', 'unique:users', new NotDisposableEmail()],
            'country'               => ['nullable', 'string', 'max:5'],
            'phone_country_code'    => ['nullable', 'string', 'max:10'],
            'phone'                 => $phoneRule,
            'timezone'              => 'required|string|timezone',
            'password'              => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
            'cf-turnstile-response' => [new TurnstileRule()],
        ]);

        $cleanPhone = $request->filled('phone') ? preg_replace('/[^\d]/', '', (string) $request->phone) : null;

        $user = new User([
            'name'               => $request->name,
            'email'              => $request->email,
            'country'            => strtoupper((string) ($request->country ?: 'BD')),
            'phone_country_code' => $request->phone_country_code ?: '+880',
            'phone'              => $cleanPhone,
            'password'           => Hash::make($request->password),
            'language'           => session('locale', 'bn'),
            'timezone'           => $request->timezone,
        ]);
        $user->forceFill(['role' => 'user'])->save();

        // Inject default items (Food/Supplements) for the new user
        $defaultItems = DefaultItemSeeder::getDefaultItems();
        foreach ($defaultItems as $item) {
            $user->items()->create(array_merge($item, ['stock' => 50]));
        }

        // Inject default Activities/Habits (Exercise/Meditation)
        $defaultActivities = DefaultActivitySeeder::getDefaultActivities();
        foreach ($defaultActivities as $activity) {
            $user->activities()->create($activity);
        }

        // Inject default Bangladeshi regular foods for 5-slot meal logging
        foreach (DefaultFoodSeeder::getDefaultFoods() as $food) {
            $user->foods()->create($food);
        }

        if ($strategy === 'hybrid') {
            try {
                if (Setting::getBool('oneid_sync_local_to_oneid', false)) {
                    $oneIdProvisioning->syncLocalUserToOneId($user, $request->password);
                } else {
                    $oneIdProvisioning->provisionWithPassword($user, $request->password);
                }
            } catch (\Throwable) {
                // Keep registration non-blocking if OneID is transiently unreachable
            }
        }

        // "remember" the new user too, for the same persistent-login experience.
        Auth::login($user, true);
        $request->session()->regenerate();

        // Durable PWA resume token (see login()) so the session survives a force-stop.
        $request->session()->flash('pwa_resume_token', PwaSessionController::issueFor($user));

        // Send the email-verification link. Wrapped so a misconfigured/missing SMTP
        // server can never break registration — the user still lands on the
        // "verify your email" screen, where they can resend once mail is working.
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            Log::error('Failed to send verification email on registration', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);
        }

        // H5 fix: log new registration
        Log::info('New user registered', ['user_id' => $user->id, 'ip' => $request->ip()]);
        SecurityAuditLogger::record('auth.register', 'success', $user->id, 'user', $user->id, [], $request);

        return redirect()->route('dashboard')->with('success', 'Welcome! We have added some default items and activities to get you started.');
    }

    public function logout(Request $request)
    {
        // H5 fix: log logout before session is destroyed
        if (Auth::check()) {
            $user = Auth::user();
            Log::info('User logout', ['user_id' => $user->id, 'ip' => $request->ip()]);
            SecurityAuditLogger::record('auth.logout', 'success', $user->id, 'user', $user->id, [], $request);
            $user->revokeAllPersistence($request->session()->getId());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Belt-and-braces: explicitly forget the long-lived "remember me" cookie.
        // Because login always issues it (Auth::attempt(..., true)), a surviving
        // recaller cookie would silently re-authenticate the user on the next PWA
        // launch — making logout look like it didn't work. Auth::logout() queues a
        // forget for it, but we also queue forgets for the exact recaller cookie
        // name and the session cookie so nothing can restore the session.
        $rememberCookie = Auth::getRecallerName(); // e.g. remember_web_<hash>
        $response = redirect('/');
        $response->withCookie(Cookie::forget($rememberCookie));
        $response->withCookie(Cookie::forget(config('session.cookie')));

        return $response;
    }
}
