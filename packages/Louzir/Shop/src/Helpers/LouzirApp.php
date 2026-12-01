<?php

namespace Webkul\Shop\Helpers;

/** The shop as an application on the phone: installation and push notifications. */
final class LouzirApp
{
    public const PREFIX = 'general.louzir_app.settings.';

    public static function installable(): bool
    {
        return (string) core()->getConfigData(self::PREFIX.'install') !== '0';
    }

    public static function pushable(?string $channel = null): bool
    {
        return (string) core()->getConfigData(self::PREFIX.'push', $channel) !== '0';
    }

    /** Order news sent automatically. */
    public static function followsOrders(?string $channel = null): bool
    {
        return (string) core()->getConfigData(self::PREFIX.'orders', $channel) !== '0';
    }

    public static function name(): string
    {
        return trim((string) core()->getConfigData(self::PREFIX.'name')) ?: 'Louzir Mode Intime';
    }

    /** Under the icon: phones cut anything longer than about 12 characters. */
    public static function shortName(): string
    {
        return trim((string) core()->getConfigData(self::PREFIX.'short_name')) ?: 'Louzir';
    }
}
