<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MealCheckEvent extends Model
{
    protected $fillable = [
        'user_id',
        'profile_id',
        'status_color',
        'trigger_codes',
        'micro_swap_offered',
        'micro_swap_adopted',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'profile_id' => 'integer',
            'trigger_codes' => 'array',
            'micro_swap_offered' => 'boolean',
            'micro_swap_adopted' => 'boolean',
            'checked_at' => 'datetime',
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
}
