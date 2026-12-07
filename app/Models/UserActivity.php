<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserActivity extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'name', 'default_duration', 'target_per_week', 'met', 'icon'
    ];

    protected $casts = [
        'met' => 'decimal:1',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}