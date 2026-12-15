<?php

namespace App\Support;

/**
 * GSTIN / place-of-supply state code helpers (numeric GST codes + common aliases).
 */
class IndianStates
{
    /**
     * @return array<string, string> lowercase name/alias => 2-digit GST state code
     */
    public static function map(): array
    {
        return [
            'jammu and kashmir' => '01',
            'jammu & kashmir' => '01',
            'jk' => '01',
            'himachal pradesh' => '02',
            'hp' => '02',
            'punjab' => '03',
            'pb' => '03',
            'chandigarh' => '04',
            'ch' => '04',
            'uttarakhand' => '05',
            'ua' => '05',
            'uk' => '05',
            'haryana' => '06',
            'hr' => '06',
            'delhi' => '07',
            'dl' => '07',
            'nct of delhi' => '07',
            'rajasthan' => '08',
            'rj' => '08',
            'uttar pradesh' => '09',
            'up' => '09',
            'bihar' => '10',
            'br' => '10',
            'sikkim' => '11',
            'sk' => '11',
            'arunachal pradesh' => '12',
            'ar' => '12',
            'nagaland' => '13',
            'nl' => '13',
            'manipur' => '14',
            'mn' => '14',
            'mizoram' => '15',
            'mz' => '15',
            'tripura' => '16',
            'tr' => '16',
            'meghalaya' => '17',
            'ml' => '17',
            'assam' => '18',
            'as' => '18',
            'west bengal' => '19',
            'wb' => '19',
            'jharkhand' => '20',
            'jh' => '20',
            'odisha' => '21',
            'orissa' => '21',
            'or' => '21',
            'od' => '21',
            'chhattisgarh' => '22',
            'cg' => '22',
            'madhya pradesh' => '23',
            'mp' => '23',
            'gujarat' => '24',
            'gj' => '24',
            'dadra and nagar haveli and daman and diu' => '26',
            'daman and diu' => '26',
            'dadra and nagar haveli' => '26',
            'dn' => '26',
            'dd' => '26',
            'maharashtra' => '27',
            'mh' => '27',
            'karnataka' => '29',
            'ka' => '29',
            'goa' => '30',
            'ga' => '30',
            'lakshadweep' => '31',
            'ld' => '31',
            'kerala' => '32',
            'kl' => '32',
            'tamil nadu' => '33',
            'tn' => '33',
            'puducherry' => '34',
            'pondicherry' => '34',
            'py' => '34',
            'andaman and nicobar islands' => '35',
            'an' => '35',
            'telangana' => '36',
            'ts' => '36',
            'tg' => '36',
            'andhra pradesh' => '37',
            'ap' => '37',
            'ladakh' => '38',
            'la' => '38',
            'other territory' => '97',
            'other countries' => '96',
        ];
    }

    /**
     * Normalize any state code / alias / name to a 2-digit GST state code.
     */
    public static function normalize(?string $codeOrAlias, ?string $stateName = null): string
    {
        $raw = strtoupper(trim((string) $codeOrAlias));
        $digits = preg_replace('/\D/', '', $raw) ?: '';

        if ($digits !== '' && strlen($digits) <= 2) {
            return str_pad($digits, 2, '0', STR_PAD_LEFT);
        }

        if (strlen($digits) >= 2 && ctype_digit(substr($digits, 0, 2))) {
            // GSTIN prefix
            return substr($digits, 0, 2);
        }

        $map = self::map();

        if ($raw !== '') {
            $alias = strtolower($raw);
            if (isset($map[$alias])) {
                return $map[$alias];
            }
        }

        $name = strtolower(trim((string) $stateName));
        if ($name !== '' && isset($map[$name])) {
            return $map[$name];
        }

        return '';
    }

    public static function nameFromCode(?string $code): ?string
    {
        $normalized = self::normalize($code);
        if ($normalized === '') {
            return null;
        }

        foreach (self::map() as $name => $stateCode) {
            if ($stateCode === $normalized && strlen($name) > 2) {
                return ucwords($name);
            }
        }

        return null;
    }
}
