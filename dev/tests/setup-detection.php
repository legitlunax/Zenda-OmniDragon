<?php
declare(strict_types=1);
/** Installer compatibility discovery on recording catalog handles only; no SQL, CMS boot or settings writes. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (count($argv) !== 1) throw new RuntimeException('This offline fixture takes no arguments.');
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';
require_once $root . '/install/lib/SetupDetection.php';
require_once $root . '/install/lib/SetupAccounts.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\ServerModes;

$checks = 0;
function setupDetectionCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}
function setupDetectionReject(callable $work, string $label): void
{
    try { $work(); } catch (DomainException $expected) { setupDetectionCheck(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label . ' was not rejected.');
}

/** Any non-catalog read or attempted mutation fails before returning synthetic rows. */
final class SetupDetectionCatalog
{
    public array $rows;
    public array $queries = [];
    public bool $fail = false;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function fetchAllOrFail(string $sql, array $parameters = []): array
    {
        if (!preg_match('/\ASELECT\s/i', $sql)
            || strpos($sql, 'sys.columns') === false
            || strpos($sql, 'sys.types') === false
            || strpos($sql, 'sys.schemas') === false
            || preg_match('/\b(?:INSERT|UPDATE|DELETE|MERGE|CREATE|ALTER|DROP|EXEC(?:UTE)?)\b/i', $sql)) {
            throw new RuntimeException('Only the reviewed fixed catalog query is available.');
        }
        if ($parameters !== ['dbo']) throw new RuntimeException('The catalog query must remain scoped to dbo.');
        $this->queries[] = [$sql, $parameters];
        if ($this->fail) throw new RuntimeException('Synthetic private connection password must never be displayed.');
        return $this->rows;
    }
}

function setupDetectionSettings(): array
{
    return [
        'server_files' => '',
        'SQL_ENABLE_MD5' => false,
        'SQL_PASSWORD_ENCRYPTION' => 'none',
        'username_max_len' => 10,
        'password_max_len' => 10,
        'SQL_USE_2_DB' => false,
        'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccounts',
        'website_title' => 'Unchanged fixture title',
        'unrelated_extension' => ['preserved' => 17],
        'server_modes' => ['extension' => ['preserved' => 23], 'profiles' => []],
    ];
}
function setupDetectionEffective(array $settings, array $report): array
{
    setupDetectionCheck(is_array($report['patch'] ?? null), 'Detection returns an explicit in-memory settings patch.');
    setupDetectionCheck(!array_diff(array_keys($report['patch']), ['server_files', 'server_modes']), 'The patch contains mapping configuration keys only.');
    $effective = array_replace($settings, $report['patch']);
    foreach ($settings as $key => $value) {
        if ($key !== 'server_files' && $key !== 'server_modes') setupDetectionCheck($effective[$key] === $value, 'Unrelated configuration is preserved: ' . $key . '.');
    }
    if (isset($settings['server_modes']['extension'])) setupDetectionCheck($effective['server_modes']['extension'] === $settings['server_modes']['extension'], 'Server Mode extension settings survive discovery.');
    foreach ($settings['server_modes']['profiles'] ?? [] as $id => $profile) {
        setupDetectionCheck(($effective['server_modes']['profiles'][$id] ?? null) === $profile, 'An existing saved profile is preserved: ' . $id . '.');
    }
    return $effective;
}
function setupDetectionFacts(string $path): array
{
    $facts = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $rows = [];
    if (isset($facts['columns'])) {
        foreach ($facts['columns'] as $column) {
            $rows[] = [
                'table_name' => $column['table_name'], 'column_name' => $column['column_name'],
                'data_type' => $column['data_type'] ?? $column['sql_type'], 'max_length' => $column['max_length'],
                'has_wzmd5' => false,
            ];
        }
    } else {
        foreach ($facts['tables'] as $table => $definition) foreach ($definition['columns'] as $column) {
            preg_match('/\(([0-9]+)\)/', (string)$column['size'], $size);
            $rows[] = ['table_name' => $table, 'column_name' => $column['name'], 'data_type' => $column['type'], 'max_length' => isset($size[1]) ? (int)$size[1] : 8, 'has_wzmd5' => false];
        }
    }
    return $rows;
}
function setupDetectionLogicalRows(array $rows, array $catalog): array
{
    $account = []; $game = [];
    foreach ($catalog as $group) {
        $table = $group['table']['default'];
        foreach ($rows as $row) if ($row['table_name'] === $table) {
            $key = $row['table_name'] . '.' . $row['column_name'];
            if ($group['connection'] === 'Me_MuOnline') $account[$key] = $row;
            else $game[$key] = $row;
        }
    }
    return ['MuOnline' => array_values($game), 'Me_MuOnline' => array_values($account)];
}
function setupDetectionRename(array $rows, string $table, string $replacement, ?string $column = null, ?string $renamedColumn = null): array
{
    foreach ($rows as &$row) if ($row['table_name'] === $table) {
        $row['table_name'] = $replacement;
        if ($column !== null && $row['column_name'] === $column) $row['column_name'] = $renamedColumn;
    }
    unset($row);
    return $rows;
}

