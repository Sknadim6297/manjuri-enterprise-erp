<?php

use Illuminate\Support\Facades\Route;

/*
 * Email verification is intentionally disabled for this deployment
 * (no public registration / verify-email Breeze routes).
 */

test('email verification routes are not registered', function () {
    expect(Route::has('verification.notice'))->toBeFalse();
    expect(Route::has('verification.verify'))->toBeFalse();
    expect(Route::has('verification.send'))->toBeFalse();
});

test('verify-email path is not available', function () {
    $this->get('/verify-email')->assertNotFound();
});