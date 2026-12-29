<?php
declare(strict_types=1);
/**
 * Universal Database Compatibility Architecture Test Suite.
 *
 * Validates:
 * 1. Universal Database Discovery Engine (tables, columns, types, PKs, FKs, procedures, relationships, fingerprints)
 * 2. Automatic Semantic Mapping Engine (standard emulators, unknown/custom table & column names, inline master level, currencies, ambiguities, manual overrides, incompatible types)
 * 3. Automatic Server Capability Detection & CapabilityRegistry (dynamic feature flags, missing optional tables, binary item formats, Features::supports integration)
 * 4. SchemaCache & Drift Detection (atomic caching, zero-query boot, automatic drift invalidation and sync)
 * 5. UniversalDataAccess Layer (parameterized reads/writes, custom schema translation, currency adjustments, stat update offline guards)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\AdapterRegistry;
use WebEngine\Backend\Database\Universal\CapabilityDetector;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\CharacterRowNormalizer;
use WebEngine\Backend\Database\Universal\DiscoveryEngine;
use WebEngine\Backend\Database\Universal\SchemaCache;
use WebEngine\Backend\Database\Universal\SemanticMapper;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Database\Universal\UniversalDatabaseManager;
use WebEngine\Backend\Game\Features;

$checks = 0;
function udbCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
}

function udbExpectException(callable $fn, string $expectedClass, string $label): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $expectedClass) {
            udbCheck(true, $label);
            return;
        }
        throw new RuntimeException('FAIL: ' . $label . ' (got ' . get_class($e) . ': ' . $e->getMessage() . ')');
    }
    throw new RuntimeException('FAIL: ' . $label . ' (no exception thrown)');
}

/**
 * In-memory recording \dB test double for UniversalDataAccess & DiscoveryEngine.
 */
final class UniversalMockDb extends \dB
{
    public array $queries = [];
    public array $singleResults = [];
    public array $allResults = [];
    public int $affectedRows = 1;

    public bool $inTx = false;

    public function __construct()
    {
        $this->ok = true;
        $this->dead = false;
    }

    public function beginTransaction(): bool
    {
        $this->inTx = true;
        return true;
    }

    public function commit(): bool
    {
        $this->inTx = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->inTx = false;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTx;
    }

    public function transaction(callable $operation)
    {
        if ($this->inTx) throw new LogicException('Nested fixture transaction.');
        $this->beginTransaction();
        try {
            $result = $operation($this);
            $this->commit();
            return $result;
        } catch (Throwable $error) {
            $this->rollBack();
            throw $error;
        }
    }

    public function fetchOneOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'one', 'sql' => (string)$sql, 'params' => $params];
        foreach (array_reverse($this->singleResults, true) as $pattern => $result) {
            if (strpos((string)$sql, $pattern) !== false) {
                return is_callable($result) ? $result($sql, $params) : $result;
            }
        }
        return null;
    }

    public function fetchAllOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'all', 'sql' => (string)$sql, 'params' => $params];
        foreach (array_reverse($this->allResults, true) as $pattern => $result) {
            if (strpos((string)$sql, $pattern) !== false) {
                return is_callable($result) ? $result($sql, $params) : $result;
            }
        }
        return [];
    }

    public function executeOrFail($sql, array $params = [])
    {
        $this->queries[] = ['type' => 'exec', 'sql' => (string)$sql, 'params' => $params];
        return $this->affectedRows;
    }
}

/**
 * Build a synthetic customized MU Online schema where tables and columns use
 * custom/non-standard names and optional subsystems can be toggled.
 */
function buildCustomMuCatalog(bool $includeOptional = true): array
{
    $accountRows = [
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_ID', 'data_type' => 'varchar', 'max_length' => 10, 'is_primary_key' => 1],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Pwd', 'data_type' => 'varchar', 'max_length' => 20],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Guid', 'data_type' => 'int', 'max_length' => 4, 'is_identity' => 1],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Email', 'data_type' => 'varchar', 'max_length' => 50],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Block', 'data_type' => 'tinyint', 'max_length' => 1],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Sno', 'data_type' => 'char', 'max_length' => 18],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'Acct_Name', 'data_type' => 'varchar', 'max_length' => 20],
        ['table_name' => 'Custom_Accounts', 'column_name' => 'DonatePoints', 'data_type' => 'int', 'max_length' => 4],

        ['table_name' => 'AccountStatus', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_primary_key' => 1],
        ['table_name' => 'AccountStatus', 'column_name' => 'IsOnline', 'data_type' => 'tinyint', 'max_length' => 1],
        ['table_name' => 'AccountStatus', 'column_name' => 'GameServer', 'data_type' => 'varchar', 'max_length' => 20],
        ['table_name' => 'AccountStatus', 'column_name' => 'ClientIP', 'data_type' => 'varchar', 'max_length' => 15],
        ['table_name' => 'AccountStatus', 'column_name' => 'PlayTime', 'data_type' => 'int', 'max_length' => 4],
    ];

    $gameRows = [
        ['table_name' => 'AccountCharacters', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10, 'is_primary_key' => 1],
        ['table_name' => 'AccountCharacters', 'column_name' => 'SelectedChar', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot1', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot2', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot3', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot4', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'Slot5', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'AccountCharacters', 'column_name' => 'VaultExpansion', 'data_type' => 'tinyint', 'max_length' => 1],

        ['table_name' => 'Custom_Characters', 'column_name' => 'Char_Name', 'data_type' => 'varchar', 'max_length' => 10, 'is_primary_key' => 1],
        ['table_name' => 'Custom_Characters', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'Custom_Characters', 'column_name' => 'CharClass', 'data_type' => 'tinyint', 'max_length' => 1],
        ['table_name' => 'Custom_Characters', 'column_name' => 'CharLevel', 'data_type' => 'smallint', 'max_length' => 2],
        ['table_name' => 'Custom_Characters', 'column_name' => 'CharZen', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'StatPoints', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Strength', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Agility', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Vitality', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Energy', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Command', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Reset_Total', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'GrandReset_Total', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'Custom_Characters', 'column_name' => 'Inventory', 'data_type' => 'varbinary', 'max_length' => 3776],
        ['table_name' => 'Custom_Characters', 'column_name' => 'MagicList', 'data_type' => 'varbinary', 'max_length' => 180],
        ['table_name' => 'Custom_Characters', 'column_name' => 'QuestData', 'data_type' => 'varbinary', 'max_length' => 50],
        ['table_name' => 'Custom_Characters', 'column_name' => 'MapId', 'data_type' => 'smallint', 'max_length' => 2],
        ['table_name' => 'Custom_Characters', 'column_name' => 'PosX', 'data_type' => 'smallint', 'max_length' => 2],
        ['table_name' => 'Custom_Characters', 'column_name' => 'PosY', 'data_type' => 'smallint', 'max_length' => 2],
        ['table_name' => 'Custom_Characters', 'column_name' => 'RuudMoney', 'data_type' => 'int', 'max_length' => 4],

        ['table_name' => 'Warehouse', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'Warehouse', 'column_name' => 'VaultItems', 'data_type' => 'varbinary', 'max_length' => 3840],
        ['table_name' => 'Warehouse', 'column_name' => 'Zen', 'data_type' => 'int', 'max_length' => 4],

        ['table_name' => 'ExtendedWarehouse', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'ExtendedWarehouse', 'column_name' => 'Items', 'data_type' => 'varbinary', 'max_length' => 3840],
        ['table_name' => 'ExtendedWarehouse', 'column_name' => 'Money', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'ExtendedWarehouse', 'column_name' => 'VaultID', 'data_type' => 'int', 'max_length' => 4],

        ['table_name' => 'CashShopData', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10],
        ['table_name' => 'CashShopData', 'column_name' => 'WCoinC', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'CashShopData', 'column_name' => 'WCoinP', 'data_type' => 'int', 'max_length' => 4],
        ['table_name' => 'CashShopData', 'column_name' => 'GoblinPoint', 'data_type' => 'int', 'max_length' => 4],
    ];

    if ($includeOptional) {
        $gameRows = array_merge($gameRows, [
            // Inline master level columns on Custom_Characters
            ['table_name' => 'Custom_Characters', 'column_name' => 'mlLevel', 'data_type' => 'smallint', 'max_length' => 2],
            ['table_name' => 'Custom_Characters', 'column_name' => 'mlExperience', 'data_type' => 'bigint', 'max_length' => 8],
            ['table_name' => 'Custom_Characters', 'column_name' => 'mlNextExp', 'data_type' => 'bigint', 'max_length' => 8],
            ['table_name' => 'Custom_Characters', 'column_name' => 'mlPoint', 'data_type' => 'smallint', 'max_length' => 2],

            ['table_name' => 'Guilds', 'column_name' => 'G_Name', 'data_type' => 'varchar', 'max_length' => 8],
            ['table_name' => 'Guilds', 'column_name' => 'G_Master', 'data_type' => 'varchar', 'max_length' => 10],
            ['table_name' => 'Guilds', 'column_name' => 'G_Score', 'data_type' => 'int', 'max_length' => 4],
            ['table_name' => 'Guilds', 'column_name' => 'G_Mark', 'data_type' => 'varbinary', 'max_length' => 32],
            ['table_name' => 'Guilds', 'column_name' => 'G_Union', 'data_type' => 'int', 'max_length' => 4],

            ['table_name' => 'GuildMembers', 'column_name' => 'Name', 'data_type' => 'varchar', 'max_length' => 10],
            ['table_name' => 'GuildMembers', 'column_name' => 'G_Name', 'data_type' => 'varchar', 'max_length' => 8],
            ['table_name' => 'GuildMembers', 'column_name' => 'G_Status', 'data_type' => 'tinyint', 'max_length' => 1],

            ['table_name' => 'Gens_Rank', 'column_name' => 'Name', 'data_type' => 'varchar', 'max_length' => 10],
            ['table_name' => 'Gens_Rank', 'column_name' => 'Family', 'data_type' => 'int', 'max_length' => 4],
            ['table_name' => 'Gens_Rank', 'column_name' => 'Contribution', 'data_type' => 'int', 'max_length' => 4],

            ['table_name' => 'MuCastle_DATA', 'column_name' => 'MAP_SVR_GROUP', 'data_type' => 'int', 'max_length' => 4],
            ['table_name' => 'MuCastle_DATA', 'column_name' => 'OWNER_GUILD', 'data_type' => 'varchar', 'max_length' => 8],
            ['table_name' => 'MuCastle_DATA', 'column_name' => 'MONEY', 'data_type' => 'money', 'max_length' => 8],
            ['table_name' => 'MuCastle_DATA', 'column_name' => 'CASTLE_OCCUPY', 'data_type' => 'tinyint', 'max_length' => 1],

            ['table_name' => 'T_VIPList', 'column_name' => 'AccountID', 'data_type' => 'varchar', 'max_length' => 10],
            ['table_name' => 'T_VIPList', 'column_name' => 'Date', 'data_type' => 'smalldatetime', 'max_length' => 4],
            ['table_name' => 'T_VIPList', 'column_name' => 'Type', 'data_type' => 'tinyint', 'max_length' => 1],

            ['table_name' => 'RankingBloodCastle', 'column_name' => 'Name', 'data_type' => 'varchar', 'max_length' => 10],
            ['table_name' => 'RankingBloodCastle', 'column_name' => 'Score', 'data_type' => 'int', 'max_length' => 4],

            ['table_name' => 'CustomAttack', 'column_name' => 'Name', 'data_type' => 'varchar', 'max_length' => 10],
        ]);
    }

    return [
        'Me_MuOnline' => $accountRows,
        'MuOnline' => $gameRows,
    ];
}

