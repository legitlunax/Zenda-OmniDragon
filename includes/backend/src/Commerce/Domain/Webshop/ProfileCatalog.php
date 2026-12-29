<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Webshop;

use WebEngine\Backend\Commerce\Admin\GlobalCatalogWorkspace;
use WebEngine\Backend\Commerce\Config\GameplayProfiles;
use WebEngine\Backend\Commerce\Domain\Catalog\GlobalItemCatalog;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\GlobalCatalogSchema as Schema;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/** Additive starter catalog: never overwrites existing definitions or listings. */
final class ProfileCatalog
{
    public static function plan(string $era, array $settings, array $caps, ItemCatalogService $items, array $options = []): array
    {
        $meta = GameplayProfiles::era($era);
        $active = $items->active();
        if (!$active) throw new \DomainException('Import and activate your deployed Item.txt catalog before creating Webshop profile products.');
        $source = $options['profile_catalog_source'] ?? 'starter';
        $mode = $options['profile_catalog_mode'] ?? 'customizable';
        if (!is_string($source) || !in_array($source, ['starter', 'equipment'], true)) throw new \DomainException('Choose starter items or active catalog equipment.');
        if (!is_string($mode) || !in_array($mode, ['customizable', 'fixed'], true)) throw new \DomainException('Choose customizable products or fixed variants.');
        $seeds = require dirname(__DIR__, 3) . '/Database/Universal/Commerce/Resources/webshop-seeds.php';
        $defaults = GlobalCatalogWorkspace::productDefaults($settings, $caps);
        $levels = $mode === 'fixed' ? self::choices($options['profile_variant_levels'] ?? '', 'variant levels', $defaults['max_level']) : [];
        $excellent = $mode === 'fixed' ? self::choices($options['profile_variant_exc'] ?? '', 'variant Excellent counts', $defaults['max_exc_options']) : [];
        if ($source === 'equipment') {
            $seeds = ['items' => [], 'packages' => []];
            // Read the whole active import, not a TOP-limited preview. Only
            // ordinary equipment is inferred; wings, pets and consumables need
            // explicitly maintained per-item rules instead of guessed options.
            foreach ($items->items((int)$active['id'], 0) as $definition) {
                $group = (int)($definition['item_group'] ?? $definition['group'] ?? -1);
                $index = (int)($definition['item_index'] ?? $definition['index'] ?? -1);
                if ($group < 0 || $group > 11 || $group >= (int)($caps['groups'] ?? 16)
                    || $index < 0 || $index > (int)($caps['max_item_index'] ?? 31)
                    || ($group === 4 && in_array($index, [7, 15], true))) continue;
                $flags = (array)($definition['class_flags'] ?? []);
                $mask = 0;
                foreach ($flags as $class => $flag) if ((int)$flag > 0 && is_int($class) && $class >= 0 && $class < 16) $mask |= 1 << $class;
                $seeds['items'][] = ['sku' => 'WSP-EQ-' . $group . '-' . $index,
                    'title' => $definition['name'], 'item_group' => $group, 'item_index' => $index,
                    'max_level' => min(15, max(0, (int)($definition['max_level'] ?? 0))),
                    'class_mask' => $mask, 'allow_skill' => false, 'allow_luck' => true,
                    'allow_ancient' => false, 'allow_harmony' => false, 'allow_option380' => false, 'max_sockets' => 0,
                    'default_durability' => max(0, min(255, (int)($definition['max_durability'] ?? 255)))];
            }
        }
        $available = static function (array $item) use ($caps, $items): bool {
            $group = (int)$item['item_group'];
            $index = (int)$item['item_index'];
            return $index <= (int)($caps['max_item_index'] ?? 31) && $items->item($group, $index) !== null;
        };
        $products = []; $packages = []; $skipped = 0;
        foreach ($seeds['items'] as $seed) {
            if ((int)($seed['tier'] ?? 0) > max(1, (int)$meta['tier']) || !$available($seed)) { ++$skipped; continue; }
            $product = array_replace($seed, $defaults, ['title' => $items->item((int)$seed['item_group'], (int)$seed['item_index'])['name'],
                'min_exc_options' => 0, 'is_enabled' => true, 'item_durability' => $seed['default_durability'] ?? null,
                'stack_sizes' => json_encode($seed['stack_sizes'] ?? [1], JSON_THROW_ON_ERROR)]);
            $definition = $items->item((int)$seed['item_group'], (int)$seed['item_index']);
            $product['max_level'] = min($defaults['max_level'], (int)($seed['max_level'] ?? 15), (int)($definition['max_level'] ?? 15));
            foreach (['skill','luck','ancient','harmony','option380'] as $option) {
                $product['allow_' . $option] = !empty($seed['allow_' . $option]) && $defaults['allow_' . $option];
            }
            $product['max_sockets'] = min((int)($seed['max_sockets'] ?? 0), $defaults['max_sockets']);
            $product['title'] = mb_substr((string)$product['title'], 0, 120, 'UTF-8');
            // Jewel bundles use level/durability as quantities, not equipment upgrades.
            if (!empty($seed['is_stackable'])) {
                $product['max_level'] = min((int)$seed['max_level'], (int)$defaults['max_level']);
                $product['max_additional'] = 0; $product['max_exc_options'] = 0;
                foreach (['skill','luck','ancient','harmony','option380'] as $option) $product['allow_' . $option] = false;
                $product['max_sockets'] = 0;
            }
            $products[] = $product;
        }
        foreach ($seeds['packages'] as $seed) {
            if ((int)($seed['tier'] ?? 0) > max(1, (int)$meta['tier'])) { ++$skipped; continue; }
            $members = []; $valid = true;
            foreach ($seed['items'] as $member) {
                if (!$available($member)) { $valid = false; break; }
                $member['item_level'] = min((int)$member['item_level'], (int)$defaults['max_level']);
                $definition = $items->item((int)$member['item_group'], (int)$member['item_index']);
                $member['item_level'] = min($member['item_level'], (int)($definition['max_level'] ?? 15));
                $member['item_additional'] = min((int)$member['item_additional'], (int)$defaults['max_additional']);
                $member['item_excellent'] = (1 << (int)$defaults['max_exc_options']) - 1;
                $member['item_skill'] = !empty($member['item_skill']) && $defaults['allow_skill'];
                $member['item_luck'] = !empty($member['item_luck']) && $defaults['allow_luck'];
                // Never infer per-item Ancient, Harmony or socket compatibility from a season.
                $member['item_ancient'] = 0; $member['item_harmony'] = 0;
                $member['item_option380'] = false; $member['item_sockets'] = '';
                $member['quantity'] = 1;
                $members[] = $member;
            }
            if (!$valid) { ++$skipped; continue; }
            $seed['items'] = $members;
            $seed['name'] = preg_replace('/\+15\b/', '+' . $defaults['max_level'], $seed['name']);
            $seed['description'] = 'Starter package using the selected Webshop profile limits. Review before opening the store.';
            $packages[] = $seed;
        }
        if ($mode === 'fixed') {
            $variants = []; $packageVariants = [];
            foreach ($products as $product) {
                // Stack encodings are quantities, never equipment option variants.
                if (!empty($product['is_stackable'])) { $variants[] = $product; continue; }
                foreach ($levels as $level) foreach ($excellent as $count) {
                    if ($level > $product['max_level'] || $count > $product['max_exc_options']) { ++$skipped; continue; }
                    $variant = $product;
                    $variant['item_level'] = $variant['min_level'] = $variant['max_level'] = $level;
                    $variant['item_excellent'] = $variant['allowed_exc_mask'] = (1 << $count) - 1;
                    $variant['min_exc_options'] = $variant['max_exc_options'] = $count;
                    $variant['item_additional'] = $variant['max_additional'];
                    $variant['item_skill'] = $variant['allow_skill'];
                    $variant['item_luck'] = $variant['allow_luck'];
                    // Advanced values need item-specific configuration, not booleans.
                    foreach (['ancient','harmony','option380'] as $option) $variant['allow_' . $option] = false;
                    $variant['max_sockets'] = 0;
                    $suffix = ' +' . $level . ' / ' . $count . ' Exc';
                    $variant['title'] = mb_substr($product['title'], 0, 120 - mb_strlen($suffix), 'UTF-8') . $suffix;
                    $variant['sku'] = self::identity($product['sku'], $variant, $level, $count);
                    $variants[] = $variant;
                    if (count($variants) > 2000) throw new \DomainException('This profile exceeds 2,000 definitions. Select fewer variants or use starter items. Nothing was saved.');
                }
            }
            foreach ($packages as $package) foreach ($levels as $level) foreach ($excellent as $count) {
                $variant = $package; $valid = true;
                foreach ($variant['items'] as &$member) {
                    $definition = $items->item((int)$member['item_group'], (int)$member['item_index']);
                    if ($level > (int)($definition['max_level'] ?? 15)) { $valid = false; break; }
                    $member['item_level'] = $level;
                    $member['item_excellent'] = (1 << $count) - 1;
                }
                unset($member);
                if (!$valid) { ++$skipped; continue; }
                $variant['code'] = self::identity($package['code'], $variant, $level, $count);
                $variant['name'] = mb_substr((string)preg_replace('/\+\d+\b/', '+' . $level, $package['name']), 0, 105, 'UTF-8') . ' / ' . $count . ' Exc';
                $packageVariants[] = $variant;
            }
            $products = $variants; $packages = $packageVariants;
        } elseif ($source === 'equipment') {
            foreach ($products as &$product) $product['sku'] = self::identity($product['sku'], $product, $product['max_level'], $product['max_exc_options']);
            unset($product);
        }
        if (count($products) + count($packages) > 2000) throw new \DomainException('This profile would create more than 2,000 definitions. Select fewer level/Excellent combinations or use the starter catalog. Nothing was saved.');
        if (!$products && !$packages) throw new \DomainException('No compatible Webshop starter products or complete packages were found in the active Item.txt for this profile. No catalog entries were created.');
        return ['products' => $products, 'packages' => $packages, 'skipped' => $skipped];
    }

