<?php

require_once __DIR__.'/../Helpers/PhaseFlowHelpers.php';

use App\Models\Invoice;
use App\Models\User;
use App\Support\FinancialYear;
use Illuminate\Support\Carbon;

it('respects financial year boundaries on sales summary', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['feed'], $m['packet'], $m['gst18'], 'FY Feed', ['qty' => 50, 'rate' => 100]);

    Carbon::setTestNow(Carbon::parse('2026-03-31'));
    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => '2026-03-31',
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            [
                'stock_id' => $product['stock']->id,
                'category_id' => $m['feed']->id,
                'quantity' => 1,
                'unit_price' => 100,
                'hsn_code' => '9999',
            ],
        ],
    ])->assertSessionHasNoErrors();

    Carbon::setTestNow(Carbon::parse('2026-04-01'));
    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => '2026-04-01',
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            [
                'stock_id' => $product['stock']->id,
                'category_id' => $m['feed']->id,
                'quantity' => 2,
                'unit_price' => 100,
                'hsn_code' => '9999',
            ],
        ],
    ])->assertSessionHasNoErrors();

    $fy2526 = '2025-26';
    $fy2627 = '2026-27';

    expect(FinancialYear::fromDate('2026-03-31'))->toBe($fy2526);
    expect(FinancialYear::fromDate('2026-04-01'))->toBe($fy2627);

    $page2526 = $this->actingAs($admin)->get(route('reports.sales', ['financial_year' => $fy2526]))
        ->assertInertia(fn ($page) => $page->component('Reports/Sales')->has('rows'))
        ->original['page']['props'];

    $page2627 = $this->actingAs($admin)->get(route('reports.sales', ['financial_year' => $fy2627]))
        ->assertInertia(fn ($page) => $page->component('Reports/Sales')->has('rows'))
        ->original['page']['props'];

    expect(count($page2526['rows']))->toBeGreaterThanOrEqual(1);
    expect(collect($page2526['rows'])->contains(fn ($r) => str_starts_with((string) $r['date'], '2026-03')))->toBeTrue();
    expect(collect($page2627['rows'])->contains(fn ($r) => str_starts_with((string) $r['date'], '2026-04')))->toBeTrue();
});

it('excludes cancelled invoices from dashboard totals', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['feed'], $m['packet'], $m['gst18'], 'Cancel Feed', ['qty' => 20, 'rate' => 100]);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            [
                'stock_id' => $product['stock']->id,
                'category_id' => $m['feed']->id,
                'quantity' => 2,
                'unit_price' => 100,
                'hsn_code' => '9999',
            ],
        ],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::latest('id')->first();
    $activeTotal = (float) $invoice->total;

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            [
                'stock_id' => $product['stock']->id,
                'category_id' => $m['feed']->id,
                'quantity' => 1,
                'unit_price' => 50,
                'hsn_code' => '9999',
            ],
        ],
    ])->assertSessionHasNoErrors();

    $toCancel = Invoice::latest('id')->first();
    $this->actingAs($admin)->post(route('billing.cancel', $toCancel->id))->assertRedirect();

    $dash = $this->actingAs($admin)->get(route('dashboard', [
        'financial_year' => FinancialYear::current(),
    ]))->assertInertia(fn ($page) => $page->component('Dashboard'));

    $cards = $dash->original['page']['props']['cards'];
    expect((float) $cards['total_sales'])->toBeGreaterThanOrEqual($activeTotal - 1);
    expect((float) $cards['total_sales'])->toBeLessThan($activeTotal + (float) $toCancel->total);
});

it('reconciles sales summary totals with invoice lines', function () {
    $admin = phase3Admin();
    $m = phase3BootstrapMasters();
    $customer = phase3Customer('19');
    $product = phase3Product($m['badam'], $m['kg'], $m['gst18'], 'Report Badam', ['qty' => 100, 'rate' => 200]);

    $this->actingAs($admin)->post(route('billing.store'), [
        'invoice_date' => now()->toDateString(),
        'customer_id' => $customer->id,
        'place_of_supply_code' => '19',
        'product_items' => [
            [
                'stock_id' => $product['stock']->id,
                'category_id' => $m['badam']->id,
                'quantity' => 5,
                'unit_price' => 200,
                'hsn_code' => '08013100',
            ],
        ],
    ])->assertSessionHasNoErrors();

    $invoice = Invoice::latest('id')->first();
    $lineTotal = (float) $invoice->productItems()->sum('total');

    $report = $this->actingAs($admin)->get(route('reports.sales', [
        'financial_year' => $invoice->financial_year,
    ]))->assertInertia(fn ($page) => $page->component('Reports/Sales'));

    $grand = $report->original['page']['props']['grand']['total_value'];
    expect(round((float) $grand, 2))->toBe(round($lineTotal, 2));
});

it('denies report access without billing daily_reports or gst permissions', function () {
    $user = User::factory()->create([
        'is_super_admin' => false,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)->get(route('reports.sales'))->assertForbidden();
});

it('downloads sales summary excel export', function () {
    $admin = phase3Admin();
    phase3BootstrapMasters();

    $this->actingAs($admin)->get(route('reports.sales.export', [
        'financial_year' => FinancialYear::current(),
    ]))->assertOk();
});