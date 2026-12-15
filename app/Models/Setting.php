<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'description'
    ];

    protected $table = 'settings';

    /**
     * Get setting by key
     */
    public static function getValue($key, $default = null)
    {
        $setting = self::where('key', $key)->first();
        return $setting ? $setting->value : $default;
    }

    /**
     * Set setting value
     */
    public static function setValue($key, $value, $description = null)
    {
        return self::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'description' => $description]
        );
    }

    /**
     * Get all settings as key-value array
     */
    public static function getAll()
    {
        $settings = self::all();
        $result = [];
        foreach ($settings as $setting) {
            $result[$setting->key] = $setting->value;
        }
        return $result;
    }

    /**
     * Get company settings specifically
     */
    public static function getCompanySettings()
    {
        $companyLogo = self::getValue('company_logo', '');
        $companyAddresses = self::getCompanyAddresses();
        $composedAddress = self::getComposedCompanyAddress();

        return [
            'company_name' => self::getValue('company_name', 'MANJURI ENTERPRISE'),
            'company_address' => $companyAddresses[0] ?? $composedAddress,
            'company_address_2' => $companyAddresses[1] ?? self::getValue('company_address_2', ''),
            'company_addresses' => $companyAddresses,
            'company_village' => self::getValue('company_village', ''),
            'company_post_office' => self::getValue('company_post_office', ''),
            'company_district' => self::getValue('company_district', ''),
            'company_pin' => self::getValue('company_pin', ''),
            'company_state' => self::getValue('company_state', ''),
            'company_state_code' => self::getValue('company_state_code', ''),
            'company_phone_1' => self::getValue('company_phone_1', ''),
            'company_phone_2' => self::getValue('company_phone_2', ''),
            'company_phone_3' => self::getValue('company_phone_3', ''),
            'company_email' => self::getValue('company_email', ''),
            'company_gstin' => self::getValue('company_gstin', ''),
            'company_pan' => self::getValue('company_pan', ''),
            'company_declaration' => self::getValue(
                'company_declaration',
                'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.'
            ),
            'company_jurisdiction' => self::getValue('company_jurisdiction', ''),
            'authorised_signatory_label' => self::getValue('authorised_signatory_label', 'Authorised Signatory'),
            'invoice_number_format' => self::getValue('invoice_number_format', '{n}/{fy}'),
            'invoice_sequence_start' => (int) self::getValue('invoice_sequence_start', '1'),
            'company_logo' => self::normalizeAssetUrl($companyLogo),
            'use_text_branding' => filter_var(self::getValue('use_text_branding', 'true'), FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * Build a single-line company address from parts or the stored company_address value.
     */
    public static function getComposedCompanyAddress(): string
    {
        $stored = trim((string) self::getValue('company_address', ''));
        if ($stored !== '') {
            return $stored;
        }

        return self::buildCompanyAddressFromParts();
    }

    /**
     * Build address line from village / P.O. / district / PIN settings.
     */
    public static function buildCompanyAddressFromParts(): string
    {
        $segments = [];

        $village = trim((string) self::getValue('company_village', ''));
        if ($village !== '') {
            $segments[] = str_starts_with(strtolower($village), 'village ')
                ? $village
                : 'Village ' . $village;
        }

        $postOffice = trim((string) self::getValue('company_post_office', ''));
        if ($postOffice !== '') {
            $segments[] = str_starts_with(strtolower($postOffice), 'p.o.')
                ? $postOffice
                : 'P.O. ' . $postOffice;
        }

        $district = trim((string) self::getValue('company_district', ''));
        if ($district !== '') {
            $segments[] = str_starts_with(strtolower($district), 'dist.')
                ? $district
                : 'Dist. ' . $district;
        }

        $pin = trim((string) self::getValue('company_pin', ''));
        if ($pin !== '') {
            $segments[] = str_starts_with(strtoupper($pin), 'PIN')
                ? $pin
                : 'PIN ' . $pin;
        }

        return implode(', ', $segments);
    }

    /**
     * Persist address parts and keep company_address / company_addresses in sync.
     */
    public static function syncCompanyAddressFromParts(): void
    {
        $composed = self::buildCompanyAddressFromParts();
        if ($composed === '') {
            return;
        }

        self::setValue('company_address', $composed);

        $addresses = self::getCompanyAddresses();
        if (empty($addresses)) {
            self::setValue('company_addresses', json_encode([$composed]));
        }
    }

    /**
     * Return company addresses as a normalized list.
     * Falls back to legacy company_address and company_address_2 settings.
     */
    public static function getCompanyAddresses(): array
    {
        $stored = self::getValue('company_addresses', '');
        $addresses = [];

        if (!empty($stored)) {
            $decoded = json_decode($stored, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $addresses = $decoded;
            }
        }

        if (empty($addresses)) {
            $addresses = [
                self::getValue('company_address', ''),
                self::getValue('company_address_2', ''),
            ];
        }

        return array_values(array_filter(array_map(function ($address) {
            return trim((string) $address);
        }, $addresses), function ($address) {
            return $address !== '';
        }));
    }

    /**
     * Normalize saved logo path to a browser-safe URL.
     * Empty path returns empty string (text-only branding).
     */
    public static function normalizeAssetUrl(?string $path): string
    {
        if (empty($path)) {
            return '';
        }

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        if (Str::startsWith($path, ['storage/', '/storage/'])) {
            return asset(ltrim($path, '/'));
        }

        if (Str::startsWith($path, '/')) {
            return asset(ltrim($path, '/'));
        }

        return asset($path);
    }
}
