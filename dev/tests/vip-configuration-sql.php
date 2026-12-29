<?php
/** CLI-only integration checks. All writes use disposable databases and configuration. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/classes/class.validator.php';
require_once $root.'/includes/classes/class.vipshop.php';
use WebEngine\Backend\Commerce\VipConfiguration;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Admin\PlayerEditor;
function check_value($value){return $value!==null&&$value!=='';}
$checks=0;
function vipCheck($ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
$configDirectory=sys_get_temp_dir().'/vip-config-'.bin2hex(random_bytes(6));mkdir($configDirectory);
define('__PATH_CONFIGS__',$configDirectory.'/');
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
function csrf_validate(){return $GLOBALS['vipFixtureCsrf']??true;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture">';}
function message($type,$message){$GLOBALS['vipFixtureMessages'][]=[$type,$message];}
function loadConfig($name){return [];}
function config($key,$return=false){return $key==='admins'?['FixtureOwner'=>100]:null;}
function backend(){return new class {
    public function omniversalSdk(){
        $unused=static function(){throw new LogicException('Unrelated SDK gateway resolved.');};
        $factory=static function(){return new \WebEngine\Backend\Omniversal\SchemaCatalog(static function($alias){return Connection::Database($alias);});};
        $vip=static function(){return new \WebEngine\Backend\Omniversal\VipSettings($GLOBALS['repository'],static function($alias){return Connection::Database($alias);});};
        return new \WebEngine\Backend\Omniversal\OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory,$vip);
    }
    public function config(){return $GLOBALS['repository'];}
    public function logger(){return new class {public function audit(...$args){}};}
};}
class Connection { public static function Database($alias){return $alias==='MuOnline'?$GLOBALS['db']:$GLOBALS['server'];} }
$settings=json_decode(file_get_contents($root.'/includes/config/webengine.json'),true,512,JSON_THROW_ON_ERROR);
$connect=static function(string $name)use($settings){
    $db=new dB($settings['SQL_DB_HOST'],$settings['SQL_DB_PORT'],$name,$settings['SQL_DB_USER'],$settings['SQL_DB_PASS'],$settings['SQL_PDO_DRIVER']);
    if($db->dead)throw new RuntimeException('Test database connection unavailable.');
    $db->db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);return $db;
};
$server=$connect($settings['SQL_DB_NAME']);$created=[];$db=null;$editor=null;$shop=null;
$game='VipTestGame_'.bin2hex(random_bytes(5));$accounts='VipTestAccounts_'.bin2hex(random_bytes(5));
try {
    vipCheck(VipConfiguration::resolve(['vip_table'=>'LegacyMembers'])['vip_table']==='LegacyMembers','Legacy mapping must remain the default.');
    foreach([['vip_table'=>'dbo.Members;DROP'],['vip_level_col'=>'memb___id'],['vip_database'=>'Other'],['vip_user_id'=>'character']] as $invalid) {
        try {VipConfiguration::resolve([],$invalid);throw new RuntimeException('Invalid mapping accepted.');}catch(DomainException $expected){++$checks;}
    }
    foreach([$game,$accounts] as $name){$server->db->exec('CREATE DATABASE ['.$name.']');$created[]=$name;}
    $db=$connect($game);
    $server->db->exec('USE ['.$accounts.']');
    $server->db->exec('CREATE SCHEMA rewards');
    $server->db->exec("CREATE TABLE dbo.MEMB_INFO(memb_guid int PRIMARY KEY,memb___id varchar(10) UNIQUE,mail_addr varchar(80),memb_name varchar(20),bloc_code int);
        INSERT INTO dbo.MEMB_INFO VALUES(42,'Player','player@example.invalid','Player',0);
        CREATE TABLE dbo.MEMB_STAT(memb___id varchar(10) PRIMARY KEY,ConnectStat int);
        INSERT INTO dbo.MEMB_STAT VALUES('Player',0);
        CREATE TABLE rewards.Members(UserKey int PRIMARY KEY,[Level] int NOT NULL,[Until] datetime NOT NULL);");
    $db->db->exec('CREATE TABLE dbo.Members(Owner varchar(10) PRIMARY KEY,Rank int NOT NULL,Expires datetime NOT NULL)');
    $web=['SQL_USE_2_DB'=>true,'SQL_DB_NAME'=>$game,'SQL_DB_2_NAME'=>$accounts];
    $mapping=['vip_database'=>'Me_MuOnline','vip_table'=>'rewards.Members','vip_id_col'=>'UserKey','vip_level_col'=>'Level','vip_expire_col'=>'Until','vip_user_id'=>'userid'];
    $repository=new WebEngine\Backend\Config\Repository(__PATH_CONFIGS__);$repository->save('vip',$mapping);
    $make=static function()use($db,$web){
        $shop=new VIPShop($db,['vip_table'=>'WrongLegacyTable','vips'=>[['level'=>1,'name'=>'Bronze','days'=>30,'price'=>1],['level'=>2,'name'=>'Silver','days'=>30,'price'=>2]]]);
        $property=(new ReflectionClass($shop))->getProperty('_currencies');$property->setAccessible(true);$property->setValue($shop,new CreditCurrencies($db,$web));
        return $shop;
    };
    $shop=$make();
    vipCheck($shop->currentVipStatus('Player')===null,'Missing membership must read as no VIP.');
    $editor=new PlayerEditor($db->db,$web,[],[],[]);
    $empty=$editor->group('vip','Player');
    $editor->save('Player','','vip',['vip_level'=>'1','vip_expiry'=>date('Y-m-d\TH:i',time()+86400)],$empty['version']);
    vipCheck($shop->currentVipStatus('Player')['level']===1,'Player manager must create missing membership records.');
    $db->query('DELETE FROM ['.$accounts.'].rewards.Members WHERE UserKey=?',[42]);
    $shop->deliverVip('Player',1,7);$first=$shop->currentVipStatus('Player');
    vipCheck($first['active']&&$first['level']===1,'Cross-database numeric-owner VIP grant failed.');
    $shop->deliverVip('Player',1,7);$renewed=$shop->currentVipStatus('Player');
    vipCheck(abs($renewed['expire']-$first['expire']-7*86400)<2,'Renewals must stack.');
    try {$db->transaction(function()use($shop){$shop->deliverVip('Player',2,30);throw new RuntimeException('Rollback fixture');});}catch(RuntimeException $expected){}
    vipCheck($shop->currentVipStatus('Player')===$renewed,'VIP reward must roll back with its surrounding transaction.');
    $shop->deliverVip('Player',2,7);
    try {$shop->deliverVip('Player',1,7);throw new LogicException('Downgrade accepted');}catch(Exception $expected){if($expected instanceof LogicException)throw $expected;++$checks;}
    $shop->grantVoteVip('Player',1,date('Y-m-d H:i:s',time()+86400));
    vipCheck($shop->currentVipStatus('Player')['level']===2,'Vote grants must not downgrade active VIP.');
    $editor=new PlayerEditor($db->db,$web,['vips'=>[['level'=>1,'name'=>'Bronze'],['level'=>2,'name'=>'Silver']]],[],[]);
    $state=$editor->group('vip','Player');
    vipCheck((int)$state['row']['UserKey']===42,'Player editor must resolve numeric owners and custom schema.');
    $editor->save('Player','','vip',['vip_level'=>'1','vip_expiry'=>date('Y-m-d\TH:i',time()+30*86400)],$state['version']);
    vipCheck($shop->currentVipStatus('Player')['level']===1,'Player VIP edits must use the central mapping.');
    $state=$editor->group('vip','Player');$editor->save('Player','','vip',['vip_level'=>'0','vip_expiry'=>''],$state['version']);
    vipCheck(!$shop->currentVipStatus('Player')['active'],'Player removal must accept an empty expiry.');
    $shop->deliverVip('Player',1,7);$shop->deliverVip('Player',0,0);
    vipCheck($shop->currentVipStatus('Player')['level']===0,'Shop removal must use the configured storage.');
    $repository->save('vip',['vip_database'=>'MuOnline','vip_table'=>'Members','vip_id_col'=>'Owner','vip_level_col'=>'Rank','vip_expire_col'=>'Expires','vip_user_id'=>'username']);
    $shop=$make();$shop->grantVoteVip('Player',1,date('Y-m-d H:i:s',time()+86400));
    vipCheck($shop->currentVipStatus('Player')['active'],'Username mapping and vote insertion must work.');
    $shop->deliverVip('Player',2,7);vipCheck($shop->currentVipStatus('Player')['level']===2,'Changed database mapping must apply to new requests.');
    $render=static function(array $post=[])use($root){
        $_SESSION=['username'=>'FixtureOwner'];$_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';
        $GLOBALS['vipFixtureMessages']=[];
        ob_start();require $root.'/admincp/modules/vipconfigs.php';return ob_get_clean();
    };
    $html=$render();vipCheck(strpos($html,'name="vip_version"')!==false&&strpos($html,'data-vip-config')!==false,'VIP mapping form must render its controls and version.');
    $current=VipConfiguration::resolve([]);$post=$current+['save_vip'=>'1','vip_version'=>hash('sha256',json_encode($current))];
    $GLOBALS['vipFixtureCsrf']=false;$render($post);
    vipCheck($GLOBALS['vipFixtureMessages'][0][0]==='error','Invalid CSRF must reject mapping saves.');
    $GLOBALS['vipFixtureCsrf']=true;$render(array_replace($post,['vip_level_col'=>'MissingColumn']));
    vipCheck($GLOBALS['vipFixtureMessages'][0][0]==='error'&&VipConfiguration::resolve([])===$current,'Unknown schema columns must not replace the mapping.');
    $render(array_replace($post,['vip_version'=>'stale']));
    vipCheck($GLOBALS['vipFixtureMessages'][0][0]==='error','Stale mapping forms must be rejected.');
    $render(array_replace($post,$mapping));
    vipCheck($GLOBALS['vipFixtureMessages'][0][0]==='success'&&VipConfiguration::resolve([])===$mapping,'Mapping form must validate and save cross-database settings.');
    echo 'PASS: '.$checks.' VIP mapping, delivery, rollback and player edit checks. No production account writes.'.PHP_EOL;
} finally {
    $editor=null;$shop=null;$db=null;
    $server->db->exec('USE [master]');
    foreach(array_reverse($created) as $name){$server->db->exec('ALTER DATABASE ['.$name.'] SET SINGLE_USER WITH ROLLBACK IMMEDIATE');$server->db->exec('DROP DATABASE ['.$name.']');}
    foreach(['vip.json','vip.json.lock'] as $file)if(is_file($configDirectory.'/'.$file))unlink($configDirectory.'/'.$file);
    rmdir($configDirectory);
}
