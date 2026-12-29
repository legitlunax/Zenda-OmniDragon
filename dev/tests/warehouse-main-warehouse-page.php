<?php
declare(strict_types=1);
/**
 * The player-facing warehouse page shows the main warehouse and nothing else.
 *
 * A deployment may hold an extended warehouse: a second container that the
 * account's own storage does not live in. The page used to present every
 * vault the service reported, so a deployment that knows an extended
 * warehouse offered the player several vaults where one belongs, and a link
 * that named the extension moved the page off the main warehouse.
 *
 * This fixture proves the rule end to end without a database, without HTTP
 * and without an installed configuration: the vault vocabulary names the main
 * warehouse, the page renders that warehouse alone, and the controller never
 * reads a vault out of the request.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Commerce\Application\VaultSummary;

$checks = 0;
function warehousePageCheck(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
}

/** The constants and helpers the view expects from the web entry point. */
defined('access') || define('access', 'usercp');
defined('__BASE_URL__') || define('__BASE_URL__', 'https://fixture.invalid/');
defined('__PATH_TEMPLATE_ROOT__') || define('__PATH_TEMPLATE_ROOT__', $root . '/templates/default/');
defined('__PATH_TEMPLATE_CSS__') || define('__PATH_TEMPLATE_CSS__', 'https://fixture.invalid/templates/default/css/');
defined('__PATH_TEMPLATE_JS__') || define('__PATH_TEMPLATE_JS__', 'https://fixture.invalid/templates/default/js/');
if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="fixture-token">';
    }
}
if (!function_exists('message')) {
    function message($type = 'info', $text = ''): void
    {
        echo '<div class="alert alert-' . htmlspecialchars((string)$type, ENT_QUOTES) . '">'
            . htmlspecialchars((string)$text, ENT_QUOTES) . '</div>';
    }
}

/**
 * A service-shaped summary: one main warehouse and two extended ones.
 *
 * @return array<string,mixed>
 */
function warehousePageSummary(): array
{
    return [
        'active_vault_id' => 2,
        'model' => 'extended',
        'vaults' => [
            ['vault_id' => 0, 'label' => 'Primary Warehouse (Vault #0)', 'is_primary' => true, 'is_active' => false],
            ['vault_id' => 1, 'label' => 'Extended Warehouse (Vault #1)', 'is_primary' => false, 'is_active' => false],
            ['vault_id' => 2, 'label' => 'Extended Warehouse (Vault #2)', 'is_primary' => false, 'is_active' => true],
        ],
    ];
}

/** The inspection of the main warehouse: eight columns by fifteen rows. */
function warehousePageInspection(): array
{
    return [
        'vault_id' => 0,
        'label' => 'Primary Warehouse (Vault #0)',
        'is_primary' => true,
        'is_active' => true,
        'width' => 8,
        'height' => 15,
        'total_slots' => 120,
        'used_slots' => 0,
        'free_slots' => 120,
        'money' => 0,
        'items' => [
            // Two items that cover the cells they own, exactly as the
            // inspection reports them.
            ['slot' => 0, 'x' => 0, 'y' => 0, 'width' => 2, 'height' => 3, 'item' => ['index' => 1, 'group' => 0]],
            ['slot' => 24, 'x' => 0, 'y' => 3, 'width' => 1, 'height' => 2, 'item' => ['index' => 2, 'group' => 0]],
        ],
    ];
}

/** Renders the warehouse view with a summary and a selected vault. */
function warehousePageRender(string $root, array $summary, int $selected): string
{
    $vaultSummary = $summary;
    $selectedVault = $selected;
    $vaultInspection = warehousePageInspection();
    $itemApi = null;
    $isOnline = false;
    ob_start();
    require $root . '/templates/default/inc/warehouse.php';
    return (string)ob_get_clean();
}

// -- The vocabulary names the main warehouse and keeps the extension out --
$summary = VaultSummary::normalize(warehousePageSummary());
$main = VaultSummary::mainWarehouse($summary);
warehousePageCheck(is_array($main), 'The vocabulary names a main warehouse.');
warehousePageCheck((int)$main['vault_number'] === 0, 'The main warehouse is the primary vault.');
warehousePageCheck(
    VaultSummary::mainWarehouse(['vaults' => [['vault_number' => 3, 'is_primary' => false]]]) === null,
    'A summary without a primary vault names no main warehouse.'
);
warehousePageCheck(
    (int)VaultSummary::mainWarehouse(['vaults' => [['vault_id' => 0]]])['vault_number'] === 0,
    'Vault zero is the main warehouse even when it is not marked primary.'
);

