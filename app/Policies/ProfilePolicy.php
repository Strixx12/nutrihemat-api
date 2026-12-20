<?php

namespace App\Policies;

use App\Models\Profile;
use App\Models\User;

class ProfilePolicy
{
    public function view(User $user, Profile $profile): bool
    {
        return (int) $user->id === (int) $profile->user_id;
    }

    public function update(User $user, Profile $profile): bool
    {
        return $this->view($user, $profile);
    }

    public function delete(User $user, Profile $profile): bool
    {
        return $this->view($user, $profile);
    }
}
