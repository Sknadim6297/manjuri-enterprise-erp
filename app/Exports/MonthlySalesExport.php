<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsManjuriReportSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MonthlySalesExport implements FromArray, ShouldAutoSize, WithStyles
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
            'Monthly Sales Summary',
            $this->filters,
            ['Month', 'GST Sales', 'Non-GST Sales', 'Month Total'],
            $dataRows,
            [
                ['TOTAL GST SALES', $t['gst']],
                ['TOTAL NON-GST SALES', $t['non_gst']],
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
        return [1 => ['font' => ['bold' => true, 'size' => 14]], 6 => ['font' => ['bold' => true]]];
    }
}