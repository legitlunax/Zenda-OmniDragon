<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Webshop;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Config\WebshopSettings;
use WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog;
use WebEngine\Backend\Commerce\Domain\Items\AncientType;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\WebshopSchema;

/**
 * Webshop Categorization & Dynamic Faceted Search Engine (WebshopCatalogService).
 *
 * Provides:
 *  - Hierarchical data-driven categories (`ZendaWeb_webshop_categories`) with slot_type, class_filter, and tier metadata.
 *  - Multi-facet search across dynamically resolved item names (`ItemCatalogService`), class compatibility masks,
 *    dynamic CommerceCore currencies, price bounds, tiers, and option capability flags (Excellent, Ancient, Socket, Harmony).
 *  - Standard pagination and sort orders (`price_asc`, `price_desc`, `popularity`, `release_date`).
 */
final class WebshopCatalogService
{
    private SqlConnectionInterface $db;
    private DatabaseAdapterInterface $adapter;
    private ItemCatalogService $catalog;
    private ItemTooltipService $tooltip;
    private string $schema;
    private bool $schemaReady = false;

    public function __construct(
        SqlConnectionInterface $db,
        DatabaseAdapterInterface $adapter,
        ItemCatalogService $catalog,
        ItemTooltipService $tooltip,
        string $schema = 'dbo'
    ) {
        Sql::identifier($schema);
        $this->db = $db;
        $this->adapter = $adapter;
        $this->catalog = $catalog;
        $this->tooltip = $tooltip;
        $this->schema = $schema;
    }

    /**
     * Read-only initialization. Schema installation and catalog adoption are explicit.
     */
    public function ensureInitialized(): void
    {
        // Reads never seed definitions, install schema or adopt legacy rows.
        $this->schemaReady = true;
    }

    /**
     * Seed the default catalogue, in this deployment's schema.
     *
     * The service owns the schema and the currency, so the seed lands in the
     * tables the store reads and is priced in the currency the store prices
     * in. The administration panel used to seed through the schema helper
     * directly, with no schema of its own and its own currency rule, so a
     * deployment whose schema is not dbo grew a second catalogue in dbo, and
     * which currency the catalogue was priced in depended on which screen
     * happened to run first.
     *
     * @param string|null $currencyCode the currency the operator chose, or null
     *   to use the one this deployment prices in
     * @return array{categories:int,items:int,packages:int}
     */
    public function seedDefaults(?string $currencyCode = null): array
    {
        throw new \DomainException('Create products and packages in the global Commerce Core catalog, then add Webshop listings. Legacy adoption is an explicit operation.');
    }

    /**
     * The currency the catalogue is seeded in.
     *
     * It is the store's own price currency, so the seeded items are priced in
     * the currency the store prices in. A currency the deployment did not
     * register is never used.
     */
    private function seedCurrencyCode(?string $requested): string
    {
        $currency = $this->resolveDefaultCurrencyCode() ?? $this->defaultCurrencyCode();
        if ($requested === null || trim($requested) === '') {
            return $currency;
        }
        $requested = strtoupper(trim($requested));
        return isset($this->availableCurrencies()[$requested]) ? $requested : $currency;
    }

    /**
     * Returns all active dynamic currencies registered in CommerceCore (zero hardcoded currencies).
     *
     * @return array<string,array{code:string,name:string,owner:string,database:string,table:string,column:string}>
     */
    public function activeCurrencies(): array
    {
        $active = [];
        foreach ($this->currencyCatalog()->active() as $code => $meta) {
            $active[$code] = [
                'code' => $meta['code'],
                'name' => $meta['name'],
                'owner' => $meta['owner'],
                'database' => $meta['database'],
                'table' => $meta['table'],
                'column' => $meta['column'],
            ];
        }
        return $active;
    }

    /**
     * Every currency this store may price in, as code => "Label (CODE)".
     *
     * The list comes from the Commerce Core Currencies page, which is the one
     * place a currency is declared. Native values and custom shop coins alike
     * are registered there, so a server with renamed or extra coins needs no
     * code change and the Webshop never keeps a second currency list.
     *
     * @return array<string,string>
     */
    public function availableCurrencies(): array
    {
        return $this->currencyCatalog()->choices();
    }

