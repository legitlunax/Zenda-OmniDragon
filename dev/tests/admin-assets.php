<?php
declare(strict_types=1);
/** Offline asset rendering only: no installed bootstrap, database, HTTP or writes. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
define('__BASE_URL__', 'https://admin-fixture.invalid/');
$checks = 0;
function assetCheck(bool $value, string $label): void {
    global $checks;
    if (!$value) throw new RuntimeException($label);
    ++$checks;
}
function renderAdminAssets(string $module, ?string $config = null): string {
    global $root;
    $admincpModule = $module;
    $_GET = $config === null ? [] : ['config' => $config];
    ob_start();
    require $root.'/admincp/inc/stylesheets.php';
    require $root.'/admincp/inc/scripts.php';
    return ob_get_clean();
}
$bytesSaved = 0;
foreach(['players'] as $route){
    $editorAssets=renderAdminAssets($route);
    assetCheck(strpos($editorAssets,'js/player-manager.js')===false,'Removed player manager script never loads: '.$route);
    assetCheck(strpos($editorAssets,'admin-omnidragon-editor.css')!==false&&strpos($editorAssets,'admin-players.css')===false,'Only the OmniDragon Editor stylesheet is loaded: '.$route);
}
assetCheck(strpos(renderAdminAssets('accountservices','login'),'js/module-workspace.js')!==false,'Legacy account entry receives shared workspace enhancement.');
assetCheck(strpos(renderAdminAssets('modules_manager','login'),'admin-account-services.css')===false,'Assimilated account settings no longer load their retired presentation stylesheet.');
foreach (['js/ckeditor.js', 'assets/libs/perfect-scrollbar/dist/perfect-scrollbar.jquery.min.js', 'assets/extra-libs/sparkline/sparkline.js'] as $file) {
    $bytesSaved += filesize($root.'/admincp/'.$file);
}
foreach (glob($root.'/admincp/modules/*.php') as $file) {
    $module = basename($file, '.php');
    $html = renderAdminAssets($module);
    assetCheck(strpos($html,'control-center-shell.css')===false && strpos($html,'admin-omnidragon.css')!==false,$module.' uses the integrated AdminCP skin without alternate pilot assets');
    assetCheck(strpos($html,'OmniDragon_UI_Kit/public')===false,$module.' does not load the independent demo application');
    $tables = in_array($module, ['home', 'voteshop', 'vipshop'], true);
    assetCheck((strpos($html, 'DataTables/datatables.min.js') !== false) === $tables, $module.' table JS requirements');
    assetCheck((strpos($html, 'dataTables.bootstrap4.css') !== false) === $tables, $module.' table CSS requirements');
    foreach (['ckeditor.js', 'perfect-scrollbar.jquery.min.js', 'sparkline.js', 'float-chart.css'] as $unused) {
        assetCheck(strpos($html, $unused) === false, $module.' excludes unused '.$unused);
    }
    preg_match_all('/<script\b[^>]*src="([^"]+)"[^>]*>/', $html, $scripts, PREG_SET_ORDER);
    foreach ($scripts as $script) {
        assetCheck(strpos($script[0], ' defer') !== false, $module.' defers script '.$script[1]);
        $path = parse_url(html_entity_decode($script[1]), PHP_URL_PATH);
        $path = preg_replace('~^/admincp/~', '', $path);
        assetCheck(is_file($root.'/admincp/'.$path), $module.' script exists: '.$path);
    }
    if ($tables) {
        assetCheck(strpos($html, 'jquery.min.js') < strpos($html, 'datatables.min.js'), 'jQuery precedes table plugin');
        assetCheck(strpos($html, 'datatables.min.js') < strpos($html, 'js/admincp.js'), 'Table plugin precedes shared initializer');
    }
    // New built-in tables must explicitly declare their dependency.
    if (preg_match('/id=["\x27]zero_config2?["\x27]/', file_get_contents($file))) {
        assetCheck($tables, $module.' declares its enhanced tables');
    }
}
foreach (['voteshop', 'vipshop', 'downloads', 'news', 'lottery', 'commerce_core'] as $config) {
    $html = renderAdminAssets('modules_manager', $config);
    $tables = in_array($config, ['voteshop', 'vipshop'], true);
    assetCheck((strpos($html, 'datatables.min.js') !== false) === $tables, 'Workspace table JS: '.$config);
    assetCheck((strpos($html, 'dataTables.bootstrap4.css') !== false) === $tables, 'Workspace table CSS: '.$config);
    if ($config === 'vipshop') assetCheck(strpos($html, 'datatables.min.js') < strpos($html, 'vipshop-orders.js'), 'Order filters register after table plugin');
}
assetCheck(strpos(renderAdminAssets('fixture_plugin'), 'datatables.min.js') !== false, 'Unknown plugin retains legacy table support');
$commerceAssets=renderAdminAssets('backend_commerce');
assetCheck(strpos($commerceAssets,'js/commerce-catalog.js')!==false&&strpos($commerceAssets,'js/commerce-recipes.js')!==false,'Backend API commerce retains catalog and recipe interactions.');
echo "PASS: $checks offline AdminCP asset checks. Removed $bytesSaved unused JS bytes per page; non-table pages also omit ".filesize($root.'/admincp/assets/extra-libs/DataTables/datatables.min.js')." table JS bytes.\n";