<?php

namespace App\Http\Controllers\HR\Volunteers;

use App\Http\Controllers\Controller;

class ReportsController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:hr_volunteers_reports.view');
    }

    /**
     * Display the employee reports.
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        return view('hr.volunteers.reports');
    }
}
