<?php
declare(strict_types=1);
/** Hall of Fame's real render method with synthetic ranked snapshots and native-schema enrichment. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__,2);require $root.'/includes/classes/class.newrankings.php';
define('__BASE_URL__','https://fixture.invalid/');
set_error_handler(static function($severity,$message,$file,$line){if(!(error_reporting()&$severity))return false;throw new ErrorException($message,0,$severity,$file,$line);});
$checks=0;$profileCalls=[];$avatarCalls=[];$fameProfilesEnabled=true;
function fameUiCheck(bool $value,string $label):void{global $checks;if(!$value)throw new RuntimeException('FAIL: '.$label);++$checks;}
function fameUiEscape($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function fameUiDom(string $html):DOMXPath{$dom=new DOMDocument();$before=libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="UTF-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($before);return new DOMXPath($dom);}
function check_value($value){return $value!==null&&$value!==''&&$value!==false;}
function config($key,$return=false){if($key==='player_profiles'&&$return===true)return $GLOBALS['fameProfilesEnabled'];throw new LogicException('Unexpected fixture configuration read.');}
function getPlayerClass($class=0){return [0=>'Dark Wizard',16=>'Dark Knight',32=>'Fairy Elf',48=>'Magic Gladiator',64=>'Dark Lord',80=>'Summoner'][$class]??'Unknown';}
function getPlayerClassAvatar($class=0,$html=true,$tooltip=true,$cssClass=null){
    $GLOBALS['avatarCalls'][]=[$class,$html,$tooltip,$cssClass];$image=[0=>'dw',16=>'dk',32=>'elf',48=>'mg',64=>'dl',80=>'sum'][$class]??'avatar';
    return '<img class="'.fameUiEscape($cssClass).'" src="'.__BASE_URL__.'templates/default/img/character-avatars/'.$image.'.jpg" alt="">';
}
// Match the inherited unsafe helper faithfully, so calling it would expose the local rendering regression.
function playerProfile($name){$GLOBALS['profileCalls'][]=$name;return $GLOBALS['fameProfilesEnabled']?'<a target="_blank" href="'.__BASE_URL__.'profile/player/req/'.urlencode($name).'/">'.$name.'</a>':$name;}
function returnGuildLogo($mark,$size=40){return '<img class="fixture-guild-mark" src="'.__BASE_URL__.'api/guildmark.php?mark='.rawurlencode($mark).'" width="'.(int)$size.'" alt="">';}
function message($type,$text){echo '<p class="fixture-'.$type.'">'.fameUiEscape($text).'</p>';}
class Connection{public static function Database($name){throw new LogicException('This fixture must not construct a real database or ranking class.');}}
final class FameUiDatabase{
    public array $calls=[];
    public function query_fetch($sql,$names=[]){
        $this->calls[]=[$sql,$names];$native=[];
        foreach($names as $name){if(strpos($sql,'WHERE C.[Name] IN (')===false)throw new LogicException('Unexpected enrichment contract.');
            $class=['Aster'=>16,'Lyra'=>32,'Orion'=>0,'Nova'=>64,'Vex'=>80,'RunnerUp'=>48][$name]??0;
            $guild=in_array($name,['Aster','Orion','Nova'],true)?'Guardians':($name==='Lyra'?'Moonlight':'');
            $native[]=['Name'=>$name,'Class'=>$class,'G_Name'=>$guild,'G_Mark'=>$guild!==''?str_repeat('B',64):''];
        }return $native;
    }
    public function query(){throw new LogicException('No writes or schema changes are allowed.');}
}
final class FameUiRankings extends NewRankings{
    public array $definitions=[],$snapshots=[],$snapshotCalls=[];
    public function __construct(FameUiDatabase $database){$property=(new ReflectionClass(NewRankings::class))->getProperty('_mu');$property->setAccessible(true);$property->setValue($this,$database);}
    public function loadAll(){return $this->definitions;}
    public function getOrFetch($slug){$this->snapshotCalls[]=$slug;return $this->snapshots[$slug]??[];}
}
$db=new FameUiDatabase();$rankings=new FameUiRankings($db);
foreach(['guilds','levels','empty','resets','kills','duels','online','invalid'] as $slug)$rankings->definitions[]=['title'=>ucfirst($slug),'slug'=>$slug,'display_template'=>$slug==='guilds'?'guild_list':'simple_list','columns_definition'=>'[]'];
$rankings->definitions[4]['title']='Kills <script>unsafe()</script>';
$rankings->snapshots=[
    'guilds'=>[['G_Name'=>'WinningGuild','AccountID'=>'PRIVATE-GUILD-OWNER']],
    'levels'=>[['Name'=>'Aster','AccountID'=>'PRIVATE-ACCOUNT','Class'=>48],['Name'=>'RunnerUp']],
    'resets'=>[['Name'=>'Lyra']], 'kills'=>[['Name'=>'Orion']], 'duels'=>[['Name'=>'Aster']], 'online'=>[['Name'=>'Vex']],
    'invalid'=>[['AccountID'=>'PRIVATE-MISSING-CHARACTER']],
];
function fameUiRender(FameUiRankings $rankings,string $locale='en'):string{$_SESSION=['language_display'=>$locale];ob_start();$rankings->renderHallOfFame();return ob_get_clean();}
foreach(['en'=>'Hall of Fame','es'=>'Salón de la fama','pt'=>'Hall da fama'] as $locale=>$title){
    $rankings->snapshotCalls=[];$db->calls=[];$profileCalls=[];$avatarCalls=[];
    $html=fameUiRender($rankings,$locale);$dom=fameUiDom($html);
    fameUiCheck(strpos($html,$title)!==false,'Native localized Hall title preserved '.$locale);
    fameUiCheck($dom->query('//article[@data-fame-ranking]')->length===5,'One current champion per populated player ranking '.$locale);
    fameUiCheck($dom->query('//div[contains(@class,"hof-podium")]/article')->length===3&&$dom->query('//div[contains(@class,"hof-roster")]/article')->length===2,'Three spotlights and remaining champions keep full roster '.$locale);
    fameUiCheck($rankings->snapshotCalls===['levels','empty','resets','kills','duels','online','invalid'],'Existing sorted snapshots read once, guild rankings excluded '.$locale);
    $playerNames=[];foreach($dom->query('//article[@data-fame-ranking]//h2') as $nameNode)$playerNames[]=$nameNode->textContent;
    fameUiCheck($playerNames===['Aster','Lyra','Orion','Aster','Vex']&&$profileCalls===[],'Safe local profile markup preserves champion order and repeated category winner '.$locale);
    fameUiCheck($dom->query('//article[@data-fame-ranking]//h2/a[@target="_blank" and @rel="noopener"]')->length===5,'Player profile links preserve native target and protect the opener '.$locale);
    fameUiCheck(count($avatarCalls)===5&&$avatarCalls[0]===[48,true,true,'nr-champion-avatar'],'Existing supplied class overrides enrichment; native avatar contract retained '.$locale);
    fameUiCheck($dom->query('//div[contains(@class,"hof-champion-art") and @aria-hidden="true"]')->length===5,'Decorative portrait panels do not duplicate accessible player and class labels '.$locale);
    fameUiCheck(strpos($html,'Magic Gladiator')!==false&&strpos($html,'Fairy Elf')!==false,'Class labels use supplied and enriched native class '.$locale);
    fameUiCheck($dom->query('//a[contains(@class,"nr-champion-link") and contains(@href,"rankings/")]')->length===5,'Every champion links back to its original ranking '.$locale);
    fameUiCheck($dom->query('//a[contains(@class,"nr-champion-guild") and contains(@href,"profile/guild/req/Guardians/")]')->length===3,'Native enriched guild profile links and emblems preserved '.$locale);
    fameUiCheck($dom->query('//span[contains(@class,"hof-first") and text()="#1"]')->length===5,'Each card is explicitly first in its named ranking, no fabricated overall podium positions '.$locale);
    fameUiCheck($dom->query('//script')->length===0&&strpos($html,'&lt;script&gt;unsafe()&lt;/script&gt;')!==false,'Definition title is escaped and no inline script is required '.$locale);
    fameUiCheck(strpos($html,'PRIVATE-')===false&&strpos($html,'RunnerUp')===false,'Private snapshot columns and lower placed players stay out of markup '.$locale);
    fameUiCheck($dom->query('//div[@class="hof-stats"]/div[1]/strong[text()="5"]')->length===1&&$dom->query('//div[@class="hof-stats"]/div[2]/strong[text()="4"]')->length===1&&$dom->query('//div[@class="hof-stats"]/div[3]/strong[text()="2"]')->length===1,'Statistics count actual categories, unique champions and native guilds '.$locale);
}
$fameProfilesEnabled=false;$html=fameUiRender($rankings);fameUiCheck(fameUiDom($html)->query('//h2/a')->length===0&&strpos($html,'Aster')!==false,'Native disabled profile setting remains plain champion name');$fameProfilesEnabled=true;
$original=$rankings->snapshots;
$maliciousName='<img src=x onerror="alert(1)"> & Hero';
foreach([true,false] as $enabled){
    $fameProfilesEnabled=$enabled;$rankings->snapshots=['levels'=>[['Name'=>$maliciousName,'Class'=>0]]];$html=fameUiRender($rankings);$dom=fameUiDom($html);
    fameUiCheck($dom->query('//h2//img|//h2//script|//*[@onerror]')->length===0&&strpos($html,'&lt;img src=x onerror=&quot;alert(1)&quot;&gt; &amp; Hero')!==false,'Malicious native names are escaped in '.($enabled?'enabled':'disabled').' profile mode');
    fameUiCheck($dom->query('//article[@data-fame-ranking]//h2')->item(0)->textContent===$maliciousName,'Escaping preserves the original visible character name');
    if($enabled){$link=$dom->query('//article[@data-fame-ranking]//h2/a')->item(0);fameUiCheck($link!==null&&$link->getAttribute('href')===__BASE_URL__.'profile/player/req/'.urlencode($maliciousName).'/'&&$link->getAttribute('target')==='_blank'&&$link->getAttribute('rel')==='noopener','Safe link retains the exact urlencode native profile route');}
    else fameUiCheck($dom->query('//article[@data-fame-ranking]//h2/a')->length===0,'Disabled player profiles remain escaped plain text');
}
$fameProfilesEnabled=true;$rankings->snapshots=$original;
foreach([1,2,3] as $size){$rankings->snapshots=array_slice($original,1,$size,true);$rankings->snapshots=array_filter($rankings->snapshots);$available=count(array_filter($rankings->snapshots,static function($rows){return isset($rows[0]['Name']);}));$html=fameUiRender($rankings);fameUiCheck(fameUiDom($html)->query('//article[@data-fame-ranking]')->length===$available,'Sparse snapshots cannot invent additional champion cards');}
$rankings->snapshots=[];$html=fameUiRender($rankings);fameUiCheck(strpos($html,'No ranking data is available yet.')!==false&&fameUiDom($html)->query('//article')->length===0,'Empty data keeps the original honest empty message');
$rankings->snapshots=['guilds'=>$original['guilds']];fameUiCheck(fameUiDom(fameUiRender($rankings))->query('//article')->length===0,'Guild-only snapshots never invent player winners');
$rankings->snapshots=$original;
if(($argv[1]??'')==='--render'){
    $destination=$argv[2]??'';if(!is_dir($destination))throw new RuntimeException('Provide an existing owned synthetic render directory.');
    $html=fameUiRender($rankings,'es');$assets='';foreach(['vendor/google/fonts.css','vendor/fontawesome/css/all.min.css','vendor/bootstrap-3.4.1.css','muex-theme.css','newrankings.css','components/hall-of-fame.css'] as $asset)$assets.='<link rel="stylesheet" href="file:///'.str_replace('\\','/',$root).'/templates/default/css/'.$asset.'">';
    $html=str_replace(__BASE_URL__.'templates/','file:///'.str_replace('\\','/',$root).'/templates/',$html);
    file_put_contents($destination.'/hall-of-fame.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$assets.'</head><body><main class="nr-page">'.$html.'</main></body></html>');
}
echo "PASS: $checks Hall of Fame localized champions, native enrichment, ranking/profile links, privacy and sparse-state checks. Synthetic reads only.\n";
