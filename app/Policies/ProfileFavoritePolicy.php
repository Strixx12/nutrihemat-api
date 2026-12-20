<?php

namespace App\Policies;

use App\Models\ProfileFavorite;
use App\Models\User;

class ProfileFavoritePolicy
{
    public function view(User $user, ProfileFavorite $favorite): bool
    {
        return (int) $user->id === (int) $favorite->user_id;
    }

    public function update(User $user, ProfileFavorite $favorite): bool
    {
        return $this->view($user, $favorite);
    }

    public function delete(User $user, ProfileFavorite $favorite): bool
    {
        return $this->view($user, $favorite);
    }
}
