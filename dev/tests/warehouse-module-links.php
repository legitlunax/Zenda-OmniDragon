<?php
declare(strict_types=1);
/**
 * The warehouse page offers only the destinations whose module is enabled.
 *
 * The item market, the workshop and the webshop each own an activation
 * switch. A link to a disabled module leads the player to an error page, so
 * the page asks the one owner of the module activation and offers only the
 * destinations that are enabled.
 *
 * This fixture proves the rule without a database, without HTTP and without
 * an installed configuration: synthetic module configurations decide the
 * activation, and the rendered page carries only the offered destinations.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Commerce\Config\ModuleActivation;
use WebEngine\Backend\Config\Repository;

$checks = 0;
function warehouseModuleCheck(bool $ok, string $label): void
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

/** Renders the warehouse view with the offered destinations. */
function warehouseModuleRender(string $root, array $destinations): string
{
    $warehouseDestinations = $destinations;
    $vaultSummary = [
        'model' => 'split_table',
        'active_vault' => 0,
        'vaults' => [['vault_number' => 0, 'label' => 'Primary Warehouse (Vault #0)', 'is_primary' => true, 'is_active' => true]],
    ];
    $selectedVault = 0;
    $vaultInspection = [
        'vault_id' => 0,
        'is_primary' => true,
        'is_active' => true,
        'width' => 8,
        'height' => 15,
        'total_slots' => 120,
        'used_slots' => 0,
        'free_slots' => 120,
        'money' => 0,
        'items' => [],
    ];
    $itemApi = null;
    $isOnline = false;
    ob_start();
    require $root . '/templates/default/inc/warehouse.php';
    return (string)ob_get_clean();
}

// -- The one owner of the module activation --
$fixture = sys_get_temp_dir() . '/warehouse-modules-' . bin2hex(random_bytes(6));
mkdir($fixture . '/includes/config/modules', 0700, true);
try {
    $repository = new Repository($fixture . '/includes/config');
    $write = static function (string $file, string $body) use ($fixture): void {
        file_put_contents($fixture . '/includes/config/modules/' . $file, $body);
    };
    $write('usercp.itemmarket.xml', '<settings><active>1</active></settings>');
    $write('usercp.workshop.xml', '<settings><active>1</active></settings>');
    $write('webshop.xml', '<settings><active>1</active><usercp_active>1</usercp_active></settings>');

    $activation = new ModuleActivation($repository, $fixture);
    warehouseModuleCheck($activation->enabled('itemmarket'), 'An enabled item market is enabled');
    warehouseModuleCheck($activation->enabled('workshop'), 'An enabled workshop is enabled');
    warehouseModuleCheck($activation->enabled('webshop'), 'An enabled webshop account page is enabled');

    $write('usercp.itemmarket.xml', '<settings><active>0</active></settings>');
    $write('usercp.workshop.xml', '<settings><active>0</active></settings>');
    $write('webshop.xml', '<settings><active>1</active><usercp_active>0</usercp_active></settings>');
    $repository->forget('usercp.itemmarket');
    $repository->forget('usercp.workshop');
    $activation = new ModuleActivation($repository, $fixture);
    warehouseModuleCheck(!$activation->enabled('itemmarket'), 'A disabled item market is not enabled');
    warehouseModuleCheck(!$activation->enabled('workshop'), 'A disabled workshop is not enabled');
    warehouseModuleCheck(!$activation->enabled('webshop'), 'A disabled webshop account page is not enabled');

    // The shop itself and the account page that buys from it are two switches.
    $write('webshop.xml', '<settings><active>0</active><usercp_active>1</usercp_active></settings>');
    warehouseModuleCheck(
        (new ModuleActivation($repository, $fixture))->enabled('webshop'),
        'The webshop account page follows its own switch'
    );

    // A module that never declared a switch was never disabled.
    unlink($fixture . '/includes/config/modules/usercp.itemmarket.xml');
    $repository->forget('usercp.itemmarket');
    warehouseModuleCheck(
        (new ModuleActivation($repository, $fixture))->enabled('itemmarket'),
        'A module without an activation switch is enabled'
    );
    warehouseModuleCheck(
        !(new ModuleActivation($repository, $fixture))->enabled('unknown'),
        'An unknown module is never enabled'
    );
} finally {
    foreach (glob($fixture . '/includes/config/modules/*.xml') ?: [] as $file) {
        unlink($file);
    }
    @rmdir($fixture . '/includes/config/modules');
    @rmdir($fixture . '/includes/config');
    @rmdir($fixture . '/includes');
    @rmdir($fixture);
}

