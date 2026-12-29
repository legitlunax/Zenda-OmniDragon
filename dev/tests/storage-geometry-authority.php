<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * One table set, one geometry: the contract and the measurement must agree.
 *
 * The commerce container refuses to open while the contract describes a
 * container the deployment does not have. That refusal is the right one - it
 * is what stops a slot index from meaning two different cells - but it is only
 * useful if the contract can be repaired. The repair is the import: the
 * candidate binds the geometry the authority measured, so the reviewed
 * contract describes the container that really exists.
 *
 * This fixture proves both halves: a contract that disagrees is refused with
 * the reason, and a contract that carries the published geometry opens.
 *
 * Synthetic only: no database, no HTTP, no activation and no installed
 * configuration.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\Commerce\AdapterFactory;
use WebEngine\Backend\Database\Universal\Commerce\CommerceCandidate;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Omniversal\Storage\PublishedContainerGeometry;

$checks = 0;
function geometryCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

// The deployment measures a vault of 240 sixteen byte cells in an 8x30 grid.
$slots = 240;
$bytes = 16;
$registry = new CapabilityRegistry([
    'item_format' => ['item_bytes' => $bytes, 'codec' => 'muemu-16', 'codec_family' => 'extended_16byte', 'status' => 'verified'],
    'storage_readiness' => [
        'warehouse' => ['table' => 'Warehouse', 'binary_column' => 'Items', 'item_bytes' => $bytes,
            'column_bytes' => $slots * $bytes, 'slots' => $slots, 'normal_slots' => 120, 'width' => 8, 'height' => 30,
            'read_ready' => true, 'write_ready' => true, 'status' => 'verified'],
        'ext_warehouse' => ['table' => 'ExtWarehouse', 'binary_column' => 'Items', 'item_bytes' => $bytes,
            'column_bytes' => $slots * $bytes, 'slots' => $slots, 'normal_slots' => 120, 'width' => 8, 'height' => 30,
            'read_ready' => true, 'write_ready' => true, 'status' => 'verified'],
    ],
]);

// The published geometry is the measurement, and it is published per container.
$published = PublishedContainerGeometry::resolve($registry, 'ext_warehouse');
geometryCheck(is_array($published) && $published['slots'] === $slots && $published['height'] === 30,
    'The authority publishes the vault geometry it measured.');

$settings = Presets::defaults('muemu');
$settings['mappings']['warehouse']['table'] = 'Warehouse';
$settings['mappings']['ext_warehouse']['table'] = 'ExtWarehouse';
$settings['mappings']['ext_warehouse']['enabled'] = true;
$settings['game_database'] = 'MuOnline';
$settings['account_database'] = 'MuOnline';
$settings['enabled'] = true;
$settings['format_verified'] = true;
$settings['currencies'] = ['ZEN' => ['label' => 'Zen', 'database' => 'game', 'schema' => 'dbo',
    'table' => 'Character', 'key' => 'Name', 'column' => 'Money', 'owner' => 'character',
    'maximum' => 2000000000, 'active' => true]];

$connection = new class ($slots * $bytes) implements SqlConnectionInterface {
    public function __construct(private int $bytes) {}
    public function driver(): string { return 'pdo_sqlsrv'; }
    public function inTransaction(): bool { return false; }
    public function fetchOne(string $sql, array $params = []): ?array { $rows = $this->fetchAll($sql, $params); return $rows[0] ?? null; }
    public function fetchAll(string $sql, array $params = []): array {
        if (stripos($sql, 'AS binary_hex') === false) return [];
        return [['binary_hex' => str_repeat('FF', $this->bytes), 'binary_length' => $this->bytes, 'money' => 0, 'vault_password' => 0]];
    }
    public function execute(string $sql, array $params = []): int { throw new LogicException('No write is authorized by this fixture.'); }
    public function transaction(callable $operation) { throw new LogicException('No transaction is authorized by this fixture.'); }
};

// --- A contract that describes a vault the deployment does not have. -------
$stale = $settings;
$stale['mappings']['ext_warehouse']['slots'] = 120;
$stale['mappings']['ext_warehouse']['height'] = 15;
$staleAdapter = AdapterFactory::create($connection, $stale, [], $registry);
$refusal = '';
try { $staleAdapter->storage('ext_warehouse')->read('Tester'); }
catch (\DomainException $error) { $refusal = $error->getMessage(); }
geometryCheck($refusal !== '', 'A container whose geometry contradicts the measurement is refused.');
geometryCheck(strpos($refusal, 'measures') !== false,
    'The refusal names the measurement the deployment published.');
