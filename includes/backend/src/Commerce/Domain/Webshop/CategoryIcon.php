<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Webshop;

use WebEngine\Backend\Commerce\Domain\Market\MarketService;

/**
 * Resolves the picture that represents a Webshop category.
 *
 * `ZendaWeb_webshop_categories.icon` stores a Font Awesome class name, for
 * example `fa-khanda`. A category without an icon of its own resolves one
 * from its own name, from the item slot it sells, or from the parent it
 * belongs to, so every catalog card can show the picture of its category
 * even when the category tree never received an icon.
 */
final class CategoryIcon
{
    /** The family an icon renders in unless the stored value names one. */
    public const FAMILY = 'fa-solid';

    /** The picture used when nothing else can represent the category. */
    public const DEFAULT_ICON = 'fa-tag';

    /** The families a stored icon may ask for. */
    private const FAMILIES = ['fa-solid', 'fa-regular', 'fa-brands', 'fa-light', 'fa-thin', 'fa-duotone'];

    /** Names Font Awesome renamed after version 5, mapped to their current name. */
    private const LEGACY_ALIASES = [
        'fa-diamond' => 'fa-gem',
        'fa-money-bill' => 'fa-money-bill-wave',
        'fa-shield-alt' => 'fa-shield-halved',
        'fa-feather-alt' => 'fa-feather-pointed',
        'fa-bars' => 'fa-chart-simple',
        'fa-trophy-alt' => 'fa-trophy',
        'fa-boxes' => 'fa-boxes-stacked',
    ];

    /** The picture of every MU item slot a category can sell. */
    private const SLOT_ICONS = [
        0 => 'fa-khanda',
        1 => 'fa-shield-halved',
        2 => 'fa-helmet-safety',
        3 => 'fa-vest',
        4 => 'fa-socks',
        5 => 'fa-mitten',
        6 => 'fa-shoe-prints',
        7 => 'fa-feather',
        8 => 'fa-crown',
        9 => 'fa-ring',
        12 => 'fa-gem',
    ];

    /** The words of a category name, mapped to the picture that represents them. */
    private const KEYWORD_ICONS = [
        'crossbow' => 'fa-crosshairs',
        'monarch' => 'fa-crown',
        'pendant' => 'fa-ring',
        'scepter' => 'fa-hammer',
        'helmet' => 'fa-helmet-safety',
        'helm' => 'fa-helmet-safety',
        'armour' => 'fa-vest',
        'armor' => 'fa-vest',
        'glove' => 'fa-mitten',
        'boot' => 'fa-shoe-prints',
        'shoe' => 'fa-shoe-prints',
        'socks' => 'fa-socks',
        'shield' => 'fa-shield-halved',
        'weapon' => 'fa-khanda',
        'sword' => 'fa-khanda',
        'blade' => 'fa-khanda',
        'staff' => 'fa-wand-magic-sparkles',
        'stick' => 'fa-wand-magic-sparkles',
        'ring' => 'fa-ring',
        'amulet' => 'fa-ring',
        'jewel' => 'fa-gem',
        'stone' => 'fa-gem',
        'wing' => 'fa-feather',
        'cape' => 'fa-crown',
        'crown' => 'fa-crown',
        'mace' => 'fa-hammer',
        'axe' => 'fa-hammer',
        'bow' => 'fa-crosshairs',
        'potion' => 'fa-flask',
        'elixir' => 'fa-flask',
        'scroll' => 'fa-scroll',
        'tome' => 'fa-book',
        'medal' => 'fa-medal',
        'seal' => 'fa-medal',
        'event' => 'fa-star',
        'season' => 'fa-star',
        'flame' => 'fa-fire',
        'fire' => 'fa-fire',
        'frost' => 'fa-snowflake',
        'ice' => 'fa-snowflake',
        'thunder' => 'fa-bolt',
        'lightning' => 'fa-bolt',
        'dragon' => 'fa-dragon',
        'bundle' => 'fa-boxes-stacked',
        'package' => 'fa-boxes-stacked',
        'pant' => 'fa-socks',
        'pet' => 'fa-cat',
        'tree' => 'fa-tree',
        'set' => 'fa-layer-group',
    ];

