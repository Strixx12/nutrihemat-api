<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FoodResource;
use App\Models\Food;
use App\Models\FoodModifier;
use App\Models\NutritionGuideline;
use App\Models\Profile;
use App\Services\ClinicalGuardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GuestMealCheckController extends Controller
{
    public const GUEST_BANNER = 'ⓘ Acuan Umum · Belum cek penyakit/alergi';

    public function __construct(private readonly ClinicalGuardService $guard) {}

    public function featured(Request $request): JsonResponse
    {
        $foods = Food::published()
            ->where('is_guest_featured', true)
            ->orderBy('id')
            ->limit(4)
            ->get();

        $guestProfile = $this->makeGuestProfile();

        return response()->json([
            'success' => true,
            'message' => '4 kartu pemicu Mode Tamu berhasil diambil',
            'data' => [
                'is_guest' => true,
                'banner' => self::GUEST_BANNER,
                'limits' => $this->guard->resolveLimits($guestProfile),
                'featured_foods' => FoodResource::collection($foods)->resolve($request),
            ],
        ]);
    }

    public function check(Request $request): JsonResponse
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
            'items' => $rawItems,
        ], [
            'date' => ['sometimes', 'date_format:Y-m-d'],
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

        $validated = $validator->validated();
        $modifiersByCode = FoodModifier::all()->keyBy('code')->all();
        $guidelinesMap = NutritionGuideline::all()->keyBy('code')->all();

        $resolvedItems = [];
        foreach ($validated['items'] as $idx => $itemInput) {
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

        $guestProfile = $this->makeGuestProfile();
        $evaluation = $this->guard->evaluatePlate($guestProfile, $resolvedItems, [], true, $guidelinesMap, true);

        return response()->json([
            'success' => true,
            'message' => 'Cek 10 Detik Mode Tamu berhasil diproses (Acuan Umum Permenkes 30/2013)',
            'data' => array_merge([
                'is_guest' => true,
                'banner' => self::GUEST_BANNER,
                'date' => $validated['date'] ?? now()->toDateString(),
                'carry_over_payload' => [
                    'items' => $validated['items'],
                    'date' => $validated['date'] ?? now()->toDateString(),
                ],
            ], $evaluation),
        ]);
    }

    private function makeGuestProfile(): Profile
    {
        return new Profile([
            'name' => 'Tamu (Acuan Umum)',
            'relationship' => 'self',
            'is_primary' => true,
            'view_mode' => 'simpel_harian',
            'general_goal' => 'maintain',
            'weight_kg' => 60.0,
            'height_cm' => 165.0,
            'age' => 25,
            'gender' => 'male',
            'activity_level' => 'moderate',
            'conditions' => [],
            'allergens' => [],
            'uses_insulin' => false,
            'has_ckd' => false,
            'fluid_restriction' => false,
            'fasting_mode' => false,
            'daily_calorie_target' => 2150,
            'daily_protein_target' => 60,
        ]);
    }
}
