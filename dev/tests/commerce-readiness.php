<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * The commerce readiness checklist of a deployment.
 *
 * The operator reaches a working Webshop, Item Market and Workshop through a
 * sequence of steps spread over two pages, and a step that fails is a step the
 * operator has to diagnose alone. The checklist is the one place that says
 * what is still missing and where to go for it, so it has to be right about
 * every deployment state, not only about the happy one.
 *
 * Synthetic only: a temporary configuration directory, a synthetic measurement,
 * no database, no HTTP, no activation and no installed configuration.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';
require $root . '/dev/tests/Support/DraftAuthority.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Omniversal\Commerce\CommerceMode;
use WebEngine\Backend\Omniversal\Commerce\CommerceReadiness;

$checks = 0;
function readinessCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

/**
 * The row of one checklist line.
 *
 * @param array<int,array{key:string,state:string,label:string,detail:string,action:string}> $rows
 */
function readinessRow(array $rows, string $key): array {
    foreach ($rows as $row) {
        if ($row['key'] === $key) return $row;
    }
    throw new RuntimeException('FAIL: the checklist has no line named ' . $key . '.');
}

/**
 * A temporary configuration directory with a deployed site in it.
 *
 * @return array{0:string,1:Repository}
 */
function readinessSite(): array {
    $directory = sys_get_temp_dir() . '/omni-readiness-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    $repository = new Repository($directory);
    $repository->save('webengine', ['SQL_DB_HOST' => 'synthetic', 'SQL_DB_PORT' => '1433',
        'SQL_DB_NAME' => 'FixtureGame', 'SQL_DB_2_NAME' => 'FixtureGame', 'SQL_USE_2_DB' => false,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'password_max_len' => 10, 'username_max_len' => 10]);
    return [$directory, $repository];
}

/**
 * The activated draft of a deployment, with the changes the operator would
 * have made to it.
 *
 * @param callable(array<string,mixed>):array<string,mixed>|null $mutator
 * @return array<string,mixed>
 */
function readinessDraft(Repository $repository, ?callable $mutator = null): array {
    $contract = CommerceCoreDraftAuthority::activate($repository);
    if ($mutator !== null) {
        $contract = $mutator($contract);
        $repository->save('webengine', array_merge($repository->json('webengine'), [
            'game_autodraft' => ['draft' => $contract, 'active' => $contract],
        ]));
    }
    return $contract;
}

/**
 * The measurement the authority published for the muemu geometry.
 */
function readinessMeasurement(array $overrides = []): CapabilityRegistry {
    $inventory = ['domain' => 'inventory', 'available' => true, 'item_bytes' => 16,
        'column_bytes' => 1728, 'total_slots' => 108, 'width' => 8, 'height' => 12, 'offset' => 12,
        'read_ready' => true, 'write_ready' => true, 'normal_slots' => 108];
    $warehouse = ['domain' => 'warehouse', 'available' => true, 'item_bytes' => 16,
        'column_bytes' => 1920, 'slots' => 120, 'width' => 8, 'height' => 15, 'offset' => 0,
        'read_ready' => true, 'write_ready' => true, 'normal_slots' => 120];
    $ext = ['domain' => 'ext_warehouse', 'available' => true, 'item_bytes' => 16,
        'column_bytes' => 1920, 'slots' => 120, 'width' => 8, 'height' => 15, 'offset' => 0,
        'read_ready' => true, 'write_ready' => true, 'normal_slots' => 120];
    $readiness = ['inventory' => $inventory, 'warehouse' => $warehouse, 'ext_warehouse' => $ext];
    foreach ($overrides as $domain => $values) {
        $readiness[$domain] = array_replace($readiness[$domain] ?? [], $values);
    }
    return new CapabilityRegistry(['storage_readiness' => $readiness]);
}

