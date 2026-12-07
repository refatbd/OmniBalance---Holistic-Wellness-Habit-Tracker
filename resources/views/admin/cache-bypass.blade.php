@extends('layouts.app')

@section('content')
<div class="p-4 pb-24 space-y-6">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900 dark:text-gray-100">Cache Bypass</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Electricity-style Cloudflare/CDN no-store rules without API tokens.</p>
        </div>
        <a href="{{ route('admin.updater') }}" class="inline-flex items-center justify-center rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 px-3 py-2 text-xs font-black">Updater</a>
    </div>

    @if(session('success'))
        <div class="bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-700 rounded-2xl p-4 text-sm font-semibold">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-300 rounded-2xl p-4 text-sm">
            <p class="font-bold mb-2">Please fix the following:</p>
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="bg-white dark:bg-gray-800 border border-gray-100 dark:border-gray-700 rounded-2xl shadow-sm overflow-hidden">
        <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-lg font-black text-gray-900 dark:text-gray-100">Cloudflare / CDN cache bypass</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">These settings add no-store headers from the app so Cloudflare, LiteSpeed, Nginx proxy cache, and browsers do not reuse dynamic pages.</p>
        </div>

        <form action="{{ route('admin.cache-bypass.update') }}" method="POST" class="p-5 space-y-5">
            @csrf

            <div class="space-y-3">
                <label class="flex items-start gap-3 rounded-2xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 p-4 text-sm text-gray-700 dark:text-gray-300">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" {{ $settings['enabled'] ? 'checked' : '' }} class="mt-1 text-primary focus:ring-primary rounded">
                    <span><strong>Enable cache-bypass headers</strong><br><span class="text-xs text-gray-500 dark:text-gray-400">Recommended when Cloudflare has Cache Everything or aggressive cache rules.</span></span>
                </label>

                <label class="flex items-start gap-3 rounded-2xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 p-4 text-sm text-gray-700 dark:text-gray-300">
                    <input type="hidden" name="bypass_authenticated" value="0">
                    <input type="checkbox" name="bypass_authenticated" value="1" {{ $settings['bypass_authenticated'] ? 'checked' : '' }} class="mt-1 text-primary focus:ring-primary rounded">
                    <span><strong>Always bypass cache for logged-in users</strong><br><span class="text-xs text-gray-500 dark:text-gray-400">Protects dashboard, admin, profile, and any custom authenticated page.</span></span>
                </label>

                <label class="flex items-start gap-3 rounded-2xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 p-4 text-sm text-gray-700 dark:text-gray-300">
                    <input type="hidden" name="bypass_session_cookies" value="0">
                    <input type="checkbox" name="bypass_session_cookies" value="1" {{ $settings['bypass_session_cookies'] ? 'checked' : '' }} class="mt-1 text-primary focus:ring-primary rounded">
                    <span><strong>Bypass cache when session/remember-me cookie exists</strong><br><span class="text-xs text-gray-500 dark:text-gray-400">Helps the homepage and dynamic pages show the correct user state after login.</span></span>
                </label>

                <label class="flex items-start gap-3 rounded-2xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 p-4 text-sm text-gray-700 dark:text-gray-300">
                    <input type="hidden" name="debug_header" value="0">
                    <input type="checkbox" name="debug_header" value="1" {{ $settings['debug_header'] ? 'checked' : '' }} class="mt-1 text-primary focus:ring-primary rounded">
                    <span><strong>Add <code>X-OmniBalance-Cache-Bypass</code> debug header</strong><br><span class="text-xs text-gray-500 dark:text-gray-400">Useful for checking rules with browser devtools or <code>curl -I</code>.</span></span>
                </label>
            </div>

            <div class="rounded-2xl border border-gray-100 dark:border-gray-700 p-4">
                <div class="flex items-center justify-between gap-3 mb-3">
                    <div>
                        <h4 class="font-black text-gray-900 dark:text-gray-100">Preselected protected paths</h4>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Choose pages/endpoints that must not be cached.</p>
                    </div>
                    <button type="button" id="toggle-all-paths" class="rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 px-3 py-2 text-xs font-black">Toggle all</button>
                </div>
                <div class="grid grid-cols-1 gap-2">
                    @foreach($pathOptions as $path => $label)
                        <label class="flex items-start gap-3 rounded-xl border border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/30 p-3 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" class="cache-path mt-1 text-primary focus:ring-primary rounded" name="default_paths[]" value="{{ $path }}" {{ in_array($path, $settings['default_paths'], true) ? 'checked' : '' }}>
                            <span><strong>{{ $label }}</strong><br><code class="text-[11px] text-gray-500 dark:text-gray-400">{{ $path }}</code></span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div>
                <label class="block text-sm font-black text-gray-900 dark:text-gray-100 mb-2">Manual cache-bypass paths</label>
                <textarea name="custom_paths" rows="7" placeholder="one pattern per line&#10;Example:&#10;livewire/*&#10;api/private/*&#10;my-custom-page" class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-900/40 dark:text-white rounded-2xl focus:ring-2 focus:ring-primary focus:outline-none">{{ old('custom_paths', $settings['custom_paths']) }}</textarea>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">Use Laravel-style paths without the domain. Wildcards (*) are supported. These are added on top of the preselected list.</p>
            </div>

            <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-black py-3.5 rounded-2xl transition-colors shadow-md">
                Save Cache Bypass Settings
            </button>
        </form>
    </section>

    <section class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-700 rounded-2xl p-5 text-sm text-blue-700 dark:text-blue-300 leading-6">
        <h3 class="font-black mb-2">What this does</h3>
        <p>When a request matches these rules, Omni Balance sends <code>Cache-Control</code>, <code>CDN-Cache-Control</code>, and <code>Cloudflare-CDN-Cache-Control</code> no-store headers. Static assets such as <code>/build</code>, <code>/assets</code>, and uploaded images remain cacheable for speed. PWA <code>sw.js</code> and manifest can be bypassed from the protected path list to avoid stale app shells.</p>
    </section>
</div>

<script nonce="{{ $cspNonce }}">
(function () {
    const toggle = document.getElementById('toggle-all-paths');
    if (!toggle) return;

    toggle.addEventListener('click', function () {
        const boxes = Array.from(document.querySelectorAll('.cache-path'));
        const allChecked = boxes.every(function (box) { return box.checked; });
        boxes.forEach(function (box) { box.checked = !allChecked; });
    });
})();
</script>
@endsection
