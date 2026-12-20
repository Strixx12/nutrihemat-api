<?php

namespace App\Policies;

use App\Models\FoodLog;
use App\Models\User;

class FoodLogPolicy
{
    public function view(User $user, FoodLog $foodLog): bool
    {
        return (int) $user->id === (int) $foodLog->user_id;
    }

    public function update(User $user, FoodLog $foodLog): bool
    {
        return $this->view($user, $foodLog);
    }

    public function delete(User $user, FoodLog $foodLog): bool
    {
        return $this->view($user, $foodLog);
    }
}
