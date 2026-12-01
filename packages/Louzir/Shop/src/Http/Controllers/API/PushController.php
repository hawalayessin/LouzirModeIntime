<?php

namespace Webkul\Shop\Http\Controllers\API;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Webkul\Notification\Listeners\OrderPush;
use Webkul\Notification\Listeners\PushDevice;
use Webkul\Notification\Repositories\PushSubscriptionRepository;
use Webkul\Notification\Services\OrderNotifier;
use Webkul\Notification\Services\PushSender;
use Webkul\Notification\Services\Vapid;
use Webkul\Notification\Services\WebPushEncryption;
use Webkul\Shop\Helpers\LouzirApp;

class PushController extends APIController
{
    public function __construct(protected PushSubscriptionRepository $subscriptions) {}

    public function key(Vapid $vapid): JsonResponse
    {
        abort_unless(LouzirApp::pushable(), 404);

        return response()->json(['key' => $vapid->publicKey(), 'token' => csrf_token()])->header('Cache-Control', 'no-store, private');
    }

    /** Registers the device, or refreshes its owner and language. */
    public function store(OrderNotifier $orders): JsonResponse
    {
        abort_unless(LouzirApp::pushable(), 404);

        $data = request()->validate([
            'endpoint' => ['required', 'string', 'max:1000', fn ($attribute, $value, $fail) => PushSender::accepts($value) ?: $fail('validation.url')->translate()],
            'keys.p256dh' => ['required', 'string', 'max:100', fn ($attribute, $value, $fail) => WebPushEncryption::publicKey(WebPushEncryption::decode($value)) ?: $fail('validation.regex')->translate()],
            'keys.auth' => ['required', 'string', 'max:40', fn ($attribute, $value, $fail) => strlen(WebPushEncryption::decode($value)) === 16 ?: $fail('validation.regex')->translate()],
            'previous' => ['nullable', 'string', 'max:1000'],
            'offers' => ['nullable', 'boolean'],
        ]);

        $hash = hash('sha256', $data['endpoint']);
        $values = [
            'endpoint' => $data['endpoint'],
            'p256dh' => $data['keys']['p256dh'],
            'auth' => $data['keys']['auth'],
            'channel_id' => core()->getCurrentChannel()->id,
            'customer_id' => auth()->guard('customer')->id(),
            'locale' => app()->getLocale(),
        ];

        // Accepting news of an order never adds offers, nor removes those already accepted.
        $offers = $data['offers'] ?? null;

        DB::transaction(function () use ($hash, $values, $data, $offers) {
            // The browser replaced its address: the old one no longer answers.
            if (! empty($data['previous']) && $data['previous'] !== $data['endpoint']) {
                $this->find($data['previous'])->delete();
            }

            $now = now();
            DB::table('push_subscriptions')->upsert(
                [['endpoint_hash' => $hash, 'offers' => $offers ?? true, 'created_at' => $now, 'updated_at' => $now] + $values],
                ['endpoint_hash'],
                array_merge(array_keys($values), ['updated_at'], $offers ? ['offers'] : []),
            );
        });

        session()->put(PushDevice::SESSION, $hash);
        $orders->link($hash, session()->get(OrderPush::SESSION, []));

        return response()->json(['subscribed' => true]);
    }

    public function destroy(): JsonResponse
    {
        $data = request()->validate(['endpoint' => ['required', 'string', 'max:1000']]);
        $this->find($data['endpoint'])->delete();
        session()->forget(PushDevice::SESSION);

        return response()->json(['subscribed' => false]);
    }

    /** Only the device itself knows its endpoint. */
    private function find(string $endpoint)
    {
        return $this->subscriptions->getModel()->newQuery()->where('endpoint_hash', hash('sha256', $endpoint));
    }
}
