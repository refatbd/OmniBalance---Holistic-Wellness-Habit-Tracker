@extends('layouts.app')

@section('content')
<div class="p-4 pb-24">
    <div class="mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">{{ __('messages.goals_targets') }}</h2>
        <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Set personal targets — progress is tracked on your dashboard and analytics.</p>
    </div>

    @if(session('success'))
        <div class="bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300 p-3 rounded-xl mb-6 text-sm text-center font-medium">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300 p-3 rounded-xl mb-6 text-sm text-center font-medium">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="bg-white dark:bg-gray-800 rounded-3xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
        <form action="{{ route('goals.update') }}" method="POST" class="p-6 space-y-6">
            @csrf

            <div class="space-y-4">
                <h3 class="text-sm font-bold text-gray-400 uppercase tracking-wider">Body &amp; Nutrition</h3>

                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Target Weight (kg)</label>
                    <input type="number" step="0.1" name="target_weight" value="{{ old('target_weight', $goal->target_weight) }}" placeholder="e.g. 68.0"
                           class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Daily Calories (kcal)</label>
                        <input type="number" name="daily_calorie_target" value="{{ old('daily_calorie_target', $goal->daily_calorie_target) }}" placeholder="e.g. 2000"
                               class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Daily Protein (g)</label>
                        <input type="number" name="daily_protein_target" value="{{ old('daily_protein_target', $goal->daily_protein_target) }}" placeholder="e.g. 120"
                               class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                </div>
            </div>

            <hr class="border-gray-100 dark:border-gray-700">

            <div class="space-y-4">
                <h3 class="text-sm font-bold text-gray-400 uppercase tracking-wider">Daily Habits</h3>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Water (glasses)</label>
                        <input type="number" name="water_goal_glasses" value="{{ old('water_goal_glasses', $goal->water_goal_glasses) }}" min="1" max="30" required
                               class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Prayers per day</label>
                        <input type="number" name="daily_prayer_goal" value="{{ old('daily_prayer_goal', $goal->daily_prayer_goal) }}" min="0" max="6" required
                               class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Sleep (hours)</label>
                        <input type="number" step="0.5" name="sleep_goal_hours" value="{{ old('sleep_goal_hours', $goal->sleep_goal_hours) }}" placeholder="e.g. 8"
                               class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Exercise (min/week)</label>
                        <input type="number" name="weekly_exercise_minutes" value="{{ old('weekly_exercise_minutes', $goal->weekly_exercise_minutes) }}" placeholder="e.g. 150"
                               class="w-full px-4 py-3 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-xl focus:ring-2 focus:ring-primary focus:outline-none transition-colors">
                    </div>
                </div>
                <p class="text-[11px] text-gray-500 italic">Leave a field blank to skip tracking that target.</p>
            </div>

            <button type="submit" class="w-full bg-primary hover:bg-emerald-600 text-white font-bold py-4 rounded-2xl transition-all shadow-lg hover:shadow-xl transform active:scale-[0.98] mt-4">
                Save Goals
            </button>
        </form>
    </div>
</div>
@endsection