$webengine = [];
require $root . '/includes/config/compatibility.php';
$registered = $webengine['file_compatibility'];
$detector = new SetupDetection($root, $registered);
// This repository is never read or written; the pure catalog getter reads trusted source literals only.
$modes = new ServerModes($root, new Repository('unused-fixture-configuration'), $registered);
$catalogs = $modes->detectionCatalogs();
$spkRows = setupDetectionFacts($root . '/dev/fixtures/spk-schema.json');
$muDevsRows = setupDetectionFacts($root . '/dev/fixtures/mudevs-s21-schema.json');
$kayitoRows = setupDetectionFacts($root . '/dev/fixtures/kayito97k-live-schema.json');
$xteamRows = [];
foreach ($catalogs['xteam']['groups'] as $group) {
    foreach ($group['columns'] as $column) {
        $key = $group['table']['default'] . '.' . $column['default'];
        // This catalog characterizes names only; do not invent SQL types for its fields.
        $xteamRows[$key] = ['table_name' => $group['table']['default'], 'column_name' => $column['default']];
    }
}
$xteamRows = array_values($xteamRows);

foreach (['spk' => $spkRows, 'xteam' => $xteamRows, 'mudevs-s21' => $muDevsRows] as $base => $rows) {
    $settings = setupDetectionSettings(); $original = $settings;
    $shared = new SetupDetectionCatalog($rows);
    $connections = ['MuOnline' => $shared, 'Me_MuOnline' => $shared];
    $report = $detector->detect($connections, $settings);
    setupDetectionCheck($report['ready'] && $report['base'] === $base && !$report['pending_account_addon'], 'Known native catalog is ready: ' . $base . '.');
    foreach (['candidates', 'mappings', 'groups', 'complete', 'warnings'] as $key) setupDetectionCheck(array_key_exists($key, $report), 'Installer preserves the DraftCreator report field: ' . $key . '.');
    setupDetectionCheck(count($shared->queries) === 1, 'A shared account/game connection is inspected once: ' . $base . '.');
    setupDetectionCheck($settings === $original, 'Detection leaves supplied settings unchanged: ' . $base . '.');
    $effective = setupDetectionEffective($settings, $report);
    setupDetectionCheck($effective['server_files'] !== $base && isset($effective['server_modes']['profiles'][$effective['server_files']]), 'Even exact native schemas receive their own detected configuration profile: ' . $base . '.');
    setupDetectionCheck($report['patch'] === $modes->detectedProfilePatch($settings, $base, $report['mappings']), 'Installer uses the backend detected-profile contract: ' . $base . '.');
    $mapping = SetupAccounts::mappings($root, $effective, $registered);
    setupDetectionCheck($mapping['_TBL_CHR_'] === 'Character', 'Staged installer settings are accepted by the existing mapping parser: ' . $base . '.');
    $detector->validate($connections, $effective);
    setupDetectionCheck(count($shared->queries) === 2, 'Final validation re-reads shared metadata once: ' . $base . '.');
    $splitRows = setupDetectionLogicalRows($rows, $catalogs[$base]['groups']);
    $game = new SetupDetectionCatalog($splitRows['MuOnline']);
    $account = new SetupDetectionCatalog($splitRows['Me_MuOnline']);
    $splitSettings = $settings; $splitSettings['SQL_USE_2_DB'] = true;
    $split = $detector->detect(['MuOnline' => $game, 'Me_MuOnline' => $account], $splitSettings);
    setupDetectionCheck($split['ready'] && $split['base'] === $base, 'Split databases retain the native behavior base: ' . $base . '.');
    setupDetectionCheck(count($game->queries) === 1 && count($account->queries) === 1, 'Each distinct logical database is inspected once: ' . $base . '.');
    $wrongSide = $detector->detect(['MuOnline' => $account, 'Me_MuOnline' => $game], $splitSettings, $base);
    setupDetectionCheck(!$wrongSide['ready'], 'Swapped logical database metadata cannot satisfy mappings: ' . $base . '.');
}

