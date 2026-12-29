<?php
/** AdminCP assets are independent of the selected website template. */
$adminAssetRoot = dirname(__DIR__);
$adminAssetBase = __BASE_URL__.'admincp/';
if(($admincpModule??'')==='architecture_audit')echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'css/components/admin-architecture-audit.css?v='.filemtime($adminAssetRoot.'/css/components/admin-architecture-audit.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
// The BattlePass season window is edited with a calendar.
$adminNeedsBattlePassCalendar=(in_array($admincpModule??'',['backend_commerce','commerce_core'],true)&&($_GET['member']??null)==='battlepass')||(($admincpModule??'')==='modules_manager'&&($_GET['config']??null)==='commerce_core'&&($_GET['member']??null)==='battlepass');
if($adminNeedsBattlePassCalendar)echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'assets/libs/bootstrap-datepicker/dist/css/bootstrap-datepicker3.min.css?v='.filemtime($adminAssetRoot.'/assets/libs/bootstrap-datepicker/dist/css/bootstrap-datepicker3.min.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
require __DIR__.'/asset-options.php';
if($adminNeedsDataTables)echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'assets/libs/datatables.net-bs4/css/dataTables.bootstrap4.css?v='.filemtime($adminAssetRoot.'/assets/libs/datatables.net-bs4/css/dataTables.bootstrap4.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
if(($admincpModule??'')==='phrases')echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'css/components/admin-languages.css?v='.filemtime($adminAssetRoot.'/css/components/admin-languages.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
if(in_array(($admincpModule??''),['control_center','backend','connection_settings'],true))echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'css/components/admin-backend.css?v='.filemtime($adminAssetRoot.'/css/components/admin-backend.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
echo '<link rel="icon" type="image/x-icon" href="'.htmlspecialchars($adminAssetBase.'favicon.ico?v='.filemtime($adminAssetRoot.'/favicon.ico'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
foreach ([
    'css/style.min.css','css/components/shared.css','css/components/admin-inline.css','css/components/admin-configuration.css','css/components/admin-data-access.css',
    'css/components/admin-overview.css','css/components/admin-overview-registration.css',
    'css/components/admin-news.css','css/components/admin-menu.css','css/components/admin-currencies.css','css/components/admin-modules.css',
    'css/components/admin-website.css','css/components/admin-character-services.css',
    'css/components/admin-gaming.css','css/components/admin-palette.css','css/components/admin-vipshop.css','css/components/admin-module-workspace.css'] as $adminCssFile) {
    echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.$adminCssFile.'?v='.filemtime($adminAssetRoot.'/'.$adminCssFile),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
}
echo '<script src="'.htmlspecialchars($adminAssetBase.'js/style-data.js?v='.filemtime($adminAssetRoot.'/js/style-data.js'),ENT_QUOTES,'UTF-8').'" defer></script>'.PHP_EOL;
if(($admincpModule??'')==='lottery'||(($admincpModule??'')==='modules_manager'&&($_GET['config']??null)==='lottery'))echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'css/components/admin-lottery.css?v='.filemtime($adminAssetRoot.'/css/components/admin-lottery.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
if(($admincpModule??'')==='castlesiege'||(($admincpModule??'')==='modules_manager'&&($_GET['config']??null)==='castlesiege'))echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'css/components/admin-castlesiege.css?v='.filemtime($adminAssetRoot.'/css/components/admin-castlesiege.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
if(($admincpModule??'')==='supporttickets'){
    $supportLayout=dirname($adminAssetRoot).'/templates/default/css/components/usercp-supporttickets.css';
    echo '<link rel="stylesheet" href="'.htmlspecialchars(__BASE_URL__.'templates/default/css/components/usercp-supporttickets.css?v='.filemtime($supportLayout),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
    echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'css/components/admin-supporttickets.css?v='.filemtime($adminAssetRoot.'/css/components/admin-supporttickets.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;
}
// Host adaptation of UI Kit primitives, deliberately last in the shell cascade.
echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'css/components/admin-omnidragon.css?v='.filemtime($adminAssetRoot.'/css/components/admin-omnidragon.css'),ENT_QUOTES,'UTF-8').'">'.PHP_EOL;

// OmniDragon Editor styles follow inherited dashboard rules.
if (($admincpModule ?? '') === 'players') echo '<link rel="stylesheet" href="'.htmlspecialchars($adminAssetBase.'css/components/admin-omnidragon-editor.css?v='.filemtime($adminAssetRoot.'/css/components/admin-omnidragon-editor.css'), ENT_QUOTES, 'UTF-8').'">'.PHP_EOL;
