<?php

namespace Modules\Report\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Report\Services\Finance\MonthlSalesRegisterService;

class MonthlySalesRegisterController extends Controller
{
    protected $service;

    public function __construct(MonthlSalesRegisterService $service)
    {
        $this->middleware('permission:finance_reports.view|finance_invoices.view');
        $this->service = $service;
    }

    public function index(Request $request)
    {
        $filters = $request->all();
        if (! $filters) {
            return redirect(route('reports.finance.monthly-sales-register.index', $this->service->defaultMonthlySalesRegisterReportFilters()));
        }

        return view('report::finance.monthly-sales-register.index', $this->service->index($filters));
    }

    public function exportReport(Request $request)
    {
        $filters = $request->all();

        return $this->service->exportReport($filters);
    }
}
