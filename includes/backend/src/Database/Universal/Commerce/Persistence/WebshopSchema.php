<?php
declare(strict_types=1);

namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/**
 * Manages the Webshop relational schema (ZendaWeb_webshop_categories, ZendaWeb_webshop_items,
 * ZendaWeb_webshop_packages, ZendaWeb_webshop_package_items, ZendaWeb_webshop_orders_log)
 * and seeds default catalog definitions when initialized.
 */
final class WebshopSchema
{
    public const TABLE_CATEGORIES = 'ZendaWeb_webshop_categories';
    public const TABLE_ITEMS = 'ZendaWeb_webshop_items';
    public const TABLE_PACKAGES = 'ZendaWeb_webshop_packages';
    public const TABLE_PACKAGE_ITEMS = 'ZendaWeb_webshop_package_items';
    public const TABLE_ORDERS_LOG = 'ZendaWeb_webshop_orders_log';

    public static function ensureReady(SqlConnectionInterface $db, string $schema = 'dbo'): void
    {
        Sql::identifier($schema);
        $exists = $db->fetchOne(
            "SELECT OBJECT_ID(:obj, 'U') AS object_id",
            ['obj' => $schema . '.' . self::TABLE_CATEGORIES]
        );
        if (!empty($exists['object_id'])) {
            return;
        }
        $migrationPath = dirname(__DIR__) . '/Migrations/003_webshop.sql';
        if (!is_file($migrationPath)) {
            throw new \RuntimeException('Missing 003_webshop.sql migration file.');
        }
        $raw = (string)file_get_contents($migrationPath);
        $sql = str_replace(['{{schema}}', '{{q}}'], [$schema, '[' . $schema . ']'], $raw);
        $db->execute($sql);
    }

