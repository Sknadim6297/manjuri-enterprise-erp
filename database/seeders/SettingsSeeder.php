<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    private const COMPOSED_ADDRESS = 'Village Khagrabani, P.O. Darua, Dist. Purba Medinipur, PIN 721401';

    private const DEFAULT_DECLARATION = 'We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.';

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Setting::updateOrCreate(
            ['key' => 'company_name'],
            [
                'value' => 'MANJURI ENTERPRISE',
                'description' => 'Company Name',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_village'],
            [
                'value' => 'Khagrabani',
                'description' => 'Company village',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_post_office'],
            [
                'value' => 'Darua',
                'description' => 'Company post office',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_district'],
            [
                'value' => 'Purba Medinipur',
                'description' => 'Company district',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_pin'],
            [
                'value' => '721401',
                'description' => 'Company PIN code',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_address'],
            [
                'value' => self::COMPOSED_ADDRESS,
                'description' => 'Company Address',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_addresses'],
            [
                'value' => json_encode([self::COMPOSED_ADDRESS]),
                'description' => 'Company address list (JSON)',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_address_2'],
            [
                'value' => '',
                'description' => 'Company Address Line 2',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_state'],
            [
                'value' => 'West Bengal',
                'description' => 'Company State (place of supply / GST)',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_state_code'],
            [
                'value' => '19',
                'description' => 'Company State Code (2-digit GST)',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_phone_1'],
            [
                'value' => '9932699883',
                'description' => 'Company Primary Phone Number',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_phone_2'],
            [
                'value' => '',
                'description' => 'Company Secondary Phone Number',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_phone_3'],
            [
                'value' => '',
                'description' => 'Company Tertiary Phone Number',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_email'],
            [
                'value' => 'skmasud78690@gmail.com',
                'description' => 'Company Email',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_gstin'],
            [
                'value' => '19CMDPS6689E1ZD',
                'description' => 'Company GSTIN',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_pan'],
            [
                'value' => '',
                'description' => 'Company PAN',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_declaration'],
            [
                'value' => self::DEFAULT_DECLARATION,
                'description' => 'Invoice declaration text',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_jurisdiction'],
            [
                'value' => '',
                'description' => 'Exclusive jurisdiction clause for invoices',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'authorised_signatory_label'],
            [
                'value' => 'Authorised Signatory',
                'description' => 'Signature block label on invoices',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'invoice_number_format'],
            [
                'value' => '{n}/{fy}',
                'description' => 'Invoice number format ({n} = sequence, {fy} = financial year)',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'invoice_sequence_start'],
            [
                'value' => '1',
                'description' => 'Starting invoice sequence number',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'use_text_branding'],
            [
                'value' => 'true',
                'description' => 'Use text-only branding (no logo)',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_logo'],
            [
                'value' => '',
                'description' => 'Company Logo URL (unused — text branding only)',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'payment_mode'],
            [
                'value' => 'CREDIT',
                'description' => 'Default Payment Mode',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'godown'],
            [
                'value' => '',
                'description' => 'Default Godown/Warehouse',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'transport'],
            [
                'value' => '',
                'description' => 'Default Transport Mode',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'bank'],
            [
                'value' => '',
                'description' => 'Bank Name',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'account_no'],
            [
                'value' => '',
                'description' => 'Bank Account Number',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'ifsc'],
            [
                'value' => '',
                'description' => 'IFSC Code',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'branch'],
            [
                'value' => '',
                'description' => 'Bank Branch',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'account_type'],
            [
                'value' => '',
                'description' => 'Bank Account Type',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'invoice_logo'],
            [
                'value' => '',
                'description' => 'Invoice logo (unused — text branding only)',
            ]
        );
    }
}