<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\OneId\OneIdService;
use App\Support\AdminLoginPath;
use App\Support\SecurityAuditLogger;
use App\Support\UrlSafetyValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

class OneIdSettingsController extends Controller
{
    public function update(Request $request, OneIdService $oneIdService): RedirectResponse
    {
        $validated = $request->validate([
            'oneid_enabled'             => ['nullable', 'in:0,1,true,false,on'],
            'auth_strategy'             => ['required', 'in:local_only,hybrid,oneid_only'],
            'oneid_auto_redirect'       => ['nullable', 'in:0,1,true,false,on'],
            'oneid_base_url'            => ['nullable', 'url', 'max:255'],
            'oneid_client_id'           => ['nullable', 'string', 'max:255'],
            'oneid_client_secret'       => ['nullable', 'string', 'max:500'],
            'oneid_redirect_uri'        => ['nullable', 'url', 'max:500'],
            'oneid_sync_local_to_oneid' => ['nullable', 'in:0,1,true,false,on'],
            'oneid_login_title'         => ['nullable', 'string', 'max:120'],
            'oneid_login_subtitle'      => ['nullable', 'string', 'max:500'],
            'oneid_btn_text'            => ['nullable', 'string', 'max:120'],
            'admin_login_path'          => ['required', 'string', 'min:4', 'max:80', 'regex:/^[a-zA-Z0-9\-_\/]+$/'],
            'admin_mfa_required'        => ['nullable', 'in:0,1,true,false,on'],
            'cloudflare_geoip_enabled'  => ['nullable', 'in:0,1,true,false,on'],
            'require_phone_completion'  => ['nullable', 'in:0,1,true,false,on'],
            'block_disposable_emails'   => ['nullable', 'in:0,1,true,false,on'],
            'blocked_email_domains'     => ['nullable', 'string', 'max:5000'],
            'turnstile_enabled'         => ['nullable', 'in:0,1,true,false,on'],
            'turnstile_site_key'        => ['nullable', 'string', 'max:255'],
            'turnstile_secret_key'      => ['nullable', 'string', 'max:255'],
            'turnstile_theme'           => ['nullable', 'in:auto,light,dark'],
        ]);

        $baseUrl = rtrim((string) ($validated['oneid_base_url'] ?? ''), '/');
        if ($baseUrl !== '') {
            try {
                UrlSafetyValidator::validateExternalUrl($baseUrl);
            } catch (InvalidArgumentException $e) {
                return back()->withErrors(['oneid_base_url' => $e->getMessage()])->withInput();
            }
        }

        $adminLoginPath = strtolower(trim((string) $validated['admin_login_path'], '/'));
        $currentAdminPath = AdminLoginPath::currentPath();

        if ($adminLoginPath !== $currentAdminPath) {
            $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
            if ($confirmedAt === 0 || (time() - $confirmedAt) > 900) {
                return redirect()->route('password.confirm')
                    ->with('error', 'Confirm your password before modifying the secret admin portal URL.');
            }

            if (AdminLoginPath::hasCollision($adminLoginPath)) {
                return back()->withErrors([
                    'admin_login_path' => 'This secret admin login path collides with a reserved keyword or existing route. Choose another unique slug.',
                ])->withInput();
            }

            AdminLoginPath::updatePath($adminLoginPath);
            SecurityAuditLogger::record('admin.login_path.changed', 'success', Auth::id(), 'settings', AdminLoginPath::SETTING_KEY, [
                'admin_login_path' => $adminLoginPath,
            ], $request);
        }

        $oldBaseUrl = Setting::getValue('oneid_base_url', '');

        Setting::setValue('oneid_enabled', $request->boolean('oneid_enabled') ? '1' : '0');
        Setting::setValue('auth_strategy', $validated['auth_strategy']);
        Setting::setValue('oneid_auto_redirect', $request->boolean('oneid_auto_redirect') ? '1' : '0');
        Setting::setValue('oneid_base_url', $baseUrl);
        Setting::setValue('oneid_client_id', trim((string) ($validated['oneid_client_id'] ?? '')));
        Setting::setValue('oneid_redirect_uri', trim((string) ($validated['oneid_redirect_uri'] ?? '')));
        Setting::setValue('oneid_sync_local_to_oneid', $request->boolean('oneid_sync_local_to_oneid') ? 'true' : 'false');
        Setting::setValue('oneid_login_title', trim((string) ($validated['oneid_login_title'] ?? '')));
        Setting::setValue('oneid_login_subtitle', trim((string) ($validated['oneid_login_subtitle'] ?? '')));
        Setting::setValue('oneid_btn_text', trim((string) ($validated['oneid_btn_text'] ?? '')));
        Setting::setValue('admin_mfa_required', $request->boolean('admin_mfa_required', Setting::getBool('admin_mfa_required', true)) ? '1' : '0');

        Setting::setValue('cloudflare_geoip_enabled', $request->boolean('cloudflare_geoip_enabled') ? 'true' : 'false');
        Setting::setValue('require_phone_completion', $request->boolean('require_phone_completion') ? '1' : '0');
        Setting::setValue('block_disposable_emails', $request->boolean('block_disposable_emails') ? '1' : '0');
        Setting::setValue('blocked_email_domains', trim((string) ($validated['blocked_email_domains'] ?? '')));
        Setting::setValue('turnstile_enabled', $request->boolean('turnstile_enabled') ? '1' : '0');
        Setting::setValue('turnstile_site_key', trim((string) ($validated['turnstile_site_key'] ?? '')));
        Setting::setValue('turnstile_theme', $validated['turnstile_theme'] ?? 'auto');

        if ($request->filled('oneid_client_secret')) {
            Setting::setSecret('oneid_client_secret', (string) $validated['oneid_client_secret']);
        }
        if ($request->filled('turnstile_secret_key')) {
            Setting::setSecret('turnstile_secret_key', (string) $validated['turnstile_secret_key']);
        }

        $oneIdService->clearDiscoveryCache($oldBaseUrl);
        $oneIdService->clearDiscoveryCache();

        SecurityAuditLogger::record('admin.security_settings.updated', 'success', Auth::id(), 'settings', 'oneid', [
            'auth_strategy' => $validated['auth_strategy'],
        ], $request);

        return back()->with('success', 'OneID SSO & authentication security settings saved.');
    }

