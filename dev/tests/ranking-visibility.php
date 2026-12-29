<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Actual ranking methods and prepared renderer over constructor-free synthetic definitions/data. */
$root=dirname(__DIR__,2);require $root.'/includes/classes/class.newrankings.php';
use WebEngine\Backend\Rankings\Visibility;
use WebEngine\Backend\Rankings\Renderer;
define('__BASE_URL__','https://fixture.invalid/');
// No cache is read/written. Populated ranking rendering checks existence only at an owned nonexistent path.
define('__PATH_CACHE__',sys_get_temp_dir().'/ranking-visibility-'.bin2hex(random_bytes(12)).'/');
$_SESSION=['language_display'=>'en'];$checks=0;$visibilitySettings=[];$configReads=[];$honorReads=0;$renderingOnly=false;
function visibilityCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function visibilityOutput(callable $work):string{ob_start();try{$work();return (string)ob_get_contents();}finally{ob_end_clean();}}
function check_value($value){return $value!==null&&$value!==''&&$value!==false;}
function loadConfig($module)
{if($GLOBALS['renderingOnly'])throw new RuntimeException('Prepared renderer attempted a configuration read.');$GLOBALS['configReads'][]=$module;return $GLOBALS['visibilitySettings'][$module]??[];}
function loadCache($file){return [];}
function config($name,$return=false){return ['SQL_DB_NAME'=>'FixtureGame','SQL_USE_2_DB'=>false,'player_profiles'=>true,'guild_profiles'=>true][$name]??null;}
function message($level,$text){echo '<p class="fixture-'.$level.'">'.htmlspecialchars((string)$text,ENT_QUOTES,'UTF-8').'</p>';}
function getPlayerClass($class=0){return 'Wizard';}
function getPlayerClassAvatar($class=0,$html=true,$tooltip=true,$css=null){return '<img class="'.htmlspecialchars((string)$css).'" alt="Synthetic avatar">';}
function playerProfile($name){return '<a href="'.__BASE_URL__.'profile/player/'.rawurlencode((string)$name).'/">'.htmlspecialchars((string)$name).'</a>';}
function guildProfile($name){return '<a href="'.__BASE_URL__.'profile/guild/'.rawurlencode((string)$name).'/">'.htmlspecialchars((string)$name).'</a>';}
function returnGuildLogo($mark='',$size=40){return '<span class="fixture-mark">'.$size.'</span>';}
function renderRankingsRowClass($position){return 'fixture-row';}
class Connection{public static function Database($name){throw new RuntimeException('Ranking constructor must never open a database.');}}
function backend(){return new class{
    public function services(){return $this;}
    public function get($id){if($id!=='rankings.honor')throw new RuntimeException('Unexpected service.');++$GLOBALS['honorReads'];return new class{
        public function entries(){return [['position'=>1,'characters'=>[['name'=>'HonorHero','class'=>0]],'account'=>'PRIVATE-ACCOUNT']];}
        public function pageSize(){return 10;}
    };}
    public function logger(){throw new RuntimeException('Unexpected honor error reporting.');}
};}
final class VisibilityDatabase
{
    public array $queries=[];
    public function query_fetch($sql,$params=[])
    {
        $this->queries[]=[$sql,$params];
        if(strpos($sql,'SELECT C.')===0)return [['Name'=>'Champion','Class'=>0,'G_Name'=>'','G_Mark'=>'']];
        if(strpos($sql,'SELECT TOP 200 ')===0)return [['Number'=>10,'G_Name'=>'MainGuild','G_Master'=>'Master','G_Score'=>100,'G_Mark'=>'','Admission'=>'open','Members'=>1]];
        throw new RuntimeException('Unexpected synthetic ranking read.');
    }
    public function query($sql,$params=[]){throw new RuntimeException('DDL or writes are forbidden.');}
}
final class VisibilityRankings extends NewRankings
{
    public array $definitions,$rows,$snapshotReads=[],$definitionReads=[];
    public int $loads=0;
    public VisibilityDatabase $database;
    public function __construct(array $settings=[])
    {
        $GLOBALS['visibilitySettings']=$settings;$GLOBALS['configReads']=[];$GLOBALS['honorReads']=0;
        $players=[['col'=>'Name','label'=>'Character','type'=>'character_name'],['col'=>'Score','label'=>'Score','type'=>'number']];
        $guilds=[['col'=>'G_Name','label'=>'Guild','type'=>'guild_name'],['col'=>'G_Score','label'=>'Score','type'=>'number']];
        $this->definitions=[
            ['slug'=>'levels','title'=>'Levels','display_template'=>'simple_list','columns_definition'=>json_encode($players)],
            ['slug'=>'guilds','title'=>'Main Guild Center','display_template'=>'guild_list','columns_definition'=>json_encode($guilds)],
            ['slug'=>'guild-event','title'=>'Guild Event','display_template'=>'guild_event','columns_definition'=>json_encode($guilds)],
        ];
        $this->rows=['levels'=>[['Name'=>'Champion','Class'=>0,'Score'=>400,'AccountID'=>'PRIVATE-ACCOUNT']],
            'guilds'=>[['G_Name'=>'MainGuild','G_Score'=>100]],'guild-event'=>[['G_Name'=>'EventGuild','G_Score'=>50]]];
        $this->database=new VisibilityDatabase();$property=(new ReflectionClass(NewRankings::class))->getProperty('_mu');$property->setAccessible(true);$property->setValue($this,$this->database);
    }
    public function loadAll(){++$this->loads;return $this->definitions;}
    public function getBySlug($slug){$this->definitionReads[]=$slug;foreach($this->definitions as $row)if($row['slug']===$slug)return $row;return null;}
    public function getOrFetch($slug){$this->snapshotReads[]=$slug;return $this->rows[$slug]??[];}
}

