<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

/**
 * The tables that own the global item catalog.
 *
 * A product is what an item *is*. A package is a bundle of products. A listing
 * is one channel offering one of them at a price. Nothing else owns an item
 * definition, so the webshop, the VIP store, community rewards, gift codes and
 * the lottery can never drift apart about what a reward actually is.
 */
final class GlobalCatalogSchema
{
    public const TABLE_PRODUCTS = 'ZendaWeb_core_products';
    public const TABLE_PACKAGES = 'ZendaWeb_core_packages';
    public const TABLE_PACKAGE_ITEMS = 'ZendaWeb_core_package_items';
    public const TABLE_LISTINGS = 'ZendaWeb_core_listings';

    /** The channels that may list a product or a package. */
    public const CHANNELS = ['webshop', 'vipstore', 'rewards', 'gifts', 'lottery'];

    /** The listing target kinds. */
    public const TARGETS = ['product', 'package'];

    public static function channel(string $channel): string
    {
        $channel = strtolower(trim($channel));
        if (!in_array($channel, self::CHANNELS, true)) {
            throw new \DomainException('Choose an available commerce channel.');
        }
        return $channel;
    }

    public static function targetKind(string $kind): string
    {
        $kind = strtolower(trim($kind));
        if (!in_array($kind, self::TARGETS, true)) {
            throw new \DomainException('Choose a product or a package.');
        }
        return $kind;
    }

    /** The table that owns a listing target. */
    public static function targetTable(string $kind): string
    {
        return self::targetKind($kind) === 'package' ? self::TABLE_PACKAGES : self::TABLE_PRODUCTS;
    }
}