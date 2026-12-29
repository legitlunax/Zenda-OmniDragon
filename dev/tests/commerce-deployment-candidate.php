<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * The commerce candidate is built from the deployment's own measurement.
 *
 * A profile describes a family of deployments; a measurement describes *this*
 * one. The candidate that the easy setup prepares used to fall back to the
 * profile geometry whenever the step had not passed the measurement, so a
 * deployment could carry a contract that describes a vault the deployment does
 * not have - the additional vaults of the installed deployment described 120
 * cells of 8x15 while the deployment measures 240 cells of 8x30.
 *
 * The step now hands the candidate the measurement it just took, and the
 * candidate carries it. A measurement that cannot be trusted changes nothing:
 * an incoherent one publishes no geometry, so the profile stays where it was.
 *
 * The preparation is the second half: a deployment that never configured the
 * legacy commerce package has no saved seed, and a missing seed is not a
 * refusal. The deployment itself is the source, and the platform's own
 * detection proposes the contract for review.
 *
 * Synthetic only: a synthetic schema catalog, a mock connection, no database,
 * no HTTP, no activation and no installed configuration.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\CommerceSetup;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Game\ServerModes;
use WebEngine\Backend\Game\UniversalDraftCreator;
use WebEngine\Backend\Omniversal\Commerce\CommerceMode;

$checks = 0;
function deploymentCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

/**
 * The synthetic catalog of a deployment.
 *
 * @param bool $coherent Whether the storage columns hold a whole number of
 *   16-byte cells, so the measurement can be published.
 */
function deploymentCatalog(ServerModes $modes, bool $coherent): array {
    $export = $modes->exportAutoDraft('xteam');
    $rows = ['MuOnline' => [], 'Me_MuOnline' => []];
    foreach ($export['catalog'] as $group) {
        foreach ($group['columns'] as $key => $column) {
            $type = strpos($key, 'INV') !== false || strpos($key, 'LOGO') !== false ? 'varbinary'
                : (strpos($key, 'CLASS') !== false
                    || preg_match('/(?:LVL|LEVEL|RSTS|RES|STR|AGI|VIT|ENE|CMD|POINT|EXP|MONEY|ZEN|CONNSTAT|SCORE|NUMBER|UNION|STATUS)/', $key)
                    || $key === '_CLMN_MEMBID_' ? 'int' : 'varchar');
            $name = $export['mappings'][$key];
            $length = 50;
            if ($coherent && $name === 'Inventory') $length = 3776;   // 236 cells of 16 bytes
            if ($coherent && $name === 'Items') $length = 3840;      // 240 cells of 16 bytes
            $rows[$group['connection']][] = ['table_name' => $export['mappings'][$group['table']['key']],
                'column_name' => $name, 'data_type' => $type, 'max_length' => $length];
        }
    }
    foreach ($rows as &$connectionRows) {
        $unique = [];
        foreach ($connectionRows as $row) $unique[$row['table_name'] . '.' . $row['column_name']] = $row;
        $connectionRows = array_values($unique);
    }
    unset($connectionRows);
    foreach ([
        'warehouse' => ['AccountID' => 'varchar', 'Items' => 'varbinary', 'Money' => 'int', 'pw' => 'int'],
        'ExtWarehouse' => ['AccountID' => 'varchar', 'Items' => 'varbinary', 'Money' => 'int', 'Number' => 'int'],
    ] as $table => $columns) {
        foreach ($columns as $column => $type) {
            $length = ($coherent && $column === 'Items') ? 3840 : 50;
            $rows['MuOnline'][] = ['table_name' => $table, 'column_name' => $column, 'data_type' => $type, 'max_length' => $length];
        }
    }
    return $rows;
}

/** A connection that records what it was asked and answers nothing. */
final class DeploymentRecordingConnection implements \WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface
{
    public array $queries = [];
    public function driver(): string { return 'pdo_sqlsrv'; }
    public function execute(string $sql, array $parameters = []): int { $this->queries[] = $sql; return 0; }
    public function fetchOne(string $sql, array $parameters = []): ?array { $this->queries[] = $sql; return null; }
    public function fetchAll(string $sql, array $parameters = []): array { $this->queries[] = $sql; return []; }
    public function transaction(callable $operation) { return $operation(); }
    public function inTransaction(): bool { return false; }
}

