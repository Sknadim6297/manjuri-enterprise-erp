<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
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
            ['key' => 'company_address'],
            [
                'value' => '',
                'description' => 'Company Address',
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
            ['key' => 'company_phone_1'],
            [
                'value' => '',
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
                'value' => '',
                'description' => 'Company Email',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_gstin'],
            [
                'value' => '',
                'description' => 'Company GSTIN',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_state'],
            [
                'value' => '',
                'description' => 'Company State (place of supply / GST)',
            ]
        );

        Setting::updateOrCreate(
            ['key' => 'company_state_code'],
            [
                'value' => '',
                'description' => 'Company State Code (2-digit GST)',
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
