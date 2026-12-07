@extends('layouts.app')

@section('content')
<div class="p-4 pb-24 space-y-6">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">🔐 Admin Two-Factor Authentication</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Protect your administrator account with a TOTP authenticator app.</p>
        </div>
        @if($user->hasTwoFactorEnabled())
            <a href="{{ route('admin.dashboard') }}" class="text-xs font-semibold px-3 py-2 rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">
                ← Dashboard
            </a>
        @endif
    </div>

    @if(session('warning'))
        <div class="bg-amber-50 dark:bg-amber-900/30 border border-amber-200 dark:border-amber-700 text-amber-800 dark:text-amber-200 rounded-2xl p-4 text-sm">
            {{ session('warning') }}
        </div>
    @endif

    @if(session('success'))
        <div class="bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-700 text-emerald-700 dark:text-emerald-300 rounded-2xl p-4 text-sm font-medium">
            {{ session('success') }}
        </div>
    @endif

    @if(!empty($recoveryCodes))
        <div class="bg-amber-50 dark:bg-amber-900/20 border border-amber-300 dark:border-amber-700 rounded-2xl p-5 space-y-3">
            <h3 class="text-sm font-bold text-amber-900 dark:text-amber-200">Save Your Single-Use Recovery Codes</h3>
            <p class="text-xs text-amber-800 dark:text-amber-300">Store these offline in a safe place. Each code works once if you lose access to your authenticator app.</p>
            <div class="grid grid-cols-2 gap-2 font-mono text-xs">
                @foreach($recoveryCodes as $rc)
                    <div class="px-3 py-2 rounded-lg bg-white dark:bg-gray-900 border border-amber-200 dark:border-amber-800 text-gray-800 dark:text-gray-100 text-center">{{ $rc }}</div>
                @endforeach
            </div>
            <a href="{{ route('admin.dashboard') }}" class="block text-center w-full bg-primary hover:bg-emerald-600 text-white font-bold py-3 rounded-xl transition-colors">
                Continue to Admin Dashboard
            </a>
        </div>
    @endif

    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5 space-y-4">
        @if($user->hasTwoFactorEnabled())
            <div class="flex items-center gap-2 text-emerald-700 dark:text-emerald-300 text-sm font-bold">
                <span>✅ Two-Factor Authentication is ACTIVE</span>
                <span class="text-xs font-normal text-gray-500">(enabled {{ $user->two_factor_confirmed_at->toDayDateTimeString() }})</span>
            </div>
        @else
            <p class="text-sm text-gray-700 dark:text-gray-300">
                Add a new TOTP account in Google Authenticator, Authy, 1Password, or Bitwarden using this secret key, then enter the 6-digit code below.
            </p>
            <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                <div class="text-[11px] uppercase tracking-wider text-gray-500 mb-1">Manual Entry Key (Base32)</div>
                <div class="font-mono text-sm font-bold tracking-wider text-gray-900 dark:text-gray-100 break-all">{{ $secret }}</div>
            </div>
            <div class="p-3 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                <div class="text-[11px] uppercase tracking-wider text-gray-500 mb-1">Provisioning URI</div>
                <div class="font-mono text-[11px] text-gray-600 dark:text-gray-400 break-all">{{ $provisioningUri }}</div>
            </div>

            <form action="{{ route('admin.mfa.confirm') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">6-Digit Authenticator Code</label>
                    <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus placeholder="123456"
                           class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl font-mono text-center text-lg tracking-widest focus:ring-2 focus:ring-primary focus:outline-none">
                    @error('code')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-bold py-3.5 rounded-xl transition-colors shadow-md">
                    Verify &amp; Enable 2FA
                </button>
            </form>
        @endif
    </div>
</div>
@endsection
