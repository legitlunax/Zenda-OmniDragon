<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/classes/class.vipshop.php';
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Commerce\VipPerks;

$checks=0;
function perkCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function perkReject(callable $operation,string $message):void{try{$operation();}catch(DomainException $error){perkCheck(true,$message);return;}throw new RuntimeException('Expected rejection: '.$message);}
function perkDom(string $html):DOMXPath{$document=new DOMDocument();libxml_use_internal_errors(true);$document->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>');libxml_clear_errors();return new DOMXPath($document);}
function perkRows(DOMXPath $dom,int $level):array{$rows=[];foreach($dom->query('//article[contains(concat(" ",normalize-space(@class)," ")," commerce-tier-'.$level.' ")]//span[contains(concat(" ",normalize-space(@class)," ")," commerce-perk-text ")]') as $row)$rows[]=$row->textContent;return $rows;}

perkCheck(VipPerks::fromText("  DailyVIP \r\n\r\nBattlePass\n +50% EXP ")==['DailyVIP','BattlePass','+50% EXP'],'Line endings and blank lines normalize without changing perk text.');
perkCheck(VipPerks::fromText('')===[]&&VipPerks::fromText(" \n\t ")===[],'An empty administrator field clears all perks.');
perkCheck(VipPerks::normalize([' DailyVIP ','','DailyVIP','Dailyvip','ArenaVIP & BossVIP'])===['DailyVIP','Dailyvip','ArenaVIP & BossVIP'],'Normalization preserves order and removes exact duplicates and blank rows.');
perkCheck(VipPerks::normalize(['Benefício ñ'])===['Benefício ñ'],'UTF-8 perk text is retained.');
foreach([[null],[true],[12],[[]],["bad\0text"],["bad\x1btext"],["two\nlines"],["\xff"]] as $invalid)perkReject(static function()use($invalid){VipPerks::normalize($invalid);},'Malformed perk entries are rejected.');
perkReject(static function(){VipPerks::fromText("\xff");},'Invalid UTF-8 pasted into the administrator field is rejected.');
perkCheck(count(VipPerks::normalize(array_map(static function($i){return 'Perk '.$i;},range(1,100))))===100,'One hundred distinct perks are supported.');
perkReject(static function(){VipPerks::normalize(array_map(static function($i){return 'Perk '.$i;},range(1,101)));},'Too many perks cannot be saved.');
perkCheck(VipPerks::normalize([str_repeat('a',500)])===[str_repeat('a',500)],'The maximum perk length is accepted.');
perkReject(static function(){VipPerks::normalize([str_repeat('a',501)]);},'Excessively long perk text is rejected.');
perkReject(static function(){VipPerks::normalize([str_repeat('ñ',251)]);},'UTF-8 length is bounded in bytes.');

$legacy='(DailyVIP) (BattlePass) (+50% EXP) (+30% DROP) (Access to maps ArenaVIP & BossVIP)';
$legacyPerks=['DailyVIP','BattlePass','+50% EXP','+30% DROP','Access to maps ArenaVIP & BossVIP'];
perkCheck(VipPerks::presentation(['description'=>$legacy])===['description'=>'','perks'=>$legacyPerks],'Existing parenthesized descriptions become individual perks.');
foreach(['Includes (DailyVIP)','(DailyVIP','DailyVIP)','(DailyVIP) (Buff (Bonus))'] as $description)perkCheck(VipPerks::presentation(['description'=>$description])===['description'=>$description,'perks'=>[]],'Mixed, unbalanced and nested parentheses remain ordinary prose.');
perkCheck(VipPerks::presentation(['description'=>'A VIP introduction.','perks'=>[' BattlePass ']])===['description'=>'A VIP introduction.','perks'=>['BattlePass']],'An introduction and explicit perks can coexist.');
perkCheck(VipPerks::presentation(['description'=>$legacy,'perks'=>[]])===['description'=>'','perks'=>[]],'Clearing explicit perks never resurrects legacy perks or duplicates their description.');
perkCheck(VipPerks::presentation(['description'=>$legacy,'perks'=>['New perk']])===['description'=>'','perks'=>['New perk']],'An explicit list replaces a legacy description.');
perkCheck(VipPerks::presentation([])===['description'=>'','perks'=>[]],'Missing presentation data has an empty default.');
perkReject(static function(){VipPerks::presentation(['perks'=>'one,two']);},'Explicit perks must be a list.');

// All files below are synthetic fixtures under dev; no real configuration or SQL is used.
$fixtureDirectory=__DIR__.'/runtime-vip-perks-'.bin2hex(random_bytes(6));
if(!mkdir($fixtureDirectory))throw new RuntimeException('Could not create isolated config fixture.');
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_CONFIGS__',$fixtureDirectory.'/');
define('__PATH_TEMPLATE_ROOT__',dirname(__DIR__,2).'/templates/default/');
define('__PATH_ADMINCP_INC__',dirname(__DIR__,2).'/admincp/inc/');
file_put_contents($fixtureDirectory.'/webengine.json',json_encode(['SQL_DB_NAME'=>'Fixture']));
$GLOBALS['perkConfiguration']=new \WebEngine\Backend\Config\Repository($fixtureDirectory);
function loadConfig($name){$path=__PATH_CONFIGS__.$name.'.json';return is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):[];}
function check_value($value){return $value!==null&&$value!=='';}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-only">';}
function csrf_validate(){return $GLOBALS['perkCsrf']??true;}
function isLoggedIn(){return true;}
function redirect(...$args){throw new RuntimeException('Unexpected fixture redirect.');}
function message($type,$message){$GLOBALS['perkMessages'][]=[$type,$message];}
function enabledisableCheckboxes($name,$value,$enabled,$disabled){echo '<input name="'.htmlspecialchars((string)$name,ENT_QUOTES,'UTF-8').'" value="'.($value?'1':'0').'">';}
class Connection{public static function Database($name){return new class{public function fetchAllOrFail($sql,$args=[]){if(strpos($sql,'ZendaWeb_CREDITS_CONFIG')===false)throw new RuntimeException('Unexpected fixture SQL.');return [];}};}}
class PerkFixtureShop extends VIPShop{
    public function currentVipStatus($username){return ['active'=>false,'level'=>0,'expire'=>0];}
    public function accountBalances($username){return ['wcoinc'=>0,'wcoinp'=>0,'goblinpoint'=>0,'ruud'=>0];}
    public function accountCurrencyLabels():array{return [];}
    public function canBuyVipLevel($username,$targetLevel){return true;}
    public function availableGateways(){return ['test'=>'Test (admin)'];}
    public function getUserOrders($userid,$limit=25){return [];}
    public function getAllOrders($limit=250){return [];}
}
class VoteShop{
    public function isActive(){return true;}
    public function shopTitle(){return 'Community Rewards';}
    public function pointsName(){return 'Vote Coins';}
    public function userPoints($userid){return 999;}
    public function voteSites($activeOnly=false){return [];}
    public function vipRewards(){return [
        ['code'=>'vote-bronze','name'=>'VIP Bronze reward','level'=>1,'active'=>true,'base_days'=>7,'base_cost'=>11,'description'=>'Old vote text'],
        ['code'=>'vote-silver','name'=>'VIP Silver reward','level'=>2,'active'=>true,'base_days'=>15,'base_cost'=>22],
        ['code'=>'vote-gold','name'=>'VIP Gold reward','level'=>3,'active'=>true,'base_days'=>30,'base_cost'=>33]
    ];}
    public function coinRewards(){return [];}
    public function vipDurations(){return [7,15,30];}
    public function coinMaxMultiplier(){return 1;}
    public function getUserVotes($userid,$limit){return [];}
    public function getUserRedemptions($userid,$limit){return [];}
    public function pointsReference(): string {return 'credit:1';}
    public function voteCooldownLeft(int $u, int $s): int {return 0;}
}
class PerkFixtureDiscord{
    public function state(int $userid,string $username):array{
        $GLOBALS['perkDiscordCalls'][]=[$userid,$username];
        if(!empty($GLOBALS['perkDiscordUnavailable']))throw new RuntimeException('Synthetic Discord state failure.');
        return ['enabled'=>true,'configured'=>true,'linked'=>false,'reward_points'=>50,'discord_username'=>'','display_name'=>'','profile_url'=>'','linked_at'=>0,'awarded_points'=>0];
    }
}
class PerkFixtureServices{
    private $storeGateway;
    private $rewardsGateway;
    public function get($service){
        if($service==='payments.shop')return $GLOBALS['perkShop'];
        if($service==='commerce.api'){
            if($this->storeGateway===null){
                $this->storeGateway=new \ZendaMod\CommerceCore\Api\StoreGateway(static function(){return $GLOBALS['perkShop'];});
                $this->rewardsGateway=new \ZendaMod\CommerceCore\Api\RewardsGateway(
                    static function(){return new VoteShop();},
                    static function(){return new class{public function state(...$args){return ['enabled'=>false];}};},
                    static function(){return new PerkFixtureDiscord();},
                    null,
                    $this->storeGateway
                );
            }
            return new class($this->storeGateway,$this->rewardsGateway){
                private $s;private $r;
                public function __construct($s,$r){$this->s=$s;$this->r=$r;}
                public function store(){return $this->s;}
                public function rewards(){return $this->r;}
            };
        }
        if($service==='social.rewards')return new class{public function state(...$args){return ['enabled'=>false];}};
        if($service==='discord.links')return new PerkFixtureDiscord();
        throw new RuntimeException('Unexpected fixture service.');
    }
}
class PerkFixtureLogger{
    public function error(string $reference,Throwable $error):void{$GLOBALS['perkLogErrors'][]=[$reference,$error->getMessage()];}
}
class PerkFixtureKernel{public function services(){return new PerkFixtureServices();}public function logger(){return new PerkFixtureLogger();}public function config(){return $GLOBALS['perkConfiguration'];}public function root(){return __PATH_CONFIGS__.'/missing-private-fixture';}}
function backend(){return new PerkFixtureKernel();}
function perkWrite(array $configuration):void{file_put_contents(__PATH_CONFIGS__.'vipshop.json',json_encode($configuration,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));}
function perkRender(string $module):string{$_POST=[];$_GET=[];$_SESSION=['userid'=>1,'username'=>'Fixture','language_display'=>'en'];$GLOBALS['perkMessages']=[];ob_start();require dirname(__DIR__,2).'/modules/usercp/'.$module.'.php';return ob_get_clean();}

