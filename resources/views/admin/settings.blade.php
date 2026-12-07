@extends('layouts.app')

@section('content')
<div class="p-4 pb-24">
    <div class="mb-6">
        <h2 class="text-xl font-bold text-gray-800 dark:text-gray-100">Global Settings</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Configure application behavior</p>
    </div>

    @if(session('success'))
        <div class="bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 p-3 rounded-xl mb-4 text-sm text-center">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 p-3 rounded-xl mb-4 text-sm text-center">
            {{ session('error') }}
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-300 rounded-xl p-4 mb-4 text-sm">
            <p class="font-bold mb-2">Please fix the following:</p>
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- App Settings --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <form action="{{ route('admin.settings.update') }}" method="POST" class="p-5 space-y-5">
            @csrf

            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Application Name</label>
                <input type="text" name="app_name" value="{{ old('app_name', $appName) }}" required
                       class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                <p class="text-[10px] text-gray-500 mt-1">This will update the header and welcome page.</p>
            </div>

            <div class="pt-2 border-t border-gray-100 dark:border-gray-700">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-3">User Registration</label>

                <div class="flex items-center space-x-6">
                    <label class="flex items-center">
                        <input type="radio" name="enable_registration" value="1" class="text-primary focus:ring-primary h-4 w-4" {{ old('enable_registration', $enableRegistration) == '1' ? 'checked' : '' }}>
                        <span class="ml-2 text-sm text-gray-700 dark:text-gray-300">Enabled (Open)</span>
                    </label>
                    <label class="flex items-center">
                        <input type="radio" name="enable_registration" value="0" class="text-red-500 focus:ring-red-500 h-4 w-4" {{ old('enable_registration', $enableRegistration) == '0' ? 'checked' : '' }}>
                        <span class="ml-2 text-sm text-gray-700 dark:text-gray-300">Disabled (Private)</span>
                    </label>
                </div>
                <p class="text-[10px] text-gray-500 mt-2">If disabled, the sign-up button will disappear and new users cannot register.</p>
            </div>

            <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-bold py-3.5 rounded-xl transition-colors shadow-md mt-4">
                Save Settings
            </button>
        </form>
    </div>

    {{-- OneID SSO & Authentication Security --}}
    <div class="mt-8 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-bold text-gray-800 dark:text-gray-100">🔐 OneID SSO &amp; Authentication Security</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Configure Tri-Mode customer authentication, OneID OIDC, secret admin login URL, Cloudflare GeoIP, Turnstile, and disposable email blocking. Admin panel always remains local-only.</p>
        </div>

        <form id="oneid-settings-form" action="{{ route('admin.settings.oneid.update') }}" method="POST" class="p-5 space-y-5">
            @csrf

            <div class="p-4 bg-emerald-50 dark:bg-emerald-900/20 rounded-xl border border-emerald-100 dark:border-emerald-800 space-y-3">
                <label class="flex items-center justify-between cursor-pointer">
                    <span class="text-sm font-bold text-emerald-800 dark:text-emerald-200">Enable OneID Integration</span>
                    <input type="checkbox" name="oneid_enabled" value="1" class="h-5 w-5 rounded text-emerald-600 focus:ring-emerald-500"
                        {{ old('oneid_enabled', $oneid['oneid_enabled']) ? 'checked' : '' }}>
                </label>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Customer Auth Strategy</label>
                    @php $strategy = old('auth_strategy', $oneid['auth_strategy']); @endphp
                    <select name="auth_strategy" class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                        <option value="local_only" @selected($strategy === 'local_only')>Mode 1: Local Only (Traditional Email/Password)</option>
                        <option value="hybrid" @selected($strategy === 'hybrid')>Mode 2: Hybrid (Local Forms + OneID &amp; Social Sync)</option>
                        <option value="oneid_only" @selected($strategy === 'oneid_only')>Mode 3: OneID Only (Customer SSO Exclusive)</option>
                    </select>
                </div>

                <label class="flex items-center gap-2 cursor-pointer text-xs text-gray-700 dark:text-gray-300">
                    <input type="checkbox" name="oneid_auto_redirect" value="1" class="rounded text-emerald-600 focus:ring-emerald-500"
                        {{ old('oneid_auto_redirect', $oneid['oneid_auto_redirect']) ? 'checked' : '' }}>
                    <span>Auto-redirect directly to OneID in Mode 3 (skip branded SSO screen)</span>
                </label>
            </div>

            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">OneID Base URL</label>
                    <input type="url" name="oneid_base_url" id="oneid_base_url" value="{{ old('oneid_base_url', $oneid['oneid_base_url']) }}" placeholder="https://accounts.example.com"
                           class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Client ID</label>
                        <input type="text" name="oneid_client_id" id="oneid_client_id" value="{{ old('oneid_client_id', $oneid['oneid_client_id']) }}" placeholder="omnibalance_prod"
                               class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Client Secret</label>
                        <div class="relative">
                            <input type="password" name="oneid_client_secret" id="oneid_client_secret" autocomplete="new-password"
                                   placeholder="{{ $oneid['has_oneid_secret'] ? '•••••••• (leave blank to keep current)' : 'Enter OneID Client Secret' }}"
                                   class="w-full px-4 py-3 pr-12 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                            <button type="button" data-toggle-password="oneid_client_secret"
                                    class="absolute inset-y-0 right-0 flex items-center pr-4 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                                <svg class="eye-open w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                <svg class="eye-closed w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.477 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Redirect URI (Callback)</label>
                    <input type="url" name="oneid_redirect_uri" value="{{ old('oneid_redirect_uri', $oneid['oneid_redirect_uri']) }}" placeholder="{{ url('/auth/oneid/callback') }}"
                           class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                    <p class="text-[10px] text-gray-500 mt-1">Webhook endpoint for instant revocation: <code>{{ url('/api/webhooks/oneid') }}</code></p>
                </div>

                <div class="pt-1">
                    <button type="button" id="oneid-test-btn" class="w-full bg-gray-700 hover:bg-gray-800 text-white font-semibold py-2.5 rounded-xl transition-colors text-sm">
                        ⚡ Test Connection
                    </button>
                    <p id="oneid-test-status" class="mt-2 text-xs text-center hidden"></p>
                </div>
            </div>

            <div class="p-4 bg-blue-50 dark:bg-blue-900/20 rounded-xl border border-blue-100 dark:border-blue-800 space-y-2">
                <div class="flex items-start justify-between gap-2">
                    <label class="inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="oneid_sync_local_to_oneid" value="1" class="h-5 w-5 rounded text-blue-600 focus:ring-blue-500"
                            {{ old('oneid_sync_local_to_oneid', $oneid['oneid_sync_local_to_oneid']) ? 'checked' : '' }}>
                        <span class="ml-3 text-sm font-semibold text-blue-900 dark:text-blue-200">Real-Time Data Sync: Push Local Users &amp; Passwords to OneID</span>
                    </label>
                    <span class="px-2 py-0.5 rounded text-[10px] font-medium bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300 shrink-0">Server-to-Server</span>
                </div>
                <p class="text-xs text-blue-700 dark:text-blue-300 ml-8">Automatically synchronizes new registrations, admin user edits, suspensions, and password updates to OneID.</p>
            </div>

            {{-- Dynamic Login Screen Branding --}}
            <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-3">
                <h4 class="text-sm font-bold text-gray-800 dark:text-gray-200">Dynamic Login Branding (Zero Hardcoding)</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">SSO Title</label>
                        <input type="text" name="oneid_login_title" value="{{ old('oneid_login_title', $oneid['oneid_login_title']) }}" placeholder="Single Sign-On"
                               class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">SSO Button Label</label>
                        <input type="text" name="oneid_btn_text" value="{{ old('oneid_btn_text', $oneid['oneid_btn_text']) }}" placeholder="Continue with OneID"
                               class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-sm">
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">SSO Notice / Subtitle</label>
                    <textarea name="oneid_login_subtitle" rows="2" placeholder="Optional custom notice shown on Mode 3 SSO portal"
                              class="w-full px-3 py-2.5 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-sm">{{ old('oneid_login_subtitle', $oneid['oneid_login_subtitle']) }}</textarea>
                </div>
            </div>

            {{-- Secret Admin URL, Phone Gate, GeoIP & Anti-Bot --}}
            <div class="pt-3 border-t border-gray-100 dark:border-gray-700 space-y-4">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Secret Admin Login Path</label>
                        <a href="{{ route('admin.mfa.setup') }}" class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 hover:underline">Manage 2FA / MFA →</a>
                    </div>
                    <input type="text" name="admin_login_path" value="{{ old('admin_login_path', $oneid['admin_login_path']) }}" required placeholder="secret-admin-portal"
                           class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl font-mono text-sm">
                    <p class="text-[10px] text-gray-500 mt-1">Current admin login URL: <code>{{ url('/' . ltrim($oneid['admin_login_path'], '/')) }}</code> (<code>/admin/login</code> &amp; retired paths return 404; changing path requires Sudo password confirmation).</p>
                </div>

                <label class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 cursor-pointer">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Require Two-Factor Authentication (TOTP MFA) for Admins</span>
                    <input type="checkbox" name="admin_mfa_required" value="1" class="h-5 w-5 rounded text-emerald-600 focus:ring-emerald-500"
                        {{ old('admin_mfa_required', $oneid['admin_mfa_required']) ? 'checked' : '' }}>
                </label>

                <div class="p-4 bg-orange-50 dark:bg-orange-900/20 rounded-xl border border-orange-100 dark:border-orange-800 space-y-2">
                    <label class="flex items-center justify-between cursor-pointer">
                        <span class="text-sm font-semibold text-orange-800 dark:text-orange-200">Enable Cloudflare Proxy &amp; Edge GeoIP Detection</span>
                        <input type="checkbox" name="cloudflare_geoip_enabled" value="1" class="h-5 w-5 rounded text-orange-600 focus:ring-orange-500"
                            {{ old('cloudflare_geoip_enabled', $oneid['cloudflare_geoip_enabled']) ? 'checked' : '' }}>
                    </label>
                    <p class="text-xs text-orange-700 dark:text-orange-300">Resolves visitor country &amp; dial code from <code>CF-IPCountry</code> when proxied through Cloudflare; falls back to Bangladesh (+880) when off.</p>
                </div>

                <label class="flex items-center justify-between p-3 rounded-xl border border-gray-200 dark:border-gray-700 cursor-pointer">
                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Enforce Mandatory Mobile Phone Gate (<code>EnsurePhoneProvided</code>)</span>
                    <input type="checkbox" name="require_phone_completion" value="1" class="h-5 w-5 rounded text-emerald-600 focus:ring-emerald-500"
                        {{ old('require_phone_completion', $oneid['require_phone_completion']) ? 'checked' : '' }}>
                </label>

                <div class="p-4 bg-gray-50 dark:bg-gray-900/30 rounded-xl border border-gray-200 dark:border-gray-700 space-y-3">
                    <label class="flex items-center justify-between cursor-pointer">
                        <span class="text-sm font-bold text-gray-800 dark:text-gray-200">Block Disposable / Temporary Emails</span>
                        <input type="checkbox" name="block_disposable_emails" value="1" class="h-5 w-5 rounded text-emerald-600 focus:ring-emerald-500"
                            {{ old('block_disposable_emails', $oneid['block_disposable_emails']) ? 'checked' : '' }}>
                    </label>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Custom Blocked Email Domains (one per line)</label>
                        <textarea name="blocked_email_domains" rows="2" placeholder="throwaway.example&#10;spamdomain.net"
                                  class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-xs font-mono">{{ old('blocked_email_domains', $oneid['blocked_email_domains']) }}</textarea>
                    </div>
                </div>

                <div class="p-4 bg-gray-50 dark:bg-gray-900/30 rounded-xl border border-gray-200 dark:border-gray-700 space-y-3">
                    <label class="flex items-center justify-between cursor-pointer">
                        <span class="text-sm font-bold text-gray-800 dark:text-gray-200">🛡️ Enable Cloudflare Turnstile Bot Defense</span>
                        <input type="checkbox" name="turnstile_enabled" value="1" class="h-5 w-5 rounded text-emerald-600 focus:ring-emerald-500"
                            {{ old('turnstile_enabled', $oneid['turnstile_enabled']) ? 'checked' : '' }}>
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Turnstile Site Key</label>
                            <input type="text" name="turnstile_site_key" value="{{ old('turnstile_site_key', $oneid['turnstile_site_key']) }}" placeholder="0x4AAAAAAA..."
                                   class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-xs">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Turnstile Secret Key</label>
                            <input type="password" name="turnstile_secret_key" autocomplete="new-password"
                                   placeholder="{{ $oneid['has_turnstile_secret'] ? '•••••••• (leave blank to keep)' : '0x4AAAAAAA...' }}"
                                   class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-xs">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Widget Theme</label>
                        @php $tTheme = old('turnstile_theme', $oneid['turnstile_theme']); @endphp
                        <select name="turnstile_theme" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-xs">
                            <option value="auto" @selected($tTheme === 'auto')>Auto (Match System)</option>
                            <option value="light" @selected($tTheme === 'light')>Light</option>
                            <option value="dark" @selected($tTheme === 'dark')>Dark</option>
                        </select>
                    </div>
                </div>
            </div>

            <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-bold py-3.5 rounded-xl transition-colors shadow-md">
                Save OneID &amp; Security Settings
            </button>
        </form>
    </div>

    {{-- System Tools --}}
    <div class="mt-8 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-bold text-gray-800 dark:text-gray-100">🛠️ System Tools</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Updater and cache-bypass settings are now separated like the Electricity project.</p>
        </div>
        <div class="p-5 grid grid-cols-1 gap-3">
            <a href="{{ route('admin.updater') }}" class="block rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 p-4 hover:shadow-md transition">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="font-black text-emerald-800 dark:text-emerald-200">⬆️ System Updater</div>
                        <p class="text-xs text-emerald-700 dark:text-emerald-300 mt-1">Upload, verify, install, download, and delete update ZIPs with progress and history.</p>
                    </div>
                    <span class="text-emerald-700 dark:text-emerald-300 font-black">→</span>
                </div>
            </a>
            <a href="{{ route('admin.cache-bypass') }}" class="block rounded-2xl border border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-900/20 p-4 hover:shadow-md transition">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="font-black text-blue-800 dark:text-blue-200">☁️ Cache Bypass</div>
                        <p class="text-xs text-blue-700 dark:text-blue-300 mt-1">Configure Cloudflare/CDN no-store headers for dynamic, admin, auth, and custom paths.</p>
                    </div>
                    <span class="text-blue-700 dark:text-blue-300 font-black">→</span>
                </div>
            </a>
        </div>
    </div>

    {{-- SMTP / Email Setup --}}
    <div class="mt-8 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-bold text-gray-800 dark:text-gray-100">✉️ Email (SMTP) Setup</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Required so users receive verification &amp; password-reset emails. Configure your provider, send a test, then save.</p>
        </div>

        <form id="smtp-form" action="{{ route('admin.settings.mail.update') }}" method="POST" class="p-5 space-y-4">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2 sm:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">SMTP Host</label>
                    <input type="text" name="mail_host" value="{{ old('mail_host', $mail->get('mail_host')) }}" placeholder="smtp.gmail.com"
                           class="smtp-field w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Port</label>
                    <input type="number" name="mail_port" value="{{ old('mail_port', $mail->get('mail_port', '587')) }}" placeholder="587"
                           class="smtp-field w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Username</label>
                <input type="text" name="mail_username" value="{{ old('mail_username', $mail->get('mail_username')) }}" placeholder="you@gmail.com" autocomplete="off"
                       class="smtp-field w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Password</label>
                <div class="relative">
                    <input type="password" name="mail_password" id="mail_password" autocomplete="new-password"
                           placeholder="{{ !empty($mail['has_mail_password']) ? '•••••••• (encrypted on server — leave blank to keep)' : 'SMTP password / app password' }}"
                           class="smtp-field w-full px-4 py-3 pr-12 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                    <button type="button" data-toggle-password="mail_password"
                            class="absolute inset-y-0 right-0 flex items-center pr-4 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                        <svg class="eye-open w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                        <svg class="eye-closed w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.477 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path></svg>
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Encryption</label>
                    @php $enc = old('mail_encryption', $mail->get('mail_encryption', 'tls')); @endphp
                    <select name="mail_encryption"
                            class="smtp-field w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none appearance-none">
                        <option value="tls" @selected($enc === 'tls')>TLS (587)</option>
                        <option value="ssl" @selected($enc === 'ssl')>SSL (465)</option>
                        <option value="none" @selected($enc === 'none')>None</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">From Name</label>
                    <input type="text" name="mail_from_name" value="{{ old('mail_from_name', $mail->get('mail_from_name', $appName)) }}"
                           class="smtp-field w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                </div>
            </div>

            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">From Address</label>
                <input type="email" name="mail_from_address" value="{{ old('mail_from_address', $mail->get('mail_from_address')) }}" placeholder="noreply@yourdomain.com"
                       class="smtp-field w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
            </div>

            {{-- Test connection --}}
            <div class="pt-3 border-t border-gray-100 dark:border-gray-700">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Send a test email to</label>
                <div class="flex gap-2">
                    <input type="email" id="test_recipient" value="{{ auth()->user()->email }}" placeholder="you@example.com"
                           class="flex-1 px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none">
                    <button type="button" id="smtp-test-btn"
                            class="shrink-0 bg-gray-700 hover:bg-gray-800 text-white font-semibold px-5 rounded-xl transition-colors">
                        Test
                    </button>
                </div>
                <p id="smtp-test-status" class="mt-2 text-sm hidden"></p>
            </div>

            <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-bold py-3.5 rounded-xl transition-colors shadow-md mt-2">
                Save SMTP Settings
            </button>
        </form>
    </div>

    {{-- Push Notifications (VAPID) --}}
    <div class="mt-8 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-bold text-gray-800 dark:text-gray-100">🔔 Push Notifications (VAPID)</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Required for browser push — water &amp; daily reminders and the user's “Send test notification” button. Generate the keys here; no <code>.env</code> editing needed.</p>
        </div>

        <div class="p-5 space-y-5">
            @if(empty($vapidPublicKey))
                <div class="bg-amber-50 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300 rounded-xl p-4 text-sm">
                    ⚠️ <strong>Push keys are not configured.</strong> Push notifications are currently disabled. Click <strong>Generate Keys</strong> to enable them across the app.
                </div>
                <form action="{{ route('admin.settings.generate-vapid') }}" method="POST">
                    @csrf
                    <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-bold py-3.5 rounded-xl transition-colors shadow-md">
                        ⚡ Generate Keys
                    </button>
                </form>
            @else
                <div class="bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 rounded-xl p-3 text-sm">
                    ✅ Push notifications are <strong>enabled</strong>. Users are prompted to allow notifications when they open the app.
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Public Key</label>
                    <p class="text-[11px] text-gray-500 mb-2">Shared with browsers to create subscriptions. The private key is stored securely on the server and never shown.</p>
                    <div class="flex shadow-sm rounded-lg overflow-hidden">
                        <input type="text" readonly value="{{ $vapidPublicKey }}" id="vapidPublicKey"
                               class="w-full px-3 py-2.5 bg-gray-50 dark:bg-gray-900 border-y border-l border-gray-300 dark:border-gray-600 text-xs font-mono text-gray-600 dark:text-gray-300 focus:outline-none">
                        <button type="button" onclick="copyToClipboard('vapidPublicKey', this)"
                                class="bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-y border-r border-gray-300 dark:border-gray-600 whitespace-nowrap">
                            Copy
                        </button>
                    </div>
                </div>

                <div class="pt-2 border-t border-gray-100 dark:border-gray-700">
                    <form action="{{ route('admin.settings.generate-vapid') }}" method="POST" onsubmit="confirmVapidRegen(event, this)">
                        @csrf
                        <button type="submit"
                                class="text-xs bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300 hover:bg-amber-200 dark:hover:bg-amber-800/40 font-semibold px-3 py-2 rounded-lg transition-colors">
                            🔄 Regenerate Keys
                        </button>
                        <p class="text-[10px] text-gray-500 mt-1">Regenerating invalidates all current subscriptions — users re-subscribe automatically. Only do this if your private key was exposed.</p>
                    </form>
                </div>
            @endif
        </div>
    </div>

    {{-- Scheduler Health & Live Heartbeat --}}
    <div class="mt-8">
        @include('admin.partials.scheduler-health-card', ['schedulerHealth' => $schedulerHealth, 'showThresholdForm' => true])
    </div>

    {{-- Cron Job Setup --}}
    <div class="mt-8 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 flex items-start justify-between gap-4">
            <div>
                <h3 class="text-lg font-bold text-gray-800 dark:text-gray-100">⏱️ Cron Job Setup</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Required for automated push notifications and reminders. Use only one scheduled method.</p>
            </div>
            <form action="{{ route('admin.settings.regenerate-cron') }}" method="POST" class="shrink-0"
                  onsubmit="confirmRegenerate(event, this)">
                @csrf
                <button type="submit"
                        class="text-xs bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300 hover:bg-amber-200 dark:hover:bg-amber-800/40 font-semibold px-3 py-2 rounded-lg transition-colors whitespace-nowrap">
                    🔄 Regenerate Token
                </button>
            </form>
        </div>

        @if(empty($cronSecret))
            <div class="p-5 space-y-5">
                <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-300 rounded-xl p-4 text-sm">
                    ⚠️ <strong>CRON_SECRET is not generated yet.</strong> Click <strong>Regenerate Token</strong> above to activate the URL cron endpoint and embed your live token below.
                </div>
        @else
        <div class="p-5 space-y-5">
            <div class="bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-700 rounded-xl p-4 text-xs text-emerald-800 dark:text-emerald-200">
                <strong>PHP-FPM safe URL cron:</strong> the URL endpoint validates the token, enforces a 50s launch gate, starts low-priority detached PHP CLI (<code>nice -n 19</code> / <code>ionice -c 3</code>), and returns <code>HTTP 202</code> immediately. Invalid tokens stealthily return <code>HTTP 404</code>.
            </div>
        @endif

            <div class="grid grid-cols-1 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Cron Endpoint URL</label>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-900 overflow-hidden">
                        <pre id="cronBaseUrl" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-700 dark:text-gray-300 whitespace-pre">{{ $cronBaseUrl }}</pre>
                        <button type="button" onclick="copyToClipboard('cronBaseUrl', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy URL
                        </button>
                    </div>
                </div>

                @if(!empty($cronSecret))
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Live Secret Token</label>
                    <div class="flex shadow-sm rounded-xl overflow-hidden border border-gray-300 dark:border-gray-600">
                        <input type="password" readonly value="{{ $cronSecret }}" id="cronToken"
                               class="flex-1 min-w-0 px-3 py-2.5 bg-gray-50 dark:bg-gray-900 text-xs font-mono text-gray-700 dark:text-gray-300 focus:outline-none">
                        <button type="button" onclick="toggleTokenVisibility()"
                                class="shrink-0 bg-gray-100 dark:bg-gray-800 hover:bg-gray-200 dark:hover:bg-gray-600 text-gray-600 dark:text-gray-400 px-3 py-2 text-xs transition-colors border-l border-gray-300 dark:border-gray-600">
                            👁
                        </button>
                        <button type="button" onclick="copyToClipboard('cronToken', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy Token
                        </button>
                    </div>
                </div>
                @endif
            </div>

            {{-- Method 1: Direct PHP / Artisan CLI (RECOMMENDED) --}}
            <div class="rounded-xl border border-emerald-200 dark:border-emerald-800/70 bg-emerald-50/40 dark:bg-emerald-900/10 p-4 space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-bold text-gray-800 dark:text-gray-100">1. Direct PHP / Artisan CLI Cron</span>
                    <span class="text-[10px] font-bold uppercase tracking-wide bg-emerald-100 dark:bg-emerald-900/50 text-emerald-700 dark:text-emerald-300 px-2.5 py-0.5 rounded-full">Recommended</span>
                </div>
                <p class="text-xs text-gray-600 dark:text-gray-400">Runs directly via PHP CLI without touching HTTP workers or web timeouts.</p>

                <div>
                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mb-1">Test once in a terminal (visible output):</div>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
                        <pre id="cliCronTest" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre">{{ $cronCommands['terminal']['cli'] }}</pre>
                        <button type="button" onclick="copyToClipboard('cliCronTest', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy
                        </button>
                    </div>
                </div>

                <div>
                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mb-1">Scheduled crontab entry (every minute):</div>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
                        <pre id="cliCron" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre">{{ $cronCommands['cli'] }}</pre>
                        <button type="button" onclick="copyToClipboard('cliCron', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy
                        </button>
                    </div>
                </div>
            </div>

            {{-- Method 2: URL Cron (cURL Bearer) --}}
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/30 p-4 space-y-3">
                <div class="text-sm font-bold text-gray-800 dark:text-gray-100">2. URL Cron (cURL + Authorization Bearer)</div>
                <p class="text-xs text-gray-600 dark:text-gray-400">Keeps the secret out of web-server access logs. Terminal test sends <code>X-Cron-Mode: manual</code> so unattended health stays accurate.</p>

                <div>
                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mb-1">Test once in a terminal (prints body + HTTP status):</div>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
                        <pre id="curlCronTest" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre">{{ $cronCommands['terminal']['curl'] }}</pre>
                        <button type="button" onclick="copyToClipboard('curlCronTest', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy
                        </button>
                    </div>
                </div>

                <div>
                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mb-1">Scheduled crontab entry (every minute):</div>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
                        <pre id="curlHeaderCron" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre">{{ $cronCommands['curl'] }}</pre>
                        <button type="button" onclick="copyToClipboard('curlHeaderCron', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy
                        </button>
                    </div>
                </div>
            </div>

            {{-- Method 3: URL Cron (Wget Bearer) --}}
            <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/70 dark:bg-gray-900/30 p-4 space-y-3">
                <div class="text-sm font-bold text-gray-800 dark:text-gray-100">3. URL Cron (Wget + Authorization Bearer)</div>
                <p class="text-xs text-gray-600 dark:text-gray-400">Alternative header-authenticated URL trigger for hosts without cURL.</p>

                <div>
                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mb-1">Test once in a terminal (prints response headers &amp; body):</div>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
                        <pre id="wgetCronTest" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre">{{ $cronCommands['terminal']['wget'] }}</pre>
                        <button type="button" onclick="copyToClipboard('wgetCronTest', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy
                        </button>
                    </div>
                </div>

                <div>
                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mb-1">Scheduled crontab entry (every minute):</div>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
                        <pre id="wgetHeaderCron" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre">{{ $cronCommands['wget'] }}</pre>
                        <button type="button" onclick="copyToClipboard('wgetHeaderCron', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy
                        </button>
                    </div>
                </div>
            </div>

            {{-- Method 4: Direct URL (External Cron Services / No-Header Fallback) --}}
            <div class="rounded-xl border border-amber-200 dark:border-amber-800/60 bg-amber-50/40 dark:bg-amber-900/10 p-4 space-y-3">
                <div class="text-sm font-bold text-gray-800 dark:text-gray-100">4. Direct URL (External Cron Services / No-Header Fallback)</div>
                <p class="text-xs text-amber-800 dark:text-amber-300">
                    Use only for external schedulers (e.g. cron-job.org, UptimeRobot) or panels that cannot send custom HTTP headers. Prefer <code>curl</code> or <code>wget</code> with <code>Authorization: Bearer</code> whenever possible, because query-string tokens can appear in web-server access logs.
                </p>

                <div>
                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mb-1">External cron target URL:</div>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
                        <pre id="directCronUrl" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre">{{ $cronCommands['direct_url'] }}</pre>
                        <button type="button" onclick="copyToClipboard('directCronUrl', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy
                        </button>
                    </div>
                </div>

                <div>
                    <div class="text-[11px] font-semibold text-gray-600 dark:text-gray-300 mb-1">Test once in a terminal:</div>
                    <div class="flex items-stretch rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 overflow-hidden">
                        <pre id="directCronTest" class="flex-1 min-w-0 overflow-x-auto px-3 py-2.5 text-xs font-mono text-gray-800 dark:text-gray-200 whitespace-pre">{{ $cronCommands['terminal']['direct_url'] }}</pre>
                        <button type="button" onclick="copyToClipboard('directCronTest', this)"
                                class="shrink-0 bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-800 dark:text-white px-4 py-2 text-xs font-bold transition-colors border-l border-gray-300 dark:border-gray-600">
                            Copy
                        </button>
                    </div>
                </div>
            </div>

            <div class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-700 rounded-xl p-3 text-xs text-blue-700 dark:text-blue-300">
                Use <strong>only one</strong> scheduled method. URL triggers require at least one enabled PHP launcher function (<code>exec</code>, <code>proc_open</code>, <code>popen</code>, or <code>shell_exec</code>); otherwise they return <code>HTTP 503</code> instead of fake success.
            </div>
        </div>
    </div>
