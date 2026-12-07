<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Item;
use App\Models\ConsumptionLog;
use App\Models\WaterLog;
use App\Models\WeightLog;
use App\Models\PrayerLog;       // NEW
use App\Models\ExerciseLog;     // NEW
use App\Models\DailyMetric;     // NEW
use App\Models\UserFood;
use App\Models\MealLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // Use the user's preferred timezone for "Today"
        $userTimezone = Auth::user()->timezone ?: config('app.timezone');
        $dateString = (string) $request->query('date', '');
        try {
            $currentDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateString) === 1
                ? Carbon::createFromFormat('Y-m-d', $dateString, $userTimezone)->startOfDay()
                : Carbon::today($userTimezone);
        } catch (\Throwable) {
            $currentDate = Carbon::today($userTimezone);
        }

        // Fetch ONLY the authenticated user's ACTIVE items
        $items = Auth::user()->items()->where('is_active', true)->get();

        // item_id => quantity logged for the selected date.
        $logQuantities = ConsumptionLog::where('user_id', Auth::id())
            ->where('consumed_date', $currentDate->toDateString())
            ->pluck('quantity', 'item_id');

        // Item IDs logged today — used by the view for checkbox state.
        $logs = $logQuantities->keys()->all();

        // Calculate progress for the dynamic bar
        $totalItems = $items->count();

        // Count only the logs that belong to currently active items
        $completedItems = 0;
        foreach ($items as $item) {
            if ($logQuantities->has($item->id)) {
                $completedItems++;
            }
        }

        $mealLogs = MealLog::where('user_id', Auth::id())
            ->where('date', $currentDate->toDateString())
            ->orderBy('id')
            ->get();

        // --- Macro Calculation (honours routine items + 5-slot meal logs) ---
        $macros = $this->computeDailyMacros($items, $logQuantities, $mealLogs);

        // --- Fetch Water and Weight for the selected date ---
        // Use firstOrNew (not firstOrCreate): viewing the dashboard for a date
        // must not persist empty rows. The toggle endpoints create on write.
        $waterLog = WaterLog::firstOrNew(
            ['user_id' => Auth::id(), 'date' => $currentDate->toDateString()],
            ['glasses' => 0]
        );
        $weightLog = WeightLog::where('user_id', Auth::id())->where('date', $currentDate->toDateString())->first();

        // --- Fetch Prayers, Exercises, and Metrics ---
        $prayerLog = PrayerLog::firstOrNew(
            ['user_id' => Auth::id(), 'date' => $currentDate->toDateString()],
            ['fajr' => false, 'dhuhr' => false, 'asr' => false, 'maghrib' => false, 'isha' => false, 'tahajjud' => false]
        );

        $exerciseLogs = ExerciseLog::where('user_id', Auth::id())
            ->where('date', $currentDate->toDateString())
            ->get();

        $dailyMetric = DailyMetric::firstOrNew(
            ['user_id' => Auth::id(), 'date' => $currentDate->toDateString()]
        );

        // --- NEW: Fetch User's Saved Quick-Add Activities & Saved Foods ---
        $savedActivities = Auth::user()->activities()->get();
        $savedFoods = Auth::user()->foods()->where('is_active', true)->orderBy('id')->get();
        $nowInTz = Carbon::now($userTimezone);
        $defaultMealSlot = MealLog::defaultSlotForHour((int) $nowInTz->hour, (int) $nowInTz->minute);

        // --- NEW: Personal goals + today's progress toward them ---
        $goal = Auth::user()->goal;

        $exerciseMinutesToday = $exerciseLogs->sum('duration_minutes');
        $macroGoals = $this->buildMacroGoalProgress($goal, $macros);
        $goalProgress = [
            'calories' => $macroGoals['calories'],
            'protein'  => $macroGoals['protein'],
            'water' => [
                'value'  => $waterLog->glasses,
                'target' => $goal ? $goal->water_goal_glasses : 8,
            ],
            'prayers' => (function () use ($prayerLog, $goal) {
                $target = $goal ? (int) $goal->daily_prayer_goal : 5;
                $done = $prayerLog->fajr + $prayerLog->dhuhr + $prayerLog->asr
                    + $prayerLog->maghrib + $prayerLog->isha + $prayerLog->tahajjud;
                // Clamp so progress never exceeds the goal (tahajjud is optional,
                // so all six prayed can otherwise overshoot a 5-prayer target).
                return ['value' => min($done, $target), 'target' => $target];
            })(),
        ];

        // --- NEW: Group items by category for the view ---
        $groupedItems = $items->groupBy('category');

        return view('dashboard.index', [
            'groupedItems' => $groupedItems, // Passing grouped items to the view
            'items' => $items, // Keeping original collection just in case
            'logs' => $logs,
            'currentDate' => $currentDate,
            'prevDate' => $currentDate->copy()->subDay()->toDateString(),
            'nextDate' => $currentDate->copy()->addDay()->toDateString(),
            'totalItems' => $totalItems,
            'completedItems' => $completedItems,
            'macros' => $macros,
            'waterGlasses' => $waterLog->glasses,
            'weight' => $weightLog ? $weightLog->weight : null,
            'prayerLog' => $prayerLog,
            'exerciseLogs' => $exerciseLogs,
            'dailyMetric' => $dailyMetric,
            'savedActivities' => $savedActivities, // PASSED TO VIEW HERE
            'savedFoods' => $savedFoods,
            'mealLogs' => $mealLogs,
            'mealSlots' => MealLog::slotMeta(),
            'defaultMealSlot' => $defaultMealSlot,
            'goal' => $goal,
            'goalProgress' => $goalProgress,
            'exerciseMinutesToday' => $exerciseMinutesToday,
        ]);
    }

    public function toggleLog(Request $request)
    {
        $request->validate([
            'item_id' => 'required|exists:items,id',
            'date' => 'required|date|before_or_equal:today', // Prevent future dates
            'quantity' => 'nullable|integer|min:1'
        ]);

        $quantityToConsume = $request->input('quantity', 1);

        try {
            $result = DB::transaction(function () use ($request, $quantityToConsume) {
                // Pessimistic row lock prevents concurrent double-consumption into negative stock.
                $item = Item::where('id', $request->item_id)
                    ->where('user_id', Auth::id())
                    ->lockForUpdate()
                    ->first();

                if (! $item) {
                    return [
                        'ok' => false,
                        'message' => 'Item not found or unauthorized.',
                    ];
                }

                $log = ConsumptionLog::where('item_id', $item->id)
                    ->where('user_id', Auth::id())
                    ->where('consumed_date', $request->date)
                    ->first();

                if ($log) {
                    $restoredQuantity = $log->quantity;
                    $log->delete();
                    $item->increment('stock', $restoredQuantity);
                    $item->refresh();

                    return ['ok' => true, 'status' => 'unchecked', 'stock' => $item->stock];
                }

                if ($item->stock < $quantityToConsume) {
                    return [
                        'ok' => false,
                        'message' => "Not enough stock! You only have {$item->stock} left.",
                    ];
                }

                ConsumptionLog::create([
                    'user_id' => Auth::id(),
                    'item_id' => $item->id,
                    'consumed_date' => $request->date,
                    'quantity' => $quantityToConsume,
                ]);

                $item->decrement('stock', $quantityToConsume);
                $item->refresh();

                return ['ok' => true, 'status' => 'checked', 'stock' => $item->stock];
            }, 3);

            if (! $result['ok']) {
                return response()->json(['success' => false, 'message' => $result['message']]);
            }

            $activeItemIds = Auth::user()->items()->where('is_active', true)->pluck('id');
            $currentDateLogs = ConsumptionLog::where('user_id', Auth::id())
                ->whereIn('item_id', $activeItemIds)
                ->where('consumed_date', $request->date)
                ->count();

            return response()->json([
                'success' => true,
                'status' => $result['status'],
                'current_stock' => $result['stock'],
                'completed_count' => $currentDateLogs,
                'total_count' => $activeItemIds->count(),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Failed to toggle consumption log', [
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not update consumption log. Please try again.',
            ], 500);
        }
    }

    // --- AJAX Toggle Water ---
    public function toggleWater(Request $request)
    {
        $request->validate([
            'date' => 'required|date|before_or_equal:today', // Prevent future dates
            'action' => 'required|in:add,remove'
        ]);

        $waterLog = WaterLog::firstOrCreate(
            ['user_id' => Auth::id(), 'date' => $request->date],
            ['glasses' => 0]
        );

        // Cap at the user's water goal (defaults to 8 glasses).
        $maxGlasses = optional(Auth::user()->goal)->water_goal_glasses ?: 8;

        if ($request->action === 'add' && $waterLog->glasses < $maxGlasses) {
            $waterLog->increment('glasses');
        } elseif ($request->action === 'remove' && $waterLog->glasses > 0) {
            $waterLog->decrement('glasses');
        }

        return response()->json(['success' => true, 'glasses' => $waterLog->glasses]);
    }

    // --- Log Weight ---
    public function logWeight(Request $request)
    {
        $request->validate([
            'date' => 'required|date|before_or_equal:today', // Prevent future dates
            'weight' => 'required|numeric|min:10|max:500'
        ]);

        WeightLog::updateOrCreate(
            ['user_id' => Auth::id(), 'date' => $request->date],
            ['weight' => $request->weight]
        );

        return back()->with('success', 'Weight logged successfully!');
    }

    // --- NEW: Toggle Prayers ---
    public function togglePrayer(Request $request)
    {
        $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'prayer' => 'required|in:fajr,dhuhr,asr,maghrib,isha,tahajjud',
            'status' => 'required|boolean'
        ]);

        $prayerLog = PrayerLog::firstOrCreate(
            ['user_id' => Auth::id(), 'date' => $request->date]
        );

        $prayerLog->update([
            $request->prayer => $request->status
        ]);

        return response()->json(['success' => true]);
    }

    // --- NEW: Log Exercise (auto-estimates calories burned) ---
    public function logExercise(Request $request, \App\Services\CalorieEstimator $estimator)
    {
        $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'exercise_name' => 'required|string|max:255',
            'duration_minutes' => 'required|integer|min:1|max:600',
            'calories_burned' => 'nullable|integer|min:0|max:10000',
        ]);

        $calories = $request->filled('calories_burned')
            ? (int) $request->calories_burned
            : null;

        // No manual figure? Estimate it from the activity, the user's latest
        // weight, and (if this matches a saved activity) its configured MET.
        if ($calories === null) {
            $met = Auth::user()->activities()
                ->where('name', $request->exercise_name)
                ->value('met');

            $calories = $estimator->estimate(
                $request->exercise_name,
                (int) $request->duration_minutes,
                Auth::user()->latestWeight(),
                $met ? (float) $met : null
            );
        }

        ExerciseLog::create([
            'user_id' => Auth::id(),
            'date' => $request->date,
            'exercise_name' => $request->exercise_name,
            'duration_minutes' => $request->duration_minutes,
            'calories_burned' => $calories,
        ]);

        return back()->with('success', 'Exercise logged successfully!');
    }

    public function deleteExercise($id)
    {
        $exercise = ExerciseLog::where('id', $id)->where('user_id', Auth::id())->firstOrFail();
        $exercise->delete();
        return back()->with('success', 'Exercise removed.');
    }

    // --- NEW: Update Daily Metrics (Fasting, Sleep, Mood, Journal) ---
    public function updateMetrics(Request $request)
    {
        $request->validate([
            'date' => 'required|date|before_or_equal:today',
            'is_fasting' => 'nullable|boolean',
            'sleep_hours' => 'nullable|numeric|min:0|max:24',
            'bed_time' => 'nullable|date_format:H:i',
            'wake_time' => 'nullable|date_format:H:i',
            'sleep_quality' => 'nullable|in:Poor,Fair,Good,Excellent',
            'mood' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000'
        ]);

        $metric = DailyMetric::firstOrCreate(
            ['user_id' => Auth::id(), 'date' => $request->date]
        );

        $data = $request->only(['is_fasting', 'sleep_hours', 'bed_time', 'wake_time', 'sleep_quality', 'mood', 'notes']);

        // If both bed and wake times are given but no explicit hours, derive
        // sleep_hours (handling the overnight wrap, e.g. 23:00 -> 07:00).
        if (!$request->filled('sleep_hours') && $request->filled('bed_time') && $request->filled('wake_time')) {
            $bed = Carbon::createFromFormat('H:i', $request->bed_time);
            $wake = Carbon::createFromFormat('H:i', $request->wake_time);
            if ($wake->lessThanOrEqualTo($bed)) {
                $wake->addDay();
            }
            $data['sleep_hours'] = round($bed->floatDiffInHours($wake), 1);
        }

        // Update only the fields provided in the request
        $metric->update($data);

        // Return JSON for fetch/XHR callers (they send Accept: application/json).
        if ($request->expectsJson()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Daily metrics updated!');
    }

    /**
     * Log a saved preset food or a quick one-off food into one of the 5 daily meal slots.
     */
    public function logMeal(Request $request)
    {
        $user = Auth::user();
        $userTimezone = $user->timezone ?: config('app.timezone');
        $localToday = Carbon::today($userTimezone)->toDateString();

        $validated = $request->validate([
            'date'            => ['required', 'date_format:Y-m-d', 'before_or_equal:' . $localToday],
            'meal_slot'       => ['required', 'string', Rule::in(MealLog::SLOTS)],
            'user_food_id'    => ['nullable', 'integer', 'min:1'],
            'food_name'       => ['required_without:user_food_id', 'nullable', 'string', 'max:255'],
            'portion'         => ['nullable', 'string', 'max:100'],
            'quantity'        => ['nullable', 'numeric', 'min:0.1', 'max:50'],
            'calories'        => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'protein'         => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'carbs'           => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'fats'            => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'notes'           => ['nullable', 'string', 'max:255'],
            'save_to_presets' => ['nullable', 'boolean'],
        ]);

        $quantity = isset($validated['quantity']) ? (float) $validated['quantity'] : 1.0;
        $savedPreset = null;

        if (!empty($validated['user_food_id'])) {
            $food = UserFood::where('id', $validated['user_food_id'])
                ->where('user_id', $user->id)
                ->firstOrFail();

            $payload = [
                'user_id'      => $user->id,
                'user_food_id' => $food->id,
                'date'         => $validated['date'],
                'meal_slot'    => $validated['meal_slot'],
                'food_name'    => $food->name,
                'portion'      => $request->filled('portion') ? $validated['portion'] : $food->default_portion,
                'quantity'     => $quantity,
                'calories'     => $this->scaleMacro($food->calories, $quantity),
                'protein'      => $this->scaleMacro($food->protein, $quantity),
                'carbs'        => $this->scaleMacro($food->carbs, $quantity),
                'fats'         => $this->scaleMacro($food->fats, $quantity),
                'notes'        => $validated['notes'] ?? null,
            ];
        } else {
            $foodName = trim((string) ($validated['food_name'] ?? ''));
            if ($foodName === '') {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Food name is required.'], 422);
                }
                return back()->withErrors(['food_name' => 'Food name is required.'])->withInput();
            }

            $payload = [
                'user_id'      => $user->id,
                'user_food_id' => null,
                'date'         => $validated['date'],
                'meal_slot'    => $validated['meal_slot'],
                'food_name'    => $foodName,
                'portion'      => $request->filled('portion') ? trim((string) $validated['portion']) : null,
                'quantity'     => $quantity,
                'calories'     => $this->scaleMacro($validated['calories'] ?? null, $quantity),
                'protein'      => $this->scaleMacro($validated['protein'] ?? null, $quantity),
                'carbs'        => $this->scaleMacro($validated['carbs'] ?? null, $quantity),
                'fats'         => $this->scaleMacro($validated['fats'] ?? null, $quantity),
                'notes'        => $validated['notes'] ?? null,
            ];

            if ($request->boolean('save_to_presets')) {
                $savedPreset = $user->foods()->firstOrCreate(
                    ['name' => $foodName],
                    [
                        'icon'            => '🍽️',
                        'default_slot'    => $validated['meal_slot'],
                        'default_portion' => $payload['portion'],
                        'calories'        => $validated['calories'] ?? null,
                        'protein'         => $validated['protein'] ?? null,
                        'carbs'           => $validated['carbs'] ?? null,
                        'fats'            => $validated['fats'] ?? null,
                        'is_active'       => true,
                    ]
                );
                if (!$savedPreset->is_active) {
                    $savedPreset->update(['is_active' => true]);
                }
                $payload['user_food_id'] = $savedPreset->id;
            }
        }

        $mealLog = MealLog::create($payload);
        $macros = $this->computeDailyMacrosForDate($user, $validated['date']);
        $goalProgress = $this->buildMacroGoalProgress($user->goal, $macros);

        if ($request->expectsJson()) {
            return response()->json([
                'success'      => true,
                'log'          => $mealLog,
                'macros'       => $macros,
                'goalProgress' => $goalProgress,
                'saved_food'   => $savedPreset,
            ]);
        }

        return back()->with('success', 'Meal logged successfully!');
    }

    public function deleteMeal(Request $request, $id)
    {
        $user = Auth::user();
        $mealLog = MealLog::where('id', $id)->where('user_id', $user->id)->firstOrFail();
        $date = $mealLog->date->toDateString();
        $mealLog->delete();

        if ($request->expectsJson()) {
            $macros = $this->computeDailyMacrosForDate($user, $date);
            return response()->json([
                'success'      => true,
                'macros'       => $macros,
                'goalProgress' => $this->buildMacroGoalProgress($user->goal, $macros),
            ]);
        }

        return back()->with('success', 'Meal entry removed.');
    }

    private function buildMacroGoalProgress($goal, array $macros): array
    {
        return [
            'calories' => ($goal && $goal->daily_calorie_target)
                ? ['value' => $macros['calories'], 'target' => $goal->daily_calorie_target]
                : null,
            'protein' => ($goal && $goal->daily_protein_target)
                ? ['value' => $macros['protein'], 'target' => $goal->daily_protein_target]
                : null,
        ];
    }

    private function scaleMacro(float|int|string|null $value, float $quantity): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        return round((float) $value * $quantity, 2);
    }

    private function computeDailyMacrosForDate($user, string $dateString): array
    {
        $items = $user->items()->where('is_active', true)->get();
        $logQuantities = ConsumptionLog::where('user_id', $user->id)
            ->where('consumed_date', $dateString)
            ->pluck('quantity', 'item_id');
        $mealLogs = MealLog::where('user_id', $user->id)
            ->where('date', $dateString)
            ->get();

        return $this->computeDailyMacros($items, $logQuantities, $mealLogs);
    }

    private function computeDailyMacros($items, $logQuantities, $mealLogs): array
    {
        $macros = ['calories' => 0.0, 'protein' => 0.0, 'carbs' => 0.0, 'fats' => 0.0];

        foreach ($items as $item) {
            $qty = $logQuantities->get($item->id);
            if ($qty !== null) {
                $macros['calories'] += (float) $item->calories * $qty;
                $macros['protein']  += (float) $item->protein * $qty;
                $macros['carbs']    += (float) $item->carbs * $qty;
                $macros['fats']     += (float) $item->fats * $qty;
            }
        }

        foreach ($mealLogs as $meal) {
            $macros['calories'] += (float) ($meal->calories ?? 0);
            $macros['protein']  += (float) ($meal->protein ?? 0);
            $macros['carbs']    += (float) ($meal->carbs ?? 0);
            $macros['fats']     += (float) ($meal->fats ?? 0);
        }

        return $macros;
    }
}