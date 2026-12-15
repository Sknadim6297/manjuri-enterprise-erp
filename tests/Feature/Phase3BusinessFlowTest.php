<?php

use App\Models\Invoice;
use App\Models\PurchaseBill;
use App\Models\Stock;
use App\Models\User;
use App\Services\InventoryService;

it('rejects fractional packet and peti but allows decimal kg', function () {
    $m = phase3BootstrapMasters();
    $svc = app(InventoryService::class);

    expect(fn () => $svc->assertQuantityAllowed($m['packet'], 1.5))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $svc->assertQuantityAllowed($m['peti'], 2.25))
        ->toThrow(InvalidArgumentException::class);
    expect($svc->assertQuantityAllowed($m['kg'], 2.5))->toBe(2.5);
});

it('rejects invalid category-unit combinations', function () {
    $m = phase3BootstrapMasters();
    $svc = app(InventoryService::class);
    $product = phase3Product($m['badam'], $m['kg'], $m['gst18'], 'Badam Premium');
    $item = $product['item']->fresh(['units', 'category.units']);

    expect(fn () => $svc->assertItemUnitAllowed($item, $m['peti']))
        ->toThrow(InvalidArgumentException::class);
});

it('keeps separate stock balances without conversions', function () {
    $m = phase3BootstrapMasters();
    $svc = app(InventoryService::class);
    $feed = phase3Product($m['feed'], $m['packet'], $m['gst18'], 'Feed Mix', ['qty' => 0]);
    $feed['item']->units()->sync([$m['packet']->id, $m['kg']->id]);

    $svc->applyMovement($feed['item'], $m['packet'], 10, 'in', 'test', 1, 'pkt in');
    $svc->applyMovement($feed['item'], $m['kg'], 25.5, 'in', 'test', 2, 'kg in');

    $pkt = Stock::where('item_id', $feed['item']->id)->where('unit_id', $m['packet']->id)->first();
    $kg = Stock::where('item_id', $feed['item']->id)->where('unit_id', $m['kg']->id)->first();

    expect((float) $pkt->quantity_on_hand)->toBe(10.0)
        ->and((float) $kg->quantity_on_hand)->toBe(25.5);
});

it('purchases and sells feed packet and kg with stock and gst snapshots', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $vendor = phase3Vendor('19');
    $customer = phase3Customer('19');

    $pkt = phase3Product($m['feed'], $m['packet'], $m['gst18'], 'Feed Packet A', ['rate' => 200]);
    $kg = phase3Product($m['feed'], $m['kg'], $m['gst18'], 'Feed KG A', ['rate' => 80]);
    $pkt['item']->units()->sync([$m['packet']->id, $m['kg']->id]);
    $kg['item']->units()->sync([$m['packet']->id, $m['kg']->id]);

    $this->actingAs($admin)->post(route('purchase-bills.store'), [
        'po_date' => now()->toDateString(),
        'vendor_id' => $vendor->id,
        'vendor_address' => $vendor->address,
        'deliver_address' => 'Godown',
        'expected_delivery' => now()->toDateString(),
        'supplier_invoice_number' => 'SUP-FEED-1',
        'supplier_invoice_date' => now()->toDateString(),
        'place_of_supply' => 'West Bengal',
        'place_of_supply_code' => '19',
        'status' => 'received',
        'gst_type' => 'intra',
        'cgst_percentage' => 0,
        'sgst_percentage' => 0,
        'igst_percentage' => 0,
        'subtotal' => 8020,
        'total' => 9463.6,
        'terms' => null,
        'notes' => null,
        'reference' => null,
        'items' => json_encode([
            [
                'item_id' => $pkt['item']->id,
                'unit_id' => $m['packet']->id,
                'hsn_code' => '9999',
                'quantity' => 20,
                'unit_price' => 200,
                'discount_percentage' => 0,
            ],
            [
                'item_id' => $kg['item']->id,
                'unit_id' => $m['kg']->id,
                'hsn_code' => '9999',
                'quantity' => 50.25,
                'unit_price' => 80,
                'discount_percentage' => 0,
            ],
        ]),
    ])->assertSessionHasNoErrors()->assertRedirect(route('purchase-bills.index'));

    expect((float) $pkt['stock']->fresh()->quantity_on_hand)->toBe(20.0);
    expect((float) $kg['stock']->fresh()->quantity_on_hand)->toBe(50.25);

    $bill = PurchaseBill::latest('id')->first();
    expect($bill->purchaseBillItems)->not->toBeEmpty();
    expect((float) $bill->purchaseBillItems->first()->cgst_amount)->toBeGreaterThan(0);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply' => 'West Bengal',
        'place_of_supply_code' => '19',
        'payment_method' => 'cash',
        'advance_payment' => 0,
        'product_items' => [
            [
                'stock_id' => $pkt['stock']->id,
                'category_id' => $m['feed']->id,
                'quantity' => 5,
                'unit_price' => 220,
                'discount_percentage' => 0,
                'hsn_code' => '9999',
            ],
            [
                'stock_id' => $kg['stock']->id,
                'category_id' => $m['feed']->id,
                'quantity' => 10.5,
                'unit_price' => 90,
                'discount_percentage' => 0,
                'hsn_code' => '9999',
            ],
        ],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::latest('id')->first();
    expect($invoice->supply_type)->toBe('intra')
        ->and((float) $invoice->cgst_amount)->toBeGreaterThan(0)
        ->and((float) $invoice->igst_amount)->toBe(0.0)
        ->and($invoice->productItems)->toHaveCount(2)
        ->and($invoice->productItems->first()->gst_classification)->not->toBeEmpty();

    expect((float) $pkt['stock']->fresh()->quantity_on_hand)->toBe(15.0);
    expect((float) $kg['stock']->fresh()->quantity_on_hand)->toBe(39.75);
});

