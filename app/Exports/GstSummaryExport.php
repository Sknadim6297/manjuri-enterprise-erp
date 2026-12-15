<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsManjuriReportSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class GstSummaryExport implements FromArray, ShouldAutoSize, WithStyles
{
    use BuildsManjuriReportSheet;

    public function __construct(
        protected array $filters,
        protected array $summary,
    ) {
    }

    public function array(): array
    {
        $rows = [
            ['MANJURI ENTERPRISE'],
            ['GST Summary Report'],
            ['Financial Year', $this->filters['financial_year'] ?? ''],
            ['Date Range', ($this->filters['date_from'] ?? '').' to '.($this->filters['date_to'] ?? '')],
            [],
            ['Output GST', $this->summary['output_gst']],
            ['Purchase GST', $this->summary['purchase_gst']],
            ['Eligible ITC', $this->summary['eligible_itc']],
            ['Ineligible ITC', $this->summary['ineligible_itc']],
            [],
            ['HSN', 'Rate', 'Taxable', 'CGST', 'SGST', 'IGST', 'Total GST'],
        ];

        foreach ($this->summary['hsn_summary'] as $row) {
            $rows[] = [
                $row['hsn'], $row['rate'], $row['taxable'], $row['cgst'], $row['sgst'], $row['igst'], $row['total_gst'],
            ];
        }

        $rows[] = [];
        $rows[] = ['Rate-wise Summary'];
        $rows[] = ['Rate', 'Taxable', 'GST'];
        foreach ($this->summary['rate_summary'] as $row) {
            $rows[] = [$row['rate'], $row['taxable'], $row['gst']];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'size' => 14]]];
    }
}