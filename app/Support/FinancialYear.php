<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use InvalidArgumentException;

class FinancialYear
{
    /** @var list<string> */
    public const MONTH_LABELS = [
        'APRIL', 'MAY', 'JUNE', 'JULY', 'AUGUST', 'SEPTEMBER',
        'OCTOBER', 'NOVEMBER', 'DECEMBER', 'JANUARY', 'FEBRUARY', 'MARCH',
    ];

    /**
     * Indian FY April–March, e.g. 2025-26
     */
    public static function fromDate(CarbonInterface|string $date): string
    {
        $d = $date instanceof CarbonInterface ? $date : Carbon::parse($date);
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

    public static function current(): string
    {
        return self::fromDate(Carbon::today());
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function range(string $financialYear): array
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $financialYear, $m)) {
            throw new InvalidArgumentException('Invalid financial year format: '.$financialYear);
        }

        $startYear = (int) $m[1];
        $from = Carbon::create($startYear, 4, 1)->startOfDay();
        $to = Carbon::create($startYear + 1, 3, 31)->endOfDay();

        return [$from, $to];
    }

    /**
     * Calendar month (1–12) for FY month index 0=April … 11=March.
     */
    public static function calendarMonthForFyIndex(int $fyMonthIndex): int
    {
        return $fyMonthIndex < 9 ? $fyMonthIndex + 4 : $fyMonthIndex - 8;
    }

    /**
     * @return list<string>
     */
    public static function options(int $pastYears = 3, int $futureYears = 1): array
    {
        $currentStart = (int) substr(self::current(), 0, 4);
        $years = [];

        for ($y = $currentStart - $pastYears; $y <= $currentStart + $futureYears; $y++) {
            $years[] = $y.'-'.substr((string) ($y + 1), -2);
        }

        return array_reverse($years);
    }
}
