<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Actual public controllers over a no-I/O ranking facade; no CMS bootstrap, configuration files or connections. */
$root=dirname(__DIR__,2);require $root.'/includes/backend/src/Rankings/Visibility.php';
use WebEngine\Backend\Rankings\Visibility;
$checks=0;$routeSettings=[];$moduleActive=true;$defaultRanking='';$routeCalls=[];$redirects=[];
function rankingRouteCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function check_value($value){return $value!==null&&$value!==''&&$value!==false;}
function loadModuleConfigs($module){if($module!=='newrankings')throw new RuntimeException('Unexpected module configuration.');}
function mconfig($key){return $key==='active'?$GLOBALS['moduleActive']:($key==='default_ranking'?$GLOBALS['defaultRanking']:null);}
function lang($key){return 'Disabled ranking module.';}
function loadConfig($module){return $GLOBALS['routeSettings'][$module]??[];}
function backend(){return new class{
    public function legacyEnabled($name){return false;}
    public function services(){return $this;}
    public function get($id){if($id!=='rankings.reader')throw new RuntimeException('Unexpected fixture service.');return new NewRankings();}
};}
final class RankingFixtureRedirect extends RuntimeException{}
function redirect($mode,$target){$GLOBALS['redirects'][]=[$mode,$target];throw new RankingFixtureRedirect('Fixture redirect.');}
class NewRankings
{
    private Visibility $visibility;
    public function __construct(){++$GLOBALS['routeCalls']['constructor'];$this->visibility=new Visibility(loadConfig('halloffame'),loadConfig('hallofhonor'),loadConfig('guilds'));}
    public function hallEnabled($module){return $this->visibility->hallEnabled($module);}
    public function rankingVisible($slug,$castle=false)
    {
        if($slug==='hall-of-fame')return $this->visibility->hallShown('halloffame');
        if($slug==='hall-of-honor')return $this->visibility->hallShown('hallofhonor');
        if($slug==='guilds')return $this->visibility->guildsShown();
        if($slug==='castlesiege')return $castle;
        return in_array($slug,['levels','guild-event'],true);
    }
    public function renderMenu($slug,$castle){$GLOBALS['routeCalls']['menu'][]=[$slug,$castle];}
    public function renderList(){++$GLOBALS['routeCalls']['list'];}
    public function renderHallOfFame(){++$GLOBALS['routeCalls']['fame'];}
    public function renderHallOfHonor(){++$GLOBALS['routeCalls']['honor'];}
    public function renderRanking($slug){$GLOBALS['routeCalls']['ranking'][]=$slug;}
}
function rankingRouteRun(string $alias,array $settings,$default='', $subpage='',bool $active=true):?Throwable
{
    $GLOBALS['routeSettings']=$settings;$GLOBALS['moduleActive']=$active;$GLOBALS['defaultRanking']=$default;
    $GLOBALS['routeCalls']=['constructor'=>0,'menu'=>[],'list'=>0,'fame'=>0,'honor'=>0,'ranking'=>[]];$GLOBALS['redirects']=[];
    $_REQUEST=['subpage'=>$subpage];ob_start();
    try{require $GLOBALS['root'].'/modules/'.$alias.'.php';return null;}catch(Throwable $error){return $error;}finally{ob_end_clean();}
}
foreach(['newrankings','rankings'] as $alias){
    foreach([[],null,false,'','deleted','../levels',"levels\0"] as $emptyDefault){
        $error=rankingRouteRun($alias,[],$emptyDefault);
        rankingRouteCheck($error===null&&$redirects===[]&&$routeCalls['list']===1,'Empty, malformed or stale default safely shows Overview through '.$alias);
    }
    foreach([
        ['halloffame',['active'=>false],'hall-of-fame'],['halloffame',['active'=>true,'show_in_rankings'=>false],'hall-of-fame'],
        ['hallofhonor',['active'=>false],'hall-of-honor'],['hallofhonor',['active'=>true,'show_in_rankings'=>false],'hall-of-honor'],
        ['guilds',['show_in_rankings'=>false],'guilds'],['halloffame',['active'=>'invalid'],'hall-of-fame']
    ] as $case){
        [$module,$settings,$target]=$case;$error=rankingRouteRun($alias,[$module=>$settings],$target);
        rankingRouteCheck($error===null&&$redirects===[]&&$routeCalls['list']===1,'Hidden default '.$target.' falls back to list through '.$alias);
    }
    foreach(['hall-of-fame','hall-of-honor','guilds','guild-event','levels'] as $target){
        $settings=$target==='guild-event'?['guilds'=>['show_in_rankings'=>false]]:[];$error=rankingRouteRun($alias,$settings,$target);
        rankingRouteCheck($error instanceof RankingFixtureRedirect&&$redirects===[[1,'rankings/'.$target.'/']]&&$routeCalls['list']===0,'Visible default '.$target.' redirects canonically through '.$alias);
    }
    foreach(['halloffame'=>'hall-of-fame','hallofhonor'=>'hall-of-honor'] as $module=>$slug){
        $error=rankingRouteRun($alias,[$module=>['active'=>false]],'',$slug);
        rankingRouteCheck($error instanceof DomainException&&$routeCalls['fame']===0&&$routeCalls['honor']===0,'Disabled '.$module.' route denies before rendering through '.$alias);
        $error=rankingRouteRun($alias,[$module=>['active'=>true,'show_in_rankings'=>false]],'',$slug);
        rankingRouteCheck($error===null&&$routeCalls[$module==='halloffame'?'fame':'honor']===1,'Hidden enabled '.$module.' direct route remains callable through '.$alias);
    }
    $error=rankingRouteRun($alias,[],'', ['invalid-array']);
    rankingRouteCheck($error===null&&$routeCalls['list']===1&&$routeCalls['ranking']===[],'Malformed route input falls back safely through '.$alias);
    $error=rankingRouteRun($alias,[],'levels','',false);
    rankingRouteCheck($error instanceof Exception&&$routeCalls['constructor']===0,'Disabled rankings module rejects before facade construction through '.$alias);
    $error=rankingRouteRun($alias,[],'castlesiege');
    rankingRouteCheck($error===null&&$redirects===[]&&$routeCalls['list']===1,'Unavailable Castle Siege cannot become the default redirect through '.$alias);
}
echo 'PASS: '.$checks." ranking controller visibility checks; actual aliases with no installed bootstrap or I/O.\n";