    /**
     * Seeds default categories, single items, stackable jewel bundles, and equipment packages
     * using the provided dynamic currency code.
     *
     * @return array{categories:int,items:int,packages:int}
     */
    public static function seedDefaults(SqlConnectionInterface $db, string $currencyCode, string $schema = 'dbo'): array
    {
        Sql::identifier($schema);
        self::ensureReady($db, $schema);

        $catTable = Sql::table($schema, self::TABLE_CATEGORIES);
        $itemTable = Sql::table($schema, self::TABLE_ITEMS);
        $pkgTable = Sql::table($schema, self::TABLE_PACKAGES);
        $pkgItemTable = Sql::table($schema, self::TABLE_PACKAGE_ITEMS);

        $existingCount = $db->fetchOne('SELECT COUNT(1) AS cnt FROM ' . $catTable);
        if ((int)($existingCount['cnt'] ?? 0) > 0) {
            return ['categories' => 0, 'items' => 0, 'packages' => 0];
        }

        $seeds = require dirname(__DIR__) . '/Resources/webshop-seeds.php';
        $slugToId = [];
        $catInserted = 0;
        $itemInserted = 0;
        $pkgInserted = 0;

        foreach ($seeds['categories'] ?? [] as $cat) {
            $db->execute(
                'INSERT INTO ' . $catTable . ' (parent_id, slug, name, description, icon, slot_type, item_group, class_filter, tier, sort_order, is_enabled) '
                . 'VALUES (NULL, :slug, :name, :desc, :icon, :slot, :grp, :cls, :tier, :sort, 1)',
                [
                    'slug' => (string)$cat['slug'],
                    'name' => (string)$cat['name'],
                    'desc' => $cat['description'] ?? null,
                    'icon' => $cat['icon'] ?? null,
                    'slot' => $cat['slot_type'] ?? null,
                    'grp' => $cat['item_group'] ?? null,
                    'cls' => (int)($cat['class_filter'] ?? 0),
                    'tier' => (int)($cat['tier'] ?? 1),
                    'sort' => (int)($cat['sort_order'] ?? 0),
                ]
            );
            $row = $db->fetchOne('SELECT id FROM ' . $catTable . ' WHERE slug = :slug', ['slug' => (string)$cat['slug']]);
            $parentId = (int)($row['id'] ?? 0);
            $slugToId[(string)$cat['slug']] = $parentId;
            ++$catInserted;

            foreach ($cat['children'] ?? [] as $child) {
                $db->execute(
                    'INSERT INTO ' . $catTable . ' (parent_id, slug, name, description, icon, slot_type, item_group, class_filter, tier, sort_order, is_enabled) '
                    . 'VALUES (:parent, :slug, :name, :desc, :icon, :slot, :grp, :cls, :tier, :sort, 1)',
                    [
                        'parent' => $parentId,
                        'slug' => (string)$child['slug'],
                        'name' => (string)$child['name'],
                        'desc' => $child['description'] ?? null,
                        'icon' => $child['icon'] ?? null,
                        'slot' => $child['slot_type'] ?? null,
                        'grp' => $child['item_group'] ?? null,
                        'cls' => (int)($child['class_filter'] ?? 0),
                        'tier' => (int)($child['tier'] ?? 1),
                        'sort' => (int)($child['sort_order'] ?? 0),
                    ]
                );
                $cRow = $db->fetchOne('SELECT id FROM ' . $catTable . ' WHERE slug = :slug', ['slug' => (string)$child['slug']]);
                $slugToId[(string)$child['slug']] = (int)($cRow['id'] ?? 0);
                ++$catInserted;
            }
        }

        foreach ($seeds['items'] ?? [] as $item) {
            $catId = $slugToId[(string)$item['category_slug']] ?? reset($slugToId) ?: 1;
            $db->execute(
                'INSERT INTO ' . $itemTable . ' (category_id, sku, title, item_group, item_index, currency_code, base_price, tier, class_mask, '
                . 'min_level, max_level, max_additional, allow_skill, allow_luck, min_exc_options, max_exc_options, allowed_exc_mask, '
                . 'allow_ancient, allow_harmony, allow_option380, max_sockets, is_stackable, default_durability, stack_sizes, pricing_rules, is_featured, is_enabled) '
                . 'VALUES (:cat, :sku, :title, :grp, :idx, :curr, :price, :tier, :cls, :minl, :maxl, :maxadd, :skill, :luck, :minexc, :maxexc, :excmask, '
                . ':anc, :harm, :opt380, :socks, :stack, :dur, :stacks, :pricing, :feat, 1)',
                [
                    'cat' => $catId,
                    'sku' => (string)$item['sku'],
                    'title' => $item['title'] ?? null,
                    'grp' => (int)$item['item_group'],
                    'idx' => (int)$item['item_index'],
                    'curr' => $currencyCode,
                    'price' => (int)$item['base_price'],
                    'tier' => (int)($item['tier'] ?? 1),
                    'cls' => (int)($item['class_mask'] ?? 0),
                    'minl' => (int)($item['min_level'] ?? 0),
                    'maxl' => (int)($item['max_level'] ?? 15),
                    'maxadd' => (int)($item['max_additional'] ?? 7),
                    'skill' => !empty($item['allow_skill']) ? 1 : 0,
                    'luck' => !empty($item['allow_luck']) ? 1 : 0,
                    'minexc' => (int)($item['min_exc_options'] ?? 0),
                    'maxexc' => (int)($item['max_exc_options'] ?? 6),
                    'excmask' => (int)($item['allowed_exc_mask'] ?? 63),
                    'anc' => !empty($item['allow_ancient']) ? 1 : 0,
                    'harm' => !empty($item['allow_harmony']) ? 1 : 0,
                    'opt380' => !empty($item['allow_option380']) ? 1 : 0,
                    'socks' => (int)($item['max_sockets'] ?? 0),
                    'stack' => !empty($item['is_stackable']) ? 1 : 0,
                    'dur' => isset($item['default_durability']) ? (int)$item['default_durability'] : null,
                    'stacks' => Sql::json($item['stack_sizes'] ?? [1]),
                    'pricing' => Sql::json($item['pricing_rules'] ?? []),
                    'feat' => !empty($item['is_featured']) ? 1 : 0,
                ]
            );
            ++$itemInserted;
        }

        foreach ($seeds['packages'] ?? [] as $pkg) {
            $catId = $slugToId[(string)($pkg['category_slug'] ?? 'packages')] ?? reset($slugToId) ?: 1;
            $db->execute(
                'INSERT INTO ' . $pkgTable . ' (category_id, code, name, description, currency_code, pricing_mode, fixed_price, discount_percent, class_mask, tier, is_enabled) '
                . 'VALUES (:cat, :code, :name, :desc, :curr, :mode, :price, :disc, :cls, :tier, 1)',
                [
                    'cat' => $catId,
                    'code' => (string)$pkg['code'],
                    'name' => (string)$pkg['name'],
                    'desc' => $pkg['description'] ?? null,
                    'curr' => $currencyCode,
                    'mode' => (string)($pkg['pricing_mode'] ?? 'FIXED'),
                    'price' => (int)($pkg['fixed_price'] ?? 0),
                    'disc' => (int)($pkg['discount_percent'] ?? 0),
                    'cls' => (int)($pkg['class_mask'] ?? 0),
                    'tier' => (int)($pkg['tier'] ?? 1),
                ]
            );
            $pRow = $db->fetchOne('SELECT id FROM ' . $pkgTable . ' WHERE code = :code', ['code' => (string)$pkg['code']]);
            $pkgId = (int)($pRow['id'] ?? 0);
            ++$pkgInserted;

            foreach ($pkg['items'] ?? [] as $comp) {
                $db->execute(
                    'INSERT INTO ' . $pkgItemTable . ' (package_id, webshop_item_id, item_group, item_index, item_level, item_additional, item_skill, item_luck, '
                    . 'item_excellent, item_ancient, item_harmony, item_option380, item_sockets, item_durability, component_price, sort_order) '
                    . 'VALUES (:pkg, NULL, :grp, :idx, :lvl, :add, :skill, :luck, :exc, :anc, :harm, :opt380, :socks, :dur, :price, :sort)',
                    [
                        'pkg' => $pkgId,
                        'grp' => (int)$comp['item_group'],
                        'idx' => (int)$comp['item_index'],
                        'lvl' => (int)($comp['item_level'] ?? 0),
                        'add' => (int)($comp['item_additional'] ?? 0),
                        'skill' => !empty($comp['item_skill']) ? 1 : 0,
                        'luck' => !empty($comp['item_luck']) ? 1 : 0,
                        'exc' => (int)($comp['item_excellent'] ?? 0),
                        'anc' => (int)($comp['item_ancient'] ?? 0),
                        'harm' => (int)($comp['item_harmony'] ?? 0),
                        'opt380' => !empty($comp['item_option380']) ? 1 : 0,
                        'socks' => Sql::json($comp['item_sockets'] ?? [255, 255, 255, 255, 255]),
                        'dur' => isset($comp['item_durability']) ? (int)$comp['item_durability'] : null,
                        'price' => (int)($comp['component_price'] ?? 0),
                        'sort' => (int)($comp['sort_order'] ?? 0),
                    ]
                );
            }
        }

        return ['categories' => $catInserted, 'items' => $itemInserted, 'packages' => $pkgInserted];
    }
}

