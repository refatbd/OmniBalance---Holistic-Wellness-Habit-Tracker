@extends('layouts.app')

@section('content')
<style nonce="{{ $cspNonce }}">
    nav.fixed.bottom-0 { display: none !important; }
</style>

@php
    $strategy = $strategy ?? \App\Models\Setting::getValue('auth_strategy', 'local_only');
    $oneIdEnabled = $oneIdEnabled ?? \App\Models\Setting::getBool('oneid_enabled', false);
    $showOneIdButton = $showOneIdButton ?? ($oneIdEnabled && in_array($strategy, ['hybrid', 'oneid_only'], true));
    $showLocalForm = $showLocalForm ?? !($oneIdEnabled && $strategy === 'oneid_only');
    $socialProviders = $socialProviders ?? [];
    $ssoTitle = $ssoTitle ?? (\App\Models\Setting::getValue('oneid_login_title') ?: __('Single Sign-On'));
    $ssoSubtitle = $ssoSubtitle ?? (\App\Models\Setting::getValue('oneid_login_subtitle') ?: __('Direct password login is disabled. Please sign in via OneID.'));
    $ssoBtnText = $ssoBtnText ?? (\App\Models\Setting::getValue('oneid_btn_text') ?: __('Continue with OneID'));
@endphp

<div class="flex items-center justify-center min-h-[80vh] p-4">
    <div class="w-full max-w-md bg-white dark:bg-gray-800 rounded-3xl shadow-sm p-6 border border-gray-100 dark:border-gray-700">
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-emerald-100 dark:bg-emerald-900/30 text-primary mb-4">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
            </div>
            <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">{{ $showLocalForm ? 'Welcome Back' : $ssoTitle }}</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ $showLocalForm ? 'Please sign in to access your tracker' : $ssoSubtitle }}</p>
        </div>

        @if(session('success'))
            <div class="bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 p-3 rounded-xl mb-5 text-sm text-center font-medium">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 p-3 rounded-xl mb-5 text-sm text-center font-medium">
                {{ $errors->first() }}
            </div>
        @endif

        @if($showOneIdButton)
            <div class="space-y-3 mb-5">
                <a href="{{ route('auth.oneid.redirect') }}"
                   style="background-color: #174D55;"
                   class="flex items-center justify-center gap-2 w-full py-3 px-4 rounded-xl text-white font-bold text-sm shadow-sm hover:opacity-95 transition">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" class="shrink-0">
                        <rect width="24" height="24" rx="6" fill="rgba(255,255,255,0.16)"/>
                        <path d="M12 6C8.686 6 6 8.686 6 12C6 15.314 8.686 18 12 18C15.314 18 18 15.314 18 12C18 8.686 15.314 6 12 6ZM12 15C10.343 15 9 13.657 9 12C9 10.343 10.343 9 12 9C13.657 9 15 10.343 15 12C15 13.657 13.657 15 12 15Z" fill="white"/>
                    </svg>
                    <span>{{ $ssoBtnText }}</span>
                </a>

                @if(!empty($socialProviders))
                    @foreach($socialProviders as $sp)
                        <x-social-button :provider="$sp['key']" :name="$sp['name']" :url="$sp['url']" />
                    @endforeach
                @endif
            </div>
        @endif

        @if($showLocalForm)
            @if($showOneIdButton)
                <div class="relative my-5">
                    <div class="absolute inset-0 flex items-center">
                        <div class="w-full border-t border-gray-200 dark:border-gray-700"></div>
                    </div>
                    <div class="relative flex justify-center text-xs">
                        <span class="px-3 bg-white dark:bg-gray-800 text-gray-500 dark:text-gray-400">Or log in with email</span>
                    </div>
                </div>
            @endif

            <form action="{{ route('login.submit') }}" method="POST" class="space-y-5">
                @csrf

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Email Address</label>
                    <input type="email" name="email" value="{{ old('email') }}" required autofocus placeholder="you@example.com"
                           class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Password</label>
                    <div class="relative">
                        <input type="password" name="password" id="login_password" required placeholder="••••••••"
                               class="w-full px-4 py-3 pr-12 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                        <button type="button" data-toggle-password="login_password" aria-label="Show password"
                                class="absolute inset-y-0 right-0 flex items-center pr-4 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">
                            <svg class="eye-open w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                            <svg class="eye-closed w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.477 0-8.268-2.943-9.542-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path></svg>
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between">
                    <label class="flex items-center">
                        <input type="checkbox" name="remember" id="remember" class="w-4 h-4 text-primary bg-gray-100 border-gray-300 rounded focus:ring-primary dark:bg-gray-700 dark:border-gray-600">
                        <span class="ml-2 text-sm font-medium text-gray-700 dark:text-gray-300">Remember me</span>
                    </label>
                    <a href="{{ route('password.request') }}" class="text-sm font-medium text-primary hover:underline">Forgot password?</a>
                </div>

                <x-turnstile />

                <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-bold py-3.5 rounded-xl transition-colors shadow-md mt-4">
                    Sign In
                </button>
            </form>

            @if(\App\Models\Setting::get('enable_registration', '1') === '1')
                <div class="mt-6 text-center">
                    <a href="{{ route('register') }}" class="text-sm font-semibold text-primary hover:underline">Don't have an account? {{ __('messages.register') }}</a>
                </div>
            @endif
        @endif
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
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
</script>
@endsection