    /** Explicit bounded lists; never silently clamp a requested sale variant. */
    private static function choices($value, string $label, int $maximum): array
    {
        if (!is_string($value) || strlen($value) > 100 || !preg_match('/\A\s*\d{1,2}(?:\s*,\s*\d{1,2})*\s*\z/D', $value)) {
            throw new \DomainException('Enter comma-separated ' . $label . '.');
        }
        $choices = [];
        foreach (explode(',', $value) as $part) $choices[] = GlobalCatalogWorkspace::integer(trim($part), $label, 0, $maximum);
        $choices = array_values(array_unique($choices));
        sort($choices);
        return $choices;
    }

    private static function identity(string $base, array $definition, int $level, int $excellent): string
    {
        // Include the full configuration: loading different allowances never
        // collides with an older preset, and repeating a load stays idempotent.
        return substr($base, 0, 30) . '-L' . $level . '-E' . $excellent . '-' . strtoupper(substr(hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR)), 0, 12));
    }

    /** Caller owns one transaction, including configuration persistence and commit handling. */
    public static function apply(SqlConnectionInterface $db, string $schema, GlobalItemCatalog $catalog, array $plan, string $currency, int $price, string $actor, string $ip): array
    {
        if (!$db->inTransaction()) throw new \LogicException('Profile catalog requires an owning transaction.');
        // Serialize against catalog edits and checkout: reloading cannot race an insert.
        foreach ([Schema::TABLE_PRODUCTS, Schema::TABLE_PACKAGES, Schema::TABLE_PACKAGE_ITEMS, Schema::TABLE_LISTINGS] as $table) {
            $db->fetchAll('SELECT id FROM ' . Sql::table($schema, $table) . ' WITH (TABLOCKX,HOLDLOCK)');
        }
        $counts = ['products' => 0, 'packages' => 0, 'listings' => 0, 'skipped' => $plan['skipped']];
        $existingListings = $catalog->listings('webshop');
        foreach (['products' => 'product', 'packages' => 'package'] as $collection => $kind) {
            foreach ($plan[$collection] as $entry) {
                if ($kind === 'product') {
                    $existing = $catalog->productBySku($entry['sku']);
                } else {
                    $existing = $db->fetchOne('SELECT id FROM ' . Sql::table($schema, Schema::TABLE_PACKAGES) . ' WHERE code = :code', ['code' => $entry['code']]);
                }
                $created = $existing === null;
                $id = $created
                    ? ($kind === 'product' ? $catalog->saveProduct($entry) : $catalog->savePackage($entry, $entry['items']))
                    : (int)$existing['id'];
                if ($created) ++$counts[$collection];
                // A coincident SKU/code can be a manually maintained definition. Do not
                // automatically publish it or change its price/stock/activation.
                if (!$created) continue;
                $listed = false;
                foreach ($existingListings as $listing) {
                    if ($listing['target_kind'] === $kind && (int)$listing['target_id'] === $id) { $listed = true; break; }
                }
                if (!$listed) {
                    $quantity = $kind === 'package' ? GlobalItemCatalog::memberQuantity($entry['items']) : 1;
                    $total = $price * $quantity;
                    if ($total > 2000000000) throw new \DomainException('The profile base price multiplied by package quantity exceeds the listing price limit. Choose a lower base price.');
                    $listingId = $catalog->saveListing(['channel' => 'webshop', 'target_kind' => $kind, 'target_id' => $id,
                        'currency_code' => $currency, 'price' => $total, 'is_enabled' => true]);
                    $saved = $catalog->listing($listingId);
                    if (!$saved || (int)$saved['target_id'] !== $id || (int)$saved['price'] !== $total || $saved['currency_code'] !== $currency || empty($saved['is_enabled'])) {
                        throw new \DomainException('The new Webshop profile listing could not be verified. The catalog transaction will be rolled back.');
                    }
                    ++$counts['listings'];
                }
            }
        }
        Audit::record($db, $schema, $actor, $ip, 'WEBSHOP_PROFILE_CATALOG', 'catalog:webshop', [], $counts);
        return $counts;
    }
}