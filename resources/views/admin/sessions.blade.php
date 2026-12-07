@extends('layouts.app')

@section('content')
<div class="p-4 pb-28 space-y-5">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="text-2xl font-black text-gray-900 dark:text-white tracking-tight">Sessions & PWA Tokens</h2>
            <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Manage active browser sessions, inspect issued PWA resume selectors, and configure token lifetimes.</p>
        </div>
        <a href="{{ route('admin.dashboard') }}" class="text-xs font-bold px-3 py-1.5 rounded-xl bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-200">Admin</a>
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
        <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Session & PWA Resume Lifetime Policy</h3>
        <form method="POST" action="{{ route('admin.sessions.settings') }}" class="space-y-3">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">PWA Token TTL (Days)</label>
                    <input type="number" min="1" max="730" name="pwa_token_ttl_days" value="{{ $pwaTokenTtlDays }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Max Tokens / User</label>
                    <input type="number" min="1" max="20" name="pwa_max_tokens_per_user" value="{{ $pwaMaxTokensPerUser }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Session Lifetime (min)</label>
                    <input type="number" min="15" max="43200" name="session_lifetime_minutes" value="{{ $sessionLifetimeMinutes }}" class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 text-sm px-3 py-2 text-gray-900 dark:text-gray-100">
                </div>
            </div>
            <button type="submit" class="px-4 py-2 rounded-xl bg-primary hover:bg-emerald-600 text-white text-xs font-black">Save Session Limits</button>
        </form>
    </section>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50 flex justify-between items-center gap-2">
            <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">PWA Resume Tokens ({{ $tokens->count() }})</h3>
            <form method="POST" action="{{ route('admin.sessions.tokens.purge') }}">
                @csrf
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-200 border border-amber-200 dark:border-amber-700 text-xs font-black">Purge Expired</button>
            </form>
        </div>
        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($tokens as $token)
                <div class="p-4 flex justify-between items-center gap-3 text-xs">
                    <div class="min-w-0 space-y-0.5">
                        <div class="font-bold text-gray-900 dark:text-gray-100">
                            {{ $token->user_name ?: 'User #' . $token->user_id }}
                            <span class="text-gray-500 font-normal">({{ $token->masked_email ?: 'masked' }})</span>
                        </div>
                        <div class="font-mono text-[11px] text-gray-500 dark:text-gray-400">
                            Selector: {{ $token->selector_preview }} · Expires: {{ $token->expires_at }}
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.sessions.tokens.revoke', $token->id) }}">
                        @csrf
                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-red-600 text-white font-bold">Revoke</button>
                    </form>
                </div>
            @empty
                <div class="p-5 text-center text-sm text-gray-500 dark:text-gray-400">No PWA resume tokens issued yet.</div>
            @endforelse
        </div>
    </section>

    <section class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <div class="p-4 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
            <h3 class="text-sm font-black text-gray-900 dark:text-gray-100">Database Sessions ({{ $sessions->count() }} · Driver: {{ $sessionDriver }})</h3>
        </div>
        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse($sessions as $session)
                <div class="p-4 flex justify-between items-center gap-3 text-xs">
                    <div class="min-w-0 space-y-0.5">
                        <div class="font-bold text-gray-900 dark:text-gray-100">
                            {{ $session->user_name ?: ($session->user_id ? 'User #' . $session->user_id : 'Guest Session') }}
                            @if($session->is_current)
                                <span class="ml-1 px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 text-[10px]">Current</span>
                            @endif
                        </div>
                        <div class="font-mono text-[11px] text-gray-500 dark:text-gray-400">
                            ID: {{ $session->id_preview }} · IP: {{ $session->ip_address ?: '—' }} · {{ $session->last_seen_at->diffForHumans() }}
                        </div>
                    </div>
                    @if(! $session->is_current)
                        <form method="POST" action="{{ route('admin.sessions.terminate', $session->id) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 rounded-xl bg-red-600 text-white font-bold">End</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="p-5 text-center text-sm text-gray-500 dark:text-gray-400">No active database session rows.</div>
            @endforelse
        </div>
    </section>
</div>
@endsection
