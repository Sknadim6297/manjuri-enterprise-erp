<?php

use App\Models\Category;
use App\Models\Customer;
use App\Models\GstMaster;
use App\Models\Item;
use App\Models\Setting;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vendor;

if (! function_exists('phase3Admin')) {
    function phase3Admin(): User
    {
        return User::factory()->create([
            'is_super_admin' => true,
            'email_verified_at' => now(),
        ]);
    }
}

if (! function_exists('phase3BootstrapMasters')) {
    function phase3BootstrapMasters(): array
    {
        Setting::setValue('company_gstin', '19TESTGST0001Z5');
        Setting::setValue('company_state_code', '19');
        Setting::setValue('company_state', 'West Bengal');

        $packet = Unit::create(['name' => 'Packet', 'code' => 'PKT', 'allows_decimal' => false, 'is_active' => true]);
        $kg = Unit::create(['name' => 'KG', 'code' => 'KG', 'allows_decimal' => true, 'is_active' => true]);
        $peti = Unit::create(['name' => 'Peti', 'code' => 'PETI', 'allows_decimal' => false, 'is_active' => true]);

        $feed = Category::create(['name' => 'Feed', 'is_active' => true, 'discount_percentage' => 0]);
        $fish = Category::create(['name' => 'Fish', 'is_active' => true, 'discount_percentage' => 0]);
        $badam = Category::create(['name' => 'Badam', 'is_active' => true, 'discount_percentage' => 0]);

        $feed->units()->sync([$packet->id, $kg->id]);
        $fish->units()->sync([$kg->id, $peti->id]);
        $badam->units()->sync([$kg->id]);

        $gst18 = GstMaster::create([
            'tax_name' => 'TEST GST 18',
            'classification' => 'taxable',
            'gst_percentage' => 18,
            'cgst_percentage' => 9,
            'sgst_percentage' => 9,
            'igst_percentage' => 18,
            'is_active' => true,
        ]);

        $exempt = GstMaster::create([
            'tax_name' => 'TEST EXEMPT',
            'classification' => 'exempted',
            'gst_percentage' => 0,
            'cgst_percentage' => 0,
            'sgst_percentage' => 0,
            'igst_percentage' => 0,
            'is_active' => true,
        ]);

        $nonGst = GstMaster::create([
            'tax_name' => 'TEST NON GST',
            'classification' => 'non_gst',
            'gst_percentage' => 0,
            'cgst_percentage' => 0,
            'sgst_percentage' => 0,
            'igst_percentage' => 0,
            'is_active' => true,
        ]);

        return compact('packet', 'kg', 'peti', 'feed', 'fish', 'badam', 'gst18', 'exempt', 'nonGst');
    }
}

if (! function_exists('phase3Product')) {
    function phase3Product(Category $category, Unit $unit, GstMaster $gst, string $name, array $extra = []): array
    {
        $item = Item::create(array_merge([
            'category_id' => $category->id,
            'name' => $name,
            'hsn_code' => $extra['hsn_code'] ?? '9999',
            'unit_type' => $unit->name,
            'primary_unit_id' => $unit->id,
            'default_unit_price' => $extra['rate'] ?? 100,
            'purchase_rate' => $extra['rate'] ?? 100,
            'selling_rate' => $extra['rate'] ?? 100,
            'gst_percentage' => $gst->gst_percentage,
            'gst_master_id' => $gst->id,
            'gst_classification' => $gst->classification,
            'is_active' => true,
        ], $extra['item'] ?? []));

        $item->units()->sync(array_unique(array_filter([
            $unit->id,
            $extra['secondary_unit_id'] ?? null,
        ])));

        $stock = Stock::create([
            'item_id' => $item->id,
            'unit_id' => $unit->id,
            'item_name' => $item->name,
            'unit' => $unit->name,
            'quantity_on_hand' => $extra['qty'] ?? 0,
            'opening_stock' => $extra['qty'] ?? 0,
            'unit_cost' => $extra['rate'] ?? 100,
            'selling_price' => $extra['rate'] ?? 100,
            'total_value' => ($extra['qty'] ?? 0) * ($extra['rate'] ?? 100),
            'reorder_level' => 0,
        ]);

        return compact('item', 'stock');
    }
}

if (! function_exists('phase3Customer')) {
    function phase3Customer(string $stateCode = '19', string $state = 'West Bengal'): Customer
    {
        return Customer::create([
            'name' => 'Test Customer '.$stateCode,
            'mobile_number' => '900000'.substr($stateCode, -2).rand(10, 99),
            'address' => 'Billing Addr',
            'delivery_address' => 'Ship Addr',
            'pincode' => '700001',
            'location' => $state,
            'state' => $state,
            'state_code' => $stateCode,
            'gst_number' => $stateCode.'AAAAA0000A1Z5',
            'is_gst_registered' => true,
            'is_active' => true,
            'source' => 'Other',
        ]);
    }
}

if (! function_exists('phase3Vendor')) {
    function phase3Vendor(string $stateCode = '19'): Vendor
    {
        return Vendor::create([
            'name' => 'Test Vendor '.$stateCode,
            'mobile_number' => '80000000'.substr($stateCode, -2),
            'address' => 'Vendor Addr',
            'pincode' => '700001',
            'location' => $stateCode === '19' ? 'West Bengal' : 'Maharashtra',
            'supply_of_goods' => 'Feed',
            'gst_number' => $stateCode.'BBBBB0000B1Z5',
            'state' => $stateCode === '19' ? 'West Bengal' : 'Maharashtra',
            'state_code' => $stateCode,
            'is_gst_registered' => true,
            'is_active' => true,
        ]);
    }
}