<?php
/** CLI only: native delivery into a disposable SQL database, never real accounts. */
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root=dirname(__DIR__, 2);
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/classes/class.validator.php';
require_once $root.'/includes/classes/class.vipshop.php';
define('ZendaWeb_VIPSHOP_ORDERS','Orders');
define('__PATH_LOGS__',sys_get_temp_dir().DIRECTORY_SEPARATOR);
define('WEBENGINE_DATABASE_ERRORLOG',__PATH_LOGS__.'tebex-test-db.log');
function check_value($v) { return isset($v) && $v!=='' && $v!==array(); }
$checks=0;
function verifyDelivery($ok,$name) { global $checks; if(!$ok) throw new Exception('FAIL: '.$name); $checks++; echo 'PASS: '.$name.PHP_EOL; }
$c=json_decode(file_get_contents($root.'/includes/config/webengine.json'),true);
$server=new dB($c['SQL_DB_HOST'],$c['SQL_DB_PORT'],$c['SQL_DB_NAME'],$c['SQL_DB_USER'],$c['SQL_DB_PASS'],$c['SQL_PDO_DRIVER']);
if($server->dead) throw new Exception('SQL connection failed');
$name='TebexDeliveryTest_'.bin2hex(random_bytes(5)); $created=false; $db=null;
try {
    $server->db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $server->db->exec('CREATE DATABASE ['.$name.']'); $created=true;
    $server->db->exec('SELECT TOP 0 * INTO ['.$name.'].dbo.Orders FROM dbo.ZendaWeb_VIPSHOP_ORDERS');
    $db=new dB($c['SQL_DB_HOST'],$c['SQL_DB_PORT'],$name,$c['SQL_DB_USER'],$c['SQL_DB_PASS'],$c['SQL_PDO_DRIVER']);
    if($db->dead) throw new Exception('Test SQL connection failed');
    $db->db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $db->db->exec("CREATE TABLE Coins (AccountID varchar(20) PRIMARY KEY,WCoinC int,WCoinP int,GoblinPoint int,Ruud int);
        CREATE TABLE Members (memb___id varchar(20) PRIMARY KEY,AccountLevel int,AccountExpireDate datetime);
        INSERT INTO Members VALUES ('testplayer',0,'19000101');");
    $config=array('cashshop_table'=>'Coins','vip_table'=>'Members');
    $r=new ReflectionClass(VIPShop::class); $shop=$r->newInstanceWithoutConstructor();
    foreach(array('_config'=>$config,'_dbMuOnline'=>$db)as $field=>$value) { $p=$r->getProperty($field); $p->setAccessible(true); $p->setValue($shop,$value); }
    $make=function($type,$currency='wcoinc')use($db){
        $token=bin2hex(random_bytes(32)); $key=bin2hex(random_bytes(32));
        $binding=json_encode(array('package_id'=>'123','key'=>$key,'identity_mode'=>'username'));
        $db->query("INSERT INTO Orders (order_token,user_id,username,product_code,product_type,product_name,credits_type,credits_amount,vip_level,vip_days,price,currency,gateway,status,delivered,created_at,tebex_binding) VALUES (?,1,'testplayer','test',?,'Test',?,1000,3,30,1,'USD','tebex','pending',0,GETDATE(),?)",array($token,$type,$currency,$binding));
        $event=array('type'=>'payment.completed','subject'=>array('transaction_id'=>'tbx-'.$token,'status'=>array('id'=>1),'payment_sequence'=>'oneoff','custom'=>array('vipshop_order'=>$token,'vipshop_key'=>$key,'vipshop_account'=>'testplayer'),'products'=>array(array('id'=>123,'quantity'=>1,'username'=>array('username'=>'testplayer')))));
        return array($token,$event);
    };
    $deliver=function($pair)use($shop){ $shop->completeVerifiedOrder($pair[0],$pair[1]['subject']['transaction_id'],'tebex',$pair[1]); };
    foreach(array('wcoinc'=>'WCoinC','wcoinp'=>'WCoinP','goblinpoint'=>'GoblinPoint','ruud'=>'Ruud')as $type=>$column) {
        $pair=$make('coins',$type); $deliver($pair); $deliver($pair);
        $balance=$db->query_fetch_single('SELECT * FROM Coins');
        verifyDelivery((int)$balance[$column]===1000,$type.' delivered once despite duplicate webhook');
        $saved=$shop->getOrderByToken($pair[0]); verifyDelivery((int)$saved['delivered']===1 && $saved['status']==='paid','Order and '.$type.' balance committed together');
    }
    $pair=$make('vip'); $deliver($pair);
    $vip=$db->query_fetch_single('SELECT * FROM Members'); $expiry=strtotime($vip['AccountExpireDate']);
    verifyDelivery((int)$vip['AccountLevel']===3 && abs($expiry-time()-30*86400)<10,'Native Gold VIP grants 30 days');
    $deliver($pair); $vip=$db->query_fetch_single('SELECT * FROM Members');
    verifyDelivery(strtotime($vip['AccountExpireDate'])===$expiry,'Duplicate webhook does not extend VIP twice');
    $deliver($make('vip')); $vip=$db->query_fetch_single('SELECT * FROM Members');
    verifyDelivery(abs(strtotime($vip['AccountExpireDate'])-$expiry-30*86400)<2,'Second paid Gold purchase stacks 30 more days');
    $pair=$make('coins');
    $db->db->exec("CREATE TRIGGER FailPaid ON Orders AFTER UPDATE AS BEGIN RAISERROR ('Simulated order update failure',16,1); ROLLBACK TRANSACTION; END");
    $failed=false; try { $deliver($pair); } catch(Throwable $e) { $failed=true; }
    $balance=$db->query_fetch_single('SELECT WCoinC FROM Coins'); $saved=$shop->getOrderByToken($pair[0]);
    verifyDelivery($failed && (int)$balance['WCoinC']===1000 && (int)$saved['delivered']===0,'Real SQL failure rolls back coin delivery and order status');
    $db->db->exec('DROP TRIGGER FailPaid'); $deliver($pair);
    $balance=$db->query_fetch_single('SELECT WCoinC FROM Coins');
    verifyDelivery((int)$balance['WCoinC']===2000,'Retry after real SQL rollback delivers successfully');
    echo $checks." SQL delivery checks passed.\n";
} finally {
    if($created) {
        if($db && $db->db->inTransaction()) $db->db->rollBack();
        $server->db->exec('ALTER DATABASE ['.$name.'] SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
        $server->db->exec('DROP DATABASE ['.$name.']');
        echo "Disposable test database removed.\n";
    }
}
