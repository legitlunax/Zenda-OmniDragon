<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
define('access','fixture');
define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_TEMPLATE_ROOT__',$root.'/templates/default/');
define('__PATH_TEMPLATE_IMG__',__BASE_URL__.'templates/default/img/');
require $root.'/includes/backend/autoload.php';
require $root.'/includes/config/xteam.tables.php';
foreach(['DATE'=>'Date','SRVNM'=>'Server','IP'=>'IP','STATE'=>'State'] as $key=>$value)define('_CLMN_CH_'.$key.'_',$value);

use WebEngine\Backend\Account\Dashboard;
use WebEngine\Backend\Config\Repository;

final class DashboardAccountsFixture {
    public $row, $online=true, $connection, $calls=[];
    public function __construct(){
        $this->row=[_CLMN_MEMBID_=>42,_CLMN_USERNM_=>'Fixture',_CLMN_EMAIL_=>'fixture@example.invalid',_CLMN_BLOCCODE_=>0,
            _CLMN_PASSWD_=>'password-secret',_CLMN_SNONUMBER_=>'serial-secret','reg_date'=>'2026-01-01 10:00:00'];
        $this->connection=['ConnectTM'=>'2026-10-01 08:30:00','DisConnectTM'=>'2026-10-01 12:00:00',_CLMN_MS_GS_=>'Fixture server',_CLMN_MS_IP_=>'192.0.2.10'];
    }
    public function accountInformation($id){$this->calls[]=['account',$id];return $this->row;}
    public function accountOnline($name){$this->calls[]=['online',$name];return $this->online;}
    public function accountMembStat($name){$this->calls[]=['connection',$name];return $this->connection;}
}
final class DashboardShopFixture {
    public $vip, $balances=['wcoinc'=>1234,'wcoinp'=>300,'goblinpoint'=>50,'ruud'=>99], $orders=[], $fail=[], $calls=[];
    public function __construct(){
        $this->vip=['level'=>3,'expire'=>time()+864000,'active'=>true];
        $base=['price'=>3.00,'currency'=>'USD','gateway'=>'mercadopago','created_at'=>'2026-10-01 10:00:00','transaction_id'=>'transaction-secret'];
        $this->orders=[
            $base+['order_id'=>11,'product_name'=>'VIP Gold','status'=>'paid','delivered'=>1,'order_token'=>str_repeat('b',64)],
            $base+['order_id'=>12,'product_name'=>'WCoinP package','status'=>'paid','delivered'=>0,'order_token'=>str_repeat('c',64)],
            $base+['order_id'=>13,'product_name'=>'Pending package','status'=>'pending','delivered'=>0,'order_token'=>str_repeat('a',64)],
            $base+['order_id'=>14,'product_name'=>'Invalid token','status'=>'pending','delivered'=>0,'order_token'=>'javascript:invalid'],
            $base+['order_id'=>15,'product_name'=>'Already delivered','status'=>'pending','delivered'=>1,'order_token'=>str_repeat('d',64)]
        ];
    }
    private function result($section,$value){if(in_array($section,$this->fail,true))throw new RuntimeException('fixture-read-failure');return $value;}
    public function currentVipStatus($name){$this->calls[]=['vip',$name];return $this->result('vip',$this->vip);}
    public function accountBalances($name){$this->calls[]=['balances',$name];return $this->result('balances',$this->balances);}
    public function getUserOrders($id,$limit){$this->calls[]=['orders',$id,$limit];return $this->result('orders',$this->orders);}
}
final class DashboardCreditsFixture {
    public $id, $identifier, $calls=[], $fail=false, $hiddenDisplay=0;
    public function showConfigs(){
        $base=['config_display'=>1,'config_user_col_id'=>'username'];
        return [
            $base+['config_id'=>1,'config_title'=>'WCoinP'],
            $base+['config_id'=>2,'config_title'=>'Web Credits'],
            ['config_id'=>3,'config_title'=>'Zenda Points','config_display'=>$this->hiddenDisplay,'config_user_col_id'=>'username'],
            ['config_id'=>4,'config_title'=>'Character Credits','config_display'=>1,'config_user_col_id'=>'character'],
            ['config_id'=>5,'config_title'=>'Email Credits','config_display'=>1,'config_user_col_id'=>'email'],
            ['config_id'=>6,'config_title'=>'ID Credits','config_display'=>1,'config_user_col_id'=>'userid'],
            $base+['config_id'=>7,'config_title'=>'Web Credits']
        ];
    }
    public function setConfigId($id){$this->id=$id;}
    public function setIdentifier($identifier){$this->identifier=$identifier;}
    public function getCredits(){$this->calls[$this->id]=$this->identifier;if($this->fail)throw new RuntimeException('fixture-credit-failure');return 150;}
}
final class DashboardVotesFixture {
    public $calls=[];
    public function pointsName(){return 'Vote Points';}
    public function userPoints($id){$this->calls[]=$id;return 17;}
}

