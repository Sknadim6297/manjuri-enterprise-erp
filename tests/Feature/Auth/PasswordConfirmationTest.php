<?php

use Illuminate\Support\Facades\Route;

/*
 * Password confirmation is intentionally disabled for this deployment
 * (no confirm-password Breeze routes).
 */

test('password confirmation routes are not registered', function () {
    expect(Route::has('password.confirm'))->toBeFalse();
});

test('confirm-password path is not available', function () {
    $this->get('/confirm-password')->assertNotFound();
    $this->post('/confirm-password', ['password' => 'password'])->assertNotFound();
});