$defaults=new Visibility();
visibilityCheck($defaults->hallEnabled('halloffame')&&$defaults->hallShown('halloffame')&&$defaults->hallEnabled('hallofhonor')&&$defaults->hallShown('hallofhonor')&&$defaults->guildsShown(),'Missing flags preserve default module availability and navigation');
foreach([true,1,'1',false,0,'0',null,'true','false',[],1.0] as $index=>$value){
    $expected=in_array($value,[true,1,'1'],true);$visibility=new Visibility(['active'=>$value],['show_in_rankings'=>$value],['show_in_rankings'=>$value]);
    visibilityCheck($visibility->hallEnabled('halloffame')===$expected&&$visibility->hallShown('halloffame')===$expected,'Fame active flag is strict for case '.$index);
    visibilityCheck($visibility->hallEnabled('hallofhonor')&&$visibility->hallShown('hallofhonor')===$expected&&$visibility->guildsShown()===$expected,'Navigation switches are strict and independent for case '.$index);
}
try{$defaults->hallEnabled('unknown');throw new RuntimeException('Unknown hall accepted.');}catch(InvalidArgumentException $error){visibilityCheck(true,'Unknown hall cannot select another module setting');}
$rankings=new VisibilityRankings();$menu=visibilityOutput(static function()use($rankings){$rankings->renderMenu();});
foreach(['guilds','guild-event','levels','hall-of-fame','hall-of-honor'] as $slug)visibilityCheck(strpos($menu,'rankings/'.$slug.'/')!==false,'Default menu keeps '.$slug);
visibilityCheck($rankings->snapshotReads===[]&&$rankings->database->queries===[],'Navigation does not read player, guild or honor data');

