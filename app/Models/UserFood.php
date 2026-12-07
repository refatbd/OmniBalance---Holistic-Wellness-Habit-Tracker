<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserFood extends Model
{
    use HasFactory;

    protected $table = 'user_foods';

    protected $fillable = [
        'user_id',
        'name',
        'icon',
        'default_slot',
        'default_portion',
        'calories',
        'protein',
        'carbs',
        'fats',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'calories'  => 'float',
        'protein'   => 'float',
        'carbs'     => 'float',
        'fats'      => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function mealLogs()
    {
        return $this->hasMany(MealLog::class);
    }
}
