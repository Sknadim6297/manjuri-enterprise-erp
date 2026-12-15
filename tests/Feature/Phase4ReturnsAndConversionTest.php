<?php

require_once __DIR__.'/../Helpers/PhaseFlowHelpers.php';

use App\Models\CreditNoteItem;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\PurchaseBill;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\InventoryService;

it('limits sales return quantities partial and full', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['feed'], $m['packet'], $m['gst18'], 'Return Feed', ['qty' => 20, 'rate' => 100]);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            [
                'stock_id' => $product['stock']->id,
                'category_id' => $m['feed']->id,
                'quantity' => 10,
                'unit_price' => 100,
                'hsn_code' => '9999',
            ],
        ],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::latest('id')->first();
    $line = $invoice->productItems()->first();
    $dueBefore = (float) $invoice->due_amount;
    $totalBefore = (float) $invoice->total;

    $this->actingAs($admin)->post(route('billing.return.store', $invoice->id), [
        'credit_note_date' => now()->toDateString(),
        'return_items' => [
            ['invoice_product_item_id' => $line->id, 'quantity_returned' => 4],
        ],
    ])->assertRedirect();

    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(14.0);
    $credit = Invoice::where('document_type', 'credit_note')->latest('id')->first();
    expect($credit)->not->toBeNull();
    expect(CreditNoteItem::where('invoice_id', $credit->id)->count())->toBe(1);
    expect((float) $invoice->fresh()->total)->toBeLessThan($totalBefore);
    expect((float) $invoice->fresh()->due_amount)->toBeLessThan($dueBefore);

    $this->actingAs($admin)->from(route('billing.return.create', $invoice->id))
        ->post(route('billing.return.store', $invoice->id), [
            'credit_note_date' => now()->toDateString(),
            'return_items' => [
                ['invoice_product_item_id' => $line->id, 'quantity_returned' => 7],
            ],
        ])->assertSessionHasErrors();
});

it('records purchase return with stock out', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $vendor = phase3Vendor('19');
    $product = phase3Product($m['feed'], $m['kg'], $m['gst18'], 'Purchase Return Feed', ['qty' => 0, 'rate' => 80]);

    $this->actingAs($admin)->post(route('purchase-bills.store'), [
        'po_date' => now()->toDateString(),
        'vendor_id' => $vendor->id,
        'vendor_address' => $vendor->address,
        'deliver_address' => 'Godown',
        'expected_delivery' => now()->toDateString(),
        'supplier_invoice_number' => 'SUP-RET-1',
        'status' => 'received',
        'place_of_supply_code' => '19',
        'gst_type' => 'intra',
        'subtotal' => 800,
        'total' => 944,
        'items' => json_encode([
            [
                'item_id' => $product['item']->id,
                'unit_id' => $m['kg']->id,
                'hsn_code' => '9999',
                'quantity' => 10,
                'unit_price' => 80,
                'discount_percentage' => 0,
            ],
        ]),
    ])->assertSessionHasNoErrors();

    $bill = PurchaseBill::where('document_type', '!=', 'debit_note')->latest('id')->first();
    $line = $bill->purchaseBillItems()->first();
    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(10.0);

    $this->actingAs($admin)->post(route('purchase-bills.return.store', $bill->id), [
        'debit_note_date' => now()->toDateString(),
        'return_items' => [
            ['purchase_bill_item_id' => $line->id, 'quantity_returned' => 3],
        ],
    ])->assertRedirect();

    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(7.0);
    expect(PurchaseBill::where('document_type', 'debit_note')->exists())->toBeTrue();
});

