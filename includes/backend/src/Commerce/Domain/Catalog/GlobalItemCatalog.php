<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Catalog;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Items\AncientType;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\CatalogRepository;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\GlobalCatalogSchema as Schema;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/**
 * The one catalog every commerce channel sells from.
 *
 * A product is the canonical definition of a sellable item: its game group and
 * index, the options it may carry and the limits a buyer may not cross. It has
 * no price and no owner.
 *
 * A package is a bundle of products and raw items.
 *
 * A listing is one channel offering one product or package at one price. That
 * is the only thing a channel owns, which is why the webshop, the VIP store,
 * community rewards, gift codes and the lottery can offer the same item at
 * different prices without duplicating a single definition.
 */
final class GlobalItemCatalog
{
    private SqlConnectionInterface $db;
    private string $schema;
    private ItemCatalogService $items;
    /** Whether the product table carries the columns version 005 added. */
    private ?bool $constraintsReady = null;

    public function __construct(SqlConnectionInterface $db, string $schema = 'dbo', ?ItemCatalogService $items = null)
    {
        $this->db = $db;
        $this->schema = $schema;
        Sql::identifier($schema);
        $this->items = $items ?? new ItemCatalogService(new CatalogRepository($db, $schema));
    }

    private function table(string $name): string { return Sql::table($this->schema, $name); }

    /** Whether the global catalog has been installed on this deployment. */
    public function installed(): bool
    {
        if ($this->db->driver() === 'synthetic') return true;
        foreach ([Schema::TABLE_PRODUCTS, Schema::TABLE_PACKAGES, Schema::TABLE_PACKAGE_ITEMS, Schema::TABLE_LISTINGS] as $name) {
            $row = $this->db->fetchOne("SELECT OBJECT_ID(:name,'U') AS object_id", ['name' => $this->schema . '.' . $name]);
            if (empty($row['object_id'])) return false;
        }
        return true;
    }

    private function ready(): void
    {
        if (!$this->installed()) {
            throw new \DomainException('The global item catalog is not installed. Apply the Commerce Core migrations first.');
        }
        if (!$this->constraintsReady()) {
            throw new \DomainException(
                'The global item catalog is missing the excellent options constraint. '
                . 'Apply the Commerce Core migration 005 before using the catalogue.'
            );
        }
    }

    /**
     * Whether the product table carries the columns version 005 added.
     *
     * The catalogue writes those columns on every product save, so a
     * deployment that has not applied the migration is told exactly what to
     * do instead of failing on a column name.
     */
    private function constraintsReady(): bool
    {
        if ($this->db->driver() === 'synthetic') return true;
        if ($this->constraintsReady !== null) return $this->constraintsReady;
        $row = $this->db->fetchOne(
            "SELECT COL_LENGTH(:name, 'min_exc_options') AS min_exc, "
            . "COL_LENGTH(:name, 'max_exc_options') AS max_exc, "
            . "COL_LENGTH(:name, 'allowed_exc_mask') AS exc_mask",
            ['name' => $this->schema . '.' . Schema::TABLE_PRODUCTS]
        );
        $this->constraintsReady = !empty($row['min_exc'])
            && !empty($row['max_exc'])
            && !empty($row['exc_mask']);
        return $this->constraintsReady;
    }

    // ---------------------------------------------------------------- products

    /** Products matching a filter, capped so a page can never exhaust memory. */
    public function products(array $filters = [], int $limit = 200): array
    {
        $this->ready();
        $limit = max(1, min(1000, $limit));
        [$where, $params] = $this->productFilter($filters);
        $sql = 'SELECT TOP (' . $limit . ') * FROM ' . $this->table(Schema::TABLE_PRODUCTS)
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY title, id';
        return array_map([self::class, 'hydrateProduct'], $this->db->fetchAll($sql, $params));
    }

