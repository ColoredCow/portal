<?php

namespace Modules\HR\Http\Controllers;

use Illuminate\Routing\Controller;

class HiringController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:hr_recruitment_applications.view');
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('hr::hiring.index');
    }
}
