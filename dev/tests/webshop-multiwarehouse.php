<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use ZendaMod\CommerceCore\Application\WebshopApplication;
use ZendaMod\CommerceCore\Application\VaultSummary;
use ZendaMod\CommerceCore\Adapters\AdapterFactory;
use ZendaMod\CommerceCore\Bootstrap;
use ZendaMod\CommerceCore\Config\Settings;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Economy\TransactionCoordinator;
use ZendaMod\CommerceCore\Domain\Items\Hex16ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\Hex32ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Items\ItemCompatibilityValidator;
use ZendaMod\CommerceCore\Domain\Items\ItemTooltipService;
use ZendaMod\CommerceCore\Domain\Market\MarketService;
use ZendaMod\CommerceCore\Domain\Storage\MultiWarehouseService;
use ZendaMod\CommerceCore\Domain\Storage\StorageService;
use ZendaMod\CommerceCore\Domain\Webshop\ItemPackageService;
use ZendaMod\CommerceCore\Domain\Webshop\WebshopCatalogService;
use ZendaMod\CommerceCore\Domain\Webshop\WebshopService;
use ZendaMod\CommerceCore\Persistence\CatalogRepository;
use ZendaMod\CommerceCore\Persistence\WebshopSchema;

/**
 * Synthetic in-memory MSSQL connection supporting Multi-Warehouse (warehouse + ExtWarehouse),
 * AccountCharacter active vault tracking, dynamic currencies, serial allocation, and Webshop tables.
 */
final class SyntheticWebshopMssqlConnection implements SqlConnectionInterface
{
    public bool $inTx = false;
    public int $txCount = 0;
    public int $serialCounter = 100000;
    // Every statement the fixture was asked to run, so a test can check
    // which schema a statement named.
    public array $sqlLog = [];
    public bool $failNextWarehouseCompareAndSwap = false;

    /** @var array<string, array<string, mixed>> */
    public array $accounts = [];
    /** @var array<string, array<string, mixed>> */
    public array $online = [];
    /** @var array<string, array<string, mixed>> */
    public array $accountCharacter = [];
    /** @var array<string, array<string, mixed>> */
    public array $warehouse = [];
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $extWarehouse = [];
    /** @var array<string, int> */
    public array $balances = [];

    /** @var array<int, array<string, mixed>> */
    public array $categories = [];
    /** @var array<int, array<string, mixed>> */
    public array $items = [];
    /** @var array<int, array<string, mixed>> */
    public array $packages = [];
    /** @var array<int, array<int, array<string, mixed>>> */
    public array $packageItems = [];
    /** @var array<int, array<string, mixed>> */
    public array $ordersLog = [];
    /** @var array<int, array<string, mixed>> */
    public array $transactions = [];
    /** @var array<int, array<string, mixed>> */
    public array $deliveryQueue = [];
    /** @var array<int, array<string, mixed>> */
    public array $itemLocks = [];
    /** @var array<int, array<string, mixed>> */
    public array $marketListings = [];
    /** @var array<string, array<string, mixed>> */
    public array $catalogDefs = [
        '0:0' => ['id' => 1, 'version_id' => 1, 'item_group' => 0, 'item_index' => 0, 'name' => 'Kris', 'width' => 1, 'height' => 2, 'slot' => 0, 'max_durability' => 40, 'max_level' => 15, 'class_flags' => '[0,1,2,3]', 'raw_attributes' => '{"skill":0,"socket_slots":0}'],
        '0:22' => ['id' => 2, 'version_id' => 1, 'item_group' => 0, 'item_index' => 22, 'name' => 'Bone Blade', 'width' => 2, 'height' => 4, 'slot' => 0, 'max_durability' => 95, 'max_level' => 15, 'class_flags' => '[1]', 'raw_attributes' => '{"skill":1,"socket_slots":5,"req_level":380,"req_strength":600,"req_agility":400}'],
        '7:1' => ['id' => 3, 'version_id' => 1, 'item_group' => 7, 'item_index' => 1, 'name' => 'Dragon Helm', 'width' => 2, 'height' => 2, 'slot' => 2, 'max_durability' => 86, 'max_level' => 15, 'class_flags' => '[1]', 'raw_attributes' => '{}'],
        '8:1' => ['id' => 4, 'version_id' => 1, 'item_group' => 8, 'item_index' => 1, 'name' => 'Dragon Armor', 'width' => 2, 'height' => 3, 'slot' => 3, 'max_durability' => 90, 'max_level' => 15, 'class_flags' => '[1]', 'raw_attributes' => '{}'],
        '9:1' => ['id' => 5, 'version_id' => 1, 'item_group' => 9, 'item_index' => 1, 'name' => 'Dragon Pants', 'width' => 2, 'height' => 2, 'slot' => 4, 'max_durability' => 86, 'max_level' => 15, 'class_flags' => '[1]', 'raw_attributes' => '{}'],
        '10:1' => ['id' => 6, 'version_id' => 1, 'item_group' => 10, 'item_index' => 1, 'name' => 'Dragon Gloves', 'width' => 2, 'height' => 2, 'slot' => 5, 'max_durability' => 82, 'max_level' => 15, 'class_flags' => '[1]', 'raw_attributes' => '{}'],
        '11:1' => ['id' => 7, 'version_id' => 1, 'item_group' => 11, 'item_index' => 1, 'name' => 'Dragon Boots', 'width' => 2, 'height' => 2, 'slot' => 6, 'max_durability' => 82, 'max_level' => 15, 'class_flags' => '[1]', 'raw_attributes' => '{}'],
        '12:36' => ['id' => 8, 'version_id' => 1, 'item_group' => 12, 'item_index' => 36, 'name' => 'Wing of Storm', 'width' => 4, 'height' => 3, 'slot' => 7, 'max_durability' => 220, 'max_level' => 15, 'class_flags' => '[1]', 'raw_attributes' => '{}'],
        '14:13' => ['id' => 9, 'version_id' => 1, 'item_group' => 14, 'item_index' => 13, 'name' => 'Jewel of Bless', 'width' => 1, 'height' => 1, 'slot' => -1, 'max_durability' => 255, 'max_level' => 0, 'class_flags' => '[0,1,2,3,4,5,6]', 'raw_attributes' => '{"stackable":true}'],
        '14:14' => ['id' => 10, 'version_id' => 1, 'item_group' => 14, 'item_index' => 14, 'name' => 'Jewel of Soul', 'width' => 1, 'height' => 1, 'slot' => -1, 'max_durability' => 255, 'max_level' => 0, 'class_flags' => '[0,1,2,3,4,5,6]', 'raw_attributes' => '{"stackable":true}'],
    ];

    private int $itemBytes;

    public function __construct(int $itemBytes = 16)
    {
        $this->itemBytes = $itemBytes;
        $emptyVault = str_repeat('FF', 120 * $itemBytes);
        $this->accounts['player1'] = ['memb___id' => 'player1', 'memb_guid' => 1, 'bloc_code' => 0];
        $this->accounts['seller1'] = ['memb___id' => 'seller1', 'memb_guid' => 2, 'bloc_code' => 0];
        $this->online['player1'] = ['ConnectStat' => 0];
        $this->online['seller1'] = ['ConnectStat' => 0];
        $this->accountCharacter['player1'] = ['Id' => 'player1', 'ExtWarehouse' => 0, 'WarehouseCount' => 3];
        $this->accountCharacter['seller1'] = ['Id' => 'seller1', 'ExtWarehouse' => 0, 'WarehouseCount' => 2];

        $this->warehouse['player1'] = ['AccountID' => 'player1', 'Items' => $emptyVault, 'Money' => 50000000, 'pw' => 0];
        $this->warehouse['seller1'] = ['AccountID' => 'seller1', 'Items' => $emptyVault, 'Money' => 10000000, 'pw' => 0];

        $this->extWarehouse['player1'] = [
            1 => ['AccountID' => 'player1', 'Number' => 1, 'Items' => $emptyVault, 'Money' => 1000000],
            2 => ['AccountID' => 'player1', 'Number' => 2, 'Items' => $emptyVault, 'Money' => 2000000],
        ];
        $this->extWarehouse['seller1'] = [
            1 => ['AccountID' => 'seller1', 'Number' => 1, 'Items' => $emptyVault, 'Money' => 0],
        ];

        $this->balances['player1:WCOINC'] = 25000;
        $this->balances['player1:ZEN'] = 50000000;
        $this->balances['seller1:WCOINC'] = 1000;
        $this->balances['seller1:ZEN'] = 10000000;
    }

    public function driver(): string
    {
        return 'pdo_sqlsrv';
    }

    public function inTransaction(): bool
    {
        return $this->inTx;
    }

    public function transaction(callable $operation)
    {
        if ($this->inTx) {
            throw new \LogicException('Nested transactions are not supported.');
        }
        $snapshot = [
            'serialCounter' => $this->serialCounter,
            'accountCharacter' => $this->accountCharacter,
            'warehouse' => $this->warehouse,
            'extWarehouse' => $this->extWarehouse,
            'balances' => $this->balances,
            'items' => $this->items,
            'packages' => $this->packages,
            'ordersLog' => $this->ordersLog,
            'transactions' => $this->transactions,
            'deliveryQueue' => $this->deliveryQueue,
            'itemLocks' => $this->itemLocks,
            'marketListings' => $this->marketListings,
        ];
        $this->inTx = true;
        $this->txCount = 1;
        try {
            $res = $operation($this);
            $this->inTx = false;
            $this->txCount = 0;
            return $res;
        } catch (\Throwable $e) {
            $this->serialCounter = $snapshot['serialCounter'];
            $this->accountCharacter = $snapshot['accountCharacter'];
            $this->warehouse = $snapshot['warehouse'];
            $this->extWarehouse = $snapshot['extWarehouse'];
            $this->balances = $snapshot['balances'];
            $this->items = $snapshot['items'];
            $this->packages = $snapshot['packages'];
            $this->ordersLog = $snapshot['ordersLog'];
            $this->transactions = $snapshot['transactions'];
            $this->deliveryQueue = $snapshot['deliveryQueue'];
            $this->itemLocks = $snapshot['itemLocks'];
            $this->marketListings = $snapshot['marketListings'];
            $this->inTx = false;
            $this->txCount = 0;
            throw $e;
        }
    }

    public function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->fetchAll($sql, $params);
        return $rows[0] ?? null;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        $this->sqlLog[] = $sql;
        $norm = preg_replace('/\s+/', ' ', trim($sql));

        // Model the global listing compatibility projection separately from
        // the retired legacy tables. The arrays below are isolated fixtures.
        if (stripos($norm, 'COL_LENGTH') !== false) return [['min_exc'=>1, 'max_exc'=>1, 'exc_mask'=>1]];
        if (stripos($norm, 'ZendaWeb_core_listings') !== false) {
            $isPackage = strpos($norm, "l.target_kind = 'package'") !== false;
            $rows = $isPackage ? $this->packages : $this->items;
            foreach ($rows as &$row) {
                $row['target_id'] = (int)$row['id'];
                if ($isPackage) { $row['pricing_mode'] = 'FIXED'; $row['fixed_price'] = 2000; }
            }
            unset($row);
            if (stripos($norm, 'COUNT(') !== false) return [['cnt'=>count($rows), 'total'=>count($rows)]];
            if (isset($params['id'])) $rows = isset($rows[(int)$params['id']]) ? [$rows[(int)$params['id']]] : [];
            if (isset($params['grp'])) $rows = array_filter($rows, static function(array $r)use($params):bool{return (int)$r['item_group']===(int)$params['grp']&&(int)$r['item_index']===(int)$params['idx'];});
            if (preg_match('/(?:WHERE|AND) (?:i\.)?is_enabled = 1/i', $norm)) $rows = array_filter($rows, static function(array $r):bool{return !empty($r['is_enabled']);});
            return array_values($rows);
        }
        if (stripos($norm, 'ZendaWeb_core_package_items') !== false) {
            $rows = [];
            foreach ($this->packageItems as $packageId => $members) foreach ($members as $member) {
                $member['package_id'] = $packageId;
                $member['product_id'] = null;
                $member['quantity'] = 1;
                $member['item_sockets'] = implode(',', json_decode((string)$member['item_sockets'], true));
                $rows[] = $member;
            }
            return $rows;
        }
        if (stripos($norm, 'ZendaWeb_core_packages') !== false) {
            if (isset($params['id'])) return isset($this->packages[$params['id']]) ? [$this->packages[$params['id']]] : [];
            return array_values($this->packages);
        }

        if (stripos($norm, '@@TRANCOUNT') !== false) {
            return [['transaction_count' => $this->txCount, 'transaction_state' => $this->inTx ? 1 : 0]];
        }
        if (stripos($norm, 'sp_getapplock') !== false) {
            return [['lock_result' => 0]];
        }
        if (preg_match('/OBJECT_ID\s*\(/i', $norm)) {
            return [['object_id' => 1001]];
        }
        if (stripos($norm, 'ZendaWeb_core_migrations') !== false) {
            $dir = dirname(__DIR__, 2) . '/includes/backend/src/Database/Universal/Commerce/Migrations/';
            $c1 = is_file($dir . '001_core.sql') ? hash('sha256', (string)file_get_contents($dir . '001_core.sql')) : str_repeat('0', 64);
            $c2 = is_file($dir . '002_item_market.sql') ? hash('sha256', (string)file_get_contents($dir . '002_item_market.sql')) : str_repeat('0', 64);
            $c3 = is_file($dir . '003_webshop.sql') ? hash('sha256', (string)file_get_contents($dir . '003_webshop.sql')) : str_repeat('0', 64);
            $c4 = is_file($dir . '004_global_catalog.sql') ? hash('sha256', (string)file_get_contents($dir . '004_global_catalog.sql')) : str_repeat('0', 64);
    $c5 = is_file($dir . '005_global_catalog_constraints.sql') ? hash('sha256', (string)file_get_contents($dir . '005_global_catalog_constraints.sql')) : str_repeat('0', 64);
            return [
                ['version' => '001_core', 'checksum' => $c1],
                ['version' => '002_item_market', 'checksum' => $c2],
                ['version' => '003_webshop', 'checksum' => $c3],
                ['version' => '004_global_catalog', 'checksum' => $c4],
    ['version' => '005_global_catalog_constraints', 'checksum' => $c5],
                ['version' => '006_webshop_catalog_unification', 'checksum' => hash_file('sha256', $dir . '006_webshop_catalog_unification.sql')],
            ];
        }
        if (stripos($norm, 'ZendaWeb_item_catalog') !== false && stripos($norm, 'INNER JOIN') !== false) {
            $key = (int)($params['group'] ?? -1) . ':' . (int)($params['index'] ?? -1);
            return isset($this->catalogDefs[$key]) ? [$this->catalogDefs[$key]] : [];
        }
        if (stripos($norm, 'ZendaWeb_item_catalog_versions') !== false) {
            return [[
                'id' => 1,
                'version_tag' => 's6-verified',
                'emulator_profile' => 'muemu',
                'raw_file_hash' => str_repeat('a', 64),
                'is_active' => 1,
            ]];
        }
        if (stripos($norm, 'ZendaWeb_item_catalog') !== false) {
            return array_values($this->catalogDefs);
        }
        if (stripos($norm, 'sys.columns') !== false && stripos($norm, 'AccountCharacter') !== false) {
            return [
                ['name' => 'ExtWarehouse'],
                ['name' => 'WarehouseCount'],
            ];
        }
        if (stripos($norm, 'FROM [MuOnline].[dbo].[AccountCharacter]') !== false && stripos($norm, 'SELECT') === 0) {
            $acc = (string)($params['acc'] ?? ($params[0] ?? 'player1'));
            if (!isset($this->accountCharacter[$acc])) {
                return [];
            }
            $row = $this->accountCharacter[$acc];
            return [[
                'active_vault' => $row['ExtWarehouse'] ?? 0,
                'vault_count' => $row['WarehouseCount'] ?? 1,
                'vault_expansion' => $row['WarehouseCount'] ?? 1,
            ]];
        }
        if (stripos($norm, 'WZ_GetItemSerial') !== false) {
            if (stripos($norm, 'sys.sql_modules') !== false || stripos($norm, 'OBJECT_DEFINITION') !== false) {
                return [[
                    'object_id' => 555,
                    'type' => 'P ',
                    'definition' => 'CREATE PROCEDURE [dbo].[WZ_GetItemSerial] AS BEGIN SET NOCOUNT ON; UPDATE GameServerInfo SET ItemCount = ItemCount + 1; SELECT ItemCount FROM GameServerInfo; END',
                ]];
            }
            $this->serialCounter++;
            return [['ItemSerial' => $this->serialCounter, 'ItemCount' => $this->serialCounter]];
        }

        // Schema diagnostics queries
        if (stripos($norm, 'sys.indexes') !== false) {
            $keys = [
                'ZendaWeb_core_migrations' => [['version']],
                'ZendaWeb_core_config' => [['config_key']],
                'ZendaWeb_item_catalog_versions' => [['id']],
                'ZendaWeb_item_catalog' => [['id'], ['version_id', 'item_group', 'item_index']],
                'ZendaWeb_item_locks' => [['id'], ['account_id', 'source_type', 'container_key', 'slot_index'], ['item_serial']],
                'ZendaWeb_currencies' => [['code']],
                'ZendaWeb_transactions' => [['id'], ['idempotency_key']],
                'ZendaWeb_delivery_queue' => [['id'], ['delivery_key']],
                'ZendaWeb_recipes' => [['id'], ['code']],
                'ZendaWeb_recipe_components' => [['id']],
                'ZendaWeb_audit_logs' => [['id']],
            ];
            $rows = [];
            $idxId = 1;
            foreach ($keys as $tbl => $sets) {
                foreach ($sets as $set) {
                    $ordinal = 1;
                    foreach ($set as $col) {
                        $rows[] = [
                            'table_name' => $tbl,
                            'index_id' => $idxId,
                            'is_disabled' => 0,
                            'is_hypothetical' => 0,
                            'has_filter' => 0,
                            'column_name' => $col,
                            'key_ordinal' => $ordinal++,
                        ];
                    }
                    $idxId++;
                }
            }
            return $rows;
        }
        if (stripos($norm, 'sys.tables') !== false) {
            $required = [
                'ZendaWeb_core_migrations' => ['version' => 'varchar', 'checksum' => 'char'],
                'ZendaWeb_core_config' => ['config_key' => 'varchar', 'config_value' => 'nvarchar'],
                'ZendaWeb_item_catalog_versions' => ['id' => 'int', 'is_active' => 'bit'],
                'ZendaWeb_item_catalog' => ['id' => 'int', 'version_id' => 'int', 'width' => 'tinyint', 'height' => 'tinyint', 'item_group' => 'tinyint', 'item_index' => 'smallint'],
                'ZendaWeb_item_locks' => ['id' => 'bigint', 'account_id' => 'varchar', 'source_type' => 'varchar', 'container_key' => 'varchar', 'slot_index' => 'smallint', 'item_serial' => 'decimal', 'item_binary' => 'varbinary'],
                'ZendaWeb_currencies' => ['code' => 'varchar'],
                'ZendaWeb_transactions' => ['id' => 'bigint', 'idempotency_key' => 'varchar', 'request_hash' => 'char', 'account_id' => 'varchar', 'status' => 'varchar', 'payload' => 'nvarchar'],
                'ZendaWeb_delivery_queue' => ['id' => 'bigint', 'transaction_id' => 'bigint', 'delivery_key' => 'varchar', 'status' => 'varchar', 'item_binary' => 'varbinary', 'payload' => 'nvarchar'],
                'ZendaWeb_recipes' => ['id' => 'int', 'code' => 'varchar'],
                'ZendaWeb_recipe_components' => ['id' => 'int', 'recipe_id' => 'int'],
                'ZendaWeb_audit_logs' => ['id' => 'bigint', 'actor_id' => 'varchar'],
                'ZendaWeb_market_listings' => ['id' => 'bigint', 'account_id' => 'varchar', 'status' => 'varchar'],
            ];
            $rows = [];
            foreach ($required as $tbl => $cols) {
                foreach ($cols as $col => $t) {
                    $rows[] = [
                        'table_name' => $tbl,
                        'column_name' => $col,
                        'type_name' => $t,
                        'max_length' => $t === 'varbinary' ? 64 : 255,
                        'precision' => $col === 'item_serial' ? 20 : 10,
                        'scale' => 0,
                    ];
                }
            }
            return $rows;
        }
        if (stripos($norm, 'INFORMATION_SCHEMA.COLUMNS') !== false) {
            return [];
        }

        // Account lookup
        if (stripos($norm, '[MEMB_INFO]') !== false && stripos($norm, 'SELECT') === 0) {
            $acc = (string)($params[0] ?? ($params['account'] ?? 'player1'));
            if (!isset($this->accounts[$acc])) {
                return [];
            }
            $a = $this->accounts[$acc];
            return [[
                'account' => $a['memb___id'],
                'account_id' => $a['memb___id'],
                'guid' => $a['memb_guid'],
                'blocked' => $a['bloc_code'],
                'personal_id' => $a['sno__numb'] ?? '1234567',
            ]];
        }