    /**
     * Currency a store should price in when no choice has been saved yet.
     *
     * The Commerce Core Currencies page names the store default. When it does
     * not, the first registered active currency is used; ZEN is the last
     * resort because it is a native MU currency present on every profile,
     * unlike optional shop coins.
     */
    public function defaultCurrencyCode(): string
    {
            $default = $this->currencyCatalog()->defaultCode();
            if ($default !== null) {
                return $default;
        }
        $first = array_key_first($this->availableCurrencies());
        return $first !== null ? (string)$first : 'ZEN';
    }

    /** Comma-separated codes for every currency the backend reports. */
    public function activeCurrencyCodes(): string
    {
        return $this->currencyCatalog()->activeCodes();
    }

    /**
     * The Commerce Core currency registry backing this store.
     *
     * The adapter exposes the same registry the Currencies page writes, so
     * the Webshop always prices in currencies the deployment registered.
     */
    private function currencyCatalog(): CurrencyCatalog
    {
        $definitions = $this->adapter->currencies()->definitions();
        return new CurrencyCatalog(is_array($definitions) ? $definitions : []);
    }

    /**
     * Returns both the hierarchical category tree and flat category list.
     *
     * @return array{tree:array<int,array>,flat:array<int,array>}
     */
    public function categories(bool $onlyEnabled = true): array
    {
        $this->ensureInitialized();
        $catTable = Sql::table($this->schema, WebshopSchema::TABLE_CATEGORIES);
        $where = $onlyEnabled ? ' WHERE is_enabled = 1' : '';
        $rows = $this->db->fetchAll(
            'SELECT id, parent_id, slug, name, description, icon, slot_type, item_group, class_filter, tier, sort_order, is_enabled '
            . 'FROM ' . $catTable . $where . ' ORDER BY sort_order ASC, id ASC'
        );

        $byId = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $byId[$id] = [
                'id' => $id,
                'parent_id' => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
                'slug' => (string)$row['slug'],
                'name' => (string)$row['name'],
                'description' => $row['description'] !== null ? (string)$row['description'] : null,
                'icon' => $row['icon'] !== null ? (string)$row['icon'] : null,
                'slot_type' => $row['slot_type'] !== null ? (int)$row['slot_type'] : null,
                'item_group' => $row['item_group'] !== null ? (int)$row['item_group'] : null,
                'class_filter' => (int)($row['class_filter'] ?? 0),
                'tier' => (int)($row['tier'] ?? 1),
                'sort_order' => (int)($row['sort_order'] ?? 0),
                'is_enabled' => (bool)$row['is_enabled'],
                'children' => [],
            ];
        }

        $tree = [];
        foreach ($byId as $id => &$node) {
            $pid = $node['parent_id'];
            if ($pid !== null && isset($byId[$pid])) {
                $byId[$pid]['children'][] = &$node;
            } else {
                $tree[] = &$node;
            }
        }
        unset($node);

