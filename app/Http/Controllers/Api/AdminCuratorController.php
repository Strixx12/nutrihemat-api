<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\FoodFeedbackResource;
use App\Http\Resources\FoodResource;
use App\Models\Food;
use App\Models\FoodFeedback;
use App\Models\MealCheckEvent;
use App\Models\NutritionGuideline;
use App\Models\Profile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCuratorController extends Controller
{
    public function dashboard(): JsonResponse
    {
        $profilesByMode = Profile::query()
            ->selectRaw('view_mode, COUNT(*) as total')
            ->groupBy('view_mode')
            ->pluck('total', 'view_mode')
            ->toArray();

        $totalChecks = MealCheckEvent::count();
        $greenChecks = MealCheckEvent::where('status_color', 'green')->count();
        $yellowChecks = MealCheckEvent::where('status_color', 'yellow')->count();
        $redChecks = MealCheckEvent::where('status_color', 'red')->count();
        $neutralChecks = MealCheckEvent::where('status_color', 'neutral')->count();

        $offeredCount = MealCheckEvent::where('micro_swap_offered', true)->count();
        $adoptedCount = MealCheckEvent::where('micro_swap_adopted', true)->count();
        $adoptionRatePct = $offeredCount > 0 ? (int) round(($adoptedCount / $offeredCount) * 100) : 0;

        $triggerFreq = [];
        foreach (MealCheckEvent::whereNotNull('trigger_codes')->get(['trigger_codes']) as $ev) {
            foreach ((array) $ev->trigger_codes as $code) {
                $triggerFreq[$code] = ($triggerFreq[$code] ?? 0) + 1;
            }
        }
        arsort($triggerFreq);

        $topTriggers = [];
        foreach (array_slice($triggerFreq, 0, 5, true) as $code => $count) {
            $topTriggers[] = ['code' => $code, 'count' => $count];
        }

        $highAllergenOpen = FoodFeedback::where('feedback_type', 'allergen_nutrition_report')
            ->where('priority', 'high')
            ->where('status', 'open')
            ->count();

        $menuSuggestionsOpen = FoodFeedback::where('feedback_type', 'menu_suggestion')
            ->where('status', 'open')
            ->count();

        return response()->json([
            'success' => true,
            'message' => 'Ringkasan harian Admin Kurator berhasil diambil',
            'data' => [
                'profiles_by_mode' => [
                    'simpel_harian' => (int) ($profilesByMode['simpel_harian'] ?? 0),
                    'gym' => (int) ($profilesByMode['gym'] ?? 0),
                    'tampilan_simpel' => (int) ($profilesByMode['tampilan_simpel'] ?? 0),
                ],
                'meal_check_ratios' => [
                    'total' => $totalChecks,
                    'green' => $greenChecks,
                    'yellow' => $yellowChecks,
                    'red' => $redChecks,
                    'neutral' => $neutralChecks,
                ],
                'micro_swap_offered' => $offeredCount,
                'micro_swap_adopted' => $adoptedCount,
                'micro_swap_adoption_rate_pct' => $adoptionRatePct,
                'top_hidden_triggers' => $topTriggers,
                'catalog_summary' => [
                    'published' => Food::where('curation_status', 'published')->count(),
                    'draft' => Food::where('curation_status', 'draft')->count(),
                    'hidden' => Food::where('curation_status', 'hidden')->count(),
                ],
                'pending_feedback_badges' => [
                    'high_priority_allergen_reports' => $highAllergenOpen,
                    'open_menu_suggestions' => $menuSuggestionsOpen,
                    'total_open' => FoodFeedback::where('status', 'open')->count(),
                ],
            ],
        ]);
    }

    public function foodsIndex(Request $request): JsonResponse
    {
        $query = Food::query()->orderBy('id');
        $status = (string) $request->query('curation_status', 'all');

        if ($status !== 'all' && in_array($status, Food::VALID_CURATION_STATUSES, true)) {
            $query->where('curation_status', $status);
        }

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

        return response()->json([
            'success' => true,
            'message' => 'Daftar katalog kurator berhasil diambil',
            'data' => FoodResource::collection($query->get())->resolve($request),
        ]);
    }

    public function updateFood(Request $request, Food $food): JsonResponse
    {
        if ($request->input('curation_status') === 'published') {
            throw ValidationException::withMessages([
                'curation_status' => ['Publikasi menu wajib melalui endpoint POST /api/v1/admin/foods/{food}/publish agar melewati Safety-Gated Publishing.'],
            ]);
        }

        $validated = $request->validate([
            'food_name' => ['sometimes', 'required', 'string', 'min:1', 'max:120'],
            'serving_unit' => ['sometimes', 'required', 'string', 'max:50'],
            'calorie_kcal' => ['sometimes', 'required', 'numeric', 'min:0', 'max:5000'],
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
            'estimated_price_idr' => ['sometimes', 'integer', 'min:0', 'max:500000'],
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
            'curation_status' => ['sometimes', 'string', 'in:draft,hidden'],
            'source_reference_checked' => ['sometimes', 'boolean'],
            'allergen_bpom_checked' => ['sometimes', 'boolean'],
            'requires_nonzero_sodium' => ['sometimes', 'boolean'],
        ]);

        // Jika item berstatus published, cegah edit yang melanggar safety gate!
        $nextStatus = $validated['curation_status'] ?? $food->curation_status;
        if ($nextStatus === 'published') {
            $nextSodium = array_key_exists('sodium_mg', $validated) ? (float) $validated['sodium_mg'] : (float) $food->sodium_mg;
            $nextReqNa = array_key_exists('requires_nonzero_sodium', $validated) ? (bool) $validated['requires_nonzero_sodium'] : (bool) $food->requires_nonzero_sodium;
            $nextSourceChk = array_key_exists('source_reference_checked', $validated) ? (bool) $validated['source_reference_checked'] : (bool) $food->source_reference_checked;
            $nextAllergenChk = array_key_exists('allergen_bpom_checked', $validated) ? (bool) $validated['allergen_bpom_checked'] : (bool) $food->allergen_bpom_checked;

            $errors = [];
            if ($nextReqNa && $nextSodium <= 0) {
                $errors['sodium_mg'] = ['Pagar kewajaran: item terbit bertipe kuah/saus/asin tidak boleh memiliki natrium 0 mg.'];
            }
            if (! $nextSourceChk) {
                $errors['source_reference_checked'] = ['Item terbit wajib mempertahankan checklist sumber rujukan.'];
            }
            if (! $nextAllergenChk) {
                $errors['allergen_bpom_checked'] = ['Item terbit wajib mempertahankan checklist alergen BPOM.'];
            }
            if (! empty($errors)) {
                throw ValidationException::withMessages($errors);
            }
        }

        $food->fill($validated);
        $food->save();

        return response()->json([
            'success' => true,
            'message' => 'Data katalog makanan berhasil diperbarui',
            'data' => (new FoodResource($food->refresh()))->resolve($request),
        ]);
    }

    public function publishFood(Request $request, Food $food): JsonResponse
    {
        $validated = $request->validate([
            'source_reference_checked' => ['sometimes', 'boolean'],
            'allergen_bpom_checked' => ['sometimes', 'boolean'],
            'source_label' => ['sometimes', 'string', Rule::in(Food::VALID_SOURCE_LABELS)],
        ]);

        $sourceChecked = array_key_exists('source_reference_checked', $validated)
            ? (bool) $validated['source_reference_checked']
            : (bool) $food->source_reference_checked;

        $allergenChecked = array_key_exists('allergen_bpom_checked', $validated)
            ? (bool) $validated['allergen_bpom_checked']
            : (bool) $food->allergen_bpom_checked;

        $sourceLabel = $validated['source_label'] ?? $food->source_label;

        $errors = [];
        if (! $sourceChecked) {
            $errors['source_reference_checked'] = ['Checklist Sumber Rujukan wajib bernilai true sebelum publikasi.'];
        }
        if (! $allergenChecked) {
            $errors['allergen_bpom_checked'] = ['Checklist Sadar 7 Kelompok/10 Tag Alergen BPOM wajib bernilai true sebelum publikasi.'];
        }
        if (! in_array($sourceLabel, Food::VALID_SOURCE_LABELS, true)) {
            $errors['source_label'] = ['Label transparansi sumber jujur wajib valid (tkpi_kemenkes, label_kemasan_bpom, atau estimasi_porsi_rumah_tangga).'];
        }
        if ($food->requires_nonzero_sodium && (float) $food->sodium_mg <= 0) {
            $errors['sodium_mg'] = ['Pagar kewajaran otomatis: item kuah/saus/asin menolak publikasi dengan natrium 0 mg.'];
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        $food->fill([
            'source_reference_checked' => true,
            'allergen_bpom_checked' => true,
            'source_label' => $sourceLabel,
            'curation_status' => 'published',
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Menu lulus Safety-Gated Publishing dan resmi diterbitkan',
            'data' => (new FoodResource($food->refresh()))->resolve($request),
        ]);
    }

    public function hideFood(Request $request, Food $food): JsonResponse
    {
        $food->update(['curation_status' => 'hidden']);

        return response()->json([
            'success' => true,
            'message' => 'Menu berhasil disembunyikan sementara dari pengguna',
            'data' => (new FoodResource($food->refresh()))->resolve($request),
        ]);
    }

    public function guidelinesIndex(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Daftar pedoman gizi berhasil diambil',
            'data' => NutritionGuideline::orderBy('id')->get(),
        ]);
    }

    public function updateGuideline(Request $request, NutritionGuideline $guideline): JsonResponse
    {
        if ($guideline->is_locked) {
            return response()->json([
                'success' => false,
                'message' => 'Pedoman red-flag keamanan klinis (Alergen/CKD/Insulin/Anti-KCl) terkunci dan tidak dapat diubah.',
            ], 403);
        }

        $validated = $request->validate([
            'sugar_limit_g' => ['sometimes', 'nullable', 'numeric', 'min:10', 'max:100'],
            'sodium_limit_mg' => ['sometimes', 'nullable', 'numeric', 'min:500', 'max:3500'],
            'fat_limit_g' => ['sometimes', 'nullable', 'numeric', 'min:20', 'max:150'],
            'saturated_fat_pct' => ['sometimes', 'nullable', 'numeric', 'min:3', 'max:20'],
            'source_reference' => ['sometimes', 'required', 'string', 'max:200'],
            'clinical_notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $guideline->fill($validated);
        $guideline->save();

        // Segarkan batas GGL profil terdampak secara sinkron
        $guidelinesMap = NutritionGuideline::all()->keyBy('code')->all();
        Profile::chunkById(100, function ($profiles) use ($guidelinesMap) {
            foreach ($profiles as $profile) {
                $profile->recalculateAndSave($guidelinesMap);
                $profile->syncBackToUserIfPrimary();
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Pedoman gizi diperbarui dan batas harian profil terdampak telah disegarkan',
            'data' => $guideline->refresh(),
        ]);
    }

    public function feedbacksIndex(Request $request): JsonResponse
    {
        $query = FoodFeedback::query()
            ->orderByRaw("CASE WHEN priority = 'high' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('id');

        if ($request->filled('feedback_type')) {
            $query->where('feedback_type', (string) $request->query('feedback_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Antrean laporan & usulan berhasil diambil',
            'data' => FoodFeedbackResource::collection($query->get())->resolve($request),
        ]);
    }

    public function resolveFeedback(Request $request, FoodFeedback $feedback): JsonResponse
    {
        $validated = $request->validate([
            'admin_action' => ['required', 'string', 'in:hide_food,create_draft,add_alias,dismiss'],
            'resolved_food_id' => ['required_if:admin_action,add_alias', 'nullable', 'integer', 'exists:foods,id'],
        ]);

        $action = $validated['admin_action'];

        DB::transaction(function () use ($feedback, $action, $validated) {
            if ($action === 'hide_food') {
                if (! $feedback->food_id) {
                    throw ValidationException::withMessages([
                        'admin_action' => ['Laporan tidak terhubung ke food_id yang valid untuk disembunyikan.'],
                    ]);
                }
                Food::whereKey($feedback->food_id)->update(['curation_status' => 'hidden']);
                $feedback->resolved_food_id = $feedback->food_id;
                $feedback->status = 'resolved';
            } elseif ($action === 'create_draft') {
                if (! $feedback->suggested_menu_name) {
                    throw ValidationException::withMessages([
                        'admin_action' => ['Aksi create_draft hanya berlaku untuk usulan menu yang memiliki nama usulan.'],
                    ]);
                }
                if ($feedback->resolved_food_id !== null) {
                    throw ValidationException::withMessages([
                        'admin_action' => ['Draft makanan untuk usulan ini sudah dibuat sebelumnya.'],
                    ]);
                }
                $newFood = Food::create([
                    'food_name' => $feedback->suggested_menu_name,
                    'serving_unit' => 'porsi',
                    'calorie_kcal' => 0,
                    'protein_g' => 0,
                    'carbs_g' => 0,
                    'fat_g' => 0,
                    'fiber_g' => 0,
                    'sugar_g' => 0,
                    'sodium_mg' => 0,
                    'saturated_fat_g' => 0,
                    'estimated_price_idr' => 0,
                    'category' => $feedback->suggested_category ?? 'lauk_protein',
                    'food_type' => 'single_dish',
                    'aliases' => [],
                    'preparations' => [],
                    'default_modifier_codes' => [],
                    'hidden_modifier_codes' => [],
                    'allergen_tags' => [],
                    'positive_tags' => [],
                    'source_label' => 'estimasi_porsi_rumah_tangga',
                    'curation_status' => 'draft',
                    'source_reference_checked' => false,
                    'allergen_bpom_checked' => false,
                    'requires_nonzero_sodium' => false,
                ]);
                $feedback->resolved_food_id = $newFood->id;
                $feedback->status = 'resolved';
            } elseif ($action === 'add_alias') {
                $aliasName = trim((string) $feedback->suggested_menu_name);
                if ($aliasName === '') {
                    throw ValidationException::withMessages([
                        'admin_action' => ['Aksi add_alias hanya berlaku untuk usulan menu yang memiliki suggested_menu_name.'],
                    ]);
                }
                $targetFood = Food::findOrFail($validated['resolved_food_id']);
                $aliases = array_values((array) ($targetFood->aliases ?? []));
                $exists = collect($aliases)->contains(fn ($a) => mb_strtolower((string) $a) === mb_strtolower($aliasName));
                if (! $exists) {
                    $aliases[] = $aliasName;
                    $targetFood->update(['aliases' => $aliases]);
                }
                $feedback->resolved_food_id = $targetFood->id;
                $feedback->status = 'resolved';
            } else {
                $feedback->status = 'dismissed';
            }

            $feedback->admin_action = $action;
            $feedback->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Tindak lanjut feedback berhasil diproses',
            'data' => (new FoodFeedbackResource($feedback->refresh()))->resolve($request),
        ]);
    }
}
