<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyNutrition extends Model
{
    protected $table = 'daily_nutrition';

    protected $fillable = [
        'user_id',
        'profile_id',
        'date',
        'total_calories',
        'total_protein',
        'total_carbs',
        'total_fat',
        'total_sugar_g',
        'total_sodium_mg',
        'total_saturated_fat_g',
        'water_glasses',
        'calorie_status',
        'protein_status',
        'overall_status',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'profile_id' => 'integer',
            'date' => 'date:Y-m-d',
            'total_calories' => 'float',
            'total_protein' => 'float',
            'total_carbs' => 'float',
            'total_fat' => 'float',
            'total_sugar_g' => 'float',
            'total_sodium_mg' => 'float',
            'total_saturated_fat_g' => 'float',
            'water_glasses' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
