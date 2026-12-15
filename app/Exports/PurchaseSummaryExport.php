<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsManjuriReportSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PurchaseSummaryExport implements FromArray, ShouldAutoSize, WithStyles
{
    use BuildsManjuriReportSheet;

    public function __construct(
        protected array $filters,
        protected array $summary,
    ) {
    }

    public function array(): array
    {
        $dataRows = array_map(fn ($row) => [
            $row['date'],
            $row['supplier_invoice_no'],
            $row['party_name'],
            $row['gstin'],
            $row['product_details'],
            $row['hsn'],
            $row['quantity'],
            $row['unit'],
            $row['taxable_value'],
            $row['igst'],
            $row['cgst'],
            $row['sgst'],
            $row['total_gst'],
            $row['total_invoice_value'],
            $row['gst_rate'],
        ], $this->summary['rows']);

        $g = $this->summary['grand'];
        $s = $this->summary['subtotals'];

        return $this->buildSheetRows(
            'Purchase Summary Report',
            $this->filters,
            [
                'Date', 'Supplier Invoice No.', 'Party Name', 'GSTIN', 'Product Details', 'HSN',
                'Quantity', 'Unit', 'Taxable Value', 'IGST', 'CGST', 'SGST', 'Total GST', 'Total Invoice Value', 'GST Rate',
            ],
            $dataRows,
            [
                ['GST Purchase Subtotal', '', '', '', '', '', '', '', '', '', '', '', '', $s['gst_purchases']],
                ['Non-GST Purchase Subtotal', '', '', '', '', '', '', '', '', '', '', '', '', $s['non_gst_purchases']],
                ['Eligible ITC', '', '', '', '', '', '', '', '', '', '', '', $s['eligible_itc']],
                ['Grand Total', '', '', '', '', '', '', '', $g['taxable'], $g['igst'], $g['cgst'], $g['sgst'], $g['total_gst'], $g['total_value']],
            ]
        );
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            6 => ['font' => ['bold' => true]],
        ];
    }
}