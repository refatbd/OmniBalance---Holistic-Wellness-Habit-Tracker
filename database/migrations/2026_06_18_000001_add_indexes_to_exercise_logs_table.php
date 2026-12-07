<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exercise_logs', function (Blueprint $table) {
            // L4 fix: composite index for the common dashboard query pattern
            // WHERE user_id = ? AND date = ?
            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('exercise_logs', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'date']);
        });
    }
};