$directory = sys_get_temp_dir() . '/omni-deployment-candidate-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
register_shutdown_function(static function () use ($directory): void {
    foreach (scandir($directory) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') @unlink($directory . '/' . $entry);
    }
    @rmdir($directory);
});
try {
    $webengine = [];
    require $root . '/includes/config/compatibility.php';
    $repository = new Repository($directory);
    $settings = ['server_files' => 'xteam', 'SQL_DB_HOST' => 'synthetic', 'SQL_DB_PORT' => '1433',
        'SQL_DB_NAME' => 'FixtureGame', 'SQL_DB_2_NAME' => 'FixtureGame', 'SQL_USE_2_DB' => false,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'password_max_len' => 10, 'username_max_len' => 10,
        'extension' => ['preserve' => true]];
    $repository->save('webengine', $settings);
    $modes = new ServerModes($root, $repository, $webengine['file_compatibility']);
    $creator = new UniversalDraftCreator();
    $overrides = [
        '_CLMN_SNONUMBER_' => (string)($modes->exportAutoDraft('xteam')['mappings']['_CLMN_SNONUMBER_'] ?? 'sno__numb'),
        '_CLMN_BLOCCODE_' => (string)($modes->exportAutoDraft('xteam')['mappings']['_CLMN_BLOCCODE_'] ?? 'bloc_code'),
    ];
    // The seed describes the family: 108 character cells of 8x12 and 120 vault
    // cells of 8x15. The deployment measures something else entirely.
    $seed = Presets::defaults('muemu');
    deploymentCheck($seed['mappings']['character']['slots'] === 108, 'The seed describes the family, not the deployment.');
    deploymentCheck($seed['mappings']['ext_warehouse']['slots'] === 120, 'The seed describes the family vaults, not the measured ones.');

    // --- 1. The measured deployment wins over the seed. ----------------------
    $prepared = $creator->autoConfigure(deploymentCatalog($modes, true), $settings, [], null, $overrides,
        ['mode' => CommerceMode::UNSAFE, 'evidence' => 'The owner accepts the unreviewed allocator.', 'settings' => $seed]);
    deploymentCheck($prepared['complete'], 'The measured deployment prepares the draft. ' . implode(' | ', $prepared['errors']));
    $commerce = $prepared['contract']['commerce'] ?? null;
    deploymentCheck(is_array($commerce), 'The prepared draft carries a commerce contract.');
    deploymentCheck($commerce['mappings']['character']['slots'] === 236, 'The character inventory carries the measured cell count.');
    deploymentCheck($commerce['mappings']['character']['height'] === 28, 'The character inventory carries the measured grid.');
    deploymentCheck($commerce['mappings']['character']['offset'] === 12, 'The character inventory carries the measured offset.');
    deploymentCheck($commerce['mappings']['warehouse']['slots'] === 240, 'The account vault carries the measured cell count.');
    deploymentCheck($commerce['mappings']['warehouse']['height'] === 30, 'The account vault carries the measured grid.');
    deploymentCheck($commerce['mappings']['ext_warehouse']['slots'] === 240, 'The additional vaults carry the measured cell count.');
    deploymentCheck($commerce['mappings']['ext_warehouse']['height'] === 30, 'The additional vaults carry the measured grid.');
    deploymentCheck($commerce['mappings']['ext_warehouse']['enabled'] === true,
        'A container the deployment measures is a container the deployment has.');
    deploymentCheck($commerce['item_bytes'] === 16, 'The item format is the measured one.');

    // --- 2. An untrusted measurement changes nothing. ------------------------
    $incoherent = $creator->autoConfigure(deploymentCatalog($modes, false), $settings, [], null, $overrides,
        ['mode' => CommerceMode::UNSAFE, 'evidence' => 'The owner accepts the unreviewed allocator.', 'settings' => $seed]);
    deploymentCheck($incoherent['complete'], 'A measurement that cannot be published still prepares the draft.');
    $fallback = $incoherent['contract']['commerce']['mappings'] ?? [];
    deploymentCheck($fallback['character']['slots'] === 108,
        'A measurement that publishes no geometry leaves the family geometry where it was.');
    deploymentCheck($fallback['ext_warehouse']['slots'] === 120,
        'A measurement that publishes no geometry never invents a vault.');

    // --- 3. The measurement never approves anything. -------------------------
    deploymentCheck($commerce['format_verified'] === true, 'The unsafe mode accepted the item format on the owner statement.');
    deploymentCheck(strpos((string)$commerce['format_evidence'], 'without a verified binary round trip') !== false,
        'The accepted format never claims a verified round trip.');
    $safe = $creator->autoConfigure(deploymentCatalog($modes, true), $settings, [], null, $overrides,
        ['mode' => CommerceMode::SAFE, 'settings' => $seed]);
    deploymentCheck($safe['complete'], 'Safe mode still prepares the draft.');
    deploymentCheck($safe['contract']['commerce']['allow_unreviewed_serial_allocator'] === false,
        'Safe mode keeps the unreviewed allocator refused, whatever was measured.');
    deploymentCheck($safe['contract']['commerce']['format_verified'] === false,
        'Safe mode keeps the item format unverified, whatever was measured.');

    // --- 4. A carried contract is re-bound to what the deployment measures. --
    // The operator's next step replaces the draft. The reviewed contract is
    // carried, and it has to carry the measured geometry with it: the review
    // and the approvals travel, the layout does not stay behind.
    $carried = $creator->autoConfigure(deploymentCatalog($modes, true), $settings, [], $prepared['contract'], $overrides,
        ['mode' => CommerceMode::UNSAFE, 'evidence' => 'The owner accepts the unreviewed allocator.', 'settings' => $seed]);
    deploymentCheck($carried['complete'], 'The replacement draft prepares with the carried contract. ' . implode(' | ', $carried['errors']));
    deploymentCheck(is_array($carried['contract']['commerce'] ?? null), 'The replacement draft keeps the reviewed commerce contract.');
    deploymentCheck($carried['contract']['commerce']['mappings']['ext_warehouse']['slots'] === 240,
        'The carried contract is re-bound to the measured additional vaults.');
    deploymentCheck($carried['contract']['commerce']['mappings']['ext_warehouse']['height'] === 30,
        'The carried contract carries the measured grid of the additional vaults.');
    deploymentCheck($carried['contract']['commerce']['mappings']['warehouse']['slots'] === 240,
        'The carried contract carries the measured account vault.');
    deploymentCheck($carried['contract']['commerce']['allow_unreviewed_serial_allocator'] === true,
        'The carried contract keeps the approval the owner accepted.');
    deploymentCheck(strpos((string)$carried['contract']['commerce']['format_evidence'], 'without a verified binary round trip') !== false,
        'The carried contract never claims a verified round trip.');

    // --- 5. A deployment without a saved seed is not a refusal. --------------
    $repository->save('webengine', array_merge($settings, [
        'game_autodraft' => ['draft' => $prepared['contract'], 'active' => null],
    ]));
    $connection = new DeploymentRecordingConnection();
    $setup = new CommerceSetup($repository, static function () use ($connection) { return $connection; }, [],
        static function () { return null; });
    $revision = (new \WebEngine\Backend\Game\AutoDraftRuntime($repository))->revision();
    $refused = '';
    $prepared2 = null;
    try {
        $prepared2 = $setup->prepare($revision);
    } catch (\DomainException $error) {
        $refused = $error->getMessage();
    }
    deploymentCheck(strpos($refused, 'No explicit commerce settings are available') === false,
        'A missing saved seed is not refused as a missing seed. ' . $refused);
    deploymentCheck($prepared2 !== null || $refused !== '',
        'The preparation either proposes the candidate or names what it could not detect.');
    $catalogQueries = 0;
    foreach ($connection->queries as $query) {
        if (strpos($query, 'sys.columns') !== false || strpos($query, 'sys.databases') !== false) ++$catalogQueries;
    }
    deploymentCheck($catalogQueries > 0,
        'The preparation reads the deployment itself when there is no saved seed.');
    if ($prepared2 !== null) {
        deploymentCheck(($prepared2['source'] ?? '') !== '',
            'The prepared candidate says where it came from.');
        deploymentCheck($prepared2['saved'] === false && $prepared2['approved'] === false,
            'The prepared candidate is a review artifact, never an approved one.');
    }
} catch (\DomainException $error) {
    throw new RuntimeException('FAIL: ' . $error->getMessage());
}
echo 'PASS: ' . $checks . " deployment-derived commerce candidate checks. Synthetic catalog and a mock connection only; no database, HTTP, activation or installed configuration.\n";