$configuration=[
    'active'=>true,'shop_title'=>'Fixture store','currency'=>'USD','site_base_url'=>'https://fixture.invalid/','vip_durations'=>[7,15,30],
    'coins_max_multiplier'=>1,'vip_discounts'=>[],'coins_discounts'=>[],'coins'=>[
        ['code'=>'coins-wc','name'=>'WCoinC','credit_type'=>'wcoinc','active'=>false,'order'=>1,'amount'=>100,'price'=>1],
        ['code'=>'coins-wp','name'=>'WCoinP','credit_type'=>'wcoinp','active'=>false,'order'=>2,'amount'=>100,'price'=>1],
        ['code'=>'coins-gp','name'=>'GoblinPoint','credit_type'=>'goblinpoint','active'=>false,'order'=>3,'amount'=>100,'price'=>1],
        ['code'=>'coins-ruud','name'=>'Ruud','credit_type'=>'ruud','active'=>false,'order'=>4,'amount'=>100,'price'=>1]
    ],
    'gateways'=>['paypal'=>false,'mercadopago'=>false,'tebex'=>false,'test'=>true],
    'paypal_email'=>'fixture@example.invalid','paypal_client_id'=>'fixture-id','paypal_client_secret'=>'fixture-secret','paypal_webhook_id'=>'fixture-hook',
    'mercadopago_access_token'=>'fixture-token','mercadopago_public_key'=>'fixture-public',
    'vips'=>[
        ['code'=>'gold','name'=>'VIP Gold','level'=>3,'active'=>false,'order'=>3,'days'=>30,'price'=>6,'description'=>'Gold introduction.','perks'=>['Gold maps','A <script>literal</script> & bonus']],
        ['code'=>'bronze','name'=>'VIP Bronze','level'=>1,'active'=>true,'order'=>1,'days'=>30,'price'=>2,'description'=>$legacy],
        ['code'=>'silver','name'=>'VIP Silver','level'=>2,'active'=>true,'order'=>2,'days'=>30,'price'=>4,'description'=>'Silver introduction.','perks'=>['Silver perk']]
    ]
];
try{
    perkWrite($configuration);$GLOBALS['perkShop']=new PerkFixtureShop(new stdClass(),$configuration);$shop=$GLOBALS['perkShop'];
    perkCheck($shop->vipProducts()===[$configuration['vips'][1],$configuration['vips'][2]],'Presentation changes leave raw products, payment codes, prices and durations unchanged.');
    perkCheck($shop->vipPresentation(1)===['description'=>'','perks'=>$legacyPerks],'Store presentation reads legacy perks by level.');
    perkCheck($shop->vipPresentation(3)===['description'=>'Gold introduction.','perks'=>['Gold maps','A <script>literal</script> & bonus']],'Inactive store packages retain their VIP perks for vote rewards.');
    perkCheck($shop->vipPresentation(4)===['description'=>'','perks'=>[]],'Unknown VIP levels have no presentation.');
    $storeHtml=perkRender('vipshop');$store=perkDom($storeHtml);
    perkCheck(!$GLOBALS['perkMessages'],'The real store controller renders without synthetic service errors.');
    $GLOBALS['perkDiscordCalls']=[];$GLOBALS['perkLogErrors']=[];$GLOBALS['perkDiscordUnavailable']=false;
    $voteHtml=perkRender('voteshop');$vote=perkDom($voteHtml);
    perkCheck(!$GLOBALS['perkMessages'],'The real Community Rewards controller renders without synthetic service errors.');
    perkCheck($GLOBALS['perkDiscordCalls']===[[1,'Fixture']]&&!$GLOBALS['perkLogErrors'],'The controller reads configured Discord state for the authenticated fixture account without logging errors.');
    perkCheck($vote->query('//*[@data-vote-panel="discord"]//form[.//button[@name="submit_discord_link"] and .//input[@name="confirm_permanent" and @required] and .//input[@name="csrf_token"]]')->length===1,'Configured optional Discord state adds its protected consent form without altering exchange rewards.');
    foreach([1,2] as $level)perkCheck(perkRows($store,$level)===perkRows($vote,$level)&&count(perkRows($store,$level))>0,'Both controllers display identical ordered perks for VIP level '.$level.'.');
    perkCheck(perkRows($store,3)===[]&&perkRows($vote,3)===['Gold maps','A <script>literal</script> & bonus'],'A disabled store package can still describe its active vote reward.');
    perkCheck($vote->query('//script')->length===0,'The real Vote Exchange controller escapes malicious perk text.');
    perkCheck(strpos($voteHtml,'Gold introduction.')!==false&&strpos($voteHtml,'Old vote text')===false,'Vote descriptions share the current package introduction.');
    foreach([['vote-bronze',7,11],['vote-silver',15,22],['vote-gold',30,33]] as $reward)perkCheck($vote->query('//input[@name="product" and @value="'.$reward[0].'" and @data-days="'.$reward[1].'" and @data-base="'.$reward[2].'"]')->length===1,'Shared perks retain the independent vote reward code, duration and point cost.');
    $GLOBALS['perkDiscordUnavailable']=true;$unavailableVote=perkDom(perkRender('voteshop'));$GLOBALS['perkDiscordUnavailable']=false;
    perkCheck(!$GLOBALS['perkMessages']&&count($GLOBALS['perkLogErrors'])===1&&$GLOBALS['perkLogErrors'][0][1]==='Synthetic Discord state failure.','An actual optional Discord failure is recorded through the fixture logger and never becomes a page error.');
    perkCheck($unavailableVote->query('//*[@data-vote-panel="discord"]')->length===0&&perkRows($unavailableVote,3)===perkRows($vote,3),'Unavailable optional Discord state omits its disabled panel while existing VIP exchange perks stay intact.');

    // Render the real administrator page, then execute its real save operation on fixtures.
    usort($configuration['vips'],static function($a,$b){return $a['level']<=>$b['level'];});perkWrite($configuration);
    $_SESSION=['userid'=>1,'username'=>'Fixture'];$_POST=['submit_changes'=>null];$GLOBALS['perkMessages']=[];
    ob_start();require dirname(__DIR__,2).'/admincp/modules/vipshop.php';$adminHtml=ob_get_clean();$admin=perkDom($adminHtml);
    perkCheck($admin->query('//textarea[@name="vip_rows[0][perks]"]')->length===1&&$admin->query('//textarea[@name="vip_rows[1][perks]"]')->length===1&&$admin->query('//textarea[@name="vip_rows[2][perks]"]')->length===1,'AdminCP offers editable perk lists for every VIP package.');
    perkCheck($admin->query('//textarea[@name="vip_rows[0][perks]"]')->item(0)->textContent===implode("\n",$legacyPerks),'Legacy perks are editable as separate lines before migration.');
    perkCheck(strpos($adminHtml,'A &lt;script&gt;literal&lt;/script&gt; &amp; bonus')!==false,'AdminCP escapes configurable perk text.');
    perkCheck(strpos($adminHtml,'fixture-secret')===false&&strpos($adminHtml,'fixture-token')===false,'Existing PayPal and MercadoPago secrets never appear in administrator markup.');
    $post=['vipshop_form_complete'=>'1','setting_active'=>'1','setting_paypal_sandbox'=>'0','setting_mp_sandbox'=>'0','setting_title'=>'Fixture store','setting_currency'=>'USD','setting_coins_mult'=>1,'setting_site_base_url'=>'https://fixture.invalid/',
        'setting_paypal_email'=>$configuration['paypal_email'],'setting_paypal_client_id'=>$configuration['paypal_client_id'],'setting_paypal_secret'=>$configuration['paypal_client_secret'],'setting_paypal_webhook_id'=>$configuration['paypal_webhook_id'],
        'setting_mp_access_token'=>$configuration['mercadopago_access_token'],'setting_mp_public_key'=>$configuration['mercadopago_public_key'],'setting_gw_test'=>'1'];
    foreach($configuration['vips'] as $index=>$vip)$post['vip_rows'][$index]=array_replace($vip,['original_code'=>$vip['code'],'active'=>$vip['active']?'1':'0']);
    foreach($configuration['coins'] as $index=>$coin)$post['coin_rows'][$index]=array_replace($coin,['original_code'=>$coin['code'],'active'=>$coin['active']?'1':'0']);
    $post['vip_rows'][0]['perks']="First perk\r\n\r\nSecond perk\nThird perk";$post['vip_rows'][1]['perks']='';$post['vip_rows'][2]['perks']="Gold maps\nExtra benefit";
    $_SERVER['REQUEST_METHOD']='POST';$_POST=$post;vipshopSaveChanges();$saved=loadConfig('vipshop');
    perkCheck($saved['vips'][0]['perks']===['First perk','Second perk','Third perk'],'AdminCP saves additional perks in the selected order.');
    perkCheck($saved['vips'][1]['perks']===[],'AdminCP can remove every perk.');
    foreach(['paypal_email','paypal_client_id','paypal_client_secret','paypal_webhook_id','mercadopago_access_token','mercadopago_public_key'] as $field)perkCheck($saved[$field]===$configuration[$field],'Saving perks preserves the submitted existing payment configuration.');
    $post['vip_rows'][0]['perks']="Third perk\nFirst perk";$_POST=$post;vipshopSaveChanges();$saved=loadConfig('vipshop');perkCheck($saved['vips'][0]['perks']===['Third perk','First perk'],'AdminCP supports removing and reordering perks.');
    $before=file_get_contents(__PATH_CONFIGS__.'vipshop.json');$post['vip_rows'][0]['perks']=str_repeat('x',501);$_POST=$post;
    perkReject(static function(){vipshopSaveChanges();},'Invalid perk content aborts the real administrator save.');
    perkCheck(file_get_contents(__PATH_CONFIGS__.'vipshop.json')===$before,'Rejected perk content does not partially rewrite the configuration.');
    $GLOBALS['perkCsrf']=false;$_POST=$post;try{vipshopSaveChanges();throw new RuntimeException('Missing CSRF rejection.');}catch(Exception $error){perkCheck(strpos($error->getMessage(),'Invalid request token')!==false,'Invalid CSRF prevents administrator changes.');}
    perkCheck(file_get_contents(__PATH_CONFIGS__.'vipshop.json')===$before,'CSRF rejection leaves the configuration untouched.');$GLOBALS['perkCsrf']=true;
    $post['vip_rows'][0]['perks']='';unset($post['vip_rows'][2]['perks']);$_POST=$post;vipshopSaveChanges();$saved=loadConfig('vipshop');
    perkCheck($saved['vips'][2]['perks']===['Gold maps','Extra benefit'],'An omitted perk field preserves already configured perks.');
    perkCheck(VipPerks::presentation($saved['vips'][0])===['description'=>'','perks'=>[]],'A removed legacy list stays empty after an actual save and reload.');
    unset($saved['vips'][2]['perks']);$saved['vips'][2]['description']='(Older gold perk)';perkWrite($saved);
    $post['vip_rows'][2]['description']='(Older gold perk)';$_POST=$post;vipshopSaveChanges();$saved=loadConfig('vipshop');
    perkCheck(!array_key_exists('perks',$saved['vips'][2])&&VipPerks::presentation($saved['vips'][2])===['description'=>'','perks'=>['Older gold perk']],'An older administrator form without a perk field preserves unmigrated legacy descriptions.');
}finally{
    foreach(scandir($fixtureDirectory)?:[] as $fixtureFile)if($fixtureFile!=='.'&&$fixtureFile!=='..'&&is_file($fixtureDirectory.'/'.$fixtureFile))unlink($fixtureDirectory.'/'.$fixtureFile);
    rmdir($fixtureDirectory);
}
echo "PASS: $checks VIP perk normalization, controller and administrator checks. No real configuration or database writes.\n";
