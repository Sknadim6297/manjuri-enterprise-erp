<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\PurchaseBill;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;

class GSTController extends Controller
{
    /**
     * Display GST management dashboard
     */
    public function index(Request $request)
    {
        $request->validate([
            'filter_type' => 'nullable|in:daily,monthly,custom,all_time',
            'report_date' => 'nullable|date',
            'report_month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'gst_rate' => 'nullable|numeric|min:0|max:100'
        ]);

        $filterType = $request->input('filter_type', 'all_time');
        $range = $this->resolveDateRange($request, $filterType);
        $fromDate = $range['from'];
        $toDate = $range['to'];
        $gstRate = $request->gst_rate;

        // Calculate Output GST (from Sales Invoices)
        $outputGST = $this->calculateOutputGST($fromDate, $toDate, $gstRate);

        // Calculate Input GST (from Purchase Bills)
        $inputGST = $this->calculateInputGST($fromDate, $toDate, $gstRate);

        // Calculate Net GST
        $netGST = $outputGST['total'] - $inputGST['total'];
        $status = $netGST > 0 ? 'payable' : ($netGST < 0 ? 'refund' : 'balanced');

        return Inertia::render('GST/Index', [
            'gstSummary' => [
                'output_gst' => $outputGST['total'],
                'input_gst' => $inputGST['total'],
                'net_gst' => abs($netGST),
                'status' => $status,
                'output_count' => $outputGST['count'],
                'input_count' => $inputGST['count'],
                'output_taxable' => $outputGST['taxable_total'],
                'input_taxable' => $inputGST['taxable_total'],
                'period' => [
                    'from' => $fromDate->format('Y-m-d'),
                    'to' => $toDate->format('Y-m-d')
                ]
            ],
            'outputGSTDetails' => $outputGST['details'],
            'inputGSTDetails' => $inputGST['details'],
            'outputRateSummary' => $outputGST['rate_summary'],
            'inputRateSummary' => $inputGST['rate_summary'],
            'filters' => [
                'filter_type' => $filterType,
                'report_date' => $request->input('report_date', Carbon::today()->format('Y-m-d')),
                'report_month' => $request->input('report_month', Carbon::today()->format('Y-m')),
                'from_date' => $request->input('from_date'),
                'to_date' => $request->input('to_date'),
                'gst_rate' => $request->input('gst_rate')
            ]
        ]);
    }

    private function resolveDateRange(Request $request, string $filterType): array
    {
        if ($filterType === 'all_time') {
            return [
                'from' => Carbon::create(1970, 1, 1)->startOfDay(),
                'to' => Carbon::today()->endOfDay(),
            ];
        }

        if ($filterType === 'daily') {
            $date = $request->filled('report_date')
                ? Carbon::parse($request->report_date)
                : Carbon::today();

            return [
                'from' => $date->copy()->startOfDay(),
                'to' => $date->copy()->endOfDay(),
            ];
        }

        if ($filterType === 'custom' && $request->filled('from_date') && $request->filled('to_date')) {
            return [
                'from' => Carbon::parse($request->from_date)->startOfDay(),
                'to' => Carbon::parse($request->to_date)->endOfDay(),
            ];
        }

        $month = $request->filled('report_month')
            ? Carbon::createFromFormat('Y-m', $request->report_month)
            : Carbon::today();

        return [
            'from' => $month->copy()->startOfMonth()->startOfDay(),
            'to' => $month->copy()->endOfMonth()->endOfDay(),
        ];
    }

