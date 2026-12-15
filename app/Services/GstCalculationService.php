<?php

namespace App\Services;

use App\Models\GstMaster;
use App\Models\Setting;
use InvalidArgumentException;

class GstCalculationService
{
    public const TAXABLE = 'taxable';
    public const EXEMPTED = 'exempted';
    public const EXEMPT = 'exempt';
    public const NIL_RATED = 'nil_rated';
    public const NON_GST = 'non_gst';
    public const NON_EXEMPTED = 'non_exempted';

    /**
     * Normalize classification aliases used in masters.
     */
    public function normalizeClassification(?string $classification): string
    {
        $value = strtolower(trim((string) $classification));

        return match ($value) {
            'exempt', 'exempted' => self::EXEMPTED,
            'nil', 'nil_rated', 'nil-rated' => self::NIL_RATED,
            'non_gst', 'non-gst', 'nongst' => self::NON_GST,
            'non_exempted', 'taxable', '' => self::TAXABLE,
            default => $value !== '' ? $value : self::TAXABLE,
        };
    }

    public function isZeroRated(string $classification): bool
    {
        return in_array($this->normalizeClassification($classification), [
            self::EXEMPTED,
            self::EXEMPT,
            self::NIL_RATED,
            self::NON_GST,
        ], true);
    }

    protected ?\App\Models\BillingCompany $billingCompany = null;

    public function useBillingCompany(?\App\Models\BillingCompany $company): static
    {
        $this->billingCompany = $company;

        return $this;
    }

    /**
     * Company state code from billing company (preferred) or global settings.
     */
    public function companyStateCode(): string
    {
        if ($this->billingCompany) {
            $code = $this->billingCompany->stateCodeResolved();
            if ($code !== '') {
                return $code;
            }

            $state = trim((string) ($this->billingCompany->state ?? ''));
            if ($state !== '') {
                return $this->stateNameToCode($state) ?? '';
            }
        }

        $explicit = trim((string) Setting::getValue('company_state_code', ''));
        if ($explicit !== '') {
            return str_pad(preg_replace('/\D/', '', $explicit) ?: $explicit, 2, '0', STR_PAD_LEFT);
        }

        $gstin = strtoupper(trim((string) Setting::getValue('company_gstin', '')));
        if (strlen($gstin) >= 2) {
            return substr($gstin, 0, 2);
        }

        $state = trim((string) Setting::getValue('company_state', ''));
        if ($state !== '') {
            return $this->stateNameToCode($state) ?? '';
        }

        return '';
    }

    /**
     * Determine place of supply and tax treatment.
     *
     * @return array{place_of_supply:string,place_of_supply_code:string,supply_type:string}
     */
    public function resolvePlaceOfSupply(?string $partyStateCode, ?string $partyStateName = null, ?string $explicitPlaceCode = null, ?string $explicitPlaceName = null): array
    {
        $code = str_pad(preg_replace('/\D/', '', (string) ($explicitPlaceCode ?: $partyStateCode)) ?: '', 2, '0', STR_PAD_LEFT);
        if ($code === '00' || $code === '') {
            $code = $this->stateNameToCode($explicitPlaceName ?: $partyStateName) ?? '';
        }

        $name = trim((string) ($explicitPlaceName ?: $partyStateName ?: ''));
        if ($name === '' && $code !== '') {
            $name = $this->stateCodeToName($code) ?? $code;
        }

        $companyCode = $this->companyStateCode();
        if ($companyCode === '' || $code === '') {
            throw new InvalidArgumentException('Company or place-of-supply state code is missing. Configure company GSTIN/state and party state before calculating GST.');
        }

        $supplyType = $companyCode === $code ? 'intra' : 'inter';

        return [
            'place_of_supply' => $name !== '' ? $name : $code,
            'place_of_supply_code' => $code,
            'supply_type' => $supplyType,
            'company_state_code' => $companyCode,
        ];
    }

