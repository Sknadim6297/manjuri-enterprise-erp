<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsManjuriReportSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MonthlyPurchaseExport implements FromArray, ShouldAutoSize, WithStyles
{
    use BuildsManjuriReportSheet;

    public function __construct(
        protected array $filters,
        protected array $data,
    ) {
    }

    public function array(): array
    {
        $dataRows = array_map(fn ($m) => [
            $m['label'],
            $m['gst'],
            $m['non_gst'],
            $m['month_total'],
        ], $this->data['months']);

        $t = $this->data['totals'];

        return $this->buildSheetRows(
            'Monthly Purchase Summary',
            $this->filters,
            ['Month', 'GST Purchases', 'Non-GST Purchases', 'Month Total'],
            $dataRows,
            [
                ['TOTAL GST PURCHASES', $t['gst']],
                ['TOTAL NON-GST PURCHASES', $t['non_gst']],
                ['TOTAL TAXABLE', $t['taxable']],
                ['TOTAL IGST', $t['igst']],
                ['TOTAL CGST', $t['cgst']],
                ['TOTAL SGST', $t['sgst']],
                ['TOTAL GST', $t['total_gst']],
                ['GRAND TOTAL', $t['grand_total']],
            ]
        );
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'size'  => 14]], 6 => ['font' => ['bold' => true]]];
    }
}