<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserGoal extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'target_weight',
        'daily_calorie_target',
        'daily_protein_target',
        'water_goal_glasses',
        'weekly_exercise_minutes',
        'daily_prayer_goal',
        'sleep_goal_hours',
    ];

    protected $casts = [
        'target_weight'   => 'decimal:2',
        'sleep_goal_hours' => 'decimal:1',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