$display=json_decode(json_encode(simplexml_load_file($root.'/includes/config/modules/usercp.myaccount.xml')),true);
$features=array_fill_keys(['password','email','shop','vote','support','characters'],true);
$accounts=new DashboardAccountsFixture();$shop=new DashboardShopFixture();$credits=new DashboardCreditsFixture();$votes=new DashboardVotesFixture();
$factoryCalls=0;$historyCalls=[];$history=null;
$service=new Dashboard($accounts,function()use($shop,&$factoryCalls){++$factoryCalls;return $shop;},function()use($credits){return $credits;},function()use($votes){return $votes;},function($username)use(&$historyCalls,&$history){$historyCalls[]=$username;return $history;});
$checks=0;
function dashboardCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
function dashboardReject(callable $read,string $label):void{try{$read();}catch(DomainException $error){dashboardCheck(true,$label);return;}dashboardCheck(false,$label);}

$data=$service->read(42,'fixture',$display,$features,'192.0.2.20');
dashboardCheck($data['username']==='Fixture'&&$data['email']==='fixture@example.invalid'&&$data['id']===42,'Authenticated account identity is preserved');
dashboardCheck($accounts->calls[0]===['account',42],'Account lookup uses the authenticated ID');
dashboardCheck($data['created']===strtotime('2026-01-01 10:00:00'),'Real registration date is shown');
dashboardCheck($data['online']===true&&$data['connection']['server']==='Fixture server','Game connection data is read separately from website login');
dashboardCheck($historyCalls===['fixture']&&$data['history']===null,'Unsupported game history is optional');
dashboardCheck($data['website_ip']==='192.0.2.20','Current website IP is validated');
dashboardCheck($data['vip']['active']===true&&$data['vip']['level']===3,'Current VIP mapping is retained');
dashboardCheck(in_array(['orders',42,5],$shop->calls,true),'Recent purchases are read for this user only, with a five-order limit');
$wallet=array_column($data['wallet'],'value','name');
dashboardCheck($wallet['WCoinP']===150.0&&$wallet['Web Credits']===150.0,'Wallet names and balances come from Credits Configurations');
dashboardCheck(!isset($wallet['Ruud'])&&!isset($wallet['Zenda Points'])&&!isset($wallet['Character Credits']),'Hidden and character-only balances are excluded');
dashboardCheck(count(array_filter(array_column($data['wallet'],'name'),static function($name){return $name==='Web Credits';}))===2,'Distinct configured currencies retain their separate balances even with the same title');
dashboardCheck($credits->calls===[1=>'Fixture',2=>'Fixture',5=>'fixture@example.invalid',6=>42,7=>'Fixture'],'Credits use their configured account identifier');
dashboardCheck($data['vote']===null&&$votes->calls===[],'Vote features do not add balances outside Credits Configurations');
$legacyDisplay=array_merge($display,array_fill_keys(['show_wcoinc','show_wcoinp','show_goblinpoint','show_ruud'],1));
dashboardCheck($service->read(42,'Fixture',$legacyDisplay,$features)['wallet']===$data['wallet'],'Legacy currency toggles cannot bypass configured display flags');
$credits->hiddenDisplay=1;
dashboardCheck(in_array('Zenda Points',array_column($service->read(42,'Fixture',$display,$features)['wallet'],'name'),true),'Enabling a configured currency makes it visible');
$credits->hiddenDisplay=0;
$hidden=$service->read(42,'Fixture',array_merge($legacyDisplay,['show_credits'=>0]),$features);
dashboardCheck($hidden['wallet']===[]&&$hidden['vote']===null,'Hiding configured credits hides all wallet balances even when vote and legacy toggles are enabled');
dashboardCheck($data['orders'][1]['name']==='WCoinP package','Historical purchase names are preserved');
dashboardCheck($data['orders'][2]['resume']===str_repeat('a',64),'An undelivered pending purchase can be resumed');
foreach([0,1,3,4] as $index)dashboardCheck($data['orders'][$index]['resume']===null,'Paid, delivered and malformed checkouts have no resume token');
$serialized=json_encode($data);
foreach(['password-secret','serial-secret','transaction-secret',str_repeat('b',64),str_repeat('c',64),str_repeat('d',64)] as $secret)dashboardCheck(strpos($serialized,$secret)===false,'Private account and provider secrets are not returned');