$only = VaultSummary::mainWarehouseOnly(warehousePageSummary());
warehousePageCheck(count($only['vaults']) === 1, 'A main-warehouse summary holds one vault.');
warehousePageCheck((int)$only['vaults'][0]['vault_number'] === 0, 'The main-warehouse summary holds the main warehouse.');
warehousePageCheck(VaultSummary::numbers($only) === [0], 'The extended warehouses are not in the main-warehouse summary.');
warehousePageCheck((int)$only['active_vault'] === 2, 'The in-game state of the account is still reported.');
warehousePageCheck(VaultSummary::mainWarehouseOnly([])['vaults'] === [], 'An empty summary stays empty.');

// -- The page renders the main warehouse and offers no vault choice --
$page = warehousePageRender($root, $only, 0);
warehousePageCheck(strpos($page, 'Main Warehouse') !== false, 'The page presents the main warehouse.');
warehousePageCheck(strpos($page, 'data-vault-tab') === false, 'The page offers no vault tab.');
warehousePageCheck(strpos($page, 'mu-market-tabs') === false, 'The page renders no vault navigation.');
warehousePageCheck(strpos($page, '?vault=1') === false, 'The page links to no other vault.');
warehousePageCheck(strpos($page, '?vault=2') === false, 'The page links to no extended vault.');
warehousePageCheck(strpos($page, 'Vault #1') === false, 'The page names no extended vault.');
warehousePageCheck(strpos($page, 'Vault #2') === false, 'The page names no second extended vault.');
warehousePageCheck(substr_count($page, 'class="mu-warehouse-grid"') === 1, 'The page renders one warehouse grid.');
warehousePageCheck(strpos($page, 'Extended Account Warehouse') === false, 'The page does not advertise an extended warehouse.');
warehousePageCheck(strpos($page, 'SPLIT_TABLE') === false, 'The page does not advertise a split storage.');

// Every child of the grid takes its place in it. A child without a place is
// placed by the grid itself, and the items already own the cells they
// cover: the rest would fall out of the grid and pile up under the
// inventory as a second, squeezed block of stripes.
$cells = substr_count($page, 'class="mu-grid-cell"');
$placedCells = substr_count($page, 'class="mu-grid-cell" style="grid-column:');
$items = substr_count($page, 'class="mu-grid-item quality-');
warehousePageCheck($cells === 120, 'The grid holds the cells of the warehouse.');
warehousePageCheck($placedCells === $cells, 'Every cell of the grid takes its place in it.');
warehousePageCheck($items === 2, 'The grid holds the items of the warehouse.');
warehousePageCheck(
    substr_count($page, 'grid-row:') === $cells + $items,
    'Only the cells and the items of the grid are placed in it.'
);

// A request that names the extended vault still renders the main warehouse:
// the page ignores the vault parameter instead of moving off the main one.
$requested = warehousePageRender($root, $only, 1);
warehousePageCheck(strpos($requested, 'Main Warehouse') !== false, 'The page still presents the main warehouse.');
warehousePageCheck(strpos($requested, 'Vault #1') === false, 'The page never presents the extended vault.');

// -- The controller asks for the main warehouse alone --
$controller = (string)file_get_contents($root . '/modules/usercp/warehouse.php');
warehousePageCheck(
    strpos($controller, 'mainWarehouseOnly(') !== false,
    'The page asks the vault vocabulary for the main warehouse alone.'
);
warehousePageCheck(
    strpos($controller, 'requestedNumber($_GET)') === false,
    'The page does not read a vault out of the request.'
);
warehousePageCheck(
    strpos($controller, 'switchVault($username, $mainVaultNumber)') !== false,
    'Only the main warehouse can be made the active in-game one.'
);
warehousePageCheck(
    strpos($controller, 'This page presents your main warehouse only.') !== false,
    'A request to switch to another vault is refused.'
);
warehousePageCheck(
    substr_count($controller, "usercp/warehouse/?vault=") === 0,
    'The page never redirects to a vault parameter.'
);

echo 'PASS: ' . $checks . " main warehouse page checks. Synthetic summary only; no database, HTTP or activation.\n";
