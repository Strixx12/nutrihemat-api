<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Profile extends Model
{
    public const VALID_VIEW_MODES = ['simpel_harian', 'gym', 'tampilan_simpel'];

    public const VALID_GYM_GOALS = ['deficit', 'surplus', 'maintenance'];

    public const VALID_GENERAL_GOALS = ['maintain', 'lose_slow', 'gain'];

    public const VALID_GYM_PACES = ['santai', 'fokus', 'bersih', 'cepat'];

    public const VALID_CARB_FAT_SPLITS = ['balanced', 'high_carb', 'low_carb'];

    public const VALID_RELATIONSHIPS = ['self', 'parent', 'spouse', 'child', 'other'];

    public const VALID_CONDITIONS = ['diabetes', 'hipertensi', 'kolesterol', 'asam_urat', 'gerd'];

    public const VALID_ALLERGENS = [
        'ikan',
        'krustasea_udang_ebi',
        'moluska',
        'kacang_tanah',
        'kedelai',
        'kacang_pohon',
        'gluten_gandum',
        'telur',
        'susu',
        'sulfit',
    ];

    protected $fillable = [
        'user_id',
        'name',
        'relationship',
        'is_primary',
        'view_mode',
        'gym_goal',
        'general_goal',
        'gym_pace',
        'protein_ratio_per_kg',
        'carb_fat_split',
        'weight_kg',
        'height_cm',
        'age',
        'gender',
        'activity_level',
        'conditions',
        'allergens',
        'uses_insulin',
        'has_ckd',
        'fluid_restriction',
        'fasting_mode',
        'large_text_enabled',
        'hide_calories',
        'gerd_bedtime',
        'family_pdp_consent_at',
        'daily_calorie_target',
        'daily_protein_target',
        'daily_sugar_limit_g',
        'daily_sodium_limit_mg',
        'daily_fat_limit_g',
        'daily_sat_fat_limit_g',
        'manual_calorie_target',
        'manual_protein_target',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'is_primary' => 'boolean',
            'weight_kg' => 'float',
            'height_cm' => 'float',
            'age' => 'integer',
            'conditions' => 'array',
            'allergens' => 'array',
            'uses_insulin' => 'boolean',
            'has_ckd' => 'boolean',
            'fluid_restriction' => 'boolean',
            'fasting_mode' => 'boolean',
            'protein_ratio_per_kg' => 'float',
            'large_text_enabled' => 'boolean',
            'hide_calories' => 'boolean',
            'family_pdp_consent_at' => 'datetime',
            'daily_calorie_target' => 'integer',
            'daily_protein_target' => 'integer',
            'daily_sugar_limit_g' => 'float',
            'daily_sodium_limit_mg' => 'float',
            'daily_fat_limit_g' => 'float',
            'daily_sat_fat_limit_g' => 'float',
            'manual_calorie_target' => 'integer',
            'manual_protein_target' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function foodLogs(): HasMany
    {
        return $this->hasMany(FoodLog::class);
    }

    public function dailyNutritions(): HasMany
    {
        return $this->hasMany(DailyNutrition::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(ProfileFavorite::class);
    }

    public function mealCheckEvents(): HasMany
    {
        return $this->hasMany(MealCheckEvent::class);
    }

    /**
     * Hitung target kalori/protein & batas GGL harian (Strictest Safe Constraint Wins).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, NutritionGuideline>|null  $guidelinesMap
     * @return array{
     *     daily_calorie_target: int,
     *     daily_protein_target: int,
     *     daily_sugar_limit_g: float,
     *     daily_sodium_limit_mg: float,
     *     daily_fat_limit_g: float,
     *     daily_sat_fat_limit_g: float
     * }
     */
    public static function calculateTargetsAndLimits(array $attributes, ?array $guidelinesMap = null): array
    {
        $weightKg = (float) ($attributes['weight_kg'] ?? 60.0);
        $heightCm = (float) ($attributes['height_cm'] ?? 165.0);
        $age = (int) ($attributes['age'] ?? 21);
        $gender = (string) ($attributes['gender'] ?? 'male');
        $activityLevel = (string) ($attributes['activity_level'] ?? 'moderate');
        $viewMode = (string) ($attributes['view_mode'] ?? 'simpel_harian');
        $gymGoal = $attributes['gym_goal'] ?? null;
        $generalGoal = (string) ($attributes['general_goal'] ?? 'maintain');
        $gymPace = $attributes['gym_pace'] ?? null;
        $proteinRatio = isset($attributes['protein_ratio_per_kg']) ? (float) $attributes['protein_ratio_per_kg'] : null;
        $conditions = array_values(array_unique((array) ($attributes['conditions'] ?? [])));
        $hasCkd = (bool) ($attributes['has_ckd'] ?? false);
        $usesInsulin = (bool) ($attributes['uses_insulin'] ?? false);
        $manualCal = isset($attributes['manual_calorie_target']) ? (int) $attributes['manual_calorie_target'] : null;
        $manualPro = isset($attributes['manual_protein_target']) ? (int) $attributes['manual_protein_target'] : null;

        $base = User::calculateNutritionTargets($weightKg, $heightCm, $age, $gender, $activityLevel);
        $calories = $base['daily_calorie_target'];
        $protein = $base['daily_protein_target'];

        if ($viewMode === 'simpel_harian') {
            $calories = match ($generalGoal) {
                'lose_slow' => max(1200, $calories - 250),
                'gain' => $calories + 250,
                default => $calories,
            };
        } elseif ($viewMode === 'gym') {
            $calories = match ($gymGoal) {
                'deficit' => max(1200, $calories - match ($gymPace) {
                    'santai' => 300,
                    'fokus' => 500,
                    default => 350,
                }),
                'surplus' => $calories + match ($gymPace) {
                    'bersih' => 250,
                    'cepat' => 400,
                    default => 300,
                },
                default => $calories,
            };

            if ($proteinRatio !== null) {
                $protein = max(40, (int) round($weightKg * $proteinRatio));
            } else {
                $protein = match ($gymGoal) {
                    'deficit' => max(40, (int) round($weightKg * 1.6)),
                    'surplus' => max(40, (int) round($weightKg * 1.8)),
                    default => max(40, (int) round($weightKg * 1.4)),
                };
            }

            if ($manualCal !== null) {
                $calories = $manualCal;
            }
            if ($manualPro !== null) {
                $protein = $manualPro;
            }
        }

        // CKD Guardrail (KDIGO 2024): target protein selalu dikunci konservatif 0.8 g/kgBB
        if ($hasCkd) {
            $ckdCap = max(30, (int) round($weightKg * 0.8));
            $protein = min($protein, $ckdCap);
        }

        if ($guidelinesMap === null && Schema::hasTable('nutrition_guidelines')) {
            $guidelinesMap = NutritionGuideline::all()->keyBy('code')->all();
        }

        $general = $guidelinesMap['umum_permenkes_30_2013'] ?? null;
        $sugarLimit = (float) ($general?->sugar_limit_g ?? 50.0);
        $sodiumLimit = (float) ($general?->sodium_limit_mg ?? 2000.0);
        $fatLimit = (float) ($general?->fat_limit_g ?? 67.0);
        $satFatLimit = 20.0;

        if (in_array('diabetes', $conditions, true) || $usesInsulin) {
            $dmLimit = (float) (($guidelinesMap['diabetes_perkeni'] ?? null)?->sugar_limit_g ?? 25.0);
            if ($usesInsulin) {
                $insLimit = (float) (($guidelinesMap['insulin_3j'] ?? null)?->sugar_limit_g ?? 25.0);
                $dmLimit = min($dmLimit, $insLimit);
            }
            $sugarLimit = min($sugarLimit, $dmLimit);
        }

        if (in_array('hipertensi', $conditions, true) || $hasCkd) {
            $htLimit = (float) (($guidelinesMap['hipertensi_dash'] ?? null)?->sodium_limit_mg ?? 1500.0);
            if ($hasCkd) {
                $ckdNaLimit = (float) (($guidelinesMap['ckd_kdigo_2024'] ?? null)?->sodium_limit_mg ?? 1500.0);
                $htLimit = min($htLimit, $ckdNaLimit);
            }
            $sodiumLimit = min($sodiumLimit, $htLimit);
        }

        if (in_array('kolesterol', $conditions, true)) {
            $satPct = (float) (($guidelinesMap['kolesterol_perki'] ?? null)?->saturated_fat_pct ?? 7.0);
            $cholSatLimit = round(($calories * ($satPct / 100)) / 9, 1);
            $satFatLimit = min($satFatLimit, $cholSatLimit);
        }

        return [
            'daily_calorie_target' => $calories,
            'daily_protein_target' => $protein,
            'daily_sugar_limit_g' => round($sugarLimit, 1),
            'daily_sodium_limit_mg' => round($sodiumLimit, 1),
            'daily_fat_limit_g' => round($fatLimit, 1),
            'daily_sat_fat_limit_g' => round($satFatLimit, 1),
        ];
    }

    public function recalculateAndSave(?array $guidelinesMap = null): self
    {
        $computed = self::calculateTargetsAndLimits($this->toArray(), $guidelinesMap);
        $this->fill($computed);
        $this->save();

        return $this;
    }

    public function syncBackToUserIfPrimary(): void
    {
        if (! $this->is_primary || ! $this->user) {
            return;
        }

        $this->user->fill([
            'weight_kg' => $this->weight_kg,
            'height_cm' => $this->height_cm,
            'age' => $this->age,
            'gender' => $this->gender,
            'activity_level' => $this->activity_level,
            'daily_calorie_target' => $this->daily_calorie_target,
            'daily_protein_target' => $this->daily_protein_target,
        ])->save();
    }
}
