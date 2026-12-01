<?php

namespace Webkul\Shop\Helpers;

use Webkul\Checkout\Contracts\Cart;
use Webkul\Product\Contracts\Product;
use Webkul\Sales\Contracts\Order;

final class MetaPixel
{
    public const PREFIX = 'general.meta_pixel.settings.';

    /** Server-side rules, independent of the field metadata submitted by the admin form. */
    public static function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'pixel_id' => ['required_if:'.self::PREFIX.'enabled,1', 'nullable', 'string', 'regex:/\A[0-9]{10,20}\z/'],
            'consent_required' => ['required', 'boolean'],
        ];
    }

    /** Pixel ID of the current channel, or null when tracking is off or misconfigured. */
    public static function id(): ?string
    {
        if (! core()->getConfigData(self::PREFIX.'enabled')) {
            return null;
        }

        $id = trim((string) core()->getConfigData(self::PREFIX.'pixel_id'));

        return preg_match('/\A[0-9]{10,20}\z/', $id) === 1 ? $id : null;
    }

    /** Only an explicit "0" lifts the consent requirement. */
    public static function requiresConsent(): bool
    {
        return (string) core()->getConfigData(self::PREFIX.'consent_required') !== '0';
    }

    /** Account, password reset and unsubscribe URLs can hold tokens or e-mails: never send them to Meta. */
    public static function allowedOnCurrentPage(): bool
    {
        return ! request()->routeIs('shop.customer.*', 'shop.customers.*', 'shop.subscription.*');
    }

    public static function needsBanner(): bool
    {
        return self::id() !== null && self::requiresConsent();
    }

    /**
     * @param  Product  $product
     */
    public static function product($product): array
    {
        $price = $product->getTypeInstance()->getProductPrices()['final']['price']
            ?? core()->convertPrice($product->getTypeInstance()->getMinimalPrice());

        return self::payload([self::line($product->sku, 1, $price)], core()->getCurrentCurrencyCode(), (float) $price)
            + ['content_name' => (string) $product->name];
    }

    /**
     * @param  Product  $product
     * @param  Cart  $cart
     */
    public static function addedToCart($product, $cart, array $request): array
    {
        $quantity = max(1, (int) ($request['quantity'] ?? 1));
        $option = $request['selected_configurable_option'] ?? null;

        $item = $cart->items->where('product_id', $product->id)->first(
            fn ($item) => ! $option || ($item->additional['selected_configurable_option'] ?? null) == $option
        );

        if (! $item) {
            return self::product($product);
        }

        $price = self::price($item);

        return self::payload([self::line($product->sku, $quantity, $price)], $cart->cart_currency_code, $price * $quantity)
            + ['content_name' => (string) $product->name];
    }

    /**
     * @param  Cart  $cart
     */
    public static function cart($cart): array
    {
        $lines = $cart->items->map(fn ($item) => self::line($item->product?->sku ?? $item->sku, $item->quantity, self::price($item)));

        return self::payload($lines->values()->all(), $cart->cart_currency_code, (float) $cart->grand_total);
    }

    /**
     * @param  Order  $order
     */
    public static function order($order): array
    {
        $lines = $order->items->map(fn ($item) => self::line($item->product?->sku ?? $item->sku, $item->qty_ordered, self::price($item)));

        return self::payload($lines->values()->all(), $order->order_currency_code, (float) $order->grand_total);
    }

    private static function price($item): float
    {
        return (float) $item->price_incl_tax ?: (float) $item->price;
    }

    private static function line(?string $sku, $quantity, $price): array
    {
        return ['id' => (string) $sku, 'quantity' => (int) $quantity, 'item_price' => round((float) $price, 3)];
    }

    /** No name, e-mail, phone or address is ever part of the payload. */
    private static function payload(array $lines, string $currency, float $value): array
    {
        return [
            'content_type' => 'product',
            'content_ids' => array_column($lines, 'id'),
            'contents' => $lines,
            'num_items' => array_sum(array_column($lines, 'quantity')),
            'value' => round($value, 3),
            'currency' => $currency,
        ];
    }
}
