<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\Commerce\AdapterFactory;
use WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate;
use WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecCatalog;
use WebEngine\Backend\Omniversal\Items\PublishedItemFormat;
use WebEngine\Backend\Omniversal\Storage\PublishedContainerGeometry;

/**
 * One table set has one geometry.
 *
 * The universal authority measures the columns of the deployment and publishes
 * what it found. The commerce contract used to carry a geometry of its own,
 * copied from a profile preset, so a deployment whose vault column holds a
 * different number of cells than the preset assumed ended up with two
 * authorities over one table: the SDK read the column the authority measured,
 * the commerce contract read the one the preset described, and the contract
 * could never be accepted against the live schema.
 *
 * These checks prove the measurement is the only geometry: the candidate
 * carries it, a container refuses to open while the contract contradicts it,
 * and a deployment the authority never measured behaves exactly as before.
 */
return static function (callable $check, callable $throws): void {
    // ---------------------------------------------------------------------
    // The published measurement
    // ---------------------------------------------------------------------

    $check(PublishedContainerGeometry::resolve(null, 'warehouse') === null, 'no registry publishes no geometry');
    $check(PublishedContainerGeometry::resolve(new CapabilityRegistry([]), 'warehouse') === null, 'a registry without evidence publishes no geometry');

    // A vault of 240 sixteen byte cells in an 8x30 grid, as measured.
    $measured = [
        'storage_readiness' => [
            'warehouse' => [
                'table' => 'warehouse', 'binary_column' => 'Items',
                'item_bytes' => 16, 'column_bytes' => 3840,
                'slots' => 240, 'normal_slots' => 120, 'width' => 8, 'height' => 30,
                'read_ready' => true, 'write_ready' => true, 'status' => 'verified',
            ],
            'inventory' => [
                'table' => 'Character', 'binary_column' => 'Inventory',
                'item_bytes' => 16, 'column_bytes' => 1728,
                'total_slots' => 108, 'width' => 8, 'height' => 12, 'offset' => 12,
                'read_ready' => true, 'write_ready' => true, 'status' => 'verified',
            ],
        ],
        'item_format' => [
            'item_bytes' => 16, 'codec' => 'muemu-16', 'codec_family' => 'extended_16byte',
            'status' => 'verified', 'reason' => 'Lossless 16-byte round-trip verified.',
        ],
    ];
    $registry = new CapabilityRegistry($measured);

    $geometry = PublishedContainerGeometry::resolve($registry, 'warehouse');
    $check($geometry !== null, 'a measured container publishes its geometry');
    $check($geometry['slots'] === 240 && $geometry['width'] === 8 && $geometry['height'] === 30, 'the published geometry is the measured one');
    $check($geometry['offset'] === 0 && $geometry['item_bytes'] === 16 && $geometry['column_bytes'] === 3840, 'the published geometry carries the cell width and the column it was measured from');
    $check($geometry['normal_slots'] === 120, 'the usable region of a measured vault is published with it');

    $inventory = PublishedContainerGeometry::resolve($registry, 'inventory');
    $check($inventory !== null && $inventory['slots'] === 108 && $inventory['offset'] === 12, 'the character inventory is published under its own domain');
    $check(PublishedContainerGeometry::resolve($registry, 'character') !== null, 'the character container answers under the contract entity name');

    // An inference is not a measurement.
    $unmeasured = $measured;
    $unmeasured['storage_readiness']['warehouse']['read_ready'] = false;
    $check(PublishedContainerGeometry::resolve(new CapabilityRegistry($unmeasured), 'warehouse') === null, 'a container that was never confirmed against a row publishes no geometry');

    // A column that does not hold a whole number of cells has no grid.
    $padded = $measured;
    $padded['storage_readiness']['warehouse']['column_bytes'] = 3848;
    $check(PublishedContainerGeometry::resolve(new CapabilityRegistry($padded), 'warehouse') === null, 'a column that is not a whole number of cells publishes no geometry');

    // A grid that does not fit in the cells the column holds is not a geometry.
    $overflow = $measured;
    $overflow['storage_readiness']['warehouse']['height'] = 31;
    $check(PublishedContainerGeometry::resolve(new CapabilityRegistry($overflow), 'warehouse') === null, 'a grid that does not fit in the measured cells publishes no geometry');

    $missing = $measured;
    $missing['storage_readiness'] = [];
    $check(PublishedContainerGeometry::resolve(new CapabilityRegistry($missing), 'warehouse') === null, 'a registry without readiness publishes no geometry');

    // ---------------------------------------------------------------------
    // The published item format
    // ---------------------------------------------------------------------

    $format = PublishedItemFormat::resolve($registry);
    $check($format !== null && $format['item_bytes'] === 16 && $format['codec'] === 'muemu-16', 'a confirmed item format publishes its width and its canonical codec');

    $unconfirmed = $measured;
    $unconfirmed['item_format']['status'] = 'detected';
    $check(PublishedItemFormat::resolve(new CapabilityRegistry($unconfirmed)) === null, 'an inferred item format publishes nothing');

    $contradiction = $measured;
    $contradiction['item_format']['item_bytes'] = 10;
    $check(PublishedItemFormat::resolve(new CapabilityRegistry($contradiction)) === null, 'a width that contradicts its codec publishes nothing');

    $unknown = $measured;
    $unknown['item_format']['codec'] = 'not-a-codec';
    $check(PublishedItemFormat::resolve(new CapabilityRegistry($unknown)) === null, 'an unknown codec publishes nothing');

    $check(ItemCodecCatalog::width('muemu-16') === 16, 'the catalog keeps one width per codec');

    // ---------------------------------------------------------------------
    // The candidate carries the measurement
    // ---------------------------------------------------------------------

    $site = ['SQL_DB_NAME' => 'SyntheticGame', 'SQL_DB_2_NAME' => 'SyntheticAccounts', 'SQL_USE_2_DB' => true];
    $commerce = Presets::defaults('muemu');
    $bindings = [
        'account' => ['_TBL_MI_', 'Me_MuOnline', ['key' => '_CLMN_USERNM_', 'blocked' => '_CLMN_BLOCCODE_', 'personal_id' => '_CLMN_SNONUMBER_']],
        'status' => ['_TBL_MS_', 'Me_MuOnline', ['key' => '_CLMN_MS_MEMBID_', 'online' => '_CLMN_CONNSTAT_']],
        'character' => ['_TBL_CHR_', 'MuOnline', ['key' => '_CLMN_CHR_NAME_', 'owner' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_', 'level' => '_CLMN_CHR_LVL_', 'binary' => '_CLMN_CHR_INV_', 'money' => '_CLMN_CHR_ZEN_']],
    ];
    $draft = ['version' => 1, 'target' => \WebEngine\Backend\Game\AutoDraftRuntime::target($site), 'mappings' => [], 'catalog' => [],
        'adapter' => ['name' => 'Synthetic universal', 'commerce_family' => 'unconfigured', 'capabilities' => []],
        'content' => [], 'capabilities' => [], 'limits' => ['character_slots' => 5], 'gens_rank_mode' => 'ordinal'];
    foreach ($bindings as $entity => [$table, $connection, $fields]) {
        $draft['mappings'][$table] = $commerce['mappings'][$entity]['table'];
        $columns = [];
        foreach ($fields as $field => $key) { $draft['mappings'][$key] = $commerce['mappings'][$entity][$field]; $columns[$key] = ['label' => $field]; }
        if ($entity === 'account') {
            foreach (['_CLMN_PASSWD_' => 'PasswordHash', '_CLMN_MEMBID_' => 'AccountNumber'] as $key => $column) {
                $draft['mappings'][$key] = $column; $columns[$key] = ['label' => $column];
            }
        }
        $draft['catalog'][$table] = ['label' => $entity, 'connection' => $connection, 'table' => ['key' => $table], 'columns' => $columns];
    }
    $draft = \WebEngine\Backend\Game\AutoDraftRuntime::validate($draft);

    $preset = Presets::defaults('muemu');
    $check($preset['mappings']['warehouse']['slots'] === 120, 'the profile preset describes a 120 cell vault');

    $candidate = CommerceCandidate::template($draft, [], $registry);
    $check($candidate['mappings']['warehouse']['slots'] === 240, 'the candidate carries the measured vault geometry');
    $check($candidate['mappings']['warehouse']['height'] === 30 && $candidate['mappings']['warehouse']['width'] === 8, 'the measured grid is carried with it');
    $check($candidate['mappings']['warehouse']['normal_slots'] === 120, 'the usable region of the measured vault is the first 120 cells');
    $check($candidate['item_bytes'] === 16 && $candidate['codec'] === 'muemu-16', 'the candidate carries the confirmed item format');

    $profileOnly = CommerceCandidate::template($draft, ['profile' => 'muemu']);
    $check($profileOnly['mappings']['warehouse']['slots'] === 120, 'a deployment the authority never measured keeps the profile geometry');
    $check($profileOnly['item_bytes'] === 16 && $profileOnly['codec'] === 'muemu-16', 'a deployment the authority never measured keeps the profile item format');

    // ---------------------------------------------------------------------
    // The container refuses to open while the contract contradicts the measurement
    // ---------------------------------------------------------------------

    $make = static function (array $settings): SqlConnectionInterface {
        return new class ($settings) implements SqlConnectionInterface {
            public array $settings;
            public string $binary;
            public function __construct(array $settings) {
                $this->settings = $settings;
                $slots = (int)($settings['mappings']['warehouse']['slots'] ?? 120);
                $this->binary = str_repeat("\xFF", $slots * (int)$settings['item_bytes']);
            }
            public function driver(): string { return 'pdo_sqlsrv'; }
            public function inTransaction(): bool { return false; }
            public function transaction(callable $operation) { return $operation($this); }
            public function execute(string $sql, array $params = []): int { return 1; }
            public function fetchOne(string $sql, array $params = []): ?array {
                $rows = $this->fetchAll($sql, $params);
                return $rows[0] ?? null;
            }
            public function fetchAll(string $sql, array $params = []): array {
                return [['binary_hex' => bin2hex($this->binary), 'binary_length' => strlen($this->binary), 'money' => 100, 'vault_password' => 0, 'character_blocked' => 0]];
            }
        };
    };

    $settings = Presets::defaults('muemu');
    $settings['game_database'] = 'SyntheticGame';
    $settings['account_database'] = 'SyntheticAccount';
    $settings['enabled'] = true;
    $settings['format_verified'] = true;
    $settings['currencies'] = ['CREDITS' => ['table' => 'Wallet', 'key' => 'AccountID', 'column' => 'Balance', 'active' => true]];

    // The contract describes 120 cells; the deployment measures 240.
    $db = $make($settings);
    $stale = AdapterFactory::create($db, $settings, [], $registry);
    $throws(static function () use ($stale) { $stale->storage('warehouse')->read('Tester'); },
        'a container whose contract contradicts the measurement refuses to open',
        \WebEngine\Backend\Database\Universal\Commerce\CommerceNotConfiguredException::class);
    $throws(static function () use ($stale) { $stale->storage('warehouse')->compareAndSwap('Tester', str_repeat("\xFF", 1920), str_repeat("\x00", 1920)); },
        'a container whose contract contradicts the measurement refuses to write',
        \WebEngine\Backend\Database\Universal\Commerce\CommerceNotConfiguredException::class);

    // The contract describes what the deployment measures: the container opens.
    $agreed = $settings;
    $agreed['mappings']['warehouse']['slots'] = 240;
    $agreed['mappings']['warehouse']['height'] = 30;
    $agreed['mappings']['warehouse']['normal_slots'] = 120;
    $agreedDb = $make($agreed);
    $accepted = AdapterFactory::create($agreedDb, $agreed, [], $registry);
    $read = $accepted->storage('warehouse')->read('Tester');
    $check(strlen($read['binary']) === 240 * 16, 'a container that agrees with the measurement reads the measured blob');
    $check($read['locked'] === false, 'a measured container is read through the same guard as before');

    // A deployment the authority never measured is untouched.
    $unmeasuredDb = $make($settings);
    $legacy = AdapterFactory::create($unmeasuredDb, $settings, []);
    $legacyRead = $legacy->storage('warehouse')->read('Tester');
    $check(strlen($legacyRead['binary']) === 120 * 16, 'a deployment without a measurement reads exactly as it did before');
    $check($legacy->publishedGeometry('warehouse') === null, 'a deployment without a measurement publishes no geometry to compare against');

    // The contract the operator imports is the one the measurement describes.
    $imported = CommerceCandidate::template($draft, ['mappings' => $settings['mappings']], $registry);
    $check($imported['mappings']['warehouse']['slots'] === 240, 'an import over a stale contract replaces the geometry with the measured one');
    $check($imported['mappings']['character']['slots'] === 108, 'the character inventory keeps the geometry of the character mapping it was given');
};
