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
        ];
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
