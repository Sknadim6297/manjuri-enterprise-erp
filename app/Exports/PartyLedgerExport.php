<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsManjuriReportSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PartyLedgerExport implements FromArray, ShouldAutoSize, WithStyles
{
    use BuildsManjuriReportSheet;

    public function __construct(
        protected array $filters,
        protected array $ledger,
    ) {
    }

    public function array(): array
    {
        $dataRows = array_map(fn ($row) => [
            $row['date'],
            $row['type'],
            $row['reference'],
            $row['debit'],
            $row['credit'],
            $row['balance'] ?? '',
        ], $this->ledger['entries']);

        $rows = [
            ['MANJURI ENTERPRISE'],
            ['Party Ledger — '.$this->ledger['party']['name']],
            ['Financial Year', $this->filters['financial_year'] ?? ''],
            ['Date Range', ($this->filters['date_from'] ?? '').' to '.($this->filters['date_to'] ?? '')],
            ['Opening Balance', $this->ledger['opening_balance']],
            [],
            ['Date', 'Type', 'Reference', 'Debit', 'Credit', 'Balance'],
        ];

        return array_merge($rows, $dataRows, [
            [],
            ['Closing Balance', '', '', '', '', $this->ledger['closing_balance']],
            ['Outstanding', '', '', '', '', $this->ledger['outstanding']],
        ]);
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'size' => 14]], 7 => ['font' => ['bold' => true]]];
    }
}