    /**
     * Calculate a single line item. Rates must come from GST master / snapshots — never invent.
     *
     * @param  array{
     *   quantity:float|int|string,
     *   unit_rate:float|int|string,
     *   discount_amount?:float|int|string,
     *   discount_percentage?:float|int|string,
     *   gst_classification:string,
     *   gst_percentage?:float|int|string|null,
     *   cgst_percentage?:float|int|string|null,
     *   sgst_percentage?:float|int|string|null,
     *   igst_percentage?:float|int|string|null,
     *   gst_master_id?:int|null
     * }  $line
     * @return array<string, mixed>
     */
    public function calculateLine(array $line, string $supplyType): array
    {
        $qty = $this->money($line['quantity'] ?? 0, 4);
        $rate = $this->money($line['unit_rate'] ?? $line['unit_price'] ?? 0, 4);
        $gross = $this->money($qty * $rate, 2);

        $discountAmount = isset($line['discount_amount']) && $line['discount_amount'] !== null && $line['discount_amount'] !== ''
            ? $this->money($line['discount_amount'], 2)
            : 0.0;

        if ($discountAmount <= 0 && ! empty($line['discount_percentage'])) {
            $discountAmount = $this->money($gross * ((float) $line['discount_percentage'] / 100), 2);
        }

        if ($discountAmount > $gross) {
            throw new InvalidArgumentException('Discount cannot exceed gross line amount.');
        }

        $taxable = $this->money($gross - $discountAmount, 2);
        $classification = $this->normalizeClassification($line['gst_classification'] ?? self::TAXABLE);

        $cgstRate = 0.0;
        $sgstRate = 0.0;
        $igstRate = 0.0;
        $gstRate = 0.0;
        $cgst = 0.0;
        $sgst = 0.0;
        $igst = 0.0;

        if ($this->isZeroRated($classification)) {
            $gstRate = 0.0;
        } else {
            $rates = $this->resolveRates($line);
            $gstRate = $rates['gst_percentage'];

            if ($supplyType === 'intra') {
                $cgstRate = $rates['cgst_percentage'];
                $sgstRate = $rates['sgst_percentage'];
                if ($cgstRate <= 0 && $sgstRate <= 0 && $gstRate > 0) {
                    $cgstRate = $this->money($gstRate / 2, 3);
                    $sgstRate = $this->money($gstRate - $cgstRate, 3);
                }
                if ($cgstRate <= 0 || $sgstRate <= 0) {
                    throw new InvalidArgumentException('Incomplete GST configuration for taxable intra-state line (CGST/SGST required).');
                }
                $cgst = $this->money($taxable * $cgstRate / 100, 2);
                $sgst = $this->money($taxable * $sgstRate / 100, 2);
                $igst = 0.0;
                $igstRate = 0.0;
            } else {
                $igstRate = $rates['igst_percentage'] > 0 ? $rates['igst_percentage'] : $gstRate;
                if ($igstRate <= 0) {
                    throw new InvalidArgumentException('Incomplete GST configuration for taxable inter-state line (IGST required).');
                }
                $igst = $this->money($taxable * $igstRate / 100, 2);
                $cgst = 0.0;
                $sgst = 0.0;
                $cgstRate = 0.0;
                $sgstRate = 0.0;
            }
        }

        $totalGst = $this->money($cgst + $sgst + $igst, 2);
        $lineTotal = $this->money($taxable + $totalGst, 2);

        return [
            'quantity' => $qty,
            'unit_rate' => $rate,
            'gross_amount' => $gross,
            'discount_amount' => $discountAmount,
            'discount_percentage' => isset($line['discount_percentage']) ? $this->money($line['discount_percentage'], 2) : 0.0,
            'taxable_amount' => $taxable,
            'gst_classification' => $classification,
            'gst_rate' => $gstRate,
            'cgst_rate' => $cgstRate,
            'sgst_rate' => $sgstRate,
            'igst_rate' => $igstRate,
            'cgst_amount' => $cgst,
            'sgst_amount' => $sgst,
            'igst_amount' => $igst,
            'total_gst' => $totalGst,
            'line_total' => $lineTotal,
            'is_exempted' => $this->isZeroRated($classification),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array{lines:array<int,array>,totals:array<string,float|string>}
     */
    public function calculateDocument(array $lines, string $supplyType, float $roundOff = 0.0): array
    {
        $calculated = [];
        $gross = 0.0;
        $discount = 0.0;
        $taxable = 0.0;
        $exempted = 0.0;
        $cgst = 0.0;
        $sgst = 0.0;
        $igst = 0.0;

        foreach ($lines as $index => $line) {
            $row = $this->calculateLine($line, $supplyType);
            $row['index'] = $index;
            $calculated[] = $row;

            $gross = $this->money($gross + $row['gross_amount'], 2);
            $discount = $this->money($discount + $row['discount_amount'], 2);

            if ($row['is_exempted']) {
                $exempted = $this->money($exempted + $row['taxable_amount'], 2);
            } else {
                $taxable = $this->money($taxable + $row['taxable_amount'], 2);
            }

            $cgst = $this->money($cgst + $row['cgst_amount'], 2);
            $sgst = $this->money($sgst + $row['sgst_amount'], 2);
            $igst = $this->money($igst + $row['igst_amount'], 2);
        }

        $totalGst = $this->money($cgst + $sgst + $igst, 2);
        $beforeRound = $this->money($taxable + $exempted + $totalGst, 2);
        $grand = $this->money($beforeRound + $roundOff, 2);

        return [
            'lines' => $calculated,
            'totals' => [
                'gross_subtotal' => $gross,
                'total_discount' => $discount,
                'taxable_amount' => $taxable,
                'exempted_amount' => $exempted,
                'cgst_amount' => $cgst,
                'sgst_amount' => $sgst,
                'igst_amount' => $igst,
                'total_gst' => $totalGst,
                'round_off' => $this->money($roundOff, 2),
                'grand_total' => $grand,
                'supply_type' => $supplyType,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array{gst_percentage:float,cgst_percentage:float,sgst_percentage:float,igst_percentage:float}
     */
    protected function resolveRates(array $line): array
    {
        $gst = isset($line['gst_percentage']) ? (float) $line['gst_percentage'] : null;
        $cgst = isset($line['cgst_percentage']) ? (float) $line['cgst_percentage'] : null;
        $sgst = isset($line['sgst_percentage']) ? (float) $line['sgst_percentage'] : null;
        $igst = isset($line['igst_percentage']) ? (float) $line['igst_percentage'] : null;

        if ((! $gst || $gst <= 0) && ! empty($line['gst_master_id'])) {
            $master = GstMaster::query()->find($line['gst_master_id']);
            if (! $master) {
                throw new InvalidArgumentException('GST master not found for taxable product.');
            }
            $gst = (float) $master->gst_percentage;
            $cgst = (float) $master->cgst_percentage;
            $sgst = (float) $master->sgst_percentage;
            $igst = (float) $master->igst_percentage;
        }

        if ($gst === null || $gst < 0) {
            throw new InvalidArgumentException('Taxable product has incomplete GST rate configuration.');
        }

        return [
            'gst_percentage' => $this->money($gst, 3),
            'cgst_percentage' => $this->money($cgst ?? 0, 3),
            'sgst_percentage' => $this->money($sgst ?? 0, 3),
            'igst_percentage' => $this->money($igst ?? 0, 3),
        ];
    }

    public function money(float|int|string $value, int $scale = 2): float
    {
        return round((float) $value, $scale);
    }

    public function stateNameToCode(?string $name): ?string
    {
        if (! $name) {
            return null;
        }

        $map = $this->stateMap();
        $key = strtolower(trim($name));

        return $map[$key] ?? null;
    }

    public function stateCodeToName(?string $code): ?string
    {
        if (! $code) {
            return null;
        }

        $code = str_pad(preg_replace('/\D/', '', $code) ?: $code, 2, '0', STR_PAD_LEFT);
        foreach ($this->stateMap() as $name => $stateCode) {
            if ($stateCode === $code) {
                return ucwords($name);
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    protected function stateMap(): array
    {
        return [
            'jammu and kashmir' => '01',
            'himachal pradesh' => '02',
            'punjab' => '03',
            'chandigarh' => '04',
            'uttarakhand' => '05',
            'haryana' => '06',
            'delhi' => '07',
            'rajasthan' => '08',
            'uttar pradesh' => '09',
            'bihar' => '10',
            'sikkim' => '11',
            'arunachal pradesh' => '12',
            'nagaland' => '13',
            'manipur' => '14',
            'mizoram' => '15',
            'tripura' => '16',
            'meghalaya' => '17',
            'assam' => '18',
            'west bengal' => '19',
            'jharkhand' => '20',
            'odisha' => '21',
            'chhattisgarh' => '22',
            'madhya pradesh' => '23',
            'gujarat' => '24',
            'dadra and nagar haveli and daman and diu' => '26',
            'maharashtra' => '27',
            'karnataka' => '29',
            'goa' => '30',
            'lakshadweep' => '31',
            'kerala' => '32',
            'tamil nadu' => '33',
            'puducherry' => '34',
            'andaman and nicobar islands' => '35',
            'telangana' => '36',
            'andhra pradesh' => '37',
            'ladakh' => '38',
        ];
    }
}
