<?php
require_once dirname(__DIR__, 2).'/includes/classes/class.sitebranding.php';
if(!defined('access')||access!=='admincp')exit;
$playerNavigationModules=['players'=>true];
$currentNavigationModule=isset($playerNavigationModules[$admincpModule])?'players':$admincpModule;
$playerNavigationRendered=false;
$newsNavigationModules=array_fill_keys(['addnews','managenews','editnews','addnewstranslation','editnewstranslation','newssettings'],true);
$legacyNewsSettings=$admincpModule==='modules_manager'&&($_GET['config']??null)==='news';
$newsNavigationRendered=false;
if(isset($newsNavigationModules[$admincpModule])||$legacyNewsSettings)$currentNavigationModule='managenews';
$legacyEmailSettings=in_array($admincpModule,['modules_manager','accountservices'],true)&&($_GET['config']??null)==='email';
$legacyCommerceSettings=$admincpModule==='commerce_core'||($admincpModule==='modules_manager'&&($_GET['config']??null)==='commerce_core');
$backendNavigationCurrent=$legacyEmailSettings?'emaildelivery':($legacyCommerceSettings?'backend_commerce':$admincpModule);
$backendNavigationModules=['backend'=>'Omniversal SDK','backend_commerce'=>'Commerce','admincp_access'=>'Staff','connection_settings'=>'Database','cachemanager'=>'Cache','cronmanager'=>'Tasks','phrases'=>'Language','creditsconfigs'=>'Currencies','vipconfigs'=>'VIP','emaildelivery'=>'Email Delivery'];
$admincpModuleAllowedCache=[];
$backendNavigationModules['architecture_audit']='Quality Audit';
$admincpModuleAllowed=static function(string $mod)use(&$admincpModuleAllowedCache):bool{
    return $admincpModuleAllowedCache[$mod] ?? ($admincpModuleAllowedCache[$mod] = is_file(__PATH_ADMINCP_MODULES__.$mod.'.php') && admincp_allowed($mod));
};
$backendNavigationAvailable=[];
foreach($backendNavigationModules as $module=>$label)if($admincpModuleAllowed($module))$backendNavigationAvailable[$module]=$label;
$backendNavigationHome=array_key_first($backendNavigationAvailable);
$backendNavigationActive=isset($backendNavigationModules[$backendNavigationCurrent]);
$backendNavigationRendered=false;
if($backendNavigationActive)$currentNavigationModule='backend';
$settingsNavigationModules=['modules_manager'=>'OmniDragon Family','commerce_core'=>'Commerce Core','webshop'=>'Webshop','accountservices'=>'Account Services','character'=>'Character Services','guilds'=>'Guilds','marketchar'=>'Market','events'=>'Events','voteshop'=>'Community Rewards','vipshop'=>'VIP Store','socialshares'=>'Sharing','discordlink'=>'Discord'];
$settingsNavigationAvailable=[];
foreach($settingsNavigationModules as $module=>$label)if($admincpModuleAllowed($module))$settingsNavigationAvailable[$module]=$label;
$settingsNavigationHome=array_key_first($settingsNavigationAvailable);
$settingsNavigationActive=!$legacyCommerceSettings&&!$legacyNewsSettings&&!$legacyEmailSettings&&(isset($settingsNavigationModules[$admincpModule])||in_array($admincpModule,['giftcodes','lottery'],true)||($admincpModule==='players'&&($_GET['view']??'')==='services'));
$settingsNavigationCurrent=$admincpModule==='players'?'character':($admincpModule==='accountservices'?'modules_manager':$admincpModule);
if(in_array($admincpModule,['commerce_core','commerceconfig','webshop','workshop','playermarket','battlepass','guilds','marketchar','events','voteshop','vipshop','socialshares','discordlink','giftcodes','lottery'],true))$settingsNavigationCurrent='modules_manager';
$settingsNavigationRendered=false;
if($settingsNavigationActive)$currentNavigationModule='modules_manager';
$rewardsNavigationModules=['voteshop'=>'Rewards','socialshares'=>'Sharing','discordlink'=>'Discord'];
$rewardsNavigationAvailable=[];
foreach($rewardsNavigationModules as $module=>$label)if($admincpModuleAllowed($module))$rewardsNavigationAvailable[$module]=$label;
$rewardsNavigationHome=array_key_first($rewardsNavigationAvailable);
$rewardsNavigationActive=isset($rewardsNavigationModules[$admincpModule])||($admincpModule==='modules_manager'&&($_GET['config']??null)==='voteshop');
$rewardsNavigationRendered=false;
$websiteNavigationModules=['website_settings'=>'Website settings','navbar'=>'Navigation & menus'];
$websiteNavigationAvailable=[];
foreach($websiteNavigationModules as $module=>$label)if($admincpModuleAllowed($module))$websiteNavigationAvailable[$module]=$label;
$websiteNavigationHome=array_key_first($websiteNavigationAvailable);
$websiteNavigationCurrent=$admincpModule==='usercp'?'navbar':$admincpModule;
$websiteNavigationActive=isset($websiteNavigationModules[$websiteNavigationCurrent]);
$websiteNavigationRendered=false;
if($websiteNavigationActive)$currentNavigationModule='website_settings';
$compactLabels=[
    'players'=>'Zenda Editor',
    'addnews'=>'Publish','managenews'=>'News','searchaccount'=>'Accounts','accountsfromip'=>'By IP','onlineaccounts'=>'Online',
    'searchcharacter'=>'Characters','character'=>'Services','searchban'=>'Bans','banaccount'=>'Ban account','blockedips'=>'IP blocks',
    'creditsconfigs'=>'Currencies','vipconfigs'=>'VIP','creditsmanager'=>'Balances','admincp_access'=>'Staff','connection_settings'=>'Database',
    'website_settings'=>'Website','modules_manager'=>'OmniDragon Family','navbar'=>'Navigation','usercp'=>'Account Panel',
    'backend'=>'Architecture','cachemanager'=>'Cache','cronmanager'=>'Tasks','phrases'=>'Language editor','marketchar'=>'Market',
    'vipshop'=>'VIP Store','voteshop'=>'Community Rewards','socialshares'=>'Sharing','discordlink'=>'Discord','supporttickets'=>'Tickets',
    'events'=>'Events','guilds'=>'Guilds','webshop'=>'Webshop','workshop'=>'Workshop','playermarket'=>'Player Market','battlepass'=>'BattlePass','commerceconfig'=>'Commerce Config'
];
?>
<header class="admin-shell-header">
    <a class="od-admin-skip" href="#main-content">Skip to main content</a>
    <div class="admin-shell-topline">
        <a class="admin-shell-brand" href="<?php echo admincp_e(admincp_base()); ?>"><img src="<?php echo admincp_e(__BASE_URL__.'admincp/img/omnidragon-audit.svg'); ?>" width="44" height="44" alt=""><span><?php echo SiteBranding::html(); ?> <b>OmniDragon <span class="od-admin-brand-detail">Administration</span></b></span></a>
        <div class="admin-shell-account">
            <span class="admin-shell-role"><?php echo admincp_e(\WebEngine\Backend\Security\AdminPolicy::role((array)config('admins',true),$_SESSION['username'])); ?></span>
            <a href="<?php echo admincp_e(admincp_base('admin_pin')); ?>" title="Manage your AdminCP Security PIN"><i class="fas fa-key" aria-hidden="true"></i> PIN</a>
            <a href="<?php echo admincp_e(__BASE_URL__); ?>" target="_blank" rel="noopener">View website <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
            <form method="post" action="<?php echo admincp_e(admincp_base()); ?>" class="admin-config-lock"><?php echo csrf_field(); ?><button type="submit" name="admincp_lock" value="1"><i class="fas fa-lock" aria-hidden="true"></i> Lock</button></form>
        </div>
    </div>
    <nav class="admin-shell-nav" aria-label="Administration">
        <a class="admin-nav-link<?php echo $admincpModule==='home'?' is-active':''; ?>" href="<?php echo admincp_e(admincp_base()); ?>"<?php echo $admincpModule==='home'?' aria-current="page"':''; ?>><i class="fas fa-home" aria-hidden="true"></i> Overview</a>
        <?php foreach($admincpSidebar as $group):
            $first=true;
            foreach((array)$group[1] as $module=>$title):
                if(in_array($module,['giftcodes','lottery'],true))continue;
                if($title===''||!preg_match('/\A[a-zA-Z0-9_-]+\z/D',$module)||!$admincpModuleAllowed($module))continue;
                if($module==='usercp'||isset($websiteNavigationModules[$module])){
                    if($websiteNavigationRendered||$websiteNavigationHome===null)continue;
                    $module='website_settings';$title='Website';$websiteNavigationRendered=true;
                }
                if(isset($settingsNavigationModules[$module])){
                    if($settingsNavigationRendered||$settingsNavigationHome===null)continue;
                    $module='modules_manager';$title='OmniDragon Family';$settingsNavigationRendered=true;
                }
                if(isset($newsNavigationModules[$module])){
                    if($newsNavigationRendered||!$admincpModuleAllowed('managenews'))continue;
                    $module='managenews';$title='News';$newsNavigationRendered=true;
                }
                if(isset($backendNavigationModules[$module])){
                    if($backendNavigationRendered||$backendNavigationHome===null)continue;
                    $module='backend';$title='Architecture';$backendNavigationRendered=true;
                }
                if(isset($playerNavigationModules[$module])){
                    if($playerNavigationRendered||!$admincpModuleAllowed('players'))continue;
                    $module='players';$title='Zenda Editor';$playerNavigationRendered=true;
                }
                if($first){echo '<span class="admin-nav-divider" aria-hidden="true"></span>';$first=false;}
                $active=$currentNavigationModule===$module;
                $navigationHomes=['backend'=>$backendNavigationHome,'modules_manager'=>$settingsNavigationHome,'voteshop'=>$rewardsNavigationHome,'website_settings'=>$websiteNavigationHome];
                $navigationTitles=['backend'=>'Architecture','modules_manager'=>'OmniDragon Family','voteshop'=>'Community Rewards','website_settings'=>'Website'];
        ?>
        <a class="admin-nav-link<?php echo $active?' is-active':''; ?>" href="<?php echo admincp_e(admincp_base($navigationHomes[$module]??$module)); ?>" title="<?php echo admincp_e($navigationTitles[$module]??$group[0].' / '.$title); ?>"<?php echo $active?' aria-current="'.(isset($navigationTitles[$module])?'location':'page').'"':''; ?>><?php echo admincfg_icon($module).admincp_e($compactLabels[$module]??$title); ?></a>
        <?php endforeach;endforeach;
        if(\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins',true),$_SESSION['username'])):
            foreach((array)($extra_admincp_sidebar??[]) as $group):
                if(!is_array($group)||!is_array($group[1]??null))continue;
                foreach($group[1] as $entry):
                    if(!is_array($entry)||!is_string($entry[1]??null)||!is_string($entry[0]??null))continue;
                    $module=explode('&',$entry[1],2)[0];
                    if(!preg_match('/\A[a-zA-Z0-9_-]+\z/D',$module)||!is_file(__PATH_ADMINCP_MODULES__.$module.'.php')||!admincp_allowed($module))continue;
                    if(isset($backendNavigationModules[$module]))continue;
                    if(isset($newsNavigationModules[$module]))continue;
                    if(isset($rewardsNavigationModules[$module]))continue;
                    if($module==='usercp'||isset($websiteNavigationModules[$module]))continue;
                    if(in_array($module,['accountservices','character','guilds','marketchar','events','vipshop','webshop','giftcodes','lottery'],true))continue;
                    if(isset($playerNavigationModules[$module])){
                        if($playerNavigationRendered||!is_file(__PATH_ADMINCP_MODULES__.'players.php')||!admincp_allowed('players'))continue;
                        $module='players';$entry=['Zenda Editor','players'];$playerNavigationRendered=true;
                    }
                    $active=$currentNavigationModule===$module;
        ?>
        <a class="admin-nav-link<?php echo $active?' is-active':''; ?>" href="<?php echo admincp_e(admincp_base($entry[1])); ?>"<?php echo $active?' aria-current="page"':''; ?>><?php echo admincfg_icon($module).admincp_e($entry[0]); ?></a>
        <?php endforeach;endforeach;endif; ?>
    </nav>
    <?php if($websiteNavigationActive&&$websiteNavigationAvailable): ?>
    <nav class="admin-backend-tabs" aria-label="Website modules">
        <span class="admin-backend-tabs-label"><i class="fas fa-globe" aria-hidden="true"></i> Website</span>
        <?php foreach($websiteNavigationAvailable as $module=>$label): ?>
        <a href="<?php echo admincp_e(admincp_base($module)); ?>"<?php echo $websiteNavigationCurrent===$module?' aria-current="page"':''; ?>><?php echo admincfg_icon($module).admincp_e($label); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php if($settingsNavigationActive&&$settingsNavigationAvailable): ?>
    <nav class="admin-backend-tabs" aria-label="Module tools">
        <span class="admin-backend-tabs-label"><i class="fas fa-cubes" aria-hidden="true"></i> Modules</span>
        <?php foreach($settingsNavigationAvailable as $module=>$label): ?>
        <?php if(!in_array($module,['modules_manager','character'],true))continue; ?>
        <a href="<?php echo admincp_e(admincp_base($module)); ?>"<?php echo $settingsNavigationCurrent===$module?' aria-current="page"':''; ?>><?php echo admincfg_icon($module).admincp_e($label); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php if($rewardsNavigationActive&&$rewardsNavigationAvailable): ?>
    <nav class="admin-backend-tabs" aria-label="Community Rewards modules">
        <span class="admin-backend-tabs-label"><i class="fas fa-gift" aria-hidden="true"></i> Community Rewards</span>
        <?php foreach($rewardsNavigationAvailable as $module=>$label): ?>
        <a href="<?php echo admincp_e(admincp_base($module)); ?>"<?php echo $admincpModule===$module||($module==='voteshop'&&$admincpModule==='modules_manager'&&($_GET['config']??null)==='voteshop')?' aria-current="page"':''; ?>><?php echo admincfg_icon($module).admincp_e($label); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php if($backendNavigationActive&&$backendNavigationAvailable): ?>
    <nav class="admin-backend-tabs" aria-label="Backend modules">
        <span class="admin-backend-tabs-label"><i class="fas fa-server" aria-hidden="true"></i> Backend</span>
        <?php foreach($backendNavigationAvailable as $module=>$label): ?>
        <a href="<?php echo admincp_e(admincp_base($module)); ?>"<?php echo $backendNavigationCurrent===$module?' aria-current="page"':''; ?>><?php echo admincfg_icon($module).admincp_e($label); ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php
        $odRouteCatalog = new \WebEngine\Backend\ControlCenter\WorkspaceCatalog(__PATH_ADMINCP_MODULES__);
        $odRouteContext = $odRouteCatalog->active((array)config('admins',true),(string)($_SESSION['username'] ?? ''),$admincpModule,$_GET);
        if($odRouteContext !== null):
    ?>
    <nav class="admin-backend-tabs" aria-label="Administration workspace breadcrumb">
        <a href="#admin-workspace-<?php echo admincp_e($odRouteContext['workspace']); ?>" data-admin-directory-link><?php echo admincp_e($odRouteContext['workspace_label']); ?></a>
        <span aria-hidden="true"> / </span>
        <span aria-current="location"><?php echo admincp_e($odRouteContext['page']['label']); ?></span>
    </nav>
    <?php endif; ?>
    <?php require __DIR__.'/workspace-directory.php'; ?>
</header>
