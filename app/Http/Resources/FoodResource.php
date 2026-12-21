<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FoodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'food_name' => $this->food_name,
            'serving_unit' => $this->serving_unit,
            'portion_grams_ml' => $this->portion_grams_ml,
            'calorie_kcal' => (float) $this->calorie_kcal,
            'protein_g' => (float) $this->protein_g,
            'carbs_g' => (float) $this->carbs_g,
            'fat_g' => (float) $this->fat_g,
            'fiber_g' => (float) $this->fiber_g,
            'sugar_g' => (float) $this->sugar_g,
            'sodium_mg' => (float) $this->sodium_mg,
            'saturated_fat_g' => (float) $this->saturated_fat_g,
            'estimated_price_idr' => (int) $this->estimated_price_idr,
            'category' => $this->category,
            'food_type' => $this->food_type,
            'purine_level' => $this->purine_level,
            'is_plant_purine' => (bool) $this->is_plant_purine,
            'is_soupy_fluid' => (bool) $this->is_soupy_fluid,
            'is_protective_veg' => (bool) $this->is_protective_veg,
            'is_gerd_trigger' => (bool) $this->is_gerd_trigger,
            'is_soft_texture' => (bool) $this->is_soft_texture,
            'has_warung_cross_contam_risk' => (bool) $this->has_warung_cross_contam_risk,
            'is_guest_featured' => (bool) $this->is_guest_featured,
            'aliases' => array_values((array) ($this->aliases ?? [])),
            'preparations' => array_values((array) ($this->preparations ?? [])),
            'default_modifier_codes' => array_values((array) ($this->default_modifier_codes ?? [])),
            'hidden_modifier_codes' => array_values((array) ($this->hidden_modifier_codes ?? [])),
            'allergen_tags' => array_values((array) ($this->allergen_tags ?? [])),
            'positive_tags' => array_values((array) ($this->positive_tags ?? [])),
            'source_label' => $this->source_label,
            'curation_status' => $this->curation_status,
            'source_reference_checked' => (bool) $this->source_reference_checked,
            'allergen_bpom_checked' => (bool) $this->allergen_bpom_checked,
            'requires_nonzero_sodium' => (bool) $this->requires_nonzero_sodium,
        ];
    }
}
