<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Prettus\Repository\Events\RepositoryEntityUpdated;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Customer\Models\Customer;
use Webkul\Notification\Listeners\OrderPush;
use Webkul\Notification\Services\OrderNotifier;
use Webkul\Notification\Services\PushSender;
use Webkul\Notification\Services\WebPushEncryption;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Shop\Helpers\LouzirApp;

beforeEach(function () {
    Mail::fake();
    Cache::flush();
    Http::preventStrayRequests();
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    DB::table('push_messages')->delete();
    DB::table('push_subscriptions')->delete();
    CoreConfig::where('code', 'like', LouzirApp::PREFIX.'%')->delete();
    event(new RepositoryEntityUpdated(app(CoreConfigRepository::class), new CoreConfig));

    $this->body = fn (string $id, array $extra = []) => $extra + [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$id,
        'keys' => ['p256dh' => WebPushEncryption::encode(WebPushEncryption::keyPair()[1]), 'auth' => WebPushEncryption::encode(random_bytes(16))],
    ];
    $this->device = fn (string $id, ?int $customer = null, string $locale = 'fr') => DB::table('push_subscriptions')->insertGetId([
        'endpoint' => ($body = ($this->body)($id))['endpoint'], 'endpoint_hash' => hash('sha256', $body['endpoint']), 'p256dh' => $body['keys']['p256dh'], 'auth' => $body['keys']['auth'],
        'channel_id' => core()->getDefaultChannel()->id, 'customer_id' => $customer, 'locale' => $locale,
    ]);
    $this->order = function (array $values = []) {
        $order = Order::factory()->create($values + ['is_guest' => 1, 'customer_id' => null, 'status' => 'pending', 'channel_id' => core()->getDefaultChannel()->id]);
        $order->payment()->create(['method' => 'moneytransfer']);

        return $order;
    };
    $this->reached = function () {
        app()->terminate();

        return Http::recorded()->map(fn ($pair) => basename($pair[0]->url()))->sort()->values()->all();
    };
});

it('announces each step to the devices of the account only', function () {
    $customer = Customer::factory()->create();
    $order = ($this->order)(['is_guest' => 0, 'customer_id' => $customer->id, 'customer_type' => Customer::class]);
    ($this->device)('phone', $customer->id);
    ($this->device)('laptop', $customer->id);
    ($this->device)('stranger', Customer::factory()->create()->id);
    ($this->device)('guest');

    expect(app(OrderRepository::class)->confirm($order->id))->toBeTrue();

    expect(($this->reached)())->toBe(['laptop', 'phone']);
});

it('writes each device in its language without naming the products', function () {
    $customer = Customer::factory()->create();
    $order = ($this->order)(['is_guest' => 0, 'customer_id' => $customer->id, 'customer_type' => Customer::class]);
    foreach (['fr', 'en', 'ar'] as $locale) {
        ($this->device)($locale, $customer->id, $locale);
    }
    $sent = [];
    $this->mock(PushSender::class, function ($mock) use (&$sent) {
        $mock->makePartial()->shouldReceive('send')->andReturnUsing(function ($jobs) use (&$sent) {
            foreach ($jobs as [$device, $payload]) {
                $sent[$device->locale] = $payload;
            }

            return [];
        });
    });

    foreach (['confirmed', 'shipped', 'canceled', 'refunded'] as $event) {
        app(OrderNotifier::class)->send($order->id, $event);
        foreach (['fr', 'en', 'ar'] as $locale) {
            expect($sent[$locale]['title'])->toBe(trans('shop::louzir-app.order-'.$event.'-title', [], $locale))->not->toContain('louzir-app')
                ->and($sent[$locale]['body'])->toContain($order->increment_id)->not->toContain(':number')
                ->and($sent[$locale]['url'])->toBe(route('shop.customers.account.orders.view', $order->id))
                ->and($sent[$locale]['tag'])->toBe('louzir-order-'.$order->id);
        }
        expect(array_unique(array_column($sent, 'title')))->toHaveCount(3);
    }
    expect($sent['ar']['dir'])->toBe('rtl');
});

it('follows a guest order on the device that placed it, subscribed before', function () {
    $this->postJson(route('shop.api.push.store'), ($this->body)('mine'))->assertOk();
    ($this->device)('other');
    $order = ($this->order)();
    Event::dispatch('checkout.order.save.after', $order);

    Event::dispatch('sales.order.confirm.after', $order);

    expect(($this->reached)())->toBe(['mine']);
});