$directories = [];
register_shutdown_function(static function () use (&$directories): void {
    foreach ($directories as $directory) {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') @unlink($directory . '/' . $entry);
        }
        @rmdir($directory);
    }
});
try {
    // --- The deployment without a draft. ------------------------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $rows = $checklist->inspect();
    readinessCheck(count($rows) === 1, 'A deployment without a draft reports only the draft line.');
    $row = readinessRow($rows, 'draft');
    readinessCheck($row['state'] === CommerceReadiness::NEEDED,
        'A deployment without a draft needs the draft, not a safe answer.');
    readinessCheck(strpos($row['action'], 'AutoConfigure universal draft') !== false,
        'The draft line sends the operator to the step that creates it. ' . $row['action']);
    readinessCheck($checklist->complete() === false, 'A deployment without a draft is not complete.');

    // --- The deployment with a draft but no commerce contract. ---------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository, static function (array $contract): array {
        unset($contract['commerce']);
        return $contract;
    });
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $rows = $checklist->inspect();
    readinessCheck(count($rows) === 2, 'A draft without a commerce contract reports the draft and the contract.');
    readinessCheck(readinessRow($rows, 'draft')['state'] === CommerceReadiness::READY,
        'The activated draft is ready.');
    $row = readinessRow($rows, 'contract');
    readinessCheck($row['state'] === CommerceReadiness::NEEDED,
        'A draft without a commerce contract needs one.');
    readinessCheck(strpos($row['detail'], 'Webshop') !== false,
        'The contract line says which surfaces are closed. ' . $row['detail']);

    // --- The complete deployment. ------------------------------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository);
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $rows = $checklist->inspect();
    $completeRows = $rows;
    $keys = array_column($rows, 'key');
    readinessCheck($keys === ['draft', 'contract', 'mode', 'enabled', 'subsystems',
        'geometry.character', 'geometry.warehouse', 'geometry.ext_warehouse', 'serial', 'offline', 'catalogue'],
        'The checklist lines come in the order the operator meets them. ' . implode(',', $keys));
    foreach (['draft', 'contract', 'enabled', 'subsystems', 'geometry.character',
        'geometry.warehouse', 'geometry.ext_warehouse', 'offline'] as $key) {
        readinessCheck(readinessRow($rows, $key)['state'] === CommerceReadiness::READY,
            'The complete deployment is ready on the ' . $key . ' line.');
    }
    readinessCheck(readinessRow($rows, 'mode')['state'] === CommerceReadiness::READY,
        'The safe mode is stated as a ready line.');
    readinessCheck(strpos(readinessRow($rows, 'mode')['detail'], 'Safe mode') !== false,
        'The mode line states the mode the contract carries.');
    // The safe mode never claims the allocator is proved: the live procedure
    // is a fact the database check owns.
    $serial = readinessRow($rows, 'serial');
    readinessCheck($serial['state'] === CommerceReadiness::REVIEW,
        'The safe mode does not claim the item serial generator is proved.');
    readinessCheck(strpos($serial['action'], 'Check database') !== false,
        'The serial line sends the operator to the check that proves it. ' . $serial['action']);
    // The catalogue lives in the deployment database, so the checklist states
    // it as the confirmation it is.
    $catalogue = readinessRow($rows, 'catalogue');
    readinessCheck($catalogue['state'] === CommerceReadiness::REVIEW,
        'The catalogue is a confirmation, not a claim.');
    readinessCheck(strpos($catalogue['action'], 'Item catalogue') !== false,
        'The catalogue line names the page that shows it. ' . $catalogue['action']);
    readinessCheck($checklist->complete() === true,
        'A deployment whose configuration has no gap is complete, even with two confirmations open.');
    $summary = $checklist->summary();
    readinessCheck($summary['total'] === 11, 'The summary counts every line.');
    readinessCheck($summary['ready'] + $summary['needed'] + $summary['review'] === $summary['total'],
        'The summary adds up to the number of lines.');
    foreach ($rows as $row) {
        readinessCheck(($row['label'] ?? '') !== '' && ($row['detail'] ?? '') !== '',
            'Every line names itself and says what is true.');
    }

    // --- The unsafe mode. ---------------------------------------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository, static function (array $contract): array {
        // The mode is a policy of the draft, so it travels at the root of the
        // contract and not inside the commerce section.
        $contract[CommerceMode::DRAFT_KEY] = ['mode' => CommerceMode::UNSAFE,
            'evidence' => 'The owner accepts the unreviewed allocator.'];
        return $contract;
    });
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $rows = $checklist->inspect();
    $mode = readinessRow($rows, 'mode');
    readinessCheck($mode['state'] === CommerceReadiness::READY, 'The unsafe mode is a ready line.');
    readinessCheck(strpos($mode['detail'], 'Unsafe mode') !== false, 'The mode line states the unsafe mode.');
    readinessCheck(strpos($mode['detail'], 'The owner accepts the unreviewed allocator.') !== false,
        'The mode line carries the owner statement. ' . $mode['detail']);
    readinessCheck(readinessRow($rows, 'serial')['state'] === CommerceReadiness::READY,
        'The unsafe mode makes the item serial generator a ready line, because the owner accepted it.');

    // --- An unknown mode is refused by the platform, never read as one of the two. ---
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository, static function (array $contract): array {
        $contract[CommerceMode::DRAFT_KEY] = ['mode' => 'loose'];
        return $contract;
    });
    $refused = '';
    try {
        \WebEngine\Backend\Game\AutoDraftRuntime::validate(
            $repository->json('webengine')['game_autodraft']['active']
        );
    } catch (\DomainException $error) {
        $refused = $error->getMessage();
    }
    readinessCheck($refused !== '', 'An unknown mode is refused by the platform instead of being stored.');
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $rows = $checklist->inspect();
    readinessCheck(count($rows) === 1, 'A draft that does not validate reports only the draft line.');
    $draft = readinessRow($rows, 'draft');
    readinessCheck($draft['state'] === CommerceReadiness::NEEDED,
        'A draft that carries an unknown mode needs the operator, never a configuration that can be trusted.');
    readinessCheck($checklist->complete() === false, 'A draft that does not validate is not complete.');

    // --- The disabled commerce. --------------------------------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository, static function (array $contract): array {
        $contract['commerce']['enabled'] = false;
        $contract['commerce']['subsystems'] = ['storage' => false, 'economy' => false, 'recipes' => false];
        return $contract;
    });
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $rows = $checklist->inspect();
    $enabled = readinessRow($rows, 'enabled');
    readinessCheck($enabled['state'] === CommerceReadiness::NEEDED, 'A disabled commerce needs the switch.');
    readinessCheck(strpos($enabled['action'], 'Enable commerce') !== false,
        'The enabled line names the switch. ' . $enabled['action']);
    readinessCheck(readinessRow($rows, 'subsystems')['state'] === CommerceReadiness::NEEDED,
        'The switched-off subsystems need the switches.');
    readinessCheck($checklist->complete() === false, 'A disabled commerce is not complete.');

    // --- The contract that disagrees with the measurement. -------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository);
    // The deployment measures a 240-cell vault; the contract still describes
    // the 120-cell one it was reviewed against.
    $measurement = readinessMeasurement(['warehouse' => ['slots' => 240, 'width' => 8, 'height' => 30,
        'column_bytes' => 3840, 'item_bytes' => 16]]);
    $checklist = new CommerceReadiness($repository, $measurement);
    $geometry = readinessRow($checklist->inspect(), 'geometry.warehouse');
    readinessCheck($geometry['state'] === CommerceReadiness::NEEDED,
        'A contract that contradicts the measurement needs the measured geometry.');
    readinessCheck(strpos($geometry['detail'], '240') !== false && strpos($geometry['detail'], '120') !== false,
        'The geometry line names both the contract and the measurement. ' . $geometry['detail']);
    readinessCheck(strpos($geometry['action'], 'AutoConfigure universal draft') !== false,
        'The geometry line names the step that re-imports the contract. ' . $geometry['action']);

    // --- The deployment that was never measured. ----------------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository);
    $checklist = new CommerceReadiness($repository, null);
    $rows = $checklist->inspect();
    foreach (['geometry.character', 'geometry.warehouse', 'geometry.ext_warehouse'] as $key) {
        $geometry = readinessRow($rows, $key);
        readinessCheck($geometry['state'] === CommerceReadiness::REVIEW,
            'A container that was never measured is a review, not a mismatch.');
        readinessCheck(strpos($geometry['action'], 'universal schema cache') !== false,
            'The unmeasured container names the scan that measures it. ' . $geometry['action']);
    }

    // --- The mapped activity flags. -----------------------------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository, static function (array $contract): array {
        $contract['commerce']['offline_activity'] = [
            ['owner' => 'character', 'schema' => 'dbo', 'table' => 'CustomAttack', 'key' => 'Name',
                'active_column' => 'Active'],
            ['owner' => 'character', 'schema' => 'dbo', 'table' => 'CustomAttackOffline', 'key' => 'Name'],
        ];
        return $contract;
    });
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $offline = readinessRow($checklist->inspect(), 'offline');
    readinessCheck($offline['state'] === CommerceReadiness::REVIEW,
        'A mapped activity flag has to be looked at before a write can be relied on.');
    readinessCheck(strpos($offline['detail'], 'CustomAttack.Active') !== false,
        'The offline line names the flag that has to be filled in. ' . $offline['detail']);

    // --- The contract without an item serial procedure. ---------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    readinessDraft($repository, static function (array $contract): array {
        unset($contract['commerce']['serial']);
        return $contract;
    });
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $serial = readinessRow($checklist->inspect(), 'serial');
    readinessCheck($serial['state'] === CommerceReadiness::NEEDED,
        'A contract without a serial procedure needs one.');
    readinessCheck(strpos($serial['detail'], 'no item can carry a serial') !== false,
        'The serial line says what the gap costs. ' . $serial['detail']);

    // --- An activated draft that does not validate. -------------------------
    [$directory, $repository] = readinessSite();
    $directories[] = $directory;
    $contract = CommerceCoreDraftAuthority::activate($repository);
    $broken = $contract;
    $broken['version'] = 2;
    $repository->save('webengine', array_merge($repository->json('webengine'), [
        'game_autodraft' => ['draft' => $broken, 'active' => $broken],
    ]));
    $checklist = new CommerceReadiness($repository, readinessMeasurement());
    $rows = $checklist->inspect();
    readinessCheck(count($rows) === 1, 'A draft that does not validate reports only the draft line.');
    $draft = readinessRow($rows, 'draft');
    readinessCheck($draft['state'] === CommerceReadiness::NEEDED,
        'A draft that does not validate needs the operator, never a configuration that can be trusted.');
    readinessCheck($checklist->complete() === false, 'A draft that does not validate is not complete.');

    // --- The checklist never opens a database. ------------------------------
    $source = (string)file_get_contents($root . '/includes/backend/src/Omniversal/Commerce/CommerceReadiness.php');
    foreach (['PdoMssqlConnection', 'ConnectionProvider', 'fetchAll', 'fetchOne'] as $forbidden) {
        readinessCheck(strpos($source, $forbidden) === false,
            'The readiness checklist never reaches the database (' . $forbidden . ').');
    }

    // --- The AdminCP card renders the checklist. -----------------------------
    if (!defined('access')) define('access', 'admincp');
    require $root . '/admincp/inc/omnidragon.php';
    $adminSource = (string)file_get_contents($root . '/admincp/inc/omnidragon.php');
    readinessCheck(strpos($adminSource, 'commerce.readiness') !== false,
        'The AdminCP overview reads the checklist from the SDK service.');
    $renderRows = $completeRows;
    $renderRows[] = ['key' => 'escape', 'state' => CommerceReadiness::NEEDED, 'label' => '<script>alert(1)</script>',
        'detail' => 'A detail with <b>markup</b>', 'action' => 'Do "this" & that'];
    ob_start();
    admin_omnidragon_commerce_readiness_card($renderRows);
    $html = (string)ob_get_clean();
    readinessCheck(strpos($html, 'Commerce readiness') !== false, 'The card names the checklist.');
    readinessCheck(strpos($html, 'Action needed') !== false, 'The card shows the state of every line.');
    readinessCheck(strpos($html, 'Ready') !== false, 'The card shows the ready lines too.');
    readinessCheck(strpos($html, '<script>alert(1)</script>') === false,
        'The card escapes what a line says.');
    readinessCheck(strpos($html, '&lt;script&gt;') !== false, 'The card renders the escaped label.');
    readinessCheck(strpos($html, 'Do &quot;this&quot; &amp; that') !== false,
        'The card escapes the action text as well.');
} catch (\DomainException $error) {
    throw new RuntimeException('FAIL: ' . $error->getMessage());
}
echo 'PASS: ' . $checks . " Commerce readiness checks. Synthetic configuration and measurement only; no database, HTTP, activation or installed configuration.\n";