    /**
     * Builds the picture of every category of a flat category list.
     *
     * @param array<int,array<string,mixed>> $categories The flat list of `WebshopCatalogService::categories()`.
     * @return array<int,string> Category id => CSS classes.
     */
    public static function mapFor(array $categories): array
    {
        $byId = [];
        foreach ($categories as $category) {
            if (!is_array($category)) continue;
            $id = (int)($category['id'] ?? 0);
            if ($id > 0) $byId[$id] = $category;
        }

        $map = [];
        foreach ($byId as $id => $category) {
            $map[$id] = self::forCategory($id, $byId);
        }
        return $map;
    }

    /**
     * Resolves the picture of a single category of a flat category list.
     *
     * @param array<int,array<string,mixed>> $categoriesById Category id => category row.
     */
    public static function forCategory(int $categoryId, array $categoriesById, array $visited = []): string
    {
        if (isset($visited[$categoryId])) return self::classList(self::DEFAULT_ICON);
        $visited[$categoryId] = true;
        $category = $categoriesById[$categoryId] ?? null;
        if (!is_array($category)) return self::classList(self::DEFAULT_ICON);

        // The icon the administrator stored for the category always wins.
        $own = trim((string)($category['icon'] ?? ''));
        if ($own !== '') return self::classList($own);

        // Then the words of the category, which describe the category better than its slot.
        $fromWords = self::fromWords((string)($category['name'] ?? ''), (string)($category['slug'] ?? ''));
        if ($fromWords !== null) return self::classList($fromWords);

        // Then the slot the category sells, and finally the parent it belongs to.
        $slot = $category['slot_type'] ?? null;
        if ($slot !== null && isset(self::SLOT_ICONS[(int)$slot])) {
            return self::classList(self::SLOT_ICONS[(int)$slot]);
        }

        $parentId = (int)($category['parent_id'] ?? 0);
        if ($parentId > 0 && isset($categoriesById[$parentId])) {
            $parent = self::forCategory($parentId, $categoriesById, $visited);
            if ($parent !== self::classList(self::DEFAULT_ICON)) return $parent;
        }

        return self::classList(self::DEFAULT_ICON);
    }

    /**
     * The picture of the item group a catalog item belongs to.
     *
     * It represents an item whose category is unknown or disabled.
     */
    public static function forGroup(int $itemGroup): string
    {
        return self::classList(MarketService::categoryIcon($itemGroup));
    }

    /**
     * The CSS classes of a stored icon, with the family it renders in.
     */
    private static function classList(string $icon): string
    {
        $icon = strtolower(trim($icon));
        $icon = self::LEGACY_ALIASES[$icon] ?? $icon;
        $classes = [];
        foreach (preg_split('/\s+/', $icon) ?: [] as $class) {
            if (preg_match('/^fa-[a-z0-9-]+$/', $class) === 1) $classes[] = $class;
        }
        if ($classes === []) return self::FAMILY . ' ' . self::DEFAULT_ICON;

        $family = null;
        $picture = null;
        foreach ($classes as $class) {
            if (in_array($class, self::FAMILIES, true)) {
                if ($family === null) $family = $class;
                continue;
            }
            if ($picture === null) $picture = $class;
        }
        if ($picture === null) $picture = self::DEFAULT_ICON;

        return ($family ?? self::FAMILY) . ' ' . $picture;
    }

    /**
     * The picture the words of a category name describe.
     */
    private static function fromWords(string $name, string $slug): ?string
    {
        $words = strtolower(trim($name) . ' ' . trim($slug));
        if ($words === '') return null;
        foreach (self::keywords() as $keyword => $icon) {
            // The word may be written in its plural form, as `Helms` or `Axes` are.
            if (preg_match('/\b' . preg_quote($keyword, '/') . '(?:s|es)?\b/', $words) === 1) return $icon;
        }
        return null;
    }

    /**
     * The keyword table, longest word first so the specific word wins.
     *
     * @return array<string,string>
     */
    private static function keywords(): array
    {
        static $sorted = null;
        if ($sorted === null) {
            $sorted = self::KEYWORD_ICONS;
            uksort($sorted, static function (string $a, string $b): int {
                $length = strlen($b) <=> strlen($a);
                return $length !== 0 ? $length : strcmp($a, $b);
            });
        }
        return $sorted;
    }
}
