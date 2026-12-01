<?php

namespace Webkul\Notification\Listeners;

use Webkul\Notification\Repositories\PushSubscriptionRepository;

class PushDevice
{
    public const SESSION = 'louzir_push_device';

    public function __construct(protected PushSubscriptionRepository $subscriptions) {}

    /** The device becomes the one of the account that just signed in. */
    public function claim(): void
    {
        $this->assign(auth()->guard('customer')->id());
    }

    /** A shared device must not keep receiving messages meant for the account that just left it. */
    public function forget(): void
    {
        $this->assign(null);
    }

    private function assign(?int $customerId): void
    {
        // Signing in or out must never fail because of notifications.
        try {
            if ($hash = session()->get(self::SESSION)) {
                $this->subscriptions->getModel()->newQuery()->where('endpoint_hash', $hash)->update(['customer_id' => $customerId]);
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }
}