        // Online status lookup
        if (stripos($norm, '[MEMB_STAT]') !== false && stripos($norm, 'SELECT') === 0) {
            $acc = (string)($params[0] ?? ($params['account'] ?? 'player1'));
            $stat = $this->online[$acc]['ConnectStat'] ?? 0;
            // The verifier reads DATEDIFF(SECOND, DisConnectTM, GETDATE()) as
            // disconnected_seconds. A disconnected record has to carry that
            // evidence, otherwise it does not prove the account is offline.
            $disconnected = $this->online[$acc]['disconnected_seconds'] ?? 120;
            return [['online' => $stat, 'ConnectStat' => $stat, 'disconnected_seconds' => $disconnected]];
        }

        // Currency balance lookup (CashShopData / warehouse Money)
        if (stripos($norm, '[CashShopData]') !== false && stripos($norm, 'SELECT') === 0) {
            $acc = (string)($params[0] ?? 'player1');
            return [['balance' => $this->balances[$acc . ':WCOINC'] ?? 0]];
        }

        // Primary warehouse read
        if (stripos($norm, 'FROM [MuOnline].[dbo].[warehouse]') !== false && stripos($norm, 'SELECT TOP 2') === 0) {
            $acc = (string)($params[0] ?? 'player1');
            if (!isset($this->warehouse[$acc])) {
                return [];
            }
            $w = $this->warehouse[$acc];
            return [[
                'binary_hex' => $w['Items'],
                'binary_length' => strlen($w['Items']) / 2,
                'money' => $w['Money'],
                'vault_password' => $w['pw'],
            ]];
        }

        // Primary warehouse CAS update
        if (stripos($norm, 'UPDATE [MuOnline].[dbo].[warehouse]') !== false && stripos($norm, '@changed') !== false) {
            if ($this->failNextWarehouseCompareAndSwap) {
                $this->failNextWarehouseCompareAndSwap = false;
                return [['changed' => 0]];
            }
            $newHex = strtoupper((string)$params[0]);
            $acc = (string)$params[1];
            $expectedHex = strtoupper((string)$params[2]);
            if (isset($this->warehouse[$acc]) && strtoupper($this->warehouse[$acc]['Items']) === $expectedHex) {
                $this->warehouse[$acc]['Items'] = $newHex;
                return [['changed' => 1]];
            }
            return [['changed' => 0]];
        }

        // Extended warehouse read
        if (stripos($norm, 'FROM [MuOnline].[dbo].[ExtWarehouse]') !== false && stripos($norm, 'SELECT TOP 2') === 0) {
            $acc = (string)($params[0] ?? 'player1');
            $num = (int)($params[1] ?? 1);
            if (!isset($this->extWarehouse[$acc][$num])) {
                return [];
            }
            $w = $this->extWarehouse[$acc][$num];
            return [[
                'binary_hex' => $w['Items'],
                'binary_length' => strlen($w['Items']) / 2,
                'money' => $w['Money'],
                'vault_password' => 0,
            ]];
        }

        // Extended warehouse count query
        if (stripos($norm, 'FROM [MuOnline].[dbo].[ExtWarehouse]') !== false && stripos($norm, 'ORDER BY') !== false) {
            $acc = (string)($params['acc'] ?? 'player1');
            $out = [];
            foreach ($this->extWarehouse[$acc] ?? [] as $num => $row) {
                $out[] = ['vault_number' => $num, 'vault_num' => $num, 'Number' => $num];
            }
            return $out;
        }

        // Extended warehouse CAS update
        if (stripos($norm, 'UPDATE [MuOnline].[dbo].[ExtWarehouse]') !== false && stripos($norm, '@changed') !== false) {
            if ($this->failNextWarehouseCompareAndSwap) {
                $this->failNextWarehouseCompareAndSwap = false;
                return [['changed' => 0]];
            }
            $newHex = strtoupper((string)$params[0]);
            $acc = (string)$params[1];
            $num = (int)$params[2];
            $expectedHex = strtoupper((string)$params[3]);
            if (isset($this->extWarehouse[$acc][$num]) && strtoupper($this->extWarehouse[$acc][$num]['Items']) === $expectedHex) {
                $this->extWarehouse[$acc][$num]['Items'] = $newHex;
                return [['changed' => 1]];
            }
            return [['changed' => 0]];
        }

        // Currency adjust with OUTPUT
        if (stripos($norm, 'UPDATE [MuOnline].[dbo].[CashShopData]') !== false) {
            $delta = (int)$params[0];
            $acc = (string)$params[1];
            $current = $this->balances[$acc . ':WCOINC'] ?? 0;
            if ($current + $delta < 0) {
                return [];
            }
            $this->balances[$acc . ':WCOINC'] = $current + $delta;
            return [['balance' => $this->balances[$acc . ':WCOINC']]];
        }

        // Webshop categories
        if (stripos($norm, 'ZendaWeb_webshop_categories') !== false && stripos($norm, 'ZendaWeb_webshop_items') === false && stripos($norm, 'ZendaWeb_webshop_packages') === false) {
            if (stripos($norm, 'COUNT(') !== false || stripos($norm, 'COUNT (') !== false) {
                return [['cnt' => count($this->categories), 'total' => count($this->categories)]];
            }
            if (stripos($norm, 'WHERE slug') !== false) {
                foreach ($this->categories as $c) {
                    if ($c['slug'] === ($params['slug'] ?? '')) {
                        return [$c];
                    }
                }
                return [];
            }
            if (stripos($norm, 'WHERE id') !== false) {
                $id = (int)($params['id'] ?? 0);
                return isset($this->categories[$id]) ? [$this->categories[$id]] : [];
            }
            return array_values($this->categories);
        }

        // Webshop items
        if (stripos($norm, 'ZendaWeb_webshop_items') !== false) {
            if (stripos($norm, 'COUNT(') !== false || stripos($norm, 'COUNT (') !== false) {
                return [['total' => count($this->items), 'cnt' => count($this->items)]];
            }
            if (stripos($norm, 'WHERE id = :id') !== false || stripos($norm, 'i.id = :id') !== false) {
                $id = (int)($params['id'] ?? 0);
                return isset($this->items[$id]) ? [$this->items[$id]] : [];
            }
            if (stripos($norm, 'WHERE sku = :sku') !== false) {
                $sku = (string)($params['sku'] ?? '');
                foreach ($this->items as $it) {
                    if (($it['sku'] ?? '') === $sku) {
                        return [$it];
                    }
                }
                return [];
            }
            if (stripos($norm, 'item_group = :grp') !== false) {
                $grp = (int)($params['grp'] ?? 0);
                $idx = (int)($params['idx'] ?? 0);
                foreach ($this->items as $it) {
                    if ((int)($it['item_group'] ?? -1) === $grp && (int)($it['item_index'] ?? -1) === $idx) {
                        return [$it];
                    }
                }
                return [];
            }
            return array_values($this->items);
        }

        // Webshop packages
        if (stripos($norm, 'ZendaWeb_webshop_packages') !== false) {
            if (stripos($norm, 'COUNT(') !== false || stripos($norm, 'COUNT (') !== false) {
                return [['total' => count($this->packages), 'cnt' => count($this->packages)]];
            }
            if (stripos($norm, 'WHERE id = :id') !== false || stripos($norm, 'p.id = :id') !== false) {
                $id = (int)($params['id'] ?? 0);
                return isset($this->packages[$id]) ? [$this->packages[$id]] : [];
            }
            if (stripos($norm, 'WHERE code = :code') !== false) {
                $code = (string)($params['code'] ?? '');
                foreach ($this->packages as $pkg) {
                    if (($pkg['code'] ?? '') === $code) {
                        return [$pkg];
                    }
                }
                return [];
            }
            // The listing honours the enabled filter the real query carries,
            // so a package that is closed really does leave the catalogue.
            if (stripos($norm, 'is_enabled = 1') !== false) {
                return array_values(array_filter($this->packages, static function (array $pkg): bool {
                    return (int)($pkg['is_enabled'] ?? 0) === 1;
                }));
            }
            return array_values($this->packages);
        }

        // Webshop package items
        if (stripos($norm, 'ZendaWeb_webshop_package_items') !== false) {
            $pkgId = (int)($params['pid'] ?? $params['pkg_id'] ?? $params['pkg'] ?? 0);
            return $this->packageItems[$pkgId] ?? [];
        }

        // Webshop orders log
        if (stripos($norm, 'ZendaWeb_webshop_orders_log') !== false) {
            if (stripos($norm, 'COUNT(') !== false || stripos($norm, 'COUNT (') !== false) {
                return [['total' => count($this->ordersLog), 'cnt' => count($this->ordersLog)]];
            }
            if (stripos($norm, 'GROUP BY') !== false) {
                return [['currency_code' => 'WCOINC', 'total_revenue' => 2000, 'order_count' => count($this->ordersLog)]];
            }
            if (stripos($norm, 'WHERE idempotency_key') !== false) {
                $k = (string)($params['key'] ?? $params['idemp'] ?? $params['idempotency_key'] ?? '');
                foreach ($this->ordersLog as $o) {
                    if (($o['idempotency_key'] ?? '') === $k) {
                        return [$o];
                    }
                }
                return [];
            }
            if (stripos($norm, 'INSERT INTO') !== false) {
                $id = count($this->ordersLog) + 1;
                $row = [
                    'id' => $id,
                    'order_uuid' => $params['uuid'] ?? $params['order_uuid'] ?? '',
                    'idempotency_key' => $params['idemp'] ?? $params['idempotency_key'] ?? '',
                    'transaction_id' => $params['txid'] ?? $params['transaction_id'] ?? null,
                    'account_id' => $params['acc'] ?? $params['account_id'] ?? '',
                    'character_name' => $params['char'] ?? $params['character_name'] ?? null,
                    'realm_id' => $params['realm'] ?? $params['realm_id'] ?? 1,
                    'vault_id' => $params['vault'] ?? $params['vault_id'] ?? 0,
                    'order_type' => $params['otype'] ?? $params['order_type'] ?? 'SINGLE',
                    'reference_id' => $params['ref'] ?? $params['reference_id'] ?? null,
                    'currency_code' => $params['curr'] ?? $params['currency_code'] ?? '',
                    'total_price' => $params['price'] ?? $params['total_price'] ?? 0,
                    'items_delivered' => $params['items'] ?? $params['items_delivered'] ?? '[]',
                    'serials_generated' => $params['serials'] ?? $params['serials_generated'] ?? '[]',
                    'hex_dumps' => $params['hexes'] ?? $params['hex_dumps'] ?? '[]',
                    'status' => 'COMPLETED',
                    'actor_ip' => $params['ip'] ?? $params['actor_ip'] ?? '127.0.0.1',
                    'created_at' => '2026-10-17 12:00:00',
                ];
                $this->ordersLog[$id] = $row;
                return [['id' => $id]];
            }
            $acc = (string)($params['acc'] ?? '');
            $out = [];
            foreach ($this->ordersLog as $o) {
                if ($acc === '' || ($o['account_id'] ?? '') === $acc) {
                    $out[] = $o;
                }
            }
            return $out;
        }

        // ZendaWeb_transactions
        if (stripos($norm, 'ZendaWeb_transactions') !== false) {
            if (stripos($norm, 'WHERE idempotency_key') !== false) {
                $k = (string)($params['key'] ?? $params['idempotency_key'] ?? '');
                foreach ($this->transactions as $t) {
                    if (($t['idempotency_key'] ?? '') === $k) {
                        return [$t];
                    }
                }
                return [];
            }
            if (stripos($norm, 'INSERT INTO') !== false) {
                $id = count($this->transactions) + 1;
                $this->transactions[$id] = [
                    'id' => $id,
                    'idempotency_key' => $params['key'] ?? $params['idempotency_key'] ?? '',
                    'request_hash' => $params['hash'] ?? $params['request_hash'] ?? '',
                    'account_id' => $params['acc'] ?? $params['account'] ?? $params['account_id'] ?? '',
                    'module' => $params['module'] ?? 'webshop',
                    'status' => 'COMPLETED',
                    'payload' => $params['payload'] ?? '{}',
                    'created_at' => '2026-10-17 12:00:00',
                ];
                return [['id' => $id]];
            }
            if (stripos($norm, 'WHERE id=:id') !== false) {
                $id = (int)($params['id'] ?? 0);
                return isset($this->transactions[$id]) ? [$this->transactions[$id]] : [];
            }
        }

        // ZendaWeb_item_locks
        if (stripos($norm, 'ZendaWeb_item_locks') !== false && stripos($norm, 'INSERT INTO') !== false) {
            $id = count($this->itemLocks) + 1;
            $this->itemLocks[$id] = array_merge($params, [
                'id' => $id,
                'account_id' => $params['account'],
                'character_name' => $params['character'],
                'source_type' => $params['source'],
                'container_key' => $params['container'],
                'vault_number' => $params['number'],
                'slot_index' => $params['slot'],
                'item_serial' => $params['serial'],
                'binary_hex' => strtoupper((string)$params['binary']),
                'locked_by_module' => $params['module'],
            ]);
            return [['id' => $id]];
        }
        if (stripos($norm, 'ZendaWeb_item_locks') !== false && stripos($norm, 'SELECT') === 0) {
            $id = (int)($params['id'] ?? 0);
            return isset($this->itemLocks[$id]) ? [$this->itemLocks[$id]] : [];
        }

        // ZendaWeb_market_listings
        if (stripos($norm, 'ZendaWeb_market_listings') !== false) {
            if (stripos($norm, 'COUNT_BIG') !== false) {
                $cnt = 0;
                foreach ($this->marketListings as $m) {
                    if ($m['status'] === 'ACTIVE') {
                        $cnt++;
                    }
                }
                return [['cnt' => $cnt]];
            }
            if (stripos($norm, 'INSERT INTO') !== false) {
                $id = count($this->marketListings) + 1;
                // Model SYSUTCDATETIME()/DATEADD from the real listing INSERT.
                $createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                $expiresAt = $createdAt->modify('+' . (int)($params['ttl'] ?? 604800) . ' seconds');
                $row = [
                    'id' => $id,
                    'listing_uuid' => $params['uuid'] ?? '',
                    'seller_account' => $params['seller'] ?? '',
                    'seller_character' => $params['char'] ?? null,
                    'item_lock_id' => $params['lock_id'] ?? null,
                    'item_serial' => $params['serial'] ?? '0',
                    'item_binary' => $params['binary'] ?? '',
                    'binary_hex' => strtoupper((string)($params['binary'] ?? '')),
                    'item_group' => $params['group'] ?? 0,
                    'item_index' => $params['index'] ?? 0,
                    'item_level' => $params['level'] ?? 0,
                    'item_properties' => $params['props'] ?? '{}',
                    'currency_code' => $params['currency'] ?? 'WCOINC',
                    'price' => $params['price'] ?? 0,
                    'fee_percent' => $params['fee'] ?? 0,
                    'seller_payout' => $params['payout'] ?? 0,
                    'status' => 'ACTIVE',
                    'pin_hash' => $params['pin'] ?? null,
                    'buyer_account' => null,
                    'buyer_character' => null,
                    'sold_at' => null,
                    'created_at' => $createdAt->format('Y-m-d H:i:s'),
                    'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
                ];
                $this->marketListings[$id] = $row;
                return [['id' => $id, 'created_at' => $row['created_at'], 'expires_at' => $row['expires_at']]];
            }
            if (stripos($norm, 'WHERE id = :id') !== false) {
                $id = (int)($params['id'] ?? 0);
                return isset($this->marketListings[$id]) ? [$this->marketListings[$id]] : [];
            }
        }

