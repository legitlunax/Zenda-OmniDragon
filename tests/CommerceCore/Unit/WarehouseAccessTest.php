<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Contracts\AccountRepositoryInterface;
use ZendaMod\CommerceCore\Contracts\CharacterRepositoryInterface;
use ZendaMod\CommerceCore\Contracts\CurrencyProviderInterface;
use ZendaMod\CommerceCore\Contracts\DatabaseAdapterInterface;
use ZendaMod\CommerceCore\Contracts\ItemCodecInterface;
use ZendaMod\CommerceCore\Contracts\ItemSerialProviderInterface;
use ZendaMod\CommerceCore\Contracts\OnlineStatusVerifierInterface;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Contracts\StorageContainerInterface;
use ZendaMod\CommerceCore\Domain\Items\Hex16ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Storage\MultiWarehouseService;
use ZendaMod\CommerceCore\Domain\Storage\WarehouseAccess;

/**
 * The warehouse extension and the additional vaults are different things.
 *
 * A normal warehouse is one 8x15 vault. The extension is a second 8x15
 * area inside that same vault, and it is an entitlement. Additional vaults
 * are separate vault identities, and they are independent of the
 * extension. A blob that happens to be 240 cells long is a fact about a
 * column, and it establishes neither the extension nor a second vault.
 *
 * This suite drives the real service over a synthetic store, so the rules
 * are proved where they are enforced rather than restated here.
 */
