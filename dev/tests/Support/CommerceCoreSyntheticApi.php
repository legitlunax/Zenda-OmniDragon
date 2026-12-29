<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Adapters\AbstractMssqlAdapter;
use ZendaMod\CommerceCore\Adapters\MappingValidator;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Api\BoundGateway;
use ZendaMod\CommerceCore\Api\CommerceCoreAPI;
use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Economy\CurrencyCatalog;
use ZendaMod\CommerceCore\Domain\Economy\TransactionCoordinator;
use ZendaMod\CommerceCore\Domain\Items\Hex10ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemTooltipService;
use ZendaMod\CommerceCore\Domain\Storage\MultiWarehouseService;
use ZendaMod\CommerceCore\Domain\Storage\StorageService;
use ZendaMod\CommerceCore\Persistence\CatalogRepository;

/**
 * A Commerce Core gateway that answers from memory.
 *
 * A page that reaches Commerce Core asks the container for `commerce.api` and
 * then a feature from it. This builds that facade over synthetic
 * collaborators, so a fixture can drive a real controller without a
 * database: the collaborators are never reached, and the features the fixture
 * binds are the ones under test.
 */
final class CommerceCoreSyntheticConnection implements SqlConnectionInterface
{
    use CommerceCoreSyntheticCatalog;

    /** @var array<int,string> Every statement the fixture was asked to run. */
    public array $statements = [];

    public function driver(): string { return 'pdo_sqlsrv'; }
    public function fetchAll(string $sql, array $params = []): array
    {
        $this->statements[] = $sql;
        $rows = $this->catalogRead($sql, $params);
        return $rows === null ? [] : $rows;
    }
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $this->statements[] = $sql;
        if (stripos($sql, 'SCOPE_IDENTITY') !== false) return ['id' => $this->lastInsertId()];
        $rows = $this->catalogRead($sql, $params);
        if ($rows === null) return [];
        // A read that matched nothing is no row at all, exactly as a driver
        // reports it. The catalogue reads a missing row as null.
        if ($rows === []) return null;
        return $rows[0];
    }
    public function execute(string $sql, array $params = []): int
    {
        $this->statements[] = $sql;
        $affected = $this->catalogWrite($sql, $params);
        return $affected === null ? 0 : $affected;
    }
    public function transaction(callable $operation) { return $operation(); }
    public function inTransaction(): bool { return false; }
}

/** The adapter the synthetic gateway reads through. It reports a read-only deployment. */
final class CommerceCoreSyntheticAdapter extends AbstractMssqlAdapter
{
    public function diagnostics(): array { return ['ok' => false, 'serial' => ['ok' => false]]; }
    public function serialDiagnostics(): array { return ['ok' => false, 'contract_verified'=>false, 'allocation_allowed'=>false, 'override_enabled'=>false, 'override_active'=>false, 'hash' => null, 'contract' => null]; }
}

/**
 * The Commerce Core facade, with the features a fixture binds on it.
 *
 * @param array<string,BoundGateway> $features feature key => gateway
 */
function commerceCoreSyntheticApi(array $features = [], ?CommerceCoreSyntheticConnection $connection = null): CommerceCoreAPI
{
    $settings = Settings::validate(Settings::defaults());
    $preset = Presets::defaults($settings['profile']);
    $connection = $connection ?? new CommerceCoreSyntheticConnection();
    $adapter = new CommerceCoreSyntheticAdapter($connection, MappingValidator::validate(array_replace($preset, $settings)));
    $codec = new Hex10ByteCodec();
    $catalog = new ItemCatalogService(new CatalogRepository($connection, 'dbo'));
    $warehouses = new MultiWarehouseService($connection, $adapter, $codec, $catalog, 'dbo');
    $storage = new StorageService($adapter, $codec, $catalog, 'dbo', false);
    $coordinator = new TransactionCoordinator($adapter, $codec, $catalog, 'dbo', $settings['subsystems']);
    $currencies = new CurrencyCatalog([
        'ZEN' => ['database' => 'game', 'schema' => 'dbo', 'table' => 'warehouse', 'key' => 'AccountID', 'column' => 'Money', 'owner' => 'account', 'maximum' => 2000000000, 'active' => true],
    ]);
    $tooltips = new ItemTooltipService($catalog);
    $api = new CommerceCoreAPI($connection, $adapter, $codec, $catalog, $storage, $warehouses, $coordinator, $currencies, $tooltips, null, 'dbo');
    foreach ($features as $key => $gateway) $api->bind($key, $gateway);
    return $api;
}

