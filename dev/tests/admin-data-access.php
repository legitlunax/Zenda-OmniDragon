<?php
/** Offline only: no application bootstrap, installed HTTP or database. */
require_once dirname(__DIR__).'/tools/admin-data-access-inventory.php';
require_once dirname(__DIR__, 2).'/admincp/inc/data-access-disclosure.php';
$checks = 0;
function adaCheck(bool $condition, string $message): void {
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException($message);
}
$root = dirname(__DIR__, 2);
$inventory = adminDataAccessBuild($root);
$saved = json_decode(file_get_contents($root.'/admincp/data/data-access-inventory.json'), true, 512, JSON_THROW_ON_ERROR);
adaCheck($inventory === $saved, 'Inventory must match current source.');
$allow = static function (string $module): bool { return true; };
$deny = static function (string $module): bool { return false; };
foreach ($inventory['files'] as $path => $record) {
    adaCheck(hash_file('sha256', $root.'/'.$path) === $record['sha256'], 'Snapshot hash: '.$path);
    adaCheck(count($record['categories']) > 0, 'Every inspected file has a classification.');
    if (dirname($path) === 'admincp/modules') {
        $module = basename($path, '.php');
        $html = admincp_data_access_render($module, [], $inventory, $allow);
        adaCheck(strpos($html, $path) !== false, 'Every module gets a disclosure: '.$module);
        adaCheck(strpos($html, 'not a runtime trace') !== false, 'Scope caveat: '.$module);
        adaCheck(admincp_data_access_render($module, [], $inventory, $deny) === '', 'Denial does not disclose: '.$module);
    }
    if (dirname($path) === 'admincp/modules/mconfig') {
        $config = basename($path, '.php');
        // These compatibility wrappers intentionally select a canonical destination.
        if (in_array($config, ['newrankings', 'news', 'email', 'vipshop'], true)) continue;
        $selected = admincp_data_access_selection('modules_manager', ['config' => $config], $inventory['files'], $allow);
        adaCheck(in_array($path, $selected, true), 'Selected config is independently classified: '.$config);
    }
}
$probe = adminDataAccessInspect('<?php // omniversalSdk(); $db->query("SELECT fake");'."\n".'$x = "omniversalSdk()"; echo "SELECT fake";');
adaCheck($probe['categories'] === ['NoSDK detected'], 'Comments and ordinary strings cannot invent SDK or SQL calls.');
$mixed = adminDataAccessInspect('<?php backend()->omniversalSdk()->vipSettings(); $db->query("SELECT id FROM test"); new CreditSystem(); config("x");');
foreach (['Omniversal SDK', 'DirectSQL', 'LegacySDK', 'Direct', 'Direct service'] as $category) adaCheck(in_array($category, $mixed['categories'], true), 'Detect '.$category);
adaCheck(in_array('Hardcoded', $inventory['files']['admincp/modules/architecture_audit.php']['categories'], true), 'Illustrative planner is identified.');
adaCheck(in_array('Omniversal SDK', $inventory['files']['admincp/modules/vipconfigs.php']['categories'], true), 'VIP typed gateway is identified.');
adaCheck(strpos(admincp_data_access_render('vipconfigs', [], $inventory, $allow), 'Mixed / Review:') !== false, 'Mixed ownership is explained.');
$limited = static function (string $module): bool { return $module === 'modules_manager'; };
$selection = admincp_data_access_selection('modules_manager', ['config' => 'vipshop'], $inventory['files'], $limited);
adaCheck(!in_array('admincp/modules/vipshop.php', $selection, true), 'Wrapper cannot disclose denied child.');
foreach ([['config' => ['vipshop']], ['config' => '../vipshop'], ['config' => '<script>']] as $query) {
    adaCheck(count(admincp_data_access_selection('modules_manager', $query, $inventory['files'], $allow)) === 1, 'Malformed selector never becomes a path.');
}
$unknown = admincp_data_access_render('future_plugin', [], [], $allow);
adaCheck(strpos($unknown, 'No inventory entry') !== false, 'Missing inventory is unknown, not no SDK.');
adaCheck(admincp_data_access_selection('../vipshop', [], $inventory['files'], $allow) === [], 'Traversal module rejected.');
adaCheck(strpos(admincp_data_access_render('<script>', [], [], $allow), '<script>') === false, 'Output is escaped.');
$renderer = file_get_contents($root.'/admincp/inc/data-access-disclosure.php');
adaCheck(strpos($renderer, 'backend()') === false && strpos($renderer, 'query_fetch(') === false, 'Rendering never resolves data services.');
$shell = file_get_contents($root.'/admincp/index.php');
adaCheck(strpos($shell, 'admincp_data_access_render(') > strpos($shell, 'if($admincpUnlocked) {'), 'Disclosure is behind admin unlock.');
echo "AdminCP data-access disclosure: $checks checks passed.\n";