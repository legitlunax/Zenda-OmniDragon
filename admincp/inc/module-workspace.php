<?php
declare(strict_types=1);
/** Presentation for Module Settings. Existing module controllers own every save. */
require_once __DIR__.'/configuration.php';

function adminmodules_catalog(): array
{
    return [
        'login'=>['title'=>'Account Login','group'=>'Account services','description'=>'Session duration, persistent login and failed login protection.','icon'=>'sign-in-alt','config'=>'login'],
        'register'=>['title'=>'Account Registration','group'=>'Account services','description'=>'Registration, email verification and welcome messages.','icon'=>'user-plus','config'=>'register'],
        'forgotpassword'=>['title'=>'Password Recovery','group'=>'Account services','description'=>'Control access to account password recovery.','icon'=>'key','config'=>'forgotpassword'],
        'myaccount'=>['title'=>'My Account','group'=>'Account services','description'=>'Manage availability of the account dashboard.','icon'=>'user','config'=>'usercp.myaccount'],
        'myemail'=>['title'=>'Change Email','group'=>'Account services','description'=>'Email changes and verification requirements.','icon'=>'envelope','config'=>'usercp.myemail'],
        'mypassword'=>['title'=>'Change Password','group'=>'Account services','description'=>'Password changes and email confirmation.','icon'=>'lock','config'=>'usercp.mypassword'],
        'contact'=>['title'=>'Contact Form','group'=>'Account services','description'=>'Contact form availability, recipients and email subject.','icon'=>'comment','config'=>'contact'],
        'downloads'=>['title'=>'Downloads','group'=>'Website','description'=>'Publish game clients, patches and tools for your players.','icon'=>'download','config'=>'downloads'],
        'publiccontent'=>['title'=>'Public content','group'=>'Website','description'=>'Arrange homepage systems and edit news limits, footer links and server information.','icon'=>'th-large','config'=>'webengine','dedicated'=>true],
        'profiles'=>['title'=>'Public profiles','group'=>'Website','description'=>'Choose the character information players can see.','icon'=>'address-card','config'=>'profiles'],
        'rankings'=>['title'=>'Rankings','group'=>'Website','description'=>'Set up the rankings page and its default view.','icon'=>'trophy','config'=>'newrankings'],
        'halloffame'=>['title'=>'Hall of Fame','group'=>'Website','description'=>'Enable the competitive champions module and control its visibility in rankings.','icon'=>'crown','config'=>'halloffame','json'=>true,'defaults'=>['active'=>true,'show_in_rankings'=>true]],
        'hallofhonor'=>['title'=>'Hall of Honor','group'=>'Website','description'=>'Enable the verified supporters module and control its visibility in rankings.','icon'=>'medal','config'=>'hallofhonor','json'=>true,'defaults'=>['active'=>true,'show_in_rankings'=>true]],
        'castlesiege'=>['title'=>'Castle Siege','group'=>'Game services','description'=>'Manage the battle schedule, verified winners, guild applications and distinct member/master rewards.','icon'=>'chess-rook','config'=>'castlesiege','json'=>true],
        'guilds'=>['title'=>'Guilds','group'=>'Game services','description'=>'Control website guild creation, recruitment, invitations and visibility in rankings.','icon'=>'flag','config'=>'guilds','dedicated'=>true],
        'marketchar'=>['title'=>'Character market','group'=>'Game services','description'=>'Set the marketplace currency, sale requirements and commission.','icon'=>'shopping-bag','config'=>'marketchar','dedicated'=>true,'xml'=>true],
        'events'=>['title'=>'Events','group'=>'Game services','description'=>'Schedule daily events, invasions and bosses for your server.','icon'=>'calendar-alt','config'=>'events','dedicated'=>true],
        'voteshop'=>['title'=>'Community Rewards','group'=>'Community','description'=>'Configure voting sites, community currency and redeemable rewards.','icon'=>'gift','config'=>'voteshop','dedicated'=>true],
        'giftcodes'=>['title'=>'Gift Codes','group'=>'Community','description'=>'Create redeemable codes with configured currencies, Zen and VIP rewards.','icon'=>'gift','config'=>'giftcode','dedicated'=>true],
        'lottery'=>['title'=>'Lottery','group'=>'Community','description'=>'Manage lottery draws, eligibility, prizes, winners and reward claims.','icon'=>'ticket-alt','config'=>'lottery','dedicated'=>true],
        'socialshares'=>['title'=>'Social Sharing','group'=>'Community','description'=>'Prepare campaign posts and set sharing rewards.','icon'=>'share-alt','config'=>'socialshares','dedicated'=>true],
        'discordlink'=>['title'=>'Discord linking','group'=>'Community','description'=>'Connect your Discord application and reward linked accounts.','icon'=>'comments','config'=>'discordlink','dedicated'=>true],
        'vipshop'=>['title'=>'VIP Store','group'=>'Commerce','description'=>'Manage VIP products, payment providers and purchases.','icon'=>'gem','config'=>'vipshop','dedicated'=>true],
        'commerceconfig'=>['title'=>'Commerce Configuration','group'=>'OmniDragon Family','description'=>'Configuration profiles, the item catalogue and media, packages, currencies, transactions, the delivery queue and the community features.','icon'=>'sliders-h','config'=>'commerce-core','dedicated'=>true,'controller'=>'backend_commerce','member'=>'commerceconfig'],
        'webshop'=>['title'=>'Webshop','group'=>'OmniDragon Family','description'=>'The player storefront: products, orders, delivery and refunds.','icon'=>'store','config'=>'commerce-core','dedicated'=>true,'controller'=>'backend_commerce','member'=>'webshop'],
        'playermarket'=>['title'=>'Player Item Market','group'=>'OmniDragon Family','description'=>'Player listings, escrow, sale prices and withdrawals.','icon'=>'exchange-alt','config'=>'commerce-core','dedicated'=>true,'controller'=>'backend_commerce','member'=>'playermarket'],
        'workshop'=>['title'=>'Workshop','group'=>'OmniDragon Family','description'=>'Crafting and upgrade recipes, materials and the forge preview.','icon'=>'hammer','config'=>'commerce-core','dedicated'=>true,'controller'=>'backend_commerce','member'=>'workshop'],
        'battlepass'=>['title'=>'BattlePass','group'=>'OmniDragon Family','description'=>'Altar of Ascension: seasonal 40-tier rewards, character EXP/Reset/Grand Reset sacrifices, Elite Pass unlock rules and 2D warehouse delivery.','icon'=>'fire','config'=>'commerce-core','dedicated'=>true,'controller'=>'backend_commerce','member'=>'battlepass'],
    ];
}

