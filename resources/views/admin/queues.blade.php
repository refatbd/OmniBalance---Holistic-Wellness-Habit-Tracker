@extends('layouts.app')

@section('content')
<div class="p-4 pb-28 space-y-5">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="text-2xl font-black text-gray-900 dark:text-white tracking-tight">Queues & Failed Jobs</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Inspect database queue backlog, retry failed dispatches, and configure worker thresholds.</p>
        </div>
        <a href="{{ route('admin.scheduler.health') }}" class="text-xs font-bold px-3 py-1.5 rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">Cron Health</a>
    </div>

    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 p-3 text-sm font-bold text-emerald-700 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid grid-cols-3 gap-3">
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-3 border border-gray-100 dark:border-gray-700 text-center">
            <div class="text-[11px] text-gray-500 dark:text-gray-400">Driver</div>
            <div class="text-sm font-black text-gray-900 dark:text-white uppercase mt-0.5">{{ $queueDriver }}</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-3 border border-gray-100 dark:border-gray-700 text-center">
            <div class="text-[11px] text-gray-500 dark:text-gray-400">Pending</div>
            <div class="text-lg font-black text-blue-700 dark:text-blue-300">{{ $pendingCount }}</div>
        </div>
        <div class="bg-white dark:bg-gray-800 rounded-2xl p-3 border border-gray-100 dark:border-gray-700 text-center">
            <div class="text-[11px] text-gray-500 dark:text-gray-400">Failed</div>
            <div class="text-lg font-black {{ $failedCount > 0 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }}">{{ $failedCount }}</div>
        </div>
    </div>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-4 space-y-3">
        <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Queue & Scheduler Configuration</h3>
        <form method="POST" action="{{ route('admin.queues.settings') }}" class="space-y-3">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Failed Job Retain (Days)</label>
                    <input type="number" min="1" max="365" name="failed_jobs_retention_days" value="{{ $failedRetentionDays }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Chunk Size (25–1000)</label>
                    <input type="number" min="25" max="1000" name="scheduler_chunk_size" value="{{ $schedulerChunkSize }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Low-Stock Cooldown (h)</label>
                    <input type="number" min="1" max="168" name="low_stock_cooldown_hours" value="{{ $lowStockCooldownHours }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-emerald-600 text-white text-xs font-black">Save Worker Settings</button>
        </form>
    </section>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 flex flex-wrap justify-between items-center gap-2">
            <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Failed Jobs ({{ $failedCount }})</h3>
            @if($failedCount > 0)
                <div class="flex gap-2">
                    <form method="POST" action="{{ route('admin.queues.retry-all') }}">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-primary text-white text-xs font-black">Retry All</button>
                    </form>
                    <form method="POST" action="{{ route('admin.queues.flush') }}">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-red-600 text-white text-xs font-black">Flush All</button>
                    </form>
                </div>
            @endif
        </div>
        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($failedJobs as $job)
                <div class="p-4 space-y-2 text-xs">
                    <div class="flex justify-between gap-2">
                        <strong class="text-gray-900 dark:text-gray-100 break-all">{{ $job->display_name }}</strong>
                        <span class="text-gray-500 dark:text-gray-400 shrink-0">{{ $job->failed_at }}</span>
                    </div>
                    <div class="font-mono text-[11px] text-gray-500 dark:text-gray-400">Queue: {{ $job->queue }} · UUID: {{ $job->uuid }}</div>
                    <p class="text-red-600 dark:text-red-300 bg-red-50 dark:bg-red-900/20 rounded-xl p-2 break-words">{{ $job->exception_excerpt }}</p>
                    <div class="flex gap-2">
                        <form method="POST" action="{{ route('admin.queues.retry', $job->uuid) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-primary text-white font-bold">Retry</button>
                        </form>
                        <form method="POST" action="{{ route('admin.queues.forget', $job->uuid) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-red-600 text-white font-bold">Delete</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="p-5 text-center text-sm text-gray-500 dark:text-gray-400">No failed jobs recorded.</div>
            @endforelse
        </div>
    </section>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Pending Queued Jobs ({{ $pendingCount }})</h3>
        </div>
        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($pendingJobs as $job)
                <div class="p-4 text-xs flex justify-between gap-2 items-center">
                    <div class="min-w-0">
                        <div class="font-bold text-gray-900 dark:text-gray-100 truncate">{{ $job->display_name }}</div>
                        <div class="text-gray-500 dark:text-gray-400">Queue: {{ $job->queue }} · Attempts: {{ $job->attempts }}</div>
                    </div>
                    <span class="px-2 py-0.5 rounded-full bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 font-bold">#{{ $job->id }}</span>
                </div>
            @empty
                <div class="p-5 text-center text-sm text-gray-500 dark:text-gray-400">Queue is currently empty.</div>
            @endforelse
        </div>
    </section>
</div>
@endsection
