<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesProfileAccess;
use App\Http\Controllers\Controller;
use App\Http\Resources\FoodResource;
use App\Models\DailyNutrition;
use App\Models\Food;
use App\Models\FoodModifier;
use App\Models\NutritionGuideline;
use App\Models\Profile;
use App\Services\ClinicalGuardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FoodController extends Controller
{
    use AuthorizesProfileAccess;

    public function __construct(private readonly ClinicalGuardService $guard) {}

    public function index(Request $request): JsonResponse
    {
        $query = Food::query()->published()->orderBy('id');

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('food_name', 'like', "%{$search}%")
                    ->orWhere('aliases', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('food_type')) {
            $query->where('food_type', (string) $request->query('food_type'));
        }

        if ($request->filled('positive_tag')) {
            $query->whereJsonContains('positive_tags', (string) $request->query('positive_tag'));
        }

        if ($request->filled('max_price')) {
            $query->where('estimated_price_idr', '<=', (int) $request->query('max_price'));
        }

        $foods = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Katalog makanan ekonomis berhasil diambil',
            'data' => FoodResource::collection($foods)->resolve($request),
        ]);
    }

    public function safe(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->query('profile_id'));

        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'only_green' => ['sometimes', 'boolean'],
            'green_scope' => ['sometimes', 'string', 'in:both,intrinsic,remaining'],
            'positive_tag' => ['sometimes', 'string', Rule::in(Food::VALID_POSITIVE_TAGS)],
            'category' => ['sometimes', 'string'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $date = $validated['date'] ?? now()->toDateString();
        $onlyGreen = (bool) ($validated['only_green'] ?? false);
        $greenScope = $validated['green_scope'] ?? 'both';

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

        $query = Food::query()->published()->orderBy('id');

        if (! empty($validated['search'])) {
            $search = trim($validated['search']);
            $query->where(function ($q) use ($search) {
                $q->where('food_name', 'like', "%{$search}%")
                    ->orWhere('aliases', 'like', "%{$search}%");
            });
        }
        if (! empty($validated['category'])) {
            $query->where('category', $validated['category']);
        }

        $modifiersByCode = FoodModifier::all()->keyBy('code')->all();
        $guidelinesMap = NutritionGuideline::all()->keyBy('code')->all();

        $items = $query->get()->map(function (Food $food) use ($profile, $consumedTotals, $modifiersByCode, $guidelinesMap, $request): array {
            $eval = $this->guard->evaluateSingleFood($profile, $food, $consumedTotals, $modifiersByCode, $guidelinesMap);

            return array_merge((new FoodResource($food))->resolve($request), $eval);
        });

        // Filter positive_tag SETELAH evaluasi Anti-Health Halo & CKD agar tag yang disembunyikan tidak bocor
        if (! empty($validated['positive_tag'])) {
            $tag = $validated['positive_tag'];
            $items = $items->filter(fn (array $item) => in_array($tag, $item['positive_tags'], true))->values();
        }

        if ($onlyGreen) {
            $items = $items->filter(function (array $item) use ($greenScope, $profile): bool {
                $allowed = $profile->has_ckd ? ['green', 'neutral'] : ['green'];

                return match ($greenScope) {
                    'intrinsic' => in_array($item['intrinsic_status'], $allowed, true),
                    'remaining' => in_array($item['remaining_balance_status'], $allowed, true),
                    default => in_array($item['intrinsic_status'], $allowed, true) && in_array($item['remaining_balance_status'], $allowed, true),
                };
            })->values();
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar jelajah Aman Untukmu berhasil diambil',
            'meta' => [
                'profile_id' => $profile->id,
                'profile_name' => $profile->name,
                'date' => $date,
                'mode' => $profile->has_ckd ? 'ckd_neutral' : 'standard',
                'list_heading' => $profile->has_ckd ? 'Pilihan Umum Lebih Rendah Garam & Gula' : 'Aman Untukmu',
                'limits' => $this->guard->resolveLimits($profile, $guidelinesMap),
            ],
            'data' => $items->values()->all(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $food = Food::find($id);
        $isAdmin = $request->user()?->role === 'admin';

        if (! $food || (! $isAdmin && $food->curation_status !== 'published')) {
            return response()->json([
                'success' => false,
                'message' => "Data makanan dengan ID {$id} tidak ditemukan.",
            ], 404);
        }

        $hidden = (array) ($food->hidden_modifier_codes ?? []);
        $availableModifiers = FoodModifier::query()
            ->when(! empty($hidden), fn ($q) => $q->whereNotIn('code', $hidden))
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Detail makanan berhasil diambil',
            'data' => array_merge((new FoodResource($food))->resolve($request), [
                'available_modifiers' => $availableModifiers,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'food_name' => ['required', 'string', 'min:1', 'max:120'],
            'serving_unit' => ['sometimes', 'required', 'string', 'max:50'],
            'calorie_kcal' => ['required', 'numeric', 'min:0', 'max:5000'],
            'protein_g' => ['sometimes', 'required', 'numeric', 'min:0', 'max:500'],
            'carbs_g' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'fat_g' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'fiber_g' => ['sometimes', 'numeric', 'min:0', 'max:200'],
            'sugar_g' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'sodium_mg' => ['sometimes', 'numeric', 'min:0', 'max:10000'],
            'saturated_fat_g' => ['sometimes', 'numeric', 'min:0', 'max:200'],
            'purine_level' => ['sometimes', 'string', 'in:low,moderate,high'],
            'is_plant_purine' => ['sometimes', 'boolean'],
            'is_soupy_fluid' => ['sometimes', 'boolean'],
            'is_protective_veg' => ['sometimes', 'boolean'],
            'is_gerd_trigger' => ['sometimes', 'boolean'],
            'is_soft_texture' => ['sometimes', 'boolean'],
            'estimated_price_idr' => ['required', 'integer', 'min:500', 'max:500000'],
            'category' => ['sometimes', 'string', 'in:makanan_pokok,lauk_protein,sayuran,camilan,minuman'],
            'food_type' => ['sometimes', 'string', Rule::in(Food::VALID_FOOD_TYPES)],
            'aliases' => ['sometimes', 'array'],
            'preparations' => ['sometimes', 'array'],
            'default_modifier_codes' => ['sometimes', 'array'],
            'hidden_modifier_codes' => ['sometimes', 'array'],
            'allergen_tags' => ['sometimes', 'array'],
            'allergen_tags.*' => ['string', Rule::in(Profile::VALID_ALLERGENS)],
            'positive_tags' => ['sometimes', 'array'],
            'positive_tags.*' => ['string', Rule::in(Food::VALID_POSITIVE_TAGS)],
            'source_label' => ['sometimes', 'string', Rule::in(Food::VALID_SOURCE_LABELS)],
            'curation_status' => ['sometimes', 'string', Rule::in(Food::VALID_CURATION_STATUSES)],
            'source_reference_checked' => ['sometimes', 'boolean'],
            'allergen_bpom_checked' => ['sometimes', 'boolean'],
            'requires_nonzero_sodium' => ['sometimes', 'boolean'],
        ], [
            'food_name.required' => 'Nama makanan wajib diisi.',
            'calorie_kcal.required' => 'Jumlah kalori wajib diisi.',
            'calorie_kcal.numeric' => 'Jumlah kalori harus berupa angka.',
            'calorie_kcal.min' => 'Jumlah kalori harus bernilai minimal 0.',
            'protein_g.min' => 'Jumlah protein harus bernilai minimal 0.',
            'estimated_price_idr.required' => 'Estimasi harga wajib diisi.',
            'estimated_price_idr.integer' => 'Estimasi harga harus berupa angka bulat.',
            'estimated_price_idr.min' => 'Estimasi harga minimal Rp 500.',
        ]);

        // Safety-Gated Publishing: item baru default 'draft' kecuali seluruh syarat keamanan dipenuhi
        $status = $validated['curation_status'] ?? 'draft';
        $sourceChecked = (bool) ($validated['source_reference_checked'] ?? false);
        $allergenChecked = (bool) ($validated['allergen_bpom_checked'] ?? false);
        $requiresNonzeroNa = (bool) ($validated['requires_nonzero_sodium'] ?? false);
        $sodiumMg = (float) ($validated['sodium_mg'] ?? 0);

        if ($status === 'published') {
            $errors = [];
            if (! $sourceChecked) {
                $errors['source_reference_checked'] = ['Checklist sumber rujukan wajib dicentang sebelum publikasi.'];
            }
            if (! $allergenChecked) {
                $errors['allergen_bpom_checked'] = ['Checklist sadar 7 kelompok/10 tag alergen BPOM wajib dicentang sebelum publikasi.'];
            }
            if ($requiresNonzeroNa && $sodiumMg <= 0) {
                $errors['sodium_mg'] = ['Pagar kewajaran: makanan kuah/saus/asin tidak boleh memiliki natrium 0 mg saat dipublikasikan.'];
            }
            if (! empty($errors)) {
                throw ValidationException::withMessages($errors);
            }
        }

        $food = Food::create([
            'food_name' => $validated['food_name'],
            'serving_unit' => $validated['serving_unit'] ?? 'porsi',
            'calorie_kcal' => $validated['calorie_kcal'],
            'protein_g' => $validated['protein_g'] ?? 0,
            'carbs_g' => $validated['carbs_g'] ?? 0,
            'fat_g' => $validated['fat_g'] ?? 0,
            'fiber_g' => $validated['fiber_g'] ?? 0,
            'sugar_g' => $validated['sugar_g'] ?? 0,
            'sodium_mg' => $sodiumMg,
            'saturated_fat_g' => $validated['saturated_fat_g'] ?? 0,
            'purine_level' => $validated['purine_level'] ?? 'low',
            'is_plant_purine' => (bool) ($validated['is_plant_purine'] ?? false),
            'is_soupy_fluid' => (bool) ($validated['is_soupy_fluid'] ?? false),
            'is_protective_veg' => (bool) ($validated['is_protective_veg'] ?? false),
            'is_gerd_trigger' => (bool) ($validated['is_gerd_trigger'] ?? false),
            'is_soft_texture' => (bool) ($validated['is_soft_texture'] ?? false),
            'estimated_price_idr' => $validated['estimated_price_idr'],
            'category' => $validated['category'] ?? 'lauk_protein',
            'food_type' => $validated['food_type'] ?? 'single_dish',
            'aliases' => $validated['aliases'] ?? [],
            'preparations' => $validated['preparations'] ?? [],
            'default_modifier_codes' => $validated['default_modifier_codes'] ?? [],
            'hidden_modifier_codes' => $validated['hidden_modifier_codes'] ?? [],
            'allergen_tags' => $validated['allergen_tags'] ?? [],
            'positive_tags' => $validated['positive_tags'] ?? [],
            'source_label' => $validated['source_label'] ?? 'estimasi_porsi_rumah_tangga',
            'curation_status' => $status,
            'source_reference_checked' => $sourceChecked,
            'allergen_bpom_checked' => $allergenChecked,
            'requires_nonzero_sodium' => $requiresNonzeroNa,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Master menu ekonomis berhasil ditambahkan',
            'data' => (new FoodResource($food))->resolve($request),
        ], 201);
    }
}
