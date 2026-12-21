<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProfileResource;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->ensurePrimaryProfile();

        $profiles = $user->profiles()->orderByDesc('is_primary')->orderBy('id')->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar profil berhasil diambil',
            'data' => ProfileResource::collection($profiles)->resolve($request),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->ensurePrimaryProfile();

        if ($user->profiles()->count() >= 4) {
            throw ValidationException::withMessages([
                'profiles' => ['Batas maksimal 4 profil per akun (1 utama + 3 anggota keluarga) telah tercapai.'],
            ]);
        }

        $validated = $request->validate($this->rules(false), $this->messages());
        $this->validateGymGuardrails($validated, $validated['view_mode'] ?? 'simpel_harian', (bool) ($validated['has_ckd'] ?? false), (float) $validated['weight_kg']);

        $viewMode = $validated['view_mode'] ?? 'simpel_harian';
        $payload = [
            'user_id' => $user->id,
            'name' => $validated['name'],
            'relationship' => $validated['relationship'] ?? 'parent',
            'is_primary' => false,
            'view_mode' => $viewMode,
            'gym_goal' => $validated['gym_goal'] ?? null,
            'general_goal' => $validated['general_goal'] ?? 'maintain',
            'gym_pace' => $validated['gym_pace'] ?? null,
            'protein_ratio_per_kg' => $validated['protein_ratio_per_kg'] ?? null,
            'carb_fat_split' => $validated['carb_fat_split'] ?? 'balanced',
            'weight_kg' => (float) $validated['weight_kg'],
            'height_cm' => (float) $validated['height_cm'],
            'age' => (int) ($validated['age'] ?? 45),
            'gender' => $validated['gender'] ?? 'female',
            'activity_level' => $validated['activity_level'] ?? 'light',
            'conditions' => array_values(array_unique($validated['conditions'] ?? [])),
            'allergens' => array_values(array_unique($validated['allergens'] ?? [])),
            'uses_insulin' => (bool) ($validated['uses_insulin'] ?? false),
            'has_ckd' => (bool) ($validated['has_ckd'] ?? false),
            'fluid_restriction' => (bool) ($validated['fluid_restriction'] ?? false),
            'fasting_mode' => (bool) ($validated['fasting_mode'] ?? false),
            'large_text_enabled' => array_key_exists('large_text_enabled', $validated) ? (bool) $validated['large_text_enabled'] : ($viewMode === 'tampilan_simpel'),
            'hide_calories' => (bool) ($validated['hide_calories'] ?? false),
            'gerd_bedtime' => $validated['gerd_bedtime'] ?? null,
            'family_pdp_consent_at' => now(),
            'manual_calorie_target' => $validated['manual_calorie_target'] ?? null,
            'manual_protein_target' => $validated['manual_protein_target'] ?? null,
        ];

        $computed = Profile::calculateTargetsAndLimits($payload);
        $profile = Profile::create(array_merge($payload, $computed));

        return response()->json([
            'success' => true,
            'message' => 'Profil keluarga berhasil ditambahkan',
            'data' => (new ProfileResource($profile))->resolve($request),
        ], 201);
    }

    public function show(Request $request, Profile $profile): JsonResponse
    {
        Gate::authorize('view', $profile);

        return response()->json([
            'success' => true,
            'message' => 'Detail profil berhasil diambil',
            'data' => (new ProfileResource($profile))->resolve($request),
        ]);
    }

    public function update(Request $request, Profile $profile): JsonResponse
    {
        Gate::authorize('update', $profile);

        $validated = $request->validate($this->rules(true), $this->messages());

        if ($validated === []) {
            return response()->json([
                'success' => true,
                'message' => 'Tidak ada perubahan pada profil',
                'data' => (new ProfileResource($profile))->resolve($request),
            ]);
        }

        $nextViewMode = $validated['view_mode'] ?? $profile->view_mode;
        $nextHasCkd = array_key_exists('has_ckd', $validated) ? (bool) $validated['has_ckd'] : (bool) $profile->has_ckd;
        $nextWeight = array_key_exists('weight_kg', $validated) ? (float) $validated['weight_kg'] : (float) $profile->weight_kg;

        $this->validateGymGuardrails($validated, $nextViewMode, $nextHasCkd, $nextWeight);

        if (array_key_exists('conditions', $validated)) {
            $validated['conditions'] = array_values(array_unique($validated['conditions']));
        }
        if (array_key_exists('allergens', $validated)) {
            $validated['allergens'] = array_values(array_unique($validated['allergens']));
        }

        unset($validated['family_pdp_consent']);

        if ($nextViewMode === 'tampilan_simpel' && ! array_key_exists('large_text_enabled', $validated)) {
            $validated['large_text_enabled'] = true;
        }

        // Minor #15 fix: bersihkan manual_protein_target basi bila CKD aktif dan target lama melebihi cap 0.8 g/kgBB
        if ($nextHasCkd && ! array_key_exists('manual_protein_target', $validated) && $profile->manual_protein_target !== null) {
            $ckdCap = max(30, (int) round($nextWeight * 0.8));
            if ((int) $profile->manual_protein_target > $ckdCap) {
                $validated['manual_protein_target'] = null;
            }
        }

        $profile->fill($validated);
        $profile->recalculateAndSave();
        $profile->syncBackToUserIfPrimary();

        return response()->json([
            'success' => true,
            'message' => 'Profil berhasil diperbarui',
            'data' => (new ProfileResource($profile->refresh()))->resolve($request),
        ]);
    }

    public function destroy(Profile $profile): Response|JsonResponse
    {
        Gate::authorize('delete', $profile);

        if ($profile->is_primary) {
            return response()->json([
                'success' => false,
                'message' => 'Profil utama akun tidak dapat dihapus.',
                'errors' => [
                    'profile' => ['Profil utama wajib dipertahankan minimal 1 per akun.'],
                ],
            ], 422);
        }

        $profile->delete();

        return response()->noContent();
    }

    private function rules(bool $patch): array
    {
        $presence = $patch ? ['sometimes', 'required'] : ['required'];

        $rules = [
            'user_id' => ['missing'],
            'is_primary' => ['missing'],
            'name' => [...$presence, 'string', 'min:1', 'max:100'],
            'relationship' => ['sometimes', 'required', 'string', Rule::in(Profile::VALID_RELATIONSHIPS)],
            'view_mode' => ['sometimes', 'required', 'string', Rule::in(Profile::VALID_VIEW_MODES)],
            'gym_goal' => ['sometimes', 'nullable', 'string', Rule::in(Profile::VALID_GYM_GOALS)],
            'general_goal' => ['sometimes', 'string', Rule::in(Profile::VALID_GENERAL_GOALS)],
            'gym_pace' => ['sometimes', 'nullable', 'string', Rule::in(Profile::VALID_GYM_PACES)],
            'protein_ratio_per_kg' => ['sometimes', 'nullable', 'numeric', 'min:0.8', 'max:2.5'],
            'carb_fat_split' => ['sometimes', 'string', Rule::in(Profile::VALID_CARB_FAT_SPLITS)],
            'weight_kg' => [...$presence, 'numeric', 'min:25', 'max:250'],
            'height_cm' => [...$presence, 'numeric', 'min:100', 'max:230'],
            'age' => ['sometimes', 'required', 'integer', 'min:10', 'max:110'],
            'gender' => ['sometimes', 'required', 'string', 'in:male,female,L,P'],
            'activity_level' => ['sometimes', 'required', 'string', 'in:sedentary,light,moderate,active'],
            'conditions' => ['sometimes', 'array'],
            'conditions.*' => ['string', Rule::in(Profile::VALID_CONDITIONS)],
            'allergens' => ['sometimes', 'array'],
            'allergens.*' => ['string', Rule::in(Profile::VALID_ALLERGENS)],
            'uses_insulin' => ['sometimes', 'boolean'],
            'has_ckd' => ['sometimes', 'boolean'],
            'fluid_restriction' => ['sometimes', 'boolean'],
            'fasting_mode' => ['sometimes', 'boolean'],
            'large_text_enabled' => ['sometimes', 'boolean'],
            'hide_calories' => ['sometimes', 'boolean'],
            'gerd_bedtime' => ['sometimes', 'nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'manual_calorie_target' => ['sometimes', 'nullable', 'integer', 'min:1200', 'max:5000'],
            'manual_protein_target' => ['sometimes', 'nullable', 'integer', 'min:40', 'max:250'],
        ];

        if (! $patch) {
            $rules['family_pdp_consent'] = ['required', 'accepted'];
        }

        return $rules;
    }

    private function messages(): array
    {
        return [
            'user_id.missing' => 'Field user_id dilarang dikirim; pemilik ditetapkan otomatis oleh server.',
            'is_primary.missing' => 'Status profil utama dikelola otomatis oleh server.',
            'family_pdp_consent.required' => 'Persetujuan pengelolaan data sensitif keluarga (UU PDP Pasal 4 & 20) wajib dicentang.',
            'family_pdp_consent.accepted' => 'Persetujuan pengelolaan data sensitif keluarga (UU PDP Pasal 4 & 20) wajib bernilai true.',
            'manual_calorie_target.min' => 'Target kalori manual aman berada pada rentang 1200-5000 kkal.',
            'manual_calorie_target.max' => 'Target kalori manual aman berada pada rentang 1200-5000 kkal.',
            'manual_protein_target.min' => 'Target protein manual aman berada pada rentang 40-250 gram.',
            'manual_protein_target.max' => 'Target protein manual aman berada pada rentang 40-250 gram.',
        ];
    }

    private function validateGymGuardrails(array $validated, string $viewMode, bool $hasCkd, float $weightKg): void
    {
        $manualCal = $validated['manual_calorie_target'] ?? null;
        $manualPro = $validated['manual_protein_target'] ?? null;

        if (($manualCal !== null || $manualPro !== null) && $viewMode !== 'gym') {
            throw ValidationException::withMessages([
                'view_mode' => ['Target manual kalori/protein hanya tersedia pada mode Gym.'],
            ]);
        }

        if ($hasCkd && $manualPro !== null) {
            $ckdCap = max(30, (int) round($weightKg * 0.8));
            if ((int) $manualPro > $ckdCap) {
                throw ValidationException::withMessages([
                    'manual_protein_target' => ["Batas aman protein untuk kondisi CKD maksimal {$ckdCap}g (0.8 g/kgBB)."],
                ]);
            }
        }
    }
}
