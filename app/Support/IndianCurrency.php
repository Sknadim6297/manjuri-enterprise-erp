<?php

namespace App\Support;

class IndianCurrency
{
    private const ONES = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
        'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const TENS = [
        '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety',
    ];

    /**
     * Amount in Indian English, e.g. INR Forty Nine Lakh Eighty Nine Thousand Six Hundred Only.
     */
    public static function toWords(float $amount): string
    {
        $rupees = (int) floor(abs($amount) + 0.00001);
        $paise = (int) round((abs($amount) - floor(abs($amount))) * 100);

        if ($paise === 100) {
            $rupees++;
            $paise = 0;
        }

        $words = 'INR '.self::convertIndian($rupees);

        if ($paise > 0) {
            $words .= ' And '.self::convertIndian($paise).' Paise';
        }

        return $words.' Only.';
    }

    private static function convertIndian(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        $parts = [];

        $crores = intdiv($number, 10000000);
        $number %= 10000000;
        $lakhs = intdiv($number, 100000);
        $number %= 100000;
        $thousands = intdiv($number, 1000);
        $number %= 1000;

        if ($crores > 0) {
            $parts[] = self::convertBelowHundred($crores).' Crore';
        }
        if ($lakhs > 0) {
            $parts[] = self::convertBelowHundred($lakhs).' Lakh';
        }
        if ($thousands > 0) {
            $parts[] = self::convertBelowHundred($thousands).' Thousand';
        }
        if ($number > 0) {
            $parts[] = self::convertBelowThousand($number);
        }

        return trim(implode(' ', $parts));
    }

    private static function convertBelowThousand(int $number): string
    {
        $parts = [];
        if ($number >= 100) {
            $parts[] = self::ONES[intdiv($number, 100)].' Hundred';
            $number %= 100;
        }
        if ($number > 0) {
            $parts[] = self::convertBelowHundred($number);
        }

        return trim(implode(' ', array_filter($parts)));
    }

    private static function convertBelowHundred(int $number): string
    {
        if ($number < 20) {
            return self::ONES[$number];
        }

        $tens = intdiv($number, 10);
        $ones = $number % 10;

        return trim(self::TENS[$tens].($ones > 0 ? ' '.self::ONES[$ones] : ''));
    }
}