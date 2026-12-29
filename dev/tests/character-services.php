<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
$fixtureRoot=dirname(__DIR__,2);
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_CLASSES__',$fixtureRoot.'/includes/classes/');
define('__PATH_LANGUAGES__',$fixtureRoot.'/includes/languages/');
define('__PATH_TEMPLATE_ROOT__',$fixtureRoot.'/templates/default/');
function isLoggedIn(){return true;}
function config($key,$return=false){return 'en';}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-csrf">';}
function getPlayerClassAvatar($class,$unused){return 'fixture-avatar.jpg';}
function custom($key){return array(0=>array('Dark Wizard'),16=>array('Dark Knight'));}
function message($type,$text){echo '<p data-fixture-message>'.$text.'</p>';}
function backend(){global $fixtureBackend;return $fixtureBackend;}
class CharacterServiceFixture {
    public $configuration,$betaClass=16;
    public function services(){return $this;}
    public function get($id){if($id!=='legacy.character_panel')throw new RuntimeException('Unexpected service');return $this;}
    public function config(){return $this->configuration;}
    public function creditNames(){return array(1=>'WCoinC',2=>'HuntPoints');}
    public function allowedClasses(){return array(0=>'Dark Wizard',16=>'Dark Knight');}
    public function execute(){throw new RuntimeException('No game operations permitted in this rendering fixture');}
    public function characters($account){
        $base=array('Class'=>0,'cLevel'=>400,'ResetCount'=>1500,'MasterResetCount'=>3,'LevelUpPoint'=>2000,'Money'=>1000000000,'Strength'=>100,'Dexterity'=>100,'Vitality'=>100,'Energy'=>100,'Leadership'=>0);
        return array(array_merge($base,array('Name'=>'Alpha')),array_merge($base,array('Name'=>'Beta','Class'=>$this->betaClass,'LevelUpPoint'=>750)));
    }
}
function characterServiceView(array $query=array(),array $disabled=array(),string $remembered='',string $locale='en',int $betaClass=16):DOMXPath{
    global $fixtureRoot,$fixtureBackend;
    $fixtureBackend=new CharacterServiceFixture();
    $fixtureBackend->betaClass=$betaClass;
    $fixtureBackend->configuration=json_decode(file_get_contents($fixtureRoot.'/includes/config/characterpanel.json'),true);
    foreach($fixtureBackend->configuration['actions'] as &$action)$action['active']=true;
    unset($action);
    $fixtureBackend->configuration['actions']['grandreset']['reward_config']=2;
    $fixtureBackend->configuration['actions']['grandreset']['reward_credits']=150;
    foreach($disabled as $action)$fixtureBackend->configuration['actions'][$action]['active']=false;
    $_GET=$query;$_POST=array();$_SERVER['REQUEST_METHOD']='GET';
    $_SESSION=array('username'=>'fixture','userid'=>0,'language_display'=>$locale,'character_service_selected'=>$remembered,'character_request_id'=>str_repeat('a',48));
    ob_start();require __PATH_TEMPLATE_ROOT__.'inc/account/characters.php';$markup=ob_get_clean();
    $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$markup);libxml_clear_errors();
    return new DOMXPath($doc);
}
$checks=0;
function serviceCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
$actions=array('addstats','resetstats','reset','grandreset','clearpk','unstick','rename','classchange','clearskilltree');
$view=characterServiceView();
serviceCheck($view->query('//article[@data-cp-service-panel and not(@hidden)]')->length===1,'First render shows exactly one service without JavaScript');
serviceCheck($view->query('//article[@data-cp-service-panel="reset" and not(@hidden)]')->length===1,'Reset is the default when enabled');
serviceCheck($view->query('//nav[contains(@class,"cp-service-menu")]/a')->length===9,'Every enabled operation remains reachable in the menu');
serviceCheck($view->query('//div[@class="cp-current-stats"]/span')->length===9&&$view->query('//div[@class="cp-current-stats"]/span/small[text()="Command"]')->length===0,'Selected character includes four applicable attributes alongside existing progression and Zen');
foreach(['Strength','Agility','Vitality','Energy'] as $attribute)serviceCheck($view->query('//div[@class="cp-current-stats"]/span[small="'.$attribute.'"]/b[text()="100"]')->length===1,'Summary shows saved '.$attribute.' value');
foreach($actions as $action){
    $view=characterServiceView(array('service'=>$action,'char'=>'Beta'));
    serviceCheck($view->query('//article[not(@hidden) and @data-cp-service-panel="'.$action.'"]')->length===1&&$view->query('//article[@data-cp-service-panel and not(@hidden)]')->length===1,'One requested service is visible: '.$action);
    serviceCheck($view->query('//a[@data-cp-service="'.$action.'" and @aria-current="true"]')->length===1,'Menu marks the selected service: '.$action);
    $forms=$view->query('//article[@data-cp-service-panel]/form');
    serviceCheck($forms->length===9,'Other forms remain available for immediate menu selection');
    foreach($forms as $form){
        serviceCheck($view->query('./input[@name="character" and @value="Beta"]',$form)->length===1&&$view->query('./input[@name="csrf_token" and @value="fixture-csrf"]',$form)->length===1&&$view->query('./input[@name="request_id" and @value="'.str_repeat('a',48).'"]',$form)->length===1,'Character, CSRF and request nonce remain bound to every form');
    }
    serviceCheck($view->query('//form[@data-character-picker]/input[@name="service" and @value="'.$action.'"]')->length===2,'Changing characters preserves the selected service');
    foreach($view->query('//a[@data-cp-service]') as $link){parse_str((string)parse_url($link->getAttribute('href'),PHP_URL_QUERY),$query);serviceCheck(($query['char']??null)==='Beta'&&isset($query['service']),'Menu links support ordinary GET navigation for the correct character');}
}
foreach(array('nonexistent',array('reset'),'<script>') as $invalid){$view=characterServiceView(array('service'=>$invalid));serviceCheck($view->query('//article[@data-cp-service-panel="reset" and not(@hidden)]')->length===1,'Invalid service selection falls back safely');}
$view=characterServiceView(array('service'=>'grandreset'),array('grandreset'));
serviceCheck($view->query('//*[@data-cp-service="grandreset" or @data-cp-service-panel="grandreset"]')->length===0,'Disabled operations have neither links nor forms');
$view=characterServiceView(array(),array('reset'));serviceCheck($view->query('//article[@data-cp-service-panel="addstats" and not(@hidden)]')->length===1,'First enabled service is used if Reset is unavailable');
$view=characterServiceView(array(),array(),'clearpk');serviceCheck($view->query('//article[@data-cp-service-panel="clearpk" and not(@hidden)]')->length===1,'Remembered service survives a return visit');
$view=characterServiceView(array(),$actions);serviceCheck($view->query('//*[@data-cp-service or @data-cp-service-panel]')->length===0&&$view->query('//p[contains(@class,"cp-services-empty")]')->length===1,'Empty configuration has a translated empty state');
foreach(array('es'=>'Cambiar Nombre','pt'=>'Mudar Nome') as $locale=>$label){$view=characterServiceView(array('service'=>'rename'),array(),'',$locale);serviceCheck($view->query('//article[not(@hidden)]//h3[text()="'.$label.'"]')->length===1,'Selected form supports '.$locale);}
$view=characterServiceView(array('service'=>'grandreset'));
serviceCheck(strpos($view->query('//article[not(@hidden)]')->item(0)->textContent,'HuntPoints')!==false,'Credit rewards remain visible for the selected action');
serviceCheck($view->query('//style|//*[@style]')->length===0,'Presentation stays in template CSS');
$view=characterServiceView(array('service'=>'addstats'));
serviceCheck($view->query('//article[not(@hidden)]//form[@data-cp-stat-form and @data-cp-stat-points="2000"]')->length===1,'Add Stats exposes only the selected character point budget');
serviceCheck($view->query('//output[@data-cp-points-remaining and text()="2,000"]')->length===1,'Remaining points are visible before JavaScript loads');
serviceCheck($view->query('//output[@data-cp-points-used and text()="0"]')->length===1,'Planned allocation starts at zero');
serviceCheck($view->query('//input[@data-cp-stat-input]')->length===4,'Only applicable stat fields contribute to the point budget');
serviceCheck($view->query('//*[@data-cp-points-budget and @aria-live="polite"]')->length===1,'Remaining points announce changes accessibly');
serviceCheck($view->query('//*[@data-cp-points-error and @hidden]')->length===1,'Overspending warning is initially hidden');
foreach(array('es'=>'Puntos restantes','pt'=>'Pontos restantes') as $locale=>$label){$view=characterServiceView(array('service'=>'addstats'),array(),'',$locale);serviceCheck($view->query('//*[@data-cp-points-budget]//span[text()="'.$label.'"]')->length===1,'Point counter is translated for '.$locale);}
$view=characterServiceView(array('service'=>'addstats','char'=>'Beta'));
serviceCheck($view->query('//form[@data-cp-stat-form and @data-cp-stat-points="750"]')->length===1,'Switching characters uses the selected character point total');
$view=characterServiceView(array('service'=>'addstats','char'=>'Beta'),array(),'','en',64);
serviceCheck($view->query('//div[@class="cp-current-stats"]/span')->length===10&&$view->query('//div[@class="cp-current-stats"]/span[small="Command"]/b[text()="0"]')->length===1,'Selected Dark Lord includes saved Command');
serviceCheck($view->query('//input[@data-cp-stat-input]')->length===5&&$view->query('//input[@name="Leadership" and @data-cp-stat-input]')->length===1,'Dark Lord allocation includes Command in the live counter');
echo "PASS: $checks character service rendering checks. Synthetic accounts only; no requests or game writes.\n";