</div>

<script nonce="{{ $cspNonce }}">
    function copyToClipboard(inputId, buttonElement) {
        const el = document.getElementById(inputId);
        if (!el) return;
        const value = ('value' in el && el.tagName === 'INPUT') ? el.value : el.textContent.trim();
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(value).then(() => showSuccess(buttonElement));
        } else {
            const tmp = document.createElement('textarea');
            tmp.value = value;
            tmp.style.position = 'fixed';
            tmp.style.opacity = '0';
            document.body.appendChild(tmp);
            tmp.select();
            document.execCommand('copy');
            document.body.removeChild(tmp);
            showSuccess(buttonElement);
        }
    }

    function toggleTokenVisibility() {
        const input = document.getElementById('cronToken');
        input.type = input.type === 'password' ? 'text' : 'password';
    }

    function showSuccess(btn) {
        const originalText = btn.innerText;
        btn.innerText = 'Copied! ✔';
        btn.classList.add('bg-emerald-500', 'text-white', 'dark:bg-emerald-500', 'border-emerald-500');
        setTimeout(() => {
            btn.innerText = originalText;
            btn.classList.remove('bg-emerald-500', 'text-white', 'dark:bg-emerald-500', 'border-emerald-500');
        }, 2000);
    }

    function confirmRegenerate(event, form) {
        event.preventDefault();
        Swal.fire({
            title: 'Regenerate Token?',
            text: "Your existing cron jobs will stop working until you update them with the new token.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Yes, regenerate it'
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    }

    function confirmVapidRegen(event, form) {
        event.preventDefault();
        Swal.fire({
            title: 'Regenerate push keys?',
            text: "All current push subscriptions will stop working until each user re-opens the app. Only do this if your private key was exposed.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6b7280',
            confirmButtonText: 'Yes, regenerate'
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    }

    // --- Show/hide password toggles (any [data-toggle-password]) ---
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const input = document.getElementById(btn.getAttribute('data-toggle-password'));
            if (!input) return;
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            const open = btn.querySelector('.eye-open');
            const closed = btn.querySelector('.eye-closed');
            if (open && closed) { open.classList.toggle('hidden', show); closed.classList.toggle('hidden', !show); }
        });
    });

    // --- SMTP: send test email ---
    (function () {
        const form   = document.getElementById('smtp-form');
        const btn    = document.getElementById('smtp-test-btn');
        const status = document.getElementById('smtp-test-status');
        if (!form || !btn) return;

        btn.addEventListener('click', function () {
            const recipient = document.getElementById('test_recipient').value;
            if (!recipient) { showStatus('Enter a recipient email first.', false); return; }

            btn.disabled = true;
            const original = btn.textContent;
            btn.textContent = 'Sending…';

            const data = new FormData(form);
            data.append('test_recipient', recipient);

            fetch("{{ route('admin.settings.mail.test') }}", {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: data
            })
            .then(function (r) { return r.json(); })
            .then(function (res) { showStatus(res.message, res.success); })
            .catch(function () { showStatus('Could not reach the server to send the test.', false); })
            .finally(function () { btn.disabled = false; btn.textContent = original; });
        });

        function showStatus(message, ok) {
            status.textContent = message;
            status.classList.remove('hidden', 'text-red-600', 'text-emerald-600');
            status.classList.add(ok ? 'text-emerald-600' : 'text-red-600');
        }
    })();

    // --- OneID: diagnostic handshake ping ---
    (function () {
        const form   = document.getElementById('oneid-settings-form');
        const btn    = document.getElementById('oneid-test-btn');
        const status = document.getElementById('oneid-test-status');
        if (!form || !btn) return;

        btn.addEventListener('click', function () {
            btn.disabled = true;
            const original = btn.textContent;
            btn.textContent = 'Testing OneID Connection…';

            const data = new FormData(form);
            fetch("{{ route('admin.settings.oneid.test') }}", {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: data
            })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                status.textContent = res.message || 'Done.';
                status.classList.remove('hidden', 'text-red-600', 'text-emerald-600');
                status.classList.add(res.success ? 'text-emerald-600' : 'text-red-600');
            })
            .catch(function () {
                status.textContent = 'Could not reach the server to run OneID handshake.';
                status.classList.remove('hidden', 'text-emerald-600');
                status.classList.add('text-red-600');
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = original;
            });
        });
    })();
</script>
@endsection
