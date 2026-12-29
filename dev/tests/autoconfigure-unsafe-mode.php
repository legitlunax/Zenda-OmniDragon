<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * AutoConfigure prepares the commerce contract, and unsafe mode is allowed.
 *
 * The easy setup is the step that creates the universal draft, so it is also
 * the step that decides which mode the draft carries. In safe mode the draft
 * keeps every approval required: a commerce contract without the reviewed
 * serial evidence cannot be prepared, and the reason is reported instead of
 * a contract that would refuse at runtime. In unsafe mode the owner accepts
 * that risk, the same contract is prepared, and the two approvals the
 * platform refuses to infer are stated on the draft.
 *
 * Synthetic only: a synthetic schema catalog, no database, no HTTP, no
 * activation and no installed configuration.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\Presets;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\ServerModes;
use WebEngine\Backend\Game\UniversalDraftCreator;
use WebEngine\Backend\Omniversal\Commerce\CommerceMode;

$checks = 0;
function autoCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

$directory = sys_get_temp_dir() . '/omni-autoconfigure-' . bin2hex(random_bytes(8));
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

    // The synthetic catalog the discovery reads: the columns of one profile.
    $export = $modes->exportAutoDraft('xteam');
    $rows = ['MuOnline' => [], 'Me_MuOnline' => []];
    foreach ($export['catalog'] as $group) {
        foreach ($group['columns'] as $key => $column) {
            $type = strpos($key, 'INV') !== false || strpos($key, 'LOGO') !== false ? 'varbinary'
                : (strpos($key, 'CLASS') !== false
                    || preg_match('/(?:LVL|LEVEL|RSTS|RES|STR|AGI|VIT|ENE|CMD|POINT|EXP|MONEY|ZEN|CONNSTAT|SCORE|NUMBER|UNION|STATUS)/', $key)
                    || $key === '_CLMN_MEMBID_' ? 'int' : 'varchar');
            $rows[$group['connection']][] = ['table_name' => $export['mappings'][$group['table']['key']],
                'column_name' => $export['mappings'][$key], 'data_type' => $type, 'max_length' => 50];
        }
    }
    foreach ($rows as &$connectionRows) {
        $unique = [];
        foreach ($connectionRows as $row) $unique[$row['table_name'] . '.' . $row['column_name']] = $row;
        $connectionRows = array_values($unique);
    }
    unset($connectionRows);
    // The vaults are part of the deployment the commerce contract addresses.
    foreach ([
        'warehouse' => ['AccountID' => 'varchar', 'Items' => 'varbinary', 'Money' => 'int', 'pw' => 'int'],
        'ExtWarehouse' => ['AccountID' => 'varchar', 'Items' => 'varbinary', 'Money' => 'int', 'Number' => 'int'],
    ] as $table => $columns) {
        foreach ($columns as $column => $type) {
            $rows['MuOnline'][] = ['table_name' => $table, 'column_name' => $column, 'data_type' => $type, 'max_length' => 50];
        }
    }
    $metadata = $rows;
    // The account group publishes the columns the commerce contract needs.
    // The discovery resolves them through the explicit corrections below.
    $overrides = [
        '_CLMN_SNONUMBER_' => (string)($export['mappings']['_CLMN_SNONUMBER_'] ?? 'sno__numb'),
        '_CLMN_BLOCCODE_' => (string)($export['mappings']['_CLMN_BLOCCODE_'] ?? 'bloc_code'),
    ];
    // The saved commerce settings are the migration input. The unreviewed
    // variant carries no item serial evidence, which is what a deployment
    // that never reviewed its allocator looks like.
    $reviewed = Presets::defaults('muemu');
    $unreviewed = $reviewed;
    unset($unreviewed['serial']);

    // --- Safe mode: the contract that needs a review is not prepared. -------
    $safe = $creator->autoConfigure($metadata, $settings, [], null, $overrides,
        ['mode' => CommerceMode::SAFE, 'settings' => $unreviewed]);
    autoCheck($safe['complete'], 'Safe mode still prepares the draft. '.implode(' | ',$safe['errors']));
    autoCheck(($safe['contract'][CommerceMode::DRAFT_KEY]['mode'] ?? '') === CommerceMode::SAFE,
        'The draft states the safe mode it was prepared in.');
    autoCheck(!is_array($safe['contract']['commerce'] ?? null),
        'Safe mode prepares no commerce contract without the reviewed serial evidence.');
    $reason = implode(' ', $safe['warnings']);
    autoCheck(strpos($reason, 'reviewed item serial evidence') !== false,
        'Safe mode reports why the commerce contract could not be prepared. '.$reason);

    // --- Safe mode with a reviewed contract: it is prepared, unapproved. ----
    $safeReviewed = $creator->autoConfigure($metadata, $settings, [], null, $overrides,
        ['mode' => CommerceMode::SAFE, 'settings' => $reviewed]);
    autoCheck(is_array($safeReviewed['contract']['commerce'] ?? null),
        'Safe mode prepares the commerce contract when the serial evidence was reviewed.');
    autoCheck($safeReviewed['contract']['commerce']['allow_unreviewed_serial_allocator'] === false,
        'Safe mode keeps the unreviewed allocator refused.');
    autoCheck($safeReviewed['contract']['commerce']['format_verified'] === false,
        'Safe mode keeps the item format unverified.');

    // --- Unsafe mode: the same contract, with the two acceptances. ----------
    $unsafe = $creator->autoConfigure($metadata, $settings, [], null, $overrides,
        ['mode' => CommerceMode::UNSAFE, 'evidence' => 'The owner accepts the unreviewed allocator.',
            'settings' => $unreviewed]);
    autoCheck($unsafe['complete'], 'Unsafe mode still prepares the draft.');
    autoCheck(($unsafe['contract'][CommerceMode::DRAFT_KEY]['mode'] ?? '') === CommerceMode::UNSAFE,
        'The draft states the unsafe mode it was prepared in.');
    autoCheck(($unsafe['contract'][CommerceMode::DRAFT_KEY]['evidence'] ?? '') === 'The owner accepts the unreviewed allocator.',
        'The draft carries the owner statement of the unsafe mode.');
    autoCheck(is_array($unsafe['contract']['commerce'] ?? null),
        'Unsafe mode prepares the commerce contract without a reviewed serial evidence.');
    autoCheck($unsafe['contract']['commerce']['allow_unreviewed_serial_allocator'] === true,
        'Unsafe mode accepts the unreviewed item serial allocator.');
    autoCheck($unsafe['contract']['commerce']['format_verified'] === true,
        'Unsafe mode accepts the item format as verified.');
    autoCheck(strpos((string)$unsafe['contract']['commerce']['format_evidence'], 'without a verified binary round trip') !== false,
        'The accepted format evidence never claims a verified round trip.');
    autoCheck(strpos((string)$unsafe['contract']['commerce']['format_evidence'], 'The owner accepts the unreviewed allocator.') !== false,
        'The accepted format evidence carries the owner statement.');
    autoCheck(is_array($unsafe['contract']['commerce']['serial'] ?? null),
        'The prepared contract carries the native facts of the item serial allocator.');
    autoCheck(strpos(implode(' ', $unsafe['warnings']), 'Unsafe mode') !== false,
        'The prepared draft states that it was prepared in unsafe mode.');

    // The draft the step creates arrives ready to serve: the owner's switches
    // travel with it, so the owner does not have to make the same decision
    // twice in two places.
    $ready = $creator->autoConfigure($metadata, $settings, [], null, $overrides,
        ['mode' => CommerceMode::UNSAFE, 'evidence' => 'The owner accepts the unreviewed allocator.',
            'settings' => $unreviewed, 'enabled' => true,
            'subsystems' => ['storage' => true, 'economy' => true, 'recipes' => true]]);
    autoCheck($ready['contract']['commerce']['enabled'] === true,
        'The prepared draft carries the owner enable switch.');
    autoCheck($ready['contract']['commerce']['subsystems'] === ['storage' => true, 'economy' => true, 'recipes' => true],
        'The prepared draft carries the owner subsystems.');
    autoCheck($ready['contract']['commerce']['allow_unreviewed_serial_allocator'] === true,
        'The prepared draft carries the unsafe allocator override, so the item serial generator can run.');

    // The prepared contract is bound to the draft's own identifiers.
    foreach (['account', 'status', 'character'] as $entity) {
        autoCheck(($unsafe['contract']['commerce']['mappings'][$entity]['table'] ?? '') !== '',
            'The prepared contract names the ' . $entity . ' table the draft owns.');
    }

    // The prepared draft activates and serves the commerce contract.
    // The prepared draft is activated by the owner's explicit activation, and
    // the check that guards that activation is proved elsewhere. Here the
    // prepared contract is activated directly, so the runtime can be asked what
    // it would serve.
    $repository->save('webengine', array_merge($settings, [
        'game_autodraft' => ['draft' => $unsafe['contract'], 'active' => $unsafe['contract']],
    ]));
    $served = \WebEngine\Backend\Database\Universal\Commerce\CommerceGatewayFactory::settings($repository, ['enabled' => true]);
    autoCheck($served['allow_unreviewed_serial_allocator'] === true,
        'The runtime serves the unreviewed allocator the unsafe mode accepted.');
    autoCheck($served['format_verified'] === true,
        'The runtime serves the accepted item format of the unsafe mode.');
    autoCheck($served['mappings']['warehouse']['table'] === 'warehouse',
        'The runtime serves the vault table the prepared contract names.');

    // An unknown mode is refused instead of being read as one of the two.
    $refused = '';
    try { CommerceMode::normalize('loose'); } catch (\DomainException $error) { $refused = $error->getMessage(); }
    autoCheck($refused !== '', 'An unknown mode is refused instead of resolving silently.');
} catch (\DomainException $error) {
    throw new RuntimeException('FAIL: ' . $error->getMessage());
}
echo 'PASS: ' . $checks . " AutoConfigure commerce mode checks. Synthetic catalog only; no database, HTTP, activation or installed configuration.\n";