return static function (callable $check, callable $throws): void {
    $codec = new Hex16ByteCodec();

    // -- A synthetic store -------------------------------------------------
    //
    // The blobs, the account state and the entitlement records are held in
    // memory. The container performs a real compare-and-swap, so a change
    // that rewrites bytes it was not supposed to touch is visible here.
    $store = new class () {
        public array $warehouse = [];
        public array $extWarehouse = [];
        public array $state = [];
        public array $entitlement = [];
        public bool $entitlementFails = false;
        public bool $entitlementAmbiguous = false;
        public bool $revokeAfterFirstEntitlementRead = false;
        public int $entitlementReads = 0;
        public int $casCount = 0;
    };

    $connection = new class ($store) implements SqlConnectionInterface {
        private $store;
        public function __construct($store) { $this->store = $store; }
        public function driver(): string { return 'synthetic'; }
        public function inTransaction(): bool { return true; }
        public function transaction(callable $operation) { return $operation($this); }
        public function execute(string $sql, array $params = []): int { return 0; }
        public function fetchOne(string $sql, array $params = []): ?array
        {
            $rows = $this->fetchAll($sql, $params);
            return $rows[0] ?? null;
        }
        public function fetchAll(string $sql, array $params = []): array
        {
            $account = (string)($params['acc'] ?? '');
            $normal = str_replace(' ', '', $sql);
            // The account state row: the selector and the count.
            if (stripos($normal, 'FROM[MuOnline].[dbo].[AccountCharacter]') !== false) {
                $row = $this->store->state[$account] ?? null;
                if (!is_array($row)) {
                    return [];
                }
                $out = [];
                if (stripos($normal, 'ASactive_vault') !== false) {
                    $out['active_vault'] = $row['active_vault'] ?? 0;
                }
                if (stripos($normal, 'ASvault_count') !== false) {
                    $out['vault_count'] = $row['vault_count'] ?? null;
                }
                return [$out];
            }
            // The extension entitlement record.
            if (stripos($normal, 'ASentitlement') !== false) {
                ++$this->store->entitlementReads;
                if ($this->store->entitlementFails) {
                    throw new RuntimeException('The entitlement source could not be read.');
                }
                if ($this->store->revokeAfterFirstEntitlementRead && $this->store->entitlementReads > 1) {
                    // The grant was withdrawn between the preflight and the
                    // write.
                    return [['entitlement' => 0, 'entitlement_expires' => '2099-01-01 00:00:00']];
                }
                $row = $this->store->entitlement[$account] ?? null;
                if (!is_array($row)) {
                    return [];
                }
                if ($this->store->entitlementAmbiguous) {
                    return [$row, $row];
                }
                $out = ['entitlement' => $row['entitlement'] ?? null];
                if (stripos($normal, 'ASentitlement_expires') !== false) {
                    $out['entitlement_expires'] = $row['entitlement_expires'] ?? null;
                }
                return [$out];
            }
            // The account's additional vault rows.
            if (stripos($normal, 'FROM[MuOnline].[dbo].[ExtWarehouse]') !== false) {
                $out = [];
                foreach ($this->store->extWarehouse[$account] ?? [] as $number => $row) {
                    $out[] = ['vault_num' => $number];
                }
                return $out;
            }
            return [];
        }
    };

    $container = function (string $kind) use ($store, $codec): StorageContainerInterface {
        return new class ($store, $codec, $kind) implements StorageContainerInterface {
            private $store;
            private $codec;
            private string $kind;
            public array $layout = [];
            public function __construct($store, $codec, string $kind) { $this->store = $store; $this->codec = $codec; $this->kind = $kind; }
            public function layout(): array { return $this->layout; }
            public function read(string $account, ?string $character = null, int $number = 0, bool $lock = false): array
            {
                if ($this->kind === 'warehouse') {
                    $row = $this->store->warehouse[$account] ?? null;
                } else {
                    $row = $this->store->extWarehouse[$account][$number] ?? null;
                }
                if (!is_array($row)) {
                    throw new DomainException('The commerce storage owner is missing or ambiguous.');
                }
                return ['binary' => (string)$row['binary'], 'money' => 0, 'locked' => false, 'kind' => $this->kind];
            }
            public function compareAndSwap(string $account, string $expected, string $replacement, ?string $character = null, int $number = 0): void
            {
                ++$this->store->casCount;
                if ($this->kind === 'warehouse') {
                    $row = $this->store->warehouse[$account] ?? null;
                } else {
                    $row = $this->store->extWarehouse[$account][$number] ?? null;
                }
                if (!is_array($row) || !hash_equals((string)$row['binary'], $expected)) {
                    throw new RuntimeException('The storage changed; no commerce change was saved.');
                }
                if ($this->kind === 'warehouse') {
                    $this->store->warehouse[$account]['binary'] = $replacement;
                } else {
                    $this->store->extWarehouse[$account][$number]['binary'] = $replacement;
                }
            }
        };
    };

    $adapter = new class ($connection, $container) implements DatabaseAdapterInterface {
        private $connection;
        private $container;
        public array $settings = [];
        public function __construct($connection, $container) { $this->connection = $connection; $this->container = $container; }
        public function connection(): SqlConnectionInterface { return $this->connection; }
        public function profile(): string { return (string)($this->settings['profile'] ?? 'muemu'); }
        public function capabilities(): array { return ['max_item_index' => 511, 'max_item_level' => 15, 'serial_bytes' => 4]; }
        public function mapping(): array { return $this->settings; }
        public function diagnostics(): array { return ['ok' => true]; }
        public function assertWritable(): void {}
        public function accounts(): AccountRepositoryInterface { return new class implements AccountRepositoryInterface {
            public function find(string $id, bool $forUpdate = false): ?array { return ['id' => $id]; }
            public function assertUsable(string $id, bool $forUpdate = false): array { return ['id' => $id]; }
        }; }
        public function characters(): CharacterRepositoryInterface { throw new LogicException('Not used.'); }
        public function storage(string $kind): StorageContainerInterface
        {
            $container = ($this->container)($kind);
            $map = $this->settings['mappings'][$kind] ?? [];
            $container->layout = [
                'item_bytes' => (int)($this->settings['item_bytes'] ?? 16),
                'slots' => (int)($map['slots'] ?? 0),
                'width' => (int)($map['width'] ?? 8),
                'height' => (int)($map['height'] ?? 15),
                'offset' => (int)($map['offset'] ?? 0),
            ];
            return $container;
        }
        public function currencies(): CurrencyProviderInterface { throw new LogicException('Not used.'); }
        public function serials(): ItemSerialProviderInterface { throw new LogicException('Not used.'); }
        public function online(): OnlineStatusVerifierInterface { return new class implements OnlineStatusVerifierInterface {
            public function isAccountOnline(string $id, bool $lock = false): bool { return false; }
            public function assertOffline(string $id, bool $lock = true): void {}
        }; }
    };

    $catalog = new ItemCatalogService(new class () {
        public function active(): ?array { return ['id' => 1, 'tag' => 'test']; }
        public function item(int $group, int $index): ?array { return ['name' => 'Kris', 'width' => 1, 'height' => 1, 'max_level' => 15, 'max_durability' => 40]; }
        public function exists(int $group, int $index): bool { return true; }
        public function list(): array { return []; }
        public function versions(): array { return []; }
    });

    /**
     * A deployment, described the way a deployment describes itself.
     */
    $deployment = function (array $overrides = []) use ($adapter): array {
        $settings = [
            'profile' => 'muemu',
            'item_bytes' => 16,
            'mappings' => [
                'warehouse' => ['database' => 'game', 'schema' => 'dbo', 'table' => 'warehouse', 'key' => 'AccountID', 'binary' => 'Items', 'money' => 'Money', 'password' => 'pw', 'slots' => 120, 'normal_slots' => 120, 'width' => 8, 'height' => 15, 'offset' => 0],
                'ext_warehouse' => ['database' => 'game', 'schema' => 'dbo', 'table' => 'ExtWarehouse', 'key' => 'AccountID', 'binary' => 'Items', 'money' => 'Money', 'password' => null, 'number' => 'Number', 'slots' => 120, 'normal_slots' => 120, 'width' => 8, 'height' => 15, 'offset' => 0, 'enabled' => true],
            ],
            'multi_warehouse' => [
                'model' => 'split_table',
                'state_table' => 'AccountCharacter',
                'state_schema' => 'dbo',
                'state_key_column' => 'Id',
                'active_vault_column' => 'ExtWarehouse',
                'vault_count_column' => 'WarehouseCount',
                'max_vaults' => 5,
                'default_unlocked' => 1,
                'chunking' => ['enabled' => false, 'chunk_slots' => null],
            ],
            'warehouse_extension' => [
                'supported' => false,
                'entitlement' => [
                    'kind' => 'column', 'database' => 'game', 'schema' => 'dbo', 'table' => 'WarehouseEntitlement',
                    'key_column' => 'AccountID', 'value_column' => 'Extension', 'expires_column' => 'ExtensionExpires',
                    'value_means' => '',
                ],
            ],
        ];
        foreach ($overrides as $path => $value) {
            $keys = explode('.', $path);
            $cursor = &$settings;
            foreach ($keys as $key) {
                if (!array_key_exists($key, $cursor) || !is_array($cursor[$key])) {
                    $cursor[$key] = [];
                }
                $cursor = &$cursor[$key];
            }
            $cursor = $value;
            unset($cursor);
        }
        $adapter->settings = $settings;
        return $settings;
    };

    $service = function () use ($connection, $adapter, $codec, $catalog): MultiWarehouseService {
        return new MultiWarehouseService($connection, $adapter, $codec, $catalog, 'dbo');
    };

    $emptyBlob = function (int $slots) use ($codec): string {
        return str_repeat("\xFF", $slots * $codec->byteSize());
    };

    // -- 1. A normal warehouse, extension disabled --------------------------
    $deployment();
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(120)]];
    $store->state = ['Tester' => ['active_vault' => 0, 'vault_count' => 1]];
    $warehouse = $service();
    $region = $warehouse->accessibleRegion('Tester', 0);
    $check($region['slots'] === 120 && $region['width'] === 8 && $region['height'] === 15,
        'A normal warehouse is one 8x15 vault of 120 slots.');
    $check($region['extension'] === false && $region['extension_slots'] === 0,
        'A 120-slot warehouse has no extension region at all.');
    $inspection = $warehouse->inspectVault('Tester', 0);
    $check($inspection['total_slots'] === 120 && $inspection['width'] === 8 && $inspection['height'] === 15,
        'A normal warehouse presents its 120 slots and nothing more.');

    // -- 2. A physical 240-slot warehouse, extension disabled ----------------
    $deployment(['mappings.warehouse.slots' => 240, 'mappings.warehouse.height' => 30]);
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    $warehouse = $service();
    $region = $warehouse->accessibleRegion('Tester', 0);
    $check($region['slots'] === 120 && $region['height'] === 15,
        'A physical 240-slot container grants 120 usable slots while the extension is disabled.');
    $check($region['physical_slots'] === 240 && $region['physical_bytes'] === 240 * 16,
        'The physical length of the container is still reported as a fact.');
    $inspection = $warehouse->inspectVault('Tester', 0);
    $check($inspection['total_slots'] === 120 && $inspection['height'] === 15,
        'A 240-slot container is presented as a 120-slot vault without the extension.');
    $check($inspection['extension'] === false && $inspection['physical_slots'] === 240,
        'The inspection says the vault is short and why.');

    // The bytes past the accessible region are not decoded.
    $occupied = str_repeat("\xFF", 120 * 16);
    $probe = new Hex16ByteCodec();
    $encoded = $probe->encode(['group' => 0, 'index' => 0, 'level' => 0, 'durability' => 1, 'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0, 'harmony' => 0, 'option380' => false, 'sockets' => [255, 255, 255, 255, 255], 'serial' => '1']);
    $store->warehouse = ['Tester' => ['binary' => $occupied . $encoded . str_repeat("\xFF", 240 * 16 - 121 * 16)]];
    $inspection = $warehouse->inspectVault('Tester', 0);
    $check($inspection['item_count'] === 0 && $inspection['items'] === [],
        'An item in the unreachable region is not decoded and not presented.');

    // -- 3. A physical 240-slot warehouse, extension enabled -----------------
    $deployment([
        'mappings.warehouse.slots' => 240,
        'mappings.warehouse.height' => 30,
        'warehouse_extension.supported' => true,
        'warehouse_extension.entitlement.value_means' => 'enabled',
    ]);
    $store->entitlement = ['Tester' => ['entitlement' => 1, 'entitlement_expires' => '2099-01-01 00:00:00']];
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    $warehouse = $service();
    $region = $warehouse->accessibleRegion('Tester', 0);
    $check($region['slots'] === 240 && $region['height'] === 30 && $region['extension'] === true,
        'An established extension grants the whole 240-slot container.');
    $inspection = $warehouse->inspectVault('Tester', 0);
    $check($inspection['total_slots'] === 240 && $inspection['extension'] === true,
        'The inspection reports the extension region as usable.');

    // -- 4. Entitlement evidence that grants nothing ------------------------
    $entitled = function () use ($deployment, $store, $emptyBlob): void {
        $deployment([
            'mappings.warehouse.slots' => 240,
            'mappings.warehouse.height' => 30,
            'warehouse_extension.supported' => true,
            'warehouse_extension.entitlement.value_means' => 'enabled',
        ]);
        $store->entitlement = ['Tester' => ['entitlement' => 1, 'entitlement_expires' => '2099-01-01 00:00:00']];
        $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    };
    $notEntitled = function (string $why) use ($service, $check): void {
        $region = $service()->accessibleRegion('Tester', 0);
        $check($region['slots'] === 120 && $region['extension'] === false,
            'The extension is not granted: '.$why);
    };

    $entitled();
    unset($store->entitlement['Tester']);
    $notEntitled('there is no entitlement record');

    $entitled();
    $store->entitlementFails = true;
    $notEntitled('the entitlement could not be read');
    $store->entitlementFails = false;

    $entitled();
    $store->entitlement = ['Tester' => ['entitlement' => 'not-a-number', 'entitlement_expires' => '2099-01-01 00:00:00']];
    $notEntitled('the entitlement value is malformed');

    $entitled();
    $store->entitlementAmbiguous = true;
    $notEntitled('the entitlement record is ambiguous');
    $store->entitlementAmbiguous = false;

    $entitled();
    $store->entitlement = ['Tester' => ['entitlement' => 1, 'entitlement_expires' => '2001-01-01 00:00:00']];
    $notEntitled('the entitlement has expired');

    $entitled();
    $store->entitlement = ['Tester' => ['entitlement' => 0, 'entitlement_expires' => '2099-01-01 00:00:00']];
    $notEntitled('the entitlement is not positive');

    // A positive integer is not an entitlement until the native meaning of
    // the field has been reviewed.
    $entitled();
    $deployment(['warehouse_extension.entitlement.value_means' => '']);
    $notEntitled('the native meaning of the entitlement field is not reviewed');

    // The extension is off until the deployment declares it.
    $entitled();
    $deployment(['warehouse_extension.supported' => false]);
    $notEntitled('the deployment does not declare extension support');

    // -- 5. Additional vaults, with and without the extension --------------
    $deployment();
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(120)]];
    $store->extWarehouse = ['Tester' => [1 => ['binary' => $emptyBlob(120)], 2 => ['binary' => $emptyBlob(120)]]];
    $store->state = ['Tester' => ['active_vault' => 0, 'vault_count' => 3]];
    $warehouse = $service();
    $state = $warehouse->getActiveVaultState('Tester');
    $check($state['unlocked_vault_ids'] === [0, 1, 2],
        'An account with its own rows and a declared count may use three vaults.');
    $check($state['active_vault_id'] === 0,
        'The active vault is the one the declared selector names.');

    // The same deployment with the extension established has the same vaults.
    $entitled();
    $store->state = ['Tester' => ['active_vault' => 0, 'vault_count' => 3]];
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    $store->extWarehouse = ['Tester' => [1 => ['binary' => $emptyBlob(120)], 2 => ['binary' => $emptyBlob(120)]]];
    $withExtension = $service()->getActiveVaultState('Tester');
    $check($withExtension['unlocked_vault_ids'] === $state['unlocked_vault_ids'],
        'The extension never creates a vault identity.');
    $check($withExtension['active_vault_id'] === $state['active_vault_id'],
        'The extension never changes the active vault.');

    // -- 6. A 240-slot blob alone establishes no second vault ----------------
    $deployment(['mappings.warehouse.slots' => 240, 'mappings.warehouse.height' => 30]);
    $store->extWarehouse = [];
    $store->state = ['Tester' => ['active_vault' => 0, 'vault_count' => null]];
    $warehouse = $service();
    $check($warehouse->getActiveVaultState('Tester')['unlocked_vault_ids'] === [0],
        'A long blob alone never establishes a second vault.');
    $check($warehouse->detectStorageModel() !== MultiWarehouseService::MODEL_BLOB_ARRAY,
        'A blob whose length is divisible by 120 is not two vaults.');

    // A deployment that declares no count column keeps the primary vault
    // only, even when the account has rows.
    $deployment(['mappings.warehouse.slots' => 240, 'mappings.warehouse.height' => 30, 'multi_warehouse.vault_count_column' => null]);
    $store->extWarehouse = ['Tester' => [1 => ['binary' => $emptyBlob(120)]]];
    $check($service()->getActiveVaultState('Tester')['unlocked_vault_ids'] === [0],
        'An account row alone is not enough: without a declared count, no additional vault is authorized.');

    // -- 7. Direct requests cannot reach what is not theirs ------------------
    $deployment();
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(120)]];
    $store->extWarehouse = ['Tester' => [1 => ['binary' => $emptyBlob(120)]]];
    $store->state = ['Tester' => ['active_vault' => 0, 'vault_count' => 1]];
    $warehouse = $service();
    $throws(static function () use ($warehouse) {
        $warehouse->readVault('Tester', 1);
    }, 'A vault the account may not use is refused by a direct read', DomainException::class);
    $throws(static function () use ($warehouse) {
        $warehouse->inspectVault('Tester', 1);
    }, 'A vault the account may not use is refused by a direct inspection', DomainException::class);
    $throws(static function () use ($warehouse) {
        $warehouse->resolveTargetVault('Tester', [['width' => 1, 'height' => 1]], 1);
    }, 'A vault the account may not use is refused by a delivery target', DomainException::class);

    // The unreachable cells of the primary vault are not writable either.
    $deployment(['mappings.warehouse.slots' => 240, 'mappings.warehouse.height' => 30]);
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    $warehouse = $service();
    $throws(static function () use ($warehouse) {
        $warehouse->readVault('Tester', 0);
        $vault = $warehouse->readVault('Tester', 0);
        $warehouse->compareAndSwapVault('Tester', 0, $vault['binary'], substr_replace($vault['binary'], str_repeat("\x00", 16), 130 * 16, 16));
    }, 'A change that rewrites an unreachable cell is refused', DomainException::class);

    // -- 8. A footprint that reaches into an unreachable cell is refused -----
    $deployment(['mappings.warehouse.slots' => 240, 'mappings.warehouse.height' => 30]);
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    $warehouse = $service();
    $access = new WarehouseAccess($adapter, $connection);
    $region = $warehouse->accessibleRegion('Tester', 0);
    $throws(static function () use ($access, $region) {
        $access->assertPlacement($region, 130, 1, 1);
    }, 'A slot in the unreachable region is refused', DomainException::class);
    $throws(static function () use ($access, $region) {
        // Slot 115 is row 14; a two-cell item would reach row 15.
        $access->assertPlacement($region, 115, 1, 2);
    }, 'An item that would reach into the unreachable region is refused', DomainException::class);
    $check(true, 'The boundary rule was exercised without a placement error.');

    // The reviewed native rule: the normal region and the extension region
    // are two areas, and an item may not cross between them.
    $entitled();
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    $warehouse = $service();
    $region = $warehouse->accessibleRegion('Tester', 0);
    $throws(static function () use ($access, $region) {
        $access->assertPlacement($region, 115, 1, 2);
    }, 'An item may not cross the boundary between the warehouse and its extension', DomainException::class);
    $access->assertPlacement($region, 120, 1, 2);
    $check(true, 'An item inside the extension region is accepted.');

    // The bin packing never places an item across the boundary.
    $placements = $warehouse->simulateBinPacking($store->warehouse['Tester']['binary'], [['width' => 1, 'height' => 2]], [], $region);
    $check($placements !== null && !in_array(115, $placements, true),
        'The bin packing does not place an item across the extension boundary.');

    // -- 9. The unreachable bytes and the other vaults are untouched ---------
    $entitled();
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    $store->extWarehouse = ['Tester' => [1 => ['binary' => $emptyBlob(120)]]];
    $store->state = ['Tester' => ['active_vault' => 0, 'vault_count' => 2]];
    $warehouse = $service();
    $tail = substr($store->warehouse['Tester']['binary'], 120 * 16);
    $otherVault = $store->extWarehouse['Tester'][1]['binary'];
    $item = [
        'binary' => $codec->encode(['group' => 0, 'index' => 0, 'level' => 0, 'durability' => 1, 'skill' => false, 'luck' => false, 'additional' => 0, 'excellent' => 0, 'ancient' => 0, 'harmony' => 0, 'option380' => false, 'sockets' => [255, 255, 255, 255, 255], 'serial' => '1']),
        'width' => 1,
        'height' => 1,
    ];
    $delivered = $warehouse->deliverItemsInTransaction('Tester', [$item], 0);
    $check($delivered['slots'] === [0] && $delivered['vault_id'] === 0, 'The delivery landed in the first usable slot of the named vault.');
    $check(hash_equals($tail, substr($store->warehouse['Tester']['binary'], 120 * 16)),
        'The bytes the account may not reach are preserved byte for byte.');
    $check(hash_equals($otherVault, $store->extWarehouse['Tester'][1]['binary']),
        'The other vault is unchanged by a delivery into this one.');

    // -- 10. A grant that was withdrawn is caught before anything is written -
    $entitled();
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(240)]];
    $warehouse = $service();
    $before = $store->warehouse['Tester']['binary'];
    // The entitlement is withdrawn between the preflight and the write.
    $store->entitlementReads = 0;
    $store->revokeAfterFirstEntitlementRead = true;
    $throws(static function () use ($warehouse, $item) {
        $warehouse->deliverItemsInTransaction('Tester', [$item], 0);
    }, 'A delivery is refused when the extension entitlement was withdrawn', DomainException::class);
    $check(hash_equals($before, $store->warehouse['Tester']['binary']),
        'A refused delivery leaves the vault exactly as it was.');
    $store->revokeAfterFirstEntitlementRead = false;

    // -- 11. Mixed primary and secondary geometry is refused outright -------
    $deployment(['mappings.ext_warehouse.slots' => 240, 'mappings.ext_warehouse.height' => 30]);
    $store->warehouse = ['Tester' => ['binary' => $emptyBlob(120)]];
    $store->extWarehouse = ['Tester' => [1 => ['binary' => $emptyBlob(240)]]];
    $store->state = ['Tester' => ['active_vault' => 0, 'vault_count' => 2]];
    $warehouse = $service();
    $throws(static function () use ($warehouse) {
        $warehouse->readVault('Tester', 1);
    }, 'A deployment that mixes primary and additional vault geometry is refused', DomainException::class);

    // -- 12. The vault vocabulary is declared, not guessed --------------------
    $deployment(['multi_warehouse.vault_count_column' => null, 'multi_warehouse.active_vault_column' => null]);
    $store->state = ['Tester' => ['active_vault' => 2, 'vault_count' => 3]];
    $store->extWarehouse = ['Tester' => [1 => ['binary' => $emptyBlob(120)]]];
    $warehouse = $service();
    $state = $warehouse->getActiveVaultState('Tester');
    $check($state['active_vault_id'] === 0,
        'A deployment that declares no selector does not read one from a column name.');
    $throws(static function () use ($warehouse) {
        $warehouse->switchActiveVault('Tester', 1);
    }, 'A vault cannot be switched where the deployment declares no selector', DomainException::class);

    // The blob-array model needs an explicit chunking contract.
    $deployment(['mappings.warehouse.chunk_count' => 2]);
    $check($service()->detectStorageModel() !== MultiWarehouseService::MODEL_BLOB_ARRAY,
        'A chunk count in the mapping is not a chunking contract.');
    $deployment(['multi_warehouse.model' => '', 'multi_warehouse.chunking' => ['enabled' => true, 'chunk_slots' => 120]]);
    $check($service()->detectStorageModel() === MultiWarehouseService::MODEL_BLOB_ARRAY,
        'An explicit chunking contract selects the blob-array model.');

    // -- 13. Detection and normalisation never activate a feature ----------
    $presets = \ZendaMod\CommerceCore\Adapters\Presets::defaults('muemu');
    $check(empty($presets['mappings']['ext_warehouse']['enabled']),
        'A preset never activates the additional-vault table.');
    $mudevs = \ZendaMod\CommerceCore\Adapters\Presets::defaults('mudevs');
    $check($mudevs['mappings']['warehouse']['slots'] === 240
        && $mudevs['mappings']['warehouse']['normal_slots'] === 120,
        'A 240-cell container declares 240 physical cells and a 120-cell normal region.');
    $detectorSource = (string)file_get_contents(dirname(__DIR__, 3).'/includes/commerce-core/Domain/Diagnostics/SchemaAutoDetector.php');
    $check(strpos($detectorSource, "ext_warehouse']['enabled'] = true") === false,
        'The detector never activates the additional-vault table from a byte count.');

    // The vocabulary can be configured at all. It could not before: the
    // settings validator rejected every key outside its own list, so the
    // multi-vault block was unreachable and every deployment silently ran
    // on the guessed column names.
    $defaults = \ZendaMod\CommerceCore\Config\Settings::defaults();
    $check(array_key_exists('multi_warehouse', $defaults) && array_key_exists('warehouse_extension', $defaults),
        'The multi-vault and extension vocabulary can be configured at all.');
    $declared = array_replace($defaults, [
        'multi_warehouse' => array_replace($defaults['multi_warehouse'], [
            'model' => 'split_table',
            'state_table' => 'AccountCharacter',
            'state_key_column' => 'Id',
            'active_vault_column' => 'ExtWarehouse',
            'vault_count_column' => 'WarehouseCount',
        ]),
        'warehouse_extension' => array_replace($defaults['warehouse_extension'], [
            'supported' => true,
            'entitlement' => array_replace($defaults['warehouse_extension']['entitlement'], [
                'kind' => 'column',
                'table' => 'WarehouseEntitlement',
                'key_column' => 'AccountID',
                'value_column' => 'Extension',
                'value_means' => 'enabled',
            ]),
        ]),
    ]);
    $validated = \ZendaMod\CommerceCore\Config\Settings::validate($declared);
    $check($validated['multi_warehouse']['vault_count_column'] === 'WarehouseCount'
        && $validated['multi_warehouse']['active_vault_column'] === 'ExtWarehouse',
        'A declared multi-vault vocabulary survives the settings validator.');
    $check($validated['warehouse_extension']['entitlement']['value_means'] === 'enabled',
        'A reviewed extension entitlement survives the settings validator.');
    $throws(static function () use ($defaults, $declared) {
        $unreviewed = $declared;
        $unreviewed['warehouse_extension']['entitlement']['value_means'] = '';
        \ZendaMod\CommerceCore\Config\Settings::validate($unreviewed);
    }, 'An extension entitlement without a reviewed native meaning is refused', DomainException::class);
    $throws(static function () use ($defaults, $declared) {
        $undeclared = $declared;
        $undeclared['multi_warehouse']['model'] = 'not-a-model';
        \ZendaMod\CommerceCore\Config\Settings::validate($undeclared);
    }, 'An unknown multi-vault model is refused', DomainException::class);
};
