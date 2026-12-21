<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FoodLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $food = $this->food;
        $servings = (float) $this->serving_count;
        $isQuickAdd = (bool) $this->is_quick_add;

        $calories = $isQuickAdd
            ? round((float) ($this->quick_add_calories ?? 0), 1)
            : ($this->total_calories !== null ? round((float) $this->total_calories, 1) : round(($food?->calorie_kcal ?? 0) * $servings, 1));

        $protein = $isQuickAdd
            ? round((float) ($this->quick_add_protein_g ?? 0), 1)
            : ($this->total_protein_g !== null ? round((float) $this->total_protein_g, 1) : round(($food?->protein_g ?? 0) * $servings, 1));

        $cost = $isQuickAdd
            ? 0
            : (int) round(($food?->estimated_price_idr ?? 0) * $servings);

        return [
            'log_id' => $this->id,
            'profile_id' => $this->profile_id,
            'food_id' => $this->food_id,
            'food_name' => $isQuickAdd ? ($this->quick_add_name ?? 'Quick Add') : $food?->food_name,
            'serving_count' => $servings,
            'unit' => $isQuickAdd ? 'porsi' : $food?->serving_unit,
            'meal_type' => $this->meal_type,
            'preparation_code' => $this->preparation_code,
            'applied_modifiers' => array_values((array) ($this->applied_modifiers ?? [])),
            'cup_size' => $this->cup_size,
            'log_date' => $this->log_date?->format('Y-m-d'),
            'total_calories' => $calories,
            'total_protein_g' => $protein,
            'total_sugar_g' => round((float) $this->total_sugar_g, 1),
            'total_sodium_mg' => round((float) $this->total_sodium_mg, 1),
            'total_saturated_fat_g' => round((float) $this->total_saturated_fat_g, 1),
            'saved_sugar_g' => round((float) ($this->saved_sugar_g ?? 0), 1),
            'saved_sodium_mg' => round((float) ($this->saved_sodium_mg ?? 0), 1),
            'total_estimated_cost' => $cost,
            'status_color' => $this->status_color ?? 'green',
            'trigger_codes' => array_values((array) ($this->trigger_codes ?? [])),
            'is_quick_add' => $isQuickAdd,
            'quick_add_type' => $this->quick_add_type,
        ];
    }
}