it('handles fish peti/kg and badam kg purchase sale flows', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $vendor = phase3Vendor('19');
    $customer = phase3Customer('19');

    $fishPeti = phase3Product($m['fish'], $m['peti'], $m['gst18'], 'Fish Peti', ['rate' => 1500]);
    $fishKg = phase3Product($m['fish'], $m['kg'], $m['gst18'], 'Fish KG', ['rate' => 300]);
    $badam = phase3Product($m['badam'], $m['kg'], $m['gst18'], 'Badam KG', ['rate' => 500]);
    $fishPeti['item']->units()->sync([$m['peti']->id, $m['kg']->id]);
    $fishKg['item']->units()->sync([$m['peti']->id, $m['kg']->id]);

    $this->actingAs($admin)->post(route('purchase-bills.store'), [
        'po_date' => now()->toDateString(),
        'vendor_id' => $vendor->id,
        'vendor_address' => $vendor->address,
        'deliver_address' => 'Godown',
        'expected_delivery' => now()->toDateString(),
        'supplier_invoice_number' => 'SUP-FISH-1',
        'status' => 'received',
        'place_of_supply_code' => '19',
        'place_of_supply' => 'West Bengal',
        'gst_type' => 'intra',
        'subtotal' => 13825,
        'total' => 16313.5,
        'items' => json_encode([
            ['item_id' => $fishPeti['item']->id, 'unit_id' => $m['peti']->id, 'hsn_code' => '0301', 'quantity' => 4, 'unit_price' => 1500, 'discount_percentage' => 0],
            ['item_id' => $fishKg['item']->id, 'unit_id' => $m['kg']->id, 'hsn_code' => '0301', 'quantity' => 12.75, 'unit_price' => 300, 'discount_percentage' => 0],
            ['item_id' => $badam['item']->id, 'unit_id' => $m['kg']->id, 'hsn_code' => '0802', 'quantity' => 8, 'unit_price' => 500, 'discount_percentage' => 0],
        ]),
    ])->assertSessionHasNoErrors()->assertRedirect(route('purchase-bills.index'));

    $bill = PurchaseBill::latest('id')->first();
    expect($bill)->not->toBeNull()
        ->and($bill->status)->toBe('received');

    $petiBal = (float) Stock::where('item_id', $fishPeti['item']->id)->where('unit_id', $m['peti']->id)->value('quantity_on_hand');
    $badamBal = (float) Stock::where('item_id', $badam['item']->id)->where('unit_id', $m['kg']->id)->value('quantity_on_hand');
    expect($petiBal)->toBe(4.0);
    expect($badamBal)->toBe(8.0);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            ['stock_id' => $fishPeti['stock']->id, 'category_id' => $m['fish']->id, 'quantity' => 1, 'unit_price' => 1600, 'hsn_code' => '0301'],
            ['stock_id' => $fishKg['stock']->id, 'category_id' => $m['fish']->id, 'quantity' => 2.5, 'unit_price' => 320, 'hsn_code' => '0301'],
            ['stock_id' => $badam['stock']->id, 'category_id' => $m['badam']->id, 'quantity' => 3, 'unit_price' => 550, 'hsn_code' => '0802'],
        ],
    ])->assertRedirect();

    expect((float) $fishPeti['stock']->fresh()->quantity_on_hand)->toBe(3.0);
    expect((float) $badam['stock']->fresh()->quantity_on_hand)->toBe(5.0);
});

