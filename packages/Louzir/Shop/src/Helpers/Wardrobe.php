<?php

namespace Webkul\Shop\Helpers;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Webkul\Core\Models\CoreConfig;
use Webkul\Product\Helpers\ConfigurableOption;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;

/**
 * Outfits of the "wardrobe" hero. Only presentation is stored (texts, colour, photo, product ids and
 * positions); names, prices, stock and options are always read from the catalogue.
 */
class Wardrobe
{
    /** One JSON document per channel. Written by the hero editor only. */
    public const CODE = 'general.louzir_home.wardrobe.wardrobe-outfits';

    public const MAX_OUTFITS = 8;

    public const MIN_PIECES = 2;

    public const MAX_PIECES = 3;

    public const COLOR = '#e9ddd3';

    private array $documents = [];

    public function __construct(protected ProductRepository $products) {}

    /** Stored document, reduced to what the storefront understands. */
    public function document(?string $channel = null): array
    {
        $channel ??= core()->getCurrentChannelCode();

        return $this->documents[$channel] ??= self::sanitize(json_decode(
            (string) CoreConfig::where(['code' => self::CODE, 'channel_code' => $channel])->latest('id')->value('value'),
            true
        ));
    }

    public static function sanitize(mixed $document): array
    {
        $document = is_array($document) ? $document : [];
        $texts = fn ($value) => collect(is_array($value) ? $value : [])->filter(fn ($text) => is_string($text) && trim($text) !== '')->all();
        $outfits = [];

        foreach (is_array($document['outfits'] ?? null) ? $document['outfits'] : [] as $outfit) {
            if (! is_array($outfit) || ! is_string($outfit['id'] ?? null) || preg_match('/^[a-z0-9]{6,32}$/', $outfit['id']) !== 1) {
                continue;
            }

            $pieces = [];
            foreach (is_array($outfit['pieces'] ?? null) ? $outfit['pieces'] : [] as $piece) {
                $id = (int) ($piece['product_id'] ?? 0);
                if ($id > 0 && ! isset($pieces[$id])) {
                    $pieces[$id] = [
                        'product_id' => $id,
                        'x' => max(0, min(100, round((float) ($piece['x'] ?? 50), 1))),
                        'y' => max(0, min(100, round((float) ($piece['y'] ?? 50), 1))),
                    ];
                }
            }

            $color = $outfit['color'] ?? null;
            $outfits[$outfit['id']] = [
                'id' => $outfit['id'],
                'enabled' => (bool) ($outfit['enabled'] ?? false),
                'color' => is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? strtolower($color) : self::COLOR,
                'image' => self::path($outfit['image'] ?? null),
                'name' => $texts($outfit['name'] ?? null),
                'phrase' => $texts($outfit['phrase'] ?? null),
                'pieces' => array_slice(array_values($pieces), 0, self::MAX_PIECES),
            ];
        }

        return [
            'intro' => self::path($document['intro'] ?? null),
            'outfits' => array_slice(array_values($outfits), 0, self::MAX_OUTFITS),
        ];
    }

    /** Outfits that can be shown now: enabled, named, with a photo on disk and at least one published piece. */
    public function storefront(): array
    {
        $document = $this->document();
        $enabled = array_values(array_filter($document['outfits'], fn ($outfit) => $outfit['enabled']));
        $products = $this->published(collect($enabled)->pluck('pieces')->flatten(1)->pluck('product_id')->all());
        $outfits = [];

        foreach ($enabled as $outfit) {
            $name = $this->translate($outfit['name']);
            $image = self::url($outfit['image']);
            $pieces = [];

            foreach ($outfit['pieces'] as $piece) {
                if ($product = $products->get($piece['product_id'])) {
                    $pieces[] = $piece + [
                        'name' => $product->name,
                        'url' => route('shop.product_or_category.index', $product->url_key),
                        'thumb' => product_image()->getProductBaseImage($product)['medium_image_url'] ?? null,
                    ];
                }
            }

            if ($name !== '' && $image && $pieces) {
                $outfits[] = [
                    'id' => $outfit['id'],
                    'name' => $name,
                    'phrase' => $this->translate($outfit['phrase']),
                    'color' => $outfit['color'],
                    'ink' => self::ink($outfit['color']),
                    'image' => $image,
                    'pieces' => $pieces,
                ];
            }
        }

        return ['intro' => self::url($document['intro']), 'outfits' => $outfits];
    }

