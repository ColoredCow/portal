<?php

namespace Modules\HR\Policies\Recruitment;

use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\HR\Entities\ApplicationRound;
use Modules\User\Entities\User;

class ApplicationRoundPolicy
{
    use HandlesAuthorization;

    public function view(User $user, ApplicationRound $applicationRound)
    {
        return $user->can('view', $applicationRound->application);
    }

    public function update(User $user, ApplicationRound $applicationRound)
    {
        return $user->can('update', $applicationRound->application);
    }
}
