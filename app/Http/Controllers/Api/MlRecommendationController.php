<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesProfileAccess;
use App\Http\Controllers\Controller;
use App\Models\Food;
use App\Models\FoodModifier;
use App\Models\MlRecommendation;
use App\Models\NutritionGuideline;
use App\Models\User;
use App\Services\ClinicalGuardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MlRecommendationController extends Controller
{
    use AuthorizesProfileAccess;

    public function __construct(private readonly ClinicalGuardService $guard) {}

    public function recommend(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));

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

        $summary = FoodLogController::syncDailyNutrition($user, $date, $profile);
        $guidelinesMap = NutritionGuideline::all()->keyBy('code')->all();
        $limits = $this->guard->resolveLimits($profile, $guidelinesMap);

        $currentProtein = round((float) $summary->total_protein, 1);
        $targetProtein = round((float) $limits['daily_protein_target'], 1);
        $deficitProtein = round(max(0.0, $targetProtein - $currentProtein), 1);
        $percentage = $targetProtein > 0 ? (int) floor(($currentProtein / $targetProtein) * 100) : 100;

        $statusGizi = $summary->protein_status;
        $suggestedItems = [];
        $totalAdditionalBudget = 0;
        $clinicalFlags = [];

        $allergens = array_values(array_unique((array) ($profile->allergens ?? [])));
        $conditions = array_values(array_unique((array) ($profile->conditions ?? [])));

        if ($profile->has_ckd) {
            $clinicalFlags[] = 'ckd_protein_cap_active';
            $reasoning = "Profil memiliki pagar CKD (KDIGO 2024): target protein dikunci konservatif ({$targetProtein}g). Rekomendasi tambahan protein tinggi otomatis dibatasi demi keamanan ginjal.";
        } elseif ($deficitProtein <= 0) {
            $hydrationTip = $profile->fluid_restriction
                ? 'Pertahankan pola makan seimbang sesuai batas cairan dokter Anda.'
                : 'Pertahankan pola makan seimbang dan cukup air putih.';
            $reasoning = "Asupan protein harian Anda ({$currentProtein}g) telah memenuhi target fisik harian ({$targetProtein}g). {$hydrationTip}";
        } else {
            $reasoning = "Asupan protein harian baru mencapai {$percentage}% dari target fisik Anda. Diperlukan opsi protein murah.";

            $consumedTotals = [
                'calories' => (float) $summary->total_calories,
                'protein_g' => (float) $summary->total_protein,
                'carbs_g' => (float) $summary->total_carbs,
                'fat_g' => (float) $summary->total_fat,
                'sugar_g' => (float) $summary->total_sugar_g,
                'sodium_mg' => (float) $summary->total_sodium_mg,
                'saturated_fat_g' => (float) $summary->total_saturated_fat_g,
            ];
            $modifiersByCode = FoodModifier::all()->keyBy('code')->all();

            // 1 Pagar Klinis Tunggal: delegasikan keamanan alergen, gout, GERD & sisa GGL ke ClinicalGuardService
            $isSafeCandidate = function (Food $food) use ($profile, $consumedTotals, $modifiersByCode, $guidelinesMap): bool {
                $eval = $this->guard->evaluateSingleFood($profile, $food, $consumedTotals, $modifiersByCode, $guidelinesMap);

                return $eval['remaining_balance_status'] !== 'red';
            };

            $candidates = Food::published()
                ->where('category', 'lauk_protein')
                ->where('estimated_price_idr', '<=', $maxBudget)
                ->get()
                ->filter($isSafeCandidate)
                ->sortByDesc(fn (Food $food) => $food->protein_g / max(1, $food->estimated_price_idr));

            // Prioritaskan kombinasi menu merakyat populer (Telur Rebus & Tahu/Tempe) yang lolos filter klinis & alergen
            $preferred = Food::published()
                ->whereIn('id', [5, 8, 12, 7])
                ->get()
                ->filter($isSafeCandidate)
                ->keyBy('id');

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
            'profile_id' => $profile->id,
            'date' => $date,
            'deficit_type' => $statusGizi,
            'recommended_food_ids' => array_column($suggestedItems, 'food_id'),
            'estimated_add_cost_idr' => $totalAdditionalBudget,
            'suggestion_text' => $reasoning,
            'clinical_flags' => $clinicalFlags,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Analisis Machine Learning berhasil diproses',
            'data' => [
                'date' => $date,
                'profile_context' => [
                    'profile_id' => $profile->id,
                    'profile_name' => $profile->name,
                    'view_mode' => $profile->view_mode,
                    'conditions' => $conditions,
                    'allergens' => $allergens,
                    'has_ckd' => (bool) $profile->has_ckd,
                ],
                'ggl_remaining' => [
                    'sugar_g' => round(max(0.0, $limits['daily_sugar_limit_g'] - (float) $summary->total_sugar_g), 1),
                    'sodium_mg' => round(max(0.0, $limits['daily_sodium_limit_mg'] - (float) $summary->total_sodium_mg), 1),
                    'saturated_fat_g' => round(max(0.0, $limits['daily_sat_fat_limit_g'] - (float) $summary->total_saturated_fat_g), 1),
                ],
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
