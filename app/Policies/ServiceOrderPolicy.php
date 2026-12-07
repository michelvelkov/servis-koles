<?php

namespace App\Policies;

use App\Models\User;

class ServiceOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessWorkshop();
    }

    public function intake(User $user): bool
    {
        return $user->canAccessWorkshop() && $user->role === 'sprejem';
    }

    public function repair(User $user): bool
    {
        return $user->canAccessWorkshop() && $user->role === 'serviser';
    }
}
