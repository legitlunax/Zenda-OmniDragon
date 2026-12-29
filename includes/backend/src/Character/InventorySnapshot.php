<?php
declare(strict_types=1);
namespace WebEngine\Backend\Character;

/** Immutable, server-read sale contents. Hex is encoding, not encryption. */
final class InventorySnapshot
{
    public static function normalizeHex($value): string
    {
        if (!is_string($value)) throw new \DomainException('Inventory snapshot is unavailable.');
        if (strncasecmp($value, '0x', 2) === 0) $value = substr($value, 2);
        if ($value === '' || strlen($value) > 131072 || strlen($value) % 2 !== 0 || !ctype_xdigit($value)) {
            throw new \DomainException('Inventory snapshot is malformed.');
        }
        return strtoupper($value);
    }

    public static function digest(string $hex): string
    {
        return hash('sha256', hex2bin(self::normalizeHex($hex)));
    }

    public static function assertMatches(array $listing, string $currentHex): void
    {
        if (empty($listing['inventory_snapshot']) || empty($listing['inventory_sha256'])) {
            throw new \DomainException('This legacy listing needs to be withdrawn and listed again before purchase.');
        }
        $saved = self::normalizeHex($listing['inventory_snapshot']);
        if (!hash_equals((string)$listing['inventory_sha256'], self::digest($saved))
            || !hash_equals($saved, self::normalizeHex($currentHex))) {
            throw new \DomainException('The listed inventory has changed. Purchase blocked; contact support.');
        }
    }
}