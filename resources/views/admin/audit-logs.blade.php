@extends('layouts.app')

@section('content')
<div class="p-4 pb-28 space-y-5">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="text-2xl font-black text-gray-900 dark:text-white tracking-tight">Security Audit Logs</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Immutable administrative & authentication event trail (masked identities, redacted secrets).</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="text-xs font-bold px-3 py-1.5 rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">Admin</a>
    </div>

    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 p-3 text-sm font-bold text-emerald-700 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-4 space-y-4">
        <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Filter Events</h3>
        <form method="GET" action="{{ route('admin.audit-logs') }}" class="space-y-3">
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Event Type</label>
                <select name="event" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm text-gray-900 dark:text-gray-100 px-3 py-2">
                    <option value="">All Security Events</option>
                    @foreach($events as $evt)
                        <option value="{{ $evt }}" @selected($eventFilter === $evt)>{{ $evt }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Search IP, Target, or Event</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="e.g. login.failed or 127.0.0.1" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm text-gray-900 dark:text-gray-100 px-3 py-2">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-emerald-600 text-white text-xs font-black">Apply Filter</button>
                @if($eventFilter !== '' || $search !== '')
                    <a href="{{ route('admin.audit-logs') }}" class="px-4 py-2 rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200 text-xs font-bold">Reset</a>
                @endif
            </div>
        </form>
    </section>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-4 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Retention & Auto-Pruning</h3>
            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full {{ $autoPruneEnabled ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300' }}">
                Auto-Prune {{ $autoPruneEnabled ? 'Active' : 'Off' }}
            </span>
        </div>
        <form method="POST" action="{{ route('admin.audit-logs.settings') }}" class="space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3 items-end">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Retain Days (7–3650)</label>
                    <input type="number" min="7" max="3650" name="audit_log_retention_days" value="{{ $retentionDays }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm text-gray-900 dark:text-gray-100 px-3 py-2">
                </div>
                <label class="flex items-center gap-2 text-xs font-semibold text-gray-700 dark:text-gray-300 pb-2">
                    <input type="checkbox" name="auto_prune_enabled" value="1" @checked($autoPruneEnabled) class="rounded text-primary focus:ring-primary">
                    <span>Daily Auto-Prune</span>
                </label>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 dark:bg-primary text-white text-xs font-black">Save Retention Policy</button>
            </div>
        </form>
        <form method="POST" action="{{ route('admin.audit-logs.prune') }}" class="pt-2 border-t border-gray-100 dark:border-gray-700">
            @csrf
            <button type="submit" class="px-4 py-2 rounded-xl bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-200 border border-amber-200 dark:border-amber-700 text-xs font-black">
                Prune Logs Older Than {{ $retentionDays }} Days
            </button>
        </form>
    </section>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Recorded Events ({{ method_exists($logs, 'total') ? $logs->total() : 0 }})</h3>
        </div>
        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($logs as $log)
                <div class="p-4 space-y-1.5 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono font-bold {{ $log->status === 'failure' ? 'text-red-600 dark:text-red-400' : 'text-emerald-700 dark:text-emerald-300' }} break-all">{{ $log->event_type }}</span>
                        <span class="text-[11px] text-gray-500 dark:text-gray-400 shrink-0">{{ $log->created_at?->diffForHumans() }}</span>
                    </div>
                    <div class="text-gray-600 dark:text-gray-300 flex flex-wrap gap-x-3 gap-y-1">
                        <span>Actor: <strong>{{ $log->masked_actor }}</strong></span>
                        <span>IP: <code class="font-mono">{{ $log->ip_address ?: '—' }}</code></span>
                        <span>Status: <strong class="uppercase">{{ $log->status }}</strong></span>
                    </div>
                    @if(!empty($log->metadata))
                        <pre class="mt-1 rounded-xl bg-gray-50 dark:bg-gray-900/60 p-2 text-[11px] text-gray-600 dark:text-gray-300 overflow-x-auto">{{ json_encode($log->metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                    @endif
                </div>
            @empty
                <div class="p-6 text-center text-sm text-gray-500 dark:text-gray-400">No security audit events recorded yet.</div>
            @endforelse
        </div>
        @if(method_exists($logs, 'links') && $logs->hasPages())
            <div class="p-4 border-t border-gray-100 dark:border-gray-700">
                {{ $logs->links() }}
            </div>
        @endif
    </section>
</div>
@endsection
