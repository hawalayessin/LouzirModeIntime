<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Webkul\Core\Contracts\Channel;
use Webkul\Notification\Models\PushMessage;

class PushMessageForm extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) bouncer()->hasPermission('marketing.communications.push.send');
    }

    public function channel(): ?Channel
    {
        return core()->getAllChannels()->firstWhere('code', (string) $this->input('channel'));
    }

    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'regex:/^[a-z0-9-]{10,40}$/'],
            'channel' => ['required', 'string', Rule::exists('channels', 'code')],
            'audience' => ['required', Rule::in(PushMessage::AUDIENCES)],
            'title' => ['required', 'array'],
            'title.*' => ['nullable', 'string', 'max:60'],
            'body' => ['required', 'array'],
            'body.*' => ['nullable', 'string', 'max:180'],
            'url' => ['nullable', 'string', 'max:255'],
            'image' => ['nullable', 'bail', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
            'endpoint' => ['nullable', 'string', 'max:1000'],
            'locale' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $default = $this->channel()->default_locale?->code;
            foreach (['title', 'body'] as $field) {
                if (empty($this->texts($field)[$default])) {
                    $validator->errors()->add($field.'.'.$default, trans('admin::louzir-app.required', ['field' => trans('admin::louzir-app.'.($field === 'title' ? 'title-field' : $field))]));
                }
            }

            // Half a translation would mix two languages in one notification.
            foreach (array_keys($this->texts('title') + $this->texts('body')) as $locale) {
                if ($locale !== $default && (empty($this->texts('title')[$locale]) || empty($this->texts('body')[$locale]))) {
                    $validator->errors()->add('title.'.$locale, trans('admin::louzir-app.half-translated', ['locale' => strtoupper($locale)]));
                }
            }

            if ($this->target() === null) {
                $validator->errors()->add('url', trans('admin::louzir-app.url-invalid'));
            }
        }];
    }

    public function attributes(): array
    {
        return collect(['title', 'body'])->flatMap(fn ($field) => $this->localeCodes()->mapWithKeys(
            fn ($locale) => [$field.'.'.$locale => trans('admin::louzir-app.'.($field === 'title' ? 'title-field' : $field)).' ('.strtoupper($locale).')']
        ))->all() + ['image' => trans('admin::louzir-app.image'), 'audience' => trans('admin::louzir-app.audience')];
    }

    /** Filled texts, by language of the channel. */
    public function texts(string $field): array
    {
        return collect((array) $this->input($field))->only($this->localeCodes()->all())
            ->map(fn ($text) => trim((string) $text))->filter(fn ($text) => $text !== '')->all();
    }

    /** Path inside the shop, or null for anything else: a notification never leads to another site. */
    public function target(): ?string
    {
        $url = trim((string) $this->input('url'));
        if ($url === '') {
            return '/';
        }

        $hosts = array_filter([request()->getHost(), parse_url((string) $this->channel()?->hostname, PHP_URL_HOST)]);
        if (preg_match('~^https?://~i', $url)) {
            $parts = parse_url($url);
            if (! in_array($parts['host'] ?? null, $hosts, true)) {
                return null;
            }
            $url = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
        }

        return preg_match('~^/(?![/\\\\])[^\s\\\\]*$~u', $url) === 1 ? $url : null;
    }

    private function localeCodes()
    {
        return $this->channel()?->locales->pluck('code') ?? collect();
    }
}
