<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesProfileAccess;
use App\Http\Controllers\Controller;
use App\Models\DailyNutrition;
use App\Models\Food;
use App\Models\FoodModifier;
use App\Models\MealCheckEvent;
use App\Models\NutritionGuideline;
use App\Services\ClinicalGuardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MealCheckController extends Controller
{
    use AuthorizesProfileAccess;

    public function __construct(private readonly ClinicalGuardService $guard) {}

    public function check(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));

        $validated = $this->validateMealCheckRequest($request);
        $date = $validated['date'] ?? now()->toDateString();
        $dryRun = (bool) ($validated['dry_run'] ?? false);

        $modifiersByCode = FoodModifier::all()->keyBy('code')->all();
        $guidelinesMap = NutritionGuideline::all()->keyBy('code')->all();
        $resolvedItems = $this->resolveItems($validated['items'], $modifiersByCode);

        $daily = DailyNutrition::where('user_id', $request->user()->id)
            ->where('profile_id', $profile->id)
            ->whereDate('date', $date)
            ->first();

        $consumedTotals = $this->extractConsumedTotals($daily);
        $evaluation = $this->guard->evaluatePlate($profile, $resolvedItems, $consumedTotals, true, $guidelinesMap);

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

    /**
     * Lampu Se-Meja Live: evaluasi 1 menu/piring terhadap seluruh profil dalam 1 akun sekaligus.
     */
    public function familyPreview(Request $request): JsonResponse
    {
        $validated = $this->validateMealCheckRequest($request);
        $date = $validated['date'] ?? now()->toDateString();

        $user = $request->user();
        $user->ensurePrimaryProfile();

        $profiles = $user->profiles()->orderByDesc('is_primary')->orderBy('id')->get();
        $modifiersByCode = FoodModifier::all()->keyBy('code')->all();
        $guidelinesMap = NutritionGuideline::all()->keyBy('code')->all();
        $resolvedItems = $this->resolveItems($validated['items'], $modifiersByCode);

        $dailyByProfile = DailyNutrition::where('user_id', $user->id)
            ->whereIn('profile_id', $profiles->pluck('id')->all())
            ->whereDate('date', $date)
            ->get()
            ->keyBy('profile_id');

        $pills = [];
        foreach ($profiles as $profile) {
            $consumed = $this->extractConsumedTotals($dailyByProfile->get($profile->id));
            $eval = $this->guard->evaluatePlate($profile, $resolvedItems, $consumed, false, $guidelinesMap);

            $pills[] = [
                'profile_id' => $profile->id,
                'profile_name' => $profile->name,
                'is_primary' => (bool) $profile->is_primary,
                'view_mode' => $profile->view_mode,
                'status_color' => $eval['status_color'],
                'status_icon' => $eval['status_badge']['icon'],
                'status_label' => $eval['status_badge']['label'],
                'trigger_codes' => $eval['trigger_codes'],
            ];
        }

        return response()->json([
            'success' => true,
            'message' => 'Pratinjau Lampu Se-Meja Live berhasil diproses',
            'data' => [
                'date' => $date,
                'family_pills' => $pills,
            ],
        ]);
    }

    private function validateMealCheckRequest(Request $request): array
    {
        $rawItems = $request->has('items')
            ? $request->input('items')
            : ($request->filled('food_id') ? [[
                'food_id' => $request->input('food_id'),
                'serving_count' => $request->input('serving_count', 1.0),
                'preparation_code' => $request->input('preparation_code'),
                'cup_size' => $request->input('cup_size'),
                ...($request->has('modifiers') ? ['modifiers' => $request->input('modifiers')] : []),
            ]] : []);

        $validator = Validator::make([
            'date' => $request->input('date', now()->toDateString()),
            'dry_run' => $request->input('dry_run', false),
            'items' => $rawItems,
        ], [
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'dry_run' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.food_id' => ['required', 'integer', 'exists:foods,id'],
            'items.*.serving_count' => ['sometimes', 'numeric', 'min:0.25', 'max:20'],
            'items.*.preparation_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'items.*.cup_size' => ['sometimes', 'nullable', 'string', 'in:reguler,besar'],
            'items.*.modifiers' => ['sometimes', 'array'],
            'items.*.modifiers.*.code' => ['required_with:items.*.modifiers', 'string', 'exists:food_modifiers,code'],
            'items.*.modifiers.*.qty' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'items.*.modifiers.*.level' => ['sometimes', 'nullable', 'string', 'max:40'],
        ], [
            'items.required' => 'Minimal 1 makanan (food_id atau items) wajib disertakan.',
            'date.date_format' => 'Format tanggal wajib YYYY-MM-DD.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * @param  array<string, FoodModifier>  $modifiersByCode
     */
    private function resolveItems(array $items, array $modifiersByCode): array
    {
        $resolvedItems = [];
        foreach ($items as $idx => $itemInput) {
            $food = Food::published()->find($itemInput['food_id']);
            if (! $food) {
                throw ValidationException::withMessages([
                    "items.{$idx}.food_id" => ['Makanan tidak tersedia atau belum dipublikasikan.'],
                ]);
            }

            $itemModifiers = array_key_exists('modifiers', $itemInput)
                ? $this->guard->validateAndResolveModifiers($itemInput['modifiers'], $modifiersByCode, "items.{$idx}.modifiers")
                : $this->guard->resolveDefaultModifiersForFood($food, $modifiersByCode);

            $resolvedItems[] = [
                'food' => $food,
                'serving_count' => (float) ($itemInput['serving_count'] ?? 1.0),
                'preparation_code' => $itemInput['preparation_code'] ?? null,
                'cup_size' => $itemInput['cup_size'] ?? null,
                'modifiers' => $itemModifiers,
            ];
        }

        return $resolvedItems;
    }

    private function extractConsumedTotals(?DailyNutrition $daily): array
    {
        if (! $daily) {
            return [];
        }

        return [
            'calories' => (float) $daily->total_calories,
            'protein_g' => (float) $daily->total_protein,
            'carbs_g' => (float) $daily->total_carbs,
            'fat_g' => (float) $daily->total_fat,
            'sugar_g' => (float) $daily->total_sugar_g,
            'sodium_mg' => (float) $daily->total_sodium_mg,
            'saturated_fat_g' => (float) $daily->total_saturated_fat_g,
        ];
    }
}
