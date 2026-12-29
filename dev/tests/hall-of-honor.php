<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
require_once dirname(__DIR__,2).'/includes/config/webengine.tables.php';
require_once dirname(__DIR__,2).'/includes/config/xteam.tables.php';
use WebEngine\Backend\Payments\HallOfHonor;
define('__BASE_URL__','http://localhost/fixture/');
$pdo=new PDO('sqlite::memory:');$db=new dB('','','','','',1,$pdo);
$pdo->exec('CREATE TABLE ZendaWeb_VIPSHOP_ORDERS(order_id INTEGER PRIMARY KEY,user_id INTEGER,price NUMERIC,currency TEXT,gateway TEXT,gateway_txn_id TEXT,status TEXT,delivered INTEGER,paid_at TEXT)');
$pdo->exec('CREATE TABLE MEMB_INFO(memb_guid INTEGER,memb___id TEXT)');
$pdo->exec('CREATE TABLE Character(AccountID TEXT,Name TEXT,Class INTEGER)');
$accounts=$pdo->prepare('INSERT INTO MEMB_INFO VALUES(?,?)');$characters=$pdo->prepare('INSERT INTO Character VALUES(?,?,?)');
foreach([1=>'zzprivate-alpha',2=>'zzPrivate-beta',3=>'zzprivate-empty',4=>'zzprivate-test',5=>'zzprivate-manual',6=>'zzprivate-pending',7=>'zzprivate-refunded',8=>'zzprivate-failed',9=>'zzprivate-unpaid',10=>'zzprivate-tie'] as $id=>$account)$accounts->execute([$id,$account]);
foreach([['zzprivate-alpha','AlphaOne',0],['zzprivate-alpha','AlphaTwo',16],['zzprivate-alpha','AlphaThree',32],['zzPrivate-beta','BetaOne',48],['zzPrivate-beta','BetaTwo',64],['zzprivate-tie','TieHero',0],['zzprivate-test','TestHero',0],['zzprivate-manual','ManualHero',0],['zzprivate-pending','PendingHero',0],['zzprivate-refunded','RefundHero',0],['zzprivate-failed','FailedHero',0],['zzprivate-unpaid','UnpaidHero',0]] as $row)$characters->execute($row);
$orders=$pdo->prepare('INSERT INTO ZendaWeb_VIPSHOP_ORDERS VALUES(?,?,?,?,?,?,?,?,?)');
$id=0;
$add=static function($buyer,$amount,$currency,$gateway,$txn,$status='paid',$delivered=1,$date='2026-09-02')use($orders,&$id){$orders->execute([++$id,$buyer,$amount,$currency,$gateway,$txn,$status,$delivered,$date]);};
$add(1,100,'USD','paypal','alpha-usd');$add(1,50,'EUR','tebex','alpha-eur');$add(1,10,'USD','mercadopago','alpha-mp');
$add(2,300,'USD','paypal','beta-verified');$add(2,100,'USD','paymentwall','beta-verified'); // Different providers have separate transaction namespaces.
$add(3,20,'USD','tebex','empty-verified');$add(3,9000,'USD','paypal','beta-verified'); // Old duplicate provider transaction must not count twice.
$add(4,9999,'USD','test','testfree');$add(5,9999,'USD','paypal','');$add(5,9999,'USD','paypal','   ');
$add(4,9999,'USD','paymentwall','t1234567890'); // Paymentwall sandbox purchases never count as contributions.
$add(4,9999,'USD','paymentwall','t:b1493096790'); // Test Pingback Tool references share the sandbox namespace.
$add(4,9999,'USD','xsolla','sandbox:18404:7001'); // Sandbox references never enter contribution rankings.
$add(4,9999,'USD','xsolla','unverified-reference');
$add(4,9999,'USD','stripe','test:cs_test_sandbox');
$add(4,9999,'USD','stripe','unverified-reference');
$add(6,9999,'USD','paypal','pending','pending',0);$add(7,9999,'USD','mercadopago','refund','refunded');$add(8,9999,'USD','paypal','failed','failed',0);
$add(9,9999,'USD','paypal','not-delivered','paid',0);$add(9,9999,'USD','paypal','not-dated','paid',1,null);$add(9,0,'USD','paypal','zero');
$add(10,210,'USD','paypal','tie','paid',1,'2026-09-01');$add(11,1,'USD','paymentwall','removed-account');
$config=['active'=>true,'base_currency'=>'USD','currency_rates'=>['USD'=>1,'EUR'=>2],'cache_seconds'=>60,'page_size'=>2];
$cache=__DIR__.'/runtime-honor-'.bin2hex(random_bytes(6)).'.cache';
$service=new HallOfHonor($db,$db,$config,$cache);$checks=0;
function honorCheck(bool $condition,string $message):void{global $checks;if(!$condition)throw new RuntimeException($message);++$checks;}
function config($name,$return=true){return 'en';}
function getPlayerClass($class){return 'Class '.$class;}
function getPlayerClassAvatar($class,$unused1,$unused2,$css){return '<img class="'.htmlspecialchars($css,ENT_QUOTES).'" alt="Class '.$class.'">';}
function message($type,$text){echo '<p>'.htmlspecialchars($text,ENT_QUOTES).'</p>';}
function backend(){global $service;return new class {public function services(){return new class {public function get($name){global $service;return $service;}};}public function logger(){return new class {public function error($id,$error){throw $error;}};}};}
try{
    $entries=$service->entries();
    honorCheck(count($entries)===5,'Every verified purchaser remains present, including no-character/deleted accounts');
    honorCheck($entries[0]['characters'][0]['name']==='BetaOne','Largest verified spend ranks first');
    honorCheck(count($entries[0]['characters'])===2,'All characters of the first account are present');
    honorCheck($entries[1]['characters'][0]['name']==='TieHero','Equal spend uses first verified purchase as stable tie breaker');
    honorCheck(count($entries[2]['characters'])===3,'All characters survive aggregation across purchases/currencies');
    honorCheck($entries[3]['characters']===[]&&$entries[4]['characters']===[],'No-character contributors use anonymous slots');
    $json=json_encode($entries);
    foreach(['zzprivate','user_id','account_name','price','currency','total','gateway','TestHero','ManualHero','PendingHero','RefundHero','FailedHero','UnpaidHero'] as $private)honorCheck(strpos($json,$private)===false,'Public projection excludes '.$private);
    honorCheck(strpos(file_get_contents($cache),'zzprivate')===false&&strpos(file_get_contents($cache),'"total"')===false,'Public cache stores no account names or financial totals');
    $add(1,1000,'USD','xsolla','live:18404:7002');honorCheck($service->entries()===$entries,'Requests share the sanitized snapshot during its short TTL');
    $freshConfig=$config;$freshConfig['cache_seconds']=0;$service=new HallOfHonor($db,$db,$freshConfig);$fresh=$service->entries();
    honorCheck($fresh[0]['characters'][0]['name']==='AlphaOne','New verified live Xsolla purchase updates order on refresh');
    $add(2,2000,'USD','stripe','live:cs_live_verified');
    honorCheck((new HallOfHonor($db,$db,$freshConfig))->entries()[0]['characters'][0]['name']==='BetaOne','Verified live Stripe contributions count while test sessions are excluded');
    $service=new HallOfHonor($db,$db,$config,$cache);
    $renderer=(new ReflectionClass(NewRankings::class))->newInstanceWithoutConstructor();
    $_GET=['honor_page'=>1];ob_start();$renderer->renderHallOfHonor();$html=ob_get_clean();
    honorCheck(strpos($html,'BetaOne')!==false&&strpos($html,'BetaTwo')!==false&&strpos($html,'TieHero')!==false,'Page includes all characters for displayed accounts');
    honorCheck(strpos($html,'zzprivate')===false&&strpos($html,'gateway')===false&&strpos($html,'400')===false,'Rendered HTML includes neither account names nor hidden amounts');
    honorCheck(strpos($html,'?honor_page=2')!==false,'Pagination makes all purchasers reachable');
    $_GET=['honor_page'=>2];ob_start();$renderer->renderHallOfHonor();$page2=ob_get_clean();honorCheck(strpos($page2,'AlphaThree')!==false&&strpos($page2,'#3')!==false&&strpos($page2,'#4')!==false,'Later pages preserve ranks and show every character');
    $disabled=$config;$disabled['active']=false;honorCheck((new HallOfHonor($db,$db,$disabled))->entries()===[],'Hall can be disabled by configuration');
    $add(1,1,'JPY','paypal','new-currency');
    try{(new HallOfHonor($db,$db,$freshConfig))->entries();throw new RuntimeException('Missing rate accepted');}catch(RuntimeException $error){honorCheck($error->getMessage()==='Hall of Honor currency conversion is not configured.','Unknown currency cannot silently distort ranking');}
    $pdo->exec('DELETE FROM ZendaWeb_VIPSHOP_ORDERS');honorCheck((new HallOfHonor($db,$db,$freshConfig))->entries()===[],'No verified purchases produces empty hall');
    echo "PASS: $checks Hall of Honor eligibility, ordering and privacy checks. No real payments or game writes.\n";
}finally{if(is_file($cache))unlink($cache);}
