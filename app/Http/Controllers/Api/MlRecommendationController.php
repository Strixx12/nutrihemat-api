<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Food;
use App\Models\MlRecommendation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MlRecommendationController extends Controller
{
    public function recommend(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'max_budget_idr' => ['sometimes', 'integer', 'min:1000', 'max:100000'],
        ], [
            'date.date_format' => 'Format tanggal wajib YYYY-MM-DD (contoh: 2026-11-02).',
            'max_budget_idr.integer' => 'Batas anggaran harus berupa angka bulat.',
            'max_budget_idr.min' => 'Batas anggaran minimal Rp 1.000.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $date = $validated['date'] ?? now()->toDateString();
        $maxBudget = $validated['max_budget_idr'] ?? 10000;

        $summary = FoodLogController::syncDailyNutrition($user, $date);

        $currentProtein = round((float) $summary->total_protein, 1);
        $targetProtein = round((float) $user->daily_protein_target, 1);
        $deficitProtein = round(max(0.0, $targetProtein - $currentProtein), 1);
        $percentage = $targetProtein > 0 ? (int) floor(($currentProtein / $targetProtein) * 100) : 100;

        $statusGizi = $summary->protein_status;
        $suggestedItems = [];
        $totalAdditionalBudget = 0;

        if ($deficitProtein <= 0) {
            $reasoning = "Asupan protein harian Anda ({$currentProtein}g) telah memenuhi target fisik harian ({$targetProtein}g). Pertahankan pola makan seimbang dan cukup air putih.";
        } else {
            $reasoning = "Asupan protein harian baru mencapai {$percentage}% dari target fisik Anda. Diperlukan opsi protein murah.";

            // Pilih menu lauk protein paling hemat (rasio protein per rupiah tertinggi & ramah kantong)
            $candidates = Food::where('category', 'lauk_protein')
                ->where('estimated_price_idr', '<=', $maxBudget)
                ->get()
                ->sortByDesc(fn (Food $food) => $food->protein_g / max(1, $food->estimated_price_idr));

            // Prioritaskan kombinasi menu merakyat populer (Telur Rebus & Tahu/Tempe) yang variatif
            $preferred = Food::whereIn('id', [5, 8, 12, 7])->get()->keyBy('id');
            $orderedPool = collect();

            foreach ([5, 8, 12, 7] as $pid) {
                if ($preferred->has($pid) && $preferred[$pid]->estimated_price_idr <= $maxBudget) {
                    $orderedPool->push($preferred[$pid]);
                }
            }

            foreach ($candidates as $cand) {
                if (! $orderedPool->contains('id', $cand->id)) {
                    $orderedPool->push($cand);
                }
            }

            $remainingDeficit = $deficitProtein;

            foreach ($orderedPool as $food) {
                if (count($suggestedItems) >= 2 || $remainingDeficit <= 0) {
                    break;
                }

                $portionCount = ($food->estimated_price_idr <= 1500 && $remainingDeficit >= ($food->protein_g * 2)) ? 2 : 1;
                $itemCost = $food->estimated_price_idr * $portionCount;

                if (($totalAdditionalBudget + $itemCost) > $maxBudget) {
                    $portionCount = 1;
                    $itemCost = $food->estimated_price_idr;
                    if (($totalAdditionalBudget + $itemCost) > $maxBudget) {
                        continue;
                    }
                }

                $proteinAdd = round($food->protein_g * $portionCount, 1);

                $suggestedItems[] = [
                    'food_id' => $food->id,
                    'food_name' => $food->food_name,
                    'portion' => "{$portionCount} {$food->serving_unit}",
                    'protein_addition_g' => $proteinAdd,
                    'estimated_cost_idr' => $itemCost,
                ];

                $totalAdditionalBudget += $itemCost;
                $remainingDeficit -= $proteinAdd;
            }
        }

        MlRecommendation::create([
            'user_id' => $user->id,
            'date' => $date,
            'deficit_type' => $statusGizi,
            'recommended_food_ids' => array_column($suggestedItems, 'food_id'),
            'estimated_add_cost_idr' => $totalAdditionalBudget,
            'suggestion_text' => $reasoning,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Analisis Machine Learning berhasil diproses',
            'data' => [
                'date' => $date,
                'daily_summary' => [
                    'current_protein_g' => $currentProtein,
                    'target_protein_g' => $targetProtein,
                    'deficit_protein_g' => $deficitProtein,
                ],
                'status_gizi' => $statusGizi,
                'ml_recommendation' => [
                    'summary_reasoning' => $reasoning,
                    'suggested_items' => $suggestedItems,
                    'total_additional_budget_idr' => $totalAdditionalBudget,
                ],
            ],
        ]);
    }
}
