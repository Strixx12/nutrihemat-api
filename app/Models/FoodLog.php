<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodLog extends Model
{
    public const VALID_MEAL_TYPES = [
        'sarapan',
        'makan_siang',
        'makan_malam',
        'camilan',
        'sahur',
        'berbuka',
        'malam',
    ];

    protected $fillable = [
        'user_id',
        'profile_id',
        'food_id',
        'serving_count',
        'meal_type',
        'preparation_code',
        'applied_modifiers',
        'cup_size',
        'total_calories',
        'total_protein_g',
        'total_carbs_g',
        'total_fat_g',
        'total_sugar_g',
        'total_sodium_mg',
        'total_saturated_fat_g',
        'saved_sugar_g',
        'saved_sodium_mg',
        'status_color',
        'trigger_codes',
        'is_quick_add',
        'quick_add_name',
        'quick_add_type',
        'quick_add_calories',
        'quick_add_protein_g',
        'quick_add_carbs_g',
        'quick_add_fat_g',
        'log_date',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'profile_id' => 'integer',
            'food_id' => 'integer',
            'serving_count' => 'float',
            'applied_modifiers' => 'array',
            'total_calories' => 'float',
            'total_protein_g' => 'float',
            'total_carbs_g' => 'float',
            'total_fat_g' => 'float',
            'total_sugar_g' => 'float',
            'total_sodium_mg' => 'float',
            'total_saturated_fat_g' => 'float',
            'saved_sugar_g' => 'float',
            'saved_sodium_mg' => 'float',
            'trigger_codes' => 'array',
            'is_quick_add' => 'boolean',
            'quick_add_calories' => 'float',
            'quick_add_protein_g' => 'float',
            'quick_add_carbs_g' => 'float',
            'quick_add_fat_g' => 'float',
            'log_date' => 'date:Y-m-d',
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

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }
}
