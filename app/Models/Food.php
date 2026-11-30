<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Food extends Model
{
    protected $table = 'foods';

    protected $fillable = [
        'food_name',
        'serving_unit',
        'calorie_kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'fiber_g',
        'estimated_price_idr',
        'category',
    ];

    protected function casts(): array
    {
        return [
            'calorie_kcal' => 'float',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fat_g' => 'float',
            'fiber_g' => 'float',
            'estimated_price_idr' => 'integer',
        ];
    }

    public function foodLogs(): HasMany
    {
        return $this->hasMany(FoodLog::class);
    }
}
