<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileFavoriteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'profile_id' => $this->profile_id,
            'food_id' => $this->food_id,
            'custom_name' => $this->custom_name,
            'base_ingredient' => $this->base_ingredient,
            'cooking_style' => $this->cooking_style,
            'preparation_code' => $this->preparation_code,
            'default_modifiers' => array_values((array) ($this->default_modifiers ?? [])),
            'calorie_kcal' => (float) $this->calorie_kcal,
            'protein_g' => (float) $this->protein_g,
            'carbs_g' => (float) $this->carbs_g,
            'fat_g' => (float) $this->fat_g,
            'sugar_g' => (float) $this->sugar_g,
            'sodium_mg' => (float) $this->sodium_mg,
            'is_quick_add' => (bool) $this->is_quick_add,
            'quick_add_type' => $this->quick_add_type,
        ];
    }
}