    /**
     * One page of products, with the total the same filter matched.
     *
     * A list that shows twenty of two hundred products has to say so. The
     * count is taken from the filter the rows were read with, so a search
     * never presents a capped page as the whole catalogue.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,pages:int}
     */
    public function productPage(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $this->ready();
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        [$where, $params] = $this->productFilter($filters);
        $total = $this->countRows(Schema::TABLE_PRODUCTS, $where, $params);
        $offset = ($page - 1) * $perPage;
        $sql = 'SELECT * FROM ' . $this->table(Schema::TABLE_PRODUCTS)
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY title, id OFFSET ' . $offset . ' ROWS FETCH NEXT ' . $perPage . ' ROWS ONLY';
        $items = array_map([self::class, 'hydrateProduct'], $this->db->fetchAll($sql, $params));
        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => (int)ceil($total / $perPage),
        ];
    }

    /**
     * The item groups that actually hold a product, for the filter.
     *
     * @return array<int,int>
     */
    public function productGroups(): array
    {
        $this->ready();
        $rows = $this->db->fetchAll('SELECT DISTINCT item_group FROM ' . $this->table(Schema::TABLE_PRODUCTS) . ' ORDER BY item_group');
        $groups = [];
        foreach ($rows as $row) {
            $group = (int)($row['item_group'] ?? 0);
            if ($group >= 0 && $group <= 31 && !in_array($group, $groups, true)) $groups[] = $group;
        }
        return $groups;
    }

    /**
     * The WHERE clause one product filter stands for.
     *
     * @return array{0:array<int,string>,1:array<string,mixed>}
     */
    private function productFilter(array $filters): array
    {
        $where = [];
        $params = [];
        if (array_key_exists('enabled', $filters) && $filters['enabled'] !== null) {
            $where[] = 'is_enabled = :enabled';
            $params['enabled'] = $filters['enabled'] ? 1 : 0;
        }
        if (isset($filters['group']) && $filters['group'] !== '') {
            $where[] = 'item_group = :grp';
            $params['grp'] = (int)$filters['group'];
        }
        if (isset($filters['index']) && $filters['index'] !== '') {
            $where[] = 'item_index = :idx';
            $params['idx'] = (int)$filters['index'];
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $where[] = '(title LIKE :search OR sku LIKE :search)';
            $params['search'] = '%' . str_replace(['%', '_'], ['', ''], (string)$filters['search']) . '%';
        }
        return [$where, $params];
    }

    /**
     * How many rows one filter matches.
     *
     * @param array<int,string> $where
     * @param array<string,mixed> $params
     */
    private function countRows(string $table, array $where, array $params): int
    {
        $row = $this->db->fetchOne(
            'SELECT COUNT(*) AS total FROM ' . $this->table($table)
            . ($where ? ' WHERE ' . implode(' AND ', $where) : ''),
            $params
        );
        return is_array($row) ? (int)($row['total'] ?? 0) : 0;
    }

    /** One product by identifier. */
    public function product(int $id): ?array
    {
        $this->ready();
        if ($id < 1) return null;
        $row = $this->db->fetchOne('SELECT * FROM ' . $this->table(Schema::TABLE_PRODUCTS) . ($this->db->inTransaction() ? ' WITH (HOLDLOCK)' : '') . ' WHERE id = :id', ['id' => $id]);
        return $row ? self::hydrateProduct($row) : null;
    }

    /** One product by its stable SKU. */
    public function productBySku(string $sku): ?array
    {
        $this->ready();
        Sql::text($sku, 64, 'product SKU');
        $row = $this->db->fetchOne('SELECT * FROM ' . $this->table(Schema::TABLE_PRODUCTS) . ' WHERE sku = :sku', ['sku' => $sku]);
        return $row ? self::hydrateProduct($row) : null;
    }

    /** Create or update one product. Returns its identifier. */
    public function saveProduct(array $data, ?int $id = null): int
    {
        $this->ready();
        $id = $id ?? (isset($data['id']) ? (int)$data['id'] : 0);
        if ($id > 0) {
            $existing = $this->product($id);
            if ($existing === null) throw new \DomainException('That product no longer exists.');
            foreach (['max_additional', 'stack_sizes'] as $key) {
                if (!array_key_exists($key, $data) && array_key_exists($key, $existing)) $data[$key] = $existing[$key];
            }
        }
        $fields = $this->productInput($data);
        return $this->atomic(function () use ($fields, $id): int {
            $table = $this->table(Schema::TABLE_PRODUCTS);
            if ($id > 0) {
                $assignments = [];
                $params = ['id' => $id];
                foreach ($fields as $column => $value) {
                    $assignments[] = $column . ' = :' . $column;
                    $params[$column] = $value;
                }
                $params['updated_at'] = $this->now();
                $assignments[] = 'updated_at = :updated_at';
                if ($this->db->execute('UPDATE ' . $table . ' SET ' . implode(', ', $assignments) . ' WHERE id = :id', $params) < 1) {
                    throw new \DomainException('That product no longer exists.');
                }
                return $id;
            }
            $columns = array_keys($fields);
            $names = array_map(static function (string $c): string { return ':' . $c; }, $columns);
            return $this->insertIdentity(
                'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ', created_at, updated_at) VALUES ('
                . implode(', ', $names) . ', :created_at, :updated_at)',
                $fields + ['created_at' => $this->now(), 'updated_at' => $this->now()]
            );
        });
    }

    /** Open or close one product. */
    public function setProductEnabled(int $id, bool $enabled): void
    {
        $this->ready();
        $this->db->execute(
            'UPDATE ' . $this->table(Schema::TABLE_PRODUCTS) . ' SET is_enabled = :enabled, updated_at = :now WHERE id = :id',
            ['enabled' => $enabled ? 1 : 0, 'now' => $this->now(), 'id' => $id]
        );
        if ($this->product($id) === null) throw new \DomainException('That product no longer exists.');
    }

    /** Permanently remove an unused definition without orphaning channel references. */
    public function deleteProduct(int $id): void
    {
        $this->deleteDefinition('product', $id);
    }

    public function deletePackage(int $id): void
    {
        $this->deleteDefinition('package', $id);
    }

    /** Clear configured offers and definitions only; historical snapshots remain intact. */
    public function clearConfiguredCatalog(): array
    {
        $this->ready();
        return $this->atomic(function (): array {
            // Hold all catalog tables against concurrent editors until the owning transaction commits.
            foreach ([Schema::TABLE_PRODUCTS, Schema::TABLE_PACKAGES, Schema::TABLE_PACKAGE_ITEMS, Schema::TABLE_LISTINGS] as $name) {
                $this->db->fetchOne('SELECT COUNT_BIG(*) AS total FROM ' . $this->table($name) . ' WITH (TABLOCKX,HOLDLOCK)');
            }
            $map = 'ZendaWeb_core_legacy_webshop_map';
            $installed = $this->db->fetchOne("SELECT OBJECT_ID(:name,'U') AS object_id", ['name'=>$this->schema . '.' . $map]);
            if (!empty($installed['object_id'])) $this->db->execute('DELETE FROM ' . $this->table($map));
            $counts = [];
            foreach (['listings'=>Schema::TABLE_LISTINGS, 'package_members'=>Schema::TABLE_PACKAGE_ITEMS,
                'packages'=>Schema::TABLE_PACKAGES, 'products'=>Schema::TABLE_PRODUCTS] as $kind=>$table) {
                $counts[$kind] = $this->db->execute('DELETE FROM ' . $this->table($table));
            }
            return $counts;
        });
    }

    private function deleteDefinition(string $kind, int $id): void
    {
        if ($id < 1) throw new \DomainException('Choose a valid ' . $kind . ' ID.');
        $this->ready();
        $this->atomic(function () use ($kind, $id): void {
            $table = $this->table(Schema::targetTable($kind));
            $row = $this->db->fetchOne('SELECT id FROM ' . $table . ' WITH (UPDLOCK,HOLDLOCK) WHERE id = :id', ['id' => $id]);
            if ($row === null) throw new \DomainException('That ' . $kind . ' no longer exists.');
            $listing = $this->db->fetchOne(
                'SELECT TOP 1 id FROM ' . $this->table(Schema::TABLE_LISTINGS)
                . ' WITH (UPDLOCK,HOLDLOCK) WHERE target_kind = :kind AND target_id = :id',
                ['kind' => $kind, 'id' => $id]
            );
            if ($listing !== null) {
                throw new \DomainException('This ' . $kind . ' has channel listings and cannot be deleted. Disable it instead to preserve listing and purchase references.');
            }
            if ($kind === 'product') {
                $member = $this->db->fetchOne(
                    'SELECT TOP 1 id FROM ' . $this->table(Schema::TABLE_PACKAGE_ITEMS)
                    . ' WITH (UPDLOCK,HOLDLOCK) WHERE product_id = :id', ['id' => $id]
                );
                if ($member !== null) throw new \DomainException('This product belongs to a package. Remove it from the package before deleting it, or disable it instead.');
            } else {
                $this->db->execute('DELETE FROM ' . $this->table(Schema::TABLE_PACKAGE_ITEMS) . ' WHERE package_id = :id', ['id' => $id]);
            }
            if ($this->db->execute('DELETE FROM ' . $table . ' WHERE id = :id', ['id' => $id]) !== 1) {
                throw new \DomainException('That ' . $kind . ' could not be deleted.');
            }
        });
    }

    // --------------------------------------------------------------- packages

    /** Packages with their members resolved into full item definitions. */
    public function packages(bool $enabledOnly = false): array
    {
        $this->ready();
        $sql = 'SELECT * FROM ' . $this->table(Schema::TABLE_PACKAGES)
            . ($enabledOnly ? ' WHERE is_enabled = 1' : '') . ' ORDER BY name, id';
        $rows = $this->db->fetchAll($sql);
        $members = $this->packageMembers();
        $result = [];
        foreach ($rows as $row) {
            $package = self::hydratePackage($row);
            $package['items'] = $members[(int)$package['id']] ?? [];
            $package['item_count'] = count($package['items']);
            $package['total_quantity'] = self::memberQuantity($package['items']);
            $result[] = $package;
        }
        return $result;
    }

    /**
     * One page of packages, with the total the same filter matched.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,pages:int}
     */
    public function packagePage(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $this->ready();
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $where = [];
        $params = [];
        if (array_key_exists('enabled', $filters) && $filters['enabled'] !== null) {
            $where[] = 'is_enabled = :enabled';
            $params['enabled'] = $filters['enabled'] ? 1 : 0;
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $where[] = '(name LIKE :search OR code LIKE :search)';
            $params['search'] = '%' . str_replace(['%', '_'], ['', ''], (string)$filters['search']) . '%';
        }
        $total = $this->countRows(Schema::TABLE_PACKAGES, $where, $params);
        $offset = ($page - 1) * $perPage;
        $sql = 'SELECT * FROM ' . $this->table(Schema::TABLE_PACKAGES)
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY name, id OFFSET ' . $offset . ' ROWS FETCH NEXT ' . $perPage . ' ROWS ONLY';
        $rows = $this->db->fetchAll($sql, $params);
        $members = $this->packageMembers();
        $items = [];
        foreach ($rows as $row) {
            $package = self::hydratePackage($row);
            $package['items'] = $members[(int)$package['id']] ?? [];
            $package['item_count'] = count($package['items']);
            $package['total_quantity'] = self::memberQuantity($package['items']);
            $items[] = $package;
        }
        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => (int)ceil($total / $perPage),
        ];
    }

    /** One package with its members resolved. */
    public function package(int $id): ?array
    {
        $this->ready();
        if ($id < 1) return null;
        $row = $this->db->fetchOne('SELECT * FROM ' . $this->table(Schema::TABLE_PACKAGES) . ' WHERE id = :id', ['id' => $id]);
        if ($row === null) return null;
        $package = self::hydratePackage($row);
        $members = $this->packageMembers();
        $package['items'] = $members[$id] ?? [];
        $package['item_count'] = count($package['items']);
        $package['total_quantity'] = self::memberQuantity($package['items']);
        return $package;
    }

    /**
     * How many items a package delivers, as opposed to how many rows it has.
     *
     * Three members with quantities 2, 3 and 1 are three members and six
     * items, and the panel has to be able to say both.
     *
     * @param array<int,array<string,mixed>> $members
     */
    public static function memberQuantity(array $members): int
    {
        $total = 0;
        foreach ($members as $member) {
            if (!is_array($member)) continue;
            $total += max(0, (int)($member['quantity'] ?? 0));
        }
        return $total;
    }

    /** Every package member, grouped by package identifier. */
    public function packageMembers(): array
    {
        $this->ready();
        $rows = $this->db->fetchAll(
            'SELECT i.*, p.item_group AS p_group, p.item_index AS p_index, p.item_level AS p_level,
                    p.item_additional AS p_additional, p.item_skill AS p_skill, p.item_luck AS p_luck,
                    p.item_excellent AS p_excellent, p.item_ancient AS p_ancient, p.item_harmony AS p_harmony,
                    p.item_option380 AS p_option380, p.item_sockets AS p_sockets, p.item_durability AS p_durability,
                    p.sku AS p_sku, p.title AS p_title
             FROM ' . $this->table(Schema::TABLE_PACKAGE_ITEMS) . ' i' . ($this->db->inTransaction() ? ' WITH (HOLDLOCK)' : '') . '
             LEFT JOIN ' . $this->table(Schema::TABLE_PRODUCTS) . ' p' . ($this->db->inTransaction() ? ' WITH (HOLDLOCK)' : '') . ' ON p.id = i.product_id
             ORDER BY i.package_id, i.sort_order, i.id'
        );
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(int)$row['package_id']][] = $this->resolveMember($row);
        }
        return $grouped;
    }

    /**
     * A member resolves to its product when it has one, and to its own columns
     * otherwise. A product reference therefore always wins over a stale copy of
     * the item, which is what keeps a package honest as products change.
     */
    private function resolveMember(array $row): array
    {
        $fromProduct = $row['product_id'] !== null && $row['product_id'] !== '';
        $pick = static function (string $key, string $productKey) use ($fromProduct, $row) {
            if (!$fromProduct || $row[$productKey] === null) return $row[$key];
            return $row[$productKey];
        };
        $durability = $pick('item_durability', 'p_durability');
        return [
            'product_id' => $row['product_id'] !== null ? (int)$row['product_id'] : null,
            'sku' => $fromProduct ? (string)$row['p_sku'] : null,
            'title' => $fromProduct ? (string)$row['p_title'] : null,
            'group' => $this->toInt($pick('item_group', 'p_group')),
            'index' => $this->toInt($pick('item_index', 'p_index')),
            'level' => $this->toInt($pick('item_level', 'p_level')),
            'additional' => $this->toInt($pick('item_additional', 'p_additional')),
            'skill' => (bool)$pick('item_skill', 'p_skill'),
            'luck' => (bool)$pick('item_luck', 'p_luck'),
            'excellent' => $this->toInt($pick('item_excellent', 'p_excellent')),
            // The ancient option is a type, not a switch: an ancient item
            // carries 5 or 6, and a switch cannot say which one it is.
            'ancient' => (int)$pick('item_ancient', 'p_ancient'),
            'harmony' => $this->toInt($pick('item_harmony', 'p_harmony')),
            'option380' => (bool)$pick('item_option380', 'p_option380'),
            'sockets' => (string)$pick('item_sockets', 'p_sockets'),
            'durability' => $durability === null ? null : $this->toInt($durability),
            'quantity' => max(1, (int)$row['quantity']),
            'sort_order' => (int)$row['sort_order'],
        ];
    }

    /** Create or update one package and replace its members. */
    public function savePackage(array $data, array $items, ?int $id = null): int
    {
        $this->ready();
        $code = self::code($data['code'] ?? '');
        if ($code === '') throw new \DomainException('Enter a package code.');
        $name = self::text($data['name'] ?? '', 'package name', 120);
        $description = self::optionalText($data['description'] ?? null, 'package description', 500);
        $enabled = !array_key_exists('is_enabled', $data) || (bool)$data['is_enabled'];
        $members = $this->normaliseMembers($items);

        return $this->atomic(function () use ($code, $name, $description, $enabled, $members, $id): int {
            $table = $this->table(Schema::TABLE_PACKAGES);
            $existing = $this->db->fetchOne('SELECT id FROM ' . $table . ' WHERE code = :code', ['code' => $code]);
            $params = ['code' => $code, 'name' => $name, 'description' => $description,
                'is_enabled' => $enabled ? 1 : 0, 'now' => $this->now()];
            if ($id > 0 || $existing !== null) {
                $targetId = $id > 0 ? $id : (int)$existing['id'];
                $params['id'] = $targetId;
                $this->db->execute(
                    'UPDATE ' . $table . ' SET code = :code, name = :name, description = :description,
                        is_enabled = :is_enabled, updated_at = :now WHERE id = :id',
                    $params
                );
            } else {
                $targetId = $this->insertIdentity(
                    'INSERT INTO ' . $table . ' (code, name, description, is_enabled, created_at, updated_at)
                     VALUES (:code, :name, :description, :is_enabled, :now, :now)',
                    $params
                );
            }
            $this->replaceMembers($targetId, $members);
            return $targetId;
        });
    }

    /** Open or close one package. */
    public function setPackageEnabled(int $id, bool $enabled): void
    {
        $this->ready();
        $this->db->execute(
            'UPDATE ' . $this->table(Schema::TABLE_PACKAGES) . ' SET is_enabled = :enabled, updated_at = :now WHERE id = :id',
            ['enabled' => $enabled ? 1 : 0, 'now' => $this->now(), 'id' => $id]
        );
        if ($this->package($id) === null) throw new \DomainException('That package no longer exists.');
    }
    // --------------------------------------------------------------- listings

    /**
     * The listings of one channel, each joined to what it offers.
     *
     * A listing that points at a withdrawn definition is reported as not
     * sellable, so a channel can never keep selling something the catalog
     * owner has switched off.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listings(string $channel, bool $enabledOnly = false): array
    {
        $this->ready();
        $channel = Schema::channel($channel);
        $sql = 'SELECT l.*, p.sku AS target_sku, p.title AS target_title, p.item_group AS target_group,
                       p.item_index AS target_index, p.is_enabled AS target_enabled,
                       p.description AS target_description
                FROM ' . $this->table(Schema::TABLE_LISTINGS) . ' l
                LEFT JOIN ' . $this->table(Schema::TABLE_PRODUCTS) . ' p
                  ON l.target_kind = :kind_product AND p.id = l.target_id
                WHERE l.channel = :channel' . ($enabledOnly ? ' AND l.is_enabled = 1' : '') . '
                ORDER BY l.sort_order, l.id';
        $rows = $this->db->fetchAll($sql, ['channel' => $channel, 'kind_product' => 'product']);
        $packages = [];
        foreach ($this->packages() as $package) {
            $packages[(int)$package['id']] = $package;
        }
        $result = [];
        foreach ($rows as $row) {
            $row = self::hydrateListing($row);
            if ($row['target_kind'] === 'package') {
                $package = $packages[$row['target_id']] ?? null;
                $row['target_title'] = $package['name'] ?? ('Package #' . $row['target_id']);
                $row['target_sku'] = $package['code'] ?? null;
                $row['target_description'] = $package['description'] ?? null;
                $row['target_enabled'] = (bool)($package['is_enabled'] ?? false);
                $row['item_count'] = (int)($package['item_count'] ?? 0);
                $row['items'] = $package['items'] ?? [];
            } else {
                $row['item_count'] = 1;
            }
            $row['sellable'] = (bool)$row['is_enabled'] && (bool)$row['target_enabled']
                && ($row['stock_limit'] === null || (int)$row['sold_count'] < (int)$row['stock_limit']);
            $row['title'] = ($row['label'] !== null && $row['label'] !== '')
                ? (string)$row['label'] : (string)$row['target_title'];
            $result[] = $row;
        }
        return $result;
    }

    /** Remove only a webshop offer, retaining definitions and historical order snapshots. */
    public function deleteWebshopListing(int $id): void
    {
        if ($id < 1) throw new \DomainException('Choose a valid listing ID.');
        $this->ready();
        $this->atomic(function () use ($id): void {
            $table = $this->table(Schema::TABLE_LISTINGS);
            $row = $this->db->fetchOne('SELECT id FROM ' . $table
                . " WITH (UPDLOCK,HOLDLOCK) WHERE id = :id AND channel = 'webshop'", ['id' => $id]);
            if ($row === null) throw new \DomainException('That Webshop listing no longer exists.');
            // Migration 006 is optional on older catalogs. Its adoption map has
            // a foreign key to the offer, not to the historical order snapshots.
            $map = 'ZendaWeb_core_legacy_webshop_map';
            $installed = $this->db->fetchOne("SELECT OBJECT_ID(:name,'U') AS object_id",
                ['name' => $this->schema . '.' . $map]);
            if (!empty($installed['object_id'])) {
                $this->db->execute('DELETE FROM ' . $this->table($map) . ' WHERE listing_id = :id', ['id' => $id]);
            }
            if ($this->db->execute('DELETE FROM ' . $table . " WHERE id = :id AND channel = 'webshop'", ['id' => $id]) !== 1) {
                throw new \DomainException('That Webshop listing could not be removed.');
            }
        });
    }

    /** One listing, found through its channel. */
    public function listing(int $id): ?array
    {
        foreach (Schema::CHANNELS as $channel) {
            foreach ($this->listings($channel) as $row) {
                if ((int)$row['id'] === $id) return $row;
            }
        }
        return null;
    }

    /**
     * List a product or a package in one channel, or change its price.
     *
     * A channel only ever owns the commercial terms; the definition stays in
     * the global catalog, so two channels can sell one item at two prices.
     */
    public function saveListing(array $data): int
    {
        return $this->atomic(function () use ($data): int { return $this->persistListing($data); });
    }

    private function persistListing(array $data): int
    {
        $this->ready();
        $channel = Schema::channel((string)($data['channel'] ?? ''));
        $kind = Schema::targetKind((string)($data['target_kind'] ?? ''));
        $targetId = self::positive($data['target_id'] ?? 0, 'listing target');
        $price = self::money($data['price'] ?? 0, 'listing price');
        $currency = self::currency($data['currency_code'] ?? '');
        $enabled = !array_key_exists('is_enabled', $data) || (bool)$data['is_enabled'];

        $target = $this->db->fetchOne(
            'SELECT id FROM ' . $this->table(Schema::targetTable($kind)) . ' WHERE id = :id',
            ['id' => $targetId]
        );
        if ($target === null) {
            throw new \DomainException($kind === 'package' ? 'That package no longer exists.' : 'That product no longer exists.');
        }

        $row = $this->db->fetchOne(
            'SELECT id FROM ' . $this->table(Schema::TABLE_LISTINGS) . ' WITH (UPDLOCK, HOLDLOCK)
             WHERE channel = :channel AND target_kind = :kind AND target_id = :target',
            ['channel' => $channel, 'kind' => $kind, 'target' => $targetId]
        );
        $params = [
            'channel' => $channel, 'kind' => $kind, 'target' => $targetId,
            'currency' => $currency, 'price' => $price,
            'label' => self::optionalText($data['label'] ?? null, 'listing label', 120),
            'description' => self::optionalText($data['description'] ?? null, 'listing description', 500),
            'tier' => self::small($data['min_tier'] ?? 0, 'minimum tier'),
            'class_mask' => (int)($data['class_mask'] ?? 0),
            'stock' => isset($data['stock_limit']) && $data['stock_limit'] !== '' && $data['stock_limit'] !== null
                ? self::money($data['stock_limit'], 'stock limit') : null,
            'sort' => (int)($data['sort_order'] ?? 0),
            'enabled' => $enabled ? 1 : 0,
            'now' => $this->now(),
        ];
        $metadata = [];
        foreach (['category_id', 'pricing_rules', 'is_featured'] as $column) {
            if (!array_key_exists($column, $data)) continue;
            $value = $data[$column];
            if ($column === 'category_id') {
                $value = ($value === '' || $value === null) ? null : self::positive($value, 'category');
            } elseif ($column === 'is_featured') {
                $value = $value ? 1 : 0;
            } else {
                $rules = is_array($value) ? $value : json_decode((string)$value, true);
                if (!is_array($rules)) throw new \DomainException('Pricing rules must be a JSON object.');
                foreach ($rules as $key => $amount) {
                    if (!preg_match('/\A[a-z_]{1,40}\z/D', (string)$key)) throw new \DomainException('Invalid pricing rule.');
                    $rules[$key] = self::money($amount, 'pricing modifier');
                }
                $value = $rules ? json_encode($rules) : '{}';
            }
            $metadata[$column] = $value;
        }
        if ($row !== null) {
            $params['id'] = (int)$row['id'];
            $this->db->execute(
                'UPDATE ' . $this->table(Schema::TABLE_LISTINGS) . ' SET currency_code = :currency, price = :price,
                    label = :label, description = :description, min_tier = :tier, class_mask = :class_mask,
                    stock_limit = :stock, sort_order = :sort, is_enabled = :enabled, updated_at = :now WHERE id = :id',
                $params
            );
            $this->saveListingMetadata((int)$row['id'], $metadata);
            return (int)$row['id'];
        }
        $id = $this->insertIdentity(
            'INSERT INTO ' . $this->table(Schema::TABLE_LISTINGS) . '
                (channel, target_kind, target_id, currency_code, price, label, description, min_tier,
                 class_mask, stock_limit, sort_order, release_at, is_enabled, created_at, updated_at)
             VALUES (:channel, :kind, :target, :currency, :price, :label, :description, :tier,
                 :class_mask, :stock, :sort, :now, :enabled, :now, :now)',
            $params
        );
        $this->saveListingMetadata($id, $metadata);
        return $id;
    }

    private function saveListingMetadata(int $id, array $metadata): void
    {
        if (!$metadata) return;
        $assignments = [];
        foreach ($metadata as $column => $value) $assignments[] = $column . ' = :' . $column;
        $this->db->execute('UPDATE ' . $this->table(Schema::TABLE_LISTINGS) . ' SET '
            . implode(', ', $assignments) . ' WHERE id = :id', $metadata + ['id' => $id]);
    }

    /** Open or close one listing. */
    public function setListingEnabled(int $id, bool $enabled): void
    {
        $this->ready();
        $this->db->execute(
            'UPDATE ' . $this->table(Schema::TABLE_LISTINGS) . ' SET is_enabled = :enabled, updated_at = :now WHERE id = :id',
            ['enabled' => $enabled ? 1 : 0, 'now' => $this->now(), 'id' => $id]
        );
    }

    /** Count one delivery against a listing. */
    public function recordSale(int $listingId): void
    {
        $this->ready();
        $this->db->execute(
            'UPDATE ' . $this->table(Schema::TABLE_LISTINGS) . ' SET sold_count = sold_count + 1, updated_at = :now WHERE id = :id',
            ['now' => $this->now(), 'id' => $listingId]
        );
    }

    // ------------------------------------------------------------------ input

    /**
     * The authoritative normalisation of one product definition.
     *
     * The editor previews a draft with the same rules the save uses, so a
     * preview can never show something the save would refuse, and a save can
     * never quietly reinterpret what the operator typed.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function normaliseProduct(array $data): array
    {
        return $this->productInput($data);
    }

    /**
     * The authoritative normalisation of package members.
     *
     * @param array<int,array<string,mixed>> $items
     * @return array<int,array<string,mixed>>
     */
    public function normalisePackageMembers(array $items): array
    {
        return $this->normaliseMembers($items);
    }

    /** Validate and normalise one product definition. */
    private function productInput(array $data): array
    {
        $sku = self::code($data['sku'] ?? '');
        if ($sku === '') throw new \DomainException('Enter a product SKU.');
        $group = self::small($data['item_group'] ?? 0, 'item group', 0, 31);
        $index = self::small($data['item_index'] ?? 0, 'item index', 0, 511);
        $title = $data['title'] ?? '';
        if (is_string($title) && trim($title) === '') {
            $item = $this->items->item($group, $index);
            $title = $item['name'] ?? '';
            if (!is_string($title) || trim($title) === '') {
                throw new \DomainException('Enter a product title or import and activate an Item.txt/XML catalog containing the selected item.');
            }
        }
        $values = [
            'sku' => strtoupper($sku),
            'title' => self::text($title, 'product title', 120),
            'description' => self::optionalText($data['description'] ?? null, 'product description', 500),
            'item_group' => $group,
            'item_index' => $index,
            'item_level' => self::small($data['item_level'] ?? 0, 'item level'),
            'item_additional' => self::small($data['item_additional'] ?? 0, 'item additional'),
            'item_skill' => self::flag($data['item_skill'] ?? false),
            'item_luck' => self::flag($data['item_luck'] ?? false),
            'item_excellent' => self::small($data['item_excellent'] ?? 0, 'excellent options'),
            'item_ancient' => AncientType::normalize($data['item_ancient'] ?? 0),
            'item_harmony' => self::small($data['item_harmony'] ?? 0, 'harmony'),
            'item_option380' => self::flag($data['item_option380'] ?? false),
            'item_sockets' => self::sockets($data['item_sockets'] ?? ''),
            'item_durability' => isset($data['item_durability']) && $data['item_durability'] !== '' && $data['item_durability'] !== null
                ? self::small($data['item_durability'], 'durability') : null,
            'class_mask' => (int)($data['class_mask'] ?? 0),
            // The level constraint is the item upgrade level, exactly as the
            // WebShop catalogue stores it: the highest item level the item
            // format carries is +15, so 255 was never a level.
            'min_level' => self::bounded($data['min_level'] ?? null, 0, 'minimum item level', 0, 15),
            'max_level' => self::bounded($data['max_level'] ?? null, 15, 'maximum item level', 0, 15),
            // The excellent options constraint: how many excellent options a
            // buyer must and may choose, and which ones.
            'min_exc_options' => self::bounded($data['min_exc_options'] ?? null, 0, 'minimum excellent options', 0, 6),
            'max_exc_options' => self::bounded($data['max_exc_options'] ?? null, 6, 'maximum excellent options', 0, 6),
            'allowed_exc_mask' => is_array($data['allowed_exc_bits'] ?? null)
                ? self::excMask($data['allowed_exc_bits'])
                : self::bounded($data['allowed_exc_mask'] ?? null, 63, 'allowed excellent options', 0, 63),
            'is_stackable' => self::flag($data['is_stackable'] ?? false),
            'image_key' => self::optionalText($data['image_key'] ?? null, 'image', 190),
            'allow_skill' => self::flag($data['allow_skill'] ?? false),
            'allow_luck' => self::flag($data['allow_luck'] ?? false),
            'allow_ancient' => self::flag($data['allow_ancient'] ?? false),
            'allow_harmony' => self::flag($data['allow_harmony'] ?? false),
            'allow_option380' => self::flag($data['allow_option380'] ?? false),
            'max_sockets' => self::small($data['max_sockets'] ?? 0, 'maximum sockets', 0, 15),
            'max_additional' => self::small($data['max_additional'] ?? 7, 'maximum additional steps', 0, 7),
            'stack_sizes' => $this->stackSizes($data['stack_sizes'] ?? '[1]'),
            'is_enabled' => (!array_key_exists('is_enabled', $data) || (bool)$data['is_enabled']) ? 1 : 0,
        ];
        if ($values['min_level'] > $values['max_level']) {
            throw new \DomainException('The minimum item level cannot be above the maximum item level.');
        }
        if ($values['min_exc_options'] > $values['max_exc_options']) {
            throw new \DomainException('The minimum excellent options cannot be above the maximum excellent options.');
        }
        return $values;
    }

    /** Validate and normalise package members. */
    private function normaliseMembers(array $items): array
    {
        if (!$items) throw new \DomainException('A package needs at least one item.');
        if (count($items) > 100) throw new \DomainException('A package cannot hold more than one hundred items.');
        $result = [];
        foreach (array_values($items) as $index => $item) {
            if (!is_array($item)) throw new \DomainException('Invalid package member.');
            $productId = isset($item['product_id']) && $item['product_id'] !== '' && $item['product_id'] !== null
                ? (int)$item['product_id'] : 0;
            if ($productId > 0 && $this->product($productId) === null) {
                throw new \DomainException('A package references a product that no longer exists.');
            }
            $durability = $item['durability'] ?? $item['item_durability'] ?? null;
            $result[] = [
                'product_id' => $productId > 0 ? $productId : null,
                'item_group' => self::small($item['group'] ?? $item['item_group'] ?? 0, 'item group', 0, 31),
                'item_index' => self::small($item['index'] ?? $item['item_index'] ?? 0, 'item index', 0, 511),
                'item_level' => self::small($item['level'] ?? $item['item_level'] ?? 0, 'item level'),
                'item_additional' => self::small($item['additional'] ?? $item['item_additional'] ?? 0, 'item additional'),
                'item_skill' => self::flag($item['skill'] ?? $item['item_skill'] ?? false),
                'item_luck' => self::flag($item['luck'] ?? $item['item_luck'] ?? false),
                'item_excellent' => self::small($item['excellent'] ?? $item['item_excellent'] ?? 0, 'excellent options'),
                'item_ancient' => AncientType::normalize($item['ancient'] ?? $item['item_ancient'] ?? 0),
                'item_harmony' => self::small($item['harmony'] ?? $item['item_harmony'] ?? 0, 'harmony'),
                'item_option380' => self::flag($item['option380'] ?? $item['item_option380'] ?? false),
                'item_sockets' => self::sockets($item['sockets'] ?? $item['item_sockets'] ?? ''),
                'item_durability' => $durability !== null && $durability !== ''
                    ? self::small($durability, 'durability') : null,
                'quantity' => self::positive($item['quantity'] ?? 1, 'member quantity'),
                'sort_order' => $index,
            ];
        }
        return $result;
    }

    private function replaceMembers(int $packageId, array $members): void
    {
        $table = $this->table(Schema::TABLE_PACKAGE_ITEMS);
        $this->db->execute('DELETE FROM ' . $table . ' WHERE package_id = :id', ['id' => $packageId]);
        foreach ($members as $member) {
            $columns = array_keys($member);
            $this->db->execute(
                'INSERT INTO ' . $table . ' (' . implode(', ', $columns) . ') VALUES ('
                . implode(', ', array_map(static function (string $c): string { return ':' . $c; }, $columns)) . ')',
                $member + ['package_id' => $packageId]
            );
        }
    }

    // ----------------------------------------------------------------- shared

    private function atomic(callable $operation)
    {
        if ($this->db->inTransaction()) return $operation();
        return $this->db->transaction($operation);
    }

    private function now(): string { return gmdate('Y-m-d H:i:s'); }

    private function insertIdentity(string $sql, array $params): int
    {
        if (method_exists($this->db, 'lastInsertId')) {
            $this->db->execute($sql, $params);
            $id = (int)$this->db->lastInsertId();
            if ($id > 0) return $id;
            throw new \RuntimeException('The catalog insert did not return an identity.');
        }
        // SCOPE_IDENTITY belongs to the INSERT batch, not a later PDO statement.
        $row = $this->db->fetchOne($sql . '; SELECT CAST(SCOPE_IDENTITY() AS INT) AS id;', $params);
        $id = (int)($row['id'] ?? 0);
        if ($id < 1) throw new \RuntimeException('The catalog insert did not return an identity.');
        return $id;
    }

    private function toInt($value): int { return is_numeric($value) ? (int)$value : 0; }

    private static function hydrateProduct(array $row): array
    {
        foreach (['id', 'item_group', 'item_index', 'item_level', 'item_additional', 'item_excellent',
                  'item_harmony', 'min_level', 'max_level', 'max_sockets', 'item_ancient',
                  'min_exc_options', 'max_exc_options', 'allowed_exc_mask', 'max_additional'] as $key) {
            if (array_key_exists($key, $row)) $row[$key] = (int)$row[$key];
        }
        // The skill and luck options are switches. The ancient option is not:
        // it is the type the item carries, so it is read as a number above.
        foreach (['item_skill', 'item_luck', 'item_option380', 'is_stackable', 'allow_skill', 'allow_luck',
                  'allow_ancient', 'allow_harmony', 'allow_option380', 'is_enabled'] as $key) {
            if (array_key_exists($key, $row)) $row[$key] = (bool)$row[$key];
        }
        // Short names so every caller speaks the language of the item codec.
        $row['group'] = $row['item_group'];
        $row['index'] = $row['item_index'];
        $row['level'] = $row['item_level'];
        $row['additional'] = $row['item_additional'];
        return $row;
    }

    private static function hydratePackage(array $row): array
    {
        if (array_key_exists('id', $row)) $row['id'] = (int)$row['id'];
        if (array_key_exists('is_enabled', $row)) $row['is_enabled'] = (bool)$row['is_enabled'];
        return $row;
    }

    private static function hydrateListing(array $row): array
    {
        foreach (['id', 'target_id', 'min_tier', 'class_mask', 'sold_count', 'sort_order'] as $key) {
            if (array_key_exists($key, $row)) $row[$key] = (int)$row[$key];
        }
        foreach (['is_enabled', 'target_enabled'] as $key) {
            if (array_key_exists($key, $row)) $row[$key] = (bool)$row[$key];
        }
        if (array_key_exists('price', $row)) $row['price'] = (int)$row['price'];
        return $row;
    }

    private function stackSizes($value): string
    {
        $sizes = is_array($value) ? $value : json_decode((string)$value, true);
        if (!is_array($sizes) || !$sizes || count($sizes) > 30) throw new \DomainException('Enter one to thirty stack sizes as a JSON array.');
        $clean = [];
        foreach ($sizes as $size) $clean[] = self::small($size, 'stack size', 1, 255);
        return json_encode(array_values(array_unique($clean)));
    }

    private static function code($value): string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') return '';
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/D', $value)) {
            throw new \DomainException('A product SKU uses letters, numbers, dots, dashes and underscores.');
        }
        return $value;
    }

    private static function currency($value): string
    {
        $code = strtoupper(trim((string)$value));
        if (!preg_match('/\A[A-Z][A-Z0-9_]{0,19}\z/D', $code)) {
            throw new \DomainException('Choose a valid commerce currency for this listing.');
        }
        return $code;
    }

    private static function money($value, string $label): int
    {
        $text = (is_int($value) || is_string($value)) ? (string)$value : '';
        if (!preg_match('/\A[0-9]{1,10}\z/D', $text) || (int)$text > 2000000000) {
            throw new \DomainException('Enter a valid ' . $label . '.');
        }
        return (int)$text;
    }

    private static function small($value, string $label, int $min = 0, int $max = 255): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/\A-?[0-9]{1,4}\z/D', $value))) {
            throw new \DomainException('Enter a valid ' . $label . '.');
        }
        $number = (int)$value;
        if ($number < $min || $number > $max) throw new \DomainException('Enter a valid ' . $label . '.');
        return $number;
    }

    /**
     * A bounded number that keeps its default when the request leaves it out.
     *
     * An empty form field is an absent field, not an invalid one.
     */
    private static function bounded($value, int $default, string $label, int $min, int $max): int
    {
        if ($value === null || $value === '') return $default;
        return self::small($value, $label, $min, $max);
    }

    /**
     * The excellent options a buyer may choose, as the mask an item stores.
     *
     * The editor names the options one by one, so the mask is assembled
     * here and no JavaScript is needed to save them. A bit the platform does
     * not know is ignored rather than allowed: it can never widen the set of
     * options a buyer may choose.
     */
    private static function excMask(array $bits): int
    {
        $mask = 0;
        foreach ($bits as $bit) {
            $value = (int)$bit;
            if ($value === 1 || $value === 2 || $value === 4 || $value === 8 || $value === 16 || $value === 32) {
                $mask |= $value;
            }
        }
        return $mask;
    }

    private static function positive($value, string $label): int
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/\A[0-9]{1,7}\z/D', $value))) {
            throw new \DomainException('Enter a valid ' . $label . '.');
        }
        $number = (int)$value;
        if ($number < 1) throw new \DomainException('Enter a valid ' . $label . '.');
        return $number;
    }

    private static function flag($value): int { return $value ? 1 : 0; }

    private static function text($value, string $label, int $max): string
    {
        if (!is_string($value)) throw new \DomainException('Enter a valid ' . $label . '.');
        $value = trim($value);
        if ($value === '' || strlen($value) > $max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new \DomainException('Enter a valid ' . $label . '.');
        }
        return $value;
    }

    private static function optionalText($value, string $label, int $max): ?string
    {
        if ($value === null || $value === '') return null;
        return self::text($value, $label, $max);
    }

    private static function sockets($value): string
    {
        $value = trim((string)$value);
        if ($value === '') return '';
        if (!preg_match('/\A[0-9]{1,5}(,[0-9]{1,5}){0,14}\z/D', $value)) {
            throw new \DomainException('Enter sockets as comma separated option numbers.');
        }
        return $value;
    }
}