foreach(['halloffame'=>'hall-of-fame','hallofhonor'=>'hall-of-honor'] as $module=>$slug){
    foreach([['active'=>false],['active'=>false,'show_in_rankings'=>true],['active'=>true,'show_in_rankings'=>false]] as $index=>$settings){
        $rankings=new VisibilityRankings([$module=>$settings]);$menu=visibilityOutput(static function()use($rankings){$rankings->renderMenu();});
        visibilityCheck(strpos($menu,'rankings/'.$slug.'/')===false&&!$rankings->rankingVisible($slug),'Hall navigation hidden for '.$module.' state '.$index);
        $other=$module==='halloffame'?'hall-of-honor':'hall-of-fame';
        visibilityCheck(strpos($menu,'rankings/'.$other.'/')!==false,'Hall switches do not hide '.$other);
        $rankings->snapshotReads=[];$rankings->loads=0;$rankings->database->queries=[];$GLOBALS['honorReads']=0;
        $html=visibilityOutput(static function()use($rankings,$module){if($module==='halloffame')$rankings->renderHallOfFame();else$rankings->renderHallOfHonor();});
        if($settings['active']===false){
            visibilityCheck(strpos($html,'disabled')!==false&&$rankings->loads===0&&$rankings->snapshotReads===[]&&$rankings->database->queries===[]&&$GLOBALS['honorReads']===0,'Disabled '.$module.' rejects before snapshot, player or purchase reads');
        }else{
            visibilityCheck(strpos($html,$module==='halloffame'?'nr-fame':'nr-honor-grid')!==false&&($module==='halloffame'?$rankings->snapshotReads===['levels']:$GLOBALS['honorReads']===1),'Hidden enabled '.$module.' remains directly accessible');
            visibilityCheck(strpos($html,'PRIVATE-ACCOUNT')===false,'Hall presentation omits account identity for '.$module);
        }
    }
}
$rankings=new VisibilityRankings(['guilds'=>['show_in_rankings'=>false]]);
$menu=visibilityOutput(static function()use($rankings){$rankings->renderMenu('guild-event');});
$list=visibilityOutput(static function()use($rankings){$rankings->renderList();});
visibilityCheck(strpos($menu,'rankings/guilds/')===false&&strpos($list,'rankings/guilds/')===false,'Guild visibility removes the main center from menu and listing');
visibilityCheck(strpos($menu,'rankings/guild-event/')!==false&&strpos($list,'rankings/guild-event/')!==false,'Standalone guild event remains discoverable');
visibilityCheck(!$rankings->rankingVisible('guilds')&&$rankings->rankingVisible('guild-event')&&$rankings->rankingVisible('levels'),'Main guild gate does not disable guild event or player rankings');
$denied=visibilityOutput(static function()use($rankings){$rankings->renderRanking('guilds');});
visibilityCheck(strpos($denied,'Ranking not found.')!==false&&$rankings->snapshotReads===[]&&$rankings->database->queries===[],'Direct hidden guild ranking denies before guild directory and snapshot data');
$denied=visibilityOutput(static function()use($rankings){$rankings->renderGuildCenter($rankings->definitions[1]);});
visibilityCheck(strpos($denied,'Ranking not found.')!==false&&$rankings->snapshotReads===[]&&$rankings->database->queries===[],'Direct guild center method also enforces early denial');
$event=visibilityOutput(static function()use($rankings){$rankings->renderRanking('guild-event');});
visibilityCheck(strpos($event,'EventGuild')!==false&&$rankings->snapshotReads===['guild-event']&&$rankings->database->queries===[],'Standalone guild event renders through actual prepared ranking without guild directory');
$rankings=new VisibilityRankings(['guilds'=>['active'=>false]]);
visibilityCheck($rankings->rankingVisible('guilds'),'Guild gameplay module active switch does not replace its separate rankings preference');

foreach([[],['halloffame'=>['active'=>false]],['halloffame'=>['active'=>true,'show_in_rankings'=>false]],['guilds'=>['show_in_rankings'=>false]],['halloffame'=>['active'=>false],'guilds'=>['show_in_rankings'=>false]]] as $settings){
    $rankings=new VisibilityRankings($settings);$leaders=$rankings->tickerLeaders();$slugs=array_column($leaders,'slug');
    $fame=!isset($settings['halloffame']);$guild=!isset($settings['guilds']);
    visibilityCheck(in_array('hall-of-fame',$slugs,true)===$fame&&in_array('guilds',$slugs,true)===$guild&&in_array('guild-event',$slugs,true)&&in_array('levels',$slugs,true),'Ticker applies independent visibility before featured entries');
    visibilityCheck(in_array('guilds',$rankings->snapshotReads,true)===$guild,'Ticker skips a hidden main guild snapshot entirely');
    visibilityCheck(strpos(json_encode($leaders),'PRIVATE-ACCOUNT')===false,'Ticker projections never disclose synthetic account identity');
}

$renderer=new Renderer(['players'=>'Players','guilds'=>'Guilds','hall'=>'Hall of Fame'],'https://fixture.invalid/');
$prepared=['definitions'=>[],'guild_slug'=>'','current_slug'=>''];$GLOBALS['renderingOnly']=true;
$legacy=visibilityOutput(static function()use($renderer,$prepared){$renderer->menu($prepared);});
visibilityCheck(strpos($legacy,'rankings/hall-of-fame/')!==false&&strpos($legacy,'rankings/hall-of-honor/')!==false,'Prepared renderer preserves defaults when new flags are absent');
foreach([[false,true],[true,false],[false,false]] as $flags){
    $view=$prepared+['fame_visible'=>$flags[0],'honor_visible'=>$flags[1]];
    $html=visibilityOutput(static function()use($renderer,$view){$renderer->menu($view);});
    visibilityCheck((strpos($html,'rankings/hall-of-fame/')!==false)===$flags[0]&&(strpos($html,'rankings/hall-of-honor/')!==false)===$flags[1],'Prepared renderer consumes explicit independent flags without config reads');
}
$GLOBALS['renderingOnly']=false;
echo 'PASS: '.$checks." ranking visibility checks; constructor-free synthetic rankings and honor data only.\n";
