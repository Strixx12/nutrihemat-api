<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'weight_kg',
        'height_cm',
        'age',
        'gender',
        'activity_level',
        'daily_calorie_target',
        'daily_protein_target',
        'non_samd_consent_at',
        'pdp_consent_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'weight_kg' => 'float',
            'height_cm' => 'float',
            'age' => 'integer',
            'daily_calorie_target' => 'integer',
            'daily_protein_target' => 'integer',
            'non_samd_consent_at' => 'datetime',
            'pdp_consent_at' => 'datetime',
        ];
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(Profile::class);
    }

    public function primaryProfile(): Profile
    {
        return $this->ensurePrimaryProfile();
    }

    public function ensurePrimaryProfile(array $overrides = []): Profile
    {
        $existing = $this->profiles()->where('is_primary', true)->first();
        if ($existing) {
            return $existing;
        }

        $baseAttributes = array_merge([
            'name' => $this->name,
            'relationship' => 'self',
            'is_primary' => true,
            'view_mode' => 'simpel_harian',
            'gym_goal' => null,
            'weight_kg' => (float) ($this->weight_kg ?: 60.0),
            'height_cm' => (float) ($this->height_cm ?: 165.0),
            'age' => (int) ($this->age ?: 21),
            'gender' => (string) ($this->gender ?: 'male'),
            'activity_level' => (string) ($this->activity_level ?: 'moderate'),
            'conditions' => [],
            'allergens' => [],
            'uses_insulin' => false,
            'has_ckd' => false,
            'fluid_restriction' => false,
            'fasting_mode' => false,
        ], $overrides);

        $computed = Profile::calculateTargetsAndLimits($baseAttributes);

        // Preserve explicit seeded/v1 targets when primary profile has no clinical override
        if (
            empty($overrides['view_mode'])
            && empty($overrides['has_ckd'])
            && $this->daily_calorie_target > 0
            && $this->daily_protein_target > 0
        ) {
            $computed['daily_calorie_target'] = (int) $this->daily_calorie_target;
            $computed['daily_protein_target'] = (int) $this->daily_protein_target;
        }

        return $this->profiles()->create(array_merge($baseAttributes, $computed));
    }

    public function foodLogs(): HasMany
    {
        return $this->hasMany(FoodLog::class);
    }

    public function dailyNutritions(): HasMany
    {
        return $this->hasMany(DailyNutrition::class);
    }

    public function mlRecommendations(): HasMany
    {
        return $this->hasMany(MlRecommendation::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(ProfileFavorite::class);
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(FoodFeedback::class);
    }

    public function mealCheckEvents(): HasMany
    {
        return $this->hasMany(MealCheckEvent::class);
    }

    /**
     * Hitung target kalori (BMR & TDEE Mifflin-St Jeor) dan target protein harian.
     *
     * @return array{daily_calorie_target: int, daily_protein_target: int}
     */
    public static function calculateNutritionTargets(
        float $weightKg,
        float $heightCm,
        int $age = 21,
        string $gender = 'male',
        string $activityLevel = 'moderate'
    ): array {
        $isFemale = in_array(strtolower($gender), ['female', 'p', 'perempuan'], true);
        $bmr = (10 * $weightKg) + (6.25 * $heightCm) - (5 * $age) + ($isFemale ? -161 : 5);

        $multiplier = match (strtolower($activityLevel)) {
            'sedentary' => 1.2,
            'light' => 1.375,
            'active' => 1.725,
            default => 1.55,
        };

        $proteinMultiplier = match (strtolower($activityLevel)) {
            'active' => 1.2,
            default => 1.0,
        };

        return [
            'daily_calorie_target' => max(1200, (int) round($bmr * $multiplier)),
            'daily_protein_target' => max(40, (int) round($weightKg * $proteinMultiplier)),
        ];
    }
}
