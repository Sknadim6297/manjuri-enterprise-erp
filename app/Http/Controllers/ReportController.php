<?php

namespace App\Http\Controllers;

use App\Exports\GstSummaryExport;
use App\Exports\MonthlyPurchaseExport;
use App\Exports\MonthlySalesExport;
use App\Exports\PartyLedgerExport;
use App\Exports\PurchaseSummaryExport;
use App\Exports\SalesSummaryExport;
use App\Exports\StockReportExport;
use App\Services\FinancialReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    public function __construct(protected FinancialReportService $reports)
    {
    }

    public function index()
    {
        return Inertia::render('Reports/Index', [
            'filterOptions' => $this->reports->filterOptions(),
        ]);
    }

    public function salesSummary(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $summary = $this->reports->summarizeSalesLines($this->reports->salesSummaryLines($filters));

        return Inertia::render('Reports/Sales', [
            'filters' => $filters,
            'filterOptions' => $this->reports->filterOptions(),
            'rows' => $summary['rows'],
            'subtotals' => $summary['subtotals'],
            'grand' => $summary['grand'],
        ]);
    }

    public function purchaseSummary(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $summary = $this->reports->summarizePurchaseLines($this->reports->purchaseSummaryLines($filters));

        return Inertia::render('Reports/Purchase', [
            'filters' => $filters,
            'filterOptions' => $this->reports->filterOptions(),
            'rows' => $summary['rows'],
            'subtotals' => $summary['subtotals'],
            'grand' => $summary['grand'],
        ]);
    }

    public function monthlySalesSummary(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $data = $this->reports->monthlySalesSummary($filters);

        return Inertia::render('Reports/Monthly', [
            'filters' => $filters,
            'filterOptions' => $this->reports->filterOptions(),
            'reportType' => 'sales',
            'months' => $data['months'],
            'totals' => $data['totals'],
        ]);
    }

    public function monthlyPurchaseSummary(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $data = $this->reports->monthlyPurchaseSummary($filters);

        return Inertia::render('Reports/Monthly', [
            'filters' => $filters,
            'filterOptions' => $this->reports->filterOptions(),
            'reportType' => 'purchase',
            'months' => $data['months'],
            'totals' => $data['totals'],
        ]);
    }

    public function gstSummary(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);

        return Inertia::render('Reports/Gst', [
            'filters' => $filters,
            'filterOptions' => $this->reports->filterOptions(),
            'summary' => $this->reports->gstSummary($filters),
        ]);
    }

    public function partyLedger(Request $request)
    {
        $request->validate([
            'party_type' => 'nullable|in:customer,vendor',
            'party_id' => 'nullable|integer',
        ]);

        $filters = $this->reports->resolveFilters($request);
        $partyType = $request->input('party_type', 'customer');
        $partyId = $request->filled('party_id') ? (int) $request->input('party_id') : null;

        $ledger = $partyId
            ? $this->reports->partyLedger($partyType, $partyId, $filters)
            : [];

        return Inertia::render('Reports/Ledger', [
            'filters' => $filters,
            'filterOptions' => $this->reports->filterOptions(),
            'partyType' => $partyType,
            'partyId' => $partyId ?: '',
            'ledger' => $ledger,
        ]);
    }

    public function stockReport(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);

        return Inertia::render('Reports/Stock', [
            'filters' => $filters,
            'filterOptions' => $this->reports->filterOptions(),
            'rows' => $this->reports->stockReport($filters)['rows'],
        ]);
    }

    public function exportSalesSummary(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $summary = $this->reports->summarizeSalesLines($this->reports->salesSummaryLines($filters));
        $filename = 'sales-summary-'.$filters['financial_year'].'.xlsx';

        if ($request->input('format') === 'pdf') {
            $pdf = Pdf::loadView('reports.sales-summary-pdf', [
                'filters' => $filters,
                'summary' => $summary,
            ]);

            return $pdf->download('sales-summary-'.$filters['financial_year'].'.pdf');
        }

        return Excel::download(new SalesSummaryExport($filters, $summary), $filename);
    }

    public function exportPurchaseSummary(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $summary = $this->reports->summarizePurchaseLines($this->reports->purchaseSummaryLines($filters));
        $filename = 'purchase-summary-'.$filters['financial_year'].'.xlsx';

        return Excel::download(new PurchaseSummaryExport($filters, $summary), $filename);
    }

    public function exportMonthlySales(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $data = $this->reports->monthlySalesSummary($filters);

        return Excel::download(new MonthlySalesExport($filters, $data), 'monthly-sales-'.$filters['financial_year'].'.xlsx');
    }

    public function exportMonthlyPurchase(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $data = $this->reports->monthlyPurchaseSummary($filters);

        return Excel::download(new MonthlyPurchaseExport($filters, $data), 'monthly-purchase-'.$filters['financial_year'].'.xlsx');
    }

    public function exportGstSummary(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $summary = $this->reports->gstSummary($filters);

        return Excel::download(new GstSummaryExport($filters, $summary), 'gst-summary-'.$filters['financial_year'].'.xlsx');
    }

    public function exportStockReport(Request $request)
    {
        $filters = $this->reports->resolveFilters($request);
        $rows = $this->reports->stockReport($filters)['rows'];

        return Excel::download(new StockReportExport($filters, $rows), 'stock-report.xlsx');
    }

    public function exportPartyLedger(Request $request)
    {
        $request->validate([
            'party_type' => 'required|in:customer,vendor',
            'party_id' => 'required|integer',
        ]);

        $filters = $this->reports->resolveFilters($request);
        $ledger = $this->reports->partyLedger(
            $request->input('party_type'),
            (int) $request->input('party_id'),
            $filters
        );

        return Excel::download(
            new PartyLedgerExport($filters, $ledger),
            'party-ledger-'.$ledger['party']['name'].'.xlsx'
        );
    }
}