<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceProductItem;
use App\Models\Payment;
use App\Models\PurchaseBill;
use App\Models\PurchaseBillItem;
use App\Models\Stock;
use App\Models\Vendor;
use App\Support\FinancialYear;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class FinancialReportService
{
    /**
     * @return array{
     *     financial_year: string,
     *     date_from: string,
     *     date_to: string,
     *     month: ?string,
     *     category_id: ?int,
     *     item_id: ?int,
     *     customer_id: ?int,
     *     vendor_id: ?int,
     *     gst_classification: ?string,
     *     gst_rate: ?float,
     *     payment_status: ?string,
     * }
     */
    public function resolveFilters(Request $request): array
    {
        $fy = $request->input('financial_year', FinancialYear::current());
        [$fyStart, $fyEnd] = FinancialYear::range($fy);

        $dateFrom = $request->filled('date_from')
            ? Carbon::parse($request->input('date_from'))->startOfDay()
            : $fyStart->copy();
        $dateTo = $request->filled('date_to')
            ? Carbon::parse($request->input('date_to'))->endOfDay()
            : $fyEnd->copy();

        if ($dateFrom->lt($fyStart)) {
            $dateFrom = $fyStart->copy();
        }
        if ($dateTo->gt($fyEnd)) {
            $dateTo = $fyEnd->copy();
        }
        if ($dateFrom->gt($dateTo)) {
            [$dateFrom, $dateTo] = [$dateTo->copy()->startOfDay(), $dateFrom->copy()->endOfDay()];
        }

        return [
            'financial_year' => $fy,
            'date_from' => $dateFrom->toDateString(),
            'date_to' => $dateTo->toDateString(),
            'month' => $request->input('month'),
            'category_id' => $request->filled('category_id') ? (int) $request->category_id : null,
            'item_id' => $request->filled('item_id') ? (int) $request->item_id : null,
            'customer_id' => $request->filled('customer_id') ? (int) $request->customer_id : null,
            'vendor_id' => $request->filled('vendor_id') ? (int) $request->vendor_id : null,
            'company_id' => $request->filled('company_id') ? (int) $request->company_id : null,
            'gst_classification' => $request->input('gst_classification'),
            'gst_rate' => $request->filled('gst_rate') ? (float) $request->gst_rate : null,
            'payment_status' => $request->input('payment_status'),
        ];
    }

    public function invoiceSign(Invoice $invoice): int
    {
        return $invoice->document_type === 'credit_note' ? -1 : 1;
    }

    public function purchaseSign(PurchaseBill $bill): int
    {
        return $bill->document_type === 'debit_note' ? -1 : 1;
    }

    public function applyInvoiceScope(Builder $query, string $table = ''): Builder
    {
        $p = $table !== '' ? $table.'.' : '';

        return $query->where(function (Builder $q) use ($p) {
            $q->whereNull($p.'status')->orWhere($p.'status', '!=', 'cancelled');
        })->whereNull($p.'cancelled_at');
    }

    public function applyPurchaseScope(Builder $query, string $table = ''): Builder
    {
        $p = $table !== '' ? $table.'.' : '';

        return $query->where($p.'status', '!=', 'cancelled')->whereNull($p.'cancelled_at');
    }

  /**
     * @param  array<string, mixed>  $filters
     */
    public function invoiceDateQuery(array $filters): Builder
    {
        $query = $this->applyInvoiceScope(
            Invoice::query()
                ->whereBetween('invoice_date', [$filters['date_from'], $filters['date_to']])
        );

        if ($filters['financial_year']) {
            $query->where('financial_year', $filters['financial_year']);
        }
        if ($filters['customer_id']) {
            $query->where('customer_id', $filters['customer_id']);
        }
        if (! empty($filters['company_id'])) {
            $query->where('company_id', $filters['company_id']);
        }
        if ($filters['payment_status']) {
            $query->where('payment_status', $filters['payment_status']);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function purchaseDateQuery(array $filters): Builder
    {
        $query = $this->applyPurchaseScope(
            PurchaseBill::query()
                ->whereBetween('po_date', [$filters['date_from'], $filters['date_to']])
        );

        if ($filters['vendor_id']) {
            $query->where('vendor_id', $filters['vendor_id']);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function dashboardMetrics(array $filters): array
    {
        $invoices = $this->invoiceDateQuery($filters)
            ->where(function (Builder $q) {
                $q->whereNull('document_type')
                    ->orWhereIn('document_type', ['tax_invoice', 'bill_of_supply', 'credit_note']);
            })
            ->get(['id', 'document_type', 'is_gst_document', 'total', 'taxable_amount', 'total_gst', 'cgst_amount', 'sgst_amount', 'igst_amount', 'due_amount', 'invoice_date', 'invoice_number', 'customer_id', 'payment_status']);

        $purchases = $this->purchaseDateQuery($filters)
            ->where(function (Builder $q) {
                $q->whereNull('document_type')
                    ->orWhereIn('document_type', ['purchase', 'debit_note']);
            })
            ->get(['id', 'document_type', 'is_gst_document', 'total', 'taxable_amount', 'total_gst', 'cgst_amount', 'sgst_amount', 'igst_amount', 'itc_eligible', 'po_date', 'po_number', 'vendor_id', 'supplier_invoice_number']);

        $totalSales = 0.0;
        $gstSales = 0.0;
        $nonGstSales = 0.0;
        $outputGst = 0.0;

        foreach ($invoices as $invoice) {
            $sign = $this->invoiceSign($invoice);
            $totalSales += $sign * (float) $invoice->total;
            $outputGst += $sign * (float) $invoice->total_gst;
            if ($invoice->is_gst_document) {
                $gstSales += $sign * (float) $invoice->total;
            } else {
                $nonGstSales += $sign * (float) $invoice->total;
            }
        }

        $totalPurchases = 0.0;
        $gstPurchases = 0.0;
        $nonGstPurchases = 0.0;
        $purchaseGst = 0.0;
        $eligibleItc = 0.0;

        foreach ($purchases as $bill) {
            $sign = $this->purchaseSign($bill);
            $totalPurchases += $sign * (float) $bill->total;
            $purchaseGst += $sign * (float) $bill->total_gst;
            if ($bill->is_gst_document) {
                $gstPurchases += $sign * (float) $bill->total;
            } else {
                $nonGstPurchases += $sign * (float) $bill->total;
            }
            if ($bill->itc_eligible) {
                $eligibleItc += $sign * (float) $bill->total_gst;
            }
        }

        $receivable = (float) $this->applyInvoiceScope(Invoice::query())
            ->where(function (Builder $q) {
                $q->whereNull('document_type')
                    ->orWhereIn('document_type', ['tax_invoice', 'bill_of_supply']);
            })
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->where('due_amount', '>', 0)
            ->sum('due_amount');

        $payable = 0.0;
        if (Schema::hasColumn('purchase_bills', 'due_amount')) {
            $payable = (float) $this->applyPurchaseScope(PurchaseBill::query())
                ->where('due_amount', '>', 0)
                ->sum('due_amount');
        }

        $recentSales = $this->applyInvoiceScope(
            Invoice::with('customer:id,name')
                ->where(function (Builder $q) {
                    $q->whereNull('document_type')
                        ->orWhereIn('document_type', ['tax_invoice', 'bill_of_supply', 'credit_note']);
                })
                ->orderByDesc('invoice_date')
                ->orderByDesc('id')
                ->limit(8)
        )->get(['id', 'invoice_number', 'invoice_date', 'customer_id', 'total', 'document_type', 'payment_status'])
            ->map(fn (Invoice $i) => [
                'id' => $i->id,
                'invoice_number' => $i->invoice_number,
                'invoice_date' => optional($i->invoice_date)->format('Y-m-d'),
                'customer_name' => $i->customer->name ?? '—',
                'total' => round((float) $i->total, 2),
                'document_type' => $i->document_type ?: 'tax_invoice',
                'payment_status' => $i->payment_status,
            ]);

        $recentPurchases = $this->applyPurchaseScope(
            PurchaseBill::with('vendor:id,name')
                ->where(function (Builder $q) {
                    $q->whereNull('document_type')->orWhereIn('document_type', ['purchase', 'debit_note']);
                })
                ->orderByDesc('po_date')
                ->orderByDesc('id')
                ->limit(8)
        )->get(['id', 'po_number', 'supplier_invoice_number', 'po_date', 'vendor_id', 'total', 'document_type', 'status'])
            ->map(fn (PurchaseBill $b) => [
                'id' => $b->id,
                'po_number' => $b->po_number,
                'supplier_invoice_number' => $b->supplier_invoice_number,
                'po_date' => optional($b->po_date)->format('Y-m-d'),
                'vendor_name' => $b->vendor->name ?? '—',
                'total' => round((float) $b->total, 2),
                'document_type' => $b->document_type ?: 'purchase',
                'status' => $b->status,
            ]);

        $lowStock = Stock::query()
            ->with(['item.category:id,name', 'unitRef:id,name'])
            ->whereColumn('quantity_on_hand', '<=', 'reorder_level')
            ->orderBy('item_name')
            ->limit(20)
            ->get()
            ->map(fn (Stock $s) => [
                'id' => $s->id,
                'item_name' => $s->item_name,
                'category' => $s->item?->category?->name,
                'unit' => $s->unit,
                'quantity_on_hand' => (float) $s->quantity_on_hand,
                'reorder_level' => (float) $s->reorder_level,
            ]);

        [$fyStart] = FinancialYear::range($filters['financial_year']);
        $monthly = $this->buildMonthlySalesPurchaseChart($filters['financial_year'], $filters);

        $categorySales = $this->categoryWiseSales($filters);
        $categoryPurchases = $this->categoryWisePurchases($filters);
        $stockOverview = $this->categoryStockOverview();

        return [
            'cards' => [
                'total_sales' => round($totalSales, 2),
                'total_purchases' => round($totalPurchases, 2),
                'gst_sales' => round($gstSales, 2),
                'non_gst_sales' => round($nonGstSales, 2),
                'gst_purchases' => round($gstPurchases, 2),
                'non_gst_purchases' => round($nonGstPurchases, 2),
                'total_receivable' => round($receivable, 2),
                'total_payable' => round($payable, 2),
                'output_gst' => round($outputGst, 2),
                'purchase_gst' => round($purchaseGst, 2),
                'eligible_itc' => round($eligibleItc, 2),
            ],
            'recent_sales' => $recentSales,
            'recent_purchases' => $recentPurchases,
            'low_stock' => $lowStock,
            'charts' => [
                'monthly_sales_vs_purchase' => $monthly,
                'category_sales' => $categorySales,
                'category_purchases' => $categoryPurchases,
                'stock_overview' => $stockOverview,
            ],
            'fy_start' => $fyStart->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array{month: string, sales: float, purchases: float}>
     */
    public function buildMonthlySalesPurchaseChart(string $financialYear, array $filters): array
    {
        [$fyStart, $fyEnd] = FinancialYear::range($financialYear);
        $rows = [];

        for ($i = 0; $i < 12; $i++) {
            $monthNum = FinancialYear::calendarMonthForFyIndex($i);
            $year = $monthNum >= 4 ? (int) substr($financialYear, 0, 4) : (int) substr($financialYear, 0, 4) + 1;
            $start = Carbon::create($year, $monthNum, 1)->startOfDay();
            $end = $start->copy()->endOfMonth()->endOfDay();

            $monthFilters = array_merge($filters, [
                'date_from' => $start->toDateString(),
                'date_to' => $end->toDateString(),
            ]);

            $sales = 0.0;
            foreach ($this->invoiceDateQuery($monthFilters)->get(['document_type', 'total']) as $inv) {
                $sales += $this->invoiceSign($inv) * (float) $inv->total;
            }

            $purchases = 0.0;
            foreach ($this->purchaseDateQuery($monthFilters)->get(['document_type', 'total']) as $bill) {
                $purchases += $this->purchaseSign($bill) * (float) $bill->total;
            }

            $rows[] = [
                'month' => FinancialYear::MONTH_LABELS[$i],
                'sales' => round($sales, 2),
                'purchases' => round($purchases, 2),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function categoryWiseSales(array $filters): array
    {
        $invoiceIds = $this->invoiceDateQuery($filters)
            ->where(function (Builder $q) {
                $q->whereNull('document_type')
                    ->orWhereIn('document_type', ['tax_invoice', 'bill_of_supply', 'credit_note']);
            })
            ->pluck('id');

        if ($invoiceIds->isEmpty()) {
            return [];
        }

        $lines = InvoiceProductItem::query()
            ->whereIn('invoice_id', $invoiceIds)
            ->with('category:id,name')
            ->get();

        $totals = [];
        $invoices = Invoice::whereIn('id', $invoiceIds)->get(['id', 'document_type'])->keyBy('id');

        foreach ($lines as $line) {
            $sign = $this->invoiceSign($invoices[$line->invoice_id]);
            $cat = $line->category?->name ?? 'Uncategorized';
            $totals[$cat] = ($totals[$cat] ?? 0) + $sign * (float) $line->total;
        }

        return collect($totals)->map(fn ($amount, $category) => [
            'category' => $category,
            'amount' => round($amount, 2),
        ])->sortByDesc('amount')->values()->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function categoryWisePurchases(array $filters): array
    {
        $billIds = $this->purchaseDateQuery($filters)->pluck('id');
        if ($billIds->isEmpty()) {
            return [];
        }

        $bills = PurchaseBill::whereIn('id', $billIds)->get(['id', 'document_type'])->keyBy('id');
        $lines = PurchaseBillItem::query()
            ->whereIn('purchase_bill_id', $billIds)
            ->with('category:id,name')
            ->get();

        $totals = [];
        foreach ($lines as $line) {
            $sign = $this->purchaseSign($bills[$line->purchase_bill_id]);
            $cat = $line->category?->name ?? 'Uncategorized';
            $totals[$cat] = ($totals[$cat] ?? 0) + $sign * (float) $line->total;
        }

        return collect($totals)->map(fn ($amount, $category) => [
            'category' => $category,
            'amount' => round($amount, 2),
        ])->sortByDesc('amount')->values()->all();
    }

    public function categoryStockOverview(): array
    {
        $targetCategories = ['Feed', 'Fish', 'Badam'];
        $categories = Category::whereIn('name', $targetCategories)->get()->keyBy('name');
        $overview = [];

        foreach ($targetCategories as $name) {
            $category = $categories->get($name);
            if (! $category) {
                $overview[] = ['category' => $name, 'lines' => []];
                continue;
            }

            $lines = Stock::query()
                ->whereHas('item', fn (Builder $q) => $q->where('category_id', $category->id))
                ->orderBy('unit')
                ->orderBy('item_name')
                ->get(['item_name', 'unit', 'quantity_on_hand', 'reorder_level'])
                ->map(fn (Stock $s) => [
                    'item_name' => $s->item_name,
                    'unit' => $s->unit,
                    'quantity' => (float) $s->quantity_on_hand,
                    'reorder_level' => (float) $s->reorder_level,
                ])
                ->values()
                ->all();

            $overview[] = ['category' => $name, 'lines' => $lines];
        }

        return $overview;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function salesSummaryLines(array $filters): Collection
    {
        $query = InvoiceProductItem::query()
            ->join('invoices', 'invoice_product_items.invoice_id', '=', 'invoices.id')
            ->join('customers', 'invoices.customer_id', '=', 'customers.id')
            ->leftJoin('billing_companies', 'invoices.company_id', '=', 'billing_companies.id')
            ->whereBetween('invoices.invoice_date', [$filters['date_from'], $filters['date_to']])
            ->where('invoices.financial_year', $filters['financial_year'])
            ->select([
                'invoice_product_items.*',
                'invoices.invoice_date',
                'invoices.invoice_number',
                'invoices.document_type',
                'invoices.is_gst_document',
                'customers.name as party_name',
                'customers.gst_number as party_gst',
                'billing_companies.name as company_name',
            ]);

        $this->applyInvoiceScope($query, 'invoices');

        $query->where(function (Builder $q) {
            $q->whereNull('invoices.document_type')
                ->orWhereIn('invoices.document_type', ['tax_invoice', 'bill_of_supply', 'credit_note']);
        });

        if ($filters['customer_id']) {
            $query->where('invoices.customer_id', $filters['customer_id']);
        }
        if (! empty($filters['company_id'])) {
            $query->where('invoices.company_id', $filters['company_id']);
        }
        if ($filters['category_id']) {
            $query->where('invoice_product_items.category_id', $filters['category_id']);
        }
        if ($filters['item_id']) {
            $query->where('invoice_product_items.item_id', $filters['item_id']);
        }
        if ($filters['gst_classification']) {
            $query->where('invoice_product_items.gst_classification', $filters['gst_classification']);
        }
        if ($filters['gst_rate'] !== null) {
            $query->where('invoice_product_items.gst_rate', $filters['gst_rate']);
        }

        if ($filters['month']) {
            $monthNum = (int) $filters['month'];
            $query->whereMonth('invoices.invoice_date', $monthNum);
        }

        return $query->orderBy('invoices.invoice_date')->orderBy('invoices.invoice_number')->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function mapSalesSummaryRow($line, Invoice $invoice): array
    {
        $sign = $this->invoiceSign($invoice);

        $companyName = $line->company_name
            ?? data_get($invoice->billing_company_snapshot, 'company_name')
            ?? optional($invoice->billingCompany)->name
            ?? '—';

        return [
            'date' => optional($invoice->invoice_date)->format('Y-m-d'),
            'invoice_no' => $invoice->invoice_number,
            'company_name' => $companyName,
            'party_name' => $invoice->customer->name ?? ($line->party_name ?? '—'),
            'party_gst' => $invoice->customer_gstin ?? ($line->party_gst ?? ''),
            'product_details' => $line->product_name,
            'hsn' => $line->hsn_code,
            'quantity' => round($sign * (float) $line->quantity, 3),
            'unit' => $line->unit_name,
            'taxable_amount' => round($sign * (float) $line->taxable_amount, 2),
            'igst' => round($sign * (float) $line->igst_amount, 2),
            'sgst' => round($sign * (float) $line->sgst_amount, 2),
            'cgst' => round($sign * (float) $line->cgst_amount, 2),
            'total_gst' => round($sign * (float) $line->total_gst, 2),
            'total_value' => round($sign * (float) $line->total, 2),
            'gst_rate' => (float) $line->gst_rate,
            'gst_classification' => $line->gst_classification,
            'is_gst' => (bool) $invoice->is_gst_document,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function purchaseSummaryLines(array $filters): Collection
    {
        $query = PurchaseBillItem::query()
            ->join('purchase_bills', 'purchase_bill_items.purchase_bill_id', '=', 'purchase_bills.id')
            ->join('vendors', 'purchase_bills.vendor_id', '=', 'vendors.id')
            ->whereBetween('purchase_bills.po_date', [$filters['date_from'], $filters['date_to']])
            ->select([
                'purchase_bill_items.*',
                'purchase_bills.po_date',
                'purchase_bills.po_number',
                'purchase_bills.supplier_invoice_number',
                'purchase_bills.document_type',
                'purchase_bills.is_gst_document',
                'purchase_bills.itc_eligible',
                'vendors.name as party_name',
                'vendors.gst_number as party_gst',
            ]);

        $this->applyPurchaseScope($query, 'purchase_bills');

        $query->where(function (Builder $q) {
            $q->whereNull('purchase_bills.document_type')
                ->orWhereIn('purchase_bills.document_type', ['purchase', 'debit_note']);
        });

        if ($filters['vendor_id']) {
            $query->where('purchase_bills.vendor_id', $filters['vendor_id']);
        }
        if ($filters['category_id']) {
            $query->where('purchase_bill_items.category_id', $filters['category_id']);
        }
        if ($filters['item_id']) {
            $query->where('purchase_bill_items.item_id', $filters['item_id']);
        }
        if ($filters['gst_classification']) {
            $query->where('purchase_bill_items.gst_classification', $filters['gst_classification']);
        }
        if ($filters['gst_rate'] !== null) {
            $query->where('purchase_bill_items.gst_rate', $filters['gst_rate']);
        }
        if ($filters['month']) {
            $query->whereMonth('purchase_bills.po_date', (int) $filters['month']);
        }

        return $query->orderBy('purchase_bills.po_date')->orderBy('purchase_bills.po_number')->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function summarizeSalesLines(Collection $lines): array
    {
        $rows = [];
        $gstSubtotal = 0.0;
        $nonGstSubtotal = 0.0;
        $grand = [
            'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'total_gst' => 0.0, 'total_value' => 0.0,
        ];

        $invoices = Invoice::whereIn(
            'id',
            $lines->pluck('invoice_id')->unique()
        )->with(['customer', 'billingCompany:id,name'])->get()->keyBy('id');

        foreach ($lines as $line) {
            $invoice = $invoices[$line->invoice_id];
            $row = $this->mapSalesSummaryRow($line, $invoice);
            $rows[] = $row;
            if ($row['is_gst']) {
                $gstSubtotal += $row['total_value'];
            } else {
                $nonGstSubtotal += $row['total_value'];
            }
            foreach (['taxable_amount', 'igst', 'cgst', 'sgst', 'total_gst', 'total_value'] as $key) {
                $mapKey = $key === 'taxable_amount' ? 'taxable' : ($key === 'total_value' ? 'total_value' : $key);
                $grand[$mapKey] += $row[$key];
            }
        }

        return [
            'rows' => $rows,
            'subtotals' => [
                'gst_sales' => round($gstSubtotal, 2),
                'non_gst_sales' => round($nonGstSubtotal, 2),
            ],
            'grand' => array_map(fn ($v) => round($v, 2), $grand),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function monthlySalesSummary(array $filters): array
    {
        return $this->monthlyBreakdown($filters, 'sales');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function monthlyPurchaseSummary(array $filters): array
    {
        return $this->monthlyBreakdown($filters, 'purchase');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    protected function monthlyBreakdown(array $filters, string $type): array
    {
        $months = [];
        $totals = [
            'gst' => 0.0,
            'non_gst' => 0.0,
            'taxable' => 0.0,
            'igst' => 0.0,
            'cgst' => 0.0,
            'sgst' => 0.0,
            'total_gst' => 0.0,
            'grand_total' => 0.0,
        ];

        for ($i = 0; $i < 12; $i++) {
            $monthNum = FinancialYear::calendarMonthForFyIndex($i);
            $year = $monthNum >= 4 ? (int) substr($filters['financial_year'], 0, 4) : (int) substr($filters['financial_year'], 0, 4) + 1;
            $monthFilters = array_merge($filters, [
                'date_from' => Carbon::create($year, $monthNum, 1)->toDateString(),
                'date_to' => Carbon::create($year, $monthNum, 1)->endOfMonth()->toDateString(),
                'month' => (string) $monthNum,
            ]);

            if ($type === 'sales') {
                $summary = $this->summarizeSalesLines($this->salesSummaryLines($monthFilters));
                $gst = $summary['subtotals']['gst_sales'];
                $nonGst = $summary['subtotals']['non_gst_sales'];
                $g = $summary['grand'];
            } else {
                $summary = $this->summarizePurchaseLines($this->purchaseSummaryLines($monthFilters));
                $gst = $summary['subtotals']['gst_purchases'];
                $nonGst = $summary['subtotals']['non_gst_purchases'];
                $g = $summary['grand'];
            }

            $monthTotal = $gst + $nonGst;
            $months[] = [
                'label' => FinancialYear::MONTH_LABELS[$i],
                'gst' => round($gst, 2),
                'non_gst' => round($nonGst, 2),
                'month_total' => round($monthTotal, 2),
            ];

            $totals['gst'] += $gst;
            $totals['non_gst'] += $nonGst;
            $totals['taxable'] += $g['taxable'];
            $totals['igst'] += $g['igst'];
            $totals['cgst'] += $g['cgst'];
            $totals['sgst'] += $g['sgst'];
            $totals['total_gst'] += $g['total_gst'];
            $totals['grand_total'] += $g['total_value'];
        }

        return [
            'months' => $months,
            'totals' => array_map(fn ($v) => round($v, 2), $totals),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function summarizePurchaseLines(Collection $lines): array
    {
        $rows = [];
        $gstSubtotal = 0.0;
        $nonGstSubtotal = 0.0;
        $eligibleItc = 0.0;
        $grand = [
            'taxable' => 0.0, 'igst' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'total_gst' => 0.0, 'total_value' => 0.0,
        ];

        $bills = PurchaseBill::whereIn('id', $lines->pluck('purchase_bill_id')->unique())->get()->keyBy('id');

        foreach ($lines as $line) {
            $bill = $bills[$line->purchase_bill_id];
            $sign = $this->purchaseSign($bill);
            $row = [
                'date' => optional($bill->po_date)->format('Y-m-d'),
                'supplier_invoice_no' => $bill->supplier_invoice_number ?? $bill->po_number,
                'party_name' => $line->party_name ?? '—',
                'gstin' => $line->party_gst ?? '',
                'product_details' => $line->product_name,
                'hsn' => $line->hsn_code,
                'quantity' => round($sign * (float) $line->quantity, 3),
                'unit' => $line->unit_name,
                'taxable_value' => round($sign * (float) $line->taxable_amount, 2),
                'igst' => round($sign * (float) $line->igst_amount, 2),
                'cgst' => round($sign * (float) $line->cgst_amount, 2),
                'sgst' => round($sign * (float) $line->sgst_amount, 2),
                'total_gst' => round($sign * (float) $line->total_gst, 2),
                'total_invoice_value' => round($sign * (float) $line->total, 2),
                'gst_rate' => (float) $line->gst_rate,
                'is_gst' => (bool) $bill->is_gst_document,
                'itc_eligible' => (bool) $bill->itc_eligible,
            ];
            $rows[] = $row;
            if ($row['is_gst']) {
                $gstSubtotal += $row['total_invoice_value'];
            } else {
                $nonGstSubtotal += $row['total_invoice_value'];
            }
            if ($row['itc_eligible']) {
                $eligibleItc += $row['total_gst'];
            }
            $grand['taxable'] += $row['taxable_value'];
            $grand['igst'] += $row['igst'];
            $grand['cgst'] += $row['cgst'];
            $grand['sgst'] += $row['sgst'];
            $grand['total_gst'] += $row['total_gst'];
            $grand['total_value'] += $row['total_invoice_value'];
        }

        return [
            'rows' => $rows,
            'subtotals' => [
                'gst_purchases' => round($gstSubtotal, 2),
                'non_gst_purchases' => round($nonGstSubtotal, 2),
                'eligible_itc' => round($eligibleItc, 2),
            ],
            'grand' => array_map(fn ($v) => round($v, 2), $grand),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function gstSummary(array $filters): array
    {
        $sales = $this->summarizeSalesLines($this->salesSummaryLines($filters));
        $purchases = $this->summarizePurchaseLines($this->purchaseSummaryLines($filters));

        $hsn = [];
        foreach ($sales['rows'] as $row) {
            $key = ($row['hsn'] ?: '—').'@'.number_format($row['gst_rate'], 2);
            $hsn[$key] = $hsn[$key] ?? ['hsn' => $row['hsn'], 'rate' => $row['gst_rate'], 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total_gst' => 0];
            $hsn[$key]['taxable'] += $row['taxable_amount'];
            $hsn[$key]['cgst'] += $row['cgst'];
            $hsn[$key]['sgst'] += $row['sgst'];
            $hsn[$key]['igst'] += $row['igst'];
            $hsn[$key]['total_gst'] += $row['total_gst'];
        }

        $rateWise = [];
        foreach ($sales['rows'] as $row) {
            $rate = number_format($row['gst_rate'], 2, '.', '');
            $rateWise[$rate] = $rateWise[$rate] ?? ['rate' => (float) $rate, 'taxable' => 0, 'gst' => 0];
            $rateWise[$rate]['taxable'] += $row['taxable_amount'];
            $rateWise[$rate]['gst'] += $row['total_gst'];
        }

        $classifications = [];
        foreach ($sales['rows'] as $row) {
            $class = $row['gst_classification'] ?: 'unknown';
            $classifications[$class] = ($classifications[$class] ?? 0) + $row['taxable_amount'];
        }

        $partyReg = ['registered' => 0.0, 'unregistered' => 0.0];
        foreach ($sales['rows'] as $row) {
            $key = ($row['party_gst'] ?? '') !== '' ? 'registered' : 'unregistered';
            $partyReg[$key] += $row['total_value'];
        }

        return [
            'output_gst' => $sales['grand']['total_gst'],
            'purchase_gst' => $purchases['grand']['total_gst'],
            'eligible_itc' => $purchases['subtotals']['eligible_itc'],
            'ineligible_itc' => round($purchases['grand']['total_gst'] - $purchases['subtotals']['eligible_itc'], 2),
            'igst' => [
                'output' => $sales['grand']['igst'],
                'input' => $purchases['grand']['igst'],
            ],
            'cgst' => [
                'output' => $sales['grand']['cgst'],
                'input' => $purchases['grand']['cgst'],
            ],
            'sgst' => [
                'output' => $sales['grand']['sgst'],
                'input' => $purchases['grand']['sgst'],
            ],
            'hsn_summary' => array_values(array_map(function ($row) {
                return array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $row);
            }, $hsn)),
            'rate_summary' => array_values(array_map(function ($row) {
                $row['taxable'] = round($row['taxable'], 2);
                $row['gst'] = round($row['gst'], 2);

                return $row;
            }, $rateWise)),
            'classifications' => collect($classifications)->map(fn ($v, $k) => ['classification' => $k, 'taxable' => round($v, 2)])->values()->all(),
            'party_registration' => collect($partyReg)->map(fn ($v, $k) => ['type' => $k, 'total' => round($v, 2)])->values()->all(),
            'sales_returns_adjustment' => round(collect($sales['rows'])->where('total_value', '<', 0)->sum('total_value'), 2),
            'purchase_returns_adjustment' => round(collect($purchases['rows'])->where('total_invoice_value', '<', 0)->sum('total_invoice_value'), 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function partyLedger(string $partyType, int $partyId, array $filters): array
    {
        if ($partyType === 'customer') {
            $party = Customer::findOrFail($partyId);
            $opening = (float) $party->opening_balance;
            $entries = [];

            $invoices = $this->applyInvoiceScope(
                Invoice::where('customer_id', $partyId)
                    ->whereBetween('invoice_date', [$filters['date_from'], $filters['date_to']])
                    ->when(! empty($filters['company_id']), fn (Builder $q) => $q->where('company_id', $filters['company_id']))
            )->orderBy('invoice_date')->get();

            foreach ($invoices as $invoice) {
                $sign = $this->invoiceSign($invoice);
                $entries[] = [
                    'date' => optional($invoice->invoice_date)->format('Y-m-d'),
                    'type' => $invoice->document_type === 'credit_note' ? 'Credit Note' : 'Sale',
                    'reference' => $invoice->invoice_number,
                    'debit' => $sign > 0 ? (float) $invoice->total : 0,
                    'credit' => $sign < 0 ? abs((float) $invoice->total) : 0,
                ];
            }

            $payments = Payment::whereHas('invoice', function (Builder $q) use ($partyId, $filters) {
                $q->where('customer_id', $partyId)
                    ->whereBetween('invoice_date', [$filters['date_from'], $filters['date_to']]);
            })->orderBy('payment_date')->get();

            foreach ($payments as $payment) {
                $entries[] = [
                    'date' => optional($payment->payment_date)->format('Y-m-d'),
                    'type' => 'Payment',
                    'reference' => $payment->payment_number,
                    'debit' => 0,
                    'credit' => (float) $payment->amount,
                ];
            }

            usort($entries, fn ($a, $b) => strcmp($a['date'] ?? '', $b['date'] ?? ''));

            $balance = $opening;
            foreach ($entries as &$entry) {
                $balance += $entry['debit'] - $entry['credit'];
                $entry['balance'] = round($balance, 2);
            }
            unset($entry);

            $outstanding = (float) $this->applyInvoiceScope(Invoice::query())
                ->where('customer_id', $partyId)
                ->whereIn('payment_status', ['unpaid', 'partial'])
                ->sum('due_amount');

            return [
                'party' => ['id' => $party->id, 'name' => $party->name, 'type' => 'customer'],
                'opening_balance' => round($opening, 2),
                'entries' => $entries,
                'closing_balance' => round($balance, 2),
                'outstanding' => round($outstanding, 2),
            ];
        }

        $party = Vendor::findOrFail($partyId);
        $opening = (float) $party->opening_balance;
        $entries = [];

        $bills = $this->applyPurchaseScope(
            PurchaseBill::where('vendor_id', $partyId)
                ->whereBetween('po_date', [$filters['date_from'], $filters['date_to']])
        )->orderBy('po_date')->get();

        foreach ($bills as $bill) {
            $sign = $this->purchaseSign($bill);
            $entries[] = [
                'date' => optional($bill->po_date)->format('Y-m-d'),
                'type' => $bill->document_type === 'debit_note' ? 'Debit Note' : 'Purchase',
                'reference' => $bill->supplier_invoice_number ?? $bill->po_number,
                'debit' => $sign < 0 ? abs((float) $bill->total) : 0,
                'credit' => $sign > 0 ? (float) $bill->total : 0,
            ];
        }

        usort($entries, fn ($a, $b) => strcmp($a['date'] ?? '', $b['date'] ?? ''));

        $balance = $opening;
        foreach ($entries as &$entry) {
            $balance += $entry['debit'] - $entry['credit'];
            $entry['balance'] = round($balance, 2);
        }
        unset($entry);

        $payable = 0.0;
        if (Schema::hasColumn('purchase_bills', 'due_amount')) {
            $payable = (float) $this->applyPurchaseScope(PurchaseBill::query())
                ->where('vendor_id', $partyId)
                ->sum('due_amount');
        }

        return [
            'party' => ['id' => $party->id, 'name' => $party->name, 'type' => 'vendor'],
            'opening_balance' => round($opening, 2),
            'entries' => $entries,
            'closing_balance' => round($balance, 2),
            'outstanding' => round($payable, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function stockReport(array $filters): array
    {
        $query = Stock::query()->with(['item.category:id,name', 'unitRef:id,name']);

        if ($filters['category_id']) {
            $query->whereHas('item', fn (Builder $q) => $q->where('category_id', $filters['category_id']));
        }
        if ($filters['item_id']) {
            $query->where('item_id', $filters['item_id']);
        }

        $rows = $query->orderBy('item_name')->orderBy('unit')->get()->map(fn (Stock $s) => [
            'product' => $s->item_name,
            'category' => $s->item?->category?->name,
            'unit' => $s->unit,
            'opening_stock' => (float) $s->opening_stock,
            'stock_in' => (float) $s->total_in,
            'stock_out' => (float) $s->total_out,
            'quantity_on_hand' => (float) $s->quantity_on_hand,
            'reorder_level' => (float) $s->reorder_level,
            'value' => round((float) $s->total_value, 2),
        ])->values()->all();

        return ['rows' => $rows];
    }

    public function filterOptions(): array
    {
        return [
            'financial_years' => FinancialYear::options(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'customers' => Customer::orderBy('name')->get(['id', 'name']),
            'vendors' => Vendor::orderBy('name')->get(['id', 'name']),
            'billing_companies' => \App\Models\BillingCompany::query()
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'name', 'is_active', 'is_default']),
        ];
    }
}