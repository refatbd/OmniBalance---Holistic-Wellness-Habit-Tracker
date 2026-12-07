<?php

use Database\Seeders\DefaultFoodSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_foods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('name');
            $table->string('icon', 16)->nullable();
            $table->string('default_slot', 32)->nullable();
            $table->string('default_portion', 100)->nullable();
            $table->decimal('calories', 8, 2)->nullable();
            $table->decimal('protein', 8, 2)->nullable();
            $table->decimal('carbs', 8, 2)->nullable();
            $table->decimal('fats', 8, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'is_active']);
        });

        // Backfill existing users who have no saved foods yet so upgraded
        // installations immediately get everyday Bangladeshi preset foods.
        if (Schema::hasTable('users')) {
            $now = now();
            $defaults = DefaultFoodSeeder::getDefaultFoods();
            $userIds = DB::table('users')->pluck('id');

            foreach ($userIds as $userId) {
                $exists = DB::table('user_foods')->where('user_id', $userId)->exists();
                if ($exists) {
                    continue;
                }

                $rows = array_map(fn (array $food) => array_merge($food, [
                    'user_id'    => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]), $defaults);

                DB::table('user_foods')->insert($rows);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_foods');
    }
};