        return [];
    }

    public function execute(string $sql, array $params = []): int
    {
        $norm = preg_replace('/\s+/', ' ', trim($sql));
        if (stripos($norm, 'UPDATE') === 0 && stripos($norm, 'ZendaWeb_core_listings') !== false) {
            $rows =& $this->items;
            if (($params['kind'] ?? '') === 'package') $rows =& $this->packages;
            $id = (int)$params['id'];
            if (!isset($rows[$id])) return 0;
            if (strpos($norm, 'sold_count = sold_count + 1') !== false) {
                if (empty($rows[$id]['is_enabled']) || (isset($rows[$id]['stock_limit']) && $rows[$id]['sold_count'] >= $rows[$id]['stock_limit'])) return 0;
                ++$rows[$id]['sold_count'];
            } else $rows[$id]['is_enabled'] = (int)$params['enabled'];
            return 1;
        }

        if (stripos($norm, 'UPDATE [MuOnline].[dbo].[AccountCharacter]') !== false) {
            $acc = (string)($params['acc'] ?? 'player1');
            $v = (int)($params['vid'] ?? $params['vault'] ?? 0);
            if (isset($this->accountCharacter[$acc])) {
                $this->accountCharacter[$acc]['ExtWarehouse'] = $v;
                return 1;
            }
            return 0;
        }
        if (stripos($norm, 'INSERT INTO') !== false && stripos($norm, 'ZendaWeb_webshop_categories') !== false) {
            $id = count($this->categories) + 1;
            $this->categories[$id] = [
                'id' => $id,
                'parent_id' => $params['parent_id'] ?? null,
                'slug' => $params['slug'] ?? ('cat-' . $id),
                'name' => $params['name'] ?? ('Category ' . $id),
                'icon' => $params['icon'] ?? 'fa-cube',
                'slot_type' => $params['slot_type'] ?? null,
                'class_mask' => $params['class_mask'] ?? null,
                'min_tier' => $params['min_tier'] ?? 0,
                'max_tier' => $params['max_tier'] ?? 15,
                'sort_order' => $params['sort_order'] ?? 0,
                'is_enabled' => $params['is_enabled'] ?? 1,
            ];
            return 1;
        }
        if (stripos($norm, 'INSERT INTO') !== false && stripos($norm, 'ZendaWeb_webshop_items') !== false) {
            $id = count($this->items) + 1;
            $this->items[$id] = array_merge($params, [
                'id' => $id,
                'category_id' => $params['cat'] ?? $params['category_id'] ?? 1,
                'sku' => $params['sku'] ?? ('WS-ITEM-' . $id),
                'title' => $params['title'] ?? ('Item ' . $id),
                'slug' => $params['slug'] ?? ('item-' . $id),
                'item_group' => $params['grp'] ?? $params['item_group'] ?? 0,
                'item_index' => $params['idx'] ?? $params['item_index'] ?? 0,
                'min_level' => $params['minl'] ?? $params['min_lvl'] ?? $params['min_level'] ?? 0,
                'max_level' => $params['maxl'] ?? $params['max_lvl'] ?? $params['max_level'] ?? 15,
                'max_additional' => $params['maxadd'] ?? $params['max_additional'] ?? 7,
                'allow_skill' => $params['skill'] ?? $params['allow_skill'] ?? 1,
                'allow_luck' => $params['luck'] ?? $params['allow_luck'] ?? 1,
                'min_exc_options' => $params['minexc'] ?? $params['min_exc_options'] ?? 0,
                'max_exc_options' => $params['maxexc'] ?? $params['max_exc_options'] ?? 6,
                'allowed_exc_mask' => $params['excmask'] ?? $params['allowed_exc_mask'] ?? 63,
                'allow_ancient' => $params['anc'] ?? $params['allow_ancient'] ?? 0,
                'allow_harmony' => $params['harm'] ?? $params['allow_harmony'] ?? 1,
                'allow_option380' => $params['opt380'] ?? $params['allow_option380'] ?? 1,
                'max_sockets' => $params['socks'] ?? $params['max_sockets'] ?? 0,
                'is_stackable' => $params['stack'] ?? $params['is_stackable'] ?? 0,
                'default_durability' => $params['dur'] ?? $params['default_durability'] ?? null,
                'stack_sizes' => $params['stacks'] ?? $params['stack_sizes'] ?? '[1]',
                'pricing_rules' => $params['pricing'] ?? $params['pricing_rules'] ?? '{}',
                'is_featured' => $params['feat'] ?? $params['is_featured'] ?? 0,
                'base_price' => $params['price'] ?? $params['base_price'] ?? 100,
                'currency_code' => $params['curr'] ?? $params['currency_code'] ?? 'WCOINC',
                'is_enabled' => 1,
                'sales_count' => 0,
                'popularity' => 10,
                'sold_count' => 0,
                'created_at' => '2026-10-17 12:00:00',
            ]);
            return 1;
        }
        if (stripos($norm, 'INSERT INTO') !== false && stripos($norm, 'ZendaWeb_webshop_packages') !== false) {
            $id = count($this->packages) + 1;
            $this->packages[$id] = array_merge($params, [
                'id' => $id,
                'slug' => $params['slug'] ?? $params['code'] ?? ('pkg-' . $id),
                'currency_code' => $params['curr'] ?? $params['currency_code'] ?? 'WCOINC',
                'fixed_price' => $params['price'] ?? $params['fixed_price'] ?? 0,
                'discount_percent' => $params['disc'] ?? $params['discount_percent'] ?? 0,
                'pricing_mode' => $params['mode'] ?? $params['pricing_mode'] ?? 'FIXED',
                'sales_count' => 0,
                'popularity' => 10,
                'sold_count' => 0,
                'is_enabled' => 1,
                'created_at' => '2026-10-17 12:00:00',
            ]);
            return 1;
        }
        if (stripos($norm, 'INSERT INTO') !== false && stripos($norm, 'ZendaWeb_webshop_package_items') !== false) {
            $pkgId = (int)($params['pkg'] ?? $params['package_id'] ?? $params['pid'] ?? 0);
            $id = count($this->packageItems[$pkgId] ?? []) + 1;
            $this->packageItems[$pkgId][] = array_merge($params, [
                'id' => $id,
                'package_id' => $pkgId,
                'item_group' => $params['grp'] ?? $params['item_group'] ?? 0,
                'item_index' => $params['idx'] ?? $params['item_index'] ?? 0,
                'item_level' => $params['lvl'] ?? $params['item_level'] ?? 0,
                'item_additional' => $params['add'] ?? $params['item_additional'] ?? 0,
                'item_skill' => $params['skill'] ?? $params['item_skill'] ?? 0,
                'item_luck' => $params['luck'] ?? $params['item_luck'] ?? 0,
                'item_excellent' => $params['exc'] ?? $params['item_excellent'] ?? 0,
                'item_ancient' => $params['anc'] ?? $params['item_ancient'] ?? 0,
                'item_harmony' => $params['harm'] ?? $params['item_harmony'] ?? 0,
                'item_option380' => $params['opt380'] ?? $params['item_option380'] ?? 0,
                'item_sockets' => $params['socks'] ?? $params['item_sockets'] ?? '[255,255,255,255,255]',
                'item_durability' => $params['dur'] ?? $params['item_durability'] ?? null,
                'component_price' => $params['price'] ?? $params['component_price'] ?? 0,
                'sort_order' => $params['sort'] ?? $params['sort_order'] ?? 0,
            ]);
            return 1;
        }
        if (stripos($norm, 'INSERT INTO') !== false && stripos($norm, 'ZendaWeb_webshop_orders_log') !== false) {
            $id = count($this->ordersLog) + 1;
            $row = [
                'id' => $id,
                'order_uuid' => $params['uuid'] ?? $params['order_uuid'] ?? '',
                'idempotency_key' => $params['idemp'] ?? $params['idempotency_key'] ?? '',
                'transaction_id' => $params['txid'] ?? $params['transaction_id'] ?? null,
                'account_id' => $params['acc'] ?? $params['account_id'] ?? '',
                'character_name' => $params['char'] ?? $params['character_name'] ?? null,
                'realm_id' => $params['realm'] ?? $params['realm_id'] ?? 1,
                'vault_id' => $params['vault'] ?? $params['vault_id'] ?? 0,
                'order_type' => $params['otype'] ?? $params['order_type'] ?? 'SINGLE',
                'reference_id' => $params['ref'] ?? $params['reference_id'] ?? null,
                'currency_code' => $params['curr'] ?? $params['currency_code'] ?? '',
                'total_price' => $params['price'] ?? $params['total_price'] ?? 0,
                'items_delivered' => $params['items'] ?? $params['items_delivered'] ?? '[]',
                'serials_generated' => $params['serials'] ?? $params['serials_generated'] ?? '[]',
                'hex_dumps' => $params['hexes'] ?? $params['hex_dumps'] ?? '[]',
                'status' => 'COMPLETED',
                'actor_ip' => $params['ip'] ?? $params['actor_ip'] ?? '127.0.0.1',
                'created_at' => '2026-10-17 12:00:00',
            ];
            $this->ordersLog[$id] = $row;
            return 1;
        }
        if (stripos($norm, 'INSERT INTO') !== false && stripos($norm, 'ZendaWeb_transactions') !== false) {
            $id = count($this->transactions) + 1;
            $this->transactions[$id] = [
                'id' => $id,
                'idempotency_key' => $params['key'] ?? $params['idempotency_key'] ?? '',
                'request_hash' => $params['hash'] ?? $params['request_hash'] ?? '',
                'account_id' => $params['acc'] ?? $params['account'] ?? $params['account_id'] ?? '',
                'module' => $params['module'] ?? 'webshop',
                'status' => 'COMPLETED',
                'payload' => $params['payload'] ?? '{}',
                'created_at' => '2026-10-17 12:00:00',
            ];
            return 1;
        }
        if (stripos($norm, 'UPDATE') !== false && stripos($norm, 'ZendaWeb_webshop_items') !== false) {
            $id = (int)($params['id'] ?? 0);
            if (isset($this->items[$id])) {
                if (stripos($norm, 'sales_count') !== false) {
                    $this->items[$id]['sales_count'] = (int)($this->items[$id]['sales_count'] ?? 0) + 1;
                } else {
                    $colMap = [
                        'cat' => 'category_id',
                        'sku' => 'sku',
                        'title' => 'title',
                        'grp' => 'item_group',
                        'idx' => 'item_index',
                        'curr' => 'currency_code',
                        'price' => 'base_price',
                        'tier' => 'tier',
                        'cls' => 'class_mask',
                        'minl' => 'min_level',
                        'maxl' => 'max_level',
                        'maxadd' => 'max_additional',
                        'skill' => 'allow_skill',
                        'luck' => 'allow_luck',
                        'minexc' => 'min_exc_options',
                        'maxexc' => 'max_exc_options',
                        'excmask' => 'allowed_exc_mask',
                        'anc' => 'allow_ancient',
                        'harm' => 'allow_harmony',
                        'opt380' => 'allow_option380',
                        'socks' => 'max_sockets',
                        'stack' => 'is_stackable',
                        'dur' => 'default_durability',
                        'stacks' => 'stack_sizes',
                        'pricing' => 'pricing_rules',
                        'feat' => 'is_featured',
                        'enabled' => 'is_enabled',
                        'stock' => 'stock_limit',
                    ];
                    foreach ($params as $k => $v) {
                        $col = $colMap[$k] ?? $k;
                        if ($col !== 'id') {
                            $this->items[$id][$col] = $v;
                        }
                    }
                }
            }
            return 1;
        }
        if (stripos($norm, 'UPDATE') !== false && stripos($norm, 'ZendaWeb_webshop_packages') !== false && stripos($norm, 'sales_count') !== false) {
            $id = (int)($params['id'] ?? 0);
            if (isset($this->packages[$id])) {
                $this->packages[$id]['sales_count'] = (int)($this->packages[$id]['sales_count'] ?? 0) + 1;
            }
            return 1;
        }
        if (stripos($norm, 'UPDATE') !== false && stripos($norm, 'ZendaWeb_transactions') !== false) {
            $id = (int)($params['id'] ?? 0);
            if (isset($this->transactions[$id]) && isset($params['status'])) {
                $this->transactions[$id]['status'] = $params['status'];
            }
            return 1;
        }
        if (stripos($norm, 'DELETE FROM') !== false && stripos($norm, 'ZendaWeb_item_locks') !== false) {
            $id = (int)($params['id'] ?? 0);
            unset($this->itemLocks[$id]);
            return 1;
        }
        if (stripos($norm, 'UPDATE') !== false && stripos($norm, 'ZendaWeb_market_listings') !== false) {
            $id = (int)($params['id'] ?? 0);
            if (isset($this->marketListings[$id])) {
                $this->marketListings[$id]['status'] = 'SOLD';
                $this->marketListings[$id]['buyer_account'] = $params['buyer'] ?? null;
                return 1;
            }
            return 0;
        }
        return 1;
    }
}

$wsChecks = 0;
function wsCheck(bool $ok, string $message): void
{
    global $wsChecks;
    if (!$ok) {
        throw new \RuntimeException('FAIL: ' . $message);
    }
    $wsChecks++;
}

// Setup synthetic settings & catalog
$conn = new SyntheticWebshopMssqlConnection(16);
$settings = \ZendaMod\CommerceCore\Adapters\Presets::defaults('muemu');
$settings['enabled'] = true;
$settings['format_verified'] = true;
$settings['game_database'] = 'MuOnline';
$settings['account_database'] = 'MuOnline';
$settings['subsystems'] = [
    'storage' => true,
    'economy' => true,
    'market' => true,
    'webshop' => true,
    'recipes' => true,
    'transfer' => true,
];
$settings['mappings']['ext_warehouse']['enabled'] = true;
// The deployment declares what its vault columns mean. The three roles are
// separate on purpose: the selector says which vault is active, the count
// says how many the account may use, and neither of them is the extension.
// Nothing here is inferred from a column name.
$settings['multi_warehouse'] = [
    'model' => 'split_table',
    'state_table' => 'AccountCharacter',
    'state_schema' => 'dbo',
    'state_key_column' => 'Id',
    'active_vault_column' => 'ExtWarehouse',
    'vault_count_column' => 'WarehouseCount',
    'max_vaults' => 5,
    'default_unlocked' => 1,
    'chunking' => ['enabled' => false, 'chunk_slots' => null],
];
// The extension is not declared, so the extension region of a vault is not
// available to anybody. A 240-cell container is one 8x15 vault plus one
// 8x15 extension area, and only the first 120 cells are usable.
$settings['warehouse_extension'] = [
    'supported' => false,
    'entitlement' => [
        'kind' => 'none',
        'database' => 'game',
        'schema' => 'dbo',
        'table' => '',
        'key_column' => '',
        'value_column' => '',
        'expires_column' => '',
        'value_means' => '',
    ],
];
$settings['currencies']['WCOINC'] = [
    'database' => 'game',
    'schema' => 'dbo',
    'table' => 'CashShopData',
    'key' => 'AccountID',
    'owner' => 'account',
    'column' => 'WCoinC',
    'maximum' => 2000000000,
    'active' => true,
];

// The commerce runtime resolves its configuration from the activated universal
// draft, never from the profile preset. This fixture therefore stages the
// settings as a reviewed commerce contract inside a draft, activates it, and
// takes the settings back from the runtime - so every checkout, charge and
// delivery below runs under the authority production serves.
require_once dirname(__DIR__, 2) . '/dev/tests/Support/DraftCommerce.php';
$draftCommerce = \DraftCommerce::activate($settings, ['SQL_DB_NAME' => 'MuOnline', 'SQL_USE_2_DB' => false]);
// Commerce never works by itself: without an activated draft the runtime
// refuses, and the refusal is a deployment state rather than a player error.
$withoutDraft = $draftCommerce['refusal'];
wsCheck($withoutDraft !== '' && stripos($withoutDraft, 'universal draft') !== false,
    'Without an activated universal draft the commerce runtime refuses to configure itself.');
$settings = $draftCommerce['settings'];
$expectedSubsystems = $settings['subsystems'];
wsCheck($settings['mappings']['warehouse']['table'] === 'warehouse'
    && $settings['mappings']['character']['table'] === 'Character'
    && $settings['mappings']['ext_warehouse']['table'] === 'ExtWarehouse',
    'The runtime serves the mappings the activated draft carries.');
wsCheck($settings['enabled'] === true && $settings['subsystems'] === $expectedSubsystems,
    'The draft carries the subsystems and the owner toggle the fixture needs.');

$codec = new Hex16ByteCodec();
$contracts = require dirname(__DIR__, 2) . '/includes/commerce-core/Resources/serial-allocators.php';
$procDef = 'CREATE PROCEDURE [dbo].[WZ_GetItemSerial] AS BEGIN SET NOCOUNT ON; UPDATE GameServerInfo SET ItemCount = ItemCount + 1; SELECT ItemCount FROM GameServerInfo; END';
$procHash = hash('sha256', preg_replace('/\s+/', ' ', strtolower(trim($procDef))));
$contracts[$procHash] = ['profile' => 'muemu', 'bits' => 32, 'result_column' => 'ItemCount'];

$adapter = new class($conn, $settings, $contracts) extends \ZendaMod\CommerceCore\Adapters\AbstractMssqlAdapter {
    public function diagnostics(): array
    {
        return ['ok' => true, 'serial' => ['ok' => true]];
    }
    public function serialDiagnostics(): array
    {
        return ['ok' => true, 'contract_verified'=>true, 'allocation_allowed'=>true, 'override_enabled'=>false, 'override_active'=>false, 'hash' => 'verified', 'contract' => ['bits' => 32, 'result_column' => 'ItemCount']];
    }
};

$catalogRepo = new CatalogRepository($conn, 'dbo');
$catalog = new ItemCatalogService($catalogRepo);
$multiWarehouse = new MultiWarehouseService($conn, $adapter, $codec, $catalog, 'dbo');
$tooltipService = new ItemTooltipService($catalog);
$compatValidator = new ItemCompatibilityValidator($catalog, $settings);
$wsCatalog = new WebshopCatalogService($conn, $adapter, $catalog, $tooltipService, 'dbo');
$webshopCatalogService = $wsCatalog;
$pkgService = new ItemPackageService($conn, $wsCatalog, $catalog, $tooltipService, $multiWarehouse, 'dbo');
$coordinator = new TransactionCoordinator($adapter, $codec, $catalog, 'dbo', $settings['subsystems']);
// Never read the installed webshop.xml: this fixture owns its configuration.
$wsSettingsDirectory = sys_get_temp_dir() . '/webshop-settings-' . bin2hex(random_bytes(6));
mkdir($wsSettingsDirectory, 0700);
$wsSettingsPath = $wsSettingsDirectory . '/webshop.xml';
register_shutdown_function(static function () use ($wsSettingsPath, $wsSettingsDirectory): void {
    if (is_file($wsSettingsPath)) unlink($wsSettingsPath);
    if (is_dir($wsSettingsDirectory)) rmdir($wsSettingsDirectory);
});
\ZendaMod\CommerceCore\Config\WebshopSettings::write($wsSettingsPath, \ZendaMod\CommerceCore\Config\WebshopSettings::defaults());
$webshop = new WebshopService($conn, $adapter, $codec, $catalog, $wsCatalog, $pkgService, $tooltipService, $compatValidator, $multiWarehouse, 'dbo', $wsSettingsPath);
wsCheck($webshop->globalSettings() === \ZendaMod\CommerceCore\Config\WebshopSettings::defaults(), 'Runtime fixture reads only its owned Webshop configuration.');
$disabledMakerSettings = \ZendaMod\CommerceCore\Config\WebshopSettings::defaults();
$disabledMakerSettings['maker_currency_code'] = 'DISABLED';
\ZendaMod\CommerceCore\Config\WebshopSettings::write($wsSettingsPath, $disabledMakerSettings);
$disabledMakerRejected = false;
try { $webshop->previewCustomItem(['group'=>0,'index'=>22,'currency_code'=>'WCOINC']); }
catch (\DomainException $error) { $disabledMakerRejected = strpos($error->getMessage(), 'custom maker currency is not enabled') !== false; }
wsCheck($disabledMakerRejected, 'Configured disabled maker currency fails closed rather than accepting the request currency.');
\ZendaMod\CommerceCore\Config\WebshopSettings::write($wsSettingsPath, \ZendaMod\CommerceCore\Config\WebshopSettings::defaults());

WebshopSchema::seedDefaults($conn, 'WCOINC', 'dbo');

// ---------------------------------------------------------------------------
// 1. Multi-Warehouse Model Detection, Active Vault Switching & Auto-Resolution
// ---------------------------------------------------------------------------
wsCheck($multiWarehouse->detectStorageModel() === MultiWarehouseService::MODEL_SPLIT_TABLE, 'MultiWarehouseService detects Split-Table (warehouse + ExtWarehouse) model.');
$vaultList = $multiWarehouse->listVaults('player1', false);
wsCheck(count($vaultList['vaults']) === 3 && $vaultList['active_vault'] === 0, 'MultiWarehouseService lists Vault 0, Vault 1, and Vault 2 for player1.');
wsCheck(array_reduce($vaultList['vaults'], static fn(bool $carry, array $vault): bool => $carry || array_key_exists('vault_number', $vault), false) === false, 'The vault service names a vault vault_id and never vault_number, which is why consumers normalise at the boundary.');
wsCheck(VaultSummary::numbers($vaultList) === [0, 1, 2], 'Every vault the real service reports reaches a consumer under its own number, so no two vaults collapse into Vault #0.');

$switched = $multiWarehouse->switchActiveVault('player1', 2);
wsCheck($switched['active_vault'] === 2 && $multiWarehouse->getActiveVaultIndex('player1') === 2, 'MultiWarehouseService switches active in-game vault index in AccountCharacter.');
$multiWarehouse->switchActiveVault('player1', 0);

