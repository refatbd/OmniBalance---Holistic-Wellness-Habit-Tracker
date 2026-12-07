@extends('layouts.app')

@section('content')
<style nonce="{{ $cspNonce }}">
    nav.fixed.bottom-0 { display: none !important; }
</style>

<div class="flex items-center justify-center min-h-[80vh] p-4">
    <div class="w-full max-w-md bg-white dark:bg-gray-800 rounded-3xl shadow-sm p-6 border border-gray-100 dark:border-gray-700">
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-14 h-14 bg-emerald-100 dark:bg-emerald-900/30 text-primary rounded-full mb-3">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                </svg>
            </div>
            <h2 class="text-xl font-bold text-gray-800 dark:text-gray-100">{{ __('messages.link_mobile_title') !== 'messages.link_mobile_title' ? __('messages.link_mobile_title') : 'Link Your Mobile Number' }}</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                {{ __('messages.link_mobile_subtitle') !== 'messages.link_mobile_subtitle' ? __('messages.link_mobile_subtitle') : 'To protect your account and receive alerts, a mobile phone number is required before entering your dashboard.' }}
            </p>
        </div>

        @if ($errors->any())
            <div class="p-3 mb-4 text-sm text-red-700 bg-red-100 dark:bg-red-900/30 dark:text-red-300 rounded-xl text-center font-medium">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('phone.store') }}" class="space-y-4">
            @csrf

            <x-country-phone-picker
                :countries="$countries"
                :defaultCountry="$defaultCountry"
                :defaultDialCode="$defaultDialCode"
                :cloudflareDetected="$cloudflareDetected ?? false"
                countryInputName="country"
                phoneCountryCodeName="phone_country_code"
                phoneInputName="phone"
                :phoneValue="old('phone')"
                :required="true"
                label="Mobile Phone Number"
                id="complete_country_phone"
            />

            <button type="submit" class="w-full py-3.5 px-4 bg-primary hover:bg-emerald-600 text-white font-bold rounded-xl shadow-md transition mt-2">
                {{ __('messages.verify_and_continue') !== 'messages.verify_and_continue' ? __('messages.verify_and_continue') : 'Save & Continue to Dashboard' }}
            </button>
        </form>
    </div>
</div>
@endsection
