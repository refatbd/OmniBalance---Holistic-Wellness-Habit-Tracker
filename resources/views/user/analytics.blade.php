@extends('layouts.app')

@section('content')
<div class="p-4 pb-24">
    
    <div class="flex justify-between items-center mb-6">
        <div>
            <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">Analytics</h2>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Your progress overview</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('analytics.export.csv') }}" class="px-3 py-1.5 bg-gray-800 dark:bg-gray-100 text-white dark:text-gray-900 text-xs font-bold rounded-lg shadow-sm hover:opacity-90 transition">
                Export CSV
            </a>
            <a href="{{ route('analytics.export.pdf') }}" class="px-3 py-1.5 bg-red-600 text-white text-xs font-bold rounded-lg shadow-sm hover:opacity-90 transition">
                Export PDF
            </a>
        </div>
    </div>

    <div class="bg-gradient-to-br from-emerald-400 to-primary rounded-3xl p-6 text-white shadow-lg mb-6 flex flex-col items-center justify-center text-center relative overflow-hidden">
        <div class="text-5xl mb-2">🔥</div>
        <h3 class="text-lg font-medium opacity-90">{{ __('messages.current_streak') }}</h3>
        <div class="text-5xl font-extrabold mt-1">{{ $streak }}</div>
        <p class="text-sm font-medium opacity-80 mt-1">{{ __('messages.days_in_row') }}</p>
    </div>

    <div class="grid grid-cols-2 gap-4 mb-6">
        <div class="bg-indigo-50 dark:bg-indigo-900/20 rounded-2xl p-4 shadow-sm border border-indigo-100 dark:border-indigo-800 text-center">
            <div class="text-2xl mb-1">🕌</div>
            <div class="text-xl font-extrabold text-indigo-700 dark:text-indigo-400">{{ $totalPrayersOffered ?? 0 }}</div>
            <div class="text-[10px] font-bold text-indigo-600 dark:text-indigo-300 uppercase mt-1">Prayers Logged</div>
            <div class="text-[9px] text-gray-500 mt-1">This month</div>
        </div>

        <div class="bg-orange-50 dark:bg-orange-900/20 rounded-2xl p-4 shadow-sm border border-orange-100 dark:border-orange-800 text-center">
            <div class="text-2xl mb-1">🏃‍♂️</div>
            <div class="text-xl font-extrabold text-orange-700 dark:text-orange-400">{{ $totalExerciseMinutes ?? 0 }}</div>
            <div class="text-[10px] font-bold text-orange-600 dark:text-orange-300 uppercase mt-1">Active Minutes</div>
            <div class="text-[9px] text-gray-500 mt-1">This month</div>
        </div>
    </div>

    {{-- ===== Personalised Insights ===== --}}
    @if(!empty($insights))
    <div class="bg-white dark:bg-gray-800 rounded-2xl p-5 shadow-sm border border-gray-100 dark:border-gray-700 mb-6">
        <h3 class="text-sm font-bold text-gray-800 dark:text-gray-100 mb-4">💡 {{ __('messages.insights') }}</h3>
        <div class="space-y-2">
            @foreach($insights as $insight)
                @php
                    $tone = [
                        'positive' => 'bg-emerald-50 dark:bg-emerald-900/20 border-emerald-100 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200',
                        'warning'  => 'bg-amber-50 dark:bg-amber-900/20 border-amber-100 dark:border-amber-800 text-amber-800 dark:text-amber-200',
                        'neutral'  => 'bg-gray-50 dark:bg-gray-700/40 border-gray-100 dark:border-gray-700 text-gray-700 dark:text-gray-200',
                    ][$insight['type']] ?? 'bg-gray-50 dark:bg-gray-700/40 border-gray-100 dark:border-gray-700 text-gray-700 dark:text-gray-200';
                @endphp
                <div class="flex items-start gap-2 p-3 rounded-xl border text-sm {{ $tone }}">
                    <span class="text-base leading-none">{{ $insight['icon'] }}</span>
                    <span>{{ $insight['text'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- ===== Weekly Habit Progress ===== --}}
    @if($habitProgress->isNotEmpty())
    <div class="bg-white dark:bg-gray-800 rounded-2xl p-5 shadow-sm border border-gray-100 dark:border-gray-700 mb-6">
        <h3 class="text-sm font-bold text-gray-800 dark:text-gray-100 mb-4">This Week's Habits</h3>
        <div class="space-y-3">
            @foreach($habitProgress as $habit)
                @php $pct = $habit['target'] > 0 ? min(100, round($habit['done'] / $habit['target'] * 100)) : 0; @endphp
                <div>
                    <div class="flex justify-between items-center text-xs mb-1">
                        <span class="font-medium text-gray-700 dark:text-gray-300">{{ $habit['icon'] ?? '🏃' }} {{ $habit['name'] }}</span>
                        <span class="font-bold {{ $habit['done'] >= $habit['target'] ? 'text-primary' : 'text-gray-500 dark:text-gray-400' }}">{{ $habit['done'] }}/{{ $habit['target'] }}</span>
                    </div>
                    <div class="w-full bg-gray-100 dark:bg-gray-700 rounded-full h-2">
                        <div class="bg-primary h-2 rounded-full transition-all" style="width: {{ $pct }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- ===== Trend Charts ===== --}}
    <div class="bg-white dark:bg-gray-800 rounded-2xl p-5 shadow-sm border border-gray-100 dark:border-gray-700 mb-6">
        <h3 class="text-sm font-bold text-gray-800 dark:text-gray-100 mb-4">Trends</h3>

        @if(count($charts['weight']['data']) > 1)
            <p class="text-xs text-gray-500 dark:text-gray-400 mb-1 font-medium">Weight (last 30 days)</p>
            <div class="mb-5"><canvas id="weightChart" height="140"></canvas></div>
        @endif

        <p class="text-xs text-gray-500 dark:text-gray-400 mb-1 font-medium">Active Minutes (last 7 days)</p>
        <div class="mb-5"><canvas id="exerciseChart" height="140"></canvas></div>

        <p class="text-xs text-gray-500 dark:text-gray-400 mb-1 font-medium">Water — glasses (last 7 days)</p>
        <div><canvas id="waterChart" height="140"></canvas></div>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-2xl p-5 shadow-sm border border-gray-100 dark:border-gray-700 mb-6">
        <h3 class="text-sm font-bold text-gray-800 dark:text-gray-100 mb-4">{{ $startOfMonth->format('F Y') }} History</h3>
        
        <div class="grid grid-cols-7 gap-2 text-center text-xs mb-2 text-gray-400">
            <div>S</div><div>M</div><div>T</div><div>W</div><div>T</div><div>F</div><div>S</div>
        </div>
        
        <div class="grid grid-cols-7 gap-2">
            @php
                // Pad empty days at the start of the month
                $startDayOfWeek = $startOfMonth->dayOfWeek; // 0 (Sun) to 6 (Sat)
            @endphp
            
            @for($i = 0; $i < $startDayOfWeek; $i++)
                <div class="aspect-square rounded-md"></div>
            @endfor

            @foreach($calendarData as $date => $status)
                @php
                    $bgColor = 'bg-gray-100 dark:bg-gray-700'; // status 0
                    if($status == 1) $bgColor = 'bg-yellow-400';
                    if($status == 2) $bgColor = 'bg-primary';
                @endphp
                <div class="aspect-square rounded-md flex items-center justify-center {{ $bgColor }} text-[10px] font-medium text-gray-600 dark:text-gray-300 {{ $status > 0 ? 'text-white dark:text-white' : '' }}" title="{{ $date }}">
                    {{ \Carbon\Carbon::parse($date)->day }}
                </div>
            @endforeach
        </div>
        <div class="flex justify-center gap-4 mt-4 text-[10px] text-gray-500">
            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-gray-100 dark:bg-gray-700"></div> No Data</div>
            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-yellow-400"></div> Partial</div>
            <div class="flex items-center gap-1"><div class="w-2 h-2 rounded-full bg-primary"></div> Perfect</div>
        </div>
    </div>

    <div class="bg-white dark:bg-gray-800 rounded-2xl p-5 shadow-sm border border-gray-100 dark:border-gray-700">
        <h3 class="text-sm font-bold text-gray-800 dark:text-gray-100 mb-4">Body Weight (kg)</h3>
        
        <form action="{{ route('weight.log') }}" method="POST" class="flex gap-2 mb-4">
            @csrf
            <input type="date" name="date" value="{{ \Carbon\Carbon::today(auth()->user()->timezone)->toDateString() }}" 
                   max="{{ \Carbon\Carbon::today(auth()->user()->timezone)->toDateString() }}"
                   class="px-3 py-2 border rounded-lg text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white flex-1">
            <input type="number" step="0.1" name="weight" placeholder="Weight" required class="px-3 py-2 border rounded-lg text-sm dark:bg-gray-700 dark:border-gray-600 dark:text-white w-24">
            <button type="submit" class="bg-primary text-white px-4 rounded-lg text-sm font-bold">Log</button>
        </form>

        <div class="space-y-2 max-h-40 overflow-y-auto pr-2">
            @foreach($weightLogs->reverse() as $log)
                <div class="flex justify-between items-center text-sm py-2 border-b last:border-0 dark:border-gray-700">
                    <span class="text-gray-500 dark:text-gray-400">{{ $log->date->format('M d, Y') }}</span>
                    <span class="font-bold text-gray-800 dark:text-gray-200">{{ $log->weight }} kg</span>
                </div>
            @endforeach
        </div>
    </div>

</div>

{{-- L2 fix: pinned to exact version with SRI integrity hash --}}
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1"
        integrity="sha384-jb8JQMbMoBUzgWatfe6COACi2ljcDdZQ2OxczGA3bGNeWe+6DChMTBJemed7ZnvJ"
        crossorigin="anonymous"></script>
<script nonce="{{ $cspNonce }}">
    (function () {
        const charts = @json($charts);
        const isDark = document.documentElement.classList.contains('dark');
        const gridColor = isDark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)';
        const tickColor = isDark ? '#9ca3af' : '#6b7280';
        const primary = '#10b981';

        const baseOptions = (yLabel) => ({
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                x: { grid: { color: gridColor }, ticks: { color: tickColor, font: { size: 10 } } },
                y: { beginAtZero: yLabel !== 'weight', grid: { color: gridColor }, ticks: { color: tickColor, font: { size: 10 } } }
            }
        });

        const weightEl = document.getElementById('weightChart');
        if (weightEl && charts.weight.data.length > 1) {
            new Chart(weightEl, {
                type: 'line',
                data: {
                    labels: charts.weight.labels,
                    datasets: [{
                        data: charts.weight.data,
                        borderColor: primary,
                        backgroundColor: 'rgba(16,185,129,0.12)',
                        fill: true, tension: 0.3, pointRadius: 3, borderWidth: 2
                    }]
                },
                options: baseOptions('weight')
            });
        }

        const exEl = document.getElementById('exerciseChart');
        if (exEl) {
            new Chart(exEl, {
                type: 'bar',
                data: {
                    labels: charts.exercise.labels,
                    datasets: [{ data: charts.exercise.data, backgroundColor: '#f97316', borderRadius: 6 }]
                },
                options: baseOptions('exercise')
            });
        }

        const waterEl = document.getElementById('waterChart');
        if (waterEl) {
            new Chart(waterEl, {
                type: 'bar',
                data: {
                    labels: charts.water.labels,
                    datasets: [{ data: charts.water.data, backgroundColor: '#3b82f6', borderRadius: 6 }]
                },
                options: baseOptions('water')
            });
        }
    })();
</script>
@endsection