<?php

namespace App\Exports\Concerns;

trait BuildsManjuriReportSheet
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $dataRows
     * @param  list<list<mixed>>  $footerRows
     * @return list<list<mixed>>
     */
    protected function buildSheetRows(string $title, array $filters, array $headings, array $dataRows, array $footerRows = []): array
    {
        $rows = [
            ['MANJURI ENTERPRISE'],
            [$title],
            ['Financial Year', $filters['financial_year'] ?? ''],
            ['Date Range', ($filters['date_from'] ?? '').' to '.($filters['date_to'] ?? '')],
            [],
            $headings,
        ];

        foreach ($dataRows as $row) {
            $rows[] = $row;
        }

        if ($footerRows !== []) {
            $rows[] = [];
            foreach ($footerRows as $footer) {
                $rows[] = $footer;
            }
        }

        return $rows;
    }
}