<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/**
 * The runtime decisions the activated draft publishes.
 *
 * An activated draft is the sole compatibility authority, and it publishes its
 * reviewed decisions as global constants so that every consumer reads one
 * contract instead of resolving a decision from several sources. This class is
 * the only reader of those constants, so the marker and the published values
 * have one owner.
 *
 * A legacy server profile publishes the same capability and limit constants
 * without the marker. It then keeps the discovery registry and the legacy
 * defaults, exactly as it did before a draft existed.
 */
final class PublishedAuthority
{
    /** Whether the published constants come from an activated draft. */
    public static function isDraft(): bool
    {
        return defined('WEBENGINE_GAME_AUTHORITY') && constant('WEBENGINE_GAME_AUTHORITY') === 'draft';
    }

    /** @return array<string,bool> */
    public static function capabilities(): array
    {
        return defined('WEBENGINE_GAME_CAPABILITIES') ? (array)constant('WEBENGINE_GAME_CAPABILITIES') : [];
    }

    /** @return array<string,int> */
    public static function limits(): array
    {
        return defined('WEBENGINE_GAME_LIMITS') ? (array)constant('WEBENGINE_GAME_LIMITS') : [];
    }

    /** @return array<string,mixed>|null The declared item format, or null when none is published. */
    public static function itemFormat(): ?array
    {
        return defined('WEBENGINE_GAME_ITEM_FORMAT') ? (array)constant('WEBENGINE_GAME_ITEM_FORMAT') : null;
    }

    /**
     * @return array<string,string> The logical connection of every table the draft maps.
     */
    public static function connections(): array
    {
        return defined('WEBENGINE_GAME_CONNECTIONS') ? (array)constant('WEBENGINE_GAME_CONNECTIONS') : [];
    }

    /**
     * The reviewed Gens read decision of the activated draft.
     *
     * A draft that declares the Gens relationship publishes the resolved read
     * contract and the identity its evidence must belong to. A draft that does
     * not declare it publishes nothing, and the Gens read stays exactly as it
     * was, so a draft that says nothing about Gens never changes the read.
     *
     * @return array<string,mixed>|null The published authority, or null when there is none.
     */
    public static function gensRead(): ?array
    {
        if (!self::isDraft()) return null;
        if (!defined('WEBENGINE_GAME_GENS_READ')) return null;
        $value = constant('WEBENGINE_GAME_GENS_READ');
        return is_array($value) ? $value : null;
    }

    /**
     * The reviewed storage containers of the activated draft.
     *
     * A draft that names a storage container publishes the reviewed table, the
     * reviewed columns and the reviewed connection of that container. A draft
     * that names none publishes nothing, so the storage path keeps the
     * behavior it always had.
     *
     * @return array<string,mixed>|null The published authority, or null when there is none.
     */
    public static function storage(): ?array
    {
        if (!self::isDraft()) return null;
        if (!defined('WEBENGINE_GAME_STORAGE')) return null;
        $value = constant('WEBENGINE_GAME_STORAGE');
        return is_array($value) ? $value : null;
    }

    /**
     * The reviewed container of one storage container type.
     *
     * @return array<string,mixed>|null The published container, or null when the draft names none.
     */
    public static function storageContainer(string $domain): ?array
    {
        $storage = self::storage();
        if ($storage === null) return null;
        $container = $storage['containers'][$domain] ?? null;
        return is_array($container) ? $container : null;
    }

    /**
     * The draft's reviewed value for a mapping constant.
     *
     * A mapping constant is the vocabulary the draft and the discovery share:
     * a table key or a column key names the same identifier in both. An
     * activated draft publishes its reviewed value, so a consumer resolves the
     * identifier from the contract instead of from an inference. A constant
     * outside the published contract has no reviewed value, even if another
     * component defined a global with that name.
     *
     * @return string|null The published value, or null when there is none.
     */
    public static function mapping(string $constant): ?string
    {
        if (!self::isDraft()) return null;
        if ($constant === '' || !defined('WEBENGINE_GAME_MAPPINGS')) return null;
        $mapping = constant('WEBENGINE_GAME_MAPPINGS');
        if (!is_array($mapping)) return null;
        $value = $mapping[$constant] ?? null;
        return is_string($value) && $value !== '' ? $value : null;
    }
}
