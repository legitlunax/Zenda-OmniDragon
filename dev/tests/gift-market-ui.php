<?php
declare(strict_types=1);
/** Actual controllers and templates, memory-only services, owned temporary config. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$template=$argv[1]??'default';
require_once dirname(__DIR__).'/fixtures/currency-directory-sdk.php';
if(!in_array($template,['default','backup'],true))throw new RuntimeException('Unknown fixture template.');
if(!is_dir($root.'/templates/'.$template))throw new RuntimeException('The selected template is not installed.');
require $root.'/includes/backend/autoload.php';require $root.'/includes/config/mudevs-s21.tables.php';require $root.'/dev/fixtures/service-database.php';
define('access','admincp');define('__BASE_URL__','https://fixture.invalid/');define('__PATH_ADMINCP_HOME__',__BASE_URL__.'admincp/');
define('__PATH_CLASSES__',$root.'/includes/classes/');define('__PATH_LANGUAGES__',$root.'/includes/languages/');define('__PATH_TEMPLATE_ROOT__',$root.'/templates/'.$template.'/');
define('__PATH_TEMPLATE_IMG__','https://fixture.invalid/templates/'.$template.'/img/');
$temporary=sys_get_temp_dir().'/gift-market-ui-'.bin2hex(random_bytes(6));mkdir($temporary);mkdir($temporary.'/modules');
define('__PATH_MODULE_CONFIGS__',$temporary.'/modules/');
copy($root.'/includes/config/modules/marketchar.xml',$temporary.'/modules/marketchar.xml');
$fixtureMarketXml=simplexml_load_file($temporary.'/modules/marketchar.xml');$fixtureMarketXml->credit_config='credit:1';$fixtureMarketXml->asXML($temporary.'/modules/marketchar.xml');
copy($root.'/includes/config/characterpanel.json',$temporary.'/characterpanel.json');
$repository=new WebEngine\Backend\Config\Repository($temporary);
$repository->save('webengine',['SQL_DB_NAME'=>'FixtureGame','SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'FixtureAccounts','admins'=>['Seller'=>100,'Buyer'=>50,'Other'=>1]]);
$repository->save('giftcode',['active'=>true]);
$repository->save('vipshop',['vips'=>[['level'=>2,'name'=>'Silver <VIP>'],['level'=>7,'name'=>'Royal VIP']]]);
$db=new ServiceDatabaseFixture();$wallet=new WebEngine\Backend\Commerce\CreditCurrencies($db,$repository->legacy());
$gift=new WebEngine\Backend\Account\GiftCodes($db,$wallet,['active'=>true],['vip_database'=>'MuOnline','vip_table'=>'Vip','vip_id_col'=>'Account','vip_level_col'=>'Tier','vip_expire_col'=>'Until','vip_user_id'=>'username']);
$market=new WebEngine\Backend\Character\Market($db,$wallet,['active'=>true,'credit_config'=>'credit:1','comission'=>1,'comission_porc'=>5,'precio_min'=>100,'precio_level'=>300,'precio_reset'=>1,'precio_mreset'=>0]);
$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));
$custom=['character_class'=>[0=>['Dark Wizard'],16=>['Dark Knight']],'map_list'=>[0=>'Lorencia']];$checks=0;$messages=[];$csrf=true;$emptyCharacters=false;$gmSdkResolutions=0;
function gmUiCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function gmUiDom(string $html):DOMXPath{$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<!doctype html><meta charset="utf-8">'.$html);libxml_clear_errors();return new DOMXPath($doc);}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-only">';}
function csrf_validate(){return $GLOBALS['csrf'];}
function isLoggedIn(){return true;}
function config($key,$return=false){return $GLOBALS['repository']->legacy()[$key]??'en';}
function custom($key){return $GLOBALS['custom'][$key]??[];}
function loadConfig($name){return $GLOBALS['repository']->json($name,[]);}
function check_value($value){return $value!==null&&$value!=='';}
function admincp_base($module=''){return __PATH_ADMINCP_HOME__.($module===''?'':'?module='.$module);}
function admin_players_workspace_url($view){return admincp_base('character');}
function message($type,$text){$GLOBALS['messages'][]=[$type,$text];echo '<p class="alert" data-type="'.$type.'">'.$text.'</p>';}
function getPlayerClassAvatar($class,$unused=false){return 'file:///'.str_replace('\\','/',$GLOBALS['root']).'/templates/default/img/character-avatars/dw.jpg';}
class Connection{public static function Database($alias){return $GLOBALS['db'];}}
class CreditSystem{public function showConfigs(){return $GLOBALS['db']->data['ZendaWeb_CREDITS_CONFIG'];}}
class GiftMarketConfigFailureFixture{
 private $repository;
 public function __construct($repository){$this->repository=$repository;}
 public function __call($method,array $arguments){return $this->repository->$method(...$arguments);}
 public function save($name,array $data):void{throw new RuntimeException('Injected settings write failure.');}
}
class GiftMarketPanelFixture{
 public function config(){return $GLOBALS['repository']->json('characterpanel');}
 public function creditNames(){return [1=>'Tokens',2=>'Character Points'];}
 public function allowedClasses(){return [0=>'Dark Wizard',16=>'Dark Knight'];}
 public function classChangeNeedsEmptyInventory(){return true;}
 public function characters($account){if($GLOBALS['emptyCharacters'])return [];return [['Name'=>'BuyerHero','Class'=>0,'cLevel'=>400,'ResetCount'=>10,'MasterResetCount'=>1,'LevelUpPoint'=>100,'Money'=>500,'Strength'=>18,'Dexterity'=>18,'Vitality'=>15,'Energy'=>30,'Leadership'=>0]];}
 public function execute(){throw new RuntimeException('Unexpected character mutation in rendering fixture.');}
}
function backend(){return new class{
 public function omniversalSdk(){++$GLOBALS['gmSdkResolutions'];return currencyDirectoryFixtureSdk(static function(){return (new CreditSystem())->showConfigs();},null,null,null,null,null,static function(){
  if(!empty($GLOBALS['gmCurrencyUnavailable']))throw new RuntimeException('Private connection detail');
  return new \WebEngine\Backend\Omniversal\Commerce(new \WebEngine\Backend\Commerce\CreditCurrencies($GLOBALS['db'],$GLOBALS['repository']->legacy()));
 });}
 public function config(){return $GLOBALS['repository'];}
 public function services(){return $this;}
 public function get($id){if($id==='account.gift_codes')return $GLOBALS['gift'];if($id==='character.market')return $GLOBALS['market'];if($id==='legacy.character_panel')return new GiftMarketPanelFixture();throw new RuntimeException('Unexpected fixture service.');}
};}
function gmUiCharacter(string $locale,bool $empty=false,$tab='browse'):string{
 global $root;$GLOBALS['emptyCharacters']=$empty;$_SERVER['REQUEST_METHOD']='GET';$_POST=[];$_GET=['service'=>'market','market_tab'=>$tab];$_SESSION=['username'=>'Buyer','userid'=>2,'language_display'=>$locale];
 ob_start();require __PATH_TEMPLATE_ROOT__.'inc/account/characters.php';return ob_get_clean();
}
function gmUiGift(string $locale,string $retryCode=''):string{
 $_SESSION=['username'=>'Buyer','userid'=>2,'language_display'=>$locale,'gift_request_id'=>str_repeat('b',48)];$giftCharacters=[['Name'=>'A"<B']];$giftReturnTo='myaccount';
 if($retryCode!==''){$_SESSION['gift_retry_code']=$retryCode;$_SESSION['gift_flash']=['warning','Character required'];}
 require __PATH_TEMPLATE_ROOT__.'inc/account/helpers.php';ob_start();require __PATH_TEMPLATE_ROOT__.'inc/account/gift-code.php';return ob_get_clean();
}
function gmUiDashboard(string $locale,bool $enabled):string{
 $_SESSION=['username'=>'Buyer','userid'=>2,'language_display'=>$locale,'gift_request_id'=>str_repeat('b',48)];$giftCharacters=[['Name'=>'BuyerHero']];
 $dashboard=['username'=>'Buyer','id'=>2,'email'=>'buyer@example.test','created'=>null,'blocked'=>false,'online'=>false,'unavailable'=>false,'vip'=>['active'=>false],'wallet'=>[],'history'=>null,'display'=>array_fill_keys(['show_vip','show_vip_expiry','show_account_status','show_online_status'],false),'features'=>['password'=>false,'email'=>false,'shop'=>false,'vote'=>false,'support'=>false,'characters'=>false,'giftcode'=>$enabled]];
 require __PATH_TEMPLATE_ROOT__.'inc/account/helpers.php';ob_start();require __PATH_TEMPLATE_ROOT__.'inc/account/dashboard.php';return ob_get_clean();
}
function gmUiServices():string{global $root,$custom;ob_start();require $root.'/admincp/inc/player-services.php';return ob_get_clean();}
function gmUiAdmin():string{global $root;ob_start();require $root.'/admincp/modules/giftcodes.php';return ob_get_clean();}
try{
 $previews=[];
 foreach(['en'=>'Character Market','es'=>'Mercado de personajes','pt'=>'Mercado de personagens'] as $locale=>$title){
  $html=gmUiCharacter($locale);$dom=gmUiDom($html);$previews['market-'.$locale]=$html;
  gmUiCheck($dom->query('//div[@class="cp-current-stats"]/span')->length===9,'Selected character shows progression, Zen and four class attributes: '.$locale);
  gmUiCheck($dom->query('//article[@class="cp-market-listing"]//header//a[@href="https://fixture.invalid/profile/player/req/Hero/" and text()="Hero"]')->length===1,'Listed name links to the existing character profile: '.$locale);
  foreach(['1,234','2,345','3,456','4,567','500'] as $value)gmUiCheck($dom->query('//article[@class="cp-market-listing"]//dd[text()="'.$value.'"]')->length===1,'Market shows mapped stat or Zen value '.$value.' / '.$locale);
  gmUiCheck($dom->query('//article[@class="cp-market-listing"]//dd[text()="5,678"]')->length===0,'Command is hidden for classes without it: '.$locale);
  gmUiCheck($dom->query('//article[@data-cp-service-panel and not(@hidden)]')->length===1&&$dom->query('//article[@id="cp-service-market" and not(@hidden)]')->length===1,'Market is the only visible service: '.$locale);
  gmUiCheck($dom->query('//h3[text()="'.$title.'"]')->length===1,'Market title translated: '.$locale);
  gmUiCheck($dom->query('//a[@aria-controls="cp-service-market" and not(@data-cp-service)]')->length===1,'Market link loads its prepared data through native GET');
  gmUiCheck($dom->query('//input[@name="market_action" and @value="buy"]')->length===1&&$dom->query('//input[@name="market_action" and @value="list"]')->length===1,'Buying and listing share Character Services');
  foreach($dom->query('//form[@method="post"]') as $form)gmUiCheck($dom->query('.//input[@name="csrf_token"]',$form)->length===1&&$dom->query('.//input[@name="request_id"]',$form)->length===1,'Every operation has CSRF and request token');
  gmUiCheck($dom->query('//input[@name="confirm_purchase" and @required]')->length===1,'Purchase confirmation is required');
  gmUiCheck($dom->query('//section[@data-cp-market-panel and not(@hidden)]')->length===1&&$dom->query('//section[@id="market-browse" and not(@hidden)]')->length===1,'Browse is the only visible market tab by default');
  gmUiCheck($dom->query('//a[@role="tab" and @aria-selected="true" and @data-cp-market-tab="browse"]')->length===1&&$dom->query('//a[@data-cp-market-tab and contains(@href,"market_tab=")]')->length===3,'Market tabs have accessible selection and ordinary GET routes');
  gmUiCheck($dom->query('//section[@id="market-browse"]//input[@name="market_tab" and @value="browse"]')->length===2,'Search and buying return to Browse');
  foreach(['sell','history'] as $marketTab){
   $tabHtml=gmUiCharacter($locale,false,$marketTab);$tabDom=gmUiDom($tabHtml);$previews['market-'.$marketTab.'-'.$locale]=$tabHtml;
   gmUiCheck($tabDom->query('//section[@data-cp-market-panel and not(@hidden)]')->length===1&&$tabDom->query('//section[@id="market-'.$marketTab.'" and not(@hidden)]')->length===1,'Direct market tab route renders exactly one panel: '.$marketTab.' / '.$locale);
   gmUiCheck($tabDom->query('//form[@data-character-picker]/input[@name="market_tab" and @value="'.$marketTab.'"]')->length===1,'Character selection preserves the market tab: '.$marketTab);
  }
  $giftHtml=gmUiGift($locale);$previews['gift-'.$locale]=$giftHtml;$dom=gmUiDom($giftHtml);
  gmUiCheck($dom->query('//input[@name="gift_code" and @required and @maxlength="64"]')->length===1,'Code entry is bounded and required');
  gmUiCheck($dom->query('//select[@name="character" and @aria-describedby="gift-character-help"]')->length===1,'Reward character has accessible guidance');
  gmUiCheck($dom->query('//select[@name="character" and @required]')->length===0,'Account gifts do not require a character');
  gmUiCheck($dom->query('//select/option[@value="A&#34;&lt;B"]')->length===0&&strpos($giftHtml,'A&quot;&lt;B')!==false&&$dom->query('//script')->length===0,'Character values are escaped');
  gmUiCheck($dom->query('//a[contains(@class,"gift-history-link")]')->length===1&&$dom->query('//input[@name="return_to" and @value="myaccount"]')->length===1,'Redeem returns to My Account and history remains reachable');
  gmUiCheck(gmUiDom(gmUiDashboard($locale,true))->query('//section[@id="gift-code"]//input[@name="gift_code"]')->length===1,'Full My Account dashboard includes enabled redemption');
  gmUiCheck(gmUiDom(gmUiDashboard($locale,false))->query('//section[@id="gift-code"]')->length===0,'Full My Account dashboard respects gift availability');
  $retryDom=gmUiDom(gmUiGift($locale,'ZEN-GIFT-1234'));
  gmUiCheck($retryDom->query('//input[@name="gift_code" and @value="ZEN-GIFT-1234" and @readonly]')->length===1,'Character prompt retains the validated gift code: '.$locale);
  gmUiCheck($retryDom->query('//select[@name="character" and @required and @autofocus]')->length===1,'Character reward retry requires and focuses recipient selection: '.$locale);
  gmUiCheck($retryDom->query('//a[contains(@href,"myaccount/#gift-code")]')->length===1&&!isset($_SESSION['gift_retry_code']),'Another gift can be entered and retry state is consumed');
 }
 $db->data[_TBL_CHR_][0][_CLMN_CHR_CLASS_]=64;
 $dom=gmUiDom(gmUiCharacter('en'));
 gmUiCheck($dom->query('//article[@class="cp-market-listing"]//dd[text()="5,678"]')->length===1,'Dark Lord market listing shows Command');
 $db->data[_TBL_CHR_][0][_CLMN_CHR_CLASS_]=0;
 $html=gmUiCharacter('en',true);$previews['market-empty']=$html;$dom=gmUiDom($html);
 gmUiCheck($dom->query('//input[@name="market_action" and @value="buy"]')->length===1&&$dom->query('//input[@name="market_action" and @value="list"]')->length===0,'An account without characters can buy without an invalid sell form');
 $previews['market-sell-empty']=gmUiCharacter('en',true,'sell');
 gmUiCheck(gmUiDom(gmUiCharacter('en',false,['invalid']))->query('//section[@id="market-browse" and not(@hidden)]')->length===1,'Malformed market tab falls back safely to Browse');
 $savedListings=$db->data['ZendaWeb_CHARACTER_MARKET_V2'];
 foreach(['listed'=>'ActiveHero','sold'=>'SoldHero','cancelled'=>'OldHero'] as $state=>$name){$entry=$savedListings[0];$entry['id']=count($db->data['ZendaWeb_CHARACTER_MARKET_V2'])+1;$entry['seller']='Buyer';$entry['character_name']=$name;$entry['state']=$state;$db->data['ZendaWeb_CHARACTER_MARKET_V2'][]=$entry;}
 $html=gmUiCharacter('en',false,'sell');$previews['market-sell-activity']=$html;$dom=gmUiDom($html);
 gmUiCheck($dom->query('//section[@id="market-sell"]//td/strong/a[text()="ActiveHero" and @href="https://fixture.invalid/profile/player/req/ActiveHero/"]')->length===1&&$dom->query('//section[@id="market-history"]//td/strong/a[text()="ActiveHero"]')->length===0,'Active listing links to its profile and is managed in Sell');
 gmUiCheck($dom->query('//section[@id="market-sell"]//button[contains(@class,"btn-danger") and contains(@class,"cp-market-withdraw")]')->length===1,'Manage listings withdrawal uses the red button');
 gmUiCheck($dom->query('//section[@id="market-history"]//td/strong[text()="SoldHero" or text()="OldHero"]')->length===2&&$dom->query('//section[@id="market-history"]//form')->length===0,'Completed and withdrawn sales belong to History without mutation controls');
 gmUiCheck($dom->query('//section[@id="market-sell"]//input[@name="market_action" and @value="cancel"]/../input[@name="market_tab" and @value="sell"]')->length===1,'Withdrawals return to Sell');
 $previews['market-history-activity']=gmUiCharacter('en',false,'history');
 $db->data['ZendaWeb_CHARACTER_MARKET_V2']=$savedListings;
 $_SESSION=['username'=>'Seller','userid'=>1];$_SERVER['REQUEST_METHOD']='GET';$_POST=[];$html=gmUiServices();$previews['admin-services']=$html;$dom=gmUiDom($html);
 gmUiCheck($dom->query('//details[@id="character-market-settings"]')->length===1,'Market uses native expandable details');
 gmUiCheck($dom->query('//details[@id="character-market-settings"]/following-sibling::details[@id="available-character-classes"]')->length===1,'Market appears before Available Classes');
 gmUiCheck($dom->query('//form//form')->length===0&&$dom->query('//form')->length===1,'Character services and market share one form without nesting');
 gmUiCheck($dom->query('//form[@id="character-services-form"]//details[@id="character-market-settings"]//input')->length===5&&$dom->query('//form[@id="character-services-form"]//select[@name="market_credit"]')->length===1,'Market fields belong to the main save form');
 gmUiCheck($dom->query('//button[@name="save_character"]')->length===1&&$dom->query('//button[@name="save_character_market"]')->length===0,'One save button applies all character and market settings');
 gmUiCheck($dom->query('//input[@name="allowed_classes[]" and @form="character-services-form"]')->length===2,'Available class choices retain their form owner');
 gmUiCheck($dom->query('//select[@name="market_credit"]/option[@value="credit:1"]')->length===1&&$dom->query('//select[@name="market_credit"]/option[@value="credit:2"]')->length===0,'Market configuration only offers account currencies');
 $characterSave=['save_character'=>'1'];
 foreach($dom->query('//form[@id="character-services-form"]//input | //form[@id="character-services-form"]//select') as $control){
  $name=$control->getAttribute('name');if($name==='')continue;
  if($control->tagName==='input'){
   if($control->getAttribute('type')==='checkbox'&&!$control->hasAttribute('checked'))continue;
   $value=$control->getAttribute('value');
  }else{$option=$dom->query('./option[@selected]',$control)->item(0)??$dom->query('./option',$control)->item(0);$value=$option?$option->getAttribute('value'):'';}
  if(substr($name,-2)==='[]')$characterSave[substr($name,0,-2)][]=$value;else $characterSave[$name]=$value;
 }
 $characterSave['clearpk_zen_cost']='54321';$characterSave['market_precio_min']='777';$characterSave['allowed_classes']=['16'];
 $before=file_get_contents(__PATH_MODULE_CONFIGS__.'marketchar.xml');$characterBefore=file_get_contents($temporary.'/characterpanel.json');
 foreach(['csrf','role','invalid-character','invalid-market','character-currency','missing-currency','mapping-unavailable','gateway-unavailable'] as $saveScenario){
  $_POST=$characterSave;$_SERVER['REQUEST_METHOD']='POST';$csrf=$saveScenario!=='csrf';$_SESSION['username']=$saveScenario==='role'?'Other':'Seller';
  if($saveScenario==='invalid-character')$_POST['clearpk_zen_cost']='invalid';
  if($saveScenario==='invalid-market')$_POST['market_precio_min']='invalid';
  if($saveScenario==='character-currency')$_POST['market_credit']='credit:2';
  if($saveScenario==='missing-currency'){$_POST['market_active']='1';$_POST['market_credit']='';}
  $sdkBefore=$gmSdkResolutions;
  $gmCurrencyUnavailable=$saveScenario==='gateway-unavailable';
  $currencyBefore=$db->data['ZendaWeb_CREDITS_CONFIG'];
  if($saveScenario==='mapping-unavailable')$db->data['ZendaWeb_CREDITS_CONFIG'][0]['config_credits_col']='MissingBalance';
  try{$failedSaveHtml=gmUiServices();$failedSaveDom=gmUiDom($failedSaveHtml);}
  finally{$db->data['ZendaWeb_CREDITS_CONFIG']=$currencyBefore;$gmCurrencyUnavailable=false;}
  if(in_array($saveScenario,['csrf','role'],true))gmUiCheck($gmSdkResolutions===$sdkBefore,'Rejected '.$saveScenario.' resolves no private SDK gateway');
  if($saveScenario==='gateway-unavailable')gmUiCheck(strpos($failedSaveHtml,'Private connection detail')===false&&strpos($failedSaveHtml,'Market currency directory is unavailable')!==false,'Unavailable SDK reports safe error without fallback or driver disclosure');
  gmUiCheck(file_get_contents(__PATH_MODULE_CONFIGS__.'marketchar.xml')===$before&&file_get_contents($temporary.'/characterpanel.json')===$characterBefore,'Combined save '.$saveScenario.' leaves both configurations unchanged');
  gmUiCheck($failedSaveDom->query('//*[@data-type="error"]')->length===1,'Combined save rejects '.$saveScenario.' with an error');
 }
 $_POST=[];$_SERVER['REQUEST_METHOD']='GET';$_SESSION['username']='Other';$sdkBefore=$gmSdkResolutions;
 $deniedServices=gmUiDom(gmUiServices());
 gmUiCheck($gmSdkResolutions===$sdkBefore&&$deniedServices->query('//form')->length===0,'Denied GET cannot resolve SDK or render private character settings');
 $servicesSource=file_get_contents($root.'/admincp/inc/player-services.php');
 gmUiCheck(strpos($servicesSource,'new \\WebEngine\\Backend\\Commerce\\CreditCurrencies')===false&&strpos($servicesSource,"class_exists('Connection')")===false&&strpos($servicesSource,'->commerce()')!==false&&strpos($servicesSource,'->currency(')!==false,'Character market settings use only SDK choices and inspection, without legacy connection fallback');
 $_POST=$characterSave;$_SERVER['REQUEST_METHOD']='POST';$csrf=true;$_SESSION['username']='Seller';$workingRepository=$repository;
 $repository=new GiftMarketConfigFailureFixture($workingRepository);
 try{$failedWriteDom=gmUiDom(gmUiServices());}finally{$repository=$workingRepository;}
 gmUiCheck(file_get_contents(__PATH_MODULE_CONFIGS__.'marketchar.xml')===$before&&file_get_contents($temporary.'/characterpanel.json')===$characterBefore&&$failedWriteDom->query('//*[@data-type="error"]')->length===1,'Failed configuration write leaves both sections unchanged and reports the failure');
 gmUiCheck(!glob(__PATH_MODULE_CONFIGS__.'.market-*'),'Failed combined save removes its staged XML file');
 $savedServicesDom=gmUiDom(gmUiServices());
 gmUiCheck($repository->json('characterpanel')['actions']['clearpk']['zen_cost']===54321&&$repository->json('characterpanel')['classchange']['allowed_classes']===[16]&&(int)$repository->xml('marketchar')['precio_min']===777,'One save persists character costs, available classes and market values');
 gmUiCheck($savedServicesDom->query('//*[@data-type="success"]')->length===1&&$savedServicesDom->query('//input[@name="market_precio_min" and @value="777"]')->length===1&&$savedServicesDom->query('//input[@name="clearpk_zen_cost" and @value="54321"]')->length===1,'Combined save confirms once and immediately renders both saved values');
 gmUiCheck(!glob(__PATH_MODULE_CONFIGS__.'.market-*'),'Combined save cleans its staged XML file');
 $_POST=[];$csrf=false;
 $_POST=['create_gift'=>'1','title'=>'<Campaign>','max_uses'=>'2','currency'=>'credit:1','currency_amount'=>'10'];$count=count($db->data['ZendaWeb_GIFT_CODES_V2']);gmUiAdmin();
 gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count,'Invalid gift admin CSRF does not create a code');
 $csrf=true;$_SESSION=['username'=>'Other','userid'=>3];gmUiAdmin();gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count,'Moderator cannot create gift codes');
 $_SESSION=['username'=>'Seller','userid'=>1];gmUiAdmin();gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count+1,'Owner can create configured gifts');
 $_POST=['save_gift_status'=>'1','active'=>'0','vip_require_offline'=>'0'];$html=gmUiAdmin();$dom=gmUiDom($html);
 gmUiCheck($repository->json('giftcode')['active']===false&&$dom->query('//select[@name="active"]/option[@value="0" and @selected]')->length===1,'Availability changes show the saved status immediately');
 gmUiCheck($repository->json('giftcode')['vip_require_offline']===false&&$dom->query('//select[@name="vip_require_offline"]/option[@value="0" and @selected]')->length===1,'VIP online permission saves and renders immediately');
 $savedGiftConfig=$repository->json('giftcode');$_POST['vip_require_offline']=['invalid'];gmUiAdmin();
 gmUiCheck($repository->json('giftcode')===$savedGiftConfig,'Malformed VIP online setting does not alter configuration');
 $_POST=[];$_SERVER['REQUEST_METHOD']='GET';$previews['admin-gifts']=gmUiAdmin();$dom=gmUiDom($previews['admin-gifts']);
 gmUiCheck($dom->query('//input[@name="code" and @minlength="8" and @maxlength="64"]')->length===1,'Gift administration supports bounded custom code entry');
 gmUiCheck($dom->query('//input[@type="datetime-local" and (@name="starts_at" or @name="expires_at")]')->length===2,'Gift administration renders both UTC availability dates');
 gmUiCheck($dom->query('//button[@name="create_gift"]')->length===1&&$dom->query('//h2[text()="Latest codes"]')->length===1,'Gift administration completes the form and catalog render');
 gmUiCheck($dom->query('//*[@data-type="error"]')->length===0,'Gift administration loads without a hidden caught rendering error');
 gmUiCheck($dom->query('//select[@name="vip_level"]/option[@value="2" and text()="Silver <VIP>"]')->length===1&&$dom->query('//select[@name="vip_level"]/option[@value="7" and text()="Royal VIP"]')->length===1,'VIP selection uses configured names and preserves numeric reward levels');
 gmUiCheck($dom->query('//input[@name="vip_level"]')->length===0,'VIP tier is selected rather than entered as a number');
 gmUiCheck($dom->query('//input[@name="currency_amount" and @min="0" and @value="0"]')->length===1,'No-currency gifts accept zero without native minimum validation');
 gmUiCheck($dom->query('//details//button[@name="delete_gift"]')->length===1&&$dom->query('//details//input[@name="confirm_delete" and @value="1"]')->length===1,'Code deletion has an explicit confirmation form');
 $_POST=['create_gift'=>'1','title'=>'Zen only','max_uses'=>'1','currency'=>'','currency_amount'=>'0','zen'=>'500','vip_days'=>'0'];$_SERVER['REQUEST_METHOD']='POST';$count=count($db->data['ZendaWeb_GIFT_CODES_V2']);gmUiAdmin();
 $zenGift=end($db->data['ZendaWeb_GIFT_CODES_V2']);
 gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count+1&&json_decode($zenGift['rewards'],true)===[['type'=>'zen','amount'=>500]],'Admin creates a Zen-only gift with no currency and zero currency amount');
 $_POST['currency']='credit:1';gmUiAdmin();gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count+1,'An explicitly selected currency still requires a positive amount');
 $_POST=['delete_gift'=>'1','code_id'=>(string)$zenGift['id'],'confirm_delete'=>'1'];$csrf=false;gmUiAdmin();gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count+1,'Invalid CSRF cannot delete a gift');
 $csrf=true;$_SESSION['username']='Other';gmUiAdmin();gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count+1,'Moderator cannot delete gift codes');
 $_SESSION['username']='Seller';unset($_POST['confirm_delete']);gmUiAdmin();gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count+1,'Deletion requires explicit confirmation');
 $_POST['confirm_delete']='1';gmUiAdmin();gmUiCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===$count,'Authorized confirmed deletion removes the selected gift');
 $_POST=[];$_SERVER['REQUEST_METHOD']='GET';
 if(($argv[2]??'')==='--browser-fixture'){
  $destination=$root.'/dev/artifacts/gift-market-preview-'.bin2hex(random_bytes(6));mkdir($destination);
  foreach($previews as $name=>$markup){
   $admin=strpos($name,'admin-')===0;$base='file:///'.str_replace('\\','/',$root).'/';$css=$admin?['admincp/css/style.min.css','admincp/css/components/shared.css','admincp/css/components/admin-configuration.css','admincp/css/components/admin-character-services.css','admincp/css/components/admin-palette.css']:['templates/'.$template.'/css/components/usercp-myaccount.css','templates/'.$template.'/css/characterpanel.css','templates/'.$template.'/css/character-picker.css','templates/'.$template.'/css/character-market.css','templates/'.$template.'/css/gift-code.css'];
   array_unshift($css,'templates/default/css/vendor/fontawesome/css/all.min.css');
   $assets='';foreach($css as $file)$assets.='<link rel="stylesheet" href="'.$base.$file.'">';
   $script='<script src="'.$base.($admin?'admincp/js/character-services.js':'templates/'.$template.'/js/characterpanel.js').'" defer></script>';
   if($name==='admin-gifts')$script.='<script src="'.$base.'admincp/js/giftcodes.js" defer></script>';
   $frame='<style>body{margin:0;padding:20px;box-sizing:border-box;background:#080f1b;color:#e1eaf5;font-family:Arial,sans-serif;--gb-text:#e1eaf5;--gb-muted:#95a6be;--gb-bg:#0a1323;--gb-panel:#101b2c;--gb-panel-2:#111d30;--gb-line:#293d56;--gb-cyan:#4ac7ff;--gb-blue:#3479da}.fixture-frame{max-width:1250px;margin:auto}a{color:#4ac7ff}.btn{display:inline-block;border:1px solid #3479da;color:white;background:#3479da;padding:10px;border-radius:5px;cursor:pointer}.form-control{box-sizing:border-box;padding:8px;border:1px solid #293d56;background:#101b2c;color:#e1eaf5;min-width:0}button,input,select{font:inherit}.sr-only{position:absolute;width:1px;height:1px;overflow:hidden}</style>';
   file_put_contents($destination.'/'.$name.'.html','<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'.$assets.$frame.'</head><body'.($admin?' class="admincp-compact"':'').'><main class="fixture-frame">'.$markup.'</main>'.$script.'</body></html>');
  }
  echo 'PREVIEW: '.str_replace('\\','/',$destination).PHP_EOL;
 }
 echo 'PASS: '.$checks.' '.$template.' gift / market controller, localization, forms and admin permission checks. Synthetic services only.'.PHP_EOL;
}finally{
 foreach(glob($temporary.'/modules/*') as $file)unlink($file);rmdir($temporary.'/modules');foreach(glob($temporary.'/*') as $file)unlink($file);rmdir($temporary);
}