/** The family members that are served by the shared commerce controller. */
function adminmodules_commerce_members(): array
{
    return ['commerceconfig','webshop','playermarket','workshop','battlepass'];
}

/** The controller a family member owns. A member may share another member's controller. */
function adminmodules_controller_path(string $id,array $item): string
{
    $controller=(string)($item['controller']??$id);
    if(!preg_match('/\A[a-z][a-z0-9_-]*\z/D',$controller))throw new DomainException('Invalid module controller.');
    return __PATH_ADMINCP_MODULES__.(!empty($item['dedicated'])?'':'mconfig/').$controller.'.php';
}

function adminmodules_available(): array
{
    $available=[];
    foreach(adminmodules_catalog() as $id=>$item){
        $path=adminmodules_controller_path($id,$item);
        if(is_file($path)&&(!function_exists('admincp_allowed')||admincp_allowed($id)))$available[$id]=$item;
    }
    // Installed extensions keep their own controllers and remain accessible.
    $excluded=array_merge(admincfg_account_services(),['addstats','buyzen','clearpk','clearskilltree','reset','resetstats','unstick','vote','news','newrankings','email']);
    foreach(glob(__PATH_ADMINCP_MODULES__.'mconfig/*.php')?:[] as $path){
        $id=basename($path,'.php');
        if(isset($available[$id])||in_array($id,$excluded,true)||!preg_match('/\A[A-Za-z0-9_-]+\z/D',$id))continue;
        if(function_exists('admincp_allowed')&&!admincp_allowed($id))continue;
        $available[$id]=['title'=>ucwords(str_replace(['_','-'],' ',$id)),'group'=>'Extensions','description'=>'Configure this installed website module.','icon'=>'puzzle-piece','config'=>$id];
    }
    return $available;
}

