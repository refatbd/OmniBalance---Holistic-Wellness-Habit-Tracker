<?php

namespace App\Http\Controllers;

use App\Models\MealLog;
use App\Models\UserFood;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class FoodController extends Controller
{
    public function index()
    {
        $foods = Auth::user()->foods()->orderByDesc('is_active')->orderBy('name')->get();
        $mealSlots = MealLog::slotMeta();

        return view('foods.index', compact('foods', 'mealSlots'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateFood($request);
        $validated['is_active'] = true;

        Auth::user()->foods()->create($validated);

        return redirect()->route('foods.index')->with('success', __('messages.food_added') ?: 'Saved food added successfully!');
    }

    public function update(Request $request, $id)
    {
        $food = UserFood::where('id', $id)->where('user_id', Auth::id())->firstOrFail();
        $validated = $this->validateFood($request);

        $food->update($validated);

        return redirect()->route('foods.index')->with('success', __('messages.food_updated') ?: 'Saved food updated successfully!');
    }

    public function toggleActive($id)
    {
        $food = UserFood::where('id', $id)->where('user_id', Auth::id())->firstOrFail();
        $food->is_active = !$food->is_active;
        $food->save();

        return redirect()->route('foods.index')->with('success', $food->is_active ? 'Food enabled.' : 'Food disabled.');
    }

    public function destroy($id)
    {
        $food = UserFood::where('id', $id)->where('user_id', Auth::id())->firstOrFail();
        $food->delete();

        return redirect()->route('foods.index')->with('success', __('messages.food_removed') ?: 'Saved food removed successfully!');
    }

    private function validateFood(Request $request): array
    {
        return $request->validate([
            'icon'            => ['nullable', 'string', 'max:16'],
            'name'            => ['required', 'string', 'max:255'],
            'default_slot'    => ['nullable', 'string', Rule::in(MealLog::SLOTS)],
            'default_portion' => ['nullable', 'string', 'max:100'],
            'calories'        => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'protein'         => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'carbs'           => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'fats'            => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);
    }
}