it('calculates inter-state IGST on sales', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('27', 'Maharashtra');
    $product = phase3Product($m['feed'], $m['kg'], $m['gst18'], 'Feed IGST', ['qty' => 20, 'rate' => 100]);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '27',
        'place_of_supply' => 'Maharashtra',
        'product_items' => [
            ['stock_id' => $product['stock']->id, 'category_id' => $m['feed']->id, 'quantity' => 2, 'unit_price' => 100, 'hsn_code' => '9999'],
        ],
    ])->assertRedirect();

    $invoice = Invoice::latest('id')->first();
    expect($invoice->supply_type)->toBe('inter')
        ->and((float) $invoice->igst_amount)->toBe(36.0)
        ->and((float) $invoice->cgst_amount)->toBe(0.0)
        ->and((float) $invoice->sgst_amount)->toBe(0.0);
});

it('allows exempted and non-gst purchases and sales', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $vendor = phase3Vendor('19');
    $customer = phase3Customer('19');
    $exemptItem = phase3Product($m['feed'], $m['kg'], $m['exempt'], 'Exempt Feed', ['rate' => 50]);
    $nonGstItem = phase3Product($m['badam'], $m['kg'], $m['nonGst'], 'Non GST Badam', ['rate' => 70]);

    $this->actingAs($admin)->post(route('purchase-bills.store'), [
        'po_date' => now()->toDateString(),
        'vendor_id' => $vendor->id,
        'vendor_address' => $vendor->address,
        'deliver_address' => 'Godown',
        'expected_delivery' => now()->toDateString(),
        'supplier_invoice_number' => 'SUP-ZERO-1',
        'status' => 'received',
        'place_of_supply_code' => '19',
        'gst_type' => 'intra',
        'subtotal' => 850,
        'total' => 850,
        'items' => json_encode([
            ['item_id' => $exemptItem['item']->id, 'unit_id' => $m['kg']->id, 'hsn_code' => '0000', 'quantity' => 10, 'unit_price' => 50, 'discount_percentage' => 0],
            ['item_id' => $nonGstItem['item']->id, 'unit_id' => $m['kg']->id, 'hsn_code' => '0000', 'quantity' => 5, 'unit_price' => 70, 'discount_percentage' => 0],
        ]),
    ])->assertSessionHasNoErrors()->assertRedirect(route('purchase-bills.index'));

    $bill = PurchaseBill::latest('id')->first();
    expect((float) ($bill->total_gst ?? $bill->tax ?? 0))->toBe(0.0);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            ['stock_id' => $exemptItem['stock']->id, 'category_id' => $m['feed']->id, 'quantity' => 2, 'unit_price' => 55, 'hsn_code' => '0000'],
            ['stock_id' => $nonGstItem['stock']->id, 'category_id' => $m['badam']->id, 'quantity' => 1, 'unit_price' => 75, 'hsn_code' => '0000'],
        ],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::latest('id')->first();
    expect($invoice)->not->toBeNull()
        ->and((float) $invoice->total_gst)->toBe(0.0)
        ->and((float) $invoice->exempted_amount)->toBeGreaterThan(0);
});

