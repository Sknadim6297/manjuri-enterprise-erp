<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsManjuriReportSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockReportExport implements FromArray, ShouldAutoSize, WithStyles
{
    use BuildsManjuriReportSheet;

    public function __construct(
        protected array $filters,
        protected array $rows,
    ) {
    }

    public function array(): array
    {
        $dataRows = array_map(fn ($row) => [
            $row['product'],
            $row['category'],
            $row['unit'],
            $row['opening_stock'],
            $row['stock_in'],
            $row['stock_out'],
            $row['quantity_on_hand'],
            $row['reorder_level'],
            $row['value'],
        ], $this->rows);

        return $this->buildSheetRows(
            'Stock Report (Unit-wise)',
            $this->filters,
            ['Product', 'Category', 'Unit', 'Opening', 'Stock IN', 'Stock OUT', 'On Hand', 'Reorder', 'Value'],
            $dataRows
        );
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'size' => 14]], 6 => ['font' => ['bold' => true]]];
    }
}