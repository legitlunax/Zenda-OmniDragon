<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require_once $root.'/includes/backend/autoload.php';
use WebEngine\Backend\PublicSite\RankingTicker;
use WebEngine\Backend\Rankings\Visibility;
define('access','index');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_API__',__BASE_URL__.'api/');define('__PATH_CLASSES__',$root.'/includes/classes/');
$checks=0;$flags=[];$_SESSION=['language_display'=>'en'];
function publicLinkCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);++$checks;}
function loadConfig($name){return $GLOBALS['flags'][$name]??[];}
function config($name,$return=false){$value=in_array($name,['player_profiles','guild_profiles'],true)?true:($name==='server_name'?'Fixture realm':'');if($return)return $value;echo $value;}
function check_value($value){return is_string($value)&&$value!=='';}
function loadModuleConfigs($name){}
function mconfig($name){return true;}
function loadCache($name){return [];}
function lang($key,$return=true){return $key;}
function message($type,$text){throw new RuntimeException('Unexpected profile error.');}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-only">';}
class Connection{public static function Database($name){return new class{public function query_fetch($sql,$params){return [['Admission'=>'open','Members'=>2]];}};}}
class NewRankings{
 public static int $created=0;public function __construct(){++self::$created;}
 public function findPositions($name,$guild=false){return [['slug'=>'top-guilds','title'=>'Guild score','position'=>2],['slug'=>'siege-guild-event','title'=>'Siege event','position'=>3]];}
 public function rankingVisible($slug){return $slug==='siege-guild-event'||(new Visibility([],[],loadConfig('guilds')))->guildsShown();}
}
class weProfiles{public function setType($type){}public function setRequest($name){}public function data(){return [0,'Guard',str_repeat('B',64),42,'Master','Safe notice','Master-128,Member-0','Ally'];}}
function publicLinkDom(string $html):DOMXPath{$dom=new DOMDocument();$old=libxml_use_internal_errors(true);$dom->loadHTML('<!doctype html><meta charset="utf-8">'.$html);libxml_clear_errors();libxml_use_internal_errors($old);return new DOMXPath($dom);}
function publicFooter():string{ob_start();require dirname(__DIR__,2).'/templates/default/inc/modules/footer.php';return ob_get_clean();}
function publicGuild():string{$_GET=['req'=>'Guard'];ob_start();require dirname(__DIR__,2).'/modules/profile/guild.php';return ob_get_clean();}
function publicStore(string $shopMode='store'):string{
 $e=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};$t=static function($key){return $key;};
 $gateways=['paypal'=>'Synthetic payment'];$gatewayIcons=[];$pointsName='Fixture points';$pointsBalance=100;
 $vipShop=new class{public function shopCurrency(){return 'USD';}};
 ob_start();require dirname(__DIR__,2).'/templates/default/inc/commerce/summary.php';return ob_get_clean();
}
$base=[['title'=>'Levels','slug'=>'levels','name'=>'Hero','guild'=>false,'fame'=>false]];$counts=['rankings'=>0,'factory'=>0,'entries'=>0,'visibility'=>0];$active=true;$honor=[];
$rankingFactory=static function()use(&$counts,$base){++$counts['rankings'];return new class($base){private array $rows;public function __construct($rows){$this->rows=$rows;}public function tickerLeaders(){return $this->rows;}};};
$honorFactory=static function()use(&$counts){++$counts['factory'];return new class{public function entries(){++$GLOBALS['counts']['entries'];return [['position'=>1,'characters'=>[['name'=>'Supporter','class'=>0]],'private_account'=>'fixture-private','amount'=>999]];}};};
$configuration=static function()use(&$active){return ['active'=>$active];};
$ticker=new RankingTicker($configuration,$rankingFactory,$honorFactory,static function()use(&$counts,&$honor){++$counts['visibility'];return (new Visibility([],$honor))->hallShown('hallofhonor');});
$leaders=$ticker->leaders();publicLinkCheck(count($leaders)===2&&$counts===['rankings'=>1,'factory'=>1,'entries'=>1,'visibility'=>1],'Default visibility preserves source order and one Honor read.');publicLinkCheck(strpos(json_encode($leaders),'fixture-private')===false&&strpos(json_encode($leaders),'999')===false,'Honor remains a public-name projection.');
foreach([['active'=>false],['show_in_rankings'=>false],['active'=>'0'],['show_in_rankings'=>'0']] as $disabled){$honor=$disabled;$before=$counts;publicLinkCheck($ticker->leaders()===$base,'Hidden/inactive Honor leaves competitive leaders unchanged.');publicLinkCheck($counts['factory']===$before['factory']&&$counts['entries']===$before['entries'],'Hidden/inactive Honor never resolves its provider service.');}
$active=false;$before=$counts;publicLinkCheck($ticker->leaders()===[]&&$counts===$before,'Global disabled rankings resolve neither factories nor visibility callback.');$active=true;
$broken=new RankingTicker($configuration,$rankingFactory,$honorFactory,static function(){throw new RuntimeException('Fixture visibility failure.');});$before=$counts;publicLinkCheck($broken->leaders()===$base&&$counts['factory']===$before['factory'],'A visibility failure preserves independent ranking leaders without Honor reads.');
$legacy=new RankingTicker($configuration,$rankingFactory,$honorFactory);$before=$counts;publicLinkCheck(count($legacy->leaders())===2&&$counts['factory']===$before['factory']+1,'Existing three-callback constructor retains default Honor behavior.');
foreach([[],['show_in_rankings'=>true],['show_in_rankings'=>false],['show_in_rankings'=>'0']] as $guildSettings){
 $flags=['guilds'=>$guildSettings];$visible=(new Visibility([],[],$guildSettings))->guildsShown();$footer=publicLinkDom(publicFooter());$beforeReaders=NewRankings::$created;$profile=publicLinkDom(publicGuild());
 publicLinkCheck(NewRankings::$created===$beforeReaders+1,'Profile positions and link checks reuse one ranking instance.');
 publicLinkCheck($footer->query('//a[contains(@href,"rankings/top-guilds/")]')->length===($visible?1:0),'Footer reflects only the main Guild ranking visibility.');
 publicLinkCheck($profile->query('//a[contains(@class,"gp-back")]')->length===($visible?1:0),'Guild profile back link reflects main Guild ranking visibility.');
 publicLinkCheck($profile->query('//a[contains(@class,"gp-join") and contains(@href,"usercp/guilds/")]')->length===1,'Guild recruitment link remains available independently.');
 publicLinkCheck($profile->query('//h1[@id="gp-title"]')->item(0)->textContent==='Guard','Guild profile identity/content remains unchanged.');
 publicLinkCheck($profile->query('//a[contains(@class,"pr-card") and contains(@href,"rankings/top-guilds/")]')->length===($visible?1:0),'Profile rank card suppresses a hidden main Guild destination.');
 publicLinkCheck($profile->query('//a[contains(@class,"pr-card") and contains(@href,"rankings/siege-guild-event/")]')->length===1,'Standalone Guild event rank cards retain their destinations.');
 publicLinkCheck($profile->query('//*[contains(@class,"pr-card")]/b')->length===2,'Profile keeps both actual positions even when a destination is hidden.');
 publicLinkCheck($footer->query('//a[contains(@href,"usercp/vipshop")]')->length===1,'Footer account/store navigation remains unchanged.');
}
foreach([[],['active'=>true,'show_in_rankings'=>false],['active'=>false],['active'=>'0']] as $honorSettings){
 $flags=['hallofhonor'=>$honorSettings];$enabled=(new Visibility([],$honorSettings))->hallEnabled('hallofhonor');$store=publicLinkDom(publicStore());
 publicLinkCheck($store->query('//a[contains(@class,"commerce-honor-link")]')->length===($enabled?1:0),'Store Honor link follows availability while hidden-enabled direct access is retained.');
 publicLinkCheck($store->query('//input[@name="gateway"]')->length===1&&$store->query('//button[@data-commerce-submit]')->length===1,'Visibility leaves payment selection and checkout controls unchanged.');
 publicLinkCheck($store->query('//a[contains(@class,"commerce-help")]')->length===1,'Store support navigation remains available.');
}
$flags=[];publicLinkCheck(publicLinkDom(publicStore('vote'))->query('//a[contains(@class,"commerce-honor-link")]')->length===0,'Community reward view does not gain a purchase Honor link.');
echo 'Ranking public links passed: '.$checks." isolated callback/privacy/render checks. No installed config, SQL or HTTP.\n";
