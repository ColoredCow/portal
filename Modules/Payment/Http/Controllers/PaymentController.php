<?php

namespace Modules\Payment\Http\Controllers;

use Illuminate\Routing\Controller;

class PaymentController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:finance_invoices.view');
    }

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return view('payment::index');
    }
}
