<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsManjuriReportSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalesSummaryExport implements FromArray, ShouldAutoSize, WithStyles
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
            $row['invoice_no'],
            $row['company_name'] ?? '',
            $row['party_name'],
            $row['party_gst'],
            $row['product_details'],
            $row['hsn'],
            $row['quantity'],
            $row['unit'],
            $row['taxable_amount'],
            $row['igst'],
            $row['sgst'],
            $row['cgst'],
            $row['total_gst'],
            $row['total_value'],
            $row['gst_rate'],
        ], $this->summary['rows']);

        $g = $this->summary['grand'];
        $s = $this->summary['subtotals'];

        return $this->buildSheetRows(
            'Sales Summary Report',
            $this->filters,
            [
                'Date', 'Invoice No.', 'Billing Company', 'Party Name', 'Party GST No.', 'Product Details', 'HSN',
                'Quantity', 'Unit', 'Taxable Amount', 'IGST', 'SGST', 'CGST', 'Total GST', 'Total Value', 'GST Rate',
            ],
            $dataRows,
            [
                ['GST Sales Subtotal', '', '', '', '', '', '', '', '', '', '', '', '', '', $s['gst_sales']],
                ['Non-GST Sales Subtotal', '', '', '', '', '', '', '', '', '', '', '', '', '', $s['non_gst_sales']],
                ['Grand Total Taxable', '', '', '', '', '', '', '', '', $g['taxable']],
                ['Grand Total GST', '', '', '', '', '', '', '', '', '', $g['igst'], $g['cgst'], $g['sgst'], $g['total_gst'], $g['total_value']],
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