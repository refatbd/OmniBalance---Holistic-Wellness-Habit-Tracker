@php
    $health = $schedulerHealth;
    $state = $health['state'] ?? 'never_recorded';
    $badgeMap = [
        'running' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300 border-emerald-200 dark:border-emerald-700',
        'stale' => 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300 border-red-200 dark:border-red-700',
        'never_recorded' => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300 border-gray-200 dark:border-gray-600',
    ];
    $badgeClass = $badgeMap[$state] ?? $badgeMap['never_recorded'];
@endphp

<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden"
     id="scheduler-health-card"
     data-health-url="{{ route('admin.scheduler.health') }}"
     data-last-tick-utc="{{ $health['last_tick_utc'] ?? '' }}"
     data-threshold="{{ $health['threshold_seconds'] }}">
    <div class="p-5 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h3 class="text-lg font-bold text-gray-800 dark:text-gray-100">🩺 Scheduler Health</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Tracks unattended scheduler ticks separately from manual URL/CLI tests.</p>
        </div>
        <span id="sh-badge" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border {{ $badgeClass }}">
            <span id="sh-dot" class="w-2 h-2 rounded-full {{ $state === 'running' ? 'bg-emerald-500' : ($state === 'stale' ? 'bg-red-500' : 'bg-gray-400') }}"></span>
            <span id="sh-label">{{ $health['label'] }}</span>
        </span>
    </div>

    <div class="p-5 space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
            <div class="rounded-xl bg-gray-50 dark:bg-gray-900/40 border border-gray-100 dark:border-gray-700 p-3">
                <div class="text-gray-500 dark:text-gray-400 font-medium">Last Unattended Tick</div>
                <div id="sh-age" class="text-sm font-bold text-gray-800 dark:text-gray-100 mt-0.5">
                    @if($health['age_seconds'] !== null)
                        Last tick {{ $health['age_seconds'] }}s ago
                    @else
                        Never recorded
                    @endif
                </div>
                <div id="sh-last-tick" class="text-[11px] font-mono text-gray-500 dark:text-gray-400 mt-1">
                    {{ $health['last_tick_display'] ?? 'No scheduled heartbeat recorded yet' }}
                </div>
            </div>

            <div class="rounded-xl bg-gray-50 dark:bg-gray-900/40 border border-gray-100 dark:border-gray-700 p-3">
                <div class="text-gray-500 dark:text-gray-400 font-medium">Last Manual Test</div>
                <div id="sh-manual-tick" class="text-sm font-bold text-gray-800 dark:text-gray-100 mt-0.5">
                    {{ $health['manual_test_display'] ?? 'None recorded' }}
                </div>
                <div id="sh-threshold-note" class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">
                    Stale threshold: {{ $health['threshold_seconds'] }}s ({{ $health['cadence_seconds'] }}s cadence + {{ $health['grace_seconds'] }}s grace)
                </div>
            </div>
        </div>

        @if(!empty($showThresholdForm))
            <form action="{{ route('admin.settings.scheduler.update') }}" method="POST"
                  class="pt-3 border-t border-gray-100 dark:border-gray-700 grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                @csrf
                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Cadence (seconds)</label>
                    <input type="number" name="cadence_seconds" min="30" max="86400" value="{{ $health['cadence_seconds'] }}" required
                           class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-xs focus:ring-2 focus:ring-primary focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-600 dark:text-gray-300 mb-1">Grace Period (seconds)</label>
                    <input type="number" name="grace_seconds" min="15" max="86400" value="{{ $health['grace_seconds'] }}" required
                           class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl text-xs focus:ring-2 focus:ring-primary focus:outline-none">
                </div>
                <button type="submit"
                        class="bg-gray-800 hover:bg-gray-900 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white font-semibold py-2 px-4 rounded-xl text-xs transition-colors">
                    Save Thresholds
                </button>
            </form>
        @endif
    </div>
</div>

<script nonce="{{ $cspNonce ?? '' }}">
(function () {
    if (window.__omniSchedulerHealthInit) return;
    window.__omniSchedulerHealthInit = true;

    const card = document.getElementById('scheduler-health-card');
    if (!card) return;

    const labelEl = document.getElementById('sh-label');
    const badgeEl = document.getElementById('sh-badge');
    const dotEl = document.getElementById('sh-dot');
    const ageEl = document.getElementById('sh-age');
    const lastTickEl = document.getElementById('sh-last-tick');
    const manualEl = document.getElementById('sh-manual-tick');
    const noteEl = document.getElementById('sh-threshold-note');

    const badgeClasses = {
        running: 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300 border-emerald-200 dark:border-emerald-700',
        stale: 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300 border-red-200 dark:border-red-700',
        never_recorded: 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold border bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300 border-gray-200 dark:border-gray-600'
    };

    const dotClasses = {
        running: 'w-2 h-2 rounded-full bg-emerald-500',
        stale: 'w-2 h-2 rounded-full bg-red-500',
        never_recorded: 'w-2 h-2 rounded-full bg-gray-400'
    };

    function renderAge() {
        const iso = card.dataset.lastTickUtc;
        const threshold = parseInt(card.dataset.threshold || '150', 10);
        if (!iso) {
            ageEl.textContent = 'Never recorded';
            badgeEl.className = badgeClasses.never_recorded;
            dotEl.className = dotClasses.never_recorded;
            labelEl.textContent = 'Never recorded';
            return;
        }
        const ts = Date.parse(iso);
        if (Number.isNaN(ts)) return;
        const age = Math.max(0, Math.floor((Date.now() - ts) / 1000));
        ageEl.textContent = 'Last tick ' + age + 's ago';
        const state = age <= threshold ? 'running' : 'stale';
        badgeEl.className = badgeClasses[state];
        dotEl.className = dotClasses[state];
        labelEl.textContent = state === 'running' ? 'Running' : 'Stale';
    }

    setInterval(renderAge, 1000);

    function pollServer() {
        const url = card.dataset.healthUrl;
        if (!url) return;
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data) return;
                card.dataset.lastTickUtc = data.last_tick_utc || '';
                card.dataset.threshold = String(data.threshold_seconds || 150);
                lastTickEl.textContent = data.last_tick_display || 'No scheduled heartbeat recorded yet';
                manualEl.textContent = data.manual_test_display || 'None recorded';
                noteEl.textContent = 'Stale threshold: ' + data.threshold_seconds + 's (' + data.cadence_seconds + 's cadence + ' + data.grace_seconds + 's grace)';
                renderAge();
            })
            .catch(function () {});
    }

    setInterval(pollServer, 20000);
})();
</script>
