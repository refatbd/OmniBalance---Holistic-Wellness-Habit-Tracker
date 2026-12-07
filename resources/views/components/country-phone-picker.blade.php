@props([
    'countries' => [],
    'defaultCountry' => 'BD',
    'defaultDialCode' => '+880',
    'countryInputName' => 'country',
    'phoneCountryCodeName' => 'phone_country_code',
    'phoneInputName' => 'phone',
    'phoneValue' => '',
    'label' => 'Mobile Phone Number',
    'countryLabel' => 'Country / Territory',
    'required' => true,
    'cloudflareDetected' => false,
    'id' => 'country_phone_picker_' . uniqid(),
])

@php
    $nonce = \Illuminate\Support\Facades\View::shared('cspNonce', '');
    $selectedCode = strtoupper((string) old($countryInputName, $defaultCountry));
    $selectedCountry = $countries[$selectedCode] ?? ($countries['BD'] ?? [
        'name' => 'Bangladesh',
        'dial_code' => '+880',
        'flag' => '🇧🇩',
    ]);
    $selectedDialCode = (string) old($phoneCountryCodeName, $selectedCountry['dial_code'] ?? $defaultDialCode);
@endphp

<style nonce="{{ $nonce }}">
    .cp-popover {
        position: absolute;
        left: 0;
        right: 0;
        z-index: 60;
        margin-top: 6px;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2);
    }
    .cp-list {
        max-height: 230px;
        overflow-y: auto;
        padding: 4px;
    }
    .cp-min-w-0 { min-width: 0; }
    .cp-rotate-180 { transform: rotate(180deg); }
</style>

