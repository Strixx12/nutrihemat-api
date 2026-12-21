<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesProfileAccess;
use App\Http\Controllers\Controller;
use App\Http\Resources\FoodLogResource;
use App\Models\DailyNutrition;
use App\Models\Food;
use App\Models\FoodLog;
use App\Models\FoodModifier;
use App\Models\MealCheckEvent;
use App\Models\Profile;
use App\Models\User;
use App\Services\ClinicalGuardService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FoodLogController extends Controller
{
    use AuthorizesProfileAccess;

    public function __construct(private readonly ClinicalGuardService $guard) {}

    public function index(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->query('profile_id'));

        $validated = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ], [
            'date.date_format' => 'Format tanggal wajib YYYY-MM-DD (contoh: 2026-11-02).',
        ]);

        /** @var User $user */
        $user = $request->user();
        $date = $validated['date'] ?? now()->toDateString();

        $logs = FoodLog::with('food')
            ->where('user_id', $user->id)
            ->where('profile_id', $profile->id)
            ->whereDate('log_date', $date)
            ->orderBy('id')
            ->get();

        $summary = self::syncDailyNutrition($user, $date, $profile);
        $limits = $this->guard->resolveLimits($profile);

        // Kartu kondisional: "Mulai Segar Hari Ini" bila bolong >= 2 hari
        $lastPrevLog = FoodLog::where('user_id', $user->id)
            ->where('profile_id', $profile->id)
            ->whereDate('log_date', '<', $date)
            ->orderByDesc('log_date')
            ->first();

        $needsFreshStart = false;
        if ($logs->isEmpty() && $lastPrevLog) {
            $gapDays = Carbon::parse($lastPrevLog->log_date)->diffInDays(Carbon::parse($date));
            $needsFreshStart = $gapDays >= 2;
        }

        $hasCautionToday = $logs->contains(fn (FoodLog $l) => in_array($l->status_color, ['yellow', 'red'], true));
        $balancingCard = $hasCautionToday
            ? 'Sebagian asupan hari ini mendekati/melewati batas GGL. Pilih lauk kukus/rebus dan perbanyak sayur bening pada jam makan berikutnya.'
            : null;
        $firstBiteTip = $logs->isNotEmpty() ? $this->guard->buildFirstBiteTip($profile, $logs->last()?->food) : null;

        // v3.0 1 Slot Pesan Pintar (tidak pernah bertumpuk: fresh_start -> first_bite_tip -> balancing_card)
        $smartMessageSlot = null;
        if ($needsFreshStart) {
            $smartMessageSlot = [
                'type' => 'fresh_start',
                'title' => 'Mulai Segar Hari Ini',
                'message' => 'Mulai Segar Hari Ini — tidak perlu khawatir soal hari sebelumnya.',
                'requires_ack' => false,
            ];
        } elseif ($firstBiteTip !== null) {
            $smartMessageSlot = array_merge(['type' => 'first_bite_tip'], $firstBiteTip);
        } elseif ($balancingCard !== null) {
            $smartMessageSlot = [
                'type' => 'balancing_card',
                'title' => 'Saran Penyeimbang',
                'message' => $balancingCard,
                'requires_ack' => false,
            ];
        }

        return response()->json([
            'success' => true,
            'message' => 'Riwayat konsumsi harian berhasil diambil',
            'data' => [
                'profile_id' => $profile->id,
                'profile_name' => $profile->name,
                'date' => $date,
                'daily_nutrition' => [
                    'total_calories' => (float) $summary->total_calories,
                    'target_calories' => (int) $limits['daily_calorie_target'],
                    'calorie_status' => $summary->calorie_status,
                    'total_protein_g' => (float) $summary->total_protein,
                    'target_protein_g' => (int) $limits['daily_protein_target'],
                    'protein_status' => $summary->protein_status,
                    'total_carbs_g' => (float) $summary->total_carbs,
                    'total_fat_g' => (float) $summary->total_fat,
                    'total_sugar_g' => (float) $summary->total_sugar_g,
                    'limit_sugar_g' => (float) $limits['daily_sugar_limit_g'],
                    'total_sodium_mg' => (float) $summary->total_sodium_mg,
                    'limit_sodium_mg' => (float) $limits['daily_sodium_limit_mg'],
                    'total_saturated_fat_g' => (float) $summary->total_saturated_fat_g,
                    'limit_saturated_fat_g' => (float) $limits['daily_sat_fat_limit_g'],
                    'water_glasses' => (int) $summary->water_glasses,
                    'overall_status' => $summary->overall_status,
                ],
                'cards' => [
                    'water_tracker_visible' => ! $profile->fluid_restriction,
                    'fasting_badge_visible' => (bool) $profile->fasting_mode,
                    'needs_fresh_start_card' => $needsFreshStart,
                    'fresh_start_message' => $needsFreshStart ? 'Mulai Segar Hari Ini — tidak perlu khawatir soal hari sebelumnya.' : null,
                    'balancing_card' => $balancingCard,
                    'first_bite_tip' => $firstBiteTip,
                ],
                'smart_message_slot' => $smartMessageSlot,
                'logs' => FoodLogResource::collection($logs)->resolve($request),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));
        $isQuickAdd = (bool) $request->boolean('is_quick_add', false);

        if ($isQuickAdd && $profile->view_mode !== 'gym') {
            throw ValidationException::withMessages([
                'is_quick_add' => ['Fitur Quick Add (angka saja) hanya tersedia pada mode Gym.'],
            ]);
        }

        // Validasi ownership meal_check_event_id sebelum validasi lain (Standar Pertemuan 4 -> 403)
        $mealCheckEvent = null;
        if ($request->filled('meal_check_event_id')) {
            $mealCheckEvent = MealCheckEvent::find((int) $request->input('meal_check_event_id'));
            if ($mealCheckEvent && (int) $mealCheckEvent->user_id !== (int) $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak berhak menautkan event meal-check milik pengguna lain.',
                ], 403);
            }
        }

        $rules = [
            'user_id' => ['missing'],
            'meal_type' => ['required', 'string', Rule::in(FoodLog::VALID_MEAL_TYPES)],
            'log_date' => ['sometimes', 'date_format:Y-m-d'],
            'meal_check_event_id' => ['sometimes', 'nullable', 'integer', 'exists:meal_check_events,id'],
            'micro_swap_adopted' => ['sometimes', 'boolean'],
            'is_quick_add' => ['sometimes', 'boolean'],
        ];

        if ($isQuickAdd) {
            $rules = array_merge($rules, [
                'quick_add_name' => ['required', 'string', 'min:1', 'max:120'],
                'quick_add_type' => ['sometimes', 'string', 'in:suplemen_polos,makanan_biasa'],
                'quick_add_calories' => ['required', 'numeric', 'min:0', 'max:4000'],
                'quick_add_protein_g' => ['required', 'numeric', 'min:0', 'max:300'],
                'quick_add_carbs_g' => ['sometimes', 'numeric', 'min:0', 'max:500'],
                'quick_add_fat_g' => ['sometimes', 'numeric', 'min:0', 'max:300'],
                'quick_add_sugar_g' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:300'],
                'quick_add_sodium_mg' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:8000'],
                'quick_add_saturated_fat_g' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:150'],
                'serving_count' => ['sometimes', 'numeric', 'min:0.25', 'max:20'],
            ]);
        } else {
            $rules = array_merge($rules, [
                'food_id' => ['required', 'integer', 'exists:foods,id'],
                'serving_count' => ['required', 'numeric', 'min:0.5', 'max:20'],
                'preparation_code' => ['sometimes', 'nullable', 'string', 'max:40'],
                'cup_size' => ['sometimes', 'nullable', 'string', 'in:reguler,besar'],
                'modifiers' => ['sometimes', 'array'],
                'modifiers.*.code' => ['required_with:modifiers', 'string', 'exists:food_modifiers,code'],
                'modifiers.*.qty' => ['sometimes', 'integer', 'min:1', 'max:5'],
                'modifiers.*.level' => ['sometimes', 'nullable', 'string', 'max:40'],
            ]);
        }

        $validated = $request->validate($rules, [
            'user_id.missing' => 'Field user_id dilarang dikirim.',
            'food_id.required' => 'ID makanan (food_id) wajib diisi.',
            'food_id.exists' => 'Makanan tidak ditemukan di katalog master foods.',
            'serving_count.required' => 'Jumlah porsi (serving_count) wajib diisi.',
            'serving_count.min' => 'Jumlah porsi minimal 0.5.',
            'meal_type.required' => 'Waktu makan (meal_type) wajib diisi.',
            'meal_type.in' => 'Waktu makan harus salah satu dari: sarapan, makan_siang, makan_malam, camilan, sahur, berbuka, malam.',
            'log_date.date_format' => 'Format log_date wajib YYYY-MM-DD.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $date = $validated['log_date'] ?? now()->toDateString();

        $dailyBefore = DailyNutrition::where('user_id', $user->id)
            ->where('profile_id', $profile->id)
            ->whereDate('date', $date)
            ->first();

        $consumedBefore = $dailyBefore ? [
            'calories' => (float) $dailyBefore->total_calories,
            'protein_g' => (float) $dailyBefore->total_protein,
            'carbs_g' => (float) $dailyBefore->total_carbs,
            'fat_g' => (float) $dailyBefore->total_fat,
            'sugar_g' => (float) $dailyBefore->total_sugar_g,
            'sodium_mg' => (float) $dailyBefore->total_sodium_mg,
            'saturated_fat_g' => (float) $dailyBefore->total_saturated_fat_g,
        ] : [];

        $clinicalNotes = [];
        $firstBiteTip = null;

        if ($isQuickAdd) {
            $quickType = $validated['quick_add_type'] ?? 'makanan_biasa';
            $hasAllExplicitGgl = ($validated['quick_add_sugar_g'] ?? null) !== null
                && ($validated['quick_add_sodium_mg'] ?? null) !== null
                && ($validated['quick_add_saturated_fat_g'] ?? null) !== null;

            $sugar = (float) ($validated['quick_add_sugar_g'] ?? 0);
            $sodium = (float) ($validated['quick_add_sodium_mg'] ?? 0);
            $satFat = (float) ($validated['quick_add_saturated_fat_g'] ?? 0);
            $fat = (float) ($validated['quick_add_fat_g'] ?? 0);

            $quickEval = $this->guard->evaluateQuickAddGgl(
                $profile,
                [
                    'sugar_g' => $sugar,
                    'sodium_mg' => $sodium,
                    'saturated_fat_g' => $satFat,
                    'fat_g' => $fat,
                ],
                $consumedBefore,
                $quickType,
                $hasAllExplicitGgl
            );

            $clinicalNotes = $quickEval['clinical_notes'];

            $log = FoodLog::create([
                'user_id' => $user->id,
                'profile_id' => $profile->id,
                'food_id' => null,
                'serving_count' => (float) ($validated['serving_count'] ?? 1.0),
                'meal_type' => $validated['meal_type'],
                'total_calories' => (float) $validated['quick_add_calories'],
                'total_protein_g' => (float) $validated['quick_add_protein_g'],
                'total_carbs_g' => (float) ($validated['quick_add_carbs_g'] ?? 0),
                'total_fat_g' => $fat,
                'total_sugar_g' => $sugar,
                'total_sodium_mg' => $sodium,
                'total_saturated_fat_g' => $satFat,
                'status_color' => $quickEval['status_color'],
                'trigger_codes' => $quickEval['trigger_codes'],
                'is_quick_add' => true,
                'quick_add_name' => $validated['quick_add_name'],
                'quick_add_type' => $quickType,
                'quick_add_calories' => (float) $validated['quick_add_calories'],
                'quick_add_protein_g' => (float) $validated['quick_add_protein_g'],
                'quick_add_carbs_g' => (float) ($validated['quick_add_carbs_g'] ?? 0),
                'quick_add_fat_g' => $fat,
                'log_date' => $date,
            ]);
        } else {
            $food = Food::published()->find($validated['food_id']);
            if (! $food) {
                throw ValidationException::withMessages([
                    'food_id' => ['Makanan tidak tersedia atau sedang disembunyikan oleh kurator.'],
                ]);
            }

            $servings = (float) $validated['serving_count'];
            $prepCode = $validated['preparation_code'] ?? null;
            $cupSize = $validated['cup_size'] ?? null;
            $hasExplicitModKey = array_key_exists('modifiers', $validated);

            // Kompatibilitas v1: TIDAK auto-apply default modifiers saat key `modifiers` tidak dikirim
            $resolvedModifiers = ! empty($validated['modifiers'])
                ? $this->guard->validateAndResolveModifiers($validated['modifiers'])
                : [];

            $storedModifiers = array_map(fn (array $m) => [
                'code' => $m['modifier']->code,
                'qty' => $m['qty'],
                'level' => $m['level'],
            ], $resolvedModifiers);

            $eval = $this->guard->evaluatePlate($profile, [[
                'food' => $food,
                'serving_count' => $servings,
                'preparation_code' => $prepCode,
                'cup_size' => $cupSize,
                'modifiers' => $resolvedModifiers,
            ]], $consumedBefore, false);

            // Penghematan Jujur (hanya dihitung bila user eksplisit mengubah modifier / olahan)
            $savings = ($hasExplicitModKey || $prepCode !== null || $cupSize !== null)
                ? $this->guard->computeHonestSavings($food, $servings, $prepCode, $resolvedModifiers, $cupSize)
                : ['saved_sugar_g' => 0.0, 'saved_sodium_mg' => 0.0];

            $clinicalNotes = $eval['clinical_warnings'];
            $firstBiteTip = $this->guard->buildFirstBiteTip($profile, $food);

            $log = FoodLog::create([
                'user_id' => $user->id,
                'profile_id' => $profile->id,
                'food_id' => $food->id,
                'serving_count' => $servings,
                'meal_type' => $validated['meal_type'],
                'preparation_code' => $prepCode,
                'applied_modifiers' => $storedModifiers,
                'cup_size' => $cupSize,
                'total_calories' => $eval['plate_totals']['calories'],
                'total_protein_g' => $eval['plate_totals']['protein_g'],
                'total_carbs_g' => $eval['plate_totals']['carbs_g'],
                'total_fat_g' => $eval['plate_totals']['fat_g'],
                'total_sugar_g' => $eval['plate_totals']['sugar_g'],
                'total_sodium_mg' => $eval['plate_totals']['sodium_mg'],
                'total_saturated_fat_g' => $eval['plate_totals']['saturated_fat_g'],
                'saved_sugar_g' => $savings['saved_sugar_g'],
                'saved_sodium_mg' => $savings['saved_sodium_mg'],
                'status_color' => $eval['status_color'],
                'trigger_codes' => $eval['trigger_codes'],
                'is_quick_add' => false,
                'log_date' => $date,
            ]);
        }

        if ($mealCheckEvent && $request->boolean('micro_swap_adopted')) {
            $mealCheckEvent->update(['micro_swap_adopted' => true]);
        }

        self::syncDailyNutrition($user, $date, $profile);
        $log->load('food');

        return response()->json([
            'success' => true,
            'message' => 'Catatan konsumsi berhasil ditambahkan',
            'data' => array_merge((new FoodLogResource($log))->resolve($request), [
                'clinical_notes' => $clinicalNotes,
                'first_bite_tip' => $firstBiteTip,
            ]),
        ], 201);
    }

    public function update(Request $request, FoodLog $log): JsonResponse
    {
        Gate::authorize('update', $log);

        $validated = $request->validate([
            'user_id' => ['missing'],
            'profile_id' => ['sometimes', 'required', 'integer'],
            'serving_count' => ['sometimes', 'required', 'numeric', 'min:0.25', 'max:20'],
            'meal_type' => ['sometimes', 'required', 'string', Rule::in(FoodLog::VALID_MEAL_TYPES)],
            'log_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'preparation_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'cup_size' => ['sometimes', 'nullable', 'string', 'in:reguler,besar'],
        ], [
            'user_id.missing' => 'Field user_id dilarang dikirim.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $oldProfile = $log->profile ?? $user->primaryProfile();
        $oldDate = $log->log_date->format('Y-m-d');

        $targetProfile = array_key_exists('profile_id', $validated)
            ? $this->resolveAuthorizedProfile($request, $validated['profile_id'])
            : $oldProfile;

        if ($log->is_quick_add && $targetProfile->view_mode !== 'gym') {
            throw ValidationException::withMessages([
                'profile_id' => ['Catatan Quick Add hanya dapat dipindahkan ke profil dengan mode Gym.'],
            ]);
        }

        $log->fill(array_merge($validated, ['profile_id' => $targetProfile->id]));
        $targetDate = $log->log_date->format('Y-m-d');

        // Hitung konsumsi log lain pada tanggal & profil target agar konteks saldo harian tidak hilang
        $otherLogs = FoodLog::with('food')
            ->where('user_id', $user->id)
            ->where('profile_id', $targetProfile->id)
            ->whereDate('log_date', $targetDate)
            ->where('id', '!=', $log->id)
            ->get();

        $consumedOther = [
            'calories' => 0.0,
            'protein_g' => 0.0,
            'carbs_g' => 0.0,
            'fat_g' => 0.0,
            'sugar_g' => 0.0,
            'sodium_mg' => 0.0,
            'saturated_fat_g' => 0.0,
        ];
        foreach ($otherLogs as $oLog) {
            $s = (float) $oLog->serving_count;
            $consumedOther['calories'] += $oLog->total_calories !== null
                ? (float) $oLog->total_calories
                : ($oLog->is_quick_add ? (float) ($oLog->quick_add_calories ?? 0) : ($oLog->food?->calorie_kcal ?? 0) * $s);
            $consumedOther['protein_g'] += $oLog->total_protein_g !== null
                ? (float) $oLog->total_protein_g
                : ($oLog->is_quick_add ? (float) ($oLog->quick_add_protein_g ?? 0) : ($oLog->food?->protein_g ?? 0) * $s);
            $consumedOther['carbs_g'] += $oLog->total_carbs_g !== null
                ? (float) $oLog->total_carbs_g
                : ($oLog->is_quick_add ? (float) ($oLog->quick_add_carbs_g ?? 0) : ($oLog->food?->carbs_g ?? 0) * $s);
            $consumedOther['fat_g'] += $oLog->total_fat_g !== null
                ? (float) $oLog->total_fat_g
                : ($oLog->is_quick_add ? (float) ($oLog->quick_add_fat_g ?? 0) : ($oLog->food?->fat_g ?? 0) * $s);
            $consumedOther['sugar_g'] += (float) $oLog->total_sugar_g;
            $consumedOther['sodium_mg'] += (float) $oLog->total_sodium_mg;
            $consumedOther['saturated_fat_g'] += (float) $oLog->total_saturated_fat_g;
        }

        // Hitung ulang nutrisi & status dalam konteks saldo harian
        if ($log->is_quick_add) {
            $quickEval = $this->guard->evaluateQuickAddGgl(
                $targetProfile,
                [
                    'sugar_g' => (float) $log->total_sugar_g,
                    'sodium_mg' => (float) $log->total_sodium_mg,
                    'saturated_fat_g' => (float) $log->total_saturated_fat_g,
                    'fat_g' => (float) ($log->quick_add_fat_g ?? 0),
                ],
                $consumedOther,
                (string) ($log->quick_add_type ?? 'makanan_biasa'),
                ! in_array('ggl_unverified_quick_add', (array) ($log->trigger_codes ?? []), true)
            );
            $log->status_color = $quickEval['status_color'];
            $log->trigger_codes = $quickEval['trigger_codes'];
        } elseif ($log->food) {
            $resolvedModifiers = ! empty($log->applied_modifiers)
                ? $this->guard->validateAndResolveModifiers((array) $log->applied_modifiers)
                : [];

            $eval = $this->guard->evaluatePlate($targetProfile, [[
                'food' => $log->food,
                'serving_count' => (float) $log->serving_count,
                'preparation_code' => $log->preparation_code,
                'cup_size' => $log->cup_size,
                'modifiers' => $resolvedModifiers,
            ]], $consumedOther, false);

            $savings = (! empty($log->applied_modifiers) || $log->preparation_code !== null || $log->cup_size !== null)
                ? $this->guard->computeHonestSavings($log->food, (float) $log->serving_count, $log->preparation_code, $resolvedModifiers, $log->cup_size)
                : ['saved_sugar_g' => 0.0, 'saved_sodium_mg' => 0.0];

            $log->total_calories = $eval['plate_totals']['calories'];
            $log->total_protein_g = $eval['plate_totals']['protein_g'];
            $log->total_carbs_g = $eval['plate_totals']['carbs_g'];
            $log->total_fat_g = $eval['plate_totals']['fat_g'];
            $log->total_sugar_g = $eval['plate_totals']['sugar_g'];
            $log->total_sodium_mg = $eval['plate_totals']['sodium_mg'];
            $log->total_saturated_fat_g = $eval['plate_totals']['saturated_fat_g'];
            $log->saved_sugar_g = $savings['saved_sugar_g'];
            $log->saved_sodium_mg = $savings['saved_sodium_mg'];
            $log->status_color = $eval['status_color'];
            $log->trigger_codes = $eval['trigger_codes'];
        }

        $log->save();

        $newDate = $log->log_date->format('Y-m-d');
        self::syncDailyNutrition($user, $oldDate, $oldProfile);
        if ($oldProfile->id !== $targetProfile->id || $oldDate !== $newDate) {
            self::syncDailyNutrition($user, $newDate, $targetProfile);
        }

        $log->load('food');

        return response()->json([
            'success' => true,
            'message' => 'Catatan konsumsi berhasil diperbarui',
            'data' => (new FoodLogResource($log))->resolve($request),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $log = FoodLog::find($id);

        if (! $log) {
            return response()->json([
                'success' => false,
                'message' => "Catatan konsumsi dengan ID {$id} tidak ditemukan.",
            ], 404);
        }

        Gate::authorize('delete', $log);

        $date = $log->log_date->format('Y-m-d');
        $profile = $log->profile ?? $user->primaryProfile();
        $log->delete();

        self::syncDailyNutrition($user, $date, $profile);

        return response()->json([
            'success' => true,
            'message' => 'Catatan konsumsi berhasil dihapus',
            'data' => [
                'deleted_log_id' => $id,
                'log_date' => $date,
            ],
        ]);
    }

    public function updateWater(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));

        if ($profile->fluid_restriction) {
            throw ValidationException::withMessages([
                'fluid_restriction' => ['Profil ini memiliki batasan cairan dokter; pelacak target air otomatis dinonaktifkan demi keamanan Anda.'],
            ]);
        }

        $validated = $request->validate([
            'user_id' => ['missing'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'delta' => ['sometimes', 'integer', 'min:-10', 'max:10'],
            'water_glasses' => ['sometimes', 'integer', 'min:0', 'max:30'],
        ], [
            'user_id.missing' => 'Field user_id dilarang dikirim.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $date = $validated['date'] ?? now()->toDateString();

        $summary = self::syncDailyNutrition($user, $date, $profile);

        $nextGlasses = array_key_exists('water_glasses', $validated)
            ? (int) $validated['water_glasses']
            : max(0, min(30, (int) $summary->water_glasses + (int) ($validated['delta'] ?? 1)));

        $summary->water_glasses = $nextGlasses;
        $summary->save();

        return response()->json([
            'success' => true,
            'message' => 'Catatan minum air berhasil diperbarui',
            'data' => [
                'profile_id' => $profile->id,
                'date' => $date,
                'water_glasses' => (int) $summary->water_glasses,
            ],
        ]);
    }

    public static function syncDailyNutrition(User $user, string $date, ?Profile $profile = null): DailyNutrition
    {
        $profile ??= $user->primaryProfile();

        $logs = FoodLog::with('food')
            ->where('user_id', $user->id)
            ->where('profile_id', $profile->id)
            ->whereDate('log_date', $date)
            ->get();

        $calories = 0.0;
        $protein = 0.0;
        $carbs = 0.0;
        $fat = 0.0;
        $sugar = 0.0;
        $sodium = 0.0;
        $satFat = 0.0;
        $hasRed = false;
        $hasYellow = false;

        foreach ($logs as $log) {
            if ($log->total_calories !== null) {
                $calories += (float) $log->total_calories;
                $protein += (float) ($log->total_protein_g ?? 0);
                $carbs += (float) ($log->total_carbs_g ?? 0);
                $fat += (float) ($log->total_fat_g ?? 0);
            } elseif ($log->is_quick_add) {
                $calories += (float) ($log->quick_add_calories ?? 0);
                $protein += (float) ($log->quick_add_protein_g ?? 0);
                $carbs += (float) ($log->quick_add_carbs_g ?? 0);
                $fat += (float) ($log->quick_add_fat_g ?? 0);
            } elseif ($log->food) {
                $s = (float) $log->serving_count;
                $calories += $log->food->calorie_kcal * $s;
                $protein += $log->food->protein_g * $s;
                $carbs += $log->food->carbs_g * $s;
                $fat += $log->food->fat_g * $s;
            }

            $sugar += (float) $log->total_sugar_g;
            $sodium += (float) $log->total_sodium_mg;
            $satFat += (float) $log->total_saturated_fat_g;

            if ($log->status_color === 'red') {
                $hasRed = true;
            } elseif ($log->status_color === 'yellow') {
                $hasYellow = true;
            }
        }

        $calorieTarget = max(1, (float) $profile->daily_calorie_target);
        $proteinTarget = max(1, (float) $profile->daily_protein_target);

        $calorieStatus = match (true) {
            $calories >= $calorieTarget * 0.9 && $calories <= $calorieTarget * 1.15 => 'SEIMBANG',
            $calories > $calorieTarget * 1.15 => 'SURPLUS_KALORI',
            default => 'DEFISIT_KALORI',
        };

        $proteinRatio = $protein / $proteinTarget;
        $proteinStatus = match (true) {
            $proteinRatio >= 1.0 => 'PROTEIN_TERPENUHI',
            $proteinRatio >= 0.75 => 'DEFISIT_PROTEIN_RINGAN',
            $proteinRatio >= 0.40 => 'DEFISIT_PROTEIN_SEDANG',
            default => 'DEFISIT_PROTEIN_BERAT',
        };

        $sugarLimit = max(1.0, (float) $profile->daily_sugar_limit_g);
        $sodiumLimit = max(1.0, (float) $profile->daily_sodium_limit_mg);
        $satFatLimit = max(1.0, (float) $profile->daily_sat_fat_limit_g);
        $hasClinicalCondition = ! empty((array) ($profile->conditions ?? [])) || (bool) $profile->uses_insulin;

        $overallStatus = 'green';
        if ($profile->has_ckd && ! $hasRed) {
            $overallStatus = 'neutral';
        } elseif ($hasRed || $sugar > $sugarLimit || $sodium > $sodiumLimit || $satFat > $satFatLimit) {
            $overallStatus = $hasClinicalCondition ? 'red' : 'yellow';
        } elseif ($hasYellow || $sugar >= $sugarLimit * 0.75 || $sodium >= $sodiumLimit * 0.75 || $satFat >= $satFatLimit * 0.75) {
            $overallStatus = 'yellow';
        }

        $existing = DailyNutrition::where('user_id', $user->id)
            ->where('profile_id', $profile->id)
            ->whereDate('date', $date)
            ->first();

        return DailyNutrition::updateOrCreate(
            ['user_id' => $user->id, 'profile_id' => $profile->id, 'date' => $date],
            [
                'total_calories' => round($calories, 1),
                'total_protein' => round($protein, 1),
                'total_carbs' => round($carbs, 1),
                'total_fat' => round($fat, 1),
                'total_sugar_g' => round($sugar, 1),
                'total_sodium_mg' => round($sodium, 1),
                'total_saturated_fat_g' => round($satFat, 1),
                'water_glasses' => (int) ($existing?->water_glasses ?? 0),
                'calorie_status' => $calorieStatus,
                'protein_status' => $proteinStatus,
                'overall_status' => $overallStatus,
            ]
        );
    }
}
