<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Food extends Model
{
    public const VALID_FOOD_TYPES = ['single_dish', 'composite', 'drink', 'preset'];

    public const VALID_SOURCE_LABELS = [
        'tkpi_kemenkes',
        'label_kemasan_bpom',
        'estimasi_porsi_rumah_tangga',
    ];

    public const VALID_POSITIVE_TAGS = [
        'tinggi_protein',
        'tinggi_serat',
        'kaya_kalsium',
        'kaya_zat_besi',
        'rendah_lemak_jenuh',
        'mudah_dikunyah',
        'hemat_bergizi',
    ];

    public const VALID_CURATION_STATUSES = ['draft', 'published', 'hidden'];

    protected $table = 'foods';

    protected $fillable = [
        'food_name',
        'serving_unit',
        'portion_grams_ml',
        'calorie_kcal',
        'protein_g',
        'carbs_g',
        'fat_g',
        'fiber_g',
        'sugar_g',
        'sodium_mg',
        'saturated_fat_g',
        'purine_level',
        'is_plant_purine',
        'is_soupy_fluid',
        'is_protective_veg',
        'is_gerd_trigger',
        'is_soft_texture',
        'has_warung_cross_contam_risk',
        'is_guest_featured',
        'estimated_price_idr',
        'category',
        'food_type',
        'aliases',
        'preparations',
        'default_modifier_codes',
        'hidden_modifier_codes',
        'allergen_tags',
        'positive_tags',
        'source_label',
        'curation_status',
        'source_reference_checked',
        'allergen_bpom_checked',
        'requires_nonzero_sodium',
    ];

    protected function casts(): array
    {
        return [
            'calorie_kcal' => 'float',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fat_g' => 'float',
            'fiber_g' => 'float',
            'sugar_g' => 'float',
            'sodium_mg' => 'float',
            'saturated_fat_g' => 'float',
            'is_plant_purine' => 'boolean',
            'is_soupy_fluid' => 'boolean',
            'is_protective_veg' => 'boolean',
            'is_gerd_trigger' => 'boolean',
            'is_soft_texture' => 'boolean',
            'has_warung_cross_contam_risk' => 'boolean',
            'is_guest_featured' => 'boolean',
            'estimated_price_idr' => 'integer',
            'aliases' => 'array',
            'preparations' => 'array',
            'default_modifier_codes' => 'array',
            'hidden_modifier_codes' => 'array',
            'allergen_tags' => 'array',
            'positive_tags' => 'array',
            'source_reference_checked' => 'boolean',
            'allergen_bpom_checked' => 'boolean',
            'requires_nonzero_sodium' => 'boolean',
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('curation_status', 'published');
    }

    public function foodLogs(): HasMany
    {
        return $this->hasMany(FoodLog::class);
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(FoodFeedback::class);
    }
}
