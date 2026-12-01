<?php

namespace Webkul\Notification\Services;

use Illuminate\Support\Facades\DB;
use Webkul\Notification\Repositories\PushSubscriptionRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Shop\Helpers\LouzirApp;

class OrderNotifier
{
    public function __construct(
        protected OrderRepository $orders,
        protected PushSubscriptionRepository $subscriptions,
        protected PushSender $sender,
    ) {}

    /** Guest orders only: an order of an account must not follow a device once signed out. */
    public function link(string $hash, array $orderIds): void
    {
        $device = DB::table('push_subscriptions')->where('endpoint_hash', $hash)->value('id');
        $orders = DB::table('orders')->whereIn('id', $orderIds)->where('is_guest', 1)->pluck('id');

        if ($device && $orders->isNotEmpty()) {
            DB::table('push_order_devices')->insertOrIgnore($orders->map(fn ($id) => ['order_id' => $id, 'push_subscription_id' => $device])->all());
        }
    }

    /** The lock screen shows the order number and its step, never what was bought. */
    public function send(int $orderId, string $event): void
    {
        try {
            $order = $this->orders->find($orderId);
            if (! $order || ! LouzirApp::pushable($order->channel?->code) || ! LouzirApp::followsOrders($order->channel?->code)) {
                return;
            }

            $query = $this->subscriptions->getModel()->newQuery();
            $order->is_guest || ! $order->customer_id
                ? $query->whereIn('id', DB::table('push_order_devices')->where('order_id', $order->id)->select('push_subscription_id'))
                : $query->where('customer_id', $order->customer_id);

            $url = $order->is_guest || ! $order->customer_id ? url('/') : route('shop.customers.account.orders.view', $order->id);
            $jobs = $query->limit(20)->get()->map(fn ($device) => [$device, $this->sender->notification(
                trans('shop::louzir-app.order-'.$event.'-title', [], $device->locale),
                trans('shop::louzir-app.order-'.$event.'-body', ['number' => $order->increment_id], $device->locale),
                $device->locale, $url, 'order-'.$order->id,
            )])->all();

            $this->sender->send($jobs);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
