<?php

require_once __DIR__.'/../Helpers/PhaseFlowHelpers.php';

use App\Http\Controllers\BillingController;
use App\Models\GstMaster;
use App\Models\Invoice;
use App\Models\Setting;
use App\Support\IndianCurrency;

if (! function_exists('phase4GstFive')) {
    function phase4GstFive(): GstMaster
    {
        return GstMaster::create([
            'tax_name' => 'GST 5% CASHEW',
            'classification' => 'taxable',
            'gst_percentage' => 5,
            'cgst_percentage' => 2.5,
            'sgst_percentage' => 2.5,
            'igst_percentage' => 5,
            'is_active' => true,
        ]);
    }
}

it('creates raw cashew intra state invoice pdf with client style numbering', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $gst5 = phase4GstFive();

    Setting::setValue('invoice_number_format', '{n}/{fy}');
    Setting::setValue('invoice_sequence_start', '1');
    Setting::setValue('company_name', 'MANJURI ENTERPRISE');

    $product = phase3Product($m['badam'], $m['kg'], $gst5, 'RAW CASHEW NUT', [
        'hsn_code' => '08013100',
        'qty' => 100000,
        'rate' => 176,
    ]);
    $customer = phase3Customer('19');

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => '2026-04-30',
        'customer_id' => $customer->id,
        'place_of_supply' => 'West Bengal',
        'place_of_supply_code' => '19',
        'product_items' => [
            [
                'stock_id' => $product['stock']->id,
                'category_id' => $m['badam']->id,
                'quantity' => 27000,
                'unit_price' => 176,
                'hsn_code' => '08013100',
            ],
        ],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::where('document_type', '!=', 'credit_note')->latest('id')->first();

    expect($invoice->invoice_number)->toMatch('/^\d+\/\d{2}-\d{2}$/');
    expect((float) $invoice->taxable_amount)->toBe(4752000.0);
    expect((float) $invoice->cgst_amount)->toBe(118800.0);
    expect((float) $invoice->sgst_amount)->toBe(118800.0);
    expect((float) $invoice->igst_amount)->toBe(0.0);
    expect((float) $invoice->total)->toBe(4989600.0);
    expect(IndianCurrency::toWords((float) $invoice->total))
        ->toBe('INR Forty Nine Lakh Eighty Nine Thousand Six Hundred Only.');

    $pdfResponse = $this->actingAs($admin)->get(route('billing.download', $invoice->id));
    $pdfResponse->assertOk();

    $path = storage_path('app/testing/invoice-sample.pdf');
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }
    file_put_contents($path, $pdfResponse->getContent());

    expect(file_exists($path))->toBeTrue();
    expect(filesize($path))->toBeGreaterThan(1000);
});

it('applies igst on interstate supply in pdf totals', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $gst5 = phase4GstFive();

    $product = phase3Product($m['feed'], $m['kg'], $gst5, 'Interstate Feed', [
        'qty' => 1000,
        'rate' => 100,
    ]);
    $customer = phase3Customer('27', 'Maharashtra');

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => '2026-05-15',
        'customer_id' => $customer->id,
        'place_of_supply' => 'Maharashtra',
        'place_of_supply_code' => '27',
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

    $invoice = Invoice::where('document_type', '!=', 'credit_note')->latest('id')->first();

    expect($invoice->supply_type)->toBe('inter');
    expect((float) $invoice->igst_amount)->toBeGreaterThan(0.0);
    expect((float) $invoice->cgst_amount)->toBe(0.0);
    expect((float) $invoice->sgst_amount)->toBe(0.0);

    $this->actingAs($admin)->get(route('billing.download', $invoice->id))->assertOk();
});

it('uses bill of supply title for exempted classification', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['feed'], $m['kg'], $m['exempt'], 'Exempt Feed', ['qty' => 50, 'rate' => 50]);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            [
                'stock_id' => $product['stock']->id,
                'category_id' => $m['feed']->id,
                'quantity' => 5,
                'unit_price' => 50,
            ],
        ],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::where('document_type', '!=', 'credit_note')->latest('id')->first();

    $resolveTitle = new ReflectionMethod(BillingController::class, 'resolveDocumentTitle');
    $title = $resolveTitle->invoke(app(BillingController::class), $invoice);

    expect($title)->toBe('BILL OF SUPPLY');
});