<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DefaultFoodSeeder extends Seeder
{
    /**
     * Everyday Bangladeshi regular foods & snacks for quick 1-tap meal logging.
     * Macros are approximate per default portion and can be customized per user.
     */
    public static function getDefaultFoods(): array
    {
        return [
            [
                'icon' => '🍚', 'name' => 'ভাত', 'default_slot' => 'lunch',
                'default_portion' => '১ প্লেট', 'calories' => 260, 'protein' => 5.0, 'carbs' => 56.0, 'fats' => 0.5, 'is_active' => true,
            ],
            [
                'icon' => '🫓', 'name' => 'রুটি', 'default_slot' => 'breakfast',
                'default_portion' => '২ পিস', 'calories' => 210, 'protein' => 6.0, 'carbs' => 42.0, 'fats' => 1.5, 'is_active' => true,
            ],
            [
                'icon' => '🥞', 'name' => 'পরোটা', 'default_slot' => 'breakfast',
                'default_portion' => '১ পিস', 'calories' => 220, 'protein' => 4.5, 'carbs' => 30.0, 'fats' => 9.0, 'is_active' => true,
            ],
            [
                'icon' => '🍳', 'name' => 'ডিম ভাজা / অমলেট', 'default_slot' => 'breakfast',
                'default_portion' => '১ পিস', 'calories' => 110, 'protein' => 7.0, 'carbs' => 1.0, 'fats' => 8.0, 'is_active' => true,
            ],
            [
                'icon' => '🥔', 'name' => 'আলু ভর্তা', 'default_slot' => 'breakfast',
                'default_portion' => '১ সার্ভিং', 'calories' => 115, 'protein' => 2.0, 'carbs' => 20.0, 'fats' => 3.0, 'is_active' => true,
            ],
            [
                'icon' => '🍲', 'name' => 'খিচুড়ি', 'default_slot' => 'lunch',
                'default_portion' => '১ বাটি', 'calories' => 320, 'protein' => 10.0, 'carbs' => 52.0, 'fats' => 7.0, 'is_active' => true,
            ],
            [
                'icon' => '🍛', 'name' => 'ডাল', 'default_slot' => 'lunch',
                'default_portion' => '১ বাটি', 'calories' => 120, 'protein' => 7.0, 'carbs' => 18.0, 'fats' => 2.0, 'is_active' => true,
            ],
            [
                'icon' => '🍗', 'name' => 'মুরগির মাংস', 'default_slot' => 'lunch',
                'default_portion' => '১ বাটি / ২ পিস', 'calories' => 240, 'protein' => 26.0, 'carbs' => 4.0, 'fats' => 13.0, 'is_active' => true,
            ],
            [
                'icon' => '🥩', 'name' => 'গরুর মাংস', 'default_slot' => 'dinner',
                'default_portion' => '১ বাটি / ২ পিস', 'calories' => 290, 'protein' => 25.0, 'carbs' => 3.0, 'fats' => 19.0, 'is_active' => true,
            ],
            [
                'icon' => '🐟', 'name' => 'মাছ', 'default_slot' => 'lunch',
                'default_portion' => '১ পিস', 'calories' => 190, 'protein' => 22.0, 'carbs' => 2.0, 'fats' => 10.0, 'is_active' => true,
            ],
            [
                'icon' => '🥗', 'name' => 'সবজি / ভাজি', 'default_slot' => 'lunch',
                'default_portion' => '১ বাটি', 'calories' => 110, 'protein' => 3.0, 'carbs' => 14.0, 'fats' => 5.0, 'is_active' => true,
            ],
            [
                'icon' => '☕', 'name' => 'দুধ চা / রঙ চা', 'default_slot' => 'evening_snack',
                'default_portion' => '১ কাপ', 'calories' => 70, 'protein' => 2.0, 'carbs' => 10.0, 'fats' => 2.0, 'is_active' => true,
            ],
            [
                'icon' => '🍪', 'name' => 'বিস্কুট', 'default_slot' => 'mid_morning',
                'default_portion' => '২–৩ পিস', 'calories' => 90, 'protein' => 1.5, 'carbs' => 14.0, 'fats' => 3.5, 'is_active' => true,
            ],
            [
                'icon' => '🥣', 'name' => 'মুড়ি / চিড়া', 'default_slot' => 'evening_snack',
                'default_portion' => '১ বাটি', 'calories' => 130, 'protein' => 3.0, 'carbs' => 28.0, 'fats' => 0.5, 'is_active' => true,
            ],
            [
                'icon' => '🍌', 'name' => 'ফলমূল (মৌসুমি)', 'default_slot' => 'mid_morning',
                'default_portion' => '১ সার্ভিং', 'calories' => 90, 'protein' => 1.0, 'carbs' => 22.0, 'fats' => 0.3, 'is_active' => true,
            ],
            [
                'icon' => '🥟', 'name' => 'সিঙ্গারা / নাস্তা', 'default_slot' => 'evening_snack',
                'default_portion' => '১ পিস', 'calories' => 180, 'protein' => 3.0, 'carbs' => 22.0, 'fats' => 9.0, 'is_active' => true,
            ],
            [
                'icon' => '🥛', 'name' => 'দুধ', 'default_slot' => 'dinner',
                'default_portion' => '১ গ্লাস', 'calories' => 150, 'protein' => 8.0, 'carbs' => 12.0, 'fats' => 8.0, 'is_active' => true,
            ],
        ];
    }

    public function run(): void
    {
        // Handled dynamically during registration, installation, and backfill migration.
    }
}