dashboardReject(function()use($service,$display,$features){$service->read(0,'Fixture',$display,$features);},'Invalid account ID is rejected');
dashboardReject(function()use($service,$display,$features){$service->read(42,'SomeoneElse',$display,$features);},'Another account username is rejected');
$accounts->row[_CLMN_MEMBID_]=99;
dashboardReject(function()use($service,$display,$features){$service->read(42,'Fixture',$display,$features);},'An inconsistent account ID is rejected');
$accounts->row=null;
dashboardReject(function()use($service,$display,$features){$service->read(42,'Fixture',$display,$features);},'Deleted or missing accounts are rejected');
$accounts=new DashboardAccountsFixture();
$service=new Dashboard($accounts,function()use($shop,&$factoryCalls){++$factoryCalls;return $shop;},function()use($credits){return $credits;},function()use($votes){return $votes;},function()use(&$history){return $history;});
$factoryCalls=0;
$minimal=$service->read(42,'Fixture',[],[],'bad-ip');
dashboardCheck($factoryCalls===0&&count($accounts->calls)===1,'Disabled data sections do not invoke game, history, shop or wallet readers');
dashboardCheck($minimal['website_ip']===null&&$minimal['wallet']===[]&&$minimal['orders']===null&&$minimal['vote']===null,'Disabled sections and invalid IP remain empty');
$shop->fail=['orders'];$credits->fail=true;
$unavailable=$service->read(42,'Fixture',$display,$features);
dashboardCheck($unavailable['wallet'][0]['value']===null&&$unavailable['orders']===null,'A failed query retains null in the read model without inventing stored balances or purchase history');
dashboardCheck(in_array('credit_balance',$unavailable['unavailable'],true)&&in_array('orders',$unavailable['unavailable'],true),'Partial failures are visible without losing account identity');
$shop->fail=[];$credits->fail=false;$shop->vip=['level'=>3,'expire'=>time()-3600,'active'=>false];
unset($accounts->row['reg_date']);$accounts->connection=null;
$expired=$service->read(42,'Fixture',$display,$features);
dashboardCheck($expired['created']===null&&$expired['connection']===null,'Unrecorded registration and connection dates are not invented');
$history=[['Date'=>'2026-10-01 08:30:00','Server'=>'Fixture history','IP'=>'192.0.2.10','State'=>'1','extra'=>'history-secret']];
$withHistory=$service->read(42,'Fixture',$display,$features);
dashboardCheck($withHistory['history'][0]['server']==='Fixture history'&&strpos(json_encode($withHistory),'history-secret')===false,'Supported history returns its display fields only');

