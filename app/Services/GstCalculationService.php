<?php

namespace App\Services;

use App\Models\GstMaster;
use App\Models\Setting;
use App\Support\IndianStates;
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
            'non_exempted' => self::NON_EXEMPTED,
            'taxable', '' => self::TAXABLE,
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

    /**
     * Classifications that require a positive GST rate configuration.
     */
    public function requiresPositiveGstRate(string $classification): bool
    {
        return in_array($this->normalizeClassification($classification), [
            self::TAXABLE,
            self::NON_EXEMPTED,
        ], true);
    }

    /**
     * @param  array<string, mixed>  $rates
     * @return array<string, string>
     */
    public function validateMasterRates(string $classification, array $rates): array
    {
        if (! $this->requiresPositiveGstRate($classification)) {
            return [];
        }

        $errors = [];
        foreach (['cgst_percentage', 'sgst_percentage', 'igst_percentage'] as $field) {
            if (! array_key_exists($field, $rates) || $rates[$field] === null || $rates[$field] === '') {
                $errors[$field] = 'This GST rate is required for a taxable GST Master.';
                continue;
            }

            if (! is_numeric($rates[$field]) || ! is_finite((float) $rates[$field]) || (float) $rates[$field] < 0 || (float) $rates[$field] > 100) {
                $errors[$field] = 'Enter a valid GST rate between 0 and 100.';
            }
        }

        if ($errors !== []) {
            return $errors;
        }

        $cgst = (float) $rates['cgst_percentage'];
        $sgst = (float) $rates['sgst_percentage'];
        $igst = (float) $rates['igst_percentage'];

        if ($igst <= 0) {
            $errors['igst_percentage'] = 'Taxable products must have a positive configured GST rate.';
        }

        if (abs(($cgst + $sgst) - $igst) > 0.001) {
            $errors['igst_percentage'] = 'IGST must equal CGST plus SGST.';
        }

        return $errors;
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
            $code = IndianStates::normalize(
                $this->billingCompany->state_code,
                $this->billingCompany->state
            );
            if ($code !== '') {
                return $code;
            }

            $gstin = strtoupper(trim((string) ($this->billingCompany->gstin ?? '')));
            if (strlen($gstin) >= 2) {
                return IndianStates::normalize(substr($gstin, 0, 2));
            }
        }

        $explicit = trim((string) Setting::getValue('company_state_code', ''));
        $state = trim((string) Setting::getValue('company_state', ''));
        $code = IndianStates::normalize($explicit, $state);
        if ($code !== '') {
            return $code;
        }

        $gstin = strtoupper(trim((string) Setting::getValue('company_gstin', '')));
        if (strlen($gstin) >= 2) {
            return IndianStates::normalize(substr($gstin, 0, 2));
        }

        return '';
    }

    /**
     * Determine place of supply and tax treatment.
     *
     * @return array{place_of_supply:string,place_of_supply_code:string,supply_type:string,company_state_code:string}
     */
    public function resolvePlaceOfSupply(?string $partyStateCode, ?string $partyStateName = null, ?string $explicitPlaceCode = null, ?string $explicitPlaceName = null): array
    {
        $code = IndianStates::normalize(
            $explicitPlaceCode ?: $partyStateCode,
            $explicitPlaceName ?: $partyStateName
        );

        $name = trim((string) ($explicitPlaceName ?: $partyStateName ?: ''));
        if ($name === '' && $code !== '') {
            $name = IndianStates::nameFromCode($code) ?? $code;
        }

        $companyCode = $this->companyStateCode();
        if ($companyCode === '' || $code === '') {
            throw new InvalidArgumentException('Company or place-of-supply state code is missing. Configure company GSTIN/state and party state before calculating GST.');
        }

        $supplyType = $companyCode === $code ? 'intra' : 'inter';

        return [
            'place_of_supply' => $name !== '' ? $name : ($code),
            'place_of_supply_code' => $code,
            'supply_type' => $supplyType,
            'company_state_code' => $companyCode,
        ];
    }

    /**
     * Calculate a single line item. Rates must come from GST master / snapshots — never invent.
     *
     * @param  array<string, mixed>  $line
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
        $master = null;
        if (empty($line['gst_rate_snapshot']) && ! empty($line['gst_master_id'])) {
            $master = GstMaster::query()->find($line['gst_master_id']);
            if (! $master) {
                throw new InvalidArgumentException('GST Master not found for this product. Assign a valid GST Master in Product Master.');
            }
            $classification = $this->normalizeClassification($master->classification);
        }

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
            $rates = $this->resolveRates($line, $classification, $master);
            $gstRate = $rates['gst_percentage'];

            if ($supplyType === 'intra') {
                $cgstRate = $rates['cgst_percentage'];
                $sgstRate = $rates['sgst_percentage'];
                if ($cgstRate <= 0 && $sgstRate <= 0 && $gstRate > 0) {
                    $cgstRate = $this->money($gstRate / 2, 3);
                    $sgstRate = $this->money($gstRate - $cgstRate, 3);
                }
                if (($cgstRate + $sgstRate) <= 0) {
                    throw new InvalidArgumentException(
                        'Incomplete GST Master for taxable intra-state line: configure positive combined CGST and SGST rates on the product GST Master.'
                    );
                }
                $cgst = $this->money($taxable * $cgstRate / 100, 2);
                $sgst = $this->money($taxable * $sgstRate / 100, 2);
                $igst = 0.0;
                $igstRate = 0.0;
            } else {
                $igstRate = $rates['igst_percentage'] > 0 ? $rates['igst_percentage'] : $gstRate;
                if ($igstRate <= 0) {
                    throw new InvalidArgumentException(
                        'Incomplete GST Master for taxable inter-state line: configure IGST (or a positive GST %) on the product GST Master.'
                    );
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
    protected function resolveRates(array $line, string $classification, ?GstMaster $master = null): array
    {
        $gst = array_key_exists('gst_percentage', $line) && $line['gst_percentage'] !== null && $line['gst_percentage'] !== ''
            ? (float) $line['gst_percentage']
            : null;
        $cgst = array_key_exists('cgst_percentage', $line) && $line['cgst_percentage'] !== null && $line['cgst_percentage'] !== ''
            ? (float) $line['cgst_percentage']
            : null;
        $sgst = array_key_exists('sgst_percentage', $line) && $line['sgst_percentage'] !== null && $line['sgst_percentage'] !== ''
            ? (float) $line['sgst_percentage']
            : null;
        $igst = array_key_exists('igst_percentage', $line) && $line['igst_percentage'] !== null && $line['igst_percentage'] !== ''
            ? (float) $line['igst_percentage']
            : null;

        if (! $master && empty($line['gst_rate_snapshot']) && ! empty($line['gst_master_id'])) {
            $master = GstMaster::query()->find($line['gst_master_id']);
            if (! $master) {
                throw new InvalidArgumentException('GST Master not found for this product. Assign a valid GST Master in Product Master.');
            }
        }

        // Prefer GST Master rates when linked — avoids stale 0% on item rows.
        if ($master && empty($line['gst_rate_snapshot'])) {
            $gst = (float) $master->gst_percentage;
            $cgst = (float) $master->cgst_percentage;
            $sgst = (float) $master->sgst_percentage;
            $igst = (float) $master->igst_percentage;
        }

        if (($gst === null || $gst <= 0) && ($igst ?? 0) > 0) {
            $gst = $igst;
        }

        if ($gst === null) {
            throw new InvalidArgumentException('Taxable product has incomplete GST rate configuration. Link a GST Master with rates on the product.');
        }

        if ($this->requiresPositiveGstRate($classification) && $gst <= 0 && ($cgst ?? 0) <= 0 && ($sgst ?? 0) <= 0 && ($igst ?? 0) <= 0) {
            $label = $master?->tax_name ?: 'selected GST Master';
            throw new InvalidArgumentException(
                "Incomplete GST configuration for taxable product ({$label}): GST % is 0 with no CGST/SGST/IGST. Assign a GST Master that has the correct rate (e.g. 5%, 12%, 18%, 28%), or change the classification to Nil Rated / Exempt / Non-GST if zero tax applies."
            );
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
        $code = IndianStates::normalize(null, $name);

        return $code !== '' ? $code : null;
    }

    public function stateCodeToName(?string $code): ?string
    {
        return IndianStates::nameFromCode($code);
    }

    public function normalizeStateCode(?string $code, ?string $stateName = null): string
    {
        return IndianStates::normalize($code, $stateName);
    }

    /**
     * @deprecated Use IndianStates::map()
     * @return array<string, string>
     */
    protected function stateMap(): array
    {
        return IndianStates::map();
    }
}