<div id="{{ $id }}" class="country-phone-picker space-y-4">
    <input type="hidden" name="{{ $countryInputName }}" id="{{ $id }}_country_val" value="{{ $selectedCode }}">
    <input type="hidden" name="{{ $phoneCountryCodeName }}" id="{{ $id }}_dial_val" value="{{ $selectedDialCode }}">

    <div class="relative">
        <div class="flex items-center justify-between mb-1">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
                {{ $countryLabel }}
            </label>
            @if ($cloudflareDetected)
                <span class="inline-flex items-center gap-1 rounded bg-emerald-50 px-2 py-0.5 text-[10px] font-medium text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 border border-emerald-100 dark:border-emerald-800">
                    ✓ {{ __('Auto-detected via Cloudflare') }}
                </span>
            @endif
        </div>

        <button type="button" id="{{ $id }}_trigger" aria-haspopup="listbox" aria-expanded="false"
            class="w-full flex items-center justify-between rounded-xl border border-gray-300 bg-white px-3 py-3 text-left text-sm shadow-sm transition hover:border-gray-400 focus:border-emerald-500 focus:outline-none dark:border-gray-600 dark:bg-gray-700">
            <div class="flex items-center gap-2 cp-min-w-0">
                <span id="{{ $id }}_trigger_code_badge" class="inline-flex items-center justify-center px-1.5 py-0.5 rounded font-mono text-[10px] font-bold bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200 border border-gray-200 dark:border-gray-600 uppercase shrink-0">
                    {{ $selectedCode }}
                </span>
                <span id="{{ $id }}_trigger_flag" class="text-base leading-none shrink-0">{{ $selectedCountry['flag'] }}</span>
                <span id="{{ $id }}_trigger_name" class="font-medium text-gray-900 dark:text-gray-100 truncate text-xs sm:text-sm">{{ $selectedCountry['name'] }}</span>
                <span id="{{ $id }}_trigger_dial" class="shrink-0 font-mono text-xs rounded bg-gray-100 px-1.5 py-0.5 text-gray-600 dark:bg-gray-800 dark:text-gray-300 ml-1">{{ $selectedCountry['dial_code'] }}</span>
            </div>
            <svg id="{{ $id }}_chevron" class="h-4 w-4 text-gray-400 transition-transform duration-200 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
            </svg>
        </button>

        <div id="{{ $id }}_popover" class="cp-popover hidden border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800">
            <div class="p-2 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                <input type="text" id="{{ $id }}_search" autocomplete="off"
                    placeholder="Search country name, code, or dial (+880, BD)..."
                    class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-3 py-2 text-xs text-gray-900 dark:text-gray-100 focus:outline-none">
            </div>

            <ul id="{{ $id }}_list" role="listbox" class="cp-list text-sm">
                @foreach ($countries as $code => $country)
                    @php $isCurr = ($code === $selectedCode); @endphp
                    <li role="option" data-code="{{ $code }}" data-name="{{ strtolower($country['name']) }}" data-dial="{{ $country['dial_code'] }}"
                        class="country-item flex items-center justify-between px-3 py-2 rounded-md cursor-pointer transition hover:bg-gray-100 dark:hover:bg-gray-700 {{ $isCurr ? 'bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-200 font-medium' : 'text-gray-700 dark:text-gray-300' }}">
                        <div class="flex items-center gap-2 truncate cp-min-w-0">
                            <span class="inline-flex items-center justify-center px-1.5 py-0.5 rounded font-mono text-[10px] font-bold bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300 border border-gray-200 dark:border-gray-600 shrink-0 uppercase">{{ $code }}</span>
                            <span class="country-flag text-sm shrink-0">{{ $country['flag'] }}</span>
                            <span class="country-name truncate text-xs">{{ $country['name'] }}</span>
                        </div>
                        <span class="font-mono text-xs rounded bg-gray-100 px-1.5 py-0.5 text-gray-500 dark:bg-gray-700 dark:text-gray-300 shrink-0">{{ $country['dial_code'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div>
        <label for="{{ $id }}_phone_input" class="block text-sm font-medium text-gray-700 dark:text-gray-300">
            {{ $label }} <span class="text-red-500">*</span>
        </label>
        <div class="mt-1 flex rounded-xl shadow-sm overflow-hidden border border-gray-300 dark:border-gray-600">
            <span id="{{ $id }}_phone_badge" class="inline-flex items-center bg-gray-50 px-3 font-mono text-sm font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-200 border-r border-gray-300 dark:border-gray-600">
                {{ $selectedDialCode }}
            </span>
            <input type="tel" name="{{ $phoneInputName }}" id="{{ $id }}_phone_input" {{ $required ? 'required' : '' }} autocomplete="tel-national" placeholder="1712345678" value="{{ old($phoneInputName, $phoneValue) }}"
                class="cp-min-w-0 flex-1 border-0 bg-white px-3 py-3 text-sm text-gray-900 focus:outline-none dark:bg-gray-700 dark:text-gray-100">
        </div>
    </div>
</div>

<script nonce="{{ $nonce }}">
(function () {
    const root = document.getElementById('{{ $id }}');
    if (!root) return;
    const trigger = document.getElementById('{{ $id }}_trigger');
    const chevron = document.getElementById('{{ $id }}_chevron');
    const popover = document.getElementById('{{ $id }}_popover');
    const searchInput = document.getElementById('{{ $id }}_search');
    const list = document.getElementById('{{ $id }}_list');
    const countryVal = document.getElementById('{{ $id }}_country_val');
    const dialVal = document.getElementById('{{ $id }}_dial_val');
    const triggerBadge = document.getElementById('{{ $id }}_trigger_code_badge');
    const triggerFlag = document.getElementById('{{ $id }}_trigger_flag');
    const triggerName = document.getElementById('{{ $id }}_trigger_name');
    const triggerDial = document.getElementById('{{ $id }}_trigger_dial');
    const phoneBadge = document.getElementById('{{ $id }}_phone_badge');
    const items = Array.from(list.querySelectorAll('.country-item'));

    function togglePopover(show) {
        const isShown = !popover.classList.contains('hidden');
        const nextState = (typeof show === 'boolean') ? show : !isShown;
        popover.classList.toggle('hidden', !nextState);
        chevron.classList.toggle('cp-rotate-180', nextState);
        trigger.setAttribute('aria-expanded', nextState ? 'true' : 'false');
        if (nextState) setTimeout(() => searchInput.focus(), 50);
    }

    trigger.addEventListener('click', function (e) { e.preventDefault(); togglePopover(); });
    document.addEventListener('click', function (e) { if (!root.contains(e.target)) togglePopover(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !popover.classList.contains('hidden')) togglePopover(false); });

    searchInput.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        items.forEach(function (item) {
            const match = !q || item.dataset.name.includes(q) || item.dataset.code.toLowerCase().includes(q) || item.dataset.dial.includes(q);
            item.style.display = match ? 'flex' : 'none';
        });
    });

    items.forEach(function (item) {
        item.addEventListener('click', function () {
            countryVal.value = this.dataset.code;
            dialVal.value = this.dataset.dial;
            triggerBadge.textContent = this.dataset.code;
            triggerFlag.textContent = this.querySelector('.country-flag').textContent;
            triggerName.textContent = this.querySelector('.country-name').textContent;
            triggerDial.textContent = this.dataset.dial;
            phoneBadge.textContent = this.dataset.dial;
            togglePopover(false);
        });
    });
})();
</script>