function adminmodules_status(array $item): string
{
    try{
        $member = $item['member'] ?? '';
        if ($member === 'webshop') {
            $wsSettings = \WebEngine\Backend\Commerce\Config\WebshopSettings::read();
            return in_array($wsSettings['active'] ?? '1', ['1', 1, true, 'true'], true) ? 'Enabled' : 'Disabled';
        }
        if ($member === 'playermarket') {
            $pmSettings = backend()->config()->xml('usercp.itemmarket');
            return in_array($pmSettings['active'] ?? '1', ['1', 1, true, 'true'], true) ? 'Enabled' : 'Disabled';
        }
        if ($member === 'workshop') {
            $wsSettings = backend()->config()->xml('usercp.workshop');
            return in_array($wsSettings['active'] ?? '1', ['1', 1, true, 'true'], true) ? 'Enabled' : 'Disabled';
        }
        if ($member === 'battlepass') {
            $bpSettings = \WebEngine\Backend\Commerce\Config\BattlePassSettings::read();
            return !empty($bpSettings['is_active']) ? 'Enabled' : 'Disabled';
        }
        if(in_array($member,adminmodules_commerce_members(),true)||in_array($item['config']??'',['commerce-core'],true)||($item['group']??'')==='OmniDragon Family'){
            return 'Enabled';
        }
        $settings=(!empty($item['dedicated'])&&empty($item['xml']))||!empty($item['json'])?backend()->config()->json($item['config'],$item['defaults']??null):backend()->config()->xml($item['config']);
        if($item['config']==='guilds')return !empty($settings['creation_enabled'])||!empty($settings['recruitment_enabled'])?'Enabled':'Disabled';
        if(is_array($settings)&&array_key_exists('active',$settings))return in_array($settings['active'],[true,1,'1'],true)?'Enabled':'Disabled';
        return 'Available';
    }catch(Throwable $error){return 'Setup required';}
}

function adminmodules_badge(string $status): string
{
    $state=$status==='Enabled'?'enabled':($status==='Disabled'?'disabled':'available');
    return '<span class="module-status is-'.$state.'"><span aria-hidden="true"></span>'.admincfg_escape($status).'</span>';
}

function adminmodules_url(string $id): string
{
    if(in_array($id,adminmodules_commerce_members(),true))return admincp_base('backend_commerce&member='.rawurlencode($id));
    if($id==='commerce_core')return admincp_base('backend_commerce');
    return admincp_base('modules_manager&config='.rawurlencode($id));
}

function adminmodules_render(string $id,?array $available=null): void
{
    if(!defined('access')||access!=='admincp')return;
    $available=$available??adminmodules_available();
    if($id==='vipshop'||!isset($available[$id]))throw new DomainException('Choose an available module.');
    if(function_exists('admincp_allowed')&&!admincp_allowed($id))throw new DomainException('Access denied.');
    $item=$available[$id];$markup='';
    $previous=$GLOBALS['admin_module_workspace_rendering']??false;
    $GLOBALS['admin_module_workspace_rendering']=true;
    try{
        $markup=(static function(string $controllerPath): string{
            ob_start();
            try{include $controllerPath;return ob_get_clean();}
            catch(Throwable $error){ob_end_clean();throw $error;}
        })(adminmodules_controller_path($id,$item));
    }
    finally{$GLOBALS['admin_module_workspace_rendering']=$previous;}
    // Read status after the controller, so successful saves are reflected immediately.
    backend()->config()->forget($item['config']);
    $status=adminmodules_status($item);
    echo '<div class="admin-module-workspace" data-module-workspace="'.admincfg_escape($id).'">';
    echo '<header class="module-workspace-heading"><div class="module-workspace-title"><span class="module-workspace-symbol"><i class="fas fa-'.admincfg_escape($item['icon']).'" aria-hidden="true"></i></span><div><a class="module-workspace-breadcrumb" href="'.admincfg_escape(admincp_base('modules_manager')).'">OmniDragon Family <i class="fas fa-angle-right" aria-hidden="true"></i> '.admincfg_escape($item['group']).'</a><h1>'.admincfg_escape($item['title']).'</h1><p>'.admincfg_escape($item['description']).'</p></div></div>'.adminmodules_badge($status).'</header>';
    if(in_array($id,admincfg_account_services(),true)&&(!function_exists('admincp_allowed')||admincp_allowed('emaildelivery')))
        echo '<p class="alert alert-info">Sender and SMTP settings remain in <a href="'.admincfg_escape(admincp_base('emaildelivery')).'">Backend / Email Delivery</a>. Each service saves its own settings.</p>';
    echo '<div class="module-workspace-layout"><aside class="module-workspace-sidebar"><a class="module-workspace-overview" href="'.admincfg_escape(admincp_base('modules_manager')).'"><i class="fas fa-th-large" aria-hidden="true"></i> All family members</a><label class="module-navigation-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" data-module-navigation-search placeholder="Find a family member" aria-label="Find a family member"></label><nav aria-label="Module configuration" data-module-navigation>';
    $lastGroup='';
    foreach($available as $key=>$link){
        if($lastGroup!==$link['group']){if($lastGroup!=='')echo '</div>';echo '<div class="module-navigation-group"><span>'.admincfg_escape($link['group']).'</span>';$lastGroup=$link['group'];}
        echo '<a href="'.admincfg_escape(adminmodules_url($key)).'"'.($key===$id?' aria-current="page"':'').' data-module-link><i class="fas fa-'.admincfg_escape($link['icon']).'" aria-hidden="true"></i><span>'.admincfg_escape($link['title']).'</span>'.($key===$id?'<i class="fas fa-angle-right" aria-hidden="true"></i>':'').'</a>';
    }
    if($lastGroup!=='')echo '</div>';
    echo '</nav><p class="module-navigation-empty" data-module-navigation-empty hidden>No family members match your search.</p><nav class="module-workspace-contents" aria-label="Sections on this page" data-module-contents hidden><span>On this page</span></nav><div class="module-workspace-sidebar-note"><i class="fas fa-info-circle" aria-hidden="true"></i><p>Each family member retains its guarded settings workflow.</p></div></aside>';
    echo '<main class="module-workspace-main"><section class="module-workspace-editor"><header><div><span class="module-workspace-eyebrow">CONFIGURATION</span><h2>'.admincfg_escape($item['title']).' settings</h2></div><span class="module-workspace-save-state" data-module-save-state aria-live="polite">Saved settings</span></header><div class="module-workspace-toolbar"><label><i class="fas fa-search" aria-hidden="true"></i><input id="admin-config-filter" type="search" placeholder="Find a setting" aria-label="Find a setting" autocomplete="off"></label><button type="button" class="admin-help-toggle" id="admin-help-toggle" aria-pressed="false">Show help</button></div><div class="module-workspace-content" data-module-content>'.$markup.'</div></section></main></div></div>';
}