geometryCheck(strpos($refusal, 're-import the commerce contract') !== false,
    'The refusal names the draft step that repairs it.');

// --- The same contract, carrying the published geometry. ------------------
$repaired = $settings;
$repaired['mappings']['ext_warehouse']['slots'] = $published['slots'];
$repaired['mappings']['ext_warehouse']['width'] = $published['width'];
$repaired['mappings']['ext_warehouse']['height'] = $published['height'];
$repaired['mappings']['ext_warehouse']['offset'] = $published['offset'];
$repaired['mappings']['warehouse']['slots'] = $slots;
$repaired['mappings']['warehouse']['width'] = 8;
$repaired['mappings']['warehouse']['height'] = 30;
$repairedAdapter = AdapterFactory::create($connection, $repaired, [], $registry);
$read = $repairedAdapter->storage('ext_warehouse')->read('Tester');
geometryCheck(strlen($read['binary']) === $slots * $bytes,
    'The container opens with the geometry the measurement published.');

// --- The candidate and the template carry what the deployment measured. -----
$draft = [
    'version' => 1,
    'target' => \WebEngine\Backend\Game\AutoDraftRuntime::target(['SQL_DB_NAME' => 'MuOnline', 'SQL_USE_2_DB' => false]),
    'mappings' => [], 'catalog' => [],
    'adapter' => ['name' => 'Synthetic', 'commerce_family' => 'unconfigured', 'capabilities' => []],
    'content' => [], 'capabilities' => [], 'limits' => ['character_slots' => 5], 'gens_rank_mode' => 'ordinal',
];
$draftBindings = [
    'account' => ['_TBL_MI_', 'Me_MuOnline', ['key' => '_CLMN_USERNM_', 'blocked' => '_CLMN_BLOCCODE_', 'personal_id' => '_CLMN_SNONUMBER_']],
    'status' => ['_TBL_MS_', 'Me_MuOnline', ['key' => '_CLMN_MS_MEMBID_', 'online' => '_CLMN_CONNSTAT_']],
    'character' => ['_TBL_CHR_', 'MuOnline', ['key' => '_CLMN_CHR_NAME_', 'owner' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_', 'level' => '_CLMN_CHR_LVL_', 'binary' => '_CLMN_CHR_INV_', 'money' => '_CLMN_CHR_ZEN_']],
];
foreach ($draftBindings as $entity => [$table, $connection, $fields]) {
    $draft['mappings'][$table] = (string)$settings['mappings'][$entity]['table'];
    $columns = [];
    foreach ($fields as $field => $constant) {
        $draft['mappings'][$constant] = (string)$settings['mappings'][$entity][$field];
        $columns[$constant] = ['label' => $field];
    }
    if ($entity === 'account') {
        $draft['mappings']['_CLMN_PASSWD_'] = 'PasswordHash';
        $draft['mappings']['_CLMN_MEMBID_'] = 'AccountNumber';
        $columns['_CLMN_PASSWD_'] = ['label' => 'PasswordHash'];
        $columns['_CLMN_MEMBID_'] = ['label' => 'AccountNumber'];
    }
    $draft['catalog'][$table] = ['label' => $entity, 'connection' => $connection, 'table' => ['key' => $table], 'columns' => $columns];
}
$site = ['SQL_DB_NAME' => 'MuOnline', 'SQL_USE_2_DB' => false];
$candidate = CommerceCandidate::fromDraft($draft, $settings, $site, true, $registry);
geometryCheck($candidate['mappings']['ext_warehouse']['slots'] === $slots,
    'The candidate carries the vault geometry the deployment measured.');
geometryCheck($candidate['mappings']['ext_warehouse']['enabled'] === true,
    'The candidate enables the extended vault, because the authority published it.');
geometryCheck($candidate['mappings']['warehouse']['slots'] === $slots,
    'The candidate carries the primary vault geometry the deployment measured.');

$template = CommerceCandidate::template($draft, [], $registry);
geometryCheck($template['mappings']['ext_warehouse']['slots'] === $slots,
    'The reviewed-contract template carries the vault geometry the deployment measured.');
geometryCheck($template['mappings']['ext_warehouse']['enabled'] === true,
    'The reviewed-contract template describes the extended vault the deployment has.');

echo 'PASS: ' . $checks . " storage geometry authority checks. Synthetic deployment; no database, HTTP, activation or installed configuration.\n";
