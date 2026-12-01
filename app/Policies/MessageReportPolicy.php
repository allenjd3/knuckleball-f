<?php

namespace App\Policies;

use App\Models\MessageReport;
use App\Models\User;

/**
 * Reports contain private messages, so only admins can read them.
 */
class MessageReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, MessageReport $report): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, MessageReport $report): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, MessageReport $report): bool
    {
        return false;
    }
}
