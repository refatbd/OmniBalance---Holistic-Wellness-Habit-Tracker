<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_goals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            // Personal targets — all optional so the user can set only what they care about
            $table->decimal('target_weight', 6, 2)->nullable();      // kg
            $table->integer('daily_calorie_target')->nullable();      // kcal
            $table->integer('daily_protein_target')->nullable();      // grams
            $table->integer('water_goal_glasses')->default(8);
            $table->integer('weekly_exercise_minutes')->nullable();   // minutes/week
            $table->integer('daily_prayer_goal')->default(5);
            $table->decimal('sleep_goal_hours', 4, 1)->nullable();    // e.g. 8.0

            $table->timestamps();

            $table->unique('user_id'); // one goal-set per user
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_goals');
    }
};
