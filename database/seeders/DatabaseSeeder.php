<?php

namespace Database\Seeders;

use App\Models\DailyNutrition;
use App\Models\Food;
use App\Models\FoodLog;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed data master NutriHemat untuk pengujian Postman & GitHub Wiki.
     */
    public function run(): void
    {
        // 1. Akun Anggota Kelompok (Ade sebagai Admin agar langsung bisa uji semua endpoint termasuk POST /foods)
        $ade = User::updateOrCreate(
            ['email' => 'ade.suliwardana@palcomtech.ac.id'],
            [
                'name' => 'Muhammad Ade Suliwardana',
                'password' => Hash::make('Rahasia123!'),
                'role' => 'admin',
                'weight_kg' => 65.0,
                'height_cm' => 170.0,
                'age' => 21,
                'gender' => 'male',
                'activity_level' => 'moderate',
                'daily_calorie_target' => 2500,
                'daily_protein_target' => 65,
            ]
        );

        User::updateOrCreate(
            ['email' => 'natasya.syawalna@palcomtech.ac.id'],
            [
                'name' => 'Natasya Syawalna',
                'password' => Hash::make('Rahasia123!'),
                'role' => 'user',
                'weight_kg' => 52.0,
                'height_cm' => 160.0,
                'age' => 20,
                'gender' => 'female',
                'activity_level' => 'light',
                'daily_calorie_target' => 1730,
                'daily_protein_target' => 52,
            ]
        );

        User::updateOrCreate(
            ['email' => 'sultan.jamaluddin@palcomtech.ac.id'],
            [
                'name' => 'Sultan Jamaluddin',
                'password' => Hash::make('Rahasia123!'),
                'role' => 'user',
                'weight_kg' => 68.0,
                'height_cm' => 172.0,
                'age' => 21,
                'gender' => 'male',
                'activity_level' => 'moderate',
                'daily_calorie_target' => 2565,
                'daily_protein_target' => 68,
            ]
        );

        // 2. Master Data Makanan Ekonomis / Warteg (ID disesuaikan dengan contoh di dokumen rancangan)
        $foods = [
            [
                'id' => 1,
                'food_name' => 'Nasi Putih Hangat',
                'serving_unit' => 'piring',
                'calorie_kcal' => 204.0,
                'protein_g' => 4.0,
                'carbs_g' => 44.5,
                'fat_g' => 0.4,
                'fiber_g' => 0.6,
                'estimated_price_idr' => 4000,
                'category' => 'makanan_pokok',
            ],
            [
                'id' => 2,
                'food_name' => 'Mie Instan Goreng',
                'serving_unit' => 'bungkus',
                'calorie_kcal' => 380.0,
                'protein_g' => 8.0,
                'carbs_g' => 54.0,
                'fat_g' => 14.0,
                'fiber_g' => 2.0,
                'estimated_price_idr' => 3500,
                'category' => 'makanan_pokok',
            ],
            [
                'id' => 3,
                'food_name' => 'Tumis Kangkung Warteg',
                'serving_unit' => 'porsi',
                'calorie_kcal' => 95.0,
                'protein_g' => 3.0,
                'carbs_g' => 8.5,
                'fat_g' => 5.5,
                'fiber_g' => 3.2,
                'estimated_price_idr' => 3000,
                'category' => 'sayuran',
            ],
            [
                'id' => 4,
                'food_name' => 'Sayur Sop Bening',
                'serving_unit' => 'mangkok',
                'calorie_kcal' => 75.0,
                'protein_g' => 2.5,
                'carbs_g' => 10.0,
                'fat_g' => 2.0,
                'fiber_g' => 2.8,
                'estimated_price_idr' => 3000,
                'category' => 'sayuran',
            ],
            [
                'id' => 5,
                'food_name' => 'Telur Rebus Matang',
                'serving_unit' => 'butir',
                'calorie_kcal' => 78.0,
                'protein_g' => 6.5,
                'carbs_g' => 0.6,
                'fat_g' => 5.3,
                'fiber_g' => 0.0,
                'estimated_price_idr' => 2500,
                'category' => 'lauk_protein',
            ],
            [
                'id' => 6,
                'food_name' => 'Telur Dadar Warteg',
                'serving_unit' => 'potong',
                'calorie_kcal' => 154.0,
                'protein_g' => 9.2,
                'carbs_g' => 1.5,
                'fat_g' => 12.0,
                'fiber_g' => 0.0,
                'estimated_price_idr' => 4000,
                'category' => 'lauk_protein',
            ],
            [
                'id' => 7,
                'food_name' => 'Tempe Orek Kering',
                'serving_unit' => 'porsi',
                'calorie_kcal' => 175.0,
                'protein_g' => 10.5,
                'carbs_g' => 14.0,
                'fat_g' => 8.5,
                'fiber_g' => 3.5,
                'estimated_price_idr' => 3000,
                'category' => 'lauk_protein',
            ],
            [
                'id' => 8,
                'food_name' => 'Tahu Bacem / Goreng',
                'serving_unit' => 'potong',
                'calorie_kcal' => 80.0,
                'protein_g' => 5.0,
                'carbs_g' => 4.5,
                'fat_g' => 4.8,
                'fiber_g' => 0.8,
                'estimated_price_idr' => 1000,
                'category' => 'lauk_protein',
            ],
            [
                'id' => 9,
                'food_name' => 'Ikan Lele Goreng',
                'serving_unit' => 'ekor',
                'calorie_kcal' => 210.0,
                'protein_g' => 18.0,
                'carbs_g' => 3.0,
                'fat_g' => 13.5,
                'fiber_g' => 0.0,
                'estimated_price_idr' => 7000,
                'category' => 'lauk_protein',
            ],
            [
                'id' => 10,
                'food_name' => 'Ayam Goreng Kampung Kecil',
                'serving_unit' => 'potong',
                'calorie_kcal' => 245.0,
                'protein_g' => 21.0,
                'carbs_g' => 4.0,
                'fat_g' => 15.0,
                'fiber_g' => 0.0,
                'estimated_price_idr' => 8000,
                'category' => 'lauk_protein',
            ],
            [
                'id' => 11,
                'food_name' => 'Pisang Ambon Lokal',
                'serving_unit' => 'buah',
                'calorie_kcal' => 105.0,
                'protein_g' => 1.3,
                'carbs_g' => 27.0,
                'fat_g' => 0.4,
                'fiber_g' => 3.1,
                'estimated_price_idr' => 2000,
                'category' => 'camilan',
            ],
            [
                'id' => 12,
                'food_name' => 'Tempe Goreng Tepung',
                'serving_unit' => 'potong',
                'calorie_kcal' => 120.0,
                'protein_g' => 7.0,
                'carbs_g' => 9.0,
                'fat_g' => 6.5,
                'fiber_g' => 1.8,
                'estimated_price_idr' => 1500,
                'category' => 'lauk_protein',
            ],
        ];

        foreach ($foods as $item) {
            Food::updateOrCreate(['id' => $item['id']], $item);
        }

        // 3. Contoh Riwayat Konsumsi Harian pada 2026-11-02 (Total protein = 28.5g untuk demo ML Recommend)
        if (! FoodLog::where('user_id', $ade->id)->whereDate('log_date', '2026-11-02')->exists()) {
            $sampleLogs = [
                ['food_id' => 1, 'serving_count' => 2.0, 'meal_type' => 'sarapan', 'log_date' => '2026-11-02'],
                ['food_id' => 2, 'serving_count' => 1.0, 'meal_type' => 'makan_siang', 'log_date' => '2026-11-02'],
                ['food_id' => 4, 'serving_count' => 1.0, 'meal_type' => 'makan_siang', 'log_date' => '2026-11-02'],
                ['food_id' => 8, 'serving_count' => 2.0, 'meal_type' => 'makan_malam', 'log_date' => '2026-11-02'],
            ];

            foreach ($sampleLogs as $log) {
                FoodLog::create(['user_id' => $ade->id, ...$log]);
            }

            DailyNutrition::updateOrCreate(
                ['user_id' => $ade->id, 'date' => '2026-11-02'],
                [
                    'total_calories' => 1023.0,
                    'total_protein' => 28.5,
                    'total_carbs' => 162.0,
                    'total_fat' => 26.4,
                    'calorie_status' => 'DEFISIT_KALORI',
                    'protein_status' => 'DEFISIT_PROTEIN_SEDANG',
                ]
            );
        }
    }
}
