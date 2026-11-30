<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'weight_kg' => ['required', 'numeric', 'min:25', 'max:250'],
            'height_cm' => ['required', 'numeric', 'min:100', 'max:230'],
            'age' => ['sometimes', 'integer', 'min:10', 'max:100'],
            'gender' => ['sometimes', 'string', 'in:male,female,L,P'],
            'activity_level' => ['sometimes', 'string', 'in:sedentary,light,moderate,active'],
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

        $age = (int) ($validated['age'] ?? 21);
        $gender = $validated['gender'] ?? 'male';
        $activityLevel = $validated['activity_level'] ?? 'moderate';

        $targets = User::calculateNutritionTargets(
            (float) $validated['weight_kg'],
            (float) $validated['height_cm'],
            $age,
            $gender,
            $activityLevel
        );

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'user',
            'weight_kg' => $validated['weight_kg'],
            'height_cm' => $validated['height_cm'],
            'age' => $age,
            'gender' => $gender,
            'activity_level' => $activityLevel,
            ...$targets,
        ]);

        $token = $user->createToken('sanctum_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registrasi pengguna berhasil',
            'data' => [
                'user' => $this->formatUser($user),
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

        $token = $user->createToken('sanctum_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data' => [
                'user' => $this->formatUser($user),
                'token_type' => 'Bearer',
                'token' => $token,
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Data profil pengguna berhasil diambil',
            'data' => $this->formatUser($request->user(), true),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'weight_kg' => ['sometimes', 'required', 'numeric', 'min:25', 'max:250'],
            'height_cm' => ['sometimes', 'required', 'numeric', 'min:100', 'max:230'],
            'age' => ['sometimes', 'required', 'integer', 'min:10', 'max:100'],
            'gender' => ['sometimes', 'required', 'string', 'in:male,female,L,P'],
            'activity_level' => ['sometimes', 'required', 'string', 'in:sedentary,light,moderate,active'],
        ]);

        $user->fill($validated);

        $targets = User::calculateNutritionTargets(
            (float) $user->weight_kg,
            (float) $user->height_cm,
            (int) $user->age,
            (string) $user->gender,
            (string) $user->activity_level
        );

        $user->fill($targets);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Profil fisik dan target gizi berhasil diperbarui',
            'data' => $this->formatUser($user->refresh(), true),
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
        }

        return $base;
    }
}
