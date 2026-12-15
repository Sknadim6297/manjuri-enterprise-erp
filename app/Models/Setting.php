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

        return [
            'company_name' => self::getValue('company_name', 'MANJURI ENTERPRISE'),
            'company_address' => $companyAddresses[0] ?? self::getValue('company_address', ''),
            'company_address_2' => $companyAddresses[1] ?? self::getValue('company_address_2', ''),
            'company_addresses' => $companyAddresses,
            'company_phone_1' => self::getValue('company_phone_1', ''),
            'company_phone_2' => self::getValue('company_phone_2', ''),
            'company_phone_3' => self::getValue('company_phone_3', ''),
            'company_email' => self::getValue('company_email', ''),
            'company_gstin' => self::getValue('company_gstin', ''),
            'company_logo' => self::normalizeAssetUrl($companyLogo),
            'use_text_branding' => true,
        ];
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