it('normalizes stock to primary unit when conversion factor is set', function () {
    $m = phase3BootstrapMasters();
    $svc = app(InventoryService::class);

    $item = Item::create([
        'category_id' => $m['fish']->id,
        'name' => 'Converted Fish',
        'hsn_code' => '0301',
        'unit_type' => $m['kg']->name,
        'primary_unit_id' => $m['kg']->id,
        'secondary_unit_id' => $m['peti']->id,
        'conversion_factor' => 10,
        'default_unit_price' => 100,
        'purchase_rate' => 100,
        'selling_rate' => 100,
        'gst_master_id' => $m['gst18']->id,
        'gst_classification' => 'taxable',
        'gst_percentage' => 18,
        'is_active' => true,
    ]);
    $item->units()->sync([$m['kg']->id, $m['peti']->id]);

    $svc->applyMovement($item, $m['peti'], 2, 'in', 'test', 99, 'peti in');

    $kgStock = Stock::where('item_id', $item->id)->where('unit_id', $m['kg']->id)->first();
    $petiStock = Stock::where('item_id', $item->id)->where('unit_id', $m['peti']->id)->first();

    expect($kgStock)->not->toBeNull()
        ->and((float) $kgStock->quantity_on_hand)->toBe(20.0)
        ->and($petiStock)->toBeNull();
});

it('keeps separate unit balances when no conversion factor is configured', function () {
    $m = phase3BootstrapMasters();
    $svc = app(InventoryService::class);
    $product = phase3Product($m['feed'], $m['packet'], $m['gst18'], 'No Conv Feed', ['qty' => 0]);
    $product['item']->units()->sync([$m['packet']->id, $m['kg']->id]);

    $svc->applyMovement($product['item'], $m['packet'], 5, 'in', 'test', 1, 'pkt');
    $svc->applyMovement($product['item'], $m['kg'], 3.5, 'in', 'test', 2, 'kg');

    expect((float) Stock::where('item_id', $product['item']->id)->where('unit_id', $m['packet']->id)->value('quantity_on_hand'))->toBe(5.0);
    expect((float) Stock::where('item_id', $product['item']->id)->where('unit_id', $m['kg']->id)->value('quantity_on_hand'))->toBe(3.5);
});

it('does not duplicate opening stock movements', function () {
    $m = phase3BootstrapMasters();
    $svc = app(InventoryService::class);
    $product = phase3Product($m['badam'], $m['kg'], $m['gst18'], 'Opening Once', ['qty' => 0]);

    $first = $svc->ensureOpeningStock($product['item'], $m['kg'], 12);
    $second = $svc->ensureOpeningStock($product['item'], $m['kg'], 12);

    expect($first)->not->toBeNull();
    expect($second)->toBeNull();
    expect(
        StockMovement::where('reference_type', Item::class)
            ->where('reference_id', $product['item']->id)
            ->where('unit_id', $m['kg']->id)
            ->where(function ($q) {
                $q->where('notes', 'like', '%[opening]%')
                    ->orWhere('notes', 'like', 'Opening stock%');
            })
            ->count()
    )->toBe(1);
});

it('cancels an invoice idempotently without double stock reversal', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['feed'], $m['packet'], $m['gst18'], 'Cancel Twice', ['qty' => 5, 'rate' => 100]);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            ['stock_id' => $product['stock']->id, 'category_id' => $m['feed']->id, 'quantity' => 2, 'unit_price' => 100, 'hsn_code' => '9999'],
        ],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::latest('id')->first();
    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(3.0);

    $this->actingAs($admin)->post(route('billing.cancel', $invoice->id))->assertRedirect();
    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(5.0);

    $reversed = StockMovement::where('reference_type', 'invoice')
        ->where('reference_id', $invoice->id)
        ->where('notes', 'like', '%[REVERSED]%')
        ->count();

    $this->actingAs($admin)->post(route('billing.cancel', $invoice->id))->assertRedirect();
    expect((float) $product['stock']->fresh()->quantity_on_hand)->toBe(5.0);
    expect(
        StockMovement::where('reference_type', 'invoice')
            ->where('reference_id', $invoice->id)
            ->where('notes', 'like', '%[REVERSED]%')
            ->count()
    )->toBe($reversed);
});