// A physical storage-family change cannot hide behind unchanged mapped identifiers.
$typed = new SetupDetectionCatalog($spkRows);
$typedConnections = ['MuOnline' => $typed, 'Me_MuOnline' => $typed];
$typedReport = $detector->detect($typedConnections, setupDetectionSettings(), 'spk');
$typedSettings = array_replace(setupDetectionSettings(), $typedReport['patch']);
foreach ($typed->rows as &$row) if ($row['table_name'] === 'Character' && $row['column_name'] === 'Money') { $row['data_type'] = 'varchar'; $row['max_length'] = 20; }
unset($row);
$typedDrift = $detector->detect($typedConnections, setupDetectionSettings(), 'spk');
setupDetectionCheck(!$typedDrift['ready'], 'Numeric balance storage becoming text makes fresh detection unresolved.');
setupDetectionReject(static function () use ($detector, $typedConnections, $typedSettings): void { $detector->validate($typedConnections, $typedSettings); }, 'Final validation rejects an incompatible storage-family change with unchanged field names.');

// Native Kayito may stage only its explicitly supported website identity addon.
$native = new SetupDetectionCatalog($kayitoRows);
$kayitoConnections = ['MuOnline' => $native, 'Me_MuOnline' => $native];
$kayitoSettings = setupDetectionSettings();
$pending = $detector->detect($kayitoConnections, $kayitoSettings, 'kayito97k');
setupDetectionCheck($pending['ready'] && $pending['pending_account_addon'], 'Native Kayito can stage its known pending website account addon.');
$kayitoEffective = setupDetectionEffective($kayitoSettings, $pending);
setupDetectionCheck(SetupAccounts::isKayito($kayitoEffective), 'Staged native Kayito retains its addon identity behavior.');
setupDetectionReject(static function () use ($detector, $kayitoConnections, $kayitoEffective): void { $detector->validate($kayitoConnections, $kayitoEffective); }, 'Final validation cannot silently defer the missing account addon.');
$detector->validate($kayitoConnections, $kayitoEffective, true);
setupDetectionCheck(true, 'An explicit pre-setup validation may defer the native Kayito account view.');
$preparedRows = $kayitoRows;
foreach ($kayitoRows as $row) if ($row['table_name'] === 'MEMB_INFO') {
    $row['table_name'] = 'ZendaWeb_KAYITO_ACCOUNTS'; $preparedRows[] = $row;
}
$preparedRows[] = ['table_name' => 'ZendaWeb_KAYITO_ACCOUNTS', 'column_name' => 'memb_guid', 'data_type' => 'int', 'max_length' => 4, 'has_wzmd5' => false];
$prepared = new SetupDetectionCatalog($preparedRows);
$preparedConnections = ['MuOnline' => $prepared, 'Me_MuOnline' => $prepared];
$preparedReport = $detector->detect($preparedConnections, $kayitoSettings);
setupDetectionCheck($preparedReport['ready'] && $preparedReport['base'] === 'kayito97k' && !$preparedReport['pending_account_addon'], 'An existing complete Kayito account view needs no pending-schema exception.');
$detector->validate($preparedConnections, $kayitoEffective);
setupDetectionCheck(true, 'The staged native Kayito mapping passes normal validation after its account addon exists.');
$prepared->rows = array_values(array_filter($preparedRows, static function (array $row): bool { return $row['table_name'] !== 'ZendaWeb_KAYITO_ACCOUNTS' || $row['column_name'] !== 'memb_guid'; }));
setupDetectionReject(static function () use ($detector, $preparedConnections, $kayitoEffective): void { $detector->validate($preparedConnections, $kayitoEffective, true); }, 'An existing but incomplete addon cannot use the missing-view exception.');
$brokenNativeRows = array_values(array_filter($kayitoRows, static function (array $row): bool { return $row['table_name'] !== 'Character' || $row['column_name'] !== 'Name'; }));
$brokenNative = new SetupDetectionCatalog($brokenNativeRows);
$brokenKayitoConnections = ['MuOnline' => $brokenNative, 'Me_MuOnline' => $brokenNative];
$brokenKayito = $detector->detect($brokenKayitoConnections, $kayitoSettings, 'kayito97k');
setupDetectionCheck(!$brokenKayito['ready'], 'Pending Kayito account setup never hides an unrelated missing character mapping.');
setupDetectionReject(static function () use ($detector, $brokenKayitoConnections, $kayitoEffective): void { $detector->validate($brokenKayitoConnections, $kayitoEffective, true); }, 'The native-addon exception cannot permit game-schema drift.');
$wrongTypeKayitoRows = $kayitoRows;
foreach ($wrongTypeKayitoRows as &$row) if ($row['table_name'] === 'AccountCharacter' && $row['column_name'] === 'Id') { $row['data_type'] = 'int'; $row['max_length'] = 4; }
unset($row);
$wrongTypeKayito = new SetupDetectionCatalog($wrongTypeKayitoRows);
$wrongTypeKayitoConnections = ['MuOnline' => $wrongTypeKayito, 'Me_MuOnline' => $wrongTypeKayito];
$wrongTypeKayitoReport = $detector->detect($wrongTypeKayitoConnections, $kayitoSettings, 'kayito97k');
setupDetectionCheck(!$wrongTypeKayitoReport['ready'], 'Pending account setup cannot hide an incompatible native account-owner type.');
setupDetectionReject(static function () use ($detector, $wrongTypeKayitoConnections, $kayitoEffective): void { $detector->validate($wrongTypeKayitoConnections, $kayitoEffective, true); }, 'The native-addon exception preserves game-field storage requirements.');

