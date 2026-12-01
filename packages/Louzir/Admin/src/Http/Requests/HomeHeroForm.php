<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Webkul\Core\Contracts\Channel;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Shop\Helpers\HomeContent;
use Webkul\Shop\Helpers\Wardrobe;

/**
 * Hero editor submission: a JSON "payload" next to the uploaded images.
 */
class HomeHeroForm extends FormRequest
{
    private ?Channel $heroChannel = null;

    public function authorize(): bool
    {
        return (bool) bouncer()->hasPermission('configuration');
    }

    protected function prepareForValidation(): void
    {
        $payload = json_decode((string) $this->input('payload'), true);

        $this->merge(array_intersect_key(
            is_array($payload) ? $payload : [],
            array_flip(['settings', 'texts', 'remove_images', 'outfits', 'remove_intro'])
        ));
    }

    public function channel(): ?Channel
    {
        return $this->heroChannel ??= app(ChannelRepository::class)->findOneByField('code', (string) $this->input('channel'));
    }

    public function rules(): array
    {
        $locales = $this->localeCodes();
        $rules = [
            'channel' => ['required', 'string', Rule::exists('channels', 'code')],
            'settings' => ['required', 'array'],
            'texts' => ['array'],
            'texts.*' => ['array'],
            'remove_images' => ['array'],
            'images' => ['array'],
            'outfit_images' => ['array'],
            'remove_intro' => ['boolean'],
            'intro_image' => $this->cutoutRules(),
            'outfit_images.*' => $this->cutoutRules(),
            'outfits' => ['present', 'array', 'max:'.Wardrobe::MAX_OUTFITS],
            'outfits.*' => ['array'],
            'outfits.*.id' => ['required', 'string', 'regex:/^[a-z0-9]{6,32}$/', 'distinct'],
            'outfits.*.enabled' => ['required', 'boolean'],
            'outfits.*.remove_image' => ['boolean'],
            'outfits.*.color' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'outfits.*.name' => ['array'],
            'outfits.*.phrase' => ['array'],
            'outfits.*.pieces' => ['present', 'array', 'max:'.Wardrobe::MAX_PIECES],
            'outfits.*.pieces.*' => ['array'],
            'outfits.*.pieces.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('parent_id')],
            'outfits.*.pieces.*.x' => ['required', 'numeric', 'between:0,100'],
            'outfits.*.pieces.*.y' => ['required', 'numeric', 'between:0,100'],
        ];

        foreach ($locales as $locale) {
            $rules['outfits.*.name.'.$locale] = ['nullable', 'string', 'max:60'];
            $rules['outfits.*.phrase.'.$locale] = ['nullable', 'string', 'max:180'];
        }

        foreach (HomeContent::heroFields() as $fields) {
            foreach ($fields as $name => $field) {
                if ($field['type'] === 'image') {
                    $rules['images.'.$name] = HomeContent::rules($field);
                } elseif (isset($field['translation'])) {
                    foreach ($locales as $locale) {
                        $rules['texts.'.$locale.'.'.$name] = HomeContent::rules($field);
                    }
                } else {
                    $rules['settings.'.$name] = array_merge(['sometimes'], HomeContent::rules($field));
                }
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->channel()) {
                return;
            }

            $default = $this->channel()->default_locale?->code;
            $stored = collect(app(Wardrobe::class)->document($this->channel()->code)['outfits'])->keyBy('id');
            $complete = 0;

            foreach ($this->input('outfits') as $index => $outfit) {
                $error = fn (string $field, string $key, array $replace = []) => $validator->errors()->add(
                    'outfits.'.$index.'.'.$field, trans('admin::home-hero.errors.'.$key, $replace)
                );
                $ids = array_map(fn ($piece) => (int) $piece['product_id'], $outfit['pieces']);

                if (count($ids) !== count(array_unique($ids))) {
                    $error('pieces', 'duplicate-piece');
                }

                // Drafts may stay incomplete: only an enabled outfit reaches visitors.
                if (! $outfit['enabled']) {
                    continue;
                }

                $before = $validator->errors()->count();
                if (trim((string) ($outfit['name'][$default] ?? '')) === '') {
                    $error('name.'.$default, 'name-required');
                }
                if (! $this->file('outfit_images.'.$outfit['id'])
                    && (! empty($outfit['remove_image']) || ! Wardrobe::url($stored->get($outfit['id'])['image'] ?? null))) {
                    $error('image', 'image-required');
                }
                if (count($ids) < Wardrobe::MIN_PIECES) {
                    $error('pieces', 'pieces-required', ['min' => Wardrobe::MIN_PIECES, 'max' => Wardrobe::MAX_PIECES]);
                }
                $complete += $validator->errors()->count() === $before ? 1 : 0;
            }

            if ($validator->errors()->isEmpty() && $this->input('settings.hero-version') === 'wardrobe' && $complete === 0) {
                $validator->errors()->add('settings.hero-version', trans('admin::home-hero.errors.no-outfit'));
            }
        }];
    }

    public function attributes(): array
    {
        $attributes = [
            'channel' => trans('admin::home-hero.channel'),
            'intro_image' => trans('admin::home-hero.intro-image'),
            'outfit_images.*' => trans('admin::home-hero.photo'),
            'outfits.*.color' => trans('admin::home-hero.color'),
            'outfits.*.pieces' => trans('admin::home-hero.pieces'),
            'outfits.*.pieces.*.product_id' => trans('admin::home-hero.product'),
            'outfits.*.pieces.*.x' => trans('admin::home-hero.position'),
            'outfits.*.pieces.*.y' => trans('admin::home-hero.position'),
        ];

        foreach ($this->localeCodes() as $locale) {
            $attributes['outfits.*.name.'.$locale] = trans('admin::home-hero.name').' ('.strtoupper($locale).')';
            $attributes['outfits.*.phrase.'.$locale] = trans('admin::home-hero.phrase').' ('.strtoupper($locale).')';
        }

        foreach (HomeContent::heroFields() as $fields) {
            foreach (array_keys($fields) as $name) {
                $label = trans('admin::louzir-home.fields.'.$name);
                $attributes['settings.'.$name] = $attributes['images.'.$name] = $label;
                foreach ($this->localeCodes() as $locale) {
                    $attributes['texts.'.$locale.'.'.$name] = $label.' ('.strtoupper($locale).')';
                }
            }
        }

        return $attributes;
    }

    public function localeCodes(): array
    {
        return $this->channel()?->locales->pluck('code')->all() ?? [];
    }

    /** The figure stands in a portrait frame: its photo must be a transparent-capable portrait. */
    private function cutoutRules(): array
    {
        return ['nullable', 'bail', 'image', 'mimes:png,webp', 'max:5120', function ($attribute, $value, $fail) {
            $size = $value instanceof UploadedFile ? @getimagesize($value->getRealPath()) : null;
            if (! $size || $size[1] < 600 || $size[1] < $size[0] * 1.2) {
                $fail(trans('admin::home-hero.errors.portrait'));
            }
        }];
    }
}
