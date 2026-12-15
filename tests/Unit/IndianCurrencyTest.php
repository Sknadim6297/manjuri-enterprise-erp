<?php

use App\Support\IndianCurrency;

it('formats amount in indian english words', function () {
    expect(IndianCurrency::toWords(4989600))->toBe('INR Forty Nine Lakh Eighty Nine Thousand Six Hundred Only.');
});