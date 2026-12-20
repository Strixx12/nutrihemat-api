<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodFeedback extends Model
{
    public const VALID_REPORT_CHIPS = [
        'alergen_terlewat',
        'takaran_janggal',
        'gula_garam_keliru',
        'tambahan_tidak_sesuai',
    ];

    public const VALID_DOWNVOTE_REASONS = [
        'susah_dicari',
        'tidak_cocok_selera',
        'tidak_cocok_kondisi',
    ];

    protected $table = 'food_feedbacks';

    protected $fillable = [
        'user_id',
        'profile_id',
        'feedback_type',
        'food_id',
        'meal_check_event_id',
        'suggested_menu_name',
        'suggested_category',
        'report_chip',
        'reaction',
        'downvote_reason',
        'priority',
        'status',
        'resolved_food_id',
        'admin_action',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'profile_id' => 'integer',
            'food_id' => 'integer',
            'meal_check_event_id' => 'integer',
            'resolved_food_id' => 'integer',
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

    public function mealCheckEvent(): BelongsTo
    {
        return $this->belongsTo(MealCheckEvent::class);
    }

    public function resolvedFood(): BelongsTo
    {
        return $this->belongsTo(Food::class, 'resolved_food_id');
    }
}
