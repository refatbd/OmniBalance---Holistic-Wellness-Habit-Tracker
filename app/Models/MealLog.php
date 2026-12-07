<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MealLog extends Model
{
    use HasFactory;

    public const SLOTS = [
        'breakfast',
        'mid_morning',
        'lunch',
        'evening_snack',
        'dinner',
    ];

    protected $fillable = [
        'user_id',
        'user_food_id',
        'date',
        'meal_slot',
        'food_name',
        'portion',
        'quantity',
        'calories',
        'protein',
        'carbs',
        'fats',
        'notes',
    ];

    protected $casts = [
        'date'     => 'date:Y-m-d',
        'quantity' => 'float',
        'calories' => 'float',
        'protein'  => 'float',
        'carbs'    => 'float',
        'fats'     => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function food()
    {
        return $this->belongsTo(UserFood::class, 'user_food_id');
    }

    /**
     * Localized slot metadata (icon + translation key) in chronological order.
     *
     * @return array<string, array{icon: string, label_key: string, default_label: string}>
     */
    public static function slotMeta(): array
    {
        return [
            'breakfast'     => ['icon' => '🌅', 'label_key' => 'messages.slot_breakfast', 'default_label' => 'Breakfast'],
            'mid_morning'   => ['icon' => '🕚', 'label_key' => 'messages.slot_mid_morning', 'default_label' => '11–12 Snack'],
            'lunch'         => ['icon' => '☀️', 'label_key' => 'messages.slot_lunch', 'default_label' => 'Lunch'],
            'evening_snack' => ['icon' => '🌇', 'label_key' => 'messages.slot_evening_snack', 'default_label' => 'Evening Snack'],
            'dinner'        => ['icon' => '🌙', 'label_key' => 'messages.slot_dinner', 'default_label' => 'Dinner'],
        ];
    }

    /**
     * Pick a sensible default active slot based on the user's local hour (0-23).
     */
    public static function defaultSlotForHour(int $hour, int $minute = 0): string
    {
        $totalMinutes = ($hour * 60) + $minute;

        if ($totalMinutes < (10 * 60 + 30)) {
            return 'breakfast';
        }
        if ($totalMinutes < (12 * 60 + 45)) {
            return 'mid_morning';
        }
        if ($totalMinutes < (16 * 60 + 30)) {
            return 'lunch';
        }
        if ($totalMinutes < (19 * 60 + 30)) {
            return 'evening_snack';
        }

        return 'dinner';
    }
}
