<?php

namespace App\Support;

use Carbon\CarbonInterface;

class FinancialYear
{
    /**
     * Indian FY April–March, e.g. 2025-26
     */
    public static function fromDate(CarbonInterface|string $date): string
    {
        $d = $date instanceof CarbonInterface ? $date : \Carbon\Carbon::parse($date);
        $year = (int) $d->format('Y');
        $month = (int) $d->format('n');

        if ($month >= 4) {
            $start = $year;
            $end = $year + 1;
        } else {
            $start = $year - 1;
            $end = $year;
        }

        return $start.'-'.substr((string) $end, -2);
    }
}
