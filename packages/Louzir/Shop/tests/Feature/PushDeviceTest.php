<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Prettus\Repository\Events\RepositoryEntityUpdated;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Customer\Models\Customer;
use Webkul\Notification\Services\PushSender;
use Webkul\Notification\Services\Vapid;
use Webkul\Notification\Services\WebPushEncryption;
use Webkul\Shop\Helpers\LouzirApp;

function pushDevice(string $id = 'one'): array
{
    return [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$id,
        'keys' => ['p256dh' => WebPushEncryption::encode(WebPushEncryption::keyPair()[1]), 'auth' => WebPushEncryption::encode(random_bytes(16))],
    ];
}

function appSetting(string $name, string $value): void
{
    CoreConfig::where('code', LouzirApp::PREFIX.$name)->delete();
    CoreConfig::create(['code' => LouzirApp::PREFIX.$name, 'value' => $value, 'channel_code' => core()->getDefaultChannelCode()]);
    event(new RepositoryEntityUpdated(app(CoreConfigRepository::class), new CoreConfig));
    request()->attributes->remove('core.config.values');
}

beforeEach(function () {
    DB::table('push_messages')->delete();
    DB::table('push_subscriptions')->delete();
    CoreConfig::where('code', 'like', LouzirApp::PREFIX.'%')->delete();
    event(new RepositoryEntityUpdated(app(CoreConfigRepository::class), new CoreConfig));
});