/**
 * The in-memory global catalogue behind the synthetic connection.
 *
 * The catalogue tables are Commerce Core's own. A fixture that drives the
 * administration panel needs them to answer, or the panel can only ever be
 * seen in its "not installed" state.
 */
trait CommerceCoreSyntheticCatalog
{
    /** @var array<int,array<string,mixed>> */
    public array $catalogProducts = [];
    /** @var array<int,array<string,mixed>> */
    public array $catalogPackages = [];
    /** @var array<int,array<string,mixed>> */
    public array $catalogMembers = [];
    /** @var array<int,array<string,mixed>> */
    public array $catalogListings = [];
    /** Whether the catalogue tables answer as installed. */
    public bool $catalogInstalled = false;
    private int $catalogIdentity = 0;
    private int $catalogLastId = 0;

    /**
     * Put the catalogue fixtures in place.
     *
     * @param array<int,array<string,mixed>> $products
     * @param array<int,array<string,mixed>> $packages
     * @param array<int,array<string,mixed>> $members
     * @param array<int,array<string,mixed>> $listings
     */
    public function seedCatalog(array $products = [], array $packages = [], array $members = [], array $listings = []): void
    {
        $this->catalogProducts = $products;
        $this->catalogPackages = $packages;
        $this->catalogMembers = $members;
        $this->catalogListings = $listings;
        $highest = 0;
        foreach (array_merge($products, $packages, $members, $listings) as $row) {
            $highest = max($highest, (int)($row['id'] ?? 0));
        }
        $this->catalogIdentity = $highest;
        $this->catalogLastId = 0;
    }

    public function lastInsertId(): int
    {
        return $this->catalogLastId;
    }

    // ------------------------------------------------------------- catalogue

    private function catalogTable(string $sql): string
    {
        if (stripos($sql, 'ZendaWeb_core_package_items') !== false) return 'members';
        // The listing statement joins the products table, so the listings
        // are recognised before the products they point at.
        if (stripos($sql, 'ZendaWeb_core_listings') !== false) return 'listings';
        if (stripos($sql, 'ZendaWeb_core_products') !== false) return 'products';
        if (stripos($sql, 'ZendaWeb_core_packages') !== false) return 'packages';
        return '';
    }

