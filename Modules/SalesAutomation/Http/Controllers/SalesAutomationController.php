<?php

namespace Modules\SalesAutomation\Http\Controllers;

use Illuminate\Contracts\Support\Renderable;
use Illuminate\Routing\Controller;

class SalesAutomationController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:sales_automation.view');
    }

    /**
     * Display a listing of the resource.
     *
     * @return Renderable
     */
    public function index()
    {
        return view('salesautomation::index');
    }
}
