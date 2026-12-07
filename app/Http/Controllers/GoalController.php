<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoalController extends Controller
{
    /**
     * Show the goal-setting form (creates an empty goal row on first visit).
     */
    public function index()
    {
        $user = Auth::user();
        $goal = $user->goal()->firstOrCreate([], [
            'water_goal_glasses' => 8,
            'daily_prayer_goal'  => 5,
        ]);

        return view('user.goals', compact('goal'));
    }

    /**
     * Create or update the authenticated user's personal targets.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'target_weight'           => ['nullable', 'numeric', 'min:10', 'max:500'],
            'daily_calorie_target'    => ['nullable', 'integer', 'min:0', 'max:20000'],
            'daily_protein_target'    => ['nullable', 'integer', 'min:0', 'max:1000'],
            'water_goal_glasses'      => ['required', 'integer', 'min:1', 'max:30'],
            'weekly_exercise_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'daily_prayer_goal'       => ['required', 'integer', 'min:0', 'max:6'],
            'sleep_goal_hours'        => ['nullable', 'numeric', 'min:0', 'max:24'],
        ]);

        Auth::user()->goal()->updateOrCreate(
            ['user_id' => Auth::id()],
            $validated
        );

        return redirect()->route('goals.index')->with('success', 'Your goals have been saved!');
    }
}
