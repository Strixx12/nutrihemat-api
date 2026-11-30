<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodLog extends Model
{
    protected $fillable = [
        'user_id',
        'food_id',
        'serving_count',
        'meal_type',
        'log_date',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'food_id' => 'integer',
            'serving_count' => 'float',
            'log_date' => 'date:Y-m-d',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function food(): BelongsTo
    {
        return $this->belongsTo(Food::class);
    }
}
