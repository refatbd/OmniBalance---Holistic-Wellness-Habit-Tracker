<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'oneid_sub')) {
                $table->string('oneid_sub')->nullable()->unique()->after('id');
            }
            if (!Schema::hasColumn('users', 'phone_country_code')) {
                $table->string('phone_country_code', 10)->default('+880')->after('email');
            }
            if (!Schema::hasColumn('users', 'phone')) {
                $table->string('phone', 30)->nullable()->after('phone_country_code');
            }
            if (!Schema::hasColumn('users', 'country')) {
                $table->string('country', 5)->default('BD')->after('phone');
            }
            $table->string('password')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $dropCols = array_values(array_filter([
                Schema::hasColumn('users', 'oneid_sub') ? 'oneid_sub' : null,
                Schema::hasColumn('users', 'phone_country_code') ? 'phone_country_code' : null,
                Schema::hasColumn('users', 'phone') ? 'phone' : null,
                Schema::hasColumn('users', 'country') ? 'country' : null,
            ]));
            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
            $table->string('password')->nullable(false)->change();
        });
    }
};
