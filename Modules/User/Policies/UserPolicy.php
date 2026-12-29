<?php

namespace Modules\User\Policies;

use Modules\User\Entities\User;

class UserPolicy
{
    public function viewAny(User $user)
    {
        return $user->can('user_management.view');
    }

    public function updateRoles(User $user)
    {
        return $user->can('user_management.update');
    }

    public function delete(User $user, User $userToDelete)
    {
        return $user->can('user_management.delete') && $user->id !== $userToDelete->id;
    }
}