function renderDashboard(array $dashboard,string $locale='en'):DOMXPath{
    global $root;
    $_SESSION=['language_display'=>$locale];
    ob_start();require $root.'/templates/default/inc/account/helpers.php';require $root.'/templates/default/inc/account/dashboard.php';$markup=ob_get_clean();
    $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$markup);libxml_clear_errors();return new DOMXPath($doc);
}
$view=renderDashboard($data);
dashboardCheck(strpos($view->document->textContent,'Zenda Points')===false&&strpos($view->document->textContent,'Vote Points')===false,'Rendered wallet excludes disabled and unconfigured currencies');
dashboardCheck($view->query('//section[@class="account-overview"]')->length===1,'The account overview renders');
dashboardCheck($view->query('//dd[text()="fixture@example.invalid"]')->length===1,'Account email appears in account information');
dashboardCheck($view->query('//img[contains(@src,"account/")]')->length===1&&$view->query('//section[contains(@class,"ma-security")]|//aside[@class="ma-side-column"]')->length===0,'VIP artwork remains while the duplicate hero and account security sidebar are removed');
dashboardCheck($view->query('//div[@class="ma-action-grid"]/a')->length===3,'Account actions contain only password, email and sign out when all features are enabled');
dashboardCheck($view->query('//a[contains(@href,"profile/player")]|//*[contains(@class,"char-card")]|//img[contains(@src,"avatar")]')->length===0,'Character lists, statistics and avatars are absent');
foreach(['mypassword','myemail'] as $route)dashboardCheck($view->query('//div[@class="ma-action-grid"]/a[@href="'.__BASE_URL__.'usercp/'.$route.'/"]')->length===1,'Account action opens '.$route);
foreach(['vipshop','voteshop','supporttickets','character'] as $route)dashboardCheck($view->query('//div[@class="ma-action-grid"]/a[@href="'.__BASE_URL__.'usercp/'.$route.'/"]')->length===0,'Account actions exclude '.$route);
dashboardCheck($view->query('//section[contains(@class,"ma-membership")]')->length===1&&$view->query('//section[contains(@class,"ma-membership")]//a')->length===0,'VIP membership and remaining time remain visible without a Manage membership button');
dashboardCheck($view->query('//a[@href="'.__BASE_URL__.'logout/"]')->length===1,'Manual sign out is available');
dashboardCheck($view->query('//a[contains(@href,"vipshop/pay/") or contains(@href,"#commerce-history")]')->length===0&&strpos($view->document->textContent,'Recent purchases')===false,'Recent purchases and checkout links are absent from MyAccount');
dashboardCheck($view->query('//dl[@class="ma-connection"]')->length===0&&strpos($view->document->textContent,'Connection activity')===false,'Connection activity is absent from MyAccount even when enabled');
dashboardCheck($view->query('//style|//*[@style]|//script|//form')->length===0,'Overview needs no inline styling, scripts or mutation forms');
$view=renderDashboard($expired);
dashboardCheck(strpos($view->document->textContent,'Membership expired')!==false&&strpos($view->document->textContent,'VIP Gold')===false,'Expired VIP is correctly shown without removed historical purchases');
dashboardCheck($view->query('//div[@class="ma-membership-body"]//strong[text()="VIP Gold"]')->length===0,'Expired VIP is not presented as an active Gold membership');
$view=renderDashboard($unavailable);
dashboardCheck($view->query('//*[@role="status"]')->length===1&&$view->query('//div[@class="ma-balance"]/strong[text()="0"]')->length===count($data['wallet']),'Missing balance data displays zero while retaining the partial-failure notice');
$missingBalances=$data;$missingBalances['wallet'][0]['value']=null;$missingBalances['wallet'][1]['value']=0;
$view=renderDashboard($missingBalances);
dashboardCheck($view->query('//div[@class="ma-balance"]/strong[text()="0"]')->length===2&&$view->query('//div[@class="ma-balance"]/strong[text()="150"]')->length===count($data['wallet'])-2,'Missing CashShop values and genuine zero balances display zero without changing populated balances');
$view=renderDashboard($minimal);
dashboardCheck($view->query('//a')->length===1&&$view->query('//section[contains(@class,"ma-membership")]|//table')->length===0,'Disabled features hide their actions and information');
foreach(['es'=>'Mi cuenta','pt'=>'Minha conta'] as $locale=>$title){$view=renderDashboard($data,$locale);dashboardCheck($view->query('//h1[text()="'.$title.'"]')->length===1,'Dashboard is translated for '.$locale);dashboardCheck(strpos($view->document->textContent,'próxima aventura')!==false,'UTF-8 accents render for '.$locale);}
$malicious=$data;$malicious['email']='"><script>alert(1)</script>';$malicious['orders'][0]['name']='<img src=x onerror=alert(1)>';
$view=renderDashboard($malicious);
dashboardCheck($view->query('//script|//*[@onerror]')->length===0,'Account and product strings cannot inject markup');