function adminmodules_directory(array $available): void
{
    echo '<p class="alert alert-info">OmniDragon Family replaces the module model incrementally. This configuration directory includes legacy feature editors; visibility here does not certify SDK integration or registered family-member status.</p>';
    $statuses=[];$enabled=0;$groups=[];
    foreach($available as $id=>$item){$statuses[$id]=adminmodules_status($item);if($statuses[$id]==='Enabled')++$enabled;$groups[$item['group']]=true;}
    echo '<div class="admin-module-directory" data-module-directory><header class="module-directory-heading"><div><span class="module-workspace-eyebrow">OMNIDRAGON CONTROL CENTER / FAMILY</span><h1>OmniDragon Family</h1><p>Shape your website and player services from one place.</p></div><div class="module-directory-summary"><span><strong>'.count($available).'</strong> configurable members</span><span><i aria-hidden="true"></i><strong>'.$enabled.'</strong> enabled</span></div></header>';
    echo '<section class="module-directory-toolbar" aria-label="Browse modules"><div class="module-directory-filters"><button type="button" data-module-group="all" aria-pressed="true">All family members</button>';
    foreach($groups as $group=>$unused)echo '<button type="button" data-module-group="'.admincfg_escape($group).'" aria-pressed="false">'.admincfg_escape($group).'</button>';
    echo '</div><label class="module-directory-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" data-module-search placeholder="Search family members…" aria-label="Search family members"></label></section><div class="module-directory-grid">';
    foreach($available as $id=>$item){
        echo '<a class="module-directory-card" data-module-card data-group="'.admincfg_escape($item['group']).'" href="'.admincfg_escape(adminmodules_url($id)).'"><div class="module-directory-card-top"><span class="module-directory-icon"><i class="fas fa-'.admincfg_escape($item['icon']).'" aria-hidden="true"></i></span>'.adminmodules_badge($statuses[$id]).'</div><span class="module-directory-category">'.admincfg_escape($item['group']).'</span><h2>'.admincfg_escape($item['title']).'</h2><p>'.admincfg_escape($item['description']).'</p><span class="module-directory-open">Configure member <i class="fas fa-arrow-right" aria-hidden="true"></i></span></a>';
    }
    echo '</div><p class="module-directory-empty" data-module-empty hidden>No family members match your search. Try another name or category.</p><footer class="module-directory-related"><span>More player services</span>';
    foreach(['character'=>['user','Character Services']] as $module=>$link){
        if(function_exists('admincp_allowed')&&!admincp_allowed($module))continue;
        echo '<a href="'.admincfg_escape(admincp_base($module)).'"><i class="fas fa-'.$link[0].'" aria-hidden="true"></i> '.$link[1].' <i class="fas fa-arrow-right" aria-hidden="true"></i></a>';
    }
    echo '</footer></div>';
}