// The actual committed custom mapping wins over an unsaved draft or a new automatic guess.
$customSettings = setupDetectionSettings();
$customSettings['server_files'] = 'customer-spk';
$customSettings['server_modes']['profiles']['customer-spk'] = [
    'name' => 'Customer SPK', 'base' => 'spk', 'notes' => 'Retain committed mappings.',
    'draft' => ['_TBL_CHR_' => 'PendingCharacters'],
    'overrides' => ['_TBL_CHR_' => 'CustomerCharacters', '_CLMN_CHR_ZEN_' => 'ZenBalance'], 'activated' => true,
];
$customRows = setupDetectionRename($spkRows, 'Character', 'CustomerCharacters', 'Money', 'ZenBalance');
$custom = new SetupDetectionCatalog($customRows);
$customConnections = ['MuOnline' => $custom, 'Me_MuOnline' => $custom];
$retained = $detector->detect($customConnections, $customSettings);
setupDetectionCheck($retained['ready'] && $retained['base'] === 'spk', 'An exact committed custom mapping remains ready.');
$retainedSettings = setupDetectionEffective($customSettings, $retained);
setupDetectionCheck($retainedSettings['server_files'] === 'customer-spk', 'Discovery retains the selected committed custom profile ID.');
$retainedMapping = SetupAccounts::mappings($root, $retainedSettings, $registered);
setupDetectionCheck($retainedMapping['_TBL_CHR_'] === 'CustomerCharacters' && $retainedMapping['_CLMN_CHR_ZEN_'] === 'ZenBalance', 'Committed custom identifiers survive detection exactly.');
$detector->validate($customConnections, $retainedSettings);
setupDetectionCheck(true, 'Final validation checks exact committed custom identifiers.');
$builtInSettings = $customSettings;
$builtInSettings['server_files'] = 'spk';
$builtInSettings['server_modes']['profiles']['spk'] = $customSettings['server_modes']['profiles']['customer-spk'];
$builtInReport = $detector->detect($customConnections, $builtInSettings);
setupDetectionCheck($builtInReport['ready'] && $builtInReport['base'] === 'spk', 'A built-in profile with compatible saved overrides remains ready.');
$builtInEffective = setupDetectionEffective($builtInSettings, $builtInReport);
setupDetectionCheck($builtInEffective === $builtInSettings, 'Built-in committed overrides, pending draft and other saved profiles survive exactly.');
setupDetectionCheck(SetupAccounts::mappings($root, $builtInEffective, $registered)['_CLMN_CHR_ZEN_'] === 'ZenBalance', 'A retained built-in profile uses its committed renamed column.');
$detector->validate($customConnections, $builtInEffective);
setupDetectionCheck(true, 'Fresh validation retains exact saved built-in overrides.');
$custom->rows = setupDetectionRename($custom->rows, 'CustomerCharacters', 'DriftedCharacters');
setupDetectionReject(static function () use ($detector, $customConnections, $retainedSettings): void { $detector->validate($customConnections, $retainedSettings); }, 'Fresh metadata drift rejects the staged custom mapping.');