// -- The page offers only the enabled destinations --
// The controller builds the address; the view escapes it when it renders it
// and carries the plain one into the script of the inspector.
$routes = [
    'itemmarket' => 'https://fixture.invalid/usercp/itemmarket/?tab=sell&vault=0',
    'workshop' => 'https://fixture.invalid/usercp/workshop/?tab=workbench&vault=0',
    'webshop' => 'https://fixture.invalid/usercp/webshop/?vault=0',
];
$escaped = array_map(static function (string $address): string {
    return str_replace('&', '&amp;', $address);
}, $routes);

$page = warehouseModuleRender($root, $routes);
foreach (['itemmarket', 'workshop', 'webshop'] as $destination) {
    warehouseModuleCheck(strpos($page, $escaped[$destination]) !== false, 'The page offers ' . $destination);
}

$page = warehouseModuleRender($root, ['workshop' => $routes['workshop']]);
warehouseModuleCheck(strpos($page, $escaped['workshop']) !== false, 'The page offers the enabled workshop');
warehouseModuleCheck(strpos($page, $escaped['itemmarket']) === false, 'The page hides the disabled item market');
warehouseModuleCheck(strpos($page, $routes['itemmarket']) === false, 'The page carries no address of the disabled item market');
warehouseModuleCheck(strpos($page, $escaped['webshop']) === false, 'The page hides the disabled webshop');
warehouseModuleCheck(strpos($page, 'Sell Items from Your Warehouse') === false, 'The page names no disabled item market');
warehouseModuleCheck(strpos($page, 'Sell this Item on Market') === false, 'The page offers no quick action of the disabled item market');
warehouseModuleCheck(strpos($page, 'Use this Item in Workshop') !== false, 'The page keeps the quick action of the enabled workshop');
warehouseModuleCheck(strpos($page, 'Use Your Warehouse in Workshop') !== false, 'The page names the enabled workshop');

$page = warehouseModuleRender($root, []);
warehouseModuleCheck(strpos($page, 'mu-vault-actions') === false, 'A page without destinations shows no destination block');
warehouseModuleCheck(strpos($page, 'usercp/itemmarket') === false, 'A page without destinations links to no module');
warehouseModuleCheck(strpos($page, 'usercp/workshop') === false, 'A page without destinations links to no workshop');
warehouseModuleCheck(strpos($page, 'mu-inspector-actions') !== false, 'The inspector keeps its own block');

// -- The page asks the one owner --
$module = (string)file_get_contents($root . '/modules/usercp/warehouse.php');
warehouseModuleCheck(
    strpos($module, 'new \WebEngine\Backend\Commerce\Config\ModuleActivation(') !== false,
    'The warehouse page asks the one owner of the module activation'
);
warehouseModuleCheck(
    substr_count($module, "->enabled('") === 3,
    'The warehouse page asks about every destination it may offer'
);
warehouseModuleCheck(
    strpos($module, "usercp/itemmarket/?tab=sell") !== false
        && strpos($module, "usercp/workshop/?tab=workbench") !== false
        && strpos($module, "usercp/webshop/?vault=") !== false,
    'Every destination keeps its own route'
);

echo 'PASS: ' . $checks . " warehouse module link checks. Synthetic module configuration only; no database, HTTP or activation.\n";