    /**
     * Calculate Output GST from sales invoices
     */
    private function calculateOutputGST($fromDate, $toDate, $gstRate = null)
    {
        $query = Invoice::whereDate('invoice_date', '>=', $fromDate->toDateString())
            ->whereDate('invoice_date', '<=', $toDate->toDateString())
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->where(function ($q) {
                $q->whereNull('document_type')
                    ->orWhereIn('document_type', ['tax_invoice', 'bill_of_supply']);
            })
            ->with(['customer', 'productItems']);

        $invoices = $query->get();
        $summary = $this->emptyGstSummary();

        foreach ($invoices as $invoice) {
            if ($invoice->productItems->isNotEmpty()) {
                foreach ($invoice->productItems as $line) {
                    $this->appendGstSummaryLine($summary, $gstRate, (float) $line->gst_rate, (float) $line->taxable_amount, (float) $line->cgst_amount, (float) $line->sgst_amount, (float) $line->igst_amount, [
                        'invoice_number' => $invoice->invoice_number,
                        'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
                        'customer_name' => $invoice->customer->name ?? 'N/A',
                        'total_amount' => $line->total,
                    ]);
                }
            } else {
                $taxable = max(0, (float) ($invoice->taxable_amount ?? $invoice->subtotal ?? 0));
                $this->appendGstSummaryLine($summary, $gstRate, $this->documentGstRate($invoice), $taxable, (float) ($invoice->cgst_amount ?? 0), (float) ($invoice->sgst_amount ?? 0), (float) ($invoice->igst_amount ?? 0), [
                    'invoice_number' => $invoice->invoice_number,
                    'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
                    'customer_name' => $invoice->customer->name ?? 'N/A',
                    'total_amount' => $invoice->total,
                    'fallback_gst' => $this->documentGstAmount($invoice),
                ]);
            }
        }

        usort($summary['details'], function ($a, $b) {
            return strcmp($a['invoice_date'], $b['invoice_date']);
        });

        $rateSummary = array_values($summary['rate_summary']);
        usort($rateSummary, function ($a, $b) {
            return $a['rate'] <=> $b['rate'];
        });

        foreach ($rateSummary as &$rateRow) {
            $rateRow['taxable'] = round($rateRow['taxable'], 2);
            $rateRow['gst'] = round($rateRow['gst'], 2);
        }
        unset($rateRow);

        return [
            'total' => round($summary['total_gst'], 2),
            'taxable_total' => round($summary['taxable_total'], 2),
            'count' => count(array_unique(array_filter(array_column($summary['details'], 'invoice_number')))),
            'details' => $summary['details'],
            'rate_summary' => $rateSummary,
        ];
    }