// New inferred mappings allocate a fresh profile and preserve every existing record.
$renamed = new SetupDetectionCatalog(setupDetectionRename($spkRows, 'Character', 'CustomHeroes'));
$renamedConnections = ['MuOnline' => $renamed, 'Me_MuOnline' => $renamed];
$fullSettings = setupDetectionSettings();
for ($i = 0; $i < 31; ++$i) $fullSettings['server_modes']['profiles']['retained-' . $i] = [
    'name' => 'Retained ' . $i, 'base' => 'spk', 'notes' => '', 'draft' => [], 'overrides' => [], 'activated' => false,
];
$generated = $detector->detect($renamedConnections, $fullSettings, 'spk');
setupDetectionCheck($generated['ready'], 'A renamed compatible schema can stage a generated custom profile.');
$generatedSettings = setupDetectionEffective($fullSettings, $generated);
setupDetectionCheck(count($generatedSettings['server_modes']['profiles']) === 32 && !isset($fullSettings['server_modes']['profiles'][$generatedSettings['server_files']]), 'The thirty-second profile gets a new ID without overwriting any existing record.');
$generatedRecord = $generatedSettings['server_modes']['profiles'][$generatedSettings['server_files']];
setupDetectionCheck($generatedRecord['activated'] && $generatedRecord['draft'] === $generatedRecord['overrides'], 'Only the unsaved candidate record is staged as committed for the existing installer parser.');
setupDetectionCheck(SetupAccounts::mappings($root, $generatedSettings, $registered)['_TBL_CHR_'] === 'CustomHeroes', 'The generated candidate resolves its detected mapping through the existing parser.');
$collisionSettings = setupDetectionSettings();
$collisionRecord = $generatedRecord; $collisionRecord['activated'] = false; $collisionRecord['notes'] = 'Preserve this pending record.';
$collisionSettings['server_modes']['profiles'][$generatedSettings['server_files']] = $collisionRecord;
$collisionReport = $detector->detect($renamedConnections, $collisionSettings, 'spk');
setupDetectionCheck($collisionReport['ready'], 'A deterministic generated-ID collision can allocate another safe ID.');
$collisionEffective = setupDetectionEffective($collisionSettings, $collisionReport);
setupDetectionCheck($collisionEffective['server_files'] !== $generatedSettings['server_files'] && count($collisionEffective['server_modes']['profiles']) === 2, 'An occupied generated ID is never overwritten or silently committed.');
$repeatedReport = $detector->detect($renamedConnections, $collisionEffective);
$repeatedSettings = setupDetectionEffective($collisionEffective, $repeatedReport);
setupDetectionCheck($repeatedReport['ready'] && $repeatedSettings === $collisionEffective, 'Repeating a ready committed candidate preserves its ID and complete settings.');
try {
    $atLimit = $fullSettings;
    $atLimit['server_modes']['profiles']['last-slot'] = ['name' => 'Last slot', 'base' => 'spk', 'notes' => '', 'draft' => [], 'overrides' => [], 'activated' => false];
    $blocked = $detector->detect($renamedConnections, $atLimit, 'spk');
    setupDetectionCheck(!$blocked['ready'], 'A full profile collection cannot stage a thirty-third profile.');
} catch (DomainException $expected) { setupDetectionCheck(true, 'A full profile collection rejects creation without mutation.'); }

