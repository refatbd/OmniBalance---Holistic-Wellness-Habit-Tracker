@extends('layouts.app')

@section('content')
@php
    $moodMeta = [
        'Great' => ['😄', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300'],
        'Good'  => ['🙂', 'bg-lime-100 text-lime-700 dark:bg-lime-900/30 dark:text-lime-300'],
        'Okay'  => ['😐', 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-300'],
        'Bad'   => ['😞', 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-300'],
    ];
@endphp
<div class="p-4 pb-24">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">{{ __('messages.journal') }}</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Your daily moods and reflections over time.</p>
    </div>

    <div class="space-y-3">
        @forelse($entries as $entry)
            @php [$emoji, $badge] = $moodMeta[$entry->mood] ?? ['📝', 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300']; @endphp
            <div class="bg-white dark:bg-gray-800 p-4 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700">
                <div class="flex justify-between items-center mb-2">
                    <span class="text-sm font-bold text-gray-700 dark:text-gray-200">{{ $entry->date->format('l, M d, Y') }}</span>
                    @if($entry->mood)
                        <span class="text-xs font-bold px-2 py-1 rounded-full {{ $badge }}">{{ $emoji }} {{ $entry->mood }}</span>
                    @endif
                </div>
                @if($entry->notes)
                    <p class="text-sm text-gray-600 dark:text-gray-300 whitespace-pre-line">{{ $entry->notes }}</p>
                @else
                    <p class="text-sm text-gray-400 italic">No note for this day.</p>
                @endif
                @if($entry->sleep_hours || $entry->is_fasting)
                    <div class="flex gap-2 mt-3 flex-wrap">
                        @if($entry->sleep_hours)
                            <span class="text-[10px] bg-indigo-50 dark:bg-indigo-900/20 px-2 py-0.5 rounded text-indigo-600 dark:text-indigo-300">😴 {{ $entry->sleep_hours }}h</span>
                        @endif
                        @if($entry->is_fasting)
                            <span class="text-[10px] bg-purple-50 dark:bg-purple-900/20 px-2 py-0.5 rounded text-purple-600 dark:text-purple-300">🌙 Fasting</span>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <div class="text-center py-12 bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700">
                <span class="text-4xl">📓</span>
                <p class="text-gray-500 dark:text-gray-400 mt-2 text-sm">No journal entries yet.<br>Add a mood or note from your daily dashboard.</p>
            </div>
        @endforelse
    </div>

    @if($entries->hasPages())
        <div class="flex justify-between items-center mt-6 text-sm">
            @if($entries->onFirstPage())
                <span class="px-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-400">← Newer</span>
            @else
                <a href="{{ $entries->previousPageUrl() }}" class="px-4 py-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 font-medium hover:bg-gray-50 dark:hover:bg-gray-700">← Newer</a>
            @endif

            <span class="text-gray-500 dark:text-gray-400">Page {{ $entries->currentPage() }} of {{ $entries->lastPage() }}</span>

            @if($entries->hasMorePages())
                <a href="{{ $entries->nextPageUrl() }}" class="px-4 py-2 rounded-lg bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 font-medium hover:bg-gray-50 dark:hover:bg-gray-700">Older →</a>
            @else
                <span class="px-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-400">Older →</span>
            @endif
        </div>
    @endif
</div>
@endsection
