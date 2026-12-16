<?php

use App\Models\Setting;
use App\Models\GstMaster;
use App\Services\GstCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Setting::setValue('company_gstin', '19AAAAA0000A1Z5');
    Setting::setValue('company_state_code', '19');
    Setting::setValue('company_state', 'West Bengal');
    $this->gst = new GstCalculationService();
});

it('calculates intra-state CGST and SGST after discount', function () {
    $doc = $this->gst->calculateDocument([
        [
            'quantity' => 10,
            'unit_rate' => 100,
            'discount_percentage' => 10,
            'gst_classification' => 'taxable',
            'gst_percentage' => 18,
            'cgst_percentage' => 9,
            'sgst_percentage' => 9,
            'igst_percentage' => 18,
        ],
    ], 'intra');

    expect($doc['lines'][0]['taxable_amount'])->toBe(900.0)
        ->and($doc['lines'][0]['cgst_amount'])->toBe(81.0)
        ->and($doc['lines'][0]['sgst_amount'])->toBe(81.0)
        ->and($doc['lines'][0]['igst_amount'])->toBe(0.0)
        ->and($doc['totals']['grand_total'])->toBe(1062.0);
});

it('calculates inter-state IGST without CGST/SGST', function () {
    $doc = $this->gst->calculateDocument([
        [
            'quantity' => 2,
            'unit_rate' => 500,
            'discount_amount' => 0,
            'gst_classification' => 'taxable',
            'gst_percentage' => 12,
            'cgst_percentage' => 6,
            'sgst_percentage' => 6,
            'igst_percentage' => 12,
        ],
    ], 'inter');

    expect($doc['lines'][0]['igst_amount'])->toBe(120.0)
        ->and($doc['lines'][0]['cgst_amount'])->toBe(0.0)
        ->and($doc['lines'][0]['sgst_amount'])->toBe(0.0)
        ->and($doc['totals']['total_gst'])->toBe(120.0);
});

it('supports exempted and non-gst lines with zero tax', function () {
    $doc = $this->gst->calculateDocument([
        [
            'quantity' => 5,
            'unit_rate' => 40,
            'gst_classification' => 'exempted',
            'gst_percentage' => 18,
        ],
        [
            'quantity' => 1,
            'unit_rate' => 100,
            'gst_classification' => 'non_gst',
        ],
    ], 'intra');

    expect($doc['totals']['total_gst'])->toBe(0.0)
        ->and($doc['totals']['exempted_amount'])->toBe(300.0)
        ->and($doc['totals']['taxable_amount'])->toBe(0.0);
});

it('supports mixed GST rates in one document', function () {
    $doc = $this->gst->calculateDocument([
        [
            'quantity' => 1,
            'unit_rate' => 1000,
            'gst_classification' => 'taxable',
            'gst_percentage' => 5,
            'cgst_percentage' => 2.5,
            'sgst_percentage' => 2.5,
            'igst_percentage' => 5,
        ],
        [
            'quantity' => 1,
            'unit_rate' => 1000,
            'gst_classification' => 'taxable',
            'gst_percentage' => 18,
            'cgst_percentage' => 9,
            'sgst_percentage' => 9,
            'igst_percentage' => 18,
        ],
    ], 'intra');

    expect($doc['totals']['cgst_amount'])->toBe(115.0)
        ->and($doc['totals']['sgst_amount'])->toBe(115.0)
        ->and($doc['totals']['grand_total'])->toBe(2230.0);
});

it('supports taxable and non-gst lines together in one document', function () {
    $doc = $this->gst->calculateDocument([
        [
            'quantity' => 1,
            'unit_rate' => 100,
            'gst_classification' => 'taxable',
            'gst_percentage' => 5,
            'cgst_percentage' => 2.5,
            'sgst_percentage' => 2.5,
            'igst_percentage' => 5,
        ],
        [
            'quantity' => 1,
            'unit_rate' => 100,
            'gst_classification' => 'non_gst',
        ],
    ], 'intra');

    expect($doc['lines'][0]['total_gst'])->toBe(5.0)
        ->and($doc['lines'][1]['total_gst'])->toBe(0.0)
        ->and($doc['totals']['taxable_amount'])->toBe(100.0)
        ->and($doc['totals']['exempted_amount'])->toBe(100.0)
        ->and($doc['totals']['grand_total'])->toBe(205.0);
});

it('rejects incomplete GST config for taxable products', function () {
    $this->gst->calculateLine([
        'quantity' => 1,
        'unit_rate' => 100,
        'gst_classification' => 'taxable',
        'gst_percentage' => 0,
        'cgst_percentage' => 0,
        'sgst_percentage' => 0,
    ], 'intra');
})->throws(InvalidArgumentException::class);

it('resolves inter-state place of supply from party state code', function () {
    $pos = $this->gst->resolvePlaceOfSupply('27', 'Maharashtra');

    expect($pos['supply_type'])->toBe('inter')
        ->and($pos['place_of_supply_code'])->toBe('27');
});

it('normalizes alphabetic WB state code to intra-state West Bengal', function () {
    $pos = $this->gst->resolvePlaceOfSupply('WB', 'West Bengal');

    expect($pos['supply_type'])->toBe('intra')
        ->and($pos['place_of_supply_code'])->toBe('19');
});

