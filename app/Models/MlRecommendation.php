<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MlRecommendation extends Model
{
    protected $fillable = [
        'user_id',
        'date',
        'deficit_type',
        'recommended_food_ids',
        'estimated_add_cost_idr',
        'suggestion_text',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'date' => 'date:Y-m-d',
            'recommended_food_ids' => 'array',
            'estimated_add_cost_idr' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
