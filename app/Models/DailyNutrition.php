<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyNutrition extends Model
{
    protected $table = 'daily_nutrition';

    protected $fillable = [
        'user_id',
        'date',
        'total_calories',
        'total_protein',
        'total_carbs',
        'total_fat',
        'calorie_status',
        'protein_status',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'date' => 'date:Y-m-d',
            'total_calories' => 'float',
            'total_protein' => 'float',
            'total_carbs' => 'float',
            'total_fat' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