$empty = new SetupDetectionCatalog([]);
$emptyReport = $detector->detect(['MuOnline' => $empty, 'Me_MuOnline' => $empty], setupDetectionSettings());
setupDetectionCheck(!$emptyReport['ready'], 'Missing schema evidence cannot produce a ready setup.');
setupDetectionCheck($emptyReport['patch'] === [], 'Missing evidence returns no settings patch.');
$tieRegistered = $registered;
$tieRegistered['xteam-clone'] = $registered['xteam'];
$tieRegistered['xteam-clone']['name'] = 'Equivalent fixture adapter';
$tieDetector = new SetupDetection($root, $tieRegistered);
$tie = new SetupDetectionCatalog($xteamRows);
$tieReport = $tieDetector->detect(['MuOnline' => $tie, 'Me_MuOnline' => $tie], setupDetectionSettings());
setupDetectionCheck(!$tieReport['ready'], 'Equivalent automatic candidates need an explicit behavior-base choice.');
setupDetectionCheck($tieReport['patch'] === [], 'A tied automatic choice never stages a configuration change.');

foreach ([[], ['MuOnline' => new stdClass(), 'Me_MuOnline' => $empty]] as $invalidConnections) {
    setupDetectionReject(static function () use ($detector, $invalidConnections): void { $detector->detect($invalidConnections, setupDetectionSettings()); }, 'Missing or unsupported logical connections are rejected.');
}
$malformed = new SetupDetectionCatalog([['table_name' => 'Character;DROP', 'column_name' => 'Name']]);
setupDetectionReject(static function () use ($detector, $malformed): void { $detector->detect(['MuOnline' => $malformed, 'Me_MuOnline' => $malformed], setupDetectionSettings()); }, 'Malformed metadata cannot enter a staged profile.');
$duplicate = new SetupDetectionCatalog([['table_name' => 'Character', 'column_name' => 'Name'], ['table_name' => 'Character', 'column_name' => 'Name']]);
setupDetectionReject(static function () use ($detector, $duplicate): void { $detector->detect(['MuOnline' => $duplicate, 'Me_MuOnline' => $duplicate], setupDetectionSettings()); }, 'Duplicate catalog fields cannot enter a staged profile.');
$failure = new SetupDetectionCatalog([]); $failure->fail = true;
try {
    $detector->detect(['MuOnline' => $failure, 'Me_MuOnline' => $failure], setupDetectionSettings());
    throw new RuntimeException('FAIL: failed catalog inspection was accepted.');
} catch (DomainException $expected) {
    setupDetectionCheck(strpos($expected->getMessage(), 'Synthetic private') === false && strpos($expected->getMessage(), 'password') === false, 'Catalog errors expose a sanitized installer diagnostic.');
}

echo 'PASS: ' . $checks . ' installer schema-detection checks. Synthetic catalog handles and schema-only fixtures; no SQL or configuration writes.' . PHP_EOL;
