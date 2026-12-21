<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'relationship' => $this->relationship,
            'is_primary' => (bool) $this->is_primary,
            'view_mode' => $this->view_mode,
            'gym_goal' => $this->gym_goal,
            'general_goal' => $this->general_goal ?? 'maintain',
            'gym_pace' => $this->gym_pace,
            'protein_ratio_per_kg' => $this->protein_ratio_per_kg !== null ? (float) $this->protein_ratio_per_kg : null,
            'carb_fat_split' => $this->carb_fat_split ?? 'balanced',
            'weight_kg' => (float) $this->weight_kg,
            'height_cm' => (float) $this->height_cm,
            'age' => (int) $this->age,
            'gender' => $this->gender,
            'activity_level' => $this->activity_level,
            'conditions' => array_values((array) ($this->conditions ?? [])),
            'allergens' => array_values((array) ($this->allergens ?? [])),
            'uses_insulin' => (bool) $this->uses_insulin,
            'has_ckd' => (bool) $this->has_ckd,
            'fluid_restriction' => (bool) $this->fluid_restriction,
            'fasting_mode' => (bool) $this->fasting_mode,
            'large_text_enabled' => (bool) $this->large_text_enabled,
            'hide_calories' => (bool) $this->hide_calories,
            'gerd_bedtime' => $this->gerd_bedtime,
            'family_pdp_consent_at' => $this->family_pdp_consent_at?->toIso8601String(),
            'daily_calorie_target' => (int) $this->daily_calorie_target,
            'daily_protein_target' => (int) $this->daily_protein_target,
            'daily_sugar_limit_g' => (float) $this->daily_sugar_limit_g,
            'daily_sodium_limit_mg' => (float) $this->daily_sodium_limit_mg,
            'daily_fat_limit_g' => (float) $this->daily_fat_limit_g,
            'daily_sat_fat_limit_g' => (float) $this->daily_sat_fat_limit_g,
            'manual_calorie_target' => $this->manual_calorie_target !== null ? (int) $this->manual_calorie_target : null,
            'manual_protein_target' => $this->manual_protein_target !== null ? (int) $this->manual_protein_target : null,
        ];
    }
}
