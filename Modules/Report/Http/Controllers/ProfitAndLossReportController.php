<?php

namespace Modules\Report\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Invoice\Services\CurrencyService;
use Modules\Report\Exports\ProfitAndLossReportExport;
use Modules\Report\Services\Finance\ProfitAndLossReportService;
use Modules\Report\Services\Finance\ReportDataService;

class ProfitAndLossReportController extends Controller
{
    use AuthorizesRequests;

    protected $service;

    public function __construct(ProfitAndLossReportService $service)
    {
        $this->service = $service;
    }

    public function index()
    {
        $this->authorize('finance_reports.view');

        return view('report::finance.profit-and-loss.index');
    }

    /**
     * Main function to fetch the P&L report.
     */
    public function detailed()
    {
        $this->authorize('finance_reports.view');
        $currentYear = date('m') > 03 ? date('Y') + 1 : date('Y');

        $filters = $this->filters($currentYear);
        $reportData = $this->service->profitAndLoss($filters);

        $allAmounts = array_map(function ($item) {
            return $item['amounts'];
        }, $reportData);

        return view('report::finance.profit-and-loss.detailed', [
            'reportData' => $reportData,
            'currentYear' => $currentYear,
            'allAmounts' => $allAmounts,
            'isRateMissing' => app(CurrencyService::class)->getCurrentRatesInINR() === null,
        ]);
    }

    public function getReportData(Request $request)
    {
        $type = $request->type;
        $filters = $request->filters;

        return app(ReportDataService::class)->getData($type, $filters);
    }

    public function profitAndLossReportExport()
    {
        $this->authorize('finance_reports.view');
        $currentYear = date('m') > 03 ? date('Y') + 1 : date('Y');

        $filters = $this->filters($currentYear);
        $reportData = $this->service->profitAndLoss($filters);

        $request = request()->all();
        $endYear = $request['year'];
        $startYear = $endYear - 1;

        return Excel::download(new ProfitAndLossReportExport($reportData), "Profit And Loss Report {$startYear}-{$endYear}.xlsx");
    }

    public function filters($currentYear)
    {
        $defaultFilters = [
            'transaction' => 'revenue',
            'year' => $currentYear,
        ];

        return array_merge($defaultFilters, request()->all());
    }
}
