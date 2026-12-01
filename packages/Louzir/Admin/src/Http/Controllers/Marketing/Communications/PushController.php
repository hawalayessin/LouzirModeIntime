<?php

namespace Webkul\Admin\Http\Controllers\Marketing\Communications;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\PushMessageForm;
use Webkul\Core\Contracts\Channel;
use Webkul\Notification\Models\PushMessage;
use Webkul\Notification\Repositories\PushMessageRepository;
use Webkul\Notification\Repositories\PushSubscriptionRepository;
use Webkul\Notification\Services\PushSender;

class PushController extends Controller
{
    private const PERMISSION = 'marketing.communications.push';

    public function __construct(
        protected PushMessageRepository $messages,
        protected PushSubscriptionRepository $subscriptions,
        protected PushSender $sender,
    ) {}

    public function index(): View
    {
        $this->authorizePush();

        $channel = $this->channel();

        return view('admin::marketing.communications.push.index', [
            'channel' => $channel,
            'channels' => core()->getAllChannels(),
            'locales' => $channel->locales->sortBy(fn ($locale) => $locale->code !== $channel->default_locale?->code)
                ->map(fn ($locale) => ['code' => $locale->code, 'name' => $locale->name, 'direction' => $locale->direction])->values(),
            'state' => $this->state($channel),
        ]);
    }

    /** Figures and history, refreshed while a message is leaving. */
    public function status(): JsonResponse
    {
        $this->authorizePush();

        return new JsonResponse($this->state($this->channel()));
    }

    public function store(PushMessageForm $request): JsonResponse
    {
        $channel = $request->channel();
        $audience = $request->input('audience');

        if (! $this->sender->audience($channel->id, $audience)->exists()) {
            return new JsonResponse(['message' => trans('admin::louzir-app.no-device')], 422);
        }

        // A double click or a retried request must not send the message twice.
        if (! Cache::add('louzir-push-form-'.$request->input('key'), true, 3600)) {
            return new JsonResponse(['state' => $this->state($channel)]);
        }

        $image = $request->file('image')?->store('push');

        try {
            $message = DB::transaction(function () use ($request, $channel, $image, $audience) {
                $message = $this->messages->create([
                    'channel_id' => $channel->id,
                    'admin_id' => auth()->guard('admin')->id(),
                    'title' => $request->texts('title'),
                    'body' => $request->texts('body'),
                    'url' => $request->target(),
                    'image' => $image,
                    'audience' => $audience,
                ]);
                $this->sender->prepare($message);

                return $message;
            });
        } catch (\Throwable $exception) {
            Cache::forget('louzir-push-form-'.$request->input('key'));
            $image && Storage::delete($image);

            throw $exception;
        }

        $this->process($message);

        return new JsonResponse(['message' => trans('admin::louzir-app.sending'), 'state' => $this->state($channel)]);
    }

    /** Finishes a message interrupted by a restart of the server. */
    public function resume(int $id): JsonResponse
    {
        $this->authorizePush('.send');

        $message = $this->messages->findOrFail($id);
        $this->process($message);

        return new JsonResponse(['message' => trans('admin::louzir-app.sending'), 'state' => $this->state(core()->getAllChannels()->firstWhere('id', $message->channel_id))]);
    }

    /** Sends the draft to the administrator's own browser only. */
    public function test(PushMessageForm $request): JsonResponse
    {
        $device = $this->subscriptions->findOneByField('endpoint_hash', hash('sha256', (string) $request->input('endpoint')));
        if (! $device) {
            return new JsonResponse(['message' => trans('admin::louzir-app.test-missing')], 422);
        }

        $message = new PushMessage(['title' => $request->texts('title'), 'body' => $request->texts('body')]);
        $locale = $request->input('locale') ?: $device->locale;
        $result = $this->sender->send([[$device, $this->sender->payload($message, $locale, $request->channel()->default_locale?->code, url($request->target()))]])[0];

        return $result === 'sent'
            ? new JsonResponse(['message' => trans('admin::louzir-app.test-sent')])
            : new JsonResponse(['message' => trans('admin::louzir-app.test-failed')], 422);
    }

    public function destroy(int $id): JsonResponse
    {
        $this->authorizePush('.delete');

        $message = $this->messages->findOrFail($id);
        $channel = core()->getAllChannels()->firstWhere('id', $message->channel_id);
        $image = $message->image;
        $message->delete();
        $image && Storage::delete($image);

        return new JsonResponse(['message' => trans('admin::louzir-app.deleted'), 'state' => $this->state($channel)]);
    }

    /** After the response: the screen answers at once and no queue worker is needed. */
    private function process(PushMessage $message): void
    {
        $id = $message->id;

        dispatch(function () use ($id) {
            ignore_user_abort(true);
            set_time_limit(150);
            $message = app(PushMessageRepository::class)->find($id);
            $message && app(PushSender::class)->process($message);
        })->afterResponse();
    }

    private function state(Channel $channel): array
    {
        $devices = fn (string $audience) => $this->sender->audience($channel->id, $audience)->count();
        $messages = $this->messages->getModel()->newQuery()->where('channel_id', $channel->id)->latest('id')->limit(30)->get();
        $counts = DB::table('push_deliveries')->whereIn('push_message_id', $messages->pluck('id'))
            ->groupBy('push_message_id')
            ->selectRaw("push_message_id, count(*) as total, sum(status = 'pending') as pending, sum(status = 'sending') as sending, sum(status = 'sent') as sent, sum(status = 'failed') as failed, sum(status = 'expired') as expired, sum(clicked_at is not null) as clicked")
            ->get()->keyBy('push_message_id');

        return [
            'devices' => collect(PushMessage::AUDIENCES)->mapWithKeys(fn ($audience) => [$audience => $devices($audience)])->all(),
            'languages' => $this->sender->audience($channel->id, 'all')->groupBy('locale')->selectRaw('locale, count(*) as total')->pluck('total', 'locale'),
            'messages' => $messages->map(fn ($message) => [
                'id' => $message->id,
                'title' => $message->text('title', app()->getLocale(), $channel->default_locale?->code),
                'body' => $message->text('body', app()->getLocale(), $channel->default_locale?->code),
                'url' => $message->url,
                'audience' => $message->audience,
                'date' => core()->formatDate($message->created_at, 'd/m/Y H:i'),
                'counts' => collect((array) ($counts[$message->id] ?? []))->except('push_message_id')->map(fn ($count) => (int) $count)->all(),
            ])->all(),
        ];
    }

    private function channel(): Channel
    {
        $channel = core()->getAllChannels()->firstWhere('code', (string) request('channel')) ?? core()->getDefaultChannel();
        abort_unless((bool) $channel, 404);

        return $channel;
    }

    private function authorizePush(string $suffix = ''): void
    {
        abort_unless(bouncer()->hasPermission(self::PERMISSION.$suffix), 401);
    }
}
