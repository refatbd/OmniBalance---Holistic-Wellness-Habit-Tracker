<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_activities', function (Blueprint $table) {
            // How many times per week the user aims to do this habit (null = no schedule)
            $table->integer('target_per_week')->nullable()->after('default_duration');
            // MET value used to estimate calories burned (null = look up by name)
            $table->decimal('met', 4, 1)->nullable()->after('target_per_week');
        });
    }

    public function down(): void
    {
        Schema::table('user_activities', function (Blueprint $table) {
            $table->dropColumn(['target_per_week', 'met']);
        });
    }
};