it('matches the encryption example of RFC 8291', function () {
    $public = WebPushEncryption::decode('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
    $der = hex2bin('30770201010420').WebPushEncryption::decode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw').hex2bin('a00a06082a8648ce3d030107a144034200').$public;
    $private = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n");

    $body = WebPushEncryption::encrypt(
        'When I grow up, I want to be a watermelon',
        'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4',
        'BTBZMqHH6r4Tts7J_aSIgg', [$private, $public], WebPushEncryption::decode('DGv6ra1nlYgDCS1FRnbzlw'),
    );

    expect(WebPushEncryption::encode($body))->toBe('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN');
});

it('signs requests with a stable key whose private part is encrypted', function () {
    $key = app(Vapid::class)->publicKey();
    expect((new Vapid)->publicKey())->toBe($key);
    expect(CoreConfig::where('code', Vapid::CODE)->value('value'))->not->toContain('PRIVATE KEY');

    // Signatures start with random numbers: several are needed to meet the short ones.
    for ($i = 0; $i < 40; $i++) {
        preg_match('/^vapid t=([^,]+), k=(.+)$/', (new Vapid)->authorization('https://fcm.googleapis.com/fcm/send/x'), $parts);
        [$head, $claims, $signature] = explode('.', $parts[1]);
        $raw = WebPushEncryption::decode($signature);
        expect(strlen($raw))->toBe(64);

        $number = fn (string $bytes) => ($bytes = ltrim($bytes, "\0")) !== '' && ord($bytes[0]) > 127 ? "\0".$bytes : $bytes;
        [$r, $s] = array_map($number, str_split($raw, 32));
        $der = "\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;
        expect(openssl_verify($head.'.'.$claims, "\x30".chr(strlen($der)).$der, WebPushEncryption::publicKey(WebPushEncryption::decode($parts[2])), OPENSSL_ALGO_SHA256))->toBe(1);
    }

    expect(json_decode(WebPushEncryption::decode($claims), true)['aud'])->toBe('https://fcm.googleapis.com');
});

it('registers a device once, refreshes it and forgets it', function () {
    $device = pushDevice();
    $this->postJson(route('shop.api.push.store'), $device)->assertOk()->assertJson(['subscribed' => true]);
    $this->postJson(route('shop.api.push.store'), $device)->assertOk();

    expect(DB::table('push_subscriptions')->count())->toBe(1);
    $row = DB::table('push_subscriptions')->first();
    expect($row->customer_id)->toBeNull()->and($row->channel_id)->toBe(core()->getCurrentChannel()->id)->and($row->locale)->toBe(app()->getLocale());

    $this->postJson(route('shop.api.push.store'), pushDevice('two') + ['previous' => $device['endpoint']])->assertOk();
    expect(DB::table('push_subscriptions')->pluck('endpoint')->all())->toBe(['https://fcm.googleapis.com/fcm/send/two']);

    $this->deleteJson(route('shop.api.push.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/two'])->assertOk();
    expect(DB::table('push_subscriptions')->count())->toBe(0);
});

it('refuses addresses that are not push services', function (string $endpoint) {
    $this->postJson(route('shop.api.push.store'), ['endpoint' => $endpoint] + pushDevice())->assertStatus(422)->assertJsonValidationErrors('endpoint');
    expect(PushSender::accepts($endpoint))->toBeFalse();
})->with([
    'http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://169.254.169.254/latest', 'https://evil.example/fcm.googleapis.com',
    'https://fcm.googleapis.com.evil.example/x', 'https://evilfcm.googleapis.com/x', 'https://user:pass@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8080/x', 'not a url',
]);

it('accepts the services used by current browsers', function (string $endpoint) {
    expect(PushSender::accepts($endpoint))->toBeTrue();
})->with(['https://fcm.googleapis.com/fcm/send/a', 'https://updates.push.services.mozilla.com/wpush/v2/a', 'https://wns2-par02p.notify.windows.com/w/?token=a', 'https://web.push.apple.com/a']);

it('refuses keys that cannot encrypt a message', function () {
    $this->postJson(route('shop.api.push.store'), ['keys' => ['p256dh' => WebPushEncryption::encode("\x04".str_repeat("\x01", 64)), 'auth' => 'short']] + pushDevice())
        ->assertStatus(422)->assertJsonValidationErrors(['keys.p256dh', 'keys.auth']);
});

it('links the device to the account while it is signed in', function () {
    $customer = Customer::factory()->create();
    $this->postJson(route('shop.api.push.store'), pushDevice())->assertOk();

    auth()->guard('customer')->login($customer);
    Event::dispatch('customer.after.login', $customer);
    expect(DB::table('push_subscriptions')->value('customer_id'))->toBe($customer->id);

    auth()->guard('customer')->logout();
    Event::dispatch('customer.after.logout', $customer->id);
    expect(DB::table('push_subscriptions')->value('customer_id'))->toBeNull();
});

it('deletes the devices of a deleted account', function () {
    $customer = Customer::factory()->create();
    auth()->guard('customer')->login($customer);
    $this->postJson(route('shop.api.push.store'), pushDevice())->assertOk();
    expect(DB::table('push_subscriptions')->value('customer_id'))->toBe($customer->id);

    $customer->delete();
    expect(DB::table('push_subscriptions')->count())->toBe(0);
});

it('describes the application in the language of the page', function () {
    $manifest = $this->get(route('shop.app.manifest', ['locale' => 'ar']))->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();

    expect($manifest)->toMatchArray(['name' => 'Louzir Mode Intime', 'short_name' => 'Louzir', 'display' => 'standalone', 'start_url' => '/', 'lang' => 'ar', 'dir' => 'rtl']);
    foreach ($manifest['icons'] as $icon) {
        $size = getimagesize(public_path(parse_url($icon['src'], PHP_URL_PATH)));
        expect($size[0].'x'.$size[1])->toBe($icon['sizes']);
    }
});

it('can be turned off by the merchant', function () {
    appSetting('install', '0');
    appSetting('push', '0');

    $this->get(route('shop.app.manifest'))->assertNotFound();
    $this->getJson(route('shop.api.push.key'))->assertNotFound();
    $this->postJson(route('shop.api.push.store'), pushDevice())->assertNotFound();
});

it('counts the first opening and only leads inside the shop', function () {
    $message = DB::table('push_messages')->insertGetId(['channel_id' => 1, 'title' => '{"fr":"A"}', 'body' => '{"fr":"B"}', 'url' => '/nouveautes?a=1']);
    $token = str_repeat('a', 40);
    DB::table('push_deliveries')->insert(['push_message_id' => $message, 'token' => $token, 'status' => 'sent']);

    $this->get(route('shop.push.open', $token))->assertRedirect(url('/nouveautes?a=1'));
    $first = DB::table('push_deliveries')->value('clicked_at');
    expect($first)->not->toBeNull();

    DB::table('push_messages')->update(['url' => '//evil.example']);
    $this->travel(5)->minutes();
    $this->get(route('shop.push.open', $token))->assertRedirect(url('/'));
    expect(DB::table('push_deliveries')->value('clicked_at'))->toBe($first);

    $this->get(route('shop.push.open', str_repeat('b', 40)))->assertRedirect(route('shop.home.index'));
});
