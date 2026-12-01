<?php

use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Webkul\Customer\Models\Customer;
use Webkul\Notification\Models\PushMessage;
use Webkul\Notification\Services\PushSender;
use Webkul\Notification\Services\WebPushEncryption;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

/** Opens a message the way the browser does. */
function openPush(string $body, array $device): array
{
    [$private, $public, $auth] = $device;
    $salt = substr($body, 0, 16);
    $sender = substr($body, 21, 65);
    $secret = str_pad(openssl_pkey_derive(WebPushEncryption::publicKey($sender), $private, 32), 32, "\0", STR_PAD_LEFT);
    $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0".$public.$sender, $auth);
    $plain = openssl_decrypt(substr($body, 86, -16), 'aes-128-gcm', hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt), OPENSSL_RAW_DATA, hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt), substr($body, -16));
    expect(substr($plain, -1))->toBe("\x02");

    return json_decode(substr($plain, 0, -1), true, flags: JSON_THROW_ON_ERROR);
}

beforeEach(function () {
    Storage::fake(config('filesystems.default'));
    Http::preventStrayRequests();
    DB::table('push_messages')->delete();
    DB::table('push_subscriptions')->delete();
    $this->loginAsAdmin();
    $this->channel = core()->getDefaultChannel();
    $this->default = $this->channel->default_locale->code;

    $this->devices = [];
    $this->subscribe = function (string $id, ?string $locale = null, ?int $customer = null, ?int $channel = null) {
        [$private, $public] = WebPushEncryption::keyPair();
        $auth = random_bytes(16);
        $endpoint = 'https://fcm.googleapis.com/fcm/send/'.$id;
        $this->devices[$endpoint] = [$private, $public, $auth];

        return DB::table('push_subscriptions')->insertGetId([
            'endpoint' => $endpoint, 'endpoint_hash' => hash('sha256', $endpoint), 'channel_id' => $channel ?? $this->channel->id, 'customer_id' => $customer,
            'p256dh' => WebPushEncryption::encode($public), 'auth' => WebPushEncryption::encode($auth), 'locale' => $locale ?? $this->default,
        ]);
    };
    $this->sendPush = fn (array $values = []) => $this->postJson(route('admin.marketing.communications.push.send'), array_merge([
        'key' => 'key-'.uniqid(), 'channel' => $this->channel->code, 'audience' => 'all', 'url' => '/nouveautes',
        'title' => ['fr' => 'Nouveautés', 'ar' => 'جديد'], 'body' => ['fr' => 'La collection est arrivée.', 'ar' => 'وصلت المجموعة.'],
    ], $values));
    $this->statuses = fn () => DB::table('push_deliveries')->orderBy('id')->pluck('status')->all();
});

it('shows the screen', function () {
    ($this->subscribe)('a');

    $this->get(route('admin.marketing.communications.push.index'))->assertOk()->assertSee('v-push-template', false);
    $this->getJson(route('admin.marketing.communications.push.status'))->assertOk()->assertJsonPath('devices', ['all' => 1, 'customers' => 0, 'guests' => 1]);
});

it('sends each device its own language, encrypted, with a link that counts openings', function () {
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    ($this->subscribe)('fr', 'fr');
    ($this->subscribe)('ar', 'ar');
    ($this->subscribe)('en', 'en');

    ($this->sendPush)()->assertOk();
    $this->app->terminate();

    expect(($this->statuses)())->toBe(['sent', 'sent', 'sent']);
    $received = [];
    Http::assertSent(function (Request $request) use (&$received) {
        expect($request->header('Content-Encoding'))->toBe(['aes128gcm'])->and($request->header('TTL'))->toBe(['86400'])->and($request->header('Authorization')[0])->toStartWith('vapid t=');
        expect($request->body())->not->toContain('Nouveaut');
        $received[basename($request->url())] = openPush($request->body(), $this->devices[$request->url()]);

        return true;
    });

    expect($received['fr']['title'])->toBe('Nouveautés')->and($received['ar']['title'])->toBe('جديد')->and($received['ar']['dir'])->toBe('rtl');
    expect($received['en']['title'])->toBe('Nouveautés', 'An untranslated message falls back to the main language');
    expect($received['fr']['url'])->toBe(route('shop.push.open', DB::table('push_deliveries')->orderBy('id')->value('token')));
});

it('reaches only the chosen group of the chosen channel', function (string $audience, array $expected) {
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    ($this->subscribe)('guest');
    ($this->subscribe)('customer', null, Customer::factory()->create()->id);
    if ($other = DB::table('channels')->where('id', '<>', $this->channel->id)->value('id')) {
        ($this->subscribe)('elsewhere', null, null, $other);
    }

    ($this->sendPush)(['audience' => $audience])->assertOk();
    $this->app->terminate();

    $sent = Http::recorded()->map(fn ($pair) => basename($pair[0]->url()))->sort()->values()->all();
    expect($sent)->toBe($expected);
})->with([['all', ['customer', 'guest']], ['customers', ['customer']], ['guests', ['guest']]]);

it('removes devices that no longer exist and keeps the figures', function () {
    Http::fake([
        '*/gone' => Http::response('', 410), '*/unknown' => Http::response('', 404), '*/busy' => Http::response('', 503), '*/ok' => Http::response('', 201),
    ]);
    foreach (['gone', 'unknown', 'busy', 'ok'] as $id) {
        ($this->subscribe)($id);
    }

    ($this->sendPush)()->assertOk();
    $this->app->terminate();

    expect(($this->statuses)())->toBe(['expired', 'expired', 'failed', 'sent']);
    expect(DB::table('push_subscriptions')->pluck('endpoint')->map(fn ($url) => basename($url))->all())->toBe(['busy', 'ok']);
    $this->getJson(route('admin.marketing.communications.push.status'))->assertJsonPath('messages.0.counts', ['total' => 4, 'pending' => 0, 'sending' => 0, 'sent' => 1, 'failed' => 1, 'expired' => 2, 'clicked' => 0]);
});

it('never sends the same form twice', function () {
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    ($this->subscribe)('a');

    ($this->sendPush)(['key' => 'same-key-123'])->assertOk();
    ($this->sendPush)(['key' => 'same-key-123'])->assertOk();
    $this->app->terminate();

    expect(PushMessage::count())->toBe(1);
    Http::assertSentCount(1);
});

it('resumes an interrupted message without repeating it', function () {
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    foreach (range(1, 60) as $id) {
        ($this->subscribe)('d'.$id);
    }
    $message = PushMessage::create(['channel_id' => $this->channel->id, 'title' => ['fr' => 'A'], 'body' => ['fr' => 'B'], 'url' => '/', 'audience' => 'all']);
    expect(app(PushSender::class)->prepare($message))->toBe(60);
    DB::table('push_deliveries')->orderBy('id')->limit(20)->update(['status' => 'sent']);

    $this->postJson(route('admin.marketing.communications.push.resume', $message->id))->assertOk();
    $this->app->terminate();

    Http::assertSentCount(40);
    expect(array_unique(($this->statuses)()))->toBe(['sent']);
    app(PushSender::class)->prepare($message);
    expect(DB::table('push_deliveries')->count())->toBe(60);
});

it('validates texts, links and images on the server', function (array $values, string $error) {
    ($this->subscribe)('a');

    ($this->sendPush)($values)->assertStatus(422)->assertJsonValidationErrors($error);
    expect(PushMessage::count())->toBe(0);
})->with([
    'no main title' => [['title' => ['ar' => 'جديد']], 'title.fr'],
    'long title' => [['title' => ['fr' => str_repeat('a', 61)]], 'title.fr'],
    'half translated' => [['title' => ['fr' => 'A', 'en' => 'A'], 'body' => ['fr' => 'B']], 'title.en'],
    'other site' => [['url' => 'https://evil.example/x'], 'url'],
    'protocol relative' => [['url' => '//evil.example'], 'url'],
    'backslash' => [['url' => '/\\evil.example'], 'url'],
    'script' => [['url' => 'javascript:alert(1)'], 'url'],
    'audience' => [['audience' => 'everyone'], 'audience'],
    'channel' => [['channel' => 'nope'], 'channel'],
    'image type' => [['image' => 'not a file'], 'image'],
]);

it('keeps only the path of a shop link and stores the image', function () {
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    ($this->subscribe)('a');

    $this->post(route('admin.marketing.communications.push.send'), [
        'key' => 'key-image-1', 'channel' => $this->channel->code, 'audience' => 'all', 'url' => url('/promo?x=1'),
        'title' => ['fr' => 'A'], 'body' => ['fr' => 'B'], 'image' => UploadedFile::fake()->image('a.jpg', 1200, 600),
    ], ['Accept' => 'application/json'])->assertOk();

    $message = PushMessage::sole();
    expect($message->url)->toBe('/promo?x=1');
    Storage::assertExists($message->image);

    $this->deleteJson(route('admin.marketing.communications.push.delete', $message->id))->assertOk();
    Storage::assertMissing($message->image);
    expect(DB::table('push_deliveries')->count())->toBe(0);
});

it('says when nobody would receive the message', function () {
    ($this->sendPush)()->assertStatus(422)->assertJsonPath('message', trans('admin::louzir-app.no-device'));
});

it('tests on a subscribed browser only', function () {
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
    ($this->subscribe)('mine');
    ($this->subscribe)('other');
    $test = fn (string $endpoint) => $this->postJson(route('admin.marketing.communications.push.test'), [
        'key' => 'key-test-123', 'channel' => $this->channel->code, 'audience' => 'all', 'title' => ['fr' => 'A'], 'body' => ['fr' => 'B'], 'endpoint' => $endpoint, 'locale' => 'fr',
    ]);

    $test('https://fcm.googleapis.com/fcm/send/mine')->assertOk();
    $test('https://fcm.googleapis.com/fcm/send/nobody')->assertStatus(422);
    Http::assertSentCount(1);
    expect(PushMessage::count())->toBe(0);
});

it('follows the permissions of the administrator', function () {
    ($this->subscribe)('a');
    $role = Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['dashboard', 'marketing', 'marketing.communications', 'marketing.communications.push']]);
    $this->loginAsAdmin(Admin::factory()->create(['role_id' => $role->id]));
    $message = PushMessage::create(['channel_id' => $this->channel->id, 'title' => ['fr' => 'A'], 'body' => ['fr' => 'B'], 'url' => '/', 'audience' => 'all']);

    $this->get(route('admin.marketing.communications.push.index'))->assertOk();
    expect(($this->sendPush)()->status())->toBeIn([401, 403]);
    expect($this->postJson(route('admin.marketing.communications.push.resume', $message->id))->status())->toBeIn([401, 403]);
    expect($this->deleteJson(route('admin.marketing.communications.push.delete', $message->id))->status())->toBeIn([401, 403]);
    expect(PushMessage::count())->toBe(1);
});