// Render the real controller with real feature configuration and a read-only service.
// The account-action contract: only fully described, reachable actions are exposed.
$contractActions=static function(array $actions,array $routes):array{
    return (new \WebEngine\Backend\PublicSite\Presentation(
        ['account_actions'=>$actions,'account_routes'=>$routes],[]))->accountActions();
};
$contractThrows=static function(callable $read,string $label):void{
    try{$read();}catch(RuntimeException $error){dashboardCheck(true,$label);return;}dashboardCheck(false,$label);
};
$described=['label'=>'password','hint'=>'passwordHint','icon'=>'fa-key'];
dashboardCheck($contractActions(['password'=>$described],['password'=>'usercp/mypassword/'])==['password'=>['password','passwordHint','fa-key']],
    'A fully described action with a destination is exposed');
dashboardCheck($contractActions(['password'=>[]],['password'=>''])===[],
    'An action that is not offered is skipped instead of breaking the dashboard');
dashboardCheck($contractActions(['password'=>[]],['password'=>'usercp/mypassword/'])===[],
    'An action that is not offered is skipped even when a destination is configured');
$contractThrows(static function()use($contractActions,$described){
    $contractActions(['password'=>['label'=>'password','hint'=>'passwordHint']],['password'=>'usercp/mypassword/']);
},'A half-applied action descriptor is rejected');
$contractThrows(static function()use($contractActions,$described){
    $contractActions(['password'=>['label'=>'','hint'=>'passwordHint','icon'=>'fa-key']],['password'=>'usercp/mypassword/']);
},'An action descriptor with an empty field is rejected');
$contractThrows(static function()use($contractActions,$described){
    $contractActions(['password'=>'not-a-descriptor'],['password'=>'usercp/mypassword/']);
},'An action descriptor that is not an object is rejected');
$contractThrows(static function()use($contractActions,$described){
    $contractActions(['password'=>$described],['password'=>'']);
},'A described action without a destination is rejected instead of linking to the site root');
$contractThrows(static function()use($contractActions,$described){
    $contractActions(['password'=>$described],[]);
},'A described action without a configured route is rejected');
$realPresentation=\WebEngine\Backend\PublicSite\Presentation::instance();
$realActions=$realPresentation->accountActions();
dashboardCheck(array_keys($realActions)===['password','email','logout'],'The deployed configuration exposes the password, email and sign-out actions');
$realRoutes=$realPresentation->accountRoutes();
dashboardCheck(array_keys($realActions)===array_keys(array_intersect_key($realActions,$realRoutes)),'Every exposed action has a configured destination');
foreach($realActions as $key=>$action)dashboardCheck($realRoutes[$key]!=='','The '.$key.' action opens a real destination');

