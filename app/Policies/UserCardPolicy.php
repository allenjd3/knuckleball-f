<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserCard;

class UserCardPolicy
{
    public function view(User $user, UserCard $card): bool
    {
        return $user->id === $card->user_id || $user->isSuperAdmin();
    }

    public function update(User $user, UserCard $card): bool
    {
        return $user->id === $card->user_id;
    }

    public function delete(User $user, UserCard $card): bool
    {
        return $user->id === $card->user_id || $user->isSuperAdmin();
    }
}
