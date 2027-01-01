<?php

namespace Modules\HR\Policies\Recruitment;

use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\HR\Entities\Application;
use Modules\User\Entities\User;

class ApplicationPolicy
{
    use HandlesAuthorization;

    public function view(User $user, Application $application)
    {
        return $user->can($this->module($application) . '.view');
    }

    public function update(User $user, Application $application)
    {
        return $user->can($this->module($application) . '.update');
    }

    private function module(Application $application): string
    {
        return optional($application->job)->type == 'volunteer' ? 'hr_volunteers_applications' : 'hr_recruitment_applications';
    }
}