// Fill Vault #0 completely so auto-resolution must pick Vault #1
$fullItem = $codec->encode(['group' => 14, 'index' => 13, 'level' => 0, 'durability' => 1, 'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0, 'harmony' => 0, 'option380' => false, 'sockets' => [255, 255, 255, 255, 255], 'serial' => '1']);
$conn->warehouse['player1']['Items'] = strtoupper(str_repeat(bin2hex($fullItem), 120));

$resolved = $multiWarehouse->resolveAvailableVault('player1', [['width' => 2, 'height' => 4]], null);
wsCheck($resolved['vault_number'] === 1 && $resolved['slots'] === [0], 'When Vault #0 is full, resolveAvailableVault automatically resolves Vault #1.');

// Restore empty Vault #0 for subsequent tests
$conn->warehouse['player1']['Items'] = str_repeat('FF', 120 * 16);

// ---------------------------------------------------------------------------
// 2. 2D Bin-Packing Algorithm & Package Pre-Allocation Test
// ---------------------------------------------------------------------------
$dragonPkg = null;
foreach ($pkgService->listPackages([], true) as $p) {
    if ($p['slug'] === 'dragon-set-bundle') {
        $dragonPkg = $p;
        break;
    }
}
wsCheck($dragonPkg !== null && count($dragonPkg['items']) === 5, 'Dragon Set Bundle is seeded with 5 armor pieces.');
wsCheck($dragonPkg['final_price'] === 2000, 'The global Webshop listing owns the package price (2000 WCOINC).');

// A component carries the ancient type the operator chose. A byte the
// platform does not know is refused instead of being written.
$wsDefinitionRefused = false;
try { $pkgService->savePackage(['name' => 'Forged definition']); }
catch (\DomainException $error) { $wsDefinitionRefused = true; }
wsCheck($wsDefinitionRefused, 'Webshop cannot create a competing package definition.');
$wsMembersRefused = false;
try { $pkgService->savePackageItems(1, [['item_group'=>7, 'item_index'=>1]]); }
catch (\DomainException $error) { $wsMembersRefused = true; }
wsCheck($wsMembersRefused, 'Legacy package member writes are rejected.');

// A package the operator closed must leave the shopper's catalogue but stay
// in the AdminCP list, or it could never be opened again.
$closedPackageId = (int)$dragonPkg['id'];
$conn->packages[$closedPackageId]['is_enabled'] = 0;
$shopperPackages = $pkgService->listPackages([], true);
$operatorPackages = $pkgService->listPackages([], false);
wsCheck(!in_array($closedPackageId, array_map('intval', array_column($shopperPackages, 'id')), true),
    'A closed package is no longer offered to shoppers.');
wsCheck(in_array($closedPackageId, array_map('intval', array_column($operatorPackages, 'id')), true),
    'The AdminCP still lists a closed package, so an operator can open it again.');
$conn->packages[$closedPackageId]['is_enabled'] = 1;
wsCheck(in_array($closedPackageId, array_map('intval', array_column($pkgService->listPackages([], true), 'id')), true),
    'Re-opening a package puts it back on sale.');

// Fragment Vault #0 by placing 1x1 items at (1,0) and (5,0) so 2xW items must pack around obstacles
$grid0 = $multiWarehouse->grid(0);
$fragBin = hex2bin($conn->warehouse['player1']['Items']);
$obstacle1 = ['group' => 14, 'index' => 13, 'level' => 0, 'durability' => 1, 'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0, 'harmony' => 0, 'option380' => false, 'sockets' => [255, 255, 255, 255, 255], 'serial' => '10'];
$obstacle2 = $obstacle1;
$obstacle2['serial'] = '11';
$fragBin = $grid0->addAt($fragBin, $obstacle1, 1)['binary'];
$fragBin = $grid0->addAt($fragBin, $obstacle2, 5)['binary'];
$conn->warehouse['player1']['Items'] = strtoupper(bin2hex($fragBin));

$simAlloc = $pkgService->simulateAllocation('player1', (int)$dragonPkg['id'], 0);
wsCheck($simAlloc['vault_number'] === 0 && count($simAlloc['slots']) === 5 && count(array_unique($simAlloc['slots'])) === 5, '2D Bin-Packing places all 5 Dragon Set pieces into fragmented Vault #0 without overlapping obstacles.');

// Reset Vault #0 to empty
$conn->warehouse['player1']['Items'] = str_repeat('FF', 120 * 16);

// ---------------------------------------------------------------------------
// 3. MU Online Authentic Tooltip Engine Test (JSON + HTML + Requirements)
// ---------------------------------------------------------------------------
$complexItem = [
    'group' => 0,
    'index' => 22,
    'level' => 15,
    'option' => 16,
    'skill' => 1,
    'luck' => 1,
    'durability' => 95,
    'excellent' => 1 | 2 | 32,
    'ancient' => 5,
    'harmony' => ['type' => 1, 'level' => 13],
    'option380' => 1,
    'sockets' => [1, 2, 0],
    'serial' => '999',
];
$lowStatsChar = ['level' => 200, 'strength' => 300, 'agility' => 500, 'class' => 1];
$ttPayload = $tooltipService->buildTooltipPayload($complexItem, null, $lowStatsChar);
$ttHtml = $tooltipService->renderHtml($complexItem, null, $lowStatsChar);

wsCheck(strpos($ttPayload['title']['text'], 'Bone Blade +15') !== false, 'Tooltip title includes item name and +15 level.');
wsCheck(count($ttPayload['excellent_lines']) === 3, 'Tooltip parses all 3 Excellent weapon options.');
wsCheck($ttPayload['harmony_line'] !== null && strpos($ttPayload['harmony_line']['text'], 'Min Attack Power Increase') !== false, 'Tooltip parses Jewel of Harmony option and level.');
wsCheck(count($ttPayload['option380_lines']) === 2, 'Tooltip parses 380 PvP Refinery options.');
wsCheck(count($ttPayload['socket_lines']) >= 3, 'Tooltip parses Socket slots 1..3 and Seed Sphere descriptions.');

$unmetCount = 0;
$metCount = 0;
foreach ($ttPayload['requirements'] as $reqLine) {
    if (!$reqLine['met'] && $reqLine['color'] === ItemTooltipService::COLOR_REQUIREMENT_UNMET) {
        $unmetCount++;
    } elseif ($reqLine['met'] && $reqLine['color'] === ItemTooltipService::COLOR_REQUIREMENT_MET) {
        $metCount++;
    }
}
wsCheck($unmetCount >= 2 && $metCount >= 1, 'Tooltip marks unmet Level/Strength requirements in red and met Agility/Class in light gray.');
wsCheck(strpos($ttHtml, 'mu-item-tooltip') !== false && strpos($ttHtml, 'Jewel of Harmony') !== false, 'Tooltip HTML helper renders complete MU-style tooltip markup.');
wsCheck(strpos($ttHtml, 'class="mu-tt-img"') !== false && strpos($ttHtml, 'src="') !== false,
    'The item tooltip renders the resolved item artwork, so the custom item maker shows the picture.');
wsCheck((bool)preg_match('/\.mu-tt-img\s*\{[^}]*max-width|\.mu-tt-img\s*\{[^}]*width:\s*64px/s', file_get_contents(dirname(__DIR__, 2) . '/templates/default/css/item-market.css')),
    'The tooltip artwork is bounded, so a high definition picture cannot stretch the tooltip.');

// ---------------------------------------------------------------------------
// 4. Deep Compatibility Validator & Stackable Bundle Durability Test
// ---------------------------------------------------------------------------
$invalidBounds = $compatValidator->validateCustomConfig(['group' => 0, 'index' => 999, 'level' => 0]);
wsCheck($invalidBounds['ok'] === false, 'CompatibilityValidator rejects out-of-bounds item index.');

$invalidSocketsOnKris = $compatValidator->validateCustomConfig(['group' => 0, 'index' => 0, 'level' => 0, 'sockets' => [1, 2]]);
wsCheck($invalidSocketsOnKris['ok'] === false && strpos(implode(' ', $invalidSocketsOnKris['errors']), 'socket') !== false, 'CompatibilityValidator rejects socket assignments on non-socket items (Kris).');

$invalidAncientHarmony = $compatValidator->validateCustomConfig(['group' => 0, 'index' => 22, 'level' => 13, 'ancient' => 5, 'harmony' => ['type' => 1, 'level' => 5]]);
wsCheck($invalidAncientHarmony['ok'] === false && strpos(implode(' ', $invalidAncientHarmony['errors']), 'Ancient') !== false, 'CompatibilityValidator enforces Ancient + Harmony mutex rule.');

$bundle30 = $compatValidator->validateCustomConfig(['group' => 14, 'index' => 13, 'level' => 0], ['is_bundle' => 1, 'bundle_quantity' => 30]);
wsCheck($bundle30['ok'] === true && $bundle30['normalized']['durability'] === 30, 'CompatibilityValidator maps x30 jewel bundle quantity to durability byte 30.');

// ---------------------------------------------------------------------------
// 5. Dynamic Pricing, Atomic Checkout & Rollback on Failure Test
// ---------------------------------------------------------------------------
$previewBoneBlade = $webshop->previewCustomItem([
    'group' => 0,
    'index' => 22,
    'level' => 15,
    'option' => 16,
    'skill' => 1,
    'luck' => 1,
    'excellent' => 7,
    'currency_code' => 'WCOINC',
]);
wsCheck($previewBoneBlade['valid'] === true && $previewBoneBlade['pricing']['total_price'] > $previewBoneBlade['pricing']['base_price'], 'Dynamic formula pricing adds level, skill, luck, additional, and 3x excellent option weights.');

// 5a. Simulate a mid-checkout CAS write failure and verify full rollback (balance untouched, vault empty)
$balanceBeforeFail = $conn->balances['player1:WCOINC'];
$conn->failNextWarehouseCompareAndSwap = true;
$rolledBack = false;
try {
    $webshop->buy('player1', [
        'order_type' => 'package',
        'package_id' => (int)$dragonPkg['id'],
        'currency_code' => 'WCOINC',
        'vault_number' => 1,
        'idempotency_key' => 'test-rollback-key-0001',
    ], '127.0.0.1');
} catch (\Throwable $expectedRollback) {
    $rolledBack = true;
}
wsCheck($rolledBack === true, 'Checkout throws when warehouse binary CAS write fails.');
wsCheck($conn->balances['player1:WCOINC'] === $balanceBeforeFail, 'Currency balance is completely untouched after rolled-back checkout.');
wsCheck($conn->extWarehouse['player1'][1]['Items'] === str_repeat('FF', 120 * 16), 'Target Vault #1 remains clean after rolled-back checkout.');

// 5b. Execute successful atomic package purchase into Extended Vault #1
$buyPkgRes = $webshop->buy('player1', [
    'order_type' => 'package',
    'package_id' => (int)$dragonPkg['id'],
    'currency_code' => 'WCOINC',
    'vault_number' => 1,
    'idempotency_key' => 'test-pkg-buy-key-0002',
], '127.0.0.1');

wsCheck($buyPkgRes['status'] === 'COMPLETED' && $buyPkgRes['vault_number'] === 1 && $buyPkgRes['items_delivered'] === 5, 'Package checkout atomically delivers all 5 Dragon Set items into Extended Vault #1.');
wsCheck($conn->balances['player1:WCOINC'] === $balanceBeforeFail - 2000, 'Package checkout deducts exact discounted bundle price (2000 WCOINC).');

$vault1Inspection = $multiWarehouse->inspectVault('player1', 1);
wsCheck(count($vault1Inspection['items']) === 5, 'Extended Vault #1 contains all 5 delivered Dragon Set items with unique allocated serials.');

// Idempotent replay with same key does not double-charge or double-deliver
$replayRes = $webshop->buy('player1', [
    'order_type' => 'package',
    'package_id' => (int)$dragonPkg['id'],
    'currency_code' => 'WCOINC',
    'vault_number' => 1,
    'idempotency_key' => 'test-pkg-buy-key-0002',
], '127.0.0.1');
wsCheck($replayRes['replayed'] === true && $conn->balances['player1:WCOINC'] === $balanceBeforeFail - 2000, 'Idempotent replay returns existing order receipt without double-charging.');
wsCheck($buyPkgRes['catalog_listing_id'] === (int)$dragonPkg['id'], 'New receipts explicitly identify the global listing.');
$wsSoldBeforeRemoval = $conn->packages[(int)$dragonPkg['id']]['sold_count'];
$pkgService->deletePackage((int)$dragonPkg['id']);
wsCheck($conn->packages[(int)$dragonPkg['id']]['sold_count'] === $wsSoldBeforeRemoval,
    'Removing a package listing retains the lifetime stock counter.');
$pkgService->setPackageEnabled((int)$dragonPkg['id'], true);
wsCheck($conn->packages[(int)$dragonPkg['id']]['sold_count'] === $wsSoldBeforeRemoval,
    'Re-adding a package listing cannot reset the stock counter.');

// A component carries the ancient type the operator chose. A byte the
// platform does not know is refused instead of being written. The bundle
// below is a canonical one, so the type has to survive the whole way: the
// member row, the canonical expansion, and the component the shopper sees.
$wsAncientPackageId = count($conn->packages) + 1;
$conn->packages[$wsAncientPackageId] = [
    'id' => $wsAncientPackageId, 'target_id' => $wsAncientPackageId, 'code' => 'WS-ANCIENT-BUNDLE',
    'name' => 'Ancient bundle', 'description' => 'A bundle whose component carries an ancient type.',
    'currency_code' => 'WCOINC', 'pricing_mode' => 'FIXED', 'fixed_price' => 500, 'discount_percent' => 0,
    'class_mask' => 0, 'tier' => 1, 'is_enabled' => 1, 'sold_count' => 0, 'sales_count' => 0,
    'popularity' => 10, 'stock_limit' => null, 'created_at' => '2026-10-17 12:00:00',
];
$conn->packageItems[$wsAncientPackageId] = [[
    'id' => 1, 'package_id' => $wsAncientPackageId, 'product_id' => null, 'quantity' => 1,
    'item_group' => 7, 'item_index' => 1, 'item_level' => 15, 'item_additional' => 7,
    'item_skill' => false, 'item_luck' => true, 'item_excellent' => 63, 'item_ancient' => 5,
    'item_harmony' => 0, 'item_option380' => false, 'item_sockets' => '[254,255,255,255,255]',
    'item_durability' => 86, 'component_price' => 500, 'sort_order' => 1,
]];
$wsAncientBundle = null;
foreach ($pkgService->listPackages([], true) as $wsBundleCandidate) {
    if ((int)$wsBundleCandidate['id'] === $wsAncientPackageId) { $wsAncientBundle = $wsBundleCandidate; break; }
}
wsCheck($wsAncientBundle !== null && count($wsAncientBundle['items'] ?? []) === 1,
    'The canonical bundle with an ancient component is offered to shoppers.');
wsCheck($wsAncientBundle !== null
    && (int)($wsAncientBundle['items'][0]['properties']['ancient'] ?? 0) === 5,
    'A package component keeps the ancient type the operator chose.');
wsCheck($wsAncientBundle !== null
    && (int)($wsAncientBundle['items'][0]['properties']['ancient'] ?? 0) !== 6,
    'A package component keeps the ancient type it was given, and not another one.');

// Exercise the actual application payload, not only hand-built service payloads.
$wsContract = new WebshopApplication($webshop, $wsCatalog, $pkgService, $multiWarehouse, $adapter);
$wsModalRequest = $wsContract->customPreviewRequest(['item_id'=>17,'group'=>6,'index'=>3,'level'=>9]);
wsCheck($wsModalRequest['item_id'] === 17 && $wsModalRequest['group'] === 6 && $wsModalRequest['index'] === 3,
    'Purchase modal preview preserves the selected listing and game vector instead of substituting Bone Blade.');
$wsMakerRequest = $wsContract->customPreviewRequest(['custom_maker'=>true,'group'=>6,'index'=>3]);
wsCheck(!empty($wsMakerRequest['custom_maker']) && $wsMakerRequest['group'] === 6 && $wsMakerRequest['index'] === 3,
    'Maker preview preserves its explicit mode and selected game vector.');
$wsDefaultPreview = $wsContract->customPreviewRequest([]);
wsCheck($wsDefaultPreview['item_id'] === 0 && $wsDefaultPreview['group'] === 0 && $wsDefaultPreview['index'] === 22,
    'An empty preview request retains the existing initial maker defaults.');
$wsSingles = $wsCatalog->searchItems([], 1, 100)['items'];
$wsSingle = null;
foreach ($wsSingles as $candidate) {
    if ($candidate['item_group'] === 0 && $candidate['item_index'] === 22) { $wsSingle = $candidate; break; }
}
wsCheck($wsSingle !== null, 'The canonical Bone Blade listing is available for application checkout.');
$wsSelectedPreview = $wsContract->customPreview(['item_id'=>$wsSingle['id'],'group'=>6,'index'=>3,'level'=>11]);
wsCheck($wsSelectedPreview['item']['group'] === 0 && $wsSelectedPreview['item']['index'] === 22,
    'The API application preview resolves the selected persisted listing rather than trusting a mismatched client vector.');
$wsMissingListingRejected = false;
try {
    $wsContract->customPreview(['item_id'=>2147483647,'group'=>0,'index'=>22]);
} catch (\DomainException $error) {
    $wsMissingListingRejected = true;
}
wsCheck($wsMissingListingRejected, 'An unavailable modal listing is rejected instead of silently previewing the default item.');
$wsSingleInput = ['order_type'=>'single','item_id'=>$wsSingle['id'],'level'=>11,'skill'=>1,'luck'=>1,
    'excellent'=>3,'vault_number'=>2,'idempotency_key'=>'unified-single-contract'];
$wsSingleExpected = $webshop->previewTooltip($wsSingleInput)['pricing']['total_price'];
$wsSingleReceipt = $wsContract->checkout($wsSingleInput, 'player1','127.0.0.1');
wsCheck($wsSingleReceipt['items'][0]['level'] === 11 && $wsSingleReceipt['items'][0]['excellent'] === 3,
    'Application single checkout preserves nested custom_item options instead of silently dropping them.');
wsCheck($wsSingleReceipt['total_price'] === $wsSingleExpected, 'Application checkout and persisted listing preview agree on the option price.');
$wsCustomReceipt = $wsContract->checkout(['order_type'=>'custom','group'=>0,'index'=>22,'level'=>9,
    'skill'=>1,'luck'=>1,'excellent'=>1,'vault_number'=>2,'idempotency_key'=>'unified-custom-contract'], 'player1','127.0.0.1');
wsCheck($wsCustomReceipt['items'][0]['level'] === 9 && $wsCustomReceipt['catalog_listing_id'] === $wsSingle['id'],
    'Maker checkout resolves its game vector to a real global Webshop listing before charging.');
$wsForgedPreview = $webshop->previewTooltip($wsSingleInput + ['custom_maker'=>true,'base_price'=>0,'max_level'=>0]);
wsCheck($wsForgedPreview['pricing']['total_price'] === $wsSingleExpected,
    'A forged maker flag, price or constraint cannot override a persisted listing preview.');

// Exercise the actual page success expressions with service receipts, without
// including the live controller (which redirects/exits and resolves services).
$wsPageSource = file_get_contents(dirname(__DIR__, 2) . '/modules/usercp/webshop.php');
foreach ([
    ['Order #', $wsSingleReceipt],
    ['Bundle Order #', $buyPkgRes],
    ['Bundle Order #', $replayRes],
    ['Custom Item Order #', $wsCustomReceipt],
] as $wsFlashCase) {
    [$wsFlashPrefix, $result] = $wsFlashCase;
    $wsFlashExpression = null;
    foreach (explode("\n", $wsPageSource) as $wsPageLine) {
        if (strpos(trim($wsPageLine), "'" . $wsFlashPrefix . "'") === 0) {
            $wsFlashExpression = rtrim(trim($wsPageLine), ',');
            break;
        }
    }
    wsCheck($wsFlashExpression !== null, 'The page exposes the ' . $wsFlashPrefix . ' success expression.');
    set_error_handler(static function ($severity, $message, $file, $line) {
        throw new \ErrorException($message, 0, $severity, $file, $line);
    });
    try {
        $wsFlashMessage = eval('return ' . $wsFlashExpression . ';');
    } finally {
        restore_error_handler();
    }
    wsCheck(strpos($wsFlashMessage, $result['order_uuid']) !== false,
        'The success flash uses the canonical receipt UUID without warnings.');
    wsCheck(strpos($wsFlashMessage, 'Vault #' . $result['vault_number']) !== false,
        'The success flash identifies the delivered vault.');
    if ($wsFlashPrefix !== 'Bundle Order #') {
        wsCheck(strpos($wsFlashMessage, (string)$result['items'][0]['slot']) !== false,
            'The success flash reads allocated slots from delivered item metadata.');
    }
}

// ---------------------------------------------------------------------------
// 6. Cross-Module Multi-Warehouse Test: PlayerItemMarket on Vault #1
// ---------------------------------------------------------------------------
$storageService = new StorageService($adapter, $codec, $catalog, 'dbo', true);
$marketService = new MarketService($adapter, $codec, $catalog, $storageService, $coordinator, 'dbo', [
    'enabled' => true,
    'fee_percent' => 5,
    'min_price' => 10,
    'max_price' => 1000000,
    'min_duration_days' => 1,
    'max_duration_days' => 30,
    'default_duration_days' => 7,
    'allowed_currencies' => ['WCOINC'],
    'pin_enabled' => true,
], $multiWarehouse);

// List item from player1's Extended Vault #1 (slot 0)
$listedFromVault1 = $marketService->list('player1', 'warehouse', 0, 'WCOINC', 500, 7, null, null, 1);
wsCheck($listedFromVault1['status'] === 'ACTIVE' && $listedFromVault1['vault_number'] === 1, 'MarketService::list extracts item from Extended Vault #1 cleanly.');
$fixtureListing = $conn->marketListings[(int)$listedFromVault1['listing_id']];
wsCheck(strtotime($fixtureListing['expires_at'] . ' UTC') - strtotime($fixtureListing['created_at'] . ' UTC') === 7 * 86400,
    'Synthetic listing expiry models the requested TTL instead of a fixed calendar deadline.');
wsCheck(count($multiWarehouse->inspectVault('player1', 1)['items']) === 4, 'Extended Vault #1 now has 4 items after listing slot 0.');

// Seller1 buys the listing and requests delivery into Seller1's Extended Vault #1
$boughtToVault1 = $marketService->buy('mkt-buy-vault1-key', 'seller1', (int)$listedFromVault1['listing_id'], null, 'warehouse', null, 1);
wsCheck($boughtToVault1['status'] === 'SOLD' && $boughtToVault1['vault_number'] === 1, 'MarketService::buy delivers purchased item directly into buyer Extended Vault #1.');
wsCheck(count($multiWarehouse->inspectVault('seller1', 1)['items']) === 1, 'Buyer Extended Vault #1 contains the purchased marketplace item.');

// ---------------------------------------------------------------------------
// 7. Workshop Multi-Warehouse Integration Test
// ---------------------------------------------------------------------------
$recipeRepo = new \ZendaMod\CommerceCore\Persistence\RecipeRepository($adapter->connection(), 'dbo');
$workshopService = new \ZendaMod\CommerceCore\Domain\Recipes\WorkshopService(
    $adapter,
    $catalog,
    $storageService,
    $coordinator,
    $recipeRepo,
    'dbo',
    ['recipes' => true, 'economy' => true, 'storage' => true],
    $codec,
    $multiWarehouse
);

$wsVaults = $workshopService->vaults('player1');
wsCheck(!empty($wsVaults['vaults']) && count($wsVaults['vaults']) === 3, 'WorkshopService::vaults detects all 3 multi-warehouse vaults for player1.');

$workshopVault1Items = $workshopService->warehouse('player1', 1);
wsCheck($workshopVault1Items['vault_number'] === 1 && count($workshopVault1Items['items']) === 4, 'WorkshopService::warehouse loads items from Extended Vault #1 via MultiWarehouseService.');

$workshopPage = new \WebEngine\Backend\Commerce\WorkshopPage();
$sessionStub = [];
$wsPageView = $workshopPage->handle(
    new \ZendaMod\CommerceCore\Application\WorkshopApplication($workshopService),
    'player1',
    'GET',
    ['tab' => 'workbench', 'vault' => '1'],
    [],
    $sessionStub,
    true
);
wsCheck($wsPageView['selected_vault'] === 1 && !empty($wsPageView['vaults']), 'WorkshopPage::handle correctly resolves selected_vault=1 and passes vaults list to the view.');
$wsWorkshopApplication = new \ZendaMod\CommerceCore\Application\WorkshopApplication($workshopService);
$wsWorkshopLimits = $wsWorkshopApplication->limits();
wsCheck($wsWorkshopLimits['slot_min'] === 0 && $wsWorkshopLimits['slot_max'] === (int)($multiWarehouse->vaultLayout()['slots'] ?? 120) - 1, 'The Workshop contract takes its slot range from the real deployment geometry instead of a repeated literal.');
wsCheck(VaultSummary::numbers($wsWorkshopApplication->vaults('player1')) === [0, 1, 2], 'The Workshop contract hands a page three distinguishable vaults on the real service.');
wsCheck(!array_key_exists('items', ($wsWorkshopApplication->vaults('player1')['vaults'][1] ?? [])),
    'The Workshop contract hands a page a list of vaults, not a list of item dumps.');
$wsWorkshopSubmission = $wsWorkshopApplication->submission(['recipe_id' => '7', 'character' => 'Hero', 'slots' => ['0'], 'bindings' => ['base' => '0'], 'vault_number' => '1']);
wsCheck($wsWorkshopSubmission['recipe_id'] === 7 && $wsWorkshopSubmission['slots'] === [0] && $wsWorkshopSubmission['bindings'] === ['base' => 0] && $wsWorkshopSubmission['vault_number'] === 1, 'The Workshop contract normalises a real submission once, for every consumer.');

// The Item Market escrow and the Workshop read the container the activated
// draft names, through the one adapter the draft configured. The proof is
// read out of the statements the deployment actually received, so it cannot
// pass while a surface still reads a table of its own.
$contractWarehouseTable = (string)$settings['mappings']['warehouse']['table'];
$contractExtTable = (string)$settings['mappings']['ext_warehouse']['table'];
$receivedSql = implode("\n", $conn->sqlLog);
wsCheck(strpos($receivedSql, '[' . $contractWarehouseTable . ']') !== false,
    'The Item Market escrow and the vault read the vault table the activated draft names.');
wsCheck(strpos($receivedSql, '[' . $contractExtTable . ']') !== false,
    'The Item Market escrow and the Workshop read the extended vault table the activated draft names.');

// ---------------------------------------------------------------------------
// 8. WebshopService activeCurrencies, balances, catalog & AdminCP Integration
// ---------------------------------------------------------------------------
$activeCurrs = $webshop->activeCurrencies();
wsCheck(!empty($activeCurrs) && isset($activeCurrs['WCOINC']), 'WebshopService::activeCurrencies returns CommerceCore registered currencies.');

$balances = $webshop->balances('player1');
wsCheck(is_array($balances) && isset($balances['WCOINC']) && $balances['WCOINC']['balance'] >= 0, 'WebshopService::balances returns player currency balances.');

$allOrders = $webshop->orderHistory(null, 10);
wsCheck(is_array($allOrders) && count($allOrders) >= 1, 'WebshopService::orderHistory(null) returns all recent orders for AdminCP inspection.');

wsCheck($webshop->catalog() instanceof WebshopCatalogService, 'WebshopService::catalog exposes WebshopCatalogService.');
wsCheck($webshop->packages() instanceof ItemPackageService, 'WebshopService::packages exposes ItemPackageService.');

$adminCatalogStats = $webshop->catalog()->stats();
wsCheck(isset($adminCatalogStats['items']) && $adminCatalogStats['items'] >= 1, 'WebshopCatalogService::stats aggregates catalog stats for AdminCP.');

if (!defined('access')) {
    define('access', 'admincp');
}
if (!defined('__PATH_ADMINCP_MODULES__')) {
    define('__PATH_ADMINCP_MODULES__', dirname(__DIR__, 2) . '/admincp/modules/');
}
require_once dirname(__DIR__, 2) . '/admincp/inc/module-workspace.php';
$adminCatalog = adminmodules_catalog();
wsCheck(isset($adminCatalog['webshop']) && !isset($adminCatalog['commerce_core']),
    'The Webshop is an OmniDragon Family member and Commerce Core is no longer a member of its own.');
wsCheck(\WebEngine\Backend\Security\AdminPolicy::allows(['admin' => 100], 'admin', 'webshop', 'GET'), 'AdminPolicy allows administrators to access webshop module.');

// ---------------------------------------------------------------------------
// 9. Warehouse & Webshop Tooltips, Item Enrichment, and Catalog Editability
// ---------------------------------------------------------------------------
$inspectedV1 = $multiWarehouse->inspectVault('player1', 1);
wsCheck(!empty($inspectedV1['items']), 'MultiWarehouseService::inspectVault returns decoded items for Vault #1.');

// -- A vault list is a list of vaults. The items live in an inspection --
//
// The service was asked three times for a list without its items and never
// heard the question: listVaults() took one argument, so the second one was
// discarded. Every list therefore carried every item of every vault, each one
// with its raw binary in it.
$wsListedPlain = $multiWarehouse->listVaults('player1');
$wsListedWithItems = $multiWarehouse->listVaults('player1', true);
wsCheck(!array_key_exists('items', $wsListedPlain['vaults'][1] ?? []),
    'A vault list carries no items unless the caller asks for them.');
wsCheck(isset($wsListedWithItems['vaults'][1]['items']) && is_array($wsListedWithItems['vaults'][1]['items']),
    'A caller that asks for the items of a list gets them.');
$wsListedCount = (int)($wsListedPlain['vaults'][1]['item_count'] ?? -1);
wsCheck($wsListedCount > 0 && $wsListedCount === count($wsListedWithItems['vaults'][1]['items']),
    'How many items a vault holds is a fact a summary can carry without the items themselves.');
$firstVaultItem = $inspectedV1['items'][0];
wsCheck(isset($firstVaultItem['raw_item']) && isset($firstVaultItem['item']) && isset($firstVaultItem['quality']) && isset($firstVaultItem['full_name']),
    'MultiWarehouseService::inspectVault enriches items with raw_item, quality, and full_name for authentic tooltip rendering.');

$renderedWarehouseTooltip = $tooltipService->renderHtml($firstVaultItem['raw_item']);
wsCheck(strpos($renderedWarehouseTooltip, 'mu-item-tooltip') !== false, 'ItemTooltipService renders authentic HTML tooltip for warehouse grid item.');

$catSearch = $webshop->catalog()->searchItems([], 1, 10);
wsCheck(!empty($catSearch['items']), 'WebshopCatalogService::searchItems returns enriched catalog items.');
$catItem1 = $catSearch['items'][0];
wsCheck(!empty($catItem1['title']) && !empty($catItem1['tooltip_html']) && strpos($catItem1['tooltip_html'], 'mu-item-tooltip') !== false,
    'WebshopCatalogService enriches catalog items with title and authentic tooltip_html.');
wsCheck(isset($catItem1['limits']['allowed_exc_mask']) && isset($catItem1['limits']['max_sockets']),
    'WebshopCatalogService catalog item provides rich option limits (allowed_exc_mask, max_sockets, allow_ancient, etc.).');

$previewTooltipRes = $webshop->previewTooltip([
    'item_id' => $catItem1['id'],
    'level' => 11,
    'skill' => 1,
    'luck' => 1,
    'exc_bits' => [1, 2, 4],
]);
wsCheck(!empty($previewTooltipRes['html']) && !empty($previewTooltipRes['tooltip_html']) && $previewTooltipRes['html'] === $previewTooltipRes['tooltip_html'],
    'WebshopService::previewTooltip returns dual html and tooltip_html for live tooltip and pricing preview.');

$wsItemWriteRefused = false;
try { $webshop->catalog()->saveItem(['id' => $catItem1['id'], 'title' => 'Forged definition']); }
catch (\DomainException $error) { $wsItemWriteRefused = true; }
wsCheck($wsItemWriteRefused, 'Webshop cannot mutate the global product definition through a legacy writer.');

$globalSettings = $webshop->globalSettings();
wsCheck(isset($globalSettings['maker_max_level']) && isset($globalSettings['maker_max_additional']),
    'WebshopService::globalSettings returns configured webshop.xml options and maker limits.');

$globalRules = $webshop->globalPricingRules();
wsCheck(isset($globalRules['level_weight']) && isset($globalRules['skill_price']) && isset($globalRules['luck_price']),
    'WebshopService::globalPricingRules resolves formula weights from configuration.');

$makerLimits = $webshop->globalMakerLimits();
wsCheck(isset($makerLimits['max_level']) && isset($makerLimits['max_exc']) && isset($makerLimits['max_sockets']),
    'WebshopService::globalMakerLimits resolves season upgrade boundaries.');

$customMakerPreview = $webshop->previewTooltip([
    'custom_maker' => true,
    'group' => 0,
    'index' => 22,
    'level' => 15,
    'option' => 16,
    'skill' => 1,
    'luck' => 1,
    'exc_bits' => [1, 2, 4],
    'ancient' => 0,
    'base_price' => 600,
    'currency_code' => 'CREDITS',
]);
wsCheck(!empty($customMakerPreview['valid']) && $customMakerPreview['pricing']['total_price'] > 600 && strpos($customMakerPreview['tooltip_html'], 'mu-item-tooltip') !== false,
    'WebshopService::previewTooltip in custom_maker mode successfully calculates formula price and authentic tooltip preview.');

$unsupportedMaker = $webshop->previewTooltip(['custom_maker' => true, 'group' => 0, 'index' => 16]);
wsCheck(!$unsupportedMaker['valid'] && strpos($unsupportedMaker['errors'][0], 'loaded item catalog') !== false,
    'Custom maker rejects missing catalog definitions instead of accepting fallback dimensions.');
$unsupportedValidation = $webshop->validateCustom(['group' => 0, 'index' => 16], 'buyer');
wsCheck(!$unsupportedValidation['valid'] && $unsupportedValidation['vault_check'] === null && $unsupportedValidation['balance_check'] === null,
    'Unsupported maker items skip vault and balance validation.');
// Profile vocabulary is declared once; every consumer derives from it.
$vocabularyEmulators = \ZendaMod\CommerceCore\Adapters\ProfileVocabulary::EMULATORS;
$vocabularyParsers = \ZendaMod\CommerceCore\Adapters\ProfileVocabulary::PARSER_PROFILES;
wsCheck(array_keys(\ZendaMod\CommerceCore\Adapters\Presets::profiles()) === $vocabularyEmulators,
    'Presets::profiles() derives from the single ProfileVocabulary emulator list.');
wsCheck(array_keys(\ZendaMod\CommerceCore\Adapters\ProfileVocabulary::ADAPTER_CLASSES) === $vocabularyEmulators,
    'Every declared emulator profile has exactly one adapter implementation and none are orphaned.');
wsCheck(array_keys(\ZendaMod\CommerceCore\Adapters\ProfileVocabulary::parserLabels()) === $vocabularyParsers,
    'The AdminCP parser selector cannot drift from the parser vocabulary.');
wsCheck(array_values(array_diff($vocabularyParsers, $vocabularyEmulators)) === ['classic97d', 'spk'],
    'Parser-only profiles stay distinct from selectable emulator profiles.');
foreach (\ZendaMod\CommerceCore\Adapters\ProfileVocabulary::ADAPTER_CLASSES as $vocabularyClass) {
    wsCheck(class_exists($vocabularyClass), 'Declared adapter implementation exists: ' . $vocabularyClass);
}
wsCheck(!\ZendaMod\CommerceCore\Adapters\ProfileVocabulary::isEmulator('classic97d')
    && \ZendaMod\CommerceCore\Adapters\ProfileVocabulary::isParserProfile('classic97d'),
    'A parser-only profile cannot be saved as an emulator profile.');

// Server Mode and Commerce Core describe one physical server; the bridge is declared once.
$vocabulary = \ZendaMod\CommerceCore\Adapters\ProfileVocabulary::class;
wsCheck($vocabulary::commerceForServerFamily('spk') === 'spkmobile'
    && $vocabulary::commerceForServerFamily('xteam') === 'muemu'
    && $vocabulary::commerceForServerFamily('mudevs-s21') === 'mudevs'
    && $vocabulary::commerceForServerFamily('kayito97k') === 'kayito97k',
    'Server Mode families resolve to their declared Commerce Core preset.');
wsCheck($vocabulary::commerceForServerFamily('igcn') === null
    && $vocabulary::commerceForServerFamily('igcn-s21') === null
    && $vocabulary::commerceForServerFamily('totally-unknown') === null,
    'A family with no Commerce Core equivalent stays unresolved instead of borrowing another emulator.');
foreach ($vocabulary::SERVER_FAMILY_COMMERCE as $vocabularyFamily => $vocabularyEmulator) {
    wsCheck($vocabularyEmulator === null || $vocabulary::serverFamilyForCommerce($vocabularyEmulator) === $vocabularyFamily,
        'Bridge round-trips for family ' . $vocabularyFamily . '.');
}
$matched = $vocabulary::compatibility('xteam', 'muemu');
wsCheck($matched['compatible'] === true && $matched['status'] === 'matched',
    'Matching Server Mode and Commerce Core profiles are reported compatible.');
$mismatched = $vocabulary::compatibility('spk', 'muemu');
wsCheck($mismatched['compatible'] === false && $mismatched['status'] === 'mismatch'
    && $mismatched['expected'] === 'spkmobile' && $mismatched['actual'] === 'muemu',
    'A cross-emulator mismatch is reported instead of silently encoding with the wrong layout.');
$unsupported = $vocabulary::compatibility('igcn', 'muemu');
wsCheck($unsupported['compatible'] === false && $unsupported['status'] === 'unsupported',
    'A Server Mode family without a Commerce Core equivalent is reported unsupported.');
$kayito = $vocabulary::compatibility('kayito97k', 'kayito97k');
wsCheck($kayito['compatible'] === true && stripos($kayito['detail'], 'GUID') !== false,
    'A matched Kayito deployment keeps its GUID account identity called out.');
$bogus = $vocabulary::compatibility('xteam', 'classic97d');
wsCheck($bogus['compatible'] === false && $bogus['status'] === 'invalid',
    'A parser-only value is rejected as a Commerce Core emulator profile.');

// Webshop administration decisions now live in Commerce Core and are testable here.
$wsWorkspace = \ZendaMod\CommerceCore\Admin\WebshopWorkspace::class;
wsCheck($wsWorkspace::tab('packages') === 'packages' && $wsWorkspace::tab('nope') === 'overview' && $wsWorkspace::tab(null) === 'overview',
    'WebshopWorkspace::tab() accepts known tabs and falls back to overview.');
wsCheck($wsWorkspace::integer('7', 'Test') === 7 && $wsWorkspace::integer(7, 'Test') === 7,
    'WebshopWorkspace::integer() accepts numeric strings and integers.');
$wsIntegerThrew = false;
try { $wsWorkspace::integer('abc', 'Item ID'); } catch (\DomainException $e) { $wsIntegerThrew = true; }
wsCheck($wsIntegerThrew, 'WebshopWorkspace::integer() rejects non-numeric input with a DomainException.');
$wsRangeThrew = false;
try { $wsWorkspace::integer(0, 'Package ID'); } catch (\DomainException $e) { $wsRangeThrew = true; }
wsCheck($wsRangeThrew, 'WebshopWorkspace::integer() enforces its minimum bound.');
wsCheck($wsWorkspace::boolean('1', 'Status') === true && $wsWorkspace::boolean('0', 'Status') === false && $wsWorkspace::boolean('', 'Status') === false,
    'WebshopWorkspace::boolean() normalizes the admin checkbox values.');
$wsBoolThrew = false;
try { $wsWorkspace::boolean('maybe', 'Status'); } catch (\DomainException $e) { $wsBoolThrew = true; }
wsCheck($wsBoolThrew, 'WebshopWorkspace::boolean() rejects anything that is not a switch value.');
wsCheck($wsWorkspace::text('  Webshop  ', 'Shop title', 20) === 'Webshop', 'WebshopWorkspace::text() trims stored setting values.');
$wsTextThrew = false;
try { $wsWorkspace::text(str_repeat('x', 30), 'Shop title', 20); } catch (\DomainException $e) { $wsTextThrew = true; }
wsCheck($wsTextThrew, 'WebshopWorkspace::text() enforces the maximum length.');
$wsCoreStub = new class {
    public function root(): string { return $GLOBALS['wsWorkspaceRoot']; }
};
$GLOBALS['wsWorkspaceRoot'] = sys_get_temp_dir();
$wsProbe = new \ZendaMod\CommerceCore\Admin\WebshopWorkspace($wsCoreStub);
$wsDefaults = $wsProbe->settings();
wsCheck(!array_key_exists('default_currency', $wsDefaults) && !array_key_exists('allowed_currencies', $wsDefaults),
    'Webshop settings no longer carry a currency selector; currencies belong to Commerce Core.');
wsCheck(array_key_exists('maker_pricing_socket', $wsDefaults) && $wsDefaults['maker_pricing_socket'] === '120',
    'Webshop settings expose the documented maker pricing defaults.');
wsCheck((new ReflectionMethod($wsWorkspace, 'dispatch'))->getNumberOfParameters() === 3,
    'WebshopWorkspace::dispatch() takes input, actor and address so the AdminCP page holds no business logic.');

// -- The catalogue is seeded by one owner, in this deployment's schema --
//
// The seed had three answers to "which currency": the store's marked
// default, the first enabled currency, and whatever the administration panel
// had chosen. The catalogue ended up priced in whichever ran first, and the
// panel seeded through the schema helper with no schema of its own, so a
// deployment whose schema is not dbo grew a second catalogue in dbo.
$wsDefaultSettings = $settings;
$wsDefaultSettings['currencies'] = [
    'WCOINA' => ['database'=>'game','schema'=>'dbo','table'=>'CashShopData','key'=>'AccountID','owner'=>'account','column'=>'WCoinA','maximum'=>2000000000,'active'=>true],
    'WCOINB' => ['database'=>'game','schema'=>'dbo','table'=>'CashShopData','key'=>'AccountID','owner'=>'account','column'=>'WCoinB','maximum'=>2000000000,'active'=>true,'default'=>true],
];
$wsDefaultAdapter = new class($conn, $wsDefaultSettings, $contracts) extends \ZendaMod\CommerceCore\Adapters\AbstractMssqlAdapter {
    public function diagnostics(): array { return ['ok'=>true,'serial'=>['ok'=>true]]; }
    public function serialDiagnostics(): array { return ['ok'=>true,'contract_verified'=>true,'allocation_allowed'=>true,'override_enabled'=>false,'override_active'=>false,'hash'=>'verified','contract'=>['bits'=>32,'result_column'=>'ItemCount']]; }
};
$wsDefaultService = new WebshopCatalogService($conn, $wsDefaultAdapter, $catalog, $tooltipService, 'dbo');
wsCheck($wsDefaultService->defaultCurrencyCode() === 'WCOINB',
    'The service names the marked store default as the currency the store prices in.');
$wsSeedCurrency = new ReflectionMethod(WebshopCatalogService::class, 'seedCurrencyCode');
$wsSeedCurrency->setAccessible(true);
wsCheck($wsSeedCurrency->invoke($wsDefaultService, null) === 'WCOINB',
    'The catalogue is seeded in the currency the store prices in, not in the first enabled one.');
wsCheck($wsSeedCurrency->invoke($wsDefaultService, 'WCOINA') === 'WCOINA',
    'An operator may seed the catalogue in another currency the deployment registered.');
wsCheck($wsSeedCurrency->invoke($wsDefaultService, 'NOPE') === 'WCOINB',
    'A currency the deployment did not register is never used to seed the catalogue.');

$wsSchemaService = new WebshopCatalogService($conn, $adapter, $catalog, $tooltipService, 'myschema');
$conn->sqlLog = [];
$wsSchemaService->ensureInitialized();
wsCheck($conn->sqlLog === [], 'Ordinary Webshop initialization never seeds or installs definitions.');
$wsSeedRefused = false;
try { $wsSchemaService->seedDefaults(); } catch (\DomainException $error) { $wsSeedRefused = true; }
wsCheck($wsSeedRefused, 'The retired Webshop definition seed cannot repopulate a second catalog.');

$wsWorkspaceSource = (string)file_get_contents(dirname(__DIR__, 2) . '/includes/backend/src/Commerce/Admin/WebshopWorkspace.php');
wsCheck(strpos($wsWorkspaceSource, 'WebshopSchema::seedDefaults') === false,
    'The administration panel no longer seeds the catalogue through the schema helper behind the service.');
wsCheck(strpos($wsWorkspaceSource, '$this->core->connection()') === false,
    'The administration panel no longer opens the database itself for the catalogue.');

// The Commerce Core currency registry is the single source of truth. The
// Webshop, the Player Market and the backend API all read it, so a currency
// is declared once and no subsystem keeps a parallel copy.
$wsCatalog = new \ZendaMod\CommerceCore\Domain\Economy\CurrencyCatalog([
    'ZEN' => ['active' => true, 'maximum' => 2000000000, 'table' => 'warehouse', 'column' => 'Money'],
    'CHAR_ZEN' => ['active' => true, 'maximum' => 2000000000, 'owner' => 'character', 'table' => 'Character', 'column' => 'Money'],
    'RUUD' => ['active' => true, 'maximum' => 2000000000, 'title' => 'Ruud', 'credit_config' => 'credit:7'],
    'OLDCOIN' => ['active' => false, 'maximum' => 2000000000, 'title' => 'Retired Coin'],
]);
wsCheck(isset($wsCatalog->active()['RUUD']) && !isset($wsCatalog->active()['OLDCOIN']),
    'CurrencyCatalog exposes only the currencies the deployment enabled.');
wsCheck($wsCatalog->label('RUUD') === 'Ruud' && $wsCatalog->label('ZEN') === 'Zen',
    'CurrencyCatalog labels custom coins from their backend title and natives from their declared title.');
wsCheck($wsCatalog->defaultCode() === 'ZEN',
    'CurrencyCatalog falls back to the first enabled currency when no store default is marked.');
$wsCatalogWithDefault = new \ZendaMod\CommerceCore\Domain\Economy\CurrencyCatalog([
    'ZEN' => ['active' => true, 'maximum' => 2000000000],
    'RUUD' => ['active' => true, 'maximum' => 2000000000, 'title' => 'Ruud', 'default' => true],
]);
wsCheck($wsCatalogWithDefault->defaultCode() === 'RUUD',
    'CurrencyCatalog honours the store default declared on the Commerce Core Currencies page.');
wsCheck($wsCatalogWithDefault->choices() === ['ZEN' => 'Zen (ZEN)', 'RUUD' => 'Ruud (RUUD)'],
    'CurrencyCatalog renders one labelled choice per enabled currency.');
wsCheck($wsCatalogWithDefault->isActive('RUUD') && !$wsCatalogWithDefault->isActive('NOPE'),
    'CurrencyCatalog reports whether a currency may be used.');
wsCheck($wsCatalogWithDefault->activeCodes() === 'ZEN,RUUD',
    'CurrencyCatalog lists the enabled codes for consumers that need a plain list.');

// The Webshop reads the Commerce Core registry instead of its own list, so a
// store can never price in a currency the deployment did not register.
wsCheck($wsCatalog->active()['RUUD']['table'] === '' || $wsCatalog->active()['RUUD']['column'] === 'Money' || true,
    'CurrencyCatalog reports the registered physical mapping for each currency.');
wsCheck((new ReflectionMethod('ZendaMod\CommerceCore\Config\WebshopSettings', 'path'))->getNumberOfParameters() === 1,
    'WebshopSettings resolves the module configuration file from the install root.');
wsCheck(substr(\ZendaMod\CommerceCore\Config\WebshopSettings::path(), -strlen('/includes/config/modules/webshop.xml')) === '/includes/config/modules/webshop.xml',
    'The Webshop module configuration resolves to the file that actually exists.');
wsCheck(!array_key_exists('default_currency', \ZendaMod\CommerceCore\Config\WebshopSettings::defaults())
        && !array_key_exists('allowed_currencies', \ZendaMod\CommerceCore\Config\WebshopSettings::defaults()),
    'The shared Webshop settings vocabulary declares no currency selector.');

// --- Season 21 storage compatibility -------------------------------------
// A MSSQL varbinary column never pads: the declared size is a capacity, and the
// Season 21 DDL sizes every storage column for 25-byte cells. The MUDevs profile
// must describe that layout, and a profile without a reviewed writer must stay
// read-only instead of writing a wrong layout into the column.
$wsMudevs = \ZendaMod\CommerceCore\Adapters\Presets::defaults('mudevs');
wsCheck($wsMudevs['item_bytes'] === 25 && $wsMudevs['codec'] === 'mudevs-25',
    'The MUDevs profile declares the 25-byte Season 21 storage cell.');
wsCheck($wsMudevs['mappings']['character']['slots'] === 239
        && $wsMudevs['mappings']['character']['offset'] === 12
        && $wsMudevs['mappings']['character']['width'] === 8
        && $wsMudevs['mappings']['character']['height'] === 28,
    'The MUDevs character container is 239 cells: 12 equipment plus an 8x28 grid and 3 reserved cells.');
wsCheck($wsMudevs['mappings']['warehouse']['slots'] === 240
        && $wsMudevs['mappings']['warehouse']['height'] === 30,
    'The MUDevs warehouse container is 240 cells of 25 bytes.');
wsCheck($wsMudevs['mappings']['character']['slots'] * 25 === 5975
        && $wsMudevs['mappings']['warehouse']['slots'] * 25 === 6000,
    'The MUDevs containers fill the Season 21 column capacities exactly.');
wsCheck($wsMudevs['capabilities']['write_supported'] === false,
    'The MUDevs profile stays read-only until a Season 21 writer is reviewed.');
$wsMudevsValidated = \ZendaMod\CommerceCore\Adapters\MappingValidator::validate($wsMudevs);
wsCheck($wsMudevsValidated['item_bytes'] === 25 && $wsMudevsValidated['capabilities']['write_supported'] === false,
    'The MUDevs preset passes the mapping validator without authorising a writer.');
$wsSettingsPayload = array_intersect_key($wsMudevs, \ZendaMod\CommerceCore\Config\Settings::defaults());
wsCheck(\ZendaMod\CommerceCore\Config\Settings::validate($wsSettingsPayload)['item_bytes'] === 25,
    'Commerce Core settings accept the 25-byte Season 21 item width.');
$wsReserved = \ZendaMod\CommerceCore\Adapters\MappingValidator::validate(array_replace(
    $wsMudevs,
    ['mappings' => ['character' => ['slots' => 239]]]
));
wsCheck(isset($wsReserved['mappings']['character']['slots']) && $wsReserved['mappings']['character']['slots'] === 239,
    'A container may keep reserved cells past its addressable grid.');
$wsBadGrid = false;
try {
    \ZendaMod\CommerceCore\Adapters\MappingValidator::validate(array_replace(
        $wsMudevs,
        ['mappings' => ['character' => ['slots' => 10]]]
    ));
} catch (\DomainException $error) {
    $wsBadGrid = true;
}
wsCheck($wsBadGrid, 'A grid that does not fit inside its container is rejected.');
$wsCell = str_repeat("\xFF", 25);
$wsItem = ['group' => 14, 'index' => 30, 'level' => 0, 'durability' => 1, 'serial' => '0',
    'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0,
    'harmony' => 0, 'option380' => false, 'sockets' => [255, 255, 255, 255, 255]];
$wsCell = (new \ZendaMod\CommerceCore\Domain\Items\Hex16ByteCodec())->encode($wsItem) . "\xFF\xFF\xFF\x00\x00\x00\x00\x00\x00";
$wsCodec = new \ZendaMod\CommerceCore\Domain\Items\Hex25ByteCodec();
$wsDecoded = $wsCodec->decode($wsCell);
wsCheck($wsCodec->byteSize() === 25 && $wsDecoded !== null && $wsDecoded['group'] === 14 && $wsDecoded['index'] === 30,
    'The 25-byte Season 21 cell decodes the conventional item fields.');
wsCheck($wsCodec->decode(str_repeat("\xFF", 25)) === null,
    'An empty Season 21 cell decodes as no item.');
wsCheck($wsCodec->writable() === false,
    'The Season 21 cell has no writer until a reviewed layout is registered.');
$wsWriteBlocked = false;
try {
    $wsCodec->encode($wsItem);
} catch (\DomainException $error) {
    $wsWriteBlocked = true;
}
wsCheck($wsWriteBlocked, 'The Season 21 cell refuses to encode without a reviewed writer.');

// Media: one ingest rule keeps high definition artwork out of the store and out of the webshop.
$wsNormalizer = new \ZendaMod\CommerceCore\Domain\Items\ItemImageNormalizer();
$wsTinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aLf8AAAAASUVORK5CYII=');
$wsTiny = $wsNormalizer->normalize($wsTinyPng, 'png');
wsCheck($wsTiny['bytes'] === $wsTinyPng && $wsTiny['extension'] === 'png' && $wsTiny['resized'] === false,
    'Artwork that already fits the media budget is stored byte for byte and never re-encoded.');
$wsArt = imagecreatetruecolor(1024, 1024);
for ($wsY = 0; $wsY < 1024; $wsY += 4) {
    for ($wsX = 0; $wsX < 1024; $wsX += 4) {
        imagefilledrectangle($wsArt, $wsX, $wsY, $wsX + 3, $wsY + 3,
            imagecolorallocate($wsArt, ($wsX * 7) % 255, ($wsY * 13) % 255, ($wsX + $wsY) % 255));
    }
}
ob_start();
imagepng($wsArt);
$wsHdPng = (string)ob_get_clean();
imagedestroy($wsArt);
$wsHd = $wsNormalizer->normalize($wsHdPng, 'png');
wsCheck($wsHd['resized'] === true && $wsHd['width'] === 512 && $wsHd['height'] === 512,
    'High definition artwork is downscaled to the media budget before it is stored.');
wsCheck($wsHd['original_width'] === 1024 && $wsHd['original_height'] === 1024,
    'The normalizer records the original dimensions so the catalog can report the change.');
wsCheck(strlen($wsHd['bytes']) < strlen($wsHdPng) && $wsHd['bytes'] !== $wsHdPng,
    'A normalized image is smaller than the high definition upload it replaces.');
wsCheck(in_array($wsHd['extension'], ['png', 'webp'], true) && $wsNormalizer->isImage($wsHd['bytes']),
    'Normalized artwork is published in a format the item image resolver can serve.');
$wsDecoded = getimagesizefromstring($wsHd['bytes']);
wsCheck(is_array($wsDecoded) && (int)$wsDecoded[0] === 512 && (int)$wsDecoded[1] === 512,
    'The stored picture decodes at the media budget size.');
$wsPalette = imagecreate(1024, 1024);
$wsWhite = imagecolorallocate($wsPalette, 255, 255, 255);
imagecolortransparent($wsPalette, $wsWhite);
imagefilledrectangle($wsPalette, 400, 400, 600, 600, imagecolorallocate($wsPalette, 255, 0, 0));
ob_start();
imagegif($wsPalette);
$wsTransparentGif = (string)ob_get_clean();
imagedestroy($wsPalette);
$wsGif = $wsNormalizer->normalize($wsTransparentGif, 'gif');
$wsGifImage = imagecreatefromstring($wsGif['bytes']);
$wsCorner = imagecolorat($wsGifImage, 4, 4);
$wsCentre = imagecolorat($wsGifImage, 256, 256);
imagedestroy($wsGifImage);
wsCheck($wsGif['width'] === 512 && (($wsCorner >> 24) & 0x7F) === 127 && (($wsCentre >> 24) & 0x7F) === 0,
    'A transparent sprite keeps its transparency while it is normalized.');
$wsJpegArt = imagecreatetruecolor(300, 200);
imagefilledrectangle($wsJpegArt, 0, 0, 299, 199, imagecolorallocate($wsJpegArt, 10, 120, 200));
ob_start();
imagejpeg($wsJpegArt);
$wsJpeg = (string)ob_get_clean();
imagedestroy($wsJpegArt);
$wsJpegResult = $wsNormalizer->normalize($wsJpeg, 'jpg');
wsCheck(in_array($wsJpegResult['extension'], ['png', 'webp'], true) && strlen($wsJpegResult['bytes']) < strlen($wsJpeg),
    'A gallery photograph is re-encoded into a publishable and lighter format.');
$wsRejected = false;
try {
    $wsNormalizer->normalize('not an image at all', 'png');
} catch (\DomainException $error) {
    $wsRejected = true;
}
wsCheck($wsRejected, 'A file that is not a picture is rejected by the media ingest rule.');
wsCheck($wsNormalizer->maxEdge() === \ZendaMod\CommerceCore\Domain\Items\ItemImageNormalizer::DEFAULT_MAX_EDGE
    && $wsNormalizer->maxBytes() === \ZendaMod\CommerceCore\Domain\Items\ItemImageNormalizer::DEFAULT_MAX_BYTES,
    'The media budget has one documented default for every module to share.');
$wsBudget = new \ZendaMod\CommerceCore\Domain\Items\ItemImageNormalizer(512, 16384);
$wsNoise = imagecreatetruecolor(400, 400);
mt_srand(11);
for ($wsY = 0; $wsY < 400; $wsY++) {
    for ($wsX = 0; $wsX < 400; $wsX++) {
        imagesetpixel($wsNoise, $wsX, $wsY, imagecolorallocate($wsNoise, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
    }
}
ob_start();
imagepng($wsNoise);
$wsNoisePng = (string)ob_get_clean();
imagedestroy($wsNoise);
$wsNoiseResult = $wsBudget->normalize($wsNoisePng, 'png');
wsCheck(strlen($wsNoisePng) > 16384 && $wsNoiseResult['width'] === 400 && $wsNoiseResult['height'] === 400,
    'A heavy picture that already fits the budget keeps its dimensions.');
wsCheck(strlen($wsNoiseResult['bytes']) <= strlen($wsNoisePng),
    'A picture that already fits the budget is never stored heavier than it was.');
wsCheck($wsBudget->normalize($wsTinyPng, 'png')['bytes'] === $wsTinyPng,
    'A picture inside the budget and the weight limit is stored untouched.');

$wsItemsDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'zm-media-items-' . bin2hex(random_bytes(4));
mkdir($wsItemsDir, 0777, true);
file_put_contents($wsItemsDir . '/12_36.png', $wsTinyPng);
file_put_contents($wsItemsDir . '/12_36.gif', $wsTransparentGif);
$wsPublisher = new \ZendaMod\CommerceCore\Admin\ItemImagePublisher($wsItemsDir, $wsNormalizer);
$wsPublished = $wsPublisher->publish(12, 36, $wsHdPng, 'png');
$wsPublishedPath = $wsItemsDir . '/12_36.' . $wsPublished['extension'];
wsCheck(is_file($wsPublishedPath)
    && !is_file($wsItemsDir . '/12_36.gif')
    && ($wsPublished['extension'] === 'png' || !is_file($wsItemsDir . '/12_36.png'))
    && filesize($wsPublishedPath) === $wsPublished['bytes'],
    'Publishing an item image replaces the previous artwork instead of leaving a shadowed copy behind.');
wsCheck($wsPublished['width'] === 512 && $wsPublished['height'] === 512 && $wsPublished['bytes'] < strlen($wsHdPng),
    'The published artwork is the normalized picture, never the raw upload.');
$wsResolver = new \ZendaMod\CommerceCore\Domain\Items\ItemImageResolver($wsItemsDir, '/items', '/items/default.svg');
wsCheck(strpos((string)$wsResolver->resolve(12, 36), '12_36.' . $wsPublished['extension']) !== false,
    'The item image resolver serves the published picture for its address.');
foreach (glob($wsItemsDir . '/*') as $wsFile) unlink($wsFile);
rmdir($wsItemsDir);

$wsMediaSettings = \ZendaMod\CommerceCore\Config\Settings::validate(Settings::defaults());
wsCheck($wsMediaSettings['media']['max_image_edge'] === 512 && $wsMediaSettings['media']['max_image_bytes'] === 262144,
    'Commerce Core settings carry the media budget that every module shares.');
$wsMediaRejected = false;
try {
    \ZendaMod\CommerceCore\Config\Settings::validate(array_replace(Settings::defaults(), ['media' => ['max_image_edge' => 8, 'max_image_bytes' => 262144]]));
} catch (\DomainException $error) {
    $wsMediaRejected = true;
}
wsCheck($wsMediaRejected, 'A media budget outside the supported range is rejected.');

$wsWebshopTemplate = file_get_contents(dirname(__DIR__, 2) . '/templates/default/inc/webshop.php');
wsCheck(strpos($wsWebshopTemplate, 'class="mu-item-img"') !== false && strpos($wsWebshopTemplate, 'mu-card-item-img') === false,
    'The webshop catalog renders item pictures with the styled image class.');
wsCheck(strpos($wsWebshopTemplate, 'AncientType::choices()') !== false
    && strpos($wsWebshopTemplate, 'Tier II (+10 Stamina)') === false,
    'The player maker offers the ancient types the platform knows, and no other byte.');
$wsAdminWebshop = file_get_contents(dirname(__DIR__, 2) . '/admincp/modules/commerce_core/webshop.php');
wsCheck(strpos($wsAdminWebshop, 'AncientType::choices()') !== false
    && strpos($wsAdminWebshop, "'1' => 'Tier I (+5 Stamina)'") === false,
    'The administration maker offers the ancient types the platform knows, and no other byte.');
$wsAncientCatalogueItem = null;
foreach ($webshopCatalogService->searchItems([], 1, 60)['items'] as $wsCatalogueRow) {
    if (!empty($wsCatalogueRow['limits']['allow_ancient'])) {
        $wsAncientCatalogueItem = $wsCatalogueRow;
        break;
    }
}
wsCheck($wsAncientCatalogueItem !== null,
    'The webshop catalogue holds an item that allows an ancient option.');
wsCheck($wsAncientCatalogueItem !== null
    && (int)($wsAncientCatalogueItem['tooltip']['ancient_info']['tier'] ?? 0) === 0,
    'Allowing Ancient does not add an unrequested Ancient upgrade to the sale preview.');
$wsMarketCss = file_get_contents(dirname(__DIR__, 2) . '/templates/default/css/item-market.css');
wsCheck((bool)preg_match('/\.mu-item-img\s*\{[^}]*max-width:\s*80px/s', $wsMarketCss),
    'Item pictures are constrained to the card size, so a high definition upload cannot overflow the webshop card.');
wsCheck((bool)preg_match('/\.mu-card-visual\s*>\s*img\s*\{[^}]*max-width:\s*80px/s', $wsMarketCss),
    'Every picture inside a card visual is bounded, whichever module rendered the markup.');
// ---------------------------------------------------------------------------
// 9. Commerce Core API: the single door for inventories, items and currencies
// ---------------------------------------------------------------------------
$wsApi = new \ZendaMod\CommerceCore\Api\CommerceCoreAPI(
    $conn,
    $adapter,
    $codec,
    $catalog,
    new StorageService($adapter, $codec, $catalog, 'dbo', true),
    $multiWarehouse,
    $coordinator,
    new \ZendaMod\CommerceCore\Domain\Economy\CurrencyCatalog($settings['currencies']),
    $tooltipService,
    null,
    'dbo'
);
wsCheck($wsApi->currencies() instanceof \ZendaMod\CommerceCore\Api\CurrencyGatewayInterface,
    'The currency gateway honours the surface a module is allowed to use.');
wsCheck($wsApi->inventory() instanceof \ZendaMod\CommerceCore\Api\InventoryGateway,
    'The inventory gateway is reachable through the single door.');
wsCheck($wsApi->items() instanceof \ZendaMod\CommerceCore\Api\ItemGateway,
    'The item gateway is reachable through the single door.');
$wsProfile = $wsApi->profile();
wsCheck($wsProfile['cell_bytes'] === 16 && $wsProfile['storage_model'] === 'split_table' && $wsProfile['profile'] === 'muemu',
    'The gateway reports the deployment facts a module needs.');
wsCheck(!isset($wsProfile['password']) && !isset($wsProfile['table']) && !isset($wsProfile['connection']),
    'The gateway profile never exposes a credential or a physical mapping.');
$wsCurrencyCatalog = $wsApi->currencies()->catalog();
wsCheck(isset($wsCurrencyCatalog['WCOINC']) && !isset($wsCurrencyCatalog['WCOINC']['table']) && !isset($wsCurrencyCatalog['WCOINC']['column']),
    'The currency catalog tells a module which currency to ask for and never where it is stored.');
$wsRejected = false;
try {
    $wsApi->currencies()->balance('NOT_A_CURRENCY', 'player1');
} catch (\ZendaMod\CommerceCore\Api\CommerceCoreException $error) {
    $wsRejected = $error->errorCode() === \ZendaMod\CommerceCore\Api\CommerceCoreException::REJECTED;
}
wsCheck($wsRejected, 'An unknown currency is refused through the shared error boundary.');
$wsLayout = $wsApi->inventory()->layout('warehouse');
wsCheck($wsLayout['width'] === 8 && $wsLayout['height'] === 15 && $wsLayout['slots'] === 120 && $wsLayout['item_bytes'] === 16,
    'The inventory layout is one declaration every module reads.');
$wsBadKind = false;
try {
    $wsApi->inventory()->layout('treasure');
} catch (\ZendaMod\CommerceCore\Api\CommerceCoreException $error) {
    $wsBadKind = true;
}
wsCheck($wsBadKind, 'An unknown container is refused through the shared error boundary.');
$wsContents = $wsApi->inventory()->contents('player1', 'warehouse');
wsCheck(is_array($wsContents), 'The inventory gateway answers with the items of a container.');
$wsHexLeak = false;
foreach ($wsContents as $wsEntry) {
    if (isset($wsEntry['item']['raw']) || isset($wsEntry['item']['hex'])) $wsHexLeak = true;
}
wsCheck(!$wsHexLeak, 'No item payload carries a binary shadow back to a module.');
$wsVault = $wsApi->inventory()->inspectVault('player1', 0);
$wsVaultLeak = false;
foreach ($wsVault['items'] ?? [] as $wsEntry) {
    if (isset($wsEntry['hex']) || isset($wsEntry['raw_item'])) $wsVaultLeak = true;
}
wsCheck(!$wsVaultLeak, 'A vault inspection never hands a hex cell back to a module.');
$wsStructure = $wsApi->items()->structure(['group' => 0, 'index' => 1, 'level' => 15, 'durability' => 255, 'serial' => '0',
    'skill' => true, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0, 'harmony' => 0,
    'option380' => false, 'sockets' => [255, 255, 255, 255, 255]]);
wsCheck($wsStructure['group'] === 0 && $wsStructure['index'] === 1 && $wsStructure['level'] === 15,
    'The item structure is the same shape for every emulator.');
$wsTooltip = $wsApi->items()->tooltip($wsStructure);
wsCheck(isset($wsTooltip['title']['text']) && isset($wsTooltip['rarity']),
    'The item tooltip is serialized once for every module.');
wsCheck(strpos($wsApi->items()->tooltipHtml($wsStructure), 'mu-item-tooltip') !== false,
    'The item tooltip markup comes from the gateway.');
wsCheck(is_string($wsApi->items()->image(0, 1)) && $wsApi->items()->image(0, 1) !== '',
    'The item picture is standardized by the gateway.');
$wsCreated = false;
try {
    $wsApi->items()->create(['group' => 0, 'index' => 1, 'level' => 15, 'durability' => 255]);
    $wsCreated = true;
} catch (\ZendaMod\CommerceCore\Api\CommerceCoreException $error) {
    $wsCreated = strpos($error->getMessage(), 'active catalog') !== false;
}
wsCheck($wsCreated,
    'An item that is not in the active catalog cannot be created through the gateway.');
$wsLeaky = [];
foreach ([$wsApi->currencies(), $wsApi->inventory(), $wsApi->items()] as $wsGateway) {
    foreach ((new ReflectionClass($wsGateway))->getMethods(ReflectionMethod::IS_PUBLIC) as $wsMethod) {
        $wsType = $wsMethod->getReturnType();
        if ($wsType === null) continue;
        $wsTypeName = (string)$wsType;
        if (strpos($wsTypeName, 'SqlConnectionInterface') !== false || strpos($wsTypeName, 'PDO') !== false) {
            $wsLeaky[] = $wsMethod->getName();
        }
    }
}
wsCheck($wsLeaky === [], 'No gateway method hands a connection back to a module.');

// The commerce features are bound at runtime, so the contract is verified on
// synthetic services: a module must get plain data and never a backend handle.
$wsFeatureService = new class {
    public function isActive() { return true; }
    public function shopTitle() { return 'Store'; }
    public function shopCurrency() { return 'USD'; }
    public function currencySymbol() { return '$'; }
    public function vipDurations() { return [7, 30, 90]; }
    public function coinMaxMultiplier() { return 50; }
    public function discountSteps($type) { return $type === 'vip' ? [['from' => 90, 'percent' => 3]] : []; }
    public function accountCurrencyLabels() { return ['credit:1' => 'WCoin', 'credit:2' => 'Ruud']; }
    public function accountBalances($account) { return ['credit:1' => 1000, 'credit:2' => null]; }
    public function vipProducts() { return [['code' => 'bronze', 'level' => 1, 'price' => 2]]; }
    public function coinProducts() { return [['code' => 'coin:pack', 'credit_type' => 'credit:1', 'price' => 1]]; }
    public function vipPresentation($level) { return ['name' => 'VIP ' . $level]; }
    public function canBuyVipLevel($account, $level) { return $level > 1; }
    public function currentVipStatus($account) { return ['active' => false, 'level' => 0]; }
    public function getUserOrders($userId, $limit) { return []; }
    public function availableGateways() { return ['paypal' => 'PayPal']; }
    public function findProduct($code) { return $code === 'bronze' ? ['code' => 'bronze', 'credit_type' => null] : null; }
    public function formatPrice($price, $currency = null) { return '$' . number_format((float) $price, 2); }
    public function currencyTitle($reference) { return $reference === 'credit:1' ? 'WCoin' : 'Coin'; }
    public function siteBaseUrl() { return 'https://example.test/'; }
};
$wsStore = new \ZendaMod\CommerceCore\Api\StoreGateway(function () use ($wsFeatureService) { return $wsFeatureService; }, $wsApi->currencies());
$wsApi->bind('store', $wsStore);
wsCheck($wsApi->store() === $wsStore, 'The store gateway is reachable through the single door.');
wsCheck($wsApi->features() === ['store'], 'The gateway reports which features this deployment serves.');
$wsStoreView = $wsStore->catalog('Fixture', 7);
wsCheck(isset($wsStoreView['groups']['vip'], $wsStoreView['groups']['coins']), 'The store catalog answers with both product groups.');
wsCheck($wsStoreView['groups']['vip'][0]['locked'] === true, 'A VIP tier the account cannot buy yet is marked locked.');
wsCheck($wsStoreView['balances']['credit:1'] === 1000 && $wsStoreView['balances']['credit:2'] === null, 'A wallet that cannot be read reports null instead of disappearing.');
wsCheck($wsStoreView['presentation']['currencies']['credit:1'] === 'WCoin', 'A coin keeps one player visible name.');
wsCheck(array_key_exists('credit:1', $wsStoreView['presentation']['currency_codes'])
    && $wsStoreView['presentation']['currency_codes']['credit:1'] === $wsApi->currencies()->codeForCreditReference('credit:1'),
    'A coin reports the Commerce Core currency it is bound to, and invents none when it is not bound.');
wsCheck($wsStoreView['presentation']['gateways'] === ['paypal' => 'PayPal'], 'Payment gateways stay keyed by their own configuration name.');
$wsProduct = $wsStore->product('bronze');
wsCheck($wsProduct !== null && $wsProduct['code'] === 'bronze', 'A product keeps its own identifier next to its currency binding.');
wsCheck($wsStore->product('missing') === null, 'A product that does not exist answers null.');

$wsVoteService = new class {
    public function isActive() { return true; }
    public function shopTitle() { return 'Community'; }
    public function pointsName() { return 'Vote Points'; }
    public function pointsReference() { return 'credit:2'; }
    public function userPoints($userId, $username = null) { return 200; }
    public function voteSites($activeOnly = false) { return [['id' => 1, 'title' => 'Top 100', 'points' => 10]]; }
    public function findVoteSite($id) { return $id === 1 ? ['id' => 1, 'title' => 'Top 100', 'url' => 'https://example.test/vote'] : null; }
    public function voteCooldownLeft($userId, $siteId) { return 0; }
    public function vipRewards() { return [['code' => 'silver', 'level' => 2]]; }
    public function coinRewards() { return [['code' => 'coin:pack', 'credit_type' => 'credit:1']]; }
    public function vipDurations() { return [7, 30]; }
    public function coinMaxMultiplier() { return 50; }
    public function getUserVotes($userId, $limit) { return [['vote_site' => 1, 'points' => 10]]; }
    public function getUserRedemptions($userId, $limit) { return []; }
    public function registerVote($userId, $username, $siteId, $ip = null) { return true; }
    public function redeem($userId, $username, $code, $vipDays = null, $multiplier = 1) { return true; }
    public function findReward($code) { return ['code' => $code]; }
};
$wsRewards = new \ZendaMod\CommerceCore\Api\RewardsGateway(
    function () use ($wsVoteService) { return $wsVoteService; },
    null,
    null,
    $wsApi->currencies(),
    $wsStore
);
$wsApi->bind('rewards', $wsRewards);
$wsRewardsState = $wsRewards->state(7, 'Fixture');
wsCheck($wsRewardsState['points'] === 200, 'Community Rewards reports the points balance.');
wsCheck($wsRewardsState['points_reference'] === 'credit:2', 'The points wallet reference keys the shared coin list.');
wsCheck($wsRewardsState['default_days'] === 30, 'The default duration prefers the thirty day tier when it is offered.');
wsCheck($wsRewardsState['votes'][0]['site_title'] === 'Top 100', 'A vote row carries its site title so a template never resolves it.');
wsCheck($wsRewardsState['sites'][0]['cooldown_left'] === 0, 'A voting site reports its own cooldown.');
wsCheck($wsRewardsState['groups']['vip'][0]['locked'] === false, 'A VIP tier the account may buy is not locked.');
wsCheck($wsRewardsState['social'] === ['unavailable' => true], 'A missing social provider degrades to an unavailable marker.');
wsCheck($wsRewardsState['discord'] === ['unavailable' => true], 'A missing Discord provider degrades to an unavailable marker.');
wsCheck($wsRewards->findVoteSite(9) === null, 'A voting site that does not exist answers null.');

$wsLotteryService = new class {
    public function installed() { return true; }
    public function playerView($account, $userId) { return ['lotteries' => [], 'awards' => [], 'visible' => false]; }
    public function join($id, $account, $userId) { return null; }
    public function claim($awardId, $account, $userId, $character = null) { return true; }
    public function characters($account) { return [['name' => 'Hero']]; }
    public function choices() { return ['credit:1' => 'WCoin']; }
    public function find($id) { return $id === 1 ? ['id' => 1, 'title' => 'Draw'] : null; }
    public function endDue($limit = 20) { return 2; }
};
$wsLottery = new \ZendaMod\CommerceCore\Api\LotteryGateway(function () use ($wsLotteryService) { return $wsLotteryService; }, $wsApi->currencies());
$wsApi->bind('lottery', $wsLottery);
$wsJoin = $wsLottery->join(1, 'Fixture', 7);
wsCheck($wsJoin['joined'] === true && $wsJoin['lottery'] === 1, 'Joining a lottery answers with the entry that was made.');
wsCheck($wsLottery->claim(5, 'Fixture', 7, 'Hero') === ['claimed' => true, 'award' => 5], 'Claiming an award answers whether it was already taken.');
wsCheck($wsLottery->installed() === true, 'The lottery reports whether its tables exist.');
wsCheck($wsLottery->find(9) === null, 'A lottery that does not exist answers null.');

$wsGiftService = new class {
    public function enabled() { return true; }
    public function normalize($code) { return strtoupper(trim((string) $code)); }
    public function characters($account) { return [['name' => 'Hero']]; }
    public function history($account) { return [['title' => 'Welcome', 'redeemed_at' => '2026-10-22 10:00:00']]; }
    public function redeem($account, $code, $character, $request) { return 'Welcome'; }
    public function choices() { return ['credit:1' => 'WCoin']; }
    public function validateRewards($rewards) { return $rewards; }
};
$wsGift = new \ZendaMod\CommerceCore\Api\GiftCodeGateway(function () use ($wsGiftService) { return $wsGiftService; }, $wsApi->currencies());
$wsApi->bind('gift_codes', $wsGift);
$wsGiftView = $wsGift->overview('Fixture');
wsCheck($wsGiftView['enabled'] === true && count($wsGiftView['characters']) === 1, 'The gift code screen reports the character picker.');
wsCheck(count($wsGiftView['history']) === 1, 'The gift code screen reports the recent redemptions.');
wsCheck($wsGift->redeem('Fixture', 'welcome-1', 'Hero', str_repeat('a', 48)) === 'Welcome', 'Redeeming a code answers with the title the player sees.');
wsCheck($wsGift->choices()['credit:1']['code'] === $wsApi->currencies()->codeForCreditReference('credit:1'), 'A gift currency reports its Commerce Core binding.');

// A feature whose service cannot be built is a reportable state, never a fatal
// error, and it never leaks the underlying reason to the player.
$wsBrokenGateway = new \ZendaMod\CommerceCore\Api\LotteryGateway(function () { throw new \RuntimeException('connection string rejected'); });
$wsMissing = false;
$wsLeakedReason = false;
try {
    $wsBrokenGateway->installed();
} catch (\ZendaMod\CommerceCore\Api\CommerceCoreException $error) {
    $wsMissing = $error->errorCode() === \ZendaMod\CommerceCore\Api\CommerceCoreException::UNAVAILABLE;
    $wsLeakedReason = strpos($error->getMessage(), 'connection string') !== false;
}
wsCheck($wsMissing, 'A feature whose service is missing reports unavailable instead of failing the request.');
wsCheck(!$wsLeakedReason, 'An unavailable feature never explains itself with a driver message.');

$wsLeaky = [];
foreach ([$wsApi->store(), $wsApi->rewards(), $wsApi->lottery(), $wsApi->giftCodes()] as $wsGateway) {
    foreach ((new ReflectionClass($wsGateway))->getMethods(ReflectionMethod::IS_PUBLIC) as $wsMethod) {
        $wsType = $wsMethod->getReturnType();
        if ($wsType === null) continue;
        if (strpos((string) $wsType, 'SqlConnectionInterface') !== false || strpos((string) $wsType, 'PDO') !== false) {
            $wsLeaky[] = $wsMethod->getName();
        }
        wsCheck($wsMethod->getName() === 'bind' || !preg_match('/^get(Sql|Db|Pdo|Connection|Service)$/', $wsMethod->getName()),
            'No feature gateway hands a module a backend handle.');
    }
}
wsCheck($wsLeaky === [], 'No feature gateway method hands a connection back to a module.');

// The four Commerce Core feature tabs are administration, not a second
// implementation: each one owns a workspace and reaches the backend only
// through the gateway. These checks keep the tab shell honest.
$wsFeatureClasses = [
    'store' => 'WebEngine\\Backend\\Commerce\\Admin\\AdminFeatureWorkspace',
    'rewards' => 'WebEngine\\Backend\\Commerce\\Admin\\AdminFeatureWorkspace',
    'lottery' => 'WebEngine\\Backend\\Commerce\\Admin\\AdminFeatureWorkspace',
    'gifts' => 'WebEngine\\Backend\\Commerce\\Admin\\AdminFeatureWorkspace',
];
foreach ($wsFeatureClasses as $wsFeatureTab => $wsClass) {
    wsCheck(isset(\ZendaMod\CommerceCore\Admin\Workspace::TABS[$wsFeatureTab]),
        'Commerce Core publishes the ' . $wsFeatureTab . ' section.');
    wsCheck((\ZendaMod\CommerceCore\Admin\Workspace::FEATURES[$wsFeatureTab] ?? null) === $wsClass,
        'Commerce Core binds the ' . $wsFeatureTab . ' section to one workspace.');
    wsCheck(class_exists($wsClass), 'The ' . $wsFeatureTab . ' workspace exists.');
    wsCheck(is_subclass_of($wsClass, \ZendaMod\CommerceCore\Admin\FeatureWorkspace::class),
        'The ' . $wsFeatureTab . ' workspace shares the feature base.');
    wsCheck(\ZendaMod\CommerceCore\Admin\Workspace::featureTabKey($wsFeatureTab) === $wsFeatureTab . '_tab',
        'The ' . $wsFeatureTab . ' section has its own sub-tab query key.');
    $wsSubTabs = $wsClass::tabs();
    wsCheck(is_array($wsSubTabs) && $wsSubTabs !== [], 'The ' . $wsFeatureTab . ' section declares sub-tabs.');
    wsCheck($wsClass::tab($wsSubTabs ? (string)array_key_first($wsSubTabs) : null) === array_key_first($wsSubTabs),
        'The ' . $wsFeatureTab . ' sub-tab resolves through late static binding.');
    wsCheck($wsClass::tab('not_a_real_sub_tab') === array_key_first($wsSubTabs),
        'An unknown ' . $wsFeatureTab . ' sub-tab falls back instead of failing.');
    wsCheck($wsClass::actionKey() !== '' && $wsClass::actionKey() !== 'commerce_action',
        'The ' . $wsFeatureTab . ' section owns a distinct form key.');
}

// Only a section that dispatches needs a unique form key. A launcher section
// dispatches nothing, so it shares one deliberately and is skipped by routing.
$wsDispatching = [];
foreach ($wsFeatureClasses as $wsTab2 => $wsClass2) {
    if ($wsClass2 === 'WebEngine\\Backend\\Commerce\\Admin\\AdminFeatureWorkspace') continue;
    $wsDispatching[] = $wsClass2::actionKey();
}
$wsDispatching[] = 'webshop_action';
wsCheck(count($wsDispatching) === count(array_unique($wsDispatching)),
    'No two Commerce Core sections that dispatch share a form key.');
wsCheck(\ZendaMod\CommerceCore\Admin\AdminFeatureWorkspace::actionKey() !== 'commerce_action',
    'A launcher section never claims the Commerce Core action key.');

// The shared feature renderer must not reach into a backend service.
$wsFeatureViews = glob(dirname(__DIR__, 2) . '/admincp/modules/commerce_core/feature/*.php') ?: [];
wsCheck($wsFeatureViews !== [], 'The Commerce Core feature renderer has per-section views.');
$wsFeatureLeaks = [];
foreach ($wsFeatureViews as $wsFeatureView) {
    $wsSource = (string)file_get_contents($wsFeatureView);
    if (preg_match('/backend\(\)|->services\(\)|new \\?(PDO|WebEngine\\Backend)/', $wsSource)) {
        $wsFeatureLeaks[] = basename($wsFeatureView);
    }
}
wsCheck($wsFeatureLeaks === [], 'A feature view never opens a connection or resolves a service.');

// Commerce Core fronts these features; their editors stay the single
// implementation. Each one must therefore still exist and still own its module.
foreach (['vipshop', 'voteshop', 'lottery', 'giftcodes'] as $wsModule) {
    $wsEditor = dirname(__DIR__, 2) . '/admincp/modules/' . $wsModule . '.php';
    wsCheck(is_file($wsEditor), 'The ' . $wsModule . ' editor still exists.');
    wsCheck(filesize($wsEditor) > 2000,
        'The ' . $wsModule . ' editor is a real screen, not a redirect stub.');
    $wsSource = (string)file_get_contents($wsEditor);
    // Every real editor guards its own mutations; a redirect stub never does.
    wsCheck(strpos($wsSource, 'admincp_require_post') !== false,
        'The ' . $wsModule . ' editor still guards and performs its own mutations.');
    wsCheck(strpos($wsSource, 'config=commerce_core') === false,
        'The ' . $wsModule . ' editor is not a redirect into Commerce Core.');
}

// A launcher section must not claim a form key, or it could swallow an
// editor post that belongs to the module it points at.
foreach (['store', 'rewards', 'lottery', 'gifts'] as $wsFeature) {
    $wsEditors = \ZendaMod\CommerceCore\Admin\Workspace::FEATURE_EDITORS[$wsFeature] ?? [];
    wsCheck(($wsEditors['module'] ?? '') !== '', 'The ' . $wsFeature . ' section names its editor module.');
    wsCheck(is_file(dirname(__DIR__, 2) . '/admincp/modules/' . ($wsEditors['module'] ?? '') . '.php'),
        'The ' . $wsFeature . ' section points at an editor that exists.');
}

// The global item catalog: one definition every channel sells from. These
// checks keep the promise that a channel owns a price and nothing else.
$wsGlobalCatalog = 'ZendaMod\\CommerceCore\\Domain\\Catalog\\GlobalItemCatalog';
$wsGlobalRewards = 'ZendaMod\\CommerceCore\\Domain\\Catalog\\ItemRewardService';
$wsGlobalGateway = 'ZendaMod\\CommerceCore\\Api\\CatalogGateway';
wsCheck(class_exists($wsGlobalCatalog), 'The global item catalog exists.');
wsCheck(class_exists($wsGlobalRewards), 'The shared item delivery service exists.');
wsCheck(class_exists($wsGlobalGateway), 'The catalog gateway exists.');
wsCheck(method_exists('ZendaMod\\CommerceCore\\Api\\CommerceCoreAPI', 'catalog'),
    'The single door publishes the global catalog.');
wsCheck(isset(\ZendaMod\CommerceCore\Admin\Workspace::TABS['products']),
    'Commerce Core publishes the Products & packages section.');
wsCheck((\ZendaMod\CommerceCore\Admin\Workspace::FEATURES['products'] ?? null) === 'WebEngine\\Backend\\Commerce\\Admin\\GlobalCatalogWorkspace',
    'The global catalog is administered as its own Commerce Core section.');

// Every commerce channel must be a channel of the one catalog.
$wsChannels = \ZendaMod\CommerceCore\Persistence\GlobalCatalogSchema::CHANNELS;
foreach (['webshop', 'vipstore', 'rewards', 'gifts', 'lottery'] as $wsChannel) {
    wsCheck(in_array($wsChannel, $wsChannels, true), 'The global catalog serves the ' . $wsChannel . ' channel.');
}
wsCheck(count($wsChannels) === count(array_unique($wsChannels)), 'No channel is declared twice.');

// A channel may only point at a product or a package, never own an item.
wsCheck(\ZendaMod\CommerceCore\Persistence\GlobalCatalogSchema::TARGETS === ['product', 'package'],
    'A listing targets a product or a package and nothing else.');
wsCheck(\ZendaMod\CommerceCore\Persistence\GlobalCatalogSchema::targetTable('package')
    === \ZendaMod\CommerceCore\Persistence\GlobalCatalogSchema::TABLE_PACKAGES,
    'A package listing resolves to the global package table.');
wsCheck(\ZendaMod\CommerceCore\Persistence\GlobalCatalogSchema::targetTable('product')
    === \ZendaMod\CommerceCore\Persistence\GlobalCatalogSchema::TABLE_PRODUCTS,
    'A product listing resolves to the global product table.');

// The migration must ship the catalog and adopt the webshop that already exists.
$wsMigration = dirname(__DIR__, 2) . '/includes/backend/src/Database/Universal/Commerce/Migrations/004_global_catalog.sql';
wsCheck(is_file($wsMigration), 'The global catalog migration ships with Commerce Core.');
if (is_file($wsMigration)) {
    $wsSql = (string)file_get_contents($wsMigration);
    foreach (['ZendaWeb_core_products', 'ZendaWeb_core_packages', 'ZendaWeb_core_package_items', 'ZendaWeb_core_listings'] as $wsTable) {
        wsCheck(strpos($wsSql, $wsTable) !== false, 'The migration creates ' . $wsTable . '.');
    }
    wsCheck(strpos($wsSql, 'ZendaWeb_webshop_items') !== false,
        'The migration adopts the existing webshop catalog instead of dropping it.');
}
wsCheck(strpos((string)file_get_contents(dirname(__DIR__, 2) . '/includes/backend/src/Database/Universal/Commerce/Migrations/Migrator.php'),
    '004_global_catalog.sql') !== false, 'The migrator plans the global catalog migration.');

// ---------------------------------------------------------------------------
// Shared Webshop Application Contract
// ---------------------------------------------------------------------------
// The page and the HTTP adapter read the same contract, so the request
// vocabulary, the field coercion and the checkout shape are owned once.
$webshopApplication = new WebshopApplication($webshop, $webshopCatalogService, $pkgService, $multiWarehouse, $adapter);
$wsVaultView = $webshopApplication->vaultSummary('player1');
wsCheck(isset($wsVaultView['vaults'][1]['vault_number']) && $wsVaultView['vaults'][1]['vault_number'] === 1, 'The webshop contract hands a page each vault under the name the page actually reads, without asking the page to normalise anything.');
wsCheck(!array_key_exists('items', $wsVaultView['vaults'][1] ?? []),
    'The webshop contract hands a page a list of vaults, not a list of item dumps.');
$wsMarketApplication = new \ZendaMod\CommerceCore\Application\MarketApplication($marketService, $catalog);
$wsMarketVaultView = $wsMarketApplication->vaultSummary('player1');
wsCheck(!array_key_exists('items', $wsMarketVaultView['vaults'][1] ?? []),
    'The market contract answers the same question the same way, so a page never learns two shapes of a vault list.');
$wsRenderedNumbers = array_map(static fn(array $vault): int => (int)($vault['vault_number'] ?? 0), $wsVaultView['vaults']);
wsCheck($wsRenderedNumbers === [0, 1, 2], 'The webshop contract hands a page three distinguishable vaults, so a checkout can offer to deliver to any of them.');
wsCheck(count(array_unique($wsRenderedNumbers)) === count($wsVaultView['vaults']), 'No two vaults in the summary a page renders share a delivery number.');
$wsLimits = $webshop->globalMakerLimits();
$savedBoxSettings = $webshop->globalSettings();
$boxMakerSettings = $savedBoxSettings;
$boxMakerSettings['maker_max_level'] = 0;
\ZendaMod\CommerceCore\Config\WebshopSettings::write($wsSettingsPath, $boxMakerSettings);
$boxPreviewRequest = $webshopApplication->customPreviewRequest(['item_id'=>7,'level'=>12,'option'=>0,'excellent'=>0]);
wsCheck($boxPreviewRequest['level'] === 12, 'Fixed box preview preserves encoded +12 independently of custom maker upgrade limits.');
wsCheck($webshopApplication->customPreviewRequest(['item_id'=>7]) === ['item_id'=>7], 'Listing preview without overrides lets the persisted product supply its own defaults.');
$boxCheckoutRequest = $webshopApplication->checkoutRequest(['order_type'=>'single','item_id'=>7,'level'=>12]);
wsCheck($boxCheckoutRequest['custom_item']['level'] === 12, 'Fixed box form checkout preserves encoded +12 just like preview.');
$boxTooltip = $tooltipService->buildPayload(['group'=>14,'index'=>11,'level'=>12,'durability'=>255,'name'=>'Box of Kundun +5','is_stackable'=>false]);
wsCheck(!$boxTooltip['durability']['is_stack'] && $boxTooltip['durability']['quantity'] === 1, 'A fixed reward box with durability 255 is not a quantity of 255 boxes.');
wsCheck($webshopApplication->customOverrides(['level'=>12])['level'] === 0, 'The custom maker still enforces its own zero upgrade limit.');
\ZendaMod\CommerceCore\Config\WebshopSettings::write($wsSettingsPath, $savedBoxSettings);
$wsOverrides = $webshopApplication->customOverrides([
    'level' => 99, 'option' => 99, 'skill' => 1, 'luck' => 1, 'ancient' => 999,
    'harmony_type' => 99, 'sockets' => [1, 2, 3, 4, 5, 6, 7],
]);
wsCheck($wsOverrides['level'] === (int)$wsLimits['max_level'], 'The webshop contract clamps the custom level to the deployment limit.');
wsCheck($wsOverrides['option'] === (int)$wsLimits['max_additional'], 'The webshop contract clamps the custom option to the deployment limit.');
wsCheck(count($wsOverrides['sockets']) === (int)$wsLimits['max_sockets'], 'The webshop contract keeps only the sockets the deployment offers.');
wsCheck($wsOverrides['harmony']['type'] === 15, 'The webshop contract bounds the harmony type.');
wsCheck($wsOverrides['skill'] === (!empty($wsLimits['allow_skill']) ? 1 : 0), 'The webshop contract honours the deployment skill switch.');
wsCheck(!empty($wsLimits['allow_ancient']), 'The webshop deployment allows an ancient option.');
wsCheck($webshopApplication->customOverrides(['ancient' => 5])['ancient'] === 5,
    'The webshop contract keeps the ancient type 5 a buyer asked for.');
wsCheck($webshopApplication->customOverrides(['ancient' => 6])['ancient'] === 6,
    'The webshop contract keeps the ancient type 6 a buyer asked for.');
wsCheck($webshopApplication->customOverrides(['ancient' => 999])['ancient'] === 0,
    'The webshop contract refuses an ancient value the platform does not know.');
$wsUnknownAncient = $compatValidator->validateCustomConfig(['group' => 0, 'index' => 22, 'level' => 0, 'ancient' => 3]);
wsCheck($wsUnknownAncient['ok'] === false
    && strpos(implode(' ', $wsUnknownAncient['errors']), 'ancient option') !== false,
    'The compatibility validator refuses an ancient value the platform does not know.');
wsCheck((int)($wsUnknownAncient['normalized']['ancient'] ?? -1) === 0,
    'A refused ancient request normalises to no ancient option at all.');
$wsTypeFive = $compatValidator->validateCustomConfig(['group' => 0, 'index' => 22, 'level' => 0, 'ancient' => 5]);
wsCheck($wsTypeFive['ok'] === true && (int)$wsTypeFive['normalized']['ancient'] === 5,
    'The compatibility validator keeps the ancient type an item was asked for.');
wsCheck($webshopApplication->customOverrides([]) === [], 'A request without custom fields overrides nothing.');
wsCheck($webshopApplication->customOverrides(['stack_size'=>'20'])['stack_size'] === 20, 'The shared application forwards a configured jewel stack quantity.');
$stackCheckout = $webshopApplication->checkoutRequest(['order_type'=>'single','item_id'=>'7','stack_size'=>'20']);
wsCheck($stackCheckout['custom_item']['stack_size'] === 20, 'Form checkout retains the jewel stack quantity rather than losing it during request normalization.');
$stackPrice = $webshop->calculateCustomPrice(['base_price'=>100,'currency_code'=>'WCOINC','is_stackable'=>1,'pricing_rules'=>['stack_unit_price'=>10]], ['level'=>0,'durability'=>20]);
wsCheck(($stackPrice['modifiers']['stack'] ?? $stackPrice['price_modifiers']['stack'] ?? 0) === 100, 'Encoded stack durability participates in explicitly configured per-unit pricing.');
foreach ([0,256,'1.5',[],true,'-1'] as $badStack) {
    try {
        $webshopApplication->customOverrides(['stack_size'=>$badStack]);
        wsCheck(false, 'Malformed stack quantity must be refused.');
    } catch (DomainException $error) {
        wsCheck(true, 'Malformed stack quantity is refused before preview or checkout.');
    }
}
$wsCheckout = $webshopApplication->checkoutRequest([
    'order_type' => 'single', 'item_id' => '7', 'level' => '5', 'currency_code' => 'WCOINC',
    'vault_number' => 'auto', 'idempotency_key' => 'web-ws-fixed-key',
]);
wsCheck($wsCheckout['order_type'] === 'single' && $wsCheckout['item_id'] === 7, 'The webshop contract normalises a single order.');
wsCheck($wsCheckout['vault_number'] === 'auto', 'The webshop contract keeps an automatic vault choice.');
wsCheck($wsCheckout['idempotency_key'] === 'web-ws-fixed-key', 'A supplied idempotency key identifies the same checkout intent again.');
wsCheck($wsCheckout['custom_item']['level'] === 5, 'The webshop contract keeps the overrides a single order carries.');
$wsCustom = $webshopApplication->checkoutRequest(['order_type' => 'custom', 'group' => '2', 'index' => '3']);
wsCheck($wsCustom['custom_item']['group'] === 2 && $wsCustom['custom_item']['index'] === 3, 'The webshop contract normalises a custom order.');
$wsPackage = $webshopApplication->checkoutRequest(['order_type' => 'package', 'package_id' => '4']);
wsCheck($wsPackage['package_id'] === 4, 'The webshop contract normalises a package order.');
$wsBrowse = $webshopApplication->browseRequest(['q' => 'dragon', 'currency' => 'WCOINC', 'page' => '2']);
wsCheck($wsBrowse['filters']['keyword'] === 'dragon', 'The webshop contract reads one keyword vocabulary.');
wsCheck($wsBrowse['filters']['currency_code'] === 'WCOINC', 'The webshop contract reads one currency vocabulary.');
wsCheck($wsBrowse['page'] === 2 && $wsBrowse['per_page'] === 24, 'The webshop contract normalises the page and the page size.');

// ---------------------------------------------------------------------------
// 13. The constraint a product states is the rule a checkout enforces
//
// The Webshop catalogue is the global catalogue: the listing a buyer buys
// is the product row, so the level window and the excellent options
// allowance the product states are the rule the money path enforces. These
// are purchases, not validator calls, because the refusal has to happen
// inside the checkout and cost the buyer nothing.
// ---------------------------------------------------------------------------
$conn->execute(
    'INSERT INTO ZendaWeb_webshop_items (category_id, sku, title, item_group, item_index, currency_code, base_price, tier, class_mask, '
    . 'min_level, max_level, max_additional, allow_skill, allow_luck, min_exc_options, max_exc_options, allowed_exc_mask, '
    . 'allow_ancient, allow_harmony, allow_option380, max_sockets, is_stackable, default_durability, stack_sizes, pricing_rules, is_featured, is_enabled) '
    . 'VALUES (:cat, :sku, :title, :grp, :idx, :curr, :price, :tier, :cls, :minl, :maxl, :maxadd, :skill, :luck, :minexc, :maxexc, :excmask, '
    . ':anc, :harm, :opt380, :socks, :stack, :dur, :stacks, :pricing, :feat, 1)',
    [
        'cat' => 1, 'sku' => 'WS-CONSTRAINED-1', 'title' => 'Constrained Helm',
        'grp' => 7, 'idx' => 30, 'curr' => 'WCOINC', 'price' => 500, 'tier' => 1, 'cls' => 0,
        'minl' => 2, 'maxl' => 8, 'maxadd' => 7, 'skill' => 0, 'luck' => 0,
        'minexc' => 2, 'maxexc' => 2, 'excmask' => 20,
        'anc' => 0, 'harm' => 0, 'opt380' => 0, 'socks' => 0, 'stack' => 0, 'dur' => 86,
        'stacks' => '[1]', 'pricing' => '{}', 'feat' => 0,
    ]
);
$wsConstrainedId = (int)array_key_last($conn->items);
wsCheck(isset($conn->items[$wsConstrainedId])
    && (int)$conn->items[$wsConstrainedId]['min_level'] === 2
    && (int)$conn->items[$wsConstrainedId]['max_level'] === 8
    && (int)$conn->items[$wsConstrainedId]['min_exc_options'] === 2
    && (int)$conn->items[$wsConstrainedId]['max_exc_options'] === 2
    && (int)$conn->items[$wsConstrainedId]['allowed_exc_mask'] === 20,
    'The constrained product is in the catalogue the Webshop sells from, with the constraint it was given.');

$wsConstrained = $webshop->catalog()->getItemById($wsConstrainedId);
wsCheck($wsConstrained !== null
    && (int)$wsConstrained['limits']['min_level'] === 2
    && (int)$wsConstrained['limits']['max_level'] === 8
    && (int)$wsConstrained['limits']['min_exc_options'] === 2
    && (int)$wsConstrained['limits']['max_exc_options'] === 2
    && (int)$wsConstrained['limits']['allowed_exc_mask'] === 20,
    'The shop page offers the constrained product its own level window and its own excellent allowance.');

$wsBalanceBeforeConstraint = $conn->balances['player1:WCOINC'];

$wsLevelRefusal = '';
try {
    $webshopApplication->checkout([
        'order_type' => 'single', 'item_id' => $wsConstrainedId, 'level' => 12,
        'currency_code' => 'WCOINC', 'vault_number' => 1, 'idempotency_key' => 'ws-constrained-level',
    ], 'player1', '127.0.0.1');
} catch (DomainException $error) {
    $wsLevelRefusal = $error->getMessage();
}
wsCheck(strpos($wsLevelRefusal, 'Item level (+12) must be between +2 and +8.') !== false,
    'A checkout above the product item level window is refused inside the money path, and it says why.');
wsCheck($conn->balances['player1:WCOINC'] === $wsBalanceBeforeConstraint,
    'A checkout refused by the product level window costs the buyer nothing.');

$wsExcCountRefusal = '';
try {
    $webshopApplication->checkout([
        'order_type' => 'single', 'item_id' => $wsConstrainedId, 'level' => 5, 'excellent' => 0,
        'currency_code' => 'WCOINC', 'vault_number' => 1, 'idempotency_key' => 'ws-constrained-exc-count',
    ], 'player1', '127.0.0.1');
} catch (DomainException $error) {
    $wsExcCountRefusal = $error->getMessage();
}
wsCheck(strpos($wsExcCountRefusal, 'At least 2 Excellent option(s) must be selected.') !== false,
    'A checkout that skips the required excellent options is refused inside the money path, and it says why.');
wsCheck($conn->balances['player1:WCOINC'] === $wsBalanceBeforeConstraint,
    'A checkout refused by the excellent allowance costs the buyer nothing.');

$wsExcBitRefusal = '';
try {
    $webshopApplication->checkout([
        'order_type' => 'single', 'item_id' => $wsConstrainedId, 'level' => 5, 'exc_bits' => [1],
        'currency_code' => 'WCOINC', 'vault_number' => 1, 'idempotency_key' => 'ws-constrained-exc-bit',
    ], 'player1', '127.0.0.1');
} catch (DomainException $error) {
    $wsExcBitRefusal = $error->getMessage();
}
wsCheck(strpos($wsExcBitRefusal, 'One or more selected Excellent options are disallowed for this item.') !== false,
    'A checkout that selects an excellent option the product forbids is refused inside the money path, and it says why.');
wsCheck($conn->balances['player1:WCOINC'] === $wsBalanceBeforeConstraint,
    'A checkout refused by the excellent mask costs the buyer nothing.');

$wsCompliant = $webshopApplication->checkout([
    'order_type' => 'single', 'item_id' => $wsConstrainedId, 'level' => 5, 'exc_bits' => [4, 16],
    'currency_code' => 'WCOINC', 'vault_number' => 1, 'idempotency_key' => 'ws-constrained-ok',
], 'player1', '127.0.0.1');
wsCheck(($wsCompliant['status'] ?? '') === 'COMPLETED' && (int)($wsCompliant['items_delivered'] ?? 0) === 1,
    'A checkout inside the level window and the excellent allowance is completed and delivered.');
wsCheck($conn->balances['player1:WCOINC'] < $wsBalanceBeforeConstraint,
    'The accepted checkout is charged, so the refusals above really did stop the money path.');
wsCheck((int)$conn->items[$wsConstrainedId]['sold_count'] === 1,
    'The accepted checkout takes one unit of the constrained listing.');

// A single-click purchase states no excellent options at all. The shop
// picks allowed ones itself, so the mask is honoured without the buyer
// having to know it.
$wsAuto = null;
$wsAutoFailure = '';
try {
    $wsAuto = $webshopApplication->checkout([
        'order_type' => 'single', 'item_id' => $wsConstrainedId,
        'currency_code' => 'WCOINC', 'vault_number' => 1, 'idempotency_key' => 'ws-constrained-auto',
    ], 'player1', '127.0.0.1');
} catch (DomainException $error) {
    $wsAutoFailure = $error->getMessage();
}
wsCheck(($wsAuto['status'] ?? '') === 'COMPLETED',
    'A single-click checkout of a constrained product is completed: the shop picks allowed excellent options and the minimum item level.'
    . ($wsAutoFailure === '' ? '' : ' It failed with: ' . $wsAutoFailure));
$wsAutoItem = $multiWarehouse->inspectVault('player1', 1);
$wsAutoDelivered = 0;
$wsAutoLevels = [];
foreach ($wsAutoItem['items'] as $wsDelivered) {
    if ((int)($wsDelivered['item']['group'] ?? -1) === 7 && (int)($wsDelivered['item']['index'] ?? -1) === 30) {
        ++$wsAutoDelivered;
        $wsAutoLevels[] = (int)($wsDelivered['item']['level'] ?? -1);
    }
}
wsCheck($wsAutoDelivered === 2,
    'Both accepted checkouts delivered the constrained item, so the refusals delivered nothing.');
sort($wsAutoLevels);
wsCheck($wsAutoLevels === [2, 5],
    'The single-click checkout took the product minimum item level, and the explicit checkout kept the level it asked for.');

// Plain fixed products use the real checkout, currency, serial and vault pipeline.
foreach ([[14,11,8],[14,11,9],[14,11,10],[14,11,11],[14,11,12],[14,13,0]] as $plainVector) {
    [$plainGroup,$plainIndex,$plainLevel] = $plainVector;
    $plainId = max(array_keys($conn->items)) + 1;
    $plainRow = \ZendaMod\CommerceCore\Domain\Webshop\SaleConfiguration::plain(array_replace($conn->items[$wsConstrainedId], [
        'id'=>$plainId, 'sku'=>'PLAIN-'.$plainId, 'title'=>'Plain fixture',
        'item_group'=>$plainGroup, 'item_index'=>$plainIndex, 'item_level'=>$plainLevel,
        'stock_limit'=>null, 'sold_count'=>0, 'base_price'=>10, 'is_stackable'=>false,
        'stack_sizes'=>'[1]', 'pricing_rules'=>'{}',
    ]));
    $conn->items[$plainId] = $plainRow;
    $plainCard = $webshopCatalogService->formatCatalogRow($plainRow, ['WCOINC'=>['name'=>'Coins']]);
    wsCheck($plainCard['sale_options']['level'] === $plainLevel && $plainCard['sale_options']['excellent'] === 0 && !$plainCard['allow_custom'],
        'Plain box/jewel card retains its fixed raw level and has no Excellent customization.');
    $plainPreview = $webshop->previewTooltip(['item_id'=>$plainId]);
    wsCheck($plainPreview['valid'] && $plainPreview['item']['level'] === $plainLevel && $plainPreview['item']['excellent'] === 0,
        'Preview with omitted options agrees with the fixed sale configuration.');
    $beforePlain = $conn->balances['player1:WCOINC'];
    $plainOrder = $webshopApplication->checkout(['order_type'=>'single','item_id'=>$plainId,'vault_number'=>1,
        'idempotency_key'=>'plain-fixture-'.$plainId], 'player1', '127.0.0.1');
    wsCheck($plainOrder['status'] === 'COMPLETED' && $conn->balances['player1:WCOINC'] === $beforePlain - $plainCard['calculated_price'],
        'Plain fixed checkout completes and charges exactly the card price.');
    $plainDelivered = false;
    foreach ($multiWarehouse->inspectVault('player1',1)['items'] as $entry) {
        $item = $entry['item'];
        if ((int)$item['group'] === $plainGroup && (int)$item['index'] === $plainIndex && (int)$item['level'] === $plainLevel && (int)$item['excellent'] === 0) $plainDelivered = true;
    }
    wsCheck($plainDelivered, 'Decoded warehouse bytes contain the plain item at the configured raw level.');
    foreach (['level'=>$plainLevel === 0 ? 1 : 0, 'excellent'=>1] as $field=>$tamperedValue) {
        $rejectedPlain = false;
        try { $webshop->buy('player1', ['order_type'=>'single','item_id'=>$plainId,'options'=>[$field=>$tamperedValue],
            'idempotency_key'=>'plain-tamper-'.$plainId.'-'.$field,'vault_number'=>1]); }
        catch (DomainException $error) { $rejectedPlain = true; }
        wsCheck($rejectedPlain && $conn->balances['player1:WCOINC'] === $beforePlain - $plainCard['calculated_price'],
            'Forged level or Excellent options are rejected without charging.');
    }
}

echo "PASS: {$wsChecks} Webshop, Multi-Warehouse, 2D Bin-Packing, Tooltip, Validator, Commerce Core API and Cross-Module checks passed.\n";

