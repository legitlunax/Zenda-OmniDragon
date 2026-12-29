<?php
return static function(callable $check,callable $throws):void{
    $root=dirname(__DIR__,3);
    $read=static function(string $path)use($root):string{return file_get_contents($root.'/'.$path);};
    $controller=$read('modules/usercp/myaccount.php');
    $check(strpos($controller,'inc/account/characters.php')!==false,'MyAccounts embeds character services');
    $check(strpos($controller,'inc/account/dashboard.php')!==false,'MyAccounts retains account details');
    $check(strpos($read('templates/default/inc/account/page-header.php'),'<h1 id="myaccounts-title">My Accounts</h1>')!==false,'Combined page has its requested title');
    $check(strpos($controller,'ma-workspace-account-only')!==false,'Disabled character feature does not reserve an empty column');
    $css=$read('templates/default/css/myaccounts.css');
    $check(strpos($css,'@media(max-width:1100px)')!==false,'Workspace collapses on smaller screens');
    $check(strpos($css,'@media(max-width:600px)')!==false,'Mobile has a dedicated compact layout');
    $check(strpos($css,':focus-visible')!==false,'Keyboard focus remains visible');
    $check(strpos($read('templates/default/inc/account/dashboard.php'),'ma-inline-actions')===false,'Account security actions are not duplicated');
    $check(strpos($read('templates/default/index.php'),'templateBuildUsercpHubMenu(')===false,'Retired User CP navbar is not rendered');
    $check(strpos($read('templates/default/inc/account/dashboard.php'),'class="ma-hero"')===false,'Duplicate account hero is removed');
    foreach(['templates/default/inc/account/characters.php','templates/default/inc/character-services.php','templates/default/inc/character-market.php','templates/default/inc/market/browse.php'] as $path){
        $check(strpos($read($path),'usercp/character/')===false,'Character controls use the combined route: '.$path);
    }
    $styles=json_decode($read('includes/config/ui.json'),true);
    $check(is_array($styles),'UI configuration remains valid JSON');
    $check(strpos($read('templates/default/inc/stylesheets.php'),"if(\$cssRoute==='usercp-myaccount')echo '<script")!==false,'Combined page loads character interactions');
    $check(strpos($read('modules/usercp/character.php'),"'POST'?307:302")!==false,'Legacy character redirects preserve POST submissions');
};