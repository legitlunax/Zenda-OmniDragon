<?php
declare(strict_types=1);
/** Real preset/controller/rendering code with memory-only database and owned caches. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
require $root.'/includes/classes/class.newrankings.php';
use WebEngine\Backend\Game\RankingPresets;
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
$temporary=sys_get_temp_dir().'/webengine-event-presets-'.bin2hex(random_bytes(8));
mkdir($temporary,0700);define('__PATH_CACHE__',$temporary.'/');
$checks=0;$messages=[];$csrfValid=true;
function eventCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function config($key,$return=false){return ['server_files'=>'fixture'][$key]??null;}
function check_value($value){return $value!==null&&$value!==''&&$value!==false;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture">';}
function csrf_validate(){return $GLOBALS['csrfValid'];}
function admincp_allowed($module,$method){return false;}
function admincp_base($module){return __BASE_URL__.'admincp/?module='.$module;}
function message($type,$text){$GLOBALS['messages'][]=[$type,$text];echo '<p>'.htmlspecialchars($text).'</p>';}
function guildProfile($name){return '<a href="'.__BASE_URL__.'profile/guild/req/'.rawurlencode($name).'/">'.htmlspecialchars($name).'</a>';}
function returnGuildLogo($mark,$size=40){return '<img width="'.$size.'" data-mark="'.htmlspecialchars($mark).'">';}
function renderRankingsRowClass($position){return 'ranking-custom-row';}
function backend(){return new class{
    public function services(){return $this;}
    public function get($name){
        if($name==='rankings.reader') return new NewRankings();
        if($name!=='tasks')throw new RuntimeException('Unexpected fixture service.');
        return $this;
    }
    public function taskByFile($file){return null;}
};}
final class EventPresetDatabase {
    public array $definitions=[],$queries=[];
    public int $inserts=0;
    public function query($sql,$params=[]){
        if(strpos($sql,'IF NOT EXISTS')===0)return true; // Constructor DDL is a memory-only no-op.
        if(strpos($sql,'INSERT INTO ZendaWeb_NEWRANKINGS')!==0)throw new RuntimeException('Unexpected fixture mutation.');
        $fields=['title','slug','query_type','query_select','query_from','query_join','query_where','query_orderby','results_limit','cache_ttl','display_template','columns_definition','is_active','sort_order'];
        $definition=array_combine($fields,$params);$definition['id']=++$this->inserts;
        $this->definitions[]=$definition;return true;
    }
    public function query_fetch($sql,$params=[]){
        $this->queries[]=$sql;
        if(strpos($sql,'FROM ZendaWeb_NEWRANKINGS')===false)throw new RuntimeException('Installed/game reads are forbidden in this fixture.');
        if(strpos($sql,'WHERE id=')!==false)return array_values(array_filter($this->definitions,static function($row)use($params){return $row['id']==$params[0];}));
        if(strpos($sql,'WHERE slug=')!==false)return array_values(array_filter($this->definitions,static function($row)use($params){return $row['slug']===$params[0]&&$row['is_active']==1;}));
        return $this->definitions;
    }
}
class Connection{public static function Database($name){return $GLOBALS['eventDb'];}}
$eventDb=new EventPresetDatabase();
function eventAdmin(array $post=[]):string{
    $_GET=['action'=>'add'];$_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
    $GLOBALS['messages']=[];
    ob_start();try{require dirname(__DIR__,2).'/admincp/modules/newrankings_manager.php';}finally{$html=ob_get_clean();}
    return $html;
}
try{
    $expected=['bloodcastle'=>'BloodCastle','devilsquare'=>'DevilSquare','chaoscastle'=>'ChaosCastle','illusiontemple'=>'Illusion Temple','duel'=>'Duel','battleroyale'=>'Battle Royale','pvpchampionship'=>'PvP Championship','gvg'=>'Guild vs Guild','tvt'=>'Team vs Team'];
    $presets=RankingPresets::eventDefinitions();
    eventCheck(array_column($presets,'name')===array_values($expected),'All nine event presets appear in the requested order.');
    $html=eventAdmin();$dom=new DOMDocument();$old=libxml_use_internal_errors(true);$dom->loadHTML($html);libxml_clear_errors();libxml_use_internal_errors($old);$xpath=new DOMXPath($dom);
    eventCheck($eventDb->inserts===0,'Opening the creation form does not create rankings.');
    foreach($expected as $key=>$label){
        $options=$xpath->query('//select[@name="ranking_type"]/option[@value="'.$key.'"]');
        eventCheck($options->length===1&&trim($options->item(0)->textContent)===$label,'The real creation dropdown offers '.$label.'.');
        $preset=$presets[$key];
        $post=['save_ranking'=>'1','edit_id'=>'','ranking_type'=>$key,'title'=>$label,'slug'=>'fixture-'.$key,'results_limit'=>'25','cache_ttl'=>'300','is_active'=>'1','sort_order'=>'10','query_select'=>'UNTRUSTED SQL'];
        eventAdmin($post);$saved=end($eventDb->definitions);
        eventCheck($saved['slug']==='fixture-'.$key&&end($messages)[0]==='success','The real controller saves the selected '.$label.' preset.');
        foreach(['select'=>'query_select','from'=>'query_from','join'=>'query_join','where'=>'query_where','orderby'=>'query_orderby','template'=>'display_template','columns'=>'columns_definition'] as $source=>$target)
            eventCheck($saved[$target]===$preset[$source],$label.' supplies its preconfigured '.$target.'.');
        $columns=json_decode($saved['columns_definition'],true,512,JSON_THROW_ON_ERROR);
        eventCheck(count($columns)>=3&&$saved['query_type']==='table','Each event has identity and numeric score columns.');
        foreach(['query_select'=>500,'query_from'=>200,'query_join'=>500,'query_where'=>500,'query_orderby'=>200] as $field=>$limit)
            eventCheck(strlen($saved[$field])<=$limit,$label.' fits the existing '.$field.' storage.');
    }
    eventCheck(strpos($presets['duel']['orderby'],'WinScore_semanal] DESC,R.[WinScore] DESC,R.[LoseScore] ASC')!==false,'Duel uses weekly wins, wins and fewer losses.');
    eventCheck(strpos($presets['pvpchampionship']['orderby'],'Wins] DESC,R.[Kills] DESC,R.[Deaths] ASC')!==false,'PvP Championship uses wins, kills and fewer deaths.');
    eventCheck(strpos($presets['tvt']['select'],'R.[Deads]')!==false&&strpos($presets['tvt']['columns'],'"label":"Deaths"')!==false,'Team vs Team uses the native Deads field with a readable Deaths label.');
    $mapped=RankingPresets::eventDefinitions(['_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'HeroName','_CLMN_CHR_CLASS_'=>'HeroClass','_TBL_GUILD_'=>'Clans','_CLMN_GUILD_NAME_'=>'ClanName','_CLMN_GUILD_MASTER_'=>'Leader','_CLMN_GUILD_LOGO_'=>'Badge']);
    foreach($mapped as $key=>$preset){
        eventCheck($key==='gvg'?strpos($preset['join'],'[Clans] G ON R.[Guild]=G.[ClanName]')!==false:strpos($preset['join'],'[Heroes] C ON R.[Name]=C.[HeroName]')!==false,'Event joins respect the active '.$key.' mapping.');
        eventCheck($key==='gvg'?strpos($preset['select'],'AS G_Name')!==false:strpos($preset['select'],'AS Name')!==false,'Mapped identities retain stable renderer keys.');
    }
    $before=$eventDb->inserts;$csrfValid=false;eventAdmin($post);$csrfValid=true;
    eventCheck($eventDb->inserts===$before&&end($messages)[0]==='error','Preset creation retains CSRF rejection.');
    $post['ranking_type']='untrusted-event';eventAdmin($post);
    eventCheck($eventDb->inserts===$before&&end($messages)[0]==='error','Unsupported preset types cannot create rankings.');

    $gvg=$eventDb->definitions[7];
    $native=array_replace($gvg,['id'=>20,'slug'=>'native-guilds','title'=>'Top Guilds','display_template'=>'guild_list']);
    $eventDb->definitions=[$gvg,$native];$service=new NewRankings();
    eventCheck($service->guildDefinition()['slug']==='native-guilds','An event listed first does not replace the primary Guild Center ranking.');
    eventCheck($service->playerDefinitions()===[],'Guild vs Guild is classified as a guild event.');
    $service->updateCache($gvg['slug'],[['G_Name'=>'FixtureGuild','G_Master'=>'FixtureMaster','G_Score'=>123,'G_Mark'=>'AB']],$gvg);
    ob_start();$service->renderMenu($gvg['slug']);$menu=ob_get_clean();
    eventCheck(strpos($menu,'rankings/fixture-gvg/" class=" active"')!==false&&strpos($menu,'rankings/native-guilds/')!==false,'Guild vs Guild has an active event tab alongside the primary Guild Center.');
    ob_start();$service->renderRanking($gvg['slug']);$page=ob_get_clean();
    eventCheck(strpos($page,'rankings-table')!==false&&strpos($page,'FixtureGuild')!==false&&strpos($page,'123')!==false,'Guild vs Guild renders its own score table.');
    eventCheck(strpos($page,'nr-guild-center')===false&&strpos($page,'nr-player')===false,'Guild event results use guild presentation without the directory or character enrichment.');
    echo 'PASS: '.$checks.' event preset checks. Memory-only saves and owned synthetic caches.'.PHP_EOL;
}finally{
    foreach(glob($temporary.'/*') as $file)unlink($file);
    rmdir($temporary);
}