final class DashboardBackendFixture {
    public $repository,$dashboardService;
    public function config(){return $this->repository;}
    public function services(){return $this;}
    public function get($name){
        if($name==='account.dashboard')return $this->dashboardService;
        if($name==='legacy.character_panel')return new class{
            public function config(){return ['active'=>true,'actions'=>[]];}
            public function characters($u){return [];}
            public function creditNames(){return [];}
        };
        if($name==='commerce.api')return new class{
            public function giftCodes(){return new class{public function characters($u){return [];}};}
        };
        throw new RuntimeException('Unexpected service: '.$name);
    }
}
function isLoggedIn(){global $loggedIn;return $loggedIn;}
function backend(){global $fixtureBackend;return $fixtureBackend;}
function mconfig($key){global $display;return $display[$key]??null;}
function redirect($mode,$target){global $redirects;$redirects[]=$target;}
function lang($key,$return=false){return $key;}
function message($type,$text){echo '<p data-fixture-message>'.$type.':'.$text.'</p>';}
$fixtureBackend=new DashboardBackendFixture();$fixtureBackend->repository=new Repository($root.'/includes/config');$fixtureBackend->dashboardService=$service;
$loggedIn=true;$_SESSION=['userid'=>42,'username'=>'Fixture','language_display'=>'en'];$_SERVER['REMOTE_ADDR']='192.0.2.20';
ob_start();require $root.'/modules/usercp/myaccount.php';$markup=ob_get_clean();

dashboardCheck(strpos($markup,'account-overview')!==false&&strpos($markup,'data-fixture-message')===false,'Real controller integrates the dashboard service');
foreach(['mypassword','myemail'] as $route)dashboardCheck(strpos($markup,'usercp/'.$route.'/')!==false,'Real module configuration keeps '.$route.' available');
$loggedIn=false;$redirects=[];ob_start();require $root.'/modules/usercp/myaccount.php';$markup=ob_get_clean();

dashboardCheck($redirects===['login']&&$markup==='','Anonymous MyAccount visits redirect before reading private information');
$loggedIn=true;$redirects=[];ob_start();require $root.'/modules/myaccount.php';$markup=ob_get_clean();
dashboardCheck($redirects===['usercp/myaccount/']&&$markup==='','The duplicate account route uses the maintained overview');

foreach(['account-crest','vip-medallion','security-seal'] as $asset){
    $doc=new DOMDocument();dashboardCheck($doc->load($root.'/templates/default/img/account/'.$asset.'.svg'),'Asset is valid SVG: '.$asset);
    dashboardCheck($doc->getElementsByTagName('script')->length===0&&$doc->getElementsByTagName('style')->length===0,'Artwork is static and contains no embedded CSS or scripts: '.$asset);
}

// Render and validate the admin form without touching saved configuration.
function admincp_base($module=''){return __BASE_URL__.'admincp/?module='.$module;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture">';}
function loadModuleConfigs($name){}
function enabledisableCheckboxes($name,$value,$enabled,$disabled){echo '<input name="'.$name.'" value="'.(int)$value.'">';}
$_POST=[];
ob_start();require $root.'/admincp/modules/mconfig/myaccount.php';$adminMarkup=ob_get_clean();
dashboardCheck(strpos($adminMarkup,'Account Currency Visibility')===false&&strpos($adminMarkup,'setting_5')===false,'Admin form removes fixed currency visibility settings');
dashboardCheck(strpos($adminMarkup,'Configured Credits')!==false&&strpos($adminMarkup,'?module=creditsconfigs')!==false,'Admin form retains the configured credits control and configuration link');
$post=[];foreach([1,2,3,4,9,10,11] as $index)$post['setting_'.$index]='1';
$validated=admincp_validate_module_post('myaccount',$post,$display);
dashboardCheck($validated===$post,'My Account settings validate without removed currency fields');

echo "PASS: $checks account dashboard checks. Synthetic accounts only; no database, payment or game writes.\n";
