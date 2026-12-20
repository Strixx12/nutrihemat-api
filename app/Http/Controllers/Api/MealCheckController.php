<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesProfileAccess;
use App\Http\Controllers\Controller;
use App\Models\DailyNutrition;
use App\Models\Food;
use App\Models\FoodModifier;
use App\Models\MealCheckEvent;
use App\Services\ClinicalGuardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MealCheckController extends Controller
{
    use AuthorizesProfileAccess;

    public function __construct(private readonly ClinicalGuardService $guard) {}

    public function check(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));

        // Mendukung shorthand single-item (`food_id`) maupun 1 piring multi-item (`items`)
        $rawItems = $request->has('items')
            ? $request->input('items')
            : ($request->filled('food_id') ? [[
                'food_id' => $request->input('food_id'),
                'serving_count' => $request->input('serving_count', 1.0),
                'preparation_code' => $request->input('preparation_code'),
                ...($request->has('modifiers') ? ['modifiers' => $request->input('modifiers')] : []),
            ]] : []);

        $request->merge(['_normalized_items' => $rawItems]);

        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'dry_run' => ['sometimes', 'boolean'],
            '_normalized_items' => ['required', 'array', 'min:1', 'max:10'],
            '_normalized_items.*.food_id' => ['required', 'integer', 'exists:foods,id'],
            '_normalized_items.*.serving_count' => ['sometimes', 'numeric', 'min:0.25', 'max:20'],
            '_normalized_items.*.preparation_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            '_normalized_items.*.modifiers' => ['sometimes', 'array'],
            '_normalized_items.*.modifiers.*.code' => ['required_with:_normalized_items.*.modifiers', 'string', 'exists:food_modifiers,code'],
            '_normalized_items.*.modifiers.*.qty' => ['sometimes', 'integer', 'min:1', 'max:5'],
            '_normalized_items.*.modifiers.*.level' => ['sometimes', 'nullable', 'string', 'max:40'],
        ], [
            '_normalized_items.required' => 'Minimal 1 makanan (food_id atau items) wajib disertakan.',
            'date.date_format' => 'Format tanggal wajib YYYY-MM-DD.',
        ]);

        $date = $validated['date'] ?? now()->toDateString();
        $dryRun = (bool) ($validated['dry_run'] ?? false);

        $modifiersByCode = FoodModifier::all()->keyBy('code');
        $resolvedItems = [];

        foreach ($validated['_normalized_items'] as $idx => $itemInput) {
            $food = Food::published()->find($itemInput['food_id']);
            if (! $food) {
                throw ValidationException::withMessages([
                    "items.{$idx}.food_id" => ['Makanan tidak tersedia atau belum dipublikasikan.'],
                ]);
            }

            $itemModifiers = [];

            if (array_key_exists('modifiers', $itemInput)) {
                foreach ($itemInput['modifiers'] as $mIdx => $modInput) {
                    /** @var FoodModifier $mod */
                    $mod = $modifiersByCode[$modInput['code']];
                    $qty = (int) ($modInput['qty'] ?? 1);

                    // Zero-Tolerance Biner dilarang memiliki multiplier > 1
                    if ($mod->regime === 'binary_zero_tolerance' && $qty > 1) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.modifiers.{$mIdx}.qty" => ["Tambahan {$mod->name} bersifat biner (zero-tolerance) dan tidak menerima multiplier lebih dari 1."],
                        ]);
                    }

                    if ($mod->regime === 'dose_stepper' && $qty > $mod->max_steps) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.modifiers.{$mIdx}.qty" => ["Maksimal takaran {$mod->name} adalah {$mod->max_steps} {$mod->unit_label}."],
                        ]);
                    }

                    $itemModifiers[] = [
                        'modifier' => $mod,
                        'qty' => $qty,
                        'level' => $modInput['level'] ?? null,
                    ];
                }
            } else {
                // Omitted modifiers -> auto-apply smart defaults (siap un-tap dengan mengirim "modifiers": [])
                foreach ((array) ($food->default_modifier_codes ?? []) as $defaultCode) {
                    if ($modifiersByCode->has($defaultCode)) {
                        $itemModifiers[] = [
                            'modifier' => $modifiersByCode[$defaultCode],
                            'qty' => 1,
                            'level' => null,
                        ];
                    }
                }
            }

            $resolvedItems[] = [
                'food' => $food,
                'serving_count' => (float) ($itemInput['serving_count'] ?? 1.0),
                'preparation_code' => $itemInput['preparation_code'] ?? null,
                'modifiers' => $itemModifiers,
            ];
        }

        $daily = DailyNutrition::where('user_id', $request->user()->id)
            ->where('profile_id', $profile->id)
            ->whereDate('date', $date)
            ->first();

        $consumedTotals = $daily ? [
            'calories' => (float) $daily->total_calories,
            'protein_g' => (float) $daily->total_protein,
            'carbs_g' => (float) $daily->total_carbs,
            'fat_g' => (float) $daily->total_fat,
            'sugar_g' => (float) $daily->total_sugar_g,
            'sodium_mg' => (float) $daily->total_sodium_mg,
            'saturated_fat_g' => (float) $daily->total_saturated_fat_g,
        ] : [];

        $evaluation = $this->guard->evaluatePlate($profile, $resolvedItems, $consumedTotals, true);

        $eventId = null;
        if (! $dryRun) {
            $event = MealCheckEvent::create([
                'user_id' => $request->user()->id,
                'profile_id' => $profile->id,
                'status_color' => $evaluation['status_color'],
                'trigger_codes' => $evaluation['trigger_codes'],
                'micro_swap_offered' => ! empty($evaluation['escalation']['tier_1_micro_swaps']),
                'micro_swap_adopted' => false,
                'checked_at' => now(),
            ]);
            $eventId = $event->id;
        }

        return response()->json([
            'success' => true,
            'message' => 'Evaluasi Cek Sebelum Sendok berhasil diproses',
            'data' => array_merge([
                'meal_check_event_id' => $eventId,
                'profile_id' => $profile->id,
                'profile_name' => $profile->name,
                'view_mode' => $profile->view_mode,
                'date' => $date,
            ], $evaluation),
        ]);
    }
}
