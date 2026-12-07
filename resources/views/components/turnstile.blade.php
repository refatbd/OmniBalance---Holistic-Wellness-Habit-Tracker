@php
    $siteKey = (string) (\App\Models\Setting::getValue('turnstile_site_key') ?: config('services.turnstile.site_key', ''));
    $enabled = \App\Models\Setting::getBool('turnstile_enabled', false) && $siteKey !== '';
    $theme = (string) (\App\Models\Setting::getValue('turnstile_theme', 'auto') ?: 'auto');
@endphp

@if($enabled)
    <div class="my-3 flex justify-center">
        <div class="cf-turnstile"
             data-sitekey="{{ $siteKey }}"
             data-theme="{{ $theme }}"
             data-size="flexible"></div>
    </div>
    @once
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endonce
    @error('cf-turnstile-response')
        <p class="text-xs text-red-500 mt-1 text-center font-medium">{{ $message }}</p>
    @enderror
@endif
