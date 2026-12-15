<?php

namespace App\Support;

use App\Models\Setting;

class InvoiceNumberFormatter
{
    public static function shortFinancialYear(string $financialYear): string
    {
        return strlen($financialYear) >= 5 ? substr($financialYear, 2) : $financialYear;
    }

    public static function formatInvoiceNumber(int $sequence, string $financialYear, ?string $format = null): string
    {
        $format = $format ?? Setting::getValue('invoice_number_format', '{n}/{fy}');
        $fy = self::shortFinancialYear($financialYear);

        return str_replace(['{n}', '{fy}'], [(string) $sequence, $fy], $format);
    }

    public static function formatCreditNoteNumber(int $sequence, string $financialYear): string
    {
        $fy = self::shortFinancialYear($financialYear);

        return 'CN-'.$sequence.'/'.$fy;
    }

    public static function parseInvoiceSequence(string $invoiceNumber, string $financialYear, ?string $format = null): ?int
    {
        $format = $format ?? Setting::getValue('invoice_number_format', '{n}/{fy}');
        $shortFy = self::shortFinancialYear($financialYear);

        if (preg_match('/^INV\/'.preg_quote($financialYear, '/').'\/(\d+)/i', $invoiceNumber, $matches)) {
            return (int) $matches[1];
        }

        $pattern = preg_quote($format, '/');
        $pattern = str_replace(
            ['\{n\}', '\{fy\}'],
            ['(\d+)', preg_quote($shortFy, '/')],
            $pattern
        );
        if (preg_match('/^'.$pattern.'$/i', $invoiceNumber, $matches)) {
            return (int) $matches[1];
        }

        if (preg_match('/^(\d+)\/'.preg_quote($shortFy, '/').'$/i', $invoiceNumber, $matches)) {
            return (int) $matches[1];
        }

        if (preg_match('/^(\d+)\/'.preg_quote($financialYear, '/').'$/i', $invoiceNumber, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    public static function parseCreditNoteSequence(string $invoiceNumber, string $financialYear): ?int
    {
        $shortFy = self::shortFinancialYear($financialYear);

        if (preg_match('/^CN-(\d+)\/'.preg_quote($shortFy, '/').'$/i', $invoiceNumber, $matches)) {
            return (int) $matches[1];
        }

        if (preg_match('/^CN\/'.preg_quote($financialYear, '/').'\/(\d+)/i', $invoiceNumber, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }
}