    public function generateAdminPath(Request $request): RedirectResponse
    {
        $candidate = AdminLoginPath::generateRandomPath();
        while (AdminLoginPath::hasCollision($candidate)) {
            $candidate = AdminLoginPath::generateRandomPath();
        }

        AdminLoginPath::updatePath($candidate);
        SecurityAuditLogger::record('admin.login_path.rotated', 'success', Auth::id(), 'settings', AdminLoginPath::SETTING_KEY, [], $request);

        return redirect()->route('admin.settings')->with('success', 'A new secret admin login URL has been generated.');
    }

    public function testConnection(Request $request): JsonResponse
    {
        $savedBaseUrl = rtrim((string) Setting::getValue('oneid_base_url', ''), '/');
        $requestedBaseUrl = rtrim((string) $request->input('oneid_base_url', ''), '/');
        $baseUrl = $requestedBaseUrl !== '' ? $requestedBaseUrl : $savedBaseUrl;
        $clientId = trim((string) ($request->input('oneid_client_id') ?: Setting::getValue('oneid_client_id', '')));

        // Never forward a stored client_secret to an unsaved/modified Base URL.
        $urlChanged = $requestedBaseUrl !== '' && $savedBaseUrl !== '' && ! hash_equals($savedBaseUrl, $requestedBaseUrl);
        $providedSecret = (string) $request->input('oneid_client_secret', '');
        if ($urlChanged && $providedSecret === '') {
            return response()->json([
                'success' => false,
                'message' => 'Please enter the Client Secret when testing a different OneID Base URL.',
            ], 422);
        }

        $clientSecret = $providedSecret !== '' ? $providedSecret : Setting::getSecret('oneid_client_secret');

        if ($baseUrl === '' || $clientId === '' || $clientSecret === '') {
            return response()->json([
                'success' => false,
                'message' => 'Please provide OneID Base URL, Client ID, and Client Secret before testing.',
            ], 422);
        }

        try {
            UrlSafetyValidator::validateExternalUrl($baseUrl);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        try {
            $startTime = microtime(true);

            $discovery = Http::timeout(5)
                ->withOptions(['allow_redirects' => false])
                ->acceptJson()
                ->get("{$baseUrl}/.well-known/openid-configuration");

            if (! $discovery->successful()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to fetch OpenID configuration. Verify domain reachability and SSL certificates.',
                ], 502);
            }

            $handshake = Http::timeout(5)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders([
                    'X-Client-ID'     => $clientId,
                    'X-Client-Secret' => $clientSecret,
                    'Accept'          => 'application/json',
                ])
                ->get("{$baseUrl}/api/v1/provisioning/test-connection");

            $latency = round((microtime(true) - $startTime) * 1000, 2);

            if ($handshake->status() === 401 || $handshake->status() === 403) {
                return response()->json([
                    'success' => false,
                    'message' => 'Connected to OneID authority, but Client ID or Client Secret was rejected (invalid or revoked).',
                ], 401);
            }

            if (! $handshake->successful()) {
                return response()->json([
                    'success' => false,
                    'message' => "OneID authority returned an error status: {$handshake->status()}",
                ], $handshake->status());
            }

            $data = $handshake->json() ?? [];
            $issuer = $data['server']['issuer'] ?? $baseUrl;

            return response()->json([
                'success' => true,
                'message' => "✓ Connection Verified! Connected to OneID authority ({$issuer}) in {$latency}ms.",
                'data'    => $data,
            ]);
        } catch (Throwable) {
            return response()->json([
                'success' => false,
                'message' => 'Connection diagnostic failed. Check server logs or remote host availability.',
            ], 500);
        }
    }
}
