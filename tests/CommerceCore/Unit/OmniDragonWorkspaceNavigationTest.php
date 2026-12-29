<?php
declare(strict_types=1);

use WebEngine\Backend\ControlCenter\WorkspaceCatalog;
use WebEngine\Backend\Security\AdminPolicy;

return static function(callable $check,callable $throws): void {
    $root=sys_get_temp_dir().'/od-navigation-'.bin2hex(random_bytes(6));
    mkdir($root.'/mconfig',0700,true);
    $admins=['owner'=>100,'admin'=>50,'moderator'=>1];
    $realRoot=dirname(__DIR__,3);
    // Synthetic installed-file roster only. No controller/bootstrap is executed.
    foreach(glob($realRoot.'/admincp/modules/*.php') as $file)file_put_contents($root.'/'.basename($file),'<?php throw new LogicException("Do not execute navigation fixtures.");');
    foreach(glob($realRoot.'/admincp/modules/mconfig/*.php') as $file)file_put_contents($root.'/mconfig/'.basename($file),'<?php throw new LogicException("Do not execute configuration fixtures.");');
    $catalog=new WorkspaceCatalog($root);
    try {
        $owner=$catalog->navigation($admins,'owner');
        $check(array_column($owner,'id')===['overview','players','website','game','community','commerce','support','system'],'Eight ordered task workspaces reuse the existing catalog.');
        $ids=[];
        foreach(['owner','admin','moderator'] as $user) {
            foreach($catalog->navigation($admins,$user) as $workspace)foreach($workspace['pages'] as $page) {
                $check(AdminPolicy::allows($admins,$user,$page['module'],'GET'),'Every visible page retains module read policy for '.$user.': '.$page['id']);
                $check($catalog->active($admins,$user,$page['module'],$page['query'])['page']['id']===$page['id'],'Every permitted catalog URL resolves its exact canonical page: '.$user.' / '.$page['id']);
                $check($page['module']==='control_center'||is_file($root.'/'.$page['module'].'.php'),'Every visible legacy page is installed.');
                if(isset($page['query']['config']))$check(AdminPolicy::allows($admins,$user,$page['query']['config'],'GET'),'Directory access cannot grant the editor permission.');
            }
        }
        foreach($owner as $workspace)foreach($workspace['pages'] as $page){$check(!isset($ids[$page['id']]),'Canonical page IDs are unique.');$ids[$page['id']]=$page;}
        $check($ids['system.api']['query']===['tab'=>'api'] && $ids['system.api']['module']==='backend','Existing API tab destination is preserved exactly.');
        $check($ids['commerce.operations']['module']==='backend_commerce','Commerce navigation uses its existing canonical adapter.');
        $check($ids['community.codes']['module']==='giftcodes' && $ids['system.modules']['module']==='modules_manager','Feature editors belong to task workspaces; Family directory belongs to System.');
        $check($ids['website.profiles']['query']===['config'=>'profiles'] && $ids['website.profiles']['module']==='modules_manager','Public profile settings retain legacy editor query, not player record editing.');
        $check($ids['overview.operations']['module']==='home','Operational overview remains linked without fabricated metrics.');
        $check($ids['players.policies']['module']==='modules_manager'&&$ids['players.policies']['query']===['config'=>'login'],'Account policies use the shared canonical settings workspace.');
        $check($catalog->active($admins,'owner','accountservices',['config'=>'contact'])['page']['id']==='support.contact','Contact alias resolves the same task owner as its canonical settings URL.');
        foreach(['login','register','forgotpassword','myaccount','myemail','mypassword'] as $config){
            foreach(['modules_manager','accountservices'] as $route){
                $check($catalog->active($admins,'owner',$route,['config'=>$config])['page']['id']==='players.policies','Account policy selection resolves canonical ownership: '.$route.' / '.$config);
                $check($catalog->active($admins,'admin',$route,['config'=>$config])===null,'Account policy selection never grants owner access: '.$route.' / '.$config);
            }
        }
        $moderatorIds=[];foreach($catalog->navigation($admins,'moderator') as $workspace)foreach($workspace['pages'] as $page)$moderatorIds[]=$page['id'];
        $check(!in_array('system.api',$moderatorIds,true)&&!in_array('system.modules',$moderatorIds,true),'Owner-only platform editors are not granted to moderators.');
        $check(in_array('website.news',$moderatorIds,true)&&in_array('support.tickets',$moderatorIds,true),'Existing moderator publishing/support reads remain visible.');
        $adminIds=[];foreach($catalog->navigation($admins,'admin') as $workspace)foreach($workspace['pages'] as $page)$adminIds[]=$page['id'];
        $check(!in_array('system.modules',$adminIds,true),'Bare Family directory is not advertised to roles rejected by its controller.');
        $check($catalog->navigation($admins,'anonymous')===[],'Unrecognized staff identities see no navigation.');
        foreach(['searchaccount','accountsfromip','searchcharacter','accountinfo','editcharacter','creditsmanager'] as $alias) {
            $query=['account'=>'fixture-player','id'=>'17','name'=>'fixture-character','q'=>'private-search'];$before=$query;
            $active=$catalog->active($admins,'owner',$alias,$query);
            $check($active===null,'Removed WebEngine route has no catalog owner: '.$alias);
            $check($query===$before,'Removed route metadata never mutates request data.');
        }
        foreach(['addnews','editnews','addnewstranslation','editnewstranslation'] as $alias) {
            $check($catalog->active($admins,'moderator',$alias,['id'=>'17'])['page']['id']==='website.news','Publishing aliases preserve moderator navigation ownership: '.$alias);
        }
        $check($catalog->active($admins,'owner','banaccount')===null,'Removed ban route is not a second entry.');
        $check($catalog->active($admins,'owner','players',['view'=>'bans'])['page']['id']==='players.bans','Restrictions are a Zenda view.');
        $check($catalog->active($admins,'owner','backend')['page']['id']==='system.mappings','Missing SDK tab matches the actual omniversal default.');
        $check($catalog->active($admins,'owner','backend',['tab'=>'api'])['page']['id']==='system.api','Explicit SDK tab selects exactly the API page.');
        $check($catalog->active($admins,'owner','modules_manager',['config'=>'profiles'])['page']['id']==='website.profiles','Selected configuration never falls back to the bare Family directory.');
        $check($catalog->active($admins,'owner','control_center',['workspace'=>'commerce'])['workspace']==='commerce','Native workspace context uses guarded selection.');
        foreach([['backend',['tab'=>'unknown']],['backend',['tab'=>[]]],['modules_manager',['config'=>'unknown']],['modules_manager',['config'=>[]]],['../home',[]],['unknown_plugin',[]]] as [$route,$query]) {
            $check($catalog->active($admins,'owner',$route,$query)===null,'Unreviewed or malformed route selectors do not invent navigation ownership.');
        }
        $check($catalog->active($admins,'moderator','editcharacter')===null,'Canonical page access cannot grant access to a denied detail route.');
        $check($catalog->active($admins,'moderator','backend',['tab'=>'api'])===null,'Hidden platform destination is not exposed by the active resolver.');
        $check($catalog->active($admins,'anonymous','home')===null,'Unknown staff cannot resolve page metadata.');
        foreach([
            ['newssettings',[],'website.news'],
            ['modules_manager',['config'=>'news'],'website.news'],
            ['accountservices',['config'=>'news'],'website.news'],
            ['modules_manager',['config'=>'email'],'system.email'],
            ['accountservices',['config'=>'email'],'system.email'],
            ['modules_manager',['config'=>'vipshop'],'commerce.vip-store'],
            ['accountservices',['config'=>'vipshop'],'commerce.vip-store'],
            ['modules_manager',['config'=>'commerce_core','tab'=>'recipes'],'commerce.operations'],
            ['commerce_core',['tab'=>'recipes','version'=>'7'],'commerce.operations'],
            ['newrankings_manager',['action'=>'edit','id'=>'17'],'website.rankings'],
        ] as [$route,$query,$page]) {
            $before=$query;
            $check($catalog->active($admins,'owner',$route,$query)['page']['id']===$page,'Reviewed wrapper maps to its real workflow: '.$route.' / '.$page);
            $check($query===$before,'Wrapper inspection preserves selector and detail parameters.');
            if($page!=='website.rankings')$check($catalog->active($admins,'admin',$route,$query)===null,'Owner-only wrapper does not expose its permitted parent to administrators.');
        }
        $check($catalog->active($admins,'admin','newrankings_manager')['page']['id']==='website.rankings','Ranking manager alias preserves administrator access.');
        foreach(['unknown','newrankings','commerce_core'] as $config) {
            $check($catalog->active($admins,'owner','accountservices',['config'=>$config])===null,'Unreviewed account-service selectors do not inherit generic policy ownership: '.$config);
        }
        foreach(['rankings','newrankings'] as $config)$check($catalog->active($admins,'owner','modules_manager',['config'=>$config])===null,'Rankings configuration is not falsely mapped to the distinct manager.');
        $check($catalog->active($admins,'owner','accountservices',['config'=>[]])===null,'Malformed account selector receives no context.');
        unlink($root.'/mconfig/news.php');
        $check($catalog->active($admins,'owner','modules_manager',['config'=>'news'])===null,'News wrapper checks its required configuration editor file.');
        unlink($root.'/commerce_core.php');
        $check($catalog->active($admins,'owner','modules_manager',['config'=>'commerce_core'])===null,'Commerce wrapper checks its original guarded handler dependency.');
        unlink($root.'/mconfig/email.php');
        $check($catalog->active($admins,'owner','accountservices',['config'=>'email'])===null,'Email wrapper checks its required configuration editor file.');
        unlink($root.'/emaildelivery.php');
        $check($catalog->active($admins,'owner','accountservices',['config'=>'email'])===null,'Email wrapper cannot resolve a missing dedicated handler.');
        unlink($root.'/editnews.php');
        $check($catalog->active($admins,'owner','editnews')===null,'Missing alias handler cannot receive an active context.');
        unlink($root.'/managenews.php');
        $check($catalog->active($admins,'owner','addnews')===null,'Missing canonical destination cannot receive an alias context.');
        $selection=$catalog->selection($owner,['workspace'=>'commerce']);
        $check(array_column($selection['navigation'],'id')===['commerce'] && $selection['workspace_label']==='Commerce','Workspace selection retains only its authorized catalog group.');
        $selection=$catalog->selection($owner,['q'=>' API ']);
        $check($selection['search']==='API' && count($selection['navigation'])===1 && $selection['navigation'][0]['pages'][0]['id']==='system.api','Search trims input and finds the existing API policy destination.');
        $check($catalog->selection($catalog->navigation($admins,'moderator'),['q'=>'API'])['navigation']===[],'Search cannot reveal owner-only destinations.');
        $check($catalog->selection($owner,['q'=>'<script>alert(1)</script>'])['navigation']===[],'HTML-like search is literal text, not executable navigation.');
        foreach([['workspace'=>[]],['q'=>[]],['q'=>str_repeat('x',121)],['q'=>"bad\nquery"],['workspace'=>'../system']] as $invalid) {
            $throws(static function() use ($catalog,$owner,$invalid): void {$catalog->selection($owner,$invalid);},'Invalid directory selection is rejected.',\WebEngine\Backend\Http\Exception::class);
        }
        $throws(static function() use ($catalog,$admins): void {$catalog->selection($catalog->navigation($admins,'moderator'),['workspace'=>'system']);},'Hidden workspace cannot be selected by supplying its ID.',\WebEngine\Backend\Http\Exception::class);
        unlink($root.'/events.php');
        $game=[];foreach($catalog->navigation($admins,'owner') as $workspace)if($workspace['id']==='game')$game=array_column($workspace['pages'],'id');
        $check(!in_array('game.events',$game,true),'Removing an installed destination removes its navigation, not its domain data.');
        unlink($root.'/mconfig/profiles.php');
        $website=[];foreach($catalog->navigation($admins,'owner') as $workspace)if($workspace['id']==='website')$website=array_column($workspace['pages'],'id');
        $check(!in_array('website.profiles',$website,true),'Missing selected configuration editor is not linked.');
        $check(!is_file($root.'/backend.json'),'Navigation inspection never writes configuration or activates profiles.');
    } finally {
        foreach(glob($root.'/mconfig/*') as $file)unlink($file);rmdir($root.'/mconfig');
        foreach(glob($root.'/*') as $file)unlink($file);rmdir($root);
    }
};