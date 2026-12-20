<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FoodFeedbackResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'profile_id' => $this->profile_id,
            'feedback_type' => $this->feedback_type,
            'food_id' => $this->food_id,
            'meal_check_event_id' => $this->meal_check_event_id,
            'suggested_menu_name' => $this->suggested_menu_name,
            'suggested_category' => $this->suggested_category,
            'report_chip' => $this->report_chip,
            'reaction' => $this->reaction,
            'downvote_reason' => $this->downvote_reason,
            'priority' => $this->priority,
            'status' => $this->status,
            'resolved_food_id' => $this->resolved_food_id,
            'admin_action' => $this->admin_action,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