it('allows nil-rated zero tax without requiring CGST/SGST', function () {
    $line = $this->gst->calculateLine([
        'quantity' => 10,
        'unit_rate' => 22,
        'discount_percentage' => 10,
        'gst_classification' => 'nil_rated',
        'gst_percentage' => 0,
    ], 'intra');

    expect($line['taxable_amount'])->toBe(198.0)
        ->and($line['total_gst'])->toBe(0.0)
        ->and($line['line_total'])->toBe(198.0);
});

it('calculates the reported purchase scenario at 18% intra after discount', function () {
    $line = $this->gst->calculateLine([
        'quantity' => 10,
        'unit_rate' => 22,
        'discount_percentage' => 10,
        'gst_classification' => 'taxable',
        'gst_percentage' => 18,
        'cgst_percentage' => 9,
        'sgst_percentage' => 9,
        'igst_percentage' => 18,
    ], 'intra');

    expect($line['taxable_amount'])->toBe(198.0)
        ->and($line['cgst_amount'])->toBe(17.82)
        ->and($line['sgst_amount'])->toBe(17.82)
        ->and($line['total_gst'])->toBe(35.64)
        ->and($line['line_total'])->toBe(233.64);
});

it('validates fractional GST master rates and rejects missing or inconsistent rates', function () {
    expect($this->gst->validateMasterRates('taxable', [
        'cgst_percentage' => 2.5,
        'sgst_percentage' => 2.5,
        'igst_percentage' => 5,
    ]))->toBe([])
        ->and($this->gst->validateMasterRates('taxable', []))->toHaveKeys([
            'cgst_percentage', 'sgst_percentage', 'igst_percentage',
        ])
        ->and($this->gst->validateMasterRates('taxable', [
            'cgst_percentage' => 2.5,
            'sgst_percentage' => 2.5,
            'igst_percentage' => 12,
        ]))->toHaveKey('igst_percentage')
        ->and($this->gst->validateMasterRates('non_gst', []))->toBe([]);
});

it('uses the saved GST rates for returns instead of current master rates', function () {
    $master = GstMaster::create([
        'tax_name' => 'Current 18 percent',
        'classification' => 'taxable',
        'gst_percentage' => 18,
        'cgst_percentage' => 9,
        'sgst_percentage' => 9,
        'igst_percentage' => 18,
        'is_active' => true,
    ]);
    $master->update([
        'classification' => 'non_gst',
        'gst_percentage' => 0,
        'cgst_percentage' => 0,
        'sgst_percentage' => 0,
        'igst_percentage' => 0,
    ]);

    $line = $this->gst->calculateLine([
        'quantity' => 1,
        'unit_rate' => 100,
        'gst_classification' => 'taxable',
        'gst_master_id' => $master->id,
        'gst_rate_snapshot' => true,
        'gst_percentage' => 5,
        'cgst_percentage' => 2.5,
        'sgst_percentage' => 2.5,
        'igst_percentage' => 5,
    ], 'intra');

    expect($line['gst_rate'])->toBe(5.0)
        ->and($line['cgst_rate'])->toBe(2.5)
        ->and($line['sgst_rate'])->toBe(2.5)
        ->and($line['total_gst'])->toBe(5.0);
});

it('uses linked GST Master classification over stale product metadata', function () {
    $master = GstMaster::create([
        'tax_name' => 'Non-GST master',
        'classification' => 'non_gst',
        'gst_percentage' => 0,
        'cgst_percentage' => 0,
        'sgst_percentage' => 0,
        'igst_percentage' => 0,
        'is_active' => true,
    ]);

    $line = $this->gst->calculateLine([
        'quantity' => 1,
        'unit_rate' => 100,
        'gst_classification' => 'taxable',
        'gst_percentage' => 0,
        'gst_master_id' => $master->id,
    ], 'intra');

    expect($line['gst_classification'])->toBe('non_gst')
        ->and($line['total_gst'])->toBe(0.0)
        ->and($line['line_total'])->toBe(100.0);
});

it('accepts a zero component when the configured intra-state rate remains positive', function () {
    $line = $this->gst->calculateLine([
        'quantity' => 1,
        'unit_rate' => 100,
        'gst_classification' => 'taxable',
        'gst_percentage' => 5,
        'cgst_percentage' => 0,
        'sgst_percentage' => 5,
        'igst_percentage' => 5,
    ], 'intra');

    expect($line['cgst_amount'])->toBe(0.0)
        ->and($line['sgst_amount'])->toBe(5.0)
        ->and($line['total_gst'])->toBe(5.0);
});

it('calculates standard taxable rates for intra-state and inter-state lines', function () {
    foreach ([5, 12, 18, 28] as $rate) {
        $half = $rate / 2;
        expect($this->gst->validateMasterRates('taxable', [
            'cgst_percentage' => $half,
            'sgst_percentage' => $half,
            'igst_percentage' => $rate,
        ]))->toBe([]);

        $line = [
            'quantity' => 1,
            'unit_rate' => 100,
            'gst_classification' => 'taxable',
            'gst_percentage' => $rate,
            'cgst_percentage' => $half,
            'sgst_percentage' => $half,
            'igst_percentage' => $rate,
        ];

        expect($this->gst->calculateLine($line, 'intra')['total_gst'])->toBe((float) $rate)
            ->and($this->gst->calculateLine($line, 'inter')['total_gst'])->toBe((float) $rate);
    }
});