$tmpDir = __DIR__ . '/runtime-universal-db-' . bin2hex(random_bytes(5));
mkdir($tmpDir . '/includes/config', 0700, true);
mkdir($tmpDir . '/includes/cache', 0700, true);

try {
    $discovery = new DiscoveryEngine();
    $mapper = new SemanticMapper();
    $detector = new CapabilityDetector();

    // 1. Test DiscoveryEngine & SemanticMapper on customized non-standard schema
    $customMetadata = buildCustomMuCatalog(true);
    $catalog = $discovery->fromMetadata($customMetadata);

    udbCheck(!empty($catalog['fingerprint']) && strlen($catalog['fingerprint']) === 64, 'DiscoveryEngine computes a 64-char SHA-256 schema fingerprint.');
    udbCheck($catalog['shared_database'] === false, 'Multi-database layout is detected as non-shared.');
    udbCheck(isset($catalog['connections']['Me_MuOnline']['tables']['Custom_Accounts']), 'Custom account table is indexed in Me_MuOnline.');
    udbCheck(isset($catalog['connections']['MuOnline']['tables']['Custom_Characters']), 'Custom character table is indexed in MuOnline.');
    udbCheck(in_array('Acct_ID', $catalog['connections']['Me_MuOnline']['tables']['Custom_Accounts']['primary_key'], true), 'Primary key metadata is preserved on Custom_Accounts.');

    $mapping = $mapper->map($catalog);
    udbCheck($mapping['ready'] === true, 'SemanticMapper resolves all required domains on custom-named tables and columns.');
    udbCheck($mapping['confidence'] === 100.0, 'Full required domain coverage yields 100% confidence.');
    udbCheck($mapping['constants']['_TBL_MI_'] === 'Custom_Accounts', 'SemanticMapper maps _TBL_MI_ to Custom_Accounts.');
    udbCheck($mapping['constants']['_CLMN_USERNM_'] === 'Acct_ID', 'SemanticMapper maps _CLMN_USERNM_ to Acct_ID via pattern/alias.');
    udbCheck($mapping['constants']['_CLMN_PASSWD_'] === 'Acct_Pwd', 'SemanticMapper maps _CLMN_PASSWD_ to Acct_Pwd.');
    udbCheck($mapping['constants']['_TBL_MS_'] === 'AccountStatus', 'SemanticMapper maps _TBL_MS_ to AccountStatus.');
    udbCheck($mapping['constants']['_CLMN_CONNSTAT_'] === 'IsOnline', 'SemanticMapper maps _CLMN_CONNSTAT_ to IsOnline.');
    udbCheck($mapping['constants']['_TBL_AC_'] === 'AccountCharacters', 'SemanticMapper maps _TBL_AC_ to AccountCharacters.');
    udbCheck($mapping['constants']['_TBL_CHR_'] === 'Custom_Characters', 'SemanticMapper maps _TBL_CHR_ to Custom_Characters.');
    udbCheck($mapping['constants']['_CLMN_CHR_NAME_'] === 'Char_Name', 'SemanticMapper maps _CLMN_CHR_NAME_ to Char_Name.');
    udbCheck($mapping['constants']['_CLMN_CHR_RSTS_'] === 'Reset_Total', 'SemanticMapper maps _CLMN_CHR_RSTS_ to Reset_Total.');
    udbCheck($mapping['constants']['_CLMN_CHR_GRSTS_'] === 'GrandReset_Total', 'SemanticMapper maps _CLMN_CHR_GRSTS_ to GrandReset_Total.');
    udbCheck($mapping['constants']['_TBL_MASTERLVL_'] === 'Custom_Characters', 'Inline master level columns on Custom_Characters map _TBL_MASTERLVL_ automatically.');
    udbCheck($mapping['constants']['_CLMN_ML_LVL_'] === 'mlLevel', 'Inline master level column mlLevel is mapped.');
    udbCheck(isset($mapping['currencies']['wcoinc'], $mapping['currencies']['wcoinp'], $mapping['currencies']['goblin'], $mapping['currencies']['ruud'], $mapping['currencies']['donatepoints']), 'SemanticMapper discovers CashShop, character Ruud, and custom MEMB_INFO DonatePoints currencies.');

    // 2. Test CapabilityDetector & CapabilityRegistry with full vs minimal schema
    $capabilities = $detector->detect($mapping, $catalog);
    $registry = new CapabilityRegistry($capabilities);
    udbCheck($registry->supports('resets') === true, 'CapabilityDetector enables resets when Reset_Total exists.');
    udbCheck($registry->supports('grand_resets') === true, 'CapabilityDetector enables grand_resets when GrandReset_Total exists.');
    udbCheck($registry->supports('leadership') === true, 'CapabilityDetector enables leadership when Command exists.');
    udbCheck($registry->supports('account_guid') === true, 'CapabilityDetector enables account_guid when memb_guid exists.');
    udbCheck($registry->supports('master_progression') === true && $registry->supports('inline_master_level') === true, 'CapabilityDetector detects inline master progression.');
    udbCheck($registry->supports('master_skill_reset') === false, 'CapabilityDetector disables master_skill_reset when no binary master skill column exists.');
    udbCheck($registry->supports('gens') === true && $registry->supports('gens_stored_rank') === false, 'CapabilityDetector detects Gens without stored rank column.');
    udbCheck($registry->supports('castle_siege') === true, 'CapabilityDetector detects Castle Siege.');
    udbCheck($registry->supports('guilds') === true && $registry->supports('guild_unions') === true && $registry->supports('guild_ranks') === true, 'CapabilityDetector detects Guilds, unions, and member ranks.');
    udbCheck($registry->supports('warehouse') === true && $registry->supports('ext_warehouse') === true, 'CapabilityDetector detects Warehouse and ExtendedWarehouse.');
    udbCheck($registry->supports('event_weekly_scores') === true, 'CapabilityDetector detects RankingBloodCastle weekly event scores.');
    udbCheck($registry->characterSlotsCount() === 5, 'CapabilityDetector detects 5 character slots.');
    udbCheck($registry->itemFormat()['item_bytes'] === 16, 'CapabilityDetector infers 16-byte item format from 3840B warehouse / 3776B inventory.');

    // Test Features::supports() integration with active CapabilityRegistry
    CapabilityRegistry::setActive($registry);
    udbCheck(Features::supports('master_skill_reset') === false, 'Features::supports() reflects dynamic CapabilityRegistry state.');
    udbCheck(Features::limit('character_slots') === 5, 'Features::limit("character_slots") returns dynamic slot count from CapabilityRegistry.');
    CapabilityRegistry::setActive(null);

    // 3. Test minimal schema with missing optional tables (no Gens, no Castle Siege, no Master Level, no Guilds, no Grand Resets)
    $minimalMetadata = buildCustomMuCatalog(false);
    // Remove GrandReset_Total and Command from minimal schema
    $minimalMetadata['MuOnline'] = array_values(array_filter($minimalMetadata['MuOnline'], static function (array $r): bool {
        return !in_array($r['column_name'], ['GrandReset_Total', 'Command'], true);
    }));
    $minCatalog = $discovery->fromMetadata($minimalMetadata);
    $minMapping = $mapper->map($minCatalog);
    $minCaps = $detector->detect($minMapping, $minCatalog);
    $minRegistry = new CapabilityRegistry($minCaps);

    udbCheck($minMapping['ready'] === true, 'Minimal schema without optional tables is still ready for core CMS operation.');
    udbCheck($minRegistry->supports('resets') === true, 'Resets remain supported in minimal schema.');
    udbCheck($minRegistry->supports('grand_resets') === false, 'Grand resets are dynamically disabled when column is absent.');
    udbCheck($minRegistry->supports('leadership') === false, 'Leadership is dynamically disabled when Command column is absent.');
    udbCheck($minRegistry->supports('master_progression') === false, 'Master progression is dynamically disabled when absent.');
    udbCheck($minRegistry->supports('gens') === false, 'Gens is dynamically disabled when Gens table is absent.');
    udbCheck($minRegistry->supports('castle_siege') === false, 'Castle Siege is dynamically disabled when MuCastle_DATA is absent.');
    udbCheck($minRegistry->supports('guilds') === false, 'Guilds are dynamically disabled when Guild tables are absent.');
    udbCheck($minRegistry->supports('vip_system') === false, 'VIP system is dynamically disabled when VIP table is absent.');

    // 4. Test Ambiguity Detection & Manual Override Resolution
    $ambiguousMetadata = buildCustomMuCatalog(false);
    foreach ($ambiguousMetadata['MuOnline'] as &$row) {
        if ($row['table_name'] === 'Custom_Characters') {
            $row['table_name'] = 'Hero_Profiles_A';
            $clone = $row;
            $clone['table_name'] = 'Hero_Profiles_B';
            $ambiguousMetadata['MuOnline'][] = $clone;
        }
    }
    unset($row);
    $ambCatalog = $discovery->fromMetadata($ambiguousMetadata);
    $ambMapping = $mapper->map($ambCatalog);
    udbCheck($ambMapping['ready'] === false && isset($ambMapping['ambiguities']['character']), 'Two identical custom character tables are flagged as ambiguous instead of guessed.');

    $resolvedMapping = $mapper->map($ambCatalog, ['_TBL_CHR_' => 'Hero_Profiles_A']);
    udbCheck($resolvedMapping['ready'] === true && $resolvedMapping['constants']['_TBL_CHR_'] === 'Hero_Profiles_A', 'Manual override cleanly resolves ambiguous table candidates.');

    // 5. Test Incompatible SQL Data Type Rejection
    $badTypeMetadata = buildCustomMuCatalog(false);
    foreach ($badTypeMetadata['MuOnline'] as &$row) {
        if ($row['table_name'] === 'Custom_Characters' && $row['column_name'] === 'Strength') {
            $row['data_type'] = 'varchar';
        }
    }
    unset($row);
    $badTypeCatalog = $discovery->fromMetadata($badTypeMetadata);
    $badTypeMapping = $mapper->map($badTypeCatalog);
    udbCheck($badTypeMapping['domains']['character']['columns']['strength']['status'] === 'incompatible', 'Varchar Strength column is rejected as incompatible for numeric stat role.');

    // 6. Test SchemaCache & Automatic Drift Invalidation via UniversalDatabaseManager
    $repo = new Repository($tmpDir . '/includes/config');
    $repo->save('webengine', [
        'server_files' => 'xteam',
        'SQL_DB_HOST' => '127.0.0.1',
        'SQL_DB_PORT' => '1433',
        'SQL_DB_NAME' => 'MuOnline',
        'SQL_DB_2_NAME' => 'Me_MuOnline',
        'SQL_DB_USER' => 'sa',
        'SQL_DB_PASS' => 'test',
        'SQL_PDO_DRIVER' => 2,
        'SQL_USE_2_DB' => true,
    ]);

    $mockAccountDb = new UniversalMockDb();
    $mockGameDb = new UniversalMockDb();
    $provider = new ConnectionProvider($repo, true, static function (string $logical) use ($mockAccountDb, $mockGameDb): \dB {
        return $logical === 'Me_MuOnline' ? $mockAccountDb : $mockGameDb;
    });

    $cacheFile = $tmpDir . '/includes/cache/universal-schema.cache.json';
    $manager = new UniversalDatabaseManager($provider, $repo, $cacheFile);

    $sync1 = $manager->sync($customMetadata);
    udbCheck($sync1['ready'] === true && $sync1['from_cache'] === false && $sync1['drifted'] === false, 'First sync inspects metadata and writes schema cache.');
    udbCheck(is_file($cacheFile), 'Universal schema cache file is created on disk.');

    $sync2 = $manager->sync($customMetadata);
    udbCheck($sync2['from_cache'] === true && $sync2['drifted'] === false, 'Subsequent sync with identical schema fingerprint loads directly from cache.');

    // Simulate schema drift (add a new column to Custom_Characters)
    $driftedMetadata = $customMetadata;
    $driftedMetadata['MuOnline'][] = ['table_name' => 'Custom_Characters', 'column_name' => 'NewCustomColumn', 'data_type' => 'int', 'max_length' => 4];
    $driftedCatalog = $discovery->fromMetadata($driftedMetadata);
    udbCheck($manager->cache()->hasDrift($driftedCatalog['fingerprint']) === true, 'SchemaCache::hasDrift() detects added column immediately.');

    $sync3 = $manager->sync($driftedMetadata);
    udbCheck($sync3['from_cache'] === false && $sync3['drifted'] === true && $sync3['fingerprint'] === $driftedCatalog['fingerprint'], 'Sync automatically invalidates drifted cache and persists updated schema fingerprint.');

    // 7. Test UniversalDataAccess Read & Write Operations against Custom Schema
    $dal = $manager->dataAccess();

    $mockAccountDb->singleResults['FROM [Custom_Accounts] WHERE [Acct_ID] = ?'] = [
        'username' => 'tester',
        'guid' => 42,
        'email' => 'tester@example.com',
        'block_code' => 0,
        'member_name' => 'Test User',
    ];
    $mockAccountDb->singleResults['FROM [AccountStatus] WHERE [AccountID] = ?'] = [
        'connect_stat' => 0,
        'server' => 'GameServer1',
        'ip' => '127.0.0.1',
        'online_hours' => 12,
    ];
    $mockAccountDb->singleResults['SELECT COUNT(*) AS [online] FROM [AccountStatus]'] = ['online' => 7];

    $acc = $dal->getAccount('tester');
    udbCheck(is_array($acc) && $acc['username'] === 'tester' && (int)$acc['guid'] === 42, 'UniversalDataAccess::getAccount() queries mapped Custom_Accounts table.');
    $online = $dal->getOnlineStatus('tester');
    udbCheck($online['online'] === false && $online['server'] === 'GameServer1' && $online['online_hours'] === 12, 'UniversalDataAccess::getOnlineStatus() queries mapped AccountStatus table.');
    udbCheck($dal->getOnlineCount() === 7, 'UniversalDataAccess::getOnlineCount() returns online player count.');

    $charRow = [
        'name' => 'DarkKnight',
        'account_id' => 'tester',
        'class' => '17',
        'level' => '400',
        'zen' => '50000000',
        'levelup_points' => '1500',
        'strength' => '1000',
        'agility' => '800',
        'vitality' => '500',
        'energy' => '300',
        'leadership' => '0',
        'resets' => '15',
        'grand_resets' => '2',
        'pk_kills' => '0',
        'pk_level' => '3',
        'pk_time' => '0',
        'map_number' => '0',
        'map_x' => '125',
        'map_y' => '125',
    ];
    $mockGameDb->singleResults['FROM [Custom_Characters] WHERE [Char_Name] = ?'] = $charRow;
    $mockGameDb->allResults['FROM [Custom_Characters] WHERE [AccountID] = ?'] = [$charRow];
    $mockGameDb->singleResults['FROM [AccountCharacters] WHERE [AccountID] = ?'] = [
        'slot_1' => 'DarkKnight',
        'slot_2' => 'SoulMaster',
        'slot_3' => '',
    ];

    $char = $dal->getCharacter('tester', 'DarkKnight');
    udbCheck(is_array($char) && $char['name'] === 'DarkKnight' && $char['level'] === 400 && $char['resets'] === 15 && $char['grand_resets'] === 2, 'UniversalDataAccess::getCharacter() normalizes character stats from Custom_Characters.');
    $chars = $dal->getAccountCharacters('tester');
    udbCheck(count($chars) === 1 && $chars[0]['name'] === 'DarkKnight', 'UniversalDataAccess::getAccountCharacters() lists account characters.');
    $slots = $dal->getAccountCharacterSlots('tester');
    udbCheck($slots === ['DarkKnight', 'SoulMaster'], 'UniversalDataAccess::getAccountCharacterSlots() extracts non-empty character slots.');

    // 7b. AdapterRegistry fails closed: an unmapped family is never served another emulator's adapter.
    $adapters = new AdapterRegistry();
    udbCheck(count($adapters->ids()) === 7, 'AdapterRegistry ships seven reviewed server families.');
    udbCheck($adapters->has('XTEAM') && $adapters->has('igcn-s21') && !$adapters->has('unmapped-vendor'), 'AdapterRegistry::has() resolves family ids case-insensitively and rejects unknown ids.');
    udbCheck($adapters->resolve('unmapped-vendor') === null, 'AdapterRegistry::resolve() returns null for an unmapped family instead of substituting a default.');
    udbExpectException(static function () use ($adapters): void {
        $adapters->get('unmapped-vendor');
    }, DomainException::class, 'AdapterRegistry::get() throws for an unmapped family rather than silently falling back to X-Team.');
    udbCheck($adapters->get('IGCN')->id() === 'igcn' && $adapters->get('igcn')->normalizeCharacterRow(['level' => '7'])['level'] === 7, 'AdapterRegistry::get() still resolves reviewed families and coerces character numerics.');

    $unknownFamily = new UniversalDataAccess($provider, ['adapter_family' => 'unmapped-vendor']);
    $unknownStatus = $unknownFamily->adapterFamilyStatus();
    udbCheck($unknownStatus['verified'] === false && $unknownStatus['family'] === 'unmapped-vendor' && $unknownStatus['adapter'] === '', 'UniversalDataAccess reports an unmapped family as unverified instead of attributing reads to another emulator.');
    udbCheck($unknownStatus['known'] === $adapters->ids(), 'UniversalDataAccess::adapterFamilyStatus() lists the families that can be reviewed.');
    $knownStatus = (new UniversalDataAccess($provider, ['adapter_family' => 'IGCN']))->adapterFamilyStatus();
    udbCheck($knownStatus['verified'] === true && $knownStatus['adapter'] === 'igcn', 'UniversalDataAccess reports a reviewed family as verified.');

    udbCheck(CharacterRowNormalizer::normalize(['level' => '400', 'name' => 'DarkKnight', 'zen' => 'not-a-number']) === ['level' => 400, 'name' => 'DarkKnight', 'zen' => 'not-a-number'], 'Shared CharacterRowNormalizer coerces numeric fields only and preserves everything else.');

    // Server Mode and Commerce Core are independent settings describing one physical server.
    // An isolated repository so these settings cannot clobber the mapping under test.
    mkdir($tmpDir . '/bridge-config', 0777, true);
    $bridgeRepo = new Repository($tmpDir . '/bridge-config');
    $serverModes = new \WebEngine\Backend\Game\ServerModes($root, $bridgeRepo, []);
    $bridgeRepo->save('webengine', ['server_files' => 'spk']);
    $bridgeRepo->save('commerce-core', ['profile' => 'muemu']);
    $spkVerdict = $serverModes->commerceCompatibility();
    udbCheck($spkVerdict['status'] === 'mismatch' && $spkVerdict['family'] === 'spk' && $spkVerdict['expected'] === 'spkmobile' && $spkVerdict['actual'] === 'muemu', 'ServerModes::commerceCompatibility() detects that SPK server mode is paired with a MuEMU Commerce Core profile.');
    $bridgeRepo->save('commerce-core', ['profile' => 'spkmobile']);
    udbCheck($serverModes->commerceCompatibility()['status'] === 'matched', 'ServerModes::commerceCompatibility() reports the corrected SPK pairing as matched.');
    $bridgeRepo->save('webengine', ['server_files' => 'kayito97k']);
    $bridgeRepo->save('commerce-core', ['profile' => 'kayito97k']);
    $kayitoVerdict = $serverModes->commerceCompatibility();
    udbCheck($kayitoVerdict['compatible'] === true && stripos($kayitoVerdict['detail'], 'GUID') !== false, 'A matched Kayito deployment reports compatible and keeps its GUID account identity visible.');
    $bridgeRepo->save('webengine', ['server_files' => 'igcn-s21']);
    udbCheck($serverModes->commerceCompatibility()['status'] === 'unsupported', 'A Server Mode family without a Commerce Core equivalent reports unsupported rather than guessing.');

    // Currencies
    $mockGameDb->singleResults['SELECT [WCoinC] AS [balance] FROM [CashShopData]'] = ['balance' => 1250];
    $mockGameDb->singleResults['SELECT [RuudMoney] AS [balance] FROM [Custom_Characters]'] = ['balance' => 8500];
    $mockAccountDb->singleResults['SELECT [DonatePoints] AS [balance] FROM [Custom_Accounts]'] = ['balance' => 300];

    udbCheck($dal->getCurrencyBalance('tester', 'wcoinc') === 1250, 'UniversalDataAccess::getCurrencyBalance() reads WCoinC.');
    udbCheck($dal->getCurrencyBalance('tester', 'ruud', 'DarkKnight') === 8500, 'UniversalDataAccess::getCurrencyBalance() reads character-scoped RuudMoney.');
    udbCheck($dal->getCurrencyBalance('tester', 'donatepoints') === 300, 'UniversalDataAccess::getCurrencyBalance() reads custom DonatePoints on Custom_Accounts.');

    $newBalance = $dal->adjustCurrencyBalance('tester', 'wcoinc', -250);
    $execQueries = array_values(array_filter($mockGameDb->queries, static function (array $q): bool {
        return $q['type'] === 'exec';
    }));
    $lastExec = end($execQueries);
    udbCheck(is_array($lastExec) && strpos($lastExec['sql'], 'UPDATE [CashShopData] SET [WCoinC] = [WCoinC] - ? WHERE [AccountID] = ? AND [WCoinC] >= ?') !== false && $lastExec['params'] === [250, 'tester', 250], 'UniversalDataAccess::adjustCurrencyBalance() uses atomic non-negative guard on debit.');

    // Character stat updates
    // Explicit zero grace applies only to this synthetic timestamp-free schema.
    $statMapping = $dal->mapping();
    // This column-translation fixture isolates stat writes from unrelated inferred
    // activity tables; UniversalSdkTest separately exercises fail-closed activity.
    $statMapping['offline_systems'] = [];
    $statDal = new UniversalDataAccess($provider, $statMapping, $dal->capabilities(), null, ['disconnect_grace_seconds' => 0]);
    $mockGameDb->allResults[' AS account_id'] = [['account_id' => 'tester']];
    $mockGameDb->allResults[' AS online'] = [['online' => 0]];
    $mockGameDb->allResults[' AS [stat_0]'] = [['stat_0' => 1000, 'stat_1' => 1500]];
    $updated = $statDal->updateCharacterStats('DarkKnight', ['strength' => 1500, 'levelup_points' => 1000], 'tester');
    $statExec = end($mockGameDb->queries);
    udbCheck($updated === true && strpos($statExec['sql'], 'UPDATE [MuOnline].[dbo].[Custom_Characters] SET [Strength] = ?, [StatPoints] = ? WHERE [Char_Name] = ? AND [AccountID] = ? AND [Strength] = ? AND [StatPoints] = ?') !== false && $statExec['params'] === [1500, 1000, 'DarkKnight', 'tester', 1000, 1500], 'UniversalDataAccess::updateCharacterStats() uses qualified mapped ownership and stat CAS bindings.');

    // Verify online account blocks character stat updates
    $mockAccountDb->singleResults['FROM [AccountStatus] WHERE [AccountID] = ?'] = ['connect_stat' => 1, 'server' => 'GS1', 'ip' => '127.0.0.1', 'online_hours' => 1];
    $mockGameDb->allResults[' AS online'] = [['online' => 1]];
    udbExpectException(static function () use ($statDal): void {
        $statDal->updateCharacterStats('DarkKnight', ['strength' => 1600], 'tester');
    }, DomainException::class, 'UniversalDataAccess::updateCharacterStats() rejects stat mutation while account is online.');

    // 8. Test ItemCodecFramework (10B, 16B, 32B verified, 32B opaque read-only, geometry & equipment slots)
    $codecFramework = new \WebEngine\Backend\Database\Universal\ItemCodecFramework($root);
    $rt10 = $codecFramework->verifyRoundTrip('kayito97k-10');
    $rt16 = $codecFramework->verifyRoundTrip('muemu-16');
    $rt32Verified = $codecFramework->verifyRoundTrip('custom-32', 'muemu16-serial64-tailff-v1');
    $rt32Opaque = $codecFramework->verifyRoundTrip('custom-32', null);

    udbCheck($rt10['write_ready'] === true && $rt10['status'] === 'verified' && $rt10['item_bytes'] === 10, 'ItemCodecFramework verifies lossless 10-byte round-trip.');
    udbCheck($rt16['write_ready'] === true && $rt16['status'] === 'verified' && $rt16['item_bytes'] === 16, 'ItemCodecFramework verifies lossless 16-byte round-trip.');
    udbCheck($rt32Verified['write_ready'] === true && $rt32Verified['status'] === 'verified' && $rt32Verified['item_bytes'] === 32, 'ItemCodecFramework verifies lossless 32-byte round-trip when trusted layout is provided.');
    udbCheck($rt32Opaque['read_ready'] === true && $rt32Opaque['write_ready'] === false && $rt32Opaque['status'] === 'read_only', 'Unverified 32-byte codec layout is marked read_only and blocks writes.');

    $badGeo = $codecFramework->resolveStorageGeometry('inventory', 1733, 16);
    udbCheck($badGeo['status'] === 'detected' && $badGeo['exact_multiple'] === false, 'A padded vendor column (1733B / 16B) is detected instead of rejected: its capacity exceeds a whole number of cells.');
    $paddedMapping = $mapping;
    $paddedMapping['domains']['character']['columns']['inventory']['max_length'] = 1733;
    $paddedMapping['domains']['warehouse']['columns']['items']['max_length'] = 1733;
    $paddedCapabilities = $detector->detect($paddedMapping, $catalog);
    udbCheck($paddedCapabilities['storage_readiness']['inventory']['read_ready'] === true
        && $paddedCapabilities['storage_readiness']['inventory']['write_ready'] === false,
        'A padded vendor column keeps inventory reads available and blocks inventory writes.');
    $spkGeo = $codecFramework->resolveStorageGeometry('inventory', 3776, 32, 'spk');
    udbCheck($spkGeo['status'] === 'verified' && $spkGeo['slots'] === 118 && $spkGeo['offset'] === 22 && $spkGeo['height'] === 12, 'SPK 3776B inventory resolves to 118 slots (22 equipment + 8x12 grid at 32B).');
    $s21Geo = $codecFramework->resolveStorageGeometry('inventory', 5975, 25);
    udbCheck($s21Geo['status'] === 'verified' && $s21Geo['slots'] === 239 && $s21Geo['item_bytes'] === 25, 'The Season 21 5975B inventory resolves to 239 cells of 25 bytes.');
    $s21WhGeo = $codecFramework->resolveStorageGeometry('warehouse', 6000, 25);
    udbCheck($s21WhGeo['status'] === 'verified' && $s21WhGeo['slots'] === 240 && $s21WhGeo['height'] === 30, 'The Season 21 6000B warehouse resolves to 240 cells of 25 bytes.');
    $rt25 = $codecFramework->verifyRoundTrip('mudevs-25', 'mudevs-s21-25byte-v1');
    udbCheck($rt25['read_ready'] === true && $rt25['write_ready'] === false && $rt25['item_bytes'] === 25, 'The 25-byte Season 21 cell is readable but stays read-only without a reviewed writer.');
    udbCheck(\WebEngine\Backend\Database\Universal\ItemCodecFramework::byteWidthForCodec('mudevs-25') === 25, 'The Season 21 codec reports a 25-byte cell width.');
    $s21Mapping = $mapping;
    $s21Mapping['adapter_family'] = 'mudevs-s21';
    $s21Capabilities = $detector->detect($s21Mapping, $catalog);
    udbCheck($s21Capabilities['item_format']['item_bytes'] === 25
        && $s21Capabilities['item_format']['codec_family'] === 's21_25byte'
        && $s21Capabilities['item_format']['layout_id'] === 'mudevs-s21-25byte-v1',
        'The Season 21 family is detected as a 25-byte storage cell.');
    udbCheck(count($codecFramework->describeEquipmentSlots(12)) === 12 && count($codecFramework->describeEquipmentSlots(22)) === 22, 'Equipment slot descriptions support both 12-slot and 22-slot headers.');

    // 9. Test CommerceCoreFusion & Operation-Specific Capability Registry
    udbCheck($registry->supportsOperation('inventory.read') === true && $registry->supportsOperation('inventory.write') === true, 'CapabilityRegistry verifies inventory.read and inventory.write.');
    udbCheck($registry->supportsOperation('equipment.read') === true && $registry->supportsOperation('equipment.write') === true, 'CapabilityRegistry verifies equipment.read and equipment.write.');
    udbCheck($registry->supportsOperation('warehouse.read') === true && $registry->supportsOperation('warehouse.deposit') === true && $registry->supportsOperation('warehouse.withdraw') === true, 'CapabilityRegistry verifies warehouse read, deposit, and withdraw.');
    udbCheck($registry->supportsOperation('ext_warehouse.read') === true && $registry->supportsOperation('ext_warehouse.write') === true, 'CapabilityRegistry verifies ext_warehouse.read and ext_warehouse.write.');
    udbCheck($registry->supportsOperation('commerce.webshop') === true && $registry->supportsOperation('commerce.market_listing') === true && $registry->supportsOperation('commerce.workshop_craft') === true, 'CapabilityRegistry verifies CommerceCore WebShop, Market, and Workshop operations.');
    udbCheck($registry->commerceReadiness()['overall_status'] === 'verified' && $registry->commerceReadiness()['ready_count'] === 13, 'CommerceCoreFusion reports all 13 CommerceCore modules verified on complete schema.');

    // Verify operation downgrade when online status domain is missing
    $noOnlineMeta = $customMetadata;
    $noOnlineMeta['Me_MuOnline'] = array_values(array_filter($noOnlineMeta['Me_MuOnline'], static function (array $r): bool {
        return $r['table_name'] !== 'AccountStatus';
    }));
    $noOnlineCat = $discovery->fromMetadata($noOnlineMeta);
    $noOnlineMap = $mapper->map($noOnlineCat);
    $noOnlineCaps = $detector->detect($noOnlineMap, $noOnlineCat);
    $noOnlineReg = new CapabilityRegistry($noOnlineCaps);
    udbCheck($noOnlineReg->supportsOperation('inventory.read') === true && $noOnlineReg->supportsOperation('inventory.write') === false, 'When online status table is missing, inventory.read remains supported while inventory.write is blocked.');
    udbCheck($noOnlineReg->supportsOperation('warehouse.read') === true && $noOnlineReg->supportsOperation('warehouse.deposit') === false, 'When online status table is missing, warehouse.read remains supported while warehouse.deposit is blocked.');

    // 10. Test UniversalStorageEngine (Inventory, Equipment, Warehouse, ExtWarehouse, Move/Insert/Remove & CAS)
    $mockAccountDb->singleResults['FROM [AccountStatus] WHERE [AccountID] = ?'] = ['connect_stat' => 0, 'server' => 'GS1', 'ip' => '127.0.0.1', 'online_hours' => 1];

    $swordItem = [
        'group' => 0,
        'index' => 19,
        'level' => 13,
        'durability' => 255,
        'serial' => '99887766',
        'skill' => true,
        'luck' => true,
        'additional' => 4,
        'excellent' => 63,
        'ancient' => 0,
        'harmony' => 0,
        'option380' => true,
        'sockets' => [255, 255, 255, 255, 255],
    ];
    $encodedSword = $dal->encodeItem($swordItem, 'muemu-16');
    udbCheck(strlen($encodedSword) === 16, 'UniversalDataAccess::encodeItem() encodes a 16-byte item binary.');

    // Build a 236-slot (3776B) inventory blob with Sword equipped in slot 0 (Left Hand)
    $invBlob = str_repeat("\xFF", 3776);
    $invBlob = substr_replace($invBlob, $encodedSword, 0, 16);
    $invHex = strtoupper(bin2hex($invBlob));

    // Build a 240-slot (3840B) warehouse blob (all empty)
    $whBlob = str_repeat("\xFF", 3840);
    $whHex = strtoupper(bin2hex($whBlob));

    $mockGameDb->singleResults['CONVERT(varchar(max), [Inventory], 2)'] = static function () use (&$invHex): array {
        return ['id_val' => 'DarkKnight', 'account_id' => 'tester', 'hex_blob' => $invHex, 'money' => 50000000, 'vault_pw' => 0];
    };
    $mockGameDb->singleResults['FROM [Warehouse]'] = static function () use (&$whHex): array {
        return ['id_val' => 'tester', 'account_id' => 'tester', 'hex_blob' => $whHex, 'money' => 10000000, 'vault_pw' => 0];
    };
    $mockGameDb->singleResults['FROM [ExtendedWarehouse]'] = [
        'id_val' => 'tester', 'account_id' => 'tester', 'hex_blob' => $whHex, 'money' => 250000, 'vault_pw' => 0,
    ];

    $charInv = $dal->getCharacterInventory('DarkKnight', 'tester');
    udbCheck(is_array($charInv) && $charInv['write_ready'] === true && isset($charInv['equipment_slots'][0]) && $charInv['equipment_slots'][0]['occupied'] === true, 'UniversalDataAccess::getCharacterInventory() decodes equipped item at slot 0.');

    $charEquip = $dal->getCharacterEquipment('DarkKnight', 'tester');
    udbCheck(is_array($charEquip) && $charEquip['slots'][0]['label'] === 'Left Hand (Weapon)' && $charEquip['slots'][0]['item']['serial'] === '99887766', 'UniversalDataAccess::getCharacterEquipment() returns labeled equipment slots and decoded item attributes.');

    $whData = $dal->getAccountWarehouse('tester');
    udbCheck(is_array($whData) && $whData['write_ready'] === true && $whData['geometry']['slots'] === 240, 'UniversalDataAccess::getAccountWarehouse() loads primary account warehouse.');

    $extWhData = $dal->getExtendedWarehouse('tester', 2);
    udbCheck(is_array($extWhData) && $extWhData['vault_id'] === 2 && $extWhData['money'] === 250000, 'UniversalDataAccess::getExtendedWarehouse() loads multi-vault extended warehouse page.');

    $availSlots = $dal->getAvailableSlots($whData, ['w' => 2, 'h' => 4]);
    udbCheck(!empty($availSlots) && $availSlots[0] === ['slot' => 0, 'x' => 0, 'y' => 0], 'UniversalDataAccess::getAvailableSlots() finds valid 2D placement coordinates.');

    // Move Sword from Character Equipment (slot 0) to Account Warehouse (auto-slot 0)
    // Use the same isolated, timestamp-free fixture policy as stat translation.
    $storageDal = $statDal;
    $mockGameDb->allResults[' AS online'] = [['online' => 0]];
    $mockGameDb->allResults[' AS [hex_blob]'] = static function ($sql) use (&$invHex, &$whHex, $mockGameDb): array {
        if (strpos($sql, '[Custom_Characters]') !== false) {
            return [['id_val' => 'DarkKnight', 'account_id' => 'tester', 'hex_blob' => $invHex, 'money' => 50000000, 'vault_pw' => 0]];
        }
        $locked = $mockGameDb->singleResults['FROM [Warehouse]'] ?? null;
        if (is_array($locked)) return [$locked];
        return [['id_val' => 'tester', 'account_id' => 'tester', 'hex_blob' => $whHex, 'money' => 10000000, 'vault_pw' => 0]];
    };
    $moveResult = $storageDal->moveItem(
        'tester',
        ['type' => 'equipment', 'character' => 'DarkKnight'],
        0,
        ['type' => 'warehouse'],
        0,
        ['w' => 1, 'h' => 4]
    );
    udbCheck($moveResult['moved'] === true && $moveResult['source_slot'] === 0 && $moveResult['target_slot'] === 0 && $moveResult['item']['serial'] === '99887766', 'UniversalDataAccess::moveItem() atomically transfers item from character equipment to warehouse.');

    // Verify CAS SQL queries were executed
    $casQueries = array_values(array_filter($mockGameDb->queries, static function (array $q): bool {
        return $q['type'] === 'exec' && strpos($q['sql'], 'CONVERT(varbinary(max), ?, 2)') !== false;
    }));
    udbCheck(count($casQueries) >= 2, 'Cross-container moveItem executes Compare-And-Swap binary UPDATE statements for both source and target containers.');

    // Test Insert & Remove on Warehouse
    $insertRes = $storageDal->insertItem('tester', ['type' => 'warehouse'], $swordItem, 8, ['w' => 1, 'h' => 2]);
    udbCheck($insertRes['inserted'] === true && $insertRes['slot'] === 8, 'UniversalDataAccess::insertItem() inserts validated item at target slot.');

    // Update mock warehouse blob with sword at slot 8 to test removeItem
    $whWithSword = substr_replace($whBlob, $encodedSword, 8 * 16, 16);
    $whHex = strtoupper(bin2hex($whWithSword));
    $removeRes = $storageDal->removeItem('tester', ['type' => 'warehouse'], 8, '99887766');
    udbCheck($removeRes['removed'] === true && $removeRes['item']['serial'] === '99887766', 'UniversalDataAccess::removeItem() verifies serial and clears slot bytes.');

    // Test locked warehouse rejection
    $mockGameDb->singleResults['FROM [Warehouse]'] = [
        'id_val' => 'tester', 'account_id' => 'tester', 'hex_blob' => $whHex, 'money' => 10000000, 'vault_pw' => 1234,
    ];
    udbExpectException(static function () use ($storageDal, $swordItem): void {
        $storageDal->insertItem('tester', ['type' => 'warehouse'], $swordItem, 0);
    }, DomainException::class, 'UniversalStorageEngine blocks item writes when warehouse lock password (pw) is set.');

    // 11. Test ServerModes 8-Panel Inspection & Draft Lifecycle (Duplicate, Discard, Rollback, Diff)
    foreach (['igcn.tables.php', 'xteam.tables.php', 'custom.tables.php', 'spk.tables.php'] as $tblFile) {
        if (is_file($root . '/includes/config/' . $tblFile)) {
            copy($root . '/includes/config/' . $tblFile, $tmpDir . '/includes/config/' . $tblFile);
        }
    }
    $smRegistrations = [
        'xteam' => ['name' => 'X-Team / MuEmu', 'file' => 'xteam.tables.php'],
        'igcn' => ['name' => 'IGCN', 'file' => 'igcn.tables.php'],
        'spk' => ['name' => 'SPK Shared', 'file' => 'spk.tables.php'],
    ];
    $serverModes = new \WebEngine\Backend\Game\ServerModes($tmpDir, $repo, $smRegistrations);
    $serverModes->saveDraft('custom-s6', 'Custom Season 6', 'xteam', 'Initial custom draft', ['_TBL_MI_' => 'Accounts_S6'], $serverModes->revision());
    $serverModes->saveDraft('custom-s6', 'Custom Season 6', 'xteam', 'Second revision', ['_TBL_MI_' => 'Accounts_S6_V2', '_CLMN_CHR_RSTS_' => 'ResetTotal'], $serverModes->revision());

    $inspection = $serverModes->profileInspection('custom-s6');
    udbCheck(
        isset(
            $inspection['overview'],
            $inspection['database_mappings'],
            $inspection['inventory_equipment'],
            $inspection['warehouse_storage'],
            $inspection['commerce_readiness'],
            $inspection['diagnostics'],
            $inspection['history_revisions'],
            $inspection['manual_overrides']
        ),
        'ServerModes::profileInspection() returns all 8 required inspection panels.'
    );
    udbCheck($inspection['overview']['mapping_version'] === 2 && $inspection['manual_overrides']['override_count'] === 2, 'Profile inspection tracks mapping version and manual override count.');
    udbCheck(count($inspection['history_revisions']['revisions']) === 2 && count($inspection['history_revisions']['diff_vs_active']) === 2, 'Profile inspection includes revision history and diff against active profile.');

    // Duplicate draft
    $serverModes->duplicateDraft('custom-s6', 'custom-s6-clone', 'Cloned Season 6', $serverModes->revision());
    udbCheck($serverModes->draft('custom-s6-clone')['mappings'] === ['_CLMN_CHR_RSTS_' => 'ResetTotal', '_TBL_MI_' => 'Accounts_S6_V2'], 'ServerModes::duplicateDraft() clones profile mappings into a new inactive draft.');

    // Rollback revision #1
    $serverModes->rollbackRevision('custom-s6', 1, $serverModes->revision());
    udbCheck($serverModes->draft('custom-s6')['mappings'] === ['_TBL_MI_' => 'Accounts_S6'], 'ServerModes::rollbackRevision() restores revision #1 mappings into the profile draft.');

    // Discard draft changes back to committed overrides
    $serverModes->discardDraft('custom-s6', $serverModes->revision());
    udbCheck($serverModes->draft('custom-s6')['mappings'] === [], 'ServerModes::discardDraft() reverts unactivated draft changes to committed state.');

    // 12. Test Two-Tier Concurrency Architecture (NOLOCK Read Tier & ROWLOCK/UPDLOCK/HOLDLOCK Mutation Tier)
    $concurrencyDal = new UniversalDataAccess(
        $provider,
        $statMapping,
        $dal->capabilities(),
        null,
        ['disconnect_grace_seconds' => 0, 'emit_session_lock_timeout' => true]
    );
    $concurrency = $concurrencyDal->concurrency();

    // 12a. Tier 1: Zero-Freeze Read Tier (WITH (NOLOCK))
    $injectedJoinSql = $concurrency->injectNoLockHints(
        'SELECT c.[Name], g.[G_Name] FROM [Character] c INNER JOIN [GuildMember] g ON g.[Name] = c.[Name] WHERE c.[AccountID] = ?'
    );
    udbCheck(
        strpos($injectedJoinSql, 'FROM [Character] c WITH (NOLOCK)') !== false
        && strpos($injectedJoinSql, 'JOIN [GuildMember] g WITH (NOLOCK)') !== false,
        'TwoTierConcurrencyEngine::injectNoLockHints() appends WITH (NOLOCK) to FROM and JOIN table references.'
    );
    udbExpectException(static function () use ($concurrency): void {
        $concurrency->injectNoLockHints('UPDATE [Character] SET [Money] = 0 WHERE [Name] = ?');
    }, InvalidArgumentException::class, 'TwoTierConcurrencyEngine::injectNoLockHints() rejects non-SELECT statements.');

    $mockAccountDb->singleResults['FROM [Custom_Accounts] WITH (NOLOCK) WHERE [Acct_ID] = ?'] = [
        'account_id' => 'tester',
        'guid' => 42,
        'email' => 'tester@mu.local',
        'block_code' => 0,
    ];
    $acctNoLock = $concurrency->readAccountNoLock('tester');
    udbCheck(
        is_array($acctNoLock) && $acctNoLock['account_id'] === 'tester' && $acctNoLock['guid'] === 42,
        'TwoTierConcurrencyEngine::readAccountNoLock() executes non-blocking WITH (NOLOCK) account query.'
    );

    $mockAccountDb->singleResults['FROM [AccountStatus] WITH (NOLOCK) WHERE [AccountID] = ?'] = [
        'connect_stat' => 0,
        'server' => 'GS1',
        'ip' => '127.0.0.1',
    ];
    $onlineNoLock = $concurrency->readOnlineStatusNoLock('tester');
    udbCheck(
        $onlineNoLock['online'] === false && $onlineNoLock['connect_stat'] === 0 && $onlineNoLock['server'] === 'GS1',
        'TwoTierConcurrencyEngine::readOnlineStatusNoLock() executes non-blocking WITH (NOLOCK) online status query.'
    );

    $mockGameDb->singleResults['FROM [Custom_Characters] WITH (NOLOCK) WHERE [Char_Name] = ?'] = [
        'name' => 'DarkKnight',
        'account_id' => 'tester',
        'class' => 17,
        'level' => 400,
        'zen' => 50000000,
    ];
    $charNoLock = $concurrency->readCharacterNoLock('DarkKnight', 'tester');
    udbCheck(
        is_array($charNoLock) && $charNoLock['name'] === 'DarkKnight' && $charNoLock['level'] === 400,
        'TwoTierConcurrencyEngine::readCharacterNoLock() executes non-blocking WITH (NOLOCK) character query.'
    );

    $mockGameDb->singleResults['FROM [CashShopData] WITH (NOLOCK) WHERE [AccountID] = ?'] = ['balance' => 3500];
    udbCheck(
        $concurrency->readCurrencyNoLock('tester', 'wcoinc') === 3500,
        'TwoTierConcurrencyEngine::readCurrencyNoLock() reads currency balance with WITH (NOLOCK).'
    );

    $mockGameDb->singleResults['FROM [T_VIPList] WITH (NOLOCK) WHERE [AccountID] = ?'] = [
        'account_id' => 'tester',
        'vip_type' => 2,
        'vip_date' => 1800000000,
    ];
    $vipNoLock = $concurrency->readVipStatusNoLock('tester');
    udbCheck(
        is_array($vipNoLock) && $vipNoLock['vip_type'] === 2 && $vipNoLock['vip_date'] === 1800000000,
        'TwoTierConcurrencyEngine::readVipStatusNoLock() reads VIP status with WITH (NOLOCK).'
    );

    $mockGameDb->singleResults['FROM [Warehouse] WITH (NOLOCK) WHERE [AccountID] = ?'] = [
        'id_val' => 'tester',
        'account_id' => 'tester',
        'hex_blob' => $whHex,
        'money' => 9000000,
    ];
    $whNoLock = $concurrency->readContainerBlobNoLock('tester', 'warehouse');
    udbCheck(
        is_array($whNoLock) && strlen($whNoLock['binary']) === 3840 && $whNoLock['money'] === 9000000,
        'TwoTierConcurrencyEngine::readContainerBlobNoLock() reads warehouse binary blob with WITH (NOLOCK).'
    );

    // 12b. Tier 1 Dirty Read Guardrail inside Tier 2 Transaction
    udbExpectException(static function () use ($concurrency): void {
        $concurrency->runMutationTransaction('MuOnline', static function () use ($concurrency): void {
            $concurrency->readCurrencyNoLock('tester', 'wcoinc');
        });
    }, LogicException::class, 'TwoTierConcurrencyEngine blocks Tier 1 WITH (NOLOCK) reads inside an active Tier 2 mutation transaction.');

    // 12c. Tier 2 Deterministic Lock Order Enforcement (Deadlock Prevention)
    udbExpectException(static function () use ($concurrency): void {
        $concurrency->runMutationTransaction('MuOnline', static function (\dB $txDb, $engine): void {
            $engine->assertLockOrder('character', 'DarkKnight');
            $engine->assertLockOrder('warehouse', 'tester');
        });
    }, LogicException::class, 'TwoTierConcurrencyEngine::assertLockOrder() blocks out-of-order domain locks (character -> warehouse) to prevent AB-BA deadlocks.');

    udbExpectException(static function () use ($concurrency): void {
        $concurrency->runMutationTransaction('MuOnline', static function (\dB $txDb, $engine): void {
            $engine->assertLockOrder('character', 'Zeta');
            $engine->assertLockOrder('character', 'Alpha');
        });
    }, LogicException::class, 'TwoTierConcurrencyEngine::assertLockOrder() enforces ascending key order for same-domain locks.');

    // 12d. Tier 2 Pessimistic Currency Mutation (ROWLOCK, UPDLOCK, HOLDLOCK + CAS)
    $mockGameDb->allResults['FROM [Me_MuOnline].[dbo].[AccountStatus] WITH (ROWLOCK, UPDLOCK, HOLDLOCK)'] = [['online' => 0]];
    $mockGameDb->allResults['FROM [MuOnline].[dbo].[CashShopData] WITH (ROWLOCK, UPDLOCK, HOLDLOCK)'] = [['balance' => 2000]];
    $mockGameDb->affectedRows = 1;

    $currMutation = $concurrency->mutateCurrencyPessimistic('tester', 'wcoinc', -450);
    udbCheck(
        $currMutation['previous_balance'] === 2000 && $currMutation['new_balance'] === 1550 && $currMutation['delta'] === -450,
        'TwoTierConcurrencyEngine::mutateCurrencyPessimistic() atomically deducts currency with ROWLOCK, UPDLOCK, HOLDLOCK and CAS.'
    );

    $hasTimeoutSql = false;
    foreach ($mockGameDb->queries as $q) {
        if ($q['type'] === 'exec' && strpos($q['sql'], 'SET XACT_ABORT ON; SET LOCK_TIMEOUT 3000;') !== false) {
            $hasTimeoutSql = true;
            break;
        }
    }
    udbCheck($hasTimeoutSql, 'TwoTierConcurrencyEngine::runMutationTransaction() emits SET XACT_ABORT ON and SET LOCK_TIMEOUT preamble.');

    // Insufficient balance rejection
    udbExpectException(static function () use ($concurrency): void {
        $concurrency->mutateCurrencyPessimistic('tester', 'wcoinc', -5000);
    }, DomainException::class, 'TwoTierConcurrencyEngine::mutateCurrencyPessimistic() rejects overdraft below zero.');

    // 12e. Tier 2 Pessimistic VIP Subscription Extension
    $mockGameDb->allResults['FROM [MuOnline].[dbo].[T_VIPList] WITH (ROWLOCK, UPDLOCK, HOLDLOCK)'] = [['vip_type' => 2, 'vip_date' => 1800000000]];
    $mockGameDb->affectedRows = 1;

    $vipMutated = $concurrency->mutateVipSubscriptionPessimistic('tester', 2, 86400, 1790000000);
    udbCheck(
        $vipMutated['vip_type'] === 2 && $vipMutated['previous_expiry'] === 1800000000 && $vipMutated['new_expiry'] === 1800086400,
        'TwoTierConcurrencyEngine::mutateVipSubscriptionPessimistic() extends active VIP expiration with ROWLOCK, UPDLOCK, HOLDLOCK and CAS.'
    );

    // 12f. Tier 2 Multi-Table Atomic Purchase (MEMB_STAT -> CashShopData -> Warehouse)
    $cleanWhBin = str_repeat("\xFF", 3840);
    $cleanWhHex = strtoupper(bin2hex($cleanWhBin));
    $mockGameDb->allResults['FROM [MuOnline].[dbo].[Warehouse] WITH (ROWLOCK, UPDLOCK, HOLDLOCK)'] = [[
        'id_val' => 'tester',
        'account_id' => 'tester',
        'hex_blob' => $cleanWhHex,
        'money' => 1000000,
        'vault_pw' => 0,
    ]];

    $purchaseResult = $concurrency->executeAtomicPurchase(
        'tester',
        'wcoinc',
        500,
        'warehouse',
        static function (string $oldBin) use ($encodedSword): string {
            return substr_replace($oldBin, $encodedSword, 0, 16);
        }
    );
    udbCheck(
        $purchaseResult['purchased'] === true
        && $purchaseResult['previous_balance'] === 2000
        && $purchaseResult['new_balance'] === 1500
        && $purchaseResult['container'] === 'warehouse',
        'TwoTierConcurrencyEngine::executeAtomicPurchase() locks MEMB_STAT -> CashShopData -> Warehouse in canonical order and commits currency + binary CAS updates.'
    );

    // 12g. Index Escalation Guard & Static SQL Auditor
    $requiredIndexes = $concurrency->requiredIndexes();
    $indexDdl = $concurrency->generateIndexCreationSql();
    udbCheck(
        count($requiredIndexes) === 6 && count($indexDdl) === 6 && strpos($indexDdl[0], 'CREATE UNIQUE NONCLUSTERED INDEX') !== false,
        'TwoTierConcurrencyEngine::generateIndexCreationSql() generates idempotent index DDL to prevent ROWLOCK -> TABLOCK escalation.'
    );

    $auditGoodRead = $concurrency->auditQuerySafety('SELECT [Acct_ID] FROM [Custom_Accounts] WITH (NOLOCK) WHERE [Acct_ID] = ?');
    $auditGoodWrite = $concurrency->auditQuerySafety('SELECT TOP 2 [WCoinC] FROM [CashShopData] WITH (ROWLOCK, UPDLOCK, HOLDLOCK) WHERE [AccountID] = ?');
    $auditBadUnhinted = $concurrency->auditQuerySafety('SELECT [Acct_ID] FROM [Custom_Accounts] WHERE [Acct_ID] = ?');
    $auditBadNonSargable = $concurrency->auditQuerySafety('SELECT TOP 2 [WCoinC] FROM [CashShopData] WITH (ROWLOCK, UPDLOCK) WHERE LOWER([AccountID]) = ?');

    udbCheck($auditGoodRead['safe'] === true && $auditGoodRead['tier'] === 'tier1_read_nolock', 'auditQuerySafety() validates Tier 1 WITH (NOLOCK) SELECT.');
    udbCheck($auditGoodWrite['safe'] === true && $auditGoodWrite['tier'] === 'tier2_write_rowlock', 'auditQuerySafety() validates Tier 2 WITH (ROWLOCK, UPDLOCK, HOLDLOCK) SELECT.');
    udbCheck($auditBadUnhinted['safe'] === false && $auditBadUnhinted['tier'] === 'unhinted_select', 'auditQuerySafety() flags unhinted SELECT statements.');
    udbCheck($auditBadNonSargable['safe'] === false && count($auditBadNonSargable['warnings']) === 1, 'auditQuerySafety() flags non-SARGable WHERE functions that trigger index bypass and table lock escalation.');

    echo 'PASS: ' . $checks . ' Universal Database Compatibility Architecture checks.' . PHP_EOL;
} finally {
    CapabilityRegistry::setActive(null);
    $fixtureRoot = realpath($tmpDir);
    $workspaceTests = realpath(__DIR__);
    if ($fixtureRoot !== false && $workspaceTests !== false && strpos($fixtureRoot, $workspaceTests . DIRECTORY_SEPARATOR) === 0) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixtureRoot, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $entry) {
            if ($entry->isDir()) {
                @rmdir($entry->getRealPath());
            } else {
                @unlink($entry->getRealPath());
            }
        }
        @rmdir($fixtureRoot);
    }
}
