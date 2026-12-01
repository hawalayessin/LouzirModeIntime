<?php

namespace Webkul\Notification\Listeners;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Webkul\Notification\Services\OrderNotifier;
use Webkul\Sales\Contracts\Order;
use Webkul\Sales\Models\Order as OrderModel;

/**
 * Order news on the customer's devices, beside the e-mails. Nothing here may disturb an order.
 */
class OrderPush
{
    /** Guest orders placed during this visit. */
    public const SESSION = 'louzir_push_orders';

    public function __construct(protected OrderNotifier $notifier) {}

    public function created($order): void
    {
        $this->safely(function () use ($order) {
            if (! $order->is_guest || request()->routeIs('admin.*')) {
                return;
            }

            DB::afterCommit(fn () => $this->safely(function () use ($order) {
                session()->put(self::SESSION, array_slice(array_unique([...session()->get(self::SESSION, []), $order->id]), -10));

                if ($hash = session()->get(PushDevice::SESSION)) {
                    $this->notifier->link($hash, [$order->id]);
                }
            }));
        });
    }

    public function confirmed($order): void
    {
        $this->announce($order, 'confirmed', $order->id);
    }

    public function shipped($shipment): void
    {
        $this->announce($shipment->order, 'shipped', $shipment->id);
    }

    public function refunded($refund): void
    {
        $this->announce($refund->order, 'refunded', $refund->id);
    }

    /** A return also raises this event, without always cancelling the whole order. */
    public function canceled($order): void
    {
        if ($order?->status === OrderModel::STATUS_CANCELED) {
            $this->announce($order, 'canceled', $order->id);
        }
    }

    private function announce(?Order $order, string $event, int $reference): void
    {
        $this->safely(function () use ($order, $event, $reference) {
            if (! $order) {
                return;
            }

            $id = $order->id;
            DB::afterCommit(fn () => $this->safely(function () use ($id, $event, $reference) {
                if (Cache::add('louzir-push-order-'.$event.'-'.$reference, true, 86400)) {
                    dispatch(fn () => app(OrderNotifier::class)->send($id, $event))->afterResponse();
                }
            }));
        });
    }

    private function safely(callable $action): void
    {
        try {
            $action();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