    /**
     * Calculate Input GST from purchase bills
     */
    private function calculateInputGST($fromDate, $toDate, $gstRate = null)
    {
        $query = PurchaseBill::whereDate('po_date', '>=', $fromDate->toDateString())
            ->whereDate('po_date', '<=', $toDate->toDateString())
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->whereNull('document_type')->orWhere('document_type', '!=', 'debit_note');
            })
            ->with(['vendor', 'purchaseBillItems']);

        $purchaseBills = $query->get();
        $summary = $this->emptyGstSummary();

        foreach ($purchaseBills as $bill) {
            if ($bill->purchaseBillItems->isNotEmpty()) {
                foreach ($bill->purchaseBillItems as $line) {
                    $this->appendGstSummaryLine($summary, $gstRate, (float) $line->gst_rate, (float) $line->taxable_amount, (float) $line->cgst_amount, (float) $line->sgst_amount, (float) $line->igst_amount, [
                        'po_number' => $bill->po_number,
                        'po_date' => $bill->po_date->format('Y-m-d'),
                        'vendor_name' => $bill->vendor->name ?? 'N/A',
                        'itc_eligible' => (bool) ($bill->itc_eligible ?? false),
                        'total_amount' => $line->total,
                    ]);
                }
            } else {
                $billTaxable = (float) ($bill->taxable_amount ?? $bill->gross_amount ?? $bill->subtotal ?? 0);
                $fallbackGst = $this->documentGstAmount($bill);
                $this->appendGstSummaryLine($summary, $gstRate, $this->documentGstRate($bill), $billTaxable, (float) ($bill->cgst_amount ?? 0), (float) ($bill->sgst_amount ?? 0), (float) ($bill->igst_amount ?? 0), [
                    'po_number' => $bill->po_number,
                    'po_date' => $bill->po_date->format('Y-m-d'),
                    'vendor_name' => $bill->vendor->name ?? 'N/A',
                    'itc_eligible' => (bool) ($bill->itc_eligible ?? false),
                    'total_amount' => $bill->total,
                    'fallback_gst' => $fallbackGst,
                ]);
            }
        }

        usort($summary['details'], function ($a, $b) {
            return strcmp($a['po_date'], $b['po_date']);
        });

        $rateSummary = array_values($summary['rate_summary']);
        usort($rateSummary, function ($a, $b) {
            return $a['rate'] <=> $b['rate'];
        });

        foreach ($rateSummary as &$rateRow) {
            $rateRow['taxable'] = round($rateRow['taxable'], 2);
            $rateRow['gst'] = round($rateRow['gst'], 2);
        }
        unset($rateRow);

        return [
            'total' => round($summary['total_gst'], 2),
            'taxable_total' => round($summary['taxable_total'], 2),
            'count' => count(array_unique(array_filter(array_column($summary['details'], 'po_number')))),
            'details' => $summary['details'],
            'rate_summary' => $rateSummary,
        ];
    }

    private function emptyGstSummary(): array
    {
        return ['total_gst' => 0.0, 'taxable_total' => 0.0, 'rate_summary' => [], 'details' => []];
    }

    private function appendGstSummaryLine(array &$summary, ?string $rateFilter, float $rate, float $taxable, float $cgst, float $sgst, float $igst, array $detail): void
    {
        $gst = isset($detail['fallback_gst'])
            ? (float) $detail['fallback_gst']
            : $cgst + $sgst + $igst;
        unset($detail['fallback_gst']);

        if ($rateFilter !== null && abs($rate - (float) $rateFilter) > 0.001) {
            return;
        }
        if ($gst <= 0 && $taxable <= 0) {
            return;
        }

        $rateKey = number_format($rate, 2, '.', '');
        $summary['total_gst'] += $gst;
        $summary['taxable_total'] += $taxable;
        $summary['rate_summary'][$rateKey] ??= [
            'rate' => (float) $rateKey,
            'taxable' => 0.0,
            'gst' => 0.0,
            'cgst' => 0.0,
            'sgst' => 0.0,
            'igst' => 0.0,
            'count' => 0,
        ];
        $summary['rate_summary'][$rateKey]['taxable'] += $taxable;
        $summary['rate_summary'][$rateKey]['gst'] += $gst;
        $summary['rate_summary'][$rateKey]['cgst'] += $cgst;
        $summary['rate_summary'][$rateKey]['sgst'] += $sgst;
        $summary['rate_summary'][$rateKey]['igst'] += $igst;
        $summary['rate_summary'][$rateKey]['count']++;
        $summary['details'][] = array_merge($detail, [
            'gst_rate' => $rate,
            'taxable_amount' => round($taxable, 2),
            'cgst_amount' => round($cgst, 2),
            'sgst_amount' => round($sgst, 2),
            'igst_amount' => round($igst, 2),
            'gst_amount' => round($gst, 2),
        ]);
    }

    private function documentGstRate(Invoice|PurchaseBill $document): float
    {
        $gstRate = (float) ($document->gst_percentage ?? 0);
        if ($gstRate > 0) {
            return $gstRate;
        }

        $igstRate = (float) ($document->igst_percentage ?? 0);

        return $igstRate > 0
            ? $igstRate
            : (float) (($document->cgst_percentage ?? 0) + ($document->sgst_percentage ?? 0));
    }

    private function documentGstAmount(Invoice|PurchaseBill $document): float
    {
        $gst = (float) ($document->total_gst ?? 0);
        if ($gst <= 0) {
            $gst = (float) ($document->cgst_amount ?? 0)
                + (float) ($document->sgst_amount ?? 0)
                + (float) ($document->igst_amount ?? 0);
        }
        if ($gst <= 0) {
            $gst = (float) ($document->tax ?? 0);
        }

        return $gst;
    }
}