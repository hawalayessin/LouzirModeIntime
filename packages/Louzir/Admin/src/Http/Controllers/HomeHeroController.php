<?php

namespace Webkul\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Prettus\Repository\Events\RepositoryEntityUpdated;
use Webkul\Admin\Http\Requests\HomeHeroForm;
use Webkul\Core\Contracts\Channel;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Shop\Helpers\HomeContent;
use Webkul\Shop\Helpers\Wardrobe;

class HomeHeroController extends Controller
{
    private const PREFIX = 'general.louzir_home.';

    public function __construct(
        protected HomeContent $content,
        protected Wardrobe $wardrobe,
        protected ProductRepository $products,
    ) {
        //
    }

    /**
     * Hero editor for the requested channel.
     */
    public function edit(): View
    {
        $this->authorizeConfiguration();

        $channel = core()->getRequestedChannel();
        abort_unless((bool) $channel, 404);

        return view('admin::configuration.home-hero.edit', [
            'channel' => $channel,
            'channels' => core()->getAllChannels(),
            'state' => $this->state($channel),
            'limits' => [
                'file' => min(5 * 1024 * 1024, UploadedFile::getMaxFilesize()),
                'post' => $this->postLimit(),
            ],
        ]);
    }

    /**
     * Save the hero of one channel, in every language of that channel.
     */
    public function update(HomeHeroForm $request): JsonResponse
    {
        $channel = $request->channel();
        $obsolete = [];
        $stored = [];

        Event::dispatch('core.configuration.save.before');

        try {
            DB::transaction(function () use ($request, $channel, &$obsolete, &$stored) {
                $this->saveFields($request, $channel, $obsolete, $stored);
                $this->saveWardrobe($request, $channel, $obsolete, $stored);
            });
        } catch (\Throwable $exception) {
            Storage::delete($stored);

            throw $exception;
        }

        foreach (array_unique($obsolete) as $path) {
            // Another channel may still use the same file.
            if (! CoreConfig::where('value', $path)->exists()
                && ! CoreConfig::where('code', Wardrobe::CODE)->where('value', 'like', '%'.addcslashes($path, '%_\\').'%')->exists()) {
                Storage::delete($path);
            }
        }

        // Configuration reads are cached by the repository: drop them once everything is committed.
        event(new RepositoryEntityUpdated(app(CoreConfigRepository::class), new CoreConfig));
        request()->attributes->remove('core.config.values');
        Event::dispatch('core.configuration.save.after');

        $this->content = new HomeContent;
        $this->wardrobe = new Wardrobe($this->products);

        return new JsonResponse([
            'message' => trans('admin::home-hero.saved'),
            'state' => $this->state($channel),
        ]);
    }

    /**
     * Published catalogue products matching a name or SKU.
     */
    public function products(): JsonResponse
    {
        $this->authorizeConfiguration();

        $data = request()->validate([
            'query' => ['nullable', 'string', 'max:100'],
            'channel' => ['required', 'string', 'exists:channels,code'],
        ]);

        $channel = core()->getAllChannels()->firstWhere('code', $data['channel']);
        $term = '%'.addcslashes(trim($data['query'] ?? ''), '%_\\').'%';

        $ids = DB::table('product_flat')
            ->where('channel', $channel->code)
            ->whereNull('parent_id')->where('status', 1)->where('visible_individually', 1)
            ->where(fn ($query) => $query->where('name', 'like', $term)->orWhere('sku', 'like', $term))
            ->orderByDesc('product_id')->distinct()->limit(12)->pluck('product_id')->all();

        return new JsonResponse(['data' => array_values($this->summaries($ids, $channel))]);
    }

    private function saveFields(HomeHeroForm $request, Channel $channel, array &$obsolete, array &$stored): void
    {
        foreach (HomeContent::heroFields() as $group => $fields) {
            foreach ($fields as $name => $field) {
                $code = self::PREFIX.$group.'.'.$name;

                if ($field['type'] === 'image') {
                    $file = $request->file('images.'.$name);
                    if (! $file && ! $request->boolean('remove_images.'.$name)) {
                        continue;
                    }

                    $obsolete = array_merge($obsolete, CoreConfig::where(['code' => $code, 'channel_code' => $channel->code])->pluck('value')->filter()->all());
                    $stored[] = $path = $file?->store('configuration');
                    $this->write($code, $path, $channel->code, null);
                } elseif (isset($field['translation'])) {
                    foreach ($request->localeCodes() as $locale) {
                        $value = $request->input('texts.'.$locale.'.'.$name);
                        if ($request->has('texts.'.$locale.'.'.$name)) {
                            $this->write($code, trim((string) $value), $channel->code, $locale);
                        }
                    }
                } elseif ($request->has('settings.'.$name)) {
                    $value = $request->input('settings.'.$name);
                    $value = $field['type'] === 'boolean' ? (string) (int) (bool) $value : trim((string) $value);

                    // Leave untouched defaults out of the database.
                    if ($value !== $this->content->value($name, $channel->code)) {
                        $this->write($code, $value, $channel->code, null);
                    }
                }
            }
        }
    }