    /** @return array<int,array<string,mixed>> */
    private function catalogRows(string $table): array
    {
        if ($table === 'products') return $this->catalogProducts;
        if ($table === 'packages') return $this->catalogPackages;
        if ($table === 'members') return $this->catalogMembers;
        if ($table === 'listings') return $this->catalogListings;
        return [];
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function catalogStore(string $table, array $rows): void
    {
        if ($table === 'products') $this->catalogProducts = $rows;
        elseif ($table === 'packages') $this->catalogPackages = $rows;
        elseif ($table === 'members') $this->catalogMembers = $rows;
        elseif ($table === 'listings') $this->catalogListings = $rows;
    }

    private function catalogWhere(string $sql): string
    {
        if (stripos($sql, ' WHERE ') === false) return '';
        $where = substr($sql, stripos($sql, ' WHERE ') + 7);
        foreach ([' ORDER BY ', ' OFFSET ', ' GROUP BY '] as $stop) {
            $at = stripos($where, $stop);
            if ($at !== false) $where = substr($where, 0, $at);
        }
        return trim($where);
    }

    /** @param array<string,mixed> $row */
    private function catalogCondition(array $row, string $condition, array $params): bool
    {
        $condition = trim($condition);
        if (preg_match('/\A\(?([A-Za-z0-9_.]+)\s*=\s*:([A-Za-z0-9_]+)\)?\z/', $condition, $match)) {
            $column = $match[1];
            if (strpos($column, '.') !== false) $column = substr($column, strpos($column, '.') + 1);
            $value = $params[$match[2]] ?? null;
            $rowValue = $row[$column] ?? null;
            if ($value === null && $rowValue === null) return true;
            return (string)$rowValue === (string)$value;
        }
        if (preg_match('/\A\(?([A-Za-z0-9_.]+)\s*=\s*([0-9]+)\)?\z/', $condition, $match)) {
            $column = $match[1];
            if (strpos($column, '.') !== false) $column = substr($column, strpos($column, '.') + 1);
            return (string)($row[$column] ?? '') === $match[2];
        }
        if (preg_match('/\A\(([A-Za-z0-9_]+) LIKE :([A-Za-z0-9_]+) OR ([A-Za-z0-9_]+) LIKE :([A-Za-z0-9_]+)\)\z/i', $condition, $match)) {
            $needle = (string)($params[$match[2]] ?? '');
            $needle = trim($needle, '%');
            $left = (string)($row[$match[1]] ?? '');
            $right = (string)($row[$match[3]] ?? '');
            return stripos($left, $needle) !== false || stripos($right, $needle) !== false;
        }
        return true;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function catalogFilter(array $rows, string $sql, array $params): array
    {
        $where = $this->catalogWhere($sql);
        if ($where === '') return $rows;
        $conditions = preg_split('/\s+AND\s+/i', $where);
        $kept = [];
        foreach ($rows as $row) {
            $matches = true;
            foreach ($conditions as $condition) {
                if (!$this->catalogCondition($row, (string)$condition, $params)) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) $kept[] = $row;
        }
        return $kept;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function catalogOrder(array $rows, string $sql): array
    {
        if (stripos($sql, ' ORDER BY ') === false) return $rows;
        $order = substr($sql, stripos($sql, ' ORDER BY ') + 9);
        $order = preg_split('/\s+(?:OFFSET|ROWS|FETCH)\b/i', $order)[0];
        $columns = array_map('trim', explode(',', $order));
        usort($rows, static function (array $left, array $right) use ($columns): int {
            foreach ($columns as $column) {
                $a = $left[$column] ?? null;
                $b = $right[$column] ?? null;
                if ((string)$a === (string)$b) continue;
                return ((string)$a) < ((string)$b) ? -1 : 1;
            }
            return 0;
        });
        return $rows;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function catalogLimit(array $rows, string $sql): array
    {
        if (preg_match('/\bOFFSET\s+([0-9]+)\s+ROWS\s+FETCH\s+NEXT\s+([0-9]+)\s+ROWS\s+ONLY\b/i', $sql, $match)) {
            return array_slice($rows, (int)$match[1], (int)$match[2]);
        }
        if (preg_match('/\bSELECT\s+TOP\s*\(([0-9]+)\)/i', $sql, $match)) {
            return array_slice($rows, 0, (int)$match[1]);
        }
        return $rows;
    }

    /**
     * The member query joins a product onto every member. The join is
     * answered here so a reference resolves the way the domain expects.
     *
     * @param array<int,array<string,mixed>> $members
     * @return array<int,array<string,mixed>>
     */
    private function catalogJoinMembers(array $members): array
    {
        $products = [];
        foreach ($this->catalogProducts as $product) {
            $products[(int)($product['id'] ?? 0)] = $product;
        }
        $rows = [];
        foreach ($members as $member) {
            $product = $products[(int)($member['product_id'] ?? 0)] ?? null;
            $row = $member;
            foreach ([
                'item_group' => 'p_group', 'item_index' => 'p_index', 'item_level' => 'p_level',
                'item_additional' => 'p_additional', 'item_skill' => 'p_skill', 'item_luck' => 'p_luck',
                'item_excellent' => 'p_excellent', 'item_ancient' => 'p_ancient', 'item_harmony' => 'p_harmony',
                'item_option380' => 'p_option380', 'item_sockets' => 'p_sockets', 'item_durability' => 'p_durability',
                'sku' => 'p_sku', 'title' => 'p_title',
            ] as $column => $alias) {
                $row[$alias] = $product === null ? null : ($product[$column] ?? null);
            }
            $rows[] = $row;
        }
        usort($rows, static function (array $left, array $right): int {
            $order = [(int)($left['package_id'] ?? 0), (int)($left['sort_order'] ?? 0), (int)($left['id'] ?? 0)];
            $other = [(int)($right['package_id'] ?? 0), (int)($right['sort_order'] ?? 0), (int)($right['id'] ?? 0)];
            return $order <=> $other;
        });
        return $rows;
    }

    /**
     * The listing query joins the product it offers.
     *
     * @param array<int,array<string,mixed>> $listings
     * @return array<int,array<string,mixed>>
     */
    private function catalogJoinListings(array $listings): array
    {
        $products = [];
        foreach ($this->catalogProducts as $product) {
            $products[(int)($product['id'] ?? 0)] = $product;
        }
        $rows = [];
        foreach ($listings as $listing) {
            $product = $products[(int)($listing['target_id'] ?? 0)] ?? null;
            $row = $listing;
            $row['target_sku'] = $product === null ? null : ($product['sku'] ?? null);
            $row['target_title'] = $product === null ? null : ($product['title'] ?? null);
            $row['target_group'] = $product === null ? null : ($product['item_group'] ?? null);
            $row['target_index'] = $product === null ? null : ($product['item_index'] ?? null);
            $row['target_enabled'] = $product === null ? null : ($product['is_enabled'] ?? null);
            $row['target_description'] = $product === null ? null : ($product['description'] ?? null);
            $rows[] = $row;
        }
        usort($rows, static function (array $left, array $right): int {
            $order = [(int)($left['sort_order'] ?? 0), (int)($left['id'] ?? 0)];
            $other = [(int)($right['sort_order'] ?? 0), (int)($right['id'] ?? 0)];
            return $order <=> $other;
        });
        return $rows;
    }

    /**
     * The catalogue part of a read.
     *
     * @return array<int,array<string,mixed>>|null null when the statement is
     *   not a catalogue read at all.
     */
    private function catalogRead(string $sql, array $params): ?array
    {
        if (stripos($sql, 'OBJECT_ID') !== false) {
            return [['object_id' => $this->catalogInstalled ? 1 : null]];
        }
        if (stripos($sql, 'COL_LENGTH') !== false) {
            // The in-memory catalogue carries the columns version 005 added.
            return [['min_exc' => 1, 'max_exc' => 1, 'exc_mask' => 1]];
        }
        if (stripos($sql, 'COUNT(*)') !== false) {
            $table = $this->catalogTable($sql);
            $rows = $this->catalogFilter($this->catalogRows($table), $sql, $params);
            return [['total' => count($rows)]];
        }
        $table = $this->catalogTable($sql);
        if ($table === '') return null;
        if ($table === 'members' && stripos($sql, 'LEFT JOIN') !== false) {
            return $this->catalogJoinMembers($this->catalogRows('members'));
        }
        if ($table === 'listings' && stripos($sql, 'LEFT JOIN') !== false) {
            return $this->catalogJoinListings($this->catalogFilter($this->catalogRows('listings'), $sql, $params));
        }
        if (stripos($sql, 'DISTINCT') !== false) {
            $groups = [];
            foreach ($this->catalogRows($table) as $row) {
                $groups[(int)($row['item_group'] ?? 0)] = ['item_group' => (int)($row['item_group'] ?? 0)];
            }
            ksort($groups);
            return array_values($groups);
        }
        $rows = $this->catalogFilter($this->catalogRows($table), $sql, $params);
        $rows = $this->catalogOrder($rows, $sql);
        return $this->catalogLimit($rows, $sql);
    }

    /**
     * The catalogue part of a write.
     *
     * @return int|null null when the statement is not a catalogue write.
     */
    private function catalogWrite(string $sql, array $params): ?int
    {
        $table = $this->catalogTable($sql);
        if ($table === '') return null;
        $rows = $this->catalogRows($table);
        if (preg_match('/\bDELETE\s+FROM\b/i', $sql)) {
            $kept = [];
            $deleted = 0;
            foreach ($rows as $row) {
                if ($this->catalogCondition($row, $this->catalogWhere($sql), $params)) {
                    $deleted++;
                    continue;
                }
                $kept[] = $row;
            }
            $this->catalogStore($table, $kept);
            return $deleted;
        }
        if (preg_match('/\bINSERT\s+INTO\b/i', $sql)) {
            // The columns are named in the statement and the values are
            // bound to them, so the stored row carries the column names and
            // not the bind names.
            $row = [];
            if (preg_match('/\(([^)]*)\)\s*VALUES\s*\(([^)]*)\)/i', $sql, $match)) {
                $columns = array_map('trim', explode(',', $match[1]));
                $values = array_map('trim', explode(',', $match[2]));
                foreach ($columns as $index => $column) {
                    $bound = ltrim((string)($values[$index] ?? ''), ':');
                    $row[$column] = $params[$bound] ?? null;
                }
            } else {
                $row = $params;
            }
            // A member carries the package it belongs to even though the
            // statement does not name that column.
            if (array_key_exists('package_id', $params) && !array_key_exists('package_id', $row)) {
                $row['package_id'] = $params['package_id'];
            }
            $row['id'] = ++$this->catalogIdentity;
            $this->catalogLastId = (int)$row['id'];
            $rows[] = $row;
            $this->catalogStore($table, $rows);
            return 1;
        }
        if (preg_match('/\bUPDATE\b/i', $sql)) {
            $assignments = [];
            if (preg_match('/\bSET\s+(.+?)\s+WHERE\b/is', $sql, $match)) {
                foreach (explode(',', $match[1]) as $assignment) {
                    if (!preg_match('/\A([A-Za-z0-9_]+)\s*=\s*:([A-Za-z0-9_]+)\z/', trim($assignment), $pair)) continue;
                    $assignments[$pair[1]] = $params[$pair[2]] ?? null;
                }
            }
            $affected = 0;
            foreach ($rows as $index => $row) {
                if (!$this->catalogCondition($row, $this->catalogWhere($sql), $params)) continue;
                $rows[$index] = array_merge($row, $assignments);
                $affected++;
            }
            $this->catalogStore($table, $rows);
            return $affected;
        }
        return null;
    }
}

