<?php

use Illuminate\Support\Facades\Route;

/*
 * Password reset / forgot-password is intentionally disabled for this deployment
 * (users are provisioned by administrators only).
 */

test('password reset routes are not registered', function () {
    expect(Route::has('password.request'))->toBeFalse();
    expect(Route::has('password.email'))->toBeFalse();
    expect(Route::has('password.reset'))->toBeFalse();
    expect(Route::has('password.store'))->toBeFalse();
});

test('forgot-password and reset-password paths are not available', function () {
    $this->get('/forgot-password')->assertNotFound();
    $this->post('/forgot-password', ['email' => 'user@example.com'])->assertNotFound();
    $this->get('/reset-password/some-token')->assertNotFound();
    $this->post('/reset-password', [
        'token' => 'token',
        'email' => 'user@example.com',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertNotFound();
});