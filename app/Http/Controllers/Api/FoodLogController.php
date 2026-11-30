<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyNutrition;
use App\Models\Food;
use App\Models\FoodLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FoodLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ], [
            'date.date_format' => 'Format tanggal wajib YYYY-MM-DD (contoh: 2026-11-02).',
        ]);

        /** @var User $user */
        $user = $request->user();
        $date = $validated['date'] ?? now()->toDateString();

        $logs = FoodLog::with('food')
            ->where('user_id', $user->id)
            ->whereDate('log_date', $date)
            ->orderBy('id')
            ->get();

        $summary = self::syncDailyNutrition($user, $date);

        $items = $logs->map(function (FoodLog $log) {
            $food = $log->food;
            $servings = (float) $log->serving_count;

            return [
                'log_id' => $log->id,
                'food_id' => $log->food_id,
                'food_name' => $food?->food_name,
                'serving_count' => $servings,
                'unit' => $food?->serving_unit,
                'meal_type' => $log->meal_type,
                'log_date' => $log->log_date->format('Y-m-d'),
                'total_calories' => round(($food?->calorie_kcal ?? 0) * $servings, 1),
                'total_protein_g' => round(($food?->protein_g ?? 0) * $servings, 1),
                'total_estimated_cost' => (int) round(($food?->estimated_price_idr ?? 0) * $servings),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Riwayat konsumsi harian berhasil diambil',
            'data' => [
                'date' => $date,
                'daily_nutrition' => [
                    'total_calories' => (float) $summary->total_calories,
                    'target_calories' => (int) $user->daily_calorie_target,
                    'calorie_status' => $summary->calorie_status,
                    'total_protein_g' => (float) $summary->total_protein,
                    'target_protein_g' => (int) $user->daily_protein_target,
                    'protein_status' => $summary->protein_status,
                    'total_carbs_g' => (float) $summary->total_carbs,
                    'total_fat_g' => (float) $summary->total_fat,
                ],
                'logs' => $items,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'food_id' => ['required', 'integer', 'exists:foods,id'],
            'serving_count' => ['required', 'numeric', 'min:0.5', 'max:20'],
            'meal_type' => ['required', 'string', 'in:sarapan,makan_siang,makan_malam,camilan'],
            'log_date' => ['sometimes', 'date_format:Y-m-d'],
        ], [
            'food_id.required' => 'ID makanan (food_id) wajib diisi.',
            'food_id.exists' => 'Makanan tidak ditemukan di katalog master foods.',
            'serving_count.required' => 'Jumlah porsi (serving_count) wajib diisi.',
            'serving_count.min' => 'Jumlah porsi minimal 0.5.',
            'meal_type.required' => 'Waktu makan (meal_type) wajib diisi.',
            'meal_type.in' => 'Waktu makan harus salah satu dari: sarapan, makan_siang, makan_malam, camilan.',
            'log_date.date_format' => 'Format log_date wajib YYYY-MM-DD.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $date = $validated['log_date'] ?? now()->toDateString();

        /** @var Food $food */
        $food = Food::findOrFail($validated['food_id']);
        $servings = (float) $validated['serving_count'];

        $log = FoodLog::create([
            'user_id' => $user->id,
            'food_id' => $food->id,
            'serving_count' => $servings,
            'meal_type' => $validated['meal_type'],
            'log_date' => $date,
        ]);

        self::syncDailyNutrition($user, $date);

        return response()->json([
            'success' => true,
            'message' => 'Catatan konsumsi berhasil ditambahkan',
            'data' => [
                'log_id' => $log->id,
                'food_id' => $food->id,
                'food_name' => $food->food_name,
                'serving_count' => $servings,
                'unit' => $food->serving_unit,
                'meal_type' => $log->meal_type,
                'log_date' => $date,
                'total_calories' => round($food->calorie_kcal * $servings, 1),
                'total_protein_g' => round($food->protein_g * $servings, 1),
                'total_estimated_cost' => (int) round($food->estimated_price_idr * $servings),
            ],
        ], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $log = FoodLog::find($id);

        if (! $log) {
            return response()->json([
                'success' => false,
                'message' => "Catatan konsumsi dengan ID {$id} tidak ditemukan.",
            ], 404);
        }

        if ($log->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak berhak menghapus catatan konsumsi milik pengguna lain.',
            ], 403);
        }

        $date = $log->log_date->format('Y-m-d');
        $log->delete();

        self::syncDailyNutrition($user, $date);

        return response()->json([
            'success' => true,
            'message' => 'Catatan konsumsi berhasil dihapus',
            'data' => [
                'deleted_log_id' => $id,
                'log_date' => $date,
            ],
        ]);
    }

    public static function syncDailyNutrition(User $user, string $date): DailyNutrition
    {
        $logs = FoodLog::with('food')
            ->where('user_id', $user->id)
            ->whereDate('log_date', $date)
            ->get();

        $calories = 0.0;
        $protein = 0.0;
        $carbs = 0.0;
        $fat = 0.0;

        foreach ($logs as $log) {
            if (! $log->food) {
                continue;
            }
            $s = (float) $log->serving_count;
            $calories += $log->food->calorie_kcal * $s;
            $protein += $log->food->protein_g * $s;
            $carbs += $log->food->carbs_g * $s;
            $fat += $log->food->fat_g * $s;
        }

        $calorieTarget = max(1, (float) $user->daily_calorie_target);
        $proteinTarget = max(1, (float) $user->daily_protein_target);

        $calorieStatus = match (true) {
            $calories >= $calorieTarget * 0.9 && $calories <= $calorieTarget * 1.15 => 'SEIMBANG',
            $calories > $calorieTarget * 1.15 => 'SURPLUS_KALORI',
            default => 'DEFISIT_KALORI',
        };

        $proteinRatio = $protein / $proteinTarget;
        $proteinStatus = match (true) {
            $proteinRatio >= 1.0 => 'PROTEIN_TERPENUHI',
            $proteinRatio >= 0.75 => 'DEFISIT_PROTEIN_RINGAN',
            $proteinRatio >= 0.40 => 'DEFISIT_PROTEIN_SEDANG',
            default => 'DEFISIT_PROTEIN_BERAT',
        };

        return DailyNutrition::updateOrCreate(
            ['user_id' => $user->id, 'date' => $date],
            [
                'total_calories' => round($calories, 1),
                'total_protein' => round($protein, 1),
                'total_carbs' => round($carbs, 1),
                'total_fat' => round($fat, 1),
                'calorie_status' => $calorieStatus,
                'protein_status' => $proteinStatus,
            ]
        );
    }
}