it('rejects insufficient stock and reverses stock on cancel', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['feed'], $m['packet'], $m['gst18'], 'Low Stock Feed', ['qty' => 2, 'rate' => 100]);

    $this->actingAs($admin)->from(route('billing.create'))->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            ['stock_id' => $product['stock']->id, 'category_id' => $m['feed']->id, 'quantity' => 5, 'unit_price' => 100, 'hsn_code' => '9999'],
        ],
    ])->assertRedirect()->assertSessionHasErrors();

    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(2.0);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            ['stock_id' => $product['stock']->id, 'category_id' => $m['feed']->id, 'quantity' => 1, 'unit_price' => 100, 'hsn_code' => '9999'],
        ],
    ])->assertRedirect();

    $invoice = Invoice::latest('id')->first();
    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(1.0);

    $this->actingAs($admin)->post(route('billing.cancel', $invoice->id))->assertRedirect();
    expect($invoice->fresh()->status)->toBe('cancelled');
    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(2.0);
});

it('keeps historical tax snapshots when gst master changes', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['feed'], $m['kg'], $m['gst18'], 'Snapshot Feed', ['qty' => 10, 'rate' => 100]);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            ['stock_id' => $product['stock']->id, 'category_id' => $m['feed']->id, 'quantity' => 1, 'unit_price' => 100, 'hsn_code' => '9999'],
        ],
    ])->assertRedirect();

    $invoice = Invoice::latest('id')->first();
    $line = $invoice->productItems()->first();
    $originalRate = (float) $line->gst_rate;

    $m['gst18']->update(['gst_percentage' => 28, 'cgst_percentage' => 14, 'sgst_percentage' => 14, 'igst_percentage' => 28]);

    expect((float) $line->fresh()->gst_rate)->toBe($originalRate);
});

it('records payments and outstanding balances', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['feed'], $m['kg'], $m['gst18'], 'Pay Feed', ['qty' => 10, 'rate' => 100]);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'advance_payment' => 50,
        'payment_method' => 'cash',
        'product_items' => [
            ['stock_id' => $product['stock']->id, 'category_id' => $m['feed']->id, 'quantity' => 1, 'unit_price' => 100, 'hsn_code' => '9999'],
        ],
    ])->assertRedirect();

    $invoice = Invoice::latest('id')->first();
    expect((float) $invoice->amount_paid)->toBe(50.0)
        ->and((float) $invoice->due_amount)->toBeGreaterThan(0)
        ->and($invoice->payment_status)->toBe('partial');
});

it('rejects unauthorized billing access', function () {
    $user = User::factory()->create(['is_super_admin' => false]);

    $this->actingAs($user)
        ->get(route('billing.index'))
        ->assertRedirect(route('dashboard'));
});

it('prevents duplicate supplier invoices for same vendor', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $vendor = phase3Vendor('19');
    $product = phase3Product($m['feed'], $m['kg'], $m['gst18'], 'Dup Feed', ['rate' => 100]);

    $payload = [
        'po_date' => now()->toDateString(),
        'vendor_id' => $vendor->id,
        'vendor_address' => $vendor->address,
        'deliver_address' => 'Godown',
        'expected_delivery' => now()->toDateString(),
        'supplier_invoice_number' => 'DUP-001',
        'status' => 'received',
        'place_of_supply_code' => '19',
        'gst_type' => 'intra',
        'subtotal' => 100,
        'total' => 118,
        'items' => json_encode([
            ['item_id' => $product['item']->id, 'unit_id' => $m['kg']->id, 'hsn_code' => '9999', 'quantity' => 1, 'unit_price' => 100, 'discount_percentage' => 0],
        ]),
    ];

    $this->actingAs($admin)->post(route('purchase-bills.store'), $payload)->assertRedirect();
    $this->actingAs($admin)->from(route('purchase-bills.create'))
        ->post(route('purchase-bills.store'), $payload)
        ->assertRedirect()
        ->assertSessionHasErrors();
});
