<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileFavorite extends Model
{
    protected $fillable = [
        'user_id',
        'profile_id',
        'food_id',
        'custom_name',
        'base_ingredient',
        'cooking_style',
        'preparation_code',
        'default_modifiers',
        'calorie_kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'sugar_g',
        'sodium_mg',
        'is_quick_add',
        'quick_add_type',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'profile_id' => 'integer',
            'food_id' => 'integer',
            'default_modifiers' => 'array',
            'calorie_kcal' => 'float',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fat_g' => 'float',
            'sugar_g' => 'float',
            'sodium_mg' => 'float',
            'is_quick_add' => 'boolean',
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
