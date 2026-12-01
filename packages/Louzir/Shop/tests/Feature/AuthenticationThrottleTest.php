<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Cache::flush();
    Mail::fake();
});

it('limits repeated login attempts across the customer form and API', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson(route('shop.api.customers.session.create'), [
            'email' => 'absent@example.invalid',
            'password' => 'invalid-password',
        ])->assertForbidden();
    }

    $this->postJson(route('shop.customer.session.create'), [
        'email' => 'ABSENT@example.invalid',
        'password' => 'invalid-password',
    ])->assertStatus(429)->assertHeader('Retry-After');
});

it('limits newsletter requests before sending any mail', function () {
    for ($i = 0; $i < 5; $i++) {
        $this->postJson(route('shop.subscription.store'), [])->assertUnprocessable();
    }

    $this->postJson(route('shop.subscription.store'), [])->assertStatus(429);
    Mail::assertNothingSent();
});

it('returns real not-found responses for invalid catalogue paths', function () {
    foreach (['/.env', '/.git/config', '/missing.html', '/does-not-exist-audit-20261028'] as $path) {
        $this->get($path)->assertNotFound();
    }
});

it('returns not found instead of crashing for an absent booking', function () {
    $this->getJson('/booking-slots/2147483647?date=2026-10-28')->assertNotFound();
});
