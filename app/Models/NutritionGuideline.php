<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NutritionGuideline extends Model
{
    protected $fillable = [
        'code',
        'name',
        'scope',
        'sugar_limit_g',
        'sodium_limit_mg',
        'fat_limit_g',
        'saturated_fat_pct',
        'source_reference',
        'is_locked',
        'clinical_notes',
    ];

    protected function casts(): array
    {
        return [
            'sugar_limit_g' => 'float',
            'sodium_limit_mg' => 'float',
            'fat_limit_g' => 'float',
            'saturated_fat_pct' => 'float',
            'is_locked' => 'boolean',
        ];
    }
}
