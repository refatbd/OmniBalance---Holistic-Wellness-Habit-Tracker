<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            // Local time at which to remind the user to take this item (null = no reminder)
            $table->time('reminder_time')->nullable()->after('low_stock_threshold');
            // Tracks the last time a "take your X" reminder was sent (rate-limiting)
            $table->timestamp('last_reminder_at')->nullable()->after('reminder_time');
        });
    }

    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['reminder_time', 'last_reminder_at']);
        });
    }
};
