<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FoodModifier extends Model
{
    public const VALID_REGIMES = ['dose_stepper', 'sweetness_switch', 'binary_zero_tolerance'];

    protected $fillable = [
        'code',
        'name',
        'regime',
        'unit_label',
        'max_steps',
        'levels',
        'calorie_kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'saturated_fat_g',
        'sugar_g',
        'sodium_mg',
        'allergen_tags',
        'triggers_gout',
        'triggers_gerd',
        'is_fluid',
        'source_label',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'max_steps' => 'integer',
            'levels' => 'array',
            'calorie_kcal' => 'float',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fat_g' => 'float',
            'saturated_fat_g' => 'float',
            'sugar_g' => 'float',
            'sodium_mg' => 'float',
            'allergen_tags' => 'array',
            'triggers_gout' => 'boolean',
            'triggers_gerd' => 'boolean',
            'is_fluid' => 'boolean',
        ];
    }
}
