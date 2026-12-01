<?php

namespace App\Policies;

use App\Models\InformationRequest;
use App\Models\User;

class InformationRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isEditor();
    }

    public function view(User $user, InformationRequest $informationRequest): bool
    {
        return $user->isSuperAdmin() || $user->isEditor();
    }

    public function create(User $user): bool
    {
        return $user->isPublished();
    }

    public function update(User $user, InformationRequest $informationRequest): bool
    {
        return $user->isSuperAdmin() || $user->isEditor();
    }
}