    /** Live commercial data, never cached with the page: prices, stock and options by product id. */
    public function live(): array
    {
        $ids = collect($this->document()['outfits'])->where('enabled', true)->pluck('pieces')->flatten(1)->pluck('product_id')->all();

        return $this->published($ids)->map(fn ($product) => $this->commerce($product))->all();
    }

    /** @param  Product  $product */
    public function commerce($product): array
    {
        $type = $product->getTypeInstance();
        $saleable = (bool) $type->isSaleable();
        $options = $saleable && $product->type === 'configurable' ? $this->variants($product) : [];
        $mode = match (true) {
            ! $saleable => 'unavailable',
            $options !== [] => 'options',
            $product->type === 'simple' && $type->canBeAddedToCartWithoutOptions() => 'simple',
            default => 'link',
        };

        return [
            'id' => $product->id,
            'price' => (float) core()->convertPrice($type->getMinimalPrice()),
            'from' => $mode === 'link' || $mode === 'options',
            'mode' => $mode,
            'options' => $options,
        ];
    }

    /** Products a visitor may open on the given channel, keyed by id. */
    public function published(array $ids, ?int $channelId = null): Collection
    {
        if (! $ids) {
            return collect();
        }

        $channelId ??= core()->getCurrentChannel()->id;

        return $this->products->getModel()->newQuery()->whereIn('id', array_unique($ids))->whereNull('parent_id')
            ->whereHas('channels', fn ($query) => $query->where('channels.id', $channelId))
            ->with(['attribute_family', 'attribute_values', 'images', 'price_indices', 'inventory_indices'])
            ->get()
            ->filter(fn ($product) => $product->status && $product->visible_individually && $product->url_key && $product->name)
            ->keyBy('id');
    }

    /** Saleable variants as a flat list: one choice fully identifies what is added to the cart. */
    private function variants($product): array
    {
        // The helper memoizes a single product, so each product needs its own instance.
        $helper = new ConfigurableOption;
        $config = $helper->getConfigurationConfig($product);
        $options = [];

        foreach ($helper->getAllowedVariants($product) as $variant) {
            $labels = [];
            foreach ($config['attributes'] as $attribute) {
                foreach ($attribute['options'] as $option) {
                    if (in_array($variant->id, $option['products'])) {
                        $labels[] = $option['label'];
                    }
                }
            }

            $options[] = [
                'id' => $variant->id,
                'label' => implode(' · ', $labels) ?: $variant->name,
                'price' => (float) core()->convertPrice($variant->getTypeInstance()->getMinimalPrice()),
            ];
        }

        return $options;
    }

    private function translate(array $texts): string
    {
        $fallback = core()->getCurrentChannel()->default_locale?->code;

        return (string) ($texts[app()->getLocale()] ?? $texts[$fallback] ?? (reset($texts) ?: ''));
    }

    /** Dark or light text, whichever reads better on the colour (WCAG relative luminance). */
    public static function ink(string $color): string
    {
        [$r, $g, $b] = array_map(function ($channel) {
            $value = hexdec($channel) / 255;

            return $value <= .03928 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));

        $luminance = .2126 * $r + .7152 * $g + .0722 * $b;

        return ($luminance + .05) / .0595 >= 1.05 / ($luminance + .05) ? '#1a1614' : '#ffffff';
    }

    public static function url(?string $path): ?string
    {
        return $path && Storage::exists($path) ? Storage::url($path) : null;
    }

    private static function path(mixed $path): ?string
    {
        return is_string($path) && preg_match('~^configuration/wardrobe/[A-Za-z0-9._-]+$~', $path) === 1 ? $path : null;
    }
}
