<?php

namespace Webkul\Notification\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        Event::listen('checkout.order.save.after', 'Webkul\Notification\Listeners\Order@createOrder');

        Event::listen('sales.order.update-status.after', 'Webkul\Notification\Listeners\Order@updateOrder');

        Event::listen('checkout.order.save.after', 'Webkul\Notification\Listeners\OrderPush@created');

        Event::listen('sales.order.confirm.after', 'Webkul\Notification\Listeners\OrderPush@confirmed');

        Event::listen('sales.shipment.save.after', 'Webkul\Notification\Listeners\OrderPush@shipped');

        Event::listen('sales.refund.save.after', 'Webkul\Notification\Listeners\OrderPush@refunded');

        Event::listen('sales.order.cancel.after', 'Webkul\Notification\Listeners\OrderPush@canceled');

        Event::listen('customer.after.login', 'Webkul\Notification\Listeners\PushDevice@claim');

        Event::listen('customer.after.logout', 'Webkul\Notification\Listeners\PushDevice@forget');
    }
}