    private function saveWardrobe(HomeHeroForm $request, Channel $channel, array &$obsolete, array &$stored): void
    {
        $previous = $this->wardrobe->document($channel->code);
        $images = collect($previous['outfits'])->pluck('image', 'id');
        $locales = array_flip($request->localeCodes());

        $intro = $request->boolean('remove_intro') ? null : $previous['intro'];
        if ($file = $request->file('intro_image')) {
            $stored[] = $intro = $file->store('configuration/wardrobe');
        }

        $outfits = [];
        foreach ($request->input('outfits') as $outfit) {
            // Paths always come from the server: the browser only says whether to keep the photo.
            $image = empty($outfit['remove_image']) ? $images->get($outfit['id']) : null;
            if ($file = $request->file('outfit_images.'.$outfit['id'])) {
                $stored[] = $image = $file->store('configuration/wardrobe');
            }

            $outfits[] = array_merge($outfit, [
                'image' => $image,
                'name' => array_map('trim', array_filter(array_intersect_key($outfit['name'] ?? [], $locales))),
                'phrase' => array_map('trim', array_filter(array_intersect_key($outfit['phrase'] ?? [], $locales))),
            ]);
        }

        $document = Wardrobe::sanitize(['intro' => $intro, 'outfits' => $outfits]);
        $kept = array_merge([$document['intro']], array_column($document['outfits'], 'image'));
        $obsolete = array_merge($obsolete, array_diff(array_filter(array_merge([$previous['intro']], $images->all())), $kept));

        if ($document != $previous) {
            $this->write(Wardrobe::CODE, json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $channel->code, null);
        }
    }

    /** One row per code, channel and language. An empty value restores the default one. */
    private function write(string $code, ?string $value, string $channel, ?string $locale): void
    {
        $records = CoreConfig::where(['code' => $code, 'channel_code' => $channel])
            ->when($locale, fn ($query) => $query->where('locale_code', $locale))
            ->get();

        if ($value === null || $value === '') {
            $records->each->delete();

            return;
        }

        if ($records->isEmpty()) {
            CoreConfig::create(['code' => $code, 'value' => $value, 'channel_code' => $channel, 'locale_code' => $locale]);

            return;
        }

        foreach ($records as $record) {
            if ($record->value !== $value || $record->locale_code !== $locale) {
                $record->update(['value' => $value, 'locale_code' => $locale]);
            }
        }
    }

    private function state(Channel $channel): array
    {
        $locales = $channel->locales->sortBy(fn ($locale) => $locale->code !== $channel->default_locale?->code)->values();
        $state = [
            'locales' => $locales->map(fn ($locale) => ['code' => $locale->code, 'name' => $locale->name, 'direction' => $locale->direction])->all(),
            'settings' => [], 'texts' => [], 'defaults' => [], 'images' => [],
        ];

        foreach (HomeContent::heroFields() as $fields) {
            foreach ($fields as $name => $field) {
                if ($field['type'] === 'image') {
                    $stored = $this->content->stored($name, $channel->code);
                    $state['images'][$name] = [
                        'url' => $this->content->value($name, $channel->code),
                        'default' => asset($field['fallback']),
                        'custom' => (bool) ($stored && Storage::exists($stored)),
                    ];
                } elseif (isset($field['translation'])) {
                    foreach ($locales as $locale) {
                        $key = str_contains($field['translation'], '::') ? $field['translation'] : 'shop::app.home.storefront.'.$field['translation'];
                        $state['texts'][$locale->code][$name] = (string) $this->content->stored($name, $channel->code, $locale->code);
                        $state['defaults'][$locale->code][$name] = trans($key, [], $locale->code);
                    }
                } else {
                    $state['settings'][$name] = $this->content->value($name, $channel->code);
                }
            }
        }

        $document = $this->wardrobe->document($channel->code);
        $state['intro_url'] = Wardrobe::url($document['intro']);
        $state['outfits'] = array_map(function ($outfit) {
            $outfit['image_url'] = Wardrobe::url($outfit['image']);
            $outfit['name'] = (object) $outfit['name'];
            $outfit['phrase'] = (object) $outfit['phrase'];
            unset($outfit['image']);

            return $outfit;
        }, $document['outfits']);
        $state['products'] = (object) $this->summaries(
            collect($document['outfits'])->pluck('pieces')->flatten(1)->pluck('product_id')->unique()->all(),
            $channel
        );

        return $state;
    }

    /** What the merchant needs to recognise a piece and see why it would not be sold. */
    private function summaries(array $ids, Channel $channel): array
    {
        if (! $ids) {
            return [];
        }

        $published = $this->wardrobe->published($ids, $channel->id);

        /** @var Collection $products */
        $products = $this->products->getModel()->newQuery()->whereIn('id', $ids)
            ->with(['attribute_family', 'attribute_values', 'images', 'price_indices', 'inventory_indices'])->get()->keyBy('id');

        return collect($ids)->mapWithKeys(function ($id) use ($products, $published) {
            if (! $product = $products->get($id)) {
                return [];
            }

            $commerce = $published->has($id) ? $this->wardrobe->commerce($product) : null;

            return [$id => [
                'id' => (int) $id,
                'name' => $product->name ?: $product->sku,
                'sku' => $product->sku,
                'thumb' => product_image()->getProductBaseImage($product)['small_image_url'] ?? null,
                'price' => core()->formatPrice((float) $product->getTypeInstance()->getMinimalPrice()),
                'mode' => $commerce['mode'] ?? 'unpublished',
            ]];
        })->all();
    }

    private function postLimit(): int
    {
        $value = trim((string) ini_get('post_max_size'));
        $unit = ['k' => 1024, 'm' => 1024 ** 2, 'g' => 1024 ** 3][strtolower(substr($value, -1))] ?? 1;

        return (int) $value * $unit;
    }

    private function authorizeConfiguration(): void
    {
        abort_unless(bouncer()->hasPermission('configuration'), 401);
    }
}