        return [
            'tree' => $tree,
            'flat' => array_values($byId),
        ];
    }

    /**
     * Searches Webshop items with dynamic keyword matching, multi-facet filtering, sorting, and pagination.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array>,pagination:array{page:int,per_page:int,total:int,total_pages:int},currencies:array}
     */
    public function searchItems(array $filters = [], int $page = 1, int $perPage = 24): array
    {
        $this->ensureInitialized();
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $itemTable = (new WebshopListings($this->db, $this->schema))->source('product');
        $catTable = Sql::table($this->schema, WebshopSchema::TABLE_CATEGORIES);

        $where = empty($filters['include_disabled']) ? ['i.is_enabled = 1'] : ['1 = 1'];
        $params = [];

        // Category filter (supports parent category expansion)
        if (!empty($filters['category_id'])) {
            $catId = (int)$filters['category_id'];
            $childIds = $this->resolveCategoryTreeIds($catId);
            $placeholders = [];
            foreach ($childIds as $idx => $cid) {
                $key = 'cat_' . $idx;
                $placeholders[] = ':' . $key;
                $params[$key] = $cid;
            }
            $where[] = 'i.category_id IN (' . implode(', ', $placeholders) . ')';
        } elseif (!empty($filters['category_slug']) && is_string($filters['category_slug'])) {
            $catRow = $this->db->fetchOne('SELECT id FROM ' . $catTable . ' WHERE slug = :slug', ['slug' => trim($filters['category_slug'])]);
            if ($catRow !== null && isset($catRow['id'])) {
                $childIds = $this->resolveCategoryTreeIds((int)$catRow['id']);
                $placeholders = [];
                foreach ($childIds as $idx => $cid) {
                    $key = 'cat_' . $idx;
                    $placeholders[] = ':' . $key;
                    $params[$key] = $cid;
                }
                $where[] = 'i.category_id IN (' . implode(', ', $placeholders) . ')';
            } else {
                $where[] = '1 = 0';
            }
        }

        // Dynamic Currency filter
        if (!empty($filters['currency_code']) && is_string($filters['currency_code'])) {
            $where[] = 'i.currency_code = :currency_code';
            $params['currency_code'] = trim($filters['currency_code']);
        }

        // Price bounds
        if (isset($filters['min_price']) && $filters['min_price'] !== '' && is_numeric($filters['min_price'])) {
            $where[] = 'i.base_price >= :min_price';
            $params['min_price'] = max(0, (int)$filters['min_price']);
        }
        if (isset($filters['max_price']) && $filters['max_price'] !== '' && is_numeric($filters['max_price'])) {
            $where[] = 'i.base_price <= :max_price';
            $params['max_price'] = max(0, (int)$filters['max_price']);
        }

        // Item Tier filter
        if (!empty($filters['tier']) && is_numeric($filters['tier'])) {
            $where[] = 'i.tier = :tier';
            $params['tier'] = (int)$filters['tier'];
        }

        // Class compatibility mask filter
        if (!empty($filters['class_mask']) && is_numeric($filters['class_mask'])) {
            $where[] = '(i.class_mask = 0 OR (i.class_mask & :class_mask) <> 0)';
            $params['class_mask'] = (int)$filters['class_mask'];
        }

        // Option capability flag filters
        if (!empty($filters['excellent'])) {
            $where[] = 'i.max_exc_options > 0';
        }
        if (!empty($filters['ancient'])) {
            $where[] = 'i.allow_ancient = 1';
        }
        if (!empty($filters['socket'])) {
            $where[] = 'i.max_sockets > 0';
        }
        if (!empty($filters['harmony'])) {
            $where[] = 'i.allow_harmony = 1';
        }
        if (!empty($filters['option380'])) {
            $where[] = 'i.allow_option380 = 1';
        }
        if (!empty($filters['stackable'])) {
            $where[] = 'i.is_stackable = 1';
        }

        // Sort order resolution
        $sort = strtolower((string)($filters['sort'] ?? 'popularity'));
        switch ($sort) {
            case 'price_asc':
                $orderBy = 'i.base_price ASC, i.id ASC';
                break;
            case 'price_desc':
                $orderBy = 'i.base_price DESC, i.id DESC';
                break;
            case 'release_date':
            case 'newest':
                $orderBy = 'i.release_at DESC, i.id DESC';
                break;
            default:
                $orderBy = 'i.is_featured DESC, i.popularity DESC, i.sold_count DESC, i.id ASC';
                break;
        }

        $keyword = trim((string)($filters['q'] ?? $filters['keyword'] ?? ''));

        if ($keyword === '') {
            $countRow = $this->db->fetchOne(
                'SELECT COUNT(1) AS cnt '
                . 'FROM ' . $itemTable . ' i '
                . 'WHERE ' . implode(' AND ', $where),
                $params
            );
            $total = (int)($countRow['cnt'] ?? 0);
            $totalPages = max(1, (int)ceil($total / $perPage));
            $offset = ($page - 1) * $perPage;

            try {
                $pagedRows = $this->db->fetchAll(
                    'SELECT i.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon '
                    . 'FROM ' . $itemTable . ' i '
                    . 'LEFT JOIN ' . $catTable . ' c ON c.id = i.category_id '
                    . 'WHERE ' . implode(' AND ', $where)
                    . ' ORDER BY ' . $orderBy
                    . ' OFFSET ' . (int)$offset . ' ROWS FETCH NEXT ' . (int)$perPage . ' ROWS ONLY',
                    $params
                );
            } catch (\Throwable $fallbackEx) {
                $rows = $this->db->fetchAll(
                    'SELECT i.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon '
                    . 'FROM ' . $itemTable . ' i '
                    . 'LEFT JOIN ' . $catTable . ' c ON c.id = i.category_id '
                    . 'WHERE ' . implode(' AND ', $where)
                    . ' ORDER BY ' . $orderBy,
                    $params
                );
                $pagedRows = array_slice($rows, $offset, $perPage);
            }
        } else {
            $rows = $this->db->fetchAll(
                'SELECT i.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon '
                . 'FROM ' . $itemTable . ' i '
                . 'LEFT JOIN ' . $catTable . ' c ON c.id = i.category_id '
                . 'WHERE ' . implode(' AND ', $where)
                . ' ORDER BY ' . $orderBy,
                $params
            );

            $filteredRows = [];
            $rawKw = strtolower($keyword);
            $tokens = preg_split('/\s+/', $rawKw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $defNameCache = [];

            foreach ($rows as $row) {
                $title = (string)($row['title'] ?? $row['name'] ?? '');
                $sku = (string)($row['sku'] ?? '');
                $catName = (string)($row['category_name'] ?? '');
                $group = (int)($row['item_group'] ?? -1);
                $index = (int)($row['item_index'] ?? -1);
                $defName = '';
                if ($group >= 0 && $index >= 0) {
                    $defKey = $group . ':' . $index;
                    if (!isset($defNameCache[$defKey])) {
                        $def = $this->catalog->definition($group, $index);
                        $defNameCache[$defKey] = (string)($def['name'] ?? '');
                    }
                    $defName = $defNameCache[$defKey];
                }

                $haystack = strtolower($title . ' ' . $sku . ' ' . $catName . ' ' . $defName);

                if (strpos($haystack, $rawKw) !== false) {
                    $filteredRows[] = $row;
                    continue;
                }

                $allMatched = true;
                foreach ($tokens as $tok) {
                    $tokStemmed = (strlen($tok) > 3 && substr($tok, -1) === 's') ? substr($tok, 0, -1) : $tok;
                    if (strpos($haystack, $tok) === false && strpos($haystack, $tokStemmed) === false) {
                        $allMatched = false;
                        break;
                    }
                }
                if ($allMatched) {
                    $filteredRows[] = $row;
                }
            }

            $total = count($filteredRows);
            $totalPages = max(1, (int)ceil($total / $perPage));
            $offset = ($page - 1) * $perPage;
            $pagedRows = array_slice($filteredRows, $offset, $perPage);
        }

        $currencies = $this->activeCurrencies();
        $pagedItems = [];
        foreach ($pagedRows as $row) {
            $pagedItems[] = $this->formatCatalogRow($row, $currencies);
        }

        return [
            'items' => array_values($pagedItems),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
            'currencies' => array_values($currencies),
        ];
    }

    /**
     * Fetches a single Webshop catalog item by ID or SKU.
     */
    public function getItemById(int $itemId, bool $includeDisabled = false): ?array
    {
        $this->ensureInitialized();
        $itemTable = (new WebshopListings($this->db, $this->schema))->source('product');
        $catTable = Sql::table($this->schema, WebshopSchema::TABLE_CATEGORIES);

        $where = $includeDisabled ? 'i.id = :id' : 'i.id = :id AND i.is_enabled = 1';
        $row = $this->db->fetchOne(
            'SELECT i.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon '
            . 'FROM ' . $itemTable . ' i '
            . 'LEFT JOIN ' . $catTable . ' c ON c.id = i.category_id '
            . 'WHERE ' . $where,
            ['id' => $itemId]
        );
        if ($row === null) {
            return null;
        }
        return $this->formatCatalogRow($row, $this->activeCurrencies());
    }

    /**
     * Formats and enriches a raw `ZendaWeb_webshop_items` row with dynamic item definitions and tooltip preview.
     */
    public function formatCatalogRow(array $row, ?array $currencies = null): array
    {
        $currencies = $currencies ?? $this->activeCurrencies();
        $group = (int)$row['item_group'];
        $index = (int)$row['item_index'];
        $def = $this->catalog->definition($group, $index);

        $dynamicName = (string)($row['title'] ?? $def['name'] ?? ('Item (' . $group . ',' . $index . ')'));
        $width = max(1, (int)($def['width'] ?? 1));
        $height = max(1, (int)($def['height'] ?? 1));
        $baseDur = (int)($row['default_durability'] ?? $def['max_durability'] ?? 255);
        $minLevel = (int)($row['min_level'] ?? 0);

        $stackSizes = json_decode((string)($row['stack_sizes'] ?? '[1]'), true);
        if (!is_array($stackSizes) || $stackSizes === []) {
            $stackSizes = [1];
        }
        $pricingRules = json_decode((string)($row['pricing_rules'] ?? '{}'), true);
        if (!is_array($pricingRules)) {
            $pricingRules = [];
        }

        $currencyCode = (string)$row['currency_code'];
        $currencyMeta = $currencies[$currencyCode] ?? [
            'code' => $currencyCode,
            'name' => $currencyCode,
        ];

        $maxLevel = (int)($row['max_level'] ?? 15);
        $maxAdditional = (int)($row['max_additional'] ?? 7);
        $maxAddSteps = $maxAdditional > 7 ? min(7, intdiv($maxAdditional, 4)) : min(7, $maxAdditional);
        $allowSkill = !empty($row['allow_skill']);
        $allowLuck = !empty($row['allow_luck']);
        $maxExc = (int)($row['max_exc_options'] ?? 6);
        $allowedExcMask = (int)($row['allowed_exc_mask'] ?? 63);
        $allowAncient = !empty($row['allow_ancient']);
        $allowHarmony = !empty($row['allow_harmony']);
        $allow380 = !empty($row['allow_option380']);
        $maxSockets = (int)($row['max_sockets'] ?? 0);

        $sale = SaleConfiguration::defaults($row);
        $saleLevel = $sale['level'];
        if (isset($sale['stack_size'])) $baseDur = $sale['stack_size'];
        $excMask = $sale['excellent'];
        $pickedExc = substr_count(decbin($excMask), '1');
        $defaultTooltip = $this->tooltip->buildPayload(array_replace($sale, [
            'name'=>$dynamicName, 'width'=>$width, 'height'=>$height, 'durability'=>$baseDur, 'is_stackable'=>!empty($row['is_stackable']),
        ]));

        $globalRules = $this->globalPricingRules();
        $mergedRules = array_merge($globalRules, $pricingRules);

        $modifiers = [];
        $billableLevels = max(0, $saleLevel - $minLevel);
        if ($billableLevels > 0 && ($mergedRules['level_weight'] ?? 0) > 0) {
            $modifiers['level'] = $billableLevels * (int)$mergedRules['level_weight'];
        }
        if ($pickedExc > 0 && ($mergedRules['exc_option_weight'] ?? 0) > 0) {
            $modifiers['excellent'] = $pickedExc * (int)$mergedRules['exc_option_weight'];
        }
        if (($sale['stack_size'] ?? 1) > 1 && isset($mergedRules['stack_unit_price'])) {
            $modifiers['stack_quantity'] = max(0, $sale['stack_size'] * max(0, (int)$mergedRules['stack_unit_price']) - (int)$row['base_price']);
        }

        $subtotal = (int)$row['base_price'] + array_sum($modifiers);
        $discountPct = (int)($mergedRules['discount_percent'] ?? 0);
        $calculatedPrice = $subtotal;
        if ($discountPct > 0) {
            $discountAmount = (int)round(($subtotal * $discountPct) / 100);
            $calculatedPrice = max(0, $subtotal - $discountAmount);
        }

        $stockLimit = isset($row['stock_limit']) && $row['stock_limit'] !== null ? (int)$row['stock_limit'] : null;
        $soldCount = (int)($row['sold_count'] ?? 0);
        $inStock = $stockLimit === null || $soldCount < $stockLimit;

        return [
            'id' => (int)$row['id'],
            'category_id' => (int)$row['category_id'],
            'category_name' => $row['category_name'] ?? null,
            'category_slug' => $row['category_slug'] ?? null,
            'category_icon' => $row['category_icon'] ?? null,
            'sku' => (string)$row['sku'],
            'name' => $dynamicName,
            'item_group' => $group,
            'item_index' => $index,
            'width' => $width,
            'height' => $height,
            'slot' => isset($def['slot']) ? (int)$def['slot'] : -1,
            'image' => \WebEngine\Backend\Commerce\Domain\Market\MarketService::resolveItemImage($group, $index, $saleLevel),
            'image_asset' => ItemImageResolver::deploymentDefault()->asset($group, $index),
            'currency_code' => $currencyCode,
            'currency_name' => $currencyMeta['name'],
            'base_price' => (int)$row['base_price'],
            'calculated_price' => $calculatedPrice,
            'current_price' => $calculatedPrice,
            'price_modifiers' => $modifiers,
            'tier' => (int)($row['tier'] ?? 1),
            'class_mask' => (int)($row['class_mask'] ?? 0),
            'limits' => [
                'min_level' => $minLevel,
                'max_level' => $maxLevel,
                'max_additional' => $maxAdditional,
                'allow_skill' => $allowSkill,
                'allow_luck' => $allowLuck,
                'min_exc_options' => (int)($row['min_exc_options'] ?? 0),
                'max_exc_options' => $maxExc,
                'allowed_exc_mask' => $allowedExcMask,
                'allow_ancient' => $allowAncient,
                'allow_harmony' => $allowHarmony,
                'allow_option380' => $allow380,
                'max_sockets' => $maxSockets,
                'is_stackable' => !empty($row['is_stackable']),
                'default_durability' => $baseDur,
                'stack_sizes' => array_values(array_map('intval', $stackSizes)),
            ],
            'pricing_rules' => $pricingRules,
            'stock' => [
                'limit' => $stockLimit,
                'sold' => $soldCount,
                'remaining' => $stockLimit !== null ? max(0, $stockLimit - $soldCount) : null,
                'in_stock' => $inStock,
            ],
            'popularity' => (int)($row['popularity'] ?? 0),
            'is_featured' => !empty($row['is_featured']),
            'is_enabled' => !empty($row['is_enabled']),
            'is_bundle' => false,
            'allow_custom' => $minLevel !== $maxLevel || $maxAdditional > 0 || $maxExc > 0 || $allowSkill || $allowLuck || $allowAncient || $allowHarmony || $allow380 || $maxSockets > 0 || (!empty($row['is_stackable']) && count($stackSizes) > 1),
            'sale_options' => $sale,
            'title' => $dynamicName,
            'quality' => (string)($defaultTooltip['rarity'] ?? 'normal'),
            'details' => [
                'quality' => (string)($defaultTooltip['rarity'] ?? 'normal'),
                'full_name' => $dynamicName,
            ],
            'tooltip' => $defaultTooltip,
            'tooltip_html' => (string)($defaultTooltip['html'] ?? ''),
            'raw' => $row,
        ];
    }

    /**
     * @return int[]
     */
    private function resolveCategoryTreeIds(int $rootCategoryId): array
    {
        $catTable = Sql::table($this->schema, WebshopSchema::TABLE_CATEGORIES);
        $rows = $this->db->fetchAll('SELECT id, parent_id FROM ' . $catTable . ' WHERE is_enabled = 1');
        $childrenByParent = [];
        foreach ($rows as $r) {
            $pid = $r['parent_id'] !== null ? (int)$r['parent_id'] : 0;
            $childrenByParent[$pid][] = (int)$r['id'];
        }

        $result = [$rootCategoryId];
        $queue = [$rootCategoryId];
        while ($queue !== []) {
            $curr = array_shift($queue);
            foreach ($childrenByParent[$curr] ?? [] as $childId) {
                if (!in_array($childId, $result, true)) {
                    $result[] = $childId;
                    $queue[] = $childId;
                }
            }
        }
        return $result;
    }

    /**
     * Returns aggregate catalog statistics for AdminCP dashboard.
     *
     * @return array{categories:int,items:int,packages:int,orders:int,revenue:array<int,array>}
     */
    public function stats(): array
    {
        $this->ensureInitialized();
        $catTable = Sql::table($this->schema, WebshopSchema::TABLE_CATEGORIES);
        $itemTable = (new WebshopListings($this->db, $this->schema))->source('product');
        $pkgTable = (new WebshopListings($this->db, $this->schema))->source('package');
        $ordersTable = Sql::table($this->schema, WebshopSchema::TABLE_ORDERS_LOG);

        $catCount = (int)($this->db->fetchOne('SELECT COUNT(1) AS cnt FROM ' . $catTable)['cnt'] ?? 0);
        $itemCount = (int)($this->db->fetchOne('SELECT COUNT(1) AS cnt FROM ' . $itemTable . ' counted')['cnt'] ?? 0);
        $pkgCount = (int)($this->db->fetchOne('SELECT COUNT(1) AS cnt FROM ' . $pkgTable . ' counted')['cnt'] ?? 0);
        $orderCount = (int)($this->db->fetchOne('SELECT COUNT(1) AS cnt FROM ' . $ordersTable)['cnt'] ?? 0);

        $revenueRows = $this->db->fetchAll('SELECT currency_code, SUM(total_price) AS total_revenue, COUNT(1) AS order_count FROM ' . $ordersTable . ' GROUP BY currency_code');

        return [
            'categories' => $catCount,
            'items' => $itemCount,
            'packages' => $pkgCount,
            'orders' => $orderCount,
            'revenue' => $revenueRows,
        ];
    }

    /**
     * Creates or updates a Webshop category.
     */
    public function saveCategory(array $data): int
    {
        $this->ensureInitialized();
        $catTable = Sql::table($this->schema, WebshopSchema::TABLE_CATEGORIES);
        $id = !empty($data['id']) ? (int)$data['id'] : 0;
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            throw new \DomainException('Category name is required.');
        }
        $slug = trim((string)($data['slug'] ?? ''));
        if ($slug === '') {
            $slug = strtolower((string)preg_replace('/[^a-zA-Z0-9_-]+/', '-', $name));
        }
        $slotType = isset($data['slot_type']) && $data['slot_type'] !== '' ? (int)$data['slot_type'] : null;
        $classFilter = (int)($data['class_filter'] ?? 0);
        $tier = max(1, (int)($data['tier'] ?? 1));
        $sortOrder = (int)($data['sort_order'] ?? 0);
        $isEnabled = !empty($data['is_enabled']) ? 1 : 0;
        $description = !empty($data['description']) ? trim((string)$data['description']) : null;
        $icon = !empty($data['icon']) ? trim((string)$data['icon']) : null;

        if ($id > 0) {
            $this->db->execute(
                'UPDATE ' . $catTable . ' SET name = :name, slug = :slug, description = :desc, icon = :icon, '
                . 'slot_type = :slot, class_filter = :cls, tier = :tier, sort_order = :sort, is_enabled = :enabled '
                . 'WHERE id = :id',
                [
                    'name' => $name,
                    'slug' => $slug,
                    'desc' => $description,
                    'icon' => $icon,
                    'slot' => $slotType,
                    'cls' => $classFilter,
                    'tier' => $tier,
                    'sort' => $sortOrder,
                    'enabled' => $isEnabled,
                    'id' => $id,
                ]
            );
            return $id;
        }

        $this->db->execute(
            'INSERT INTO ' . $catTable . ' (parent_id, slug, name, description, icon, slot_type, item_group, class_filter, tier, sort_order, is_enabled) '
            . 'VALUES (NULL, :slug, :name, :desc, :icon, :slot, NULL, :cls, :tier, :sort, :enabled)',
            [
                'slug' => $slug,
                'name' => $name,
                'desc' => $description,
                'icon' => $icon,
                'slot' => $slotType,
                'cls' => $classFilter,
                'tier' => $tier,
                'sort' => $sortOrder,
                'enabled' => $isEnabled,
            ]
        );
        $row = $this->db->fetchOne('SELECT TOP 1 id FROM ' . $catTable . ' WHERE slug = :slug ORDER BY id DESC', ['slug' => $slug]);
        return (int)($row['id'] ?? 0);
    }

    public function toggleCategory(int $id, bool $enabled): void
    {
        $this->ensureInitialized();
        $catTable = Sql::table($this->schema, WebshopSchema::TABLE_CATEGORIES);
        $this->db->execute('UPDATE ' . $catTable . ' SET is_enabled = :en WHERE id = :id', [
            'en' => $enabled ? 1 : 0,
            'id' => $id,
        ]);
    }

    public function deleteCategory(int $id): bool
    {
        $this->ensureInitialized();
        $catTable = Sql::table($this->schema, WebshopSchema::TABLE_CATEGORIES);
        return $this->db->execute('DELETE FROM ' . $catTable . ' WHERE id = :id', ['id' => $id]) > 0;
    }

    /**
     * Creates or updates a Webshop catalog item.
     */
    public function saveItem(array $data): int
    {
        throw new \DomainException('Webshop cannot define products. Edit Products in the global Commerce Core catalog and manage its Webshop listing.');
    }

    public function toggleItem(int $id, bool $enabled): void
    {
        (new WebshopListings($this->db, $this->schema))->setEnabled('product', $id, $enabled);
    }

    public function deleteItem(int $id): bool
    {
        // Removal is reversible; listing identity, sales and receipts survive re-add.
        (new WebshopListings($this->db, $this->schema))->setEnabled('product', $id, false);
        return true;
    }

    private function resolveDefaultCurrencyCode(): ?string
    {
            // The store's own price currency comes first. The Currencies page
            // can mark one enabled currency as the default, and a catalogue
            // priced in a different currency than the store is a catalogue
            // nobody can sell from.
            $default = $this->currencyCatalog()->defaultCode();
            if ($default !== null) {
                return $default;
        }
        $all = $this->adapter->currencies()->definitions();
        if ($all !== []) {
            return (string)array_key_first($all);
        }
        return $this->defaultCurrencyCode();
    }

    /**
     * Resolves default pricing rules from config/modules/webshop.xml or defaults.
     *
     * @return array<string,int>
     */
    private function globalPricingRules(): array
    {
        $defaults = WebshopSettings::read(WebshopSettings::path());
        return [
            'level_weight' => max(0, (int)$defaults['maker_pricing_level']),
            'additional_weight' => max(0, (int)$defaults['maker_pricing_additional']),
            'skill_price' => max(0, (int)$defaults['maker_pricing_skill']),
            'luck_price' => max(0, (int)$defaults['maker_pricing_luck']),
            'exc_option_weight' => max(0, (int)$defaults['maker_pricing_exc']),
            'ancient_tier1_price' => max(0, (int)$defaults['maker_pricing_ancient_tier1']),
            'ancient_tier2_price' => max(0, (int)$defaults['maker_pricing_ancient_tier2']),
            'harmony_price' => max(0, (int)$defaults['maker_pricing_harmony']),
            'option380_price' => max(0, (int)$defaults['maker_pricing_option380']),
            'socket_slot_weight' => max(0, (int)$defaults['maker_pricing_socket']),
            'discount_percent' => max(0, min(90, (int)$defaults['global_discount_percent'])),
        ];
    }
}
