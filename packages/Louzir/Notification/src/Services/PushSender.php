<?php

namespace Webkul\Notification\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Webkul\Notification\Contracts\PushMessage;
use Webkul\Notification\Contracts\PushSubscription;
use Webkul\Notification\Repositories\PushSubscriptionRepository;

class PushSender
{
    /** Browsers only use these services. Anything else could make the server call an arbitrary address. */
    private const HOSTS = [
        'fcm.googleapis.com', 'android.googleapis.com', 'updates.push.services.mozilla.com',
        'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com',
    ];

    private const BATCH = 50;

    public function __construct(
        protected Vapid $vapid,
        protected PushSubscriptionRepository $subscriptions,
    ) {}

    public static function accepts(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        $host = strtolower($parts['host'] ?? '');

        return ($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['pass']) && in_array($parts['port'] ?? 443, [443], true)
            && collect(self::HOSTS)->contains(fn ($allowed) => $host === $allowed || str_ends_with($host, '.'.$allowed));
    }

    /** Number of devices a message would reach. */
    public function audience(int $channelId, string $audience)
    {
        return $this->subscriptions->getModel()->newQuery()->where('channel_id', $channelId)->where('offers', true)
            ->when($audience === 'customers', fn ($query) => $query->whereNotNull('customer_id'))
            ->when($audience === 'guests', fn ($query) => $query->whereNull('customer_id'));
    }

    /** One delivery per device: a message can be resumed without ever reaching a device twice. */
    public function prepare(PushMessage $message): int
    {
        $count = 0;

        $this->audience($message->channel_id, $message->audience)->select('id')->chunkById(500, function ($rows) use ($message, &$count) {
            $count += DB::table('push_deliveries')->insertOrIgnore($rows->map(fn ($row) => [
                'push_message_id' => $message->id,
                'push_subscription_id' => $row->id,
                'token' => Str::random(40),
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        });

        return $count;
    }

    /** Sends what is still pending. Safe to call again after an interruption. */
    public function process(PushMessage $message): void
    {
        $lock = Cache::lock('louzir-push-'.$message->id, 120);
        if (! $lock->get()) {
            return;
        }

        try {
            $fallback = core()->getAllChannels()->firstWhere('id', $message->channel_id)?->default_locale?->code;
            $deadline = time() + 90;

            while (time() < $deadline) {
                $deliveries = DB::table('push_deliveries')->where('push_message_id', $message->id)
                    ->where('status', 'pending')->orderBy('id')->limit(self::BATCH)->get();

                if ($deliveries->isEmpty()) {
                    return;
                }

                // Claimed before sending: after a crash a device misses the message rather than receiving it twice.
                DB::table('push_deliveries')->whereIn('id', $deliveries->pluck('id'))->update(['status' => 'sending', 'updated_at' => now()]);

                $devices = $this->subscriptions->getModel()->newQuery()->whereIn('id', $deliveries->pluck('push_subscription_id')->filter())->get()->keyBy('id');
                $jobs = [];
                foreach ($deliveries as $delivery) {
                    if ($device = $devices->get($delivery->push_subscription_id)) {
                        $jobs[$delivery->id] = [$device, $this->payload($message, $device->locale, $fallback, route('shop.push.open', $delivery->token))];
                    }
                }

                $results = $this->send($jobs);
                foreach ($deliveries->groupBy(fn ($delivery) => $results[$delivery->id] ?? 'expired') as $status => $group) {
                    DB::table('push_deliveries')->whereIn('id', $group->pluck('id'))->update(['status' => $status, 'updated_at' => now()]);
                }
            }
        } finally {
            $lock->release();
        }
    }

    public function payload(PushMessage $message, string $locale, ?string $fallback, string $url): array
    {
        return $this->notification(
            $message->text('title', $locale, $fallback), $message->text('body', $locale, $fallback),
            $locale, $url, (string) ($message->id ?? 'test'), $message->imageUrl(),
        );
    }

    /** What the service worker displays. A notification replaces the previous one of the same tag. */
    public function notification(string $title, string $body, string $locale, string $url, string $tag, ?string $image = null): array
    {
        return array_filter([
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'image' => $image,
            'icon' => asset('assets/app/icon-192.png'),
            'badge' => asset('assets/app/badge-96.png'),
            'tag' => 'louzir-'.$tag,
            'lang' => $locale,
            'dir' => $locale === 'ar' ? 'rtl' : 'ltr',
        ]);
    }

    /**
     * @param  array<int|string, array{0: PushSubscription, 1: array}>  $jobs
     * @return array<int|string, string> sent, failed or expired, by key
     */
    public function send(array $jobs): array
    {
        $results = [];
        $requests = [];

        foreach ($jobs as $key => [$device, $payload]) {
            try {
                if (! self::accepts($device->endpoint)) {
                    throw new \RuntimeException('Unknown push service.');
                }

                $requests[$key] = [$device, WebPushEncryption::encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $device->p256dh, $device->auth), $this->vapid->authorization($device->endpoint)];
            } catch (\Throwable $exception) {
                report($exception);
                $results[$key] = 'failed';
            }
        }

        $responses = $requests ? Http::pool(function (Pool $pool) use ($requests) {
            foreach ($requests as $key => [$device, $body, $authorization]) {
                $pool->as((string) $key)->timeout(15)->connectTimeout(5)->withoutRedirecting()
                    ->withHeaders(['Authorization' => $authorization, 'Content-Encoding' => 'aes128gcm', 'TTL' => '86400', 'Urgency' => 'normal'])
                    ->withBody($body, 'application/octet-stream')
                    ->post($device->endpoint);
            }
        }) : [];

        foreach ($requests as $key => [$device]) {
            $response = $responses[(string) $key] ?? null;
            $results[$key] = match (true) {
                $response instanceof Response && $response->successful() => 'sent',
                $response instanceof Response && in_array($response->status(), [404, 410], true) => 'expired',
                default => 'failed',
            };

            if ($results[$key] === 'expired') {
                $device->delete();
            } elseif ($results[$key] === 'failed') {
                logger()->warning('Push notification refused.', [
                    'service' => parse_url($device->endpoint, PHP_URL_HOST),
                    'status' => $response instanceof Response ? $response->status() : null,
                ]);
            }
        }

        return $results;
    }
}
