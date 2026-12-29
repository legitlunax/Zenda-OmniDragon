<?php
declare(strict_types=1);
/** Only the OmniDragon Editor may render at the player entry. No installed bootstrap. */
if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__, 2);
require $root.'/includes/backend/autoload.php';
define('access', 'admincp'); define('__BASE_URL__', 'https://fixture.invalid/');
$role = 100; $checks = 0;
function config($key, $return = false) { return $key === 'admins' ? ['Staff'=>$GLOBALS['role'],'Owner'=>100] : null; }
function message($type, $text) { echo htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function hubCheck(bool $ok, string $label): void { global $checks; if (!$ok) throw new RuntimeException($label); ++$checks; }
require $root.'/admincp/inc/player-entry.php';
function hubRender(array $query = [], string $method = 'GET'): string {
    $_GET=$query; $_POST=['player_save'=>'1','player_inventory'=>'remove'];
    $_SESSION=['username'=>'Staff','csrf_token'=>str_repeat('a',64)];
    $_SERVER['REQUEST_METHOD']=$method; http_response_code(200);
    ob_start(); admin_players_entry(null); return ob_get_clean();
}
foreach (['accounts','characters','ip','online','bans'] as $view) {
    $html=hubRender(['view'=>$view]);
    hubCheck(http_response_code()===200, 'OmniDragon Editor route renders: '.$view);
    hubCheck(substr_count($html,'id="omnidragon-editor"')===1, 'Exactly one OmniDragon Editor: '.$view);
    foreach (['data-omnidragon-search','data-omnidragon-results','data-omnidragon-overview','data-omnidragon-characters','data-omnidragon-editor-pane','data-omnidragon-inventory','js/omnidragon-editor.js'] as $marker) hubCheck(strpos($html,$marker)!==false,'OmniDragon Editor interaction marker: '.$marker);
hubCheck(strpos($html,'data-omnidragon-search class="admin-config-lock"')!==false,'The editor search is not mistaken for unsaved configuration work');
$editorScript=(string)file_get_contents($root.'/admincp/js/omnidragon-editor.js');
hubCheck(substr_count($editorScript,'event.preventDefault();')>=2,'The editor answers the warehouse and refresh clicks itself instead of leaving the page');
    foreach (['omnidragon-editor-operations','omnidragon-editor-dashboard','player_group','player_inventory','Legacy Player Manager','player-manager.js'] as $marker) hubCheck(strpos($html,$marker)===false,'No alternate UI: '.$marker);
}
foreach (['legacy','ban','balances','ipblocks','services'] as $view) {
    hubCheck(strpos(hubRender(['view'=>$view]),'data-omnidragon-editor')===false && http_response_code()===410,'Retired view cannot select alternate tools: '.$view);
}
foreach ([[], '../legacy', 'unknown'] as $view) { hubRender(['view'=>$view]); hubCheck(http_response_code()===400,'Malformed view rejected'); }
foreach (['POST','PUT','DELETE'] as $method) { $html=hubRender([],$method); hubCheck(http_response_code()===405 && strpos($html,'data-omnidragon-editor')===false,'Old forms cannot execute through player page: '.$method); }
foreach ([1,50] as $level) { $role=$level; $html=hubRender(); hubCheck(http_response_code()===403 && strpos($html,'data-omnidragon-editor')===false,'Owner denial before editor rendering'); }
$role=100;
hubCheck(hubRender()!=='' && http_response_code()===200,'Default entry renders the OmniDragon Editor only');
foreach (['omnidragon-editor-controller.php','omnidragon-editor-forms.php','omnidragon-editor-inventory.php','omnidragon-editor-operations.php','omnidragon-editor-balances.php'] as $file) hubCheck(!is_file($root.'/admincp/inc/'.$file),'Alternate renderer physically removed: '.$file);
hubCheck(!is_file($root.'/admincp/js/player-manager.js')&&!is_file($root.'/admincp/css/components/admin-players.css'),'Alternate assets physically removed');
hubCheck(!function_exists('admin_players_render_editor')&&!function_exists('admin_omnidragon_editor_content'),'No hidden fallback editor loaded');
foreach (['character','marketchar'] as $module) {
    $source=file_get_contents($root.'/admincp/modules/'.$module.'.php');
    hubCheck(strpos($source,'character-services-entry.php')!==false && strpos($source,'omnidragon-editor')===false,'Settings do not load removed editor: '.$module);
}
foreach (['searchaccount','accountinfo','searchcharacter','editcharacter','accountsfromip','onlineaccounts','searchban','banaccount','blockedips','creditsmanager'] as $module) {
    try { \WebEngine\Backend\Security\AdminRequest::module(['module'=>$module]); throw new RuntimeException('Old route accepted'); }
    catch (\WebEngine\Backend\Http\Exception $e) { hubCheck($e->status===410,'Old WebEngine URL remains gone: '.$module); }
}
echo 'PASS: '.$checks." OmniDragon Editor only entry, removed UI, authorization and retired-route checks. No live services.\n";