<?php

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Webkul\Sales\Models\Order;
use Webkul\Shop\Listeners\Order as OrderListener;

it('reports a broken notification without interrupting order confirmation', function () {
    Exceptions::fake();
    Mail::shouldReceive('queue')->once()->andThrow(new TypeError('Invalid notification recipient'));
    $order = Order::factory()->create(['customer_email' => null]);

    app(OrderListener::class)->afterConfirmed($order);

    Exceptions::assertReported(TypeError::class);
});
