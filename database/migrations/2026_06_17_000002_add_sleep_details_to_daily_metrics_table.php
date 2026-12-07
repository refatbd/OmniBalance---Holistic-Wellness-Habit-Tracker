<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_metrics', function (Blueprint $table) {
            $table->time('bed_time')->nullable()->after('sleep_hours');   // e.g. 23:00
            $table->time('wake_time')->nullable()->after('bed_time');     // e.g. 07:00
            $table->string('sleep_quality')->nullable()->after('wake_time'); // Poor/Fair/Good/Excellent
        });
    }

    public function down(): void
    {
        Schema::table('daily_metrics', function (Blueprint $table) {
            $table->dropColumn(['bed_time', 'wake_time', 'sleep_quality']);
        });
    }
};