it('follows a guest order on the device that placed it, subscribed after', function () {
    $order = ($this->order)();
    $this->withSession([OrderPush::SESSION => [$order->id]])->postJson(route('shop.api.push.store'), ($this->body)('mine', ['offers' => false]))->assertOk();
    $stranger = ($this->order)();

    Event::dispatch('sales.order.confirm.after', $order);
    Event::dispatch('sales.order.confirm.after', $stranger);

    expect(($this->reached)())->toBe(['mine']);
});

it('never ties the order of an account to a device', function () {
    $customer = Customer::factory()->create();
    $order = ($this->order)(['is_guest' => 0, 'customer_id' => $customer->id, 'customer_type' => Customer::class]);
    $this->withSession([OrderPush::SESSION => [$order->id]])->postJson(route('shop.api.push.store'), ($this->body)('mine'))->assertOk();

    expect(DB::table('push_order_devices')->count())->toBe(0);
    Event::dispatch('sales.order.confirm.after', $order);
    expect(($this->reached)())->toBe([]);
});

it('keeps order news apart from offers', function () {
    $channel = core()->getDefaultChannel()->id;
    $body = ($this->body)('mine', ['offers' => false]);
    $count = fn () => app(PushSender::class)->audience($channel, 'all')->count();

    $this->postJson(route('shop.api.push.store'), $body)->assertOk();
    expect($count())->toBe(0);

    // A routine refresh changes nothing; accepting offers does; following an order afterwards keeps them.
    $this->postJson(route('shop.api.push.store'), ['offers' => null] + $body)->assertOk();
    expect($count())->toBe(0);
    $this->postJson(route('shop.api.push.store'), ['offers' => true] + $body)->assertOk();
    expect($count())->toBe(1);
    $this->postJson(route('shop.api.push.store'), $body)->assertOk();
    expect($count())->toBe(1);
});

it('announces shipments and refunds once each, and only real cancellations', function () {
    $order = ($this->order)();
    DB::table('push_order_devices')->insert(['order_id' => $order->id, 'push_subscription_id' => ($this->device)('mine')]);
    $listener = app(OrderPush::class);
    $record = fn (int $id) => (object) ['id' => $id, 'order' => $order];

    $listener->shipped($record(1));
    $listener->shipped($record(1));
    $listener->shipped($record(2));
    $listener->refunded($record(1));
    $listener->canceled($order);
    $order->update(['status' => 'canceled']);
    $listener->canceled($order);
    $listener->canceled($order);

    expect(($this->reached)())->toHaveCount(4);
});

it('waits for the order to be saved', function () {
    $order = ($this->order)();
    DB::table('push_order_devices')->insert(['order_id' => $order->id, 'push_subscription_id' => ($this->device)('mine')]);

    try {
        DB::transaction(function () use ($order) {
            app(OrderPush::class)->shipped((object) ['id' => 9, 'order' => $order]);
            throw new RuntimeException('rolled back');
        });
    } catch (RuntimeException) {
    }

    expect(($this->reached)())->toBe([]);
});

it('can be turned off by the merchant', function (string $setting) {
    CoreConfig::create(['code' => LouzirApp::PREFIX.$setting, 'value' => '0', 'channel_code' => core()->getDefaultChannelCode()]);
    event(new RepositoryEntityUpdated(app(CoreConfigRepository::class), new CoreConfig));
    $order = ($this->order)();
    DB::table('push_order_devices')->insert(['order_id' => $order->id, 'push_subscription_id' => ($this->device)('mine')]);

    Event::dispatch('sales.order.confirm.after', $order);

    expect(($this->reached)())->toBe([]);
})->with(['push', 'orders']);

it('never disturbs an order when notifications fail', function () {
    Http::fake(fn () => throw new RuntimeException('network down'));
    $order = ($this->order)();
    DB::table('push_order_devices')->insert(['order_id' => $order->id, 'push_subscription_id' => ($this->device)('mine')]);
    $this->mock(OrderNotifier::class)->shouldReceive('link', 'send')->andThrow(new Error('broken'));
    session()->put('louzir_push_device', 'x');

    Event::dispatch('checkout.order.save.after', $order);

    expect(app(OrderRepository::class)->confirm($order->id))->toBeTrue()
        ->and($order->fresh()->status)->toBe('processing');
});
