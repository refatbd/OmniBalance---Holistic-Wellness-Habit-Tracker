@extends('layouts.app')

@section('content')
<div class="p-4 pb-28 space-y-5">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="text-2xl font-black text-gray-900 dark:text-white tracking-tight">Database Backups</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Create snapshots on demand, manage scheduled retention, and download stored archives securely.</p>
        </div>
        <a href="{{ route('admin.updater') }}" class="text-xs font-bold px-3 py-1.5 rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">Updater</a>
    </div>

    @if(session('success'))
        <div class="rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 p-3 text-sm font-bold text-emerald-700 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-2xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 p-3 text-sm font-bold text-red-700 dark:text-red-300">
            {{ session('error') }}
        </div>
    @endif

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-4 space-y-3">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Instant Database Snapshot</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">Active driver: <strong class="uppercase">{{ $dbDriver }}</strong></p>
            </div>
            <form method="POST" action="{{ route('admin.backups.create') }}">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-emerald-600 text-white text-xs font-black">Create Snapshot Now</button>
            </form>
        </div>
    </section>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-4 space-y-3">
        <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Backup Schedule & Retention Policy</h3>
        <form method="POST" action="{{ route('admin.backups.settings') }}" class="space-y-3">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Retain Days (1–365)</label>
                    <input type="number" min="1" max="365" name="backup_retention_days" value="{{ $backupRetentionDays }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Daily Run Time (HH:MM)</label>
                    <input type="text" pattern="(?:[01]\d|2[0-3]):[0-5]\d" name="backup_run_time" value="{{ $backupRunTime }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Clean Time (HH:MM)</label>
                    <input type="text" pattern="(?:[01]\d|2[0-3]):[0-5]\d" name="backup_clean_time" value="{{ $backupCleanTime }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
            </div>
            <label class="flex items-center gap-2 text-xs font-semibold text-gray-700 dark:text-gray-300">
                <input type="checkbox" name="auto_prune_enabled" value="1" @checked($autoPruneEnabled) class="rounded text-primary focus:ring-primary">
                <span>Automatically prune backup files older than retention limit</span>
            </label>
            <button type="submit" class="px-4 py-2 rounded-xl bg-gray-900 dark:bg-primary text-white text-xs font-black">Save Backup Settings</button>
        </form>
    </section>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Database Snapshots ({{ count($dbBackups) }})</h3>
        </div>
        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($dbBackups as $backup)
                <div class="p-4 flex justify-between items-center gap-3 text-xs">
                    <div class="min-w-0">
                        <div class="font-mono font-bold text-gray-900 dark:text-gray-100 break-all">{{ $backup['name'] }}</div>
                        <div class="text-gray-500 dark:text-gray-400 mt-0.5">{{ strtoupper($backup['driver']) }} · {{ number_format($backup['size'] / 1024, 1) }} KB · {{ \Illuminate\Support\Carbon::createFromTimestamp($backup['modified'])->diffForHumans() }}</div>
                    </div>
                    <div class="flex gap-2 shrink-0">
                        <a href="{{ route('admin.backups.download', ['scope' => 'db', 'name' => $backup['name']]) }}" class="px-3 py-1.5 rounded-xl bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 font-bold">Download</a>
                        <form method="POST" action="{{ route('admin.backups.delete') }}">
                            @csrf
                            <input type="hidden" name="scope" value="db">
                            <input type="hidden" name="name" value="{{ $backup['name'] }}">
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-red-600 text-white font-bold">Delete</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="p-5 text-center text-sm text-gray-500 dark:text-gray-400">No database snapshots stored yet.</div>
            @endforelse
        </div>
    </section>

    @if(!empty($privateBackups))
        <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
            <div class="p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
                <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Private Backup Archives ({{ count($privateBackups) }})</h3>
            </div>
            <div class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach($privateBackups as $backup)
                    <div class="p-4 flex justify-between items-center gap-3 text-xs">
                        <div class="min-w-0">
                            <div class="font-mono font-bold text-gray-900 dark:text-gray-100 break-all">{{ $backup['name'] }}</div>
                            <div class="text-gray-500 dark:text-gray-400 mt-0.5">{{ number_format($backup['size'] / 1024, 1) }} KB · {{ \Illuminate\Support\Carbon::createFromTimestamp($backup['modified'])->diffForHumans() }}</div>
                        </div>
                        <div class="flex gap-2 shrink-0">
                            <a href="{{ route('admin.backups.download', ['scope' => 'private', 'name' => $backup['name']]) }}" class="px-3 py-1.5 rounded-xl bg-blue-50 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300 font-bold">Download</a>
                            <form method="POST" action="{{ route('admin.backups.delete') }}">
                                @csrf
                                <input type="hidden" name="scope" value="private">
                                <input type="hidden" name="name" value="{{ $backup['name'] }}">
                                <button type="submit" class="px-3 py-1.5 rounded-xl bg-red-600 text-white font-bold">Delete</button>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection
