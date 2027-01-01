<?php

namespace App\Http\Controllers\HR\Volunteers;

use Illuminate\Support\Facades\Request;
use Modules\HR\Entities\Job;
use Modules\HR\Http\Controllers\Recruitment\JobController;

class VolunteerOpportunityController extends JobController
{
    public function __construct()
    {
        parent::__construct();
        $this->middleware('can:create,Modules\HR\Entities\Job')->only(['store']);
        $this->middleware('can:update,opportunity')->only(['edit', 'update']);
    }

    public function getOpportunityType()
    {
        return 'volunteer';
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $this->authorize('list', Job::class);

        $jobs = Job::with([
            'applications' => function ($query) {
                $query->isOpen()->get();
            }])
            ->typeVolunteer()
            ->latest()
            ->paginate(config('constants.pagination_size'))
            ->appends(Request::except('page'));

        return view('hr.job.index')->with([
            'jobs' => $jobs,
            'type' => 'volunteer',
        ]);
    }
}
