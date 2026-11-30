<?php
namespace App\Policies;
use App\Models\Permintaan;
use App\Models\User;
class PermintaanPolicy
{
    public function view(User $user, Permintaan $permintaan): bool
    { return (int) $user->id === (int) $permintaan->user_id; }
    public function update(User $user, Permintaan $permintaan): bool
    { return $this->view($user, $permintaan); }
    public function delete(User $user, Permintaan $permintaan): bool
    { return $this->view($user, $permintaan); }
}
