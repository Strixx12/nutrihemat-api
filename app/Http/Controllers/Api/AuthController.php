<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'weight_kg' => ['sometimes', 'numeric', 'min:25', 'max:250'],
            'height_cm' => ['sometimes', 'numeric', 'min:100', 'max:230'],
            'age' => ['sometimes', 'integer', 'min:10', 'max:110'],
            'gender' => ['sometimes', 'string', 'in:male,female,L,P'],
            'activity_level' => ['sometimes', 'string', 'in:sedentary,light,moderate,active'],
            'view_mode' => ['sometimes', 'string', Rule::in(Profile::VALID_VIEW_MODES)],
            'gym_goal' => ['sometimes', 'nullable', 'string', Rule::in(Profile::VALID_GYM_GOALS)],
            'general_goal' => ['sometimes', 'string', Rule::in(Profile::VALID_GENERAL_GOALS)],
            'gym_pace' => ['sometimes', 'nullable', 'string', Rule::in(Profile::VALID_GYM_PACES)],
            'protein_ratio_per_kg' => ['sometimes', 'nullable', 'numeric', 'min:0.8', 'max:2.5'],
            'carb_fat_split' => ['sometimes', 'string', Rule::in(Profile::VALID_CARB_FAT_SPLITS)],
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
            'non_samd_consent' => ['sometimes', 'boolean'],
            'pdp_consent' => ['sometimes', 'boolean'],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal terdiri dari 8 karakter.',
            'weight_kg.required' => 'Berat badan (weight_kg) wajib diisi.',
            'height_cm.required' => 'Tinggi badan (height_cm) wajib diisi.',
        ]);

        $weightKg = (float) ($validated['weight_kg'] ?? 60.0);
        $heightCm = (float) ($validated['height_cm'] ?? 165.0);
        $age = (int) ($validated['age'] ?? 21);
        $gender = $validated['gender'] ?? 'male';
        $activityLevel = $validated['activity_level'] ?? 'moderate';

        $targets = User::calculateNutritionTargets(
            $weightKg,
            $heightCm,
            $age,
            $gender,
            $activityLevel
        );

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'user',
            'weight_kg' => $weightKg,
            'height_cm' => $heightCm,
            'age' => $age,
            'gender' => $gender,
            'activity_level' => $activityLevel,
            'non_samd_consent_at' => ! empty($validated['non_samd_consent']) ? now() : null,
            'pdp_consent_at' => ! empty($validated['pdp_consent']) ? now() : null,
            ...$targets,
        ]);

        $viewMode = $validated['view_mode'] ?? 'simpel_harian';
        $primary = $user->ensurePrimaryProfile([
            'view_mode' => $viewMode,
            'gym_goal' => $validated['gym_goal'] ?? null,
            'general_goal' => $validated['general_goal'] ?? 'maintain',
            'gym_pace' => $validated['gym_pace'] ?? null,
            'protein_ratio_per_kg' => $validated['protein_ratio_per_kg'] ?? null,
            'carb_fat_split' => $validated['carb_fat_split'] ?? 'balanced',
            'conditions' => array_values(array_unique($validated['conditions'] ?? [])),
            'allergens' => array_values(array_unique($validated['allergens'] ?? [])),
            'uses_insulin' => (bool) ($validated['uses_insulin'] ?? false),
            'has_ckd' => (bool) ($validated['has_ckd'] ?? false),
            'fluid_restriction' => (bool) ($validated['fluid_restriction'] ?? false),
            'fasting_mode' => (bool) ($validated['fasting_mode'] ?? false),
            'large_text_enabled' => array_key_exists('large_text_enabled', $validated) ? (bool) $validated['large_text_enabled'] : ($viewMode === 'tampilan_simpel'),
            'hide_calories' => (bool) ($validated['hide_calories'] ?? false),
            'gerd_bedtime' => $validated['gerd_bedtime'] ?? null,
        ]);
        $primary->syncBackToUserIfPrimary();

        $token = $user->createToken('sanctum_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registrasi pengguna berhasil',
            'data' => [
                'user' => $this->formatUser($user->refresh()),
                'primary_profile_id' => $primary->id,
                'profiles_count' => $user->profiles()->count(),
                'token_type' => 'Bearer',
                'token' => $token,
            ],
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah.',
            ], 401);
        }

        $primary = $user->ensurePrimaryProfile();
        $token = $user->createToken('sanctum_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data' => [
                'user' => $this->formatUser($user),
                'primary_profile_id' => $primary->id,
                'profiles_count' => $user->profiles()->count(),
                'token_type' => 'Bearer',
                'token' => $token,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $primary = $user->ensurePrimaryProfile();

        return response()->json([
            'success' => true,
            'message' => 'Data profil pengguna berhasil diambil',
            'data' => array_merge($this->formatUser($user, true), [
                'primary_profile_id' => $primary->id,
                'profiles_count' => $user->profiles()->count(),
            ]),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'user_id' => ['missing'],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'weight_kg' => ['sometimes', 'required', 'numeric', 'min:25', 'max:250'],
            'height_cm' => ['sometimes', 'required', 'numeric', 'min:100', 'max:230'],
            'age' => ['sometimes', 'required', 'integer', 'min:10', 'max:110'],
            'gender' => ['sometimes', 'required', 'string', 'in:male,female,L,P'],
            'activity_level' => ['sometimes', 'required', 'string', 'in:sedentary,light,moderate,active'],
        ], [
            'user_id.missing' => 'Field user_id dilarang dikirim.',
        ]);

        $user->fill($validated);
        $user->save();

        // Sinkronisasi dua arah dengan Primary Profile (CKD cap & target Gym tetap dihormati!)
        $primary = $user->ensurePrimaryProfile();
        $primary->fill(array_intersect_key($validated, array_flip([
            'name',
            'weight_kg',
            'height_cm',
            'age',
            'gender',
            'activity_level',
        ])));
        $primary->recalculateAndSave();
        $primary->syncBackToUserIfPrimary();

        return response()->json([
            'success' => true,
            'message' => 'Profil fisik dan target gizi berhasil diperbarui',
            'data' => array_merge($this->formatUser($user->refresh(), true), [
                'primary_profile_id' => $primary->id,
            ]),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        } else {
            $user->tokens()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil, token Sanctum telah dicabut',
        ]);
    }

    private function formatUser(User $user, bool $detailed = false): array
    {
        $base = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'weight_kg' => (float) $user->weight_kg,
            'height_cm' => (float) $user->height_cm,
            'daily_calorie_target' => (int) $user->daily_calorie_target,
            'daily_protein_target' => (int) $user->daily_protein_target,
        ];

        if ($detailed) {
            $base['age'] = (int) $user->age;
            $base['gender'] = $user->gender;
            $base['activity_level'] = $user->activity_level;
            $base['non_samd_consent_at'] = $user->non_samd_consent_at?->toIso8601String();
            $base['pdp_consent_at'] = $user->pdp_consent_at?->toIso8601String();
        }

        return $base;
    }
}
