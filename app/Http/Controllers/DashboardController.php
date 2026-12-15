<?php

namespace App\Http\Controllers;

use App\Services\FinancialReportService;
use App\Support\FinancialYear;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __construct(protected FinancialReportService $reports)
    {
    }

    public function index(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $metrics = $this->reports->dashboardMetrics($filters);

        return Inertia::render('Dashboard', [
            'filters' => $filters,
            'financialYearOptions' => FinancialYear::options(),
            'cards' => $metrics['cards'],
            'recentSales' => $metrics['recent_sales'],
            'recentPurchases' => $metrics['recent_purchases'],
            'lowStock' => $metrics['low_stock'],
            'charts' => $metrics['charts'],
        ]);
    }
}