<?php
declare(strict_types=1);
/** Signed HTTP callbacks through the real adapter/runtime/shop into a disposable SQL database. */
if(!in_array(PHP_SAPI,['cli','cli-server'],true)){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
require_once $root.'/includes/config/timezone.php';

function pwFixtureConnect(string $name){
    $settings=json_decode(file_get_contents(dirname(__DIR__,2).'/includes/config/webengine.json'),true,512,JSON_THROW_ON_ERROR);
    $db=new dB($settings['SQL_DB_HOST'],$settings['SQL_DB_PORT'],$name,$settings['SQL_DB_USER'],$settings['SQL_DB_PASS'],$settings['SQL_PDO_DRIVER']);
    if($db->dead)throw new RuntimeException('Fixture SQL connection unavailable.');
    $db->db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    return $db;
}

if(PHP_SAPI==='cli-server'){
    $directory=getenv('WE_PAYMENTWALL_HTTP_FIXTURE');
    if(!$directory||!is_file($directory.'/fixture.json')){http_response_code(404);exit;}
    $fixture=json_decode(file_get_contents($directory.'/fixture.json'),true,512,JSON_THROW_ON_ERROR);
    if(!preg_match('/\APaymentwallWebhookTest_[a-f0-9]{10}\z/D',$fixture['database']))throw new RuntimeException('Invalid disposable database.');
    define('__PATH_CONFIGS__',$directory.'/config/');define('__PATH_LOGS__',$directory.'/logs/');
    define('WEBENGINE_DATABASE_ERRORLOG',__PATH_LOGS__.'database_errors.log');
    function backend(){
        global $root,$fixture;
        return new class($root,$fixture){
            private $root,$fixture;
            public function __construct($root,$fixture){$this->root=$root;$this->fixture=$fixture;}
            public function root(){return $this->root;}
            public function profiles($profiles){return $profiles;}
            public function config(){
                return new class($this->fixture){
                    private $fixture;
                    public function __construct($fixture){$this->fixture=$fixture;}
                    public function json($name){if($name!=='vipshop')throw new RuntimeException('Unexpected fixture config.');return $this->fixture['shop'];}
                    public function legacy(){return ['server_files'=>'xteam','SQL_DB_NAME'=>$this->fixture['database'],'SQL_USE_2_DB'=>false,'admins'=>['PwAdmin'=>100]];}
                };
            }
            public function services(){
                return new class($this->fixture){
                    private $fixture;
                    public function __construct($fixture){$this->fixture=$fixture;}
                    public function get($name){if($name!=='payments.shop')throw new RuntimeException('Unexpected fixture service.');return new VIPShop(pwFixtureConnect($this->fixture['database']),$this->fixture['shop']);}
                };
            }
            public function logger(){return new class{public function error($id,$error){error_log('Fixture endpoint '.$id.': '.$error->getMessage());}};}
        };
    }
    $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
    if(!in_array($path,['/api/payments/paymentwall-webhook.php','/api/vipshop/paymentwall-webhook.php'],true)){http_response_code(404);exit;}
    require $root.$path;exit;
}

$checks=0;
function pwIntegrationCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
$directory=__DIR__.'/runtime-paymentwall-http-'.bin2hex(random_bytes(6));
mkdir($directory);mkdir($directory.'/config');mkdir($directory.'/logs');
define('__PATH_LOGS__',$directory.'/logs/');define('WEBENGINE_DATABASE_ERRORLOG',__PATH_LOGS__.'database_errors.log');
$database='PaymentwallWebhookTest_'.bin2hex(random_bytes(5));
$created=false;$server=null;$db=null;$process=null;$pipes=[];
$settings=json_decode(file_get_contents($root.'/includes/config/webengine.json'),true,512,JSON_THROW_ON_ERROR);
$cfg=['active'=>true,'currency'=>'USD','site_base_url'=>'https://fixture.invalid/','gateways'=>['paymentwall'=>true],
    'paymentwall_project_key'=>'fixture-project','paymentwall_secret_key'=>bin2hex(random_bytes(32)),
    'paymentwall_widget'=>'p1_1','paymentwall_test_mode'=>false,'vips'=>[['level'=>3,'days'=>30,'price'=>6]],'coins'=>[]];
$writeSettings=static function()use($directory,$database,&$cfg){file_put_contents($directory.'/fixture.json',json_encode(['database'=>$database,'shop'=>$cfg],JSON_THROW_ON_ERROR));};
try{
    // Only schema is read from the live orders table. Every row and wallet write is in this database.
    $server=pwFixtureConnect($settings['SQL_DB_NAME']);
    $server->db->exec('CREATE DATABASE ['.$database.']');$created=true;
    $server->db->exec('SELECT TOP 0 * INTO ['.$database.'].dbo.ZendaWeb_VIPSHOP_ORDERS FROM dbo.ZendaWeb_VIPSHOP_ORDERS');
    $db=pwFixtureConnect($database);
    $db->db->exec("CREATE TABLE dbo.MEMB_INFO(memb_guid int PRIMARY KEY,memb___id varchar(10) UNIQUE,mail_addr varchar(80) NULL);
        INSERT INTO dbo.MEMB_INFO VALUES(1,'PwPlayer',NULL),(2,'PwAdmin',NULL);
        CREATE TABLE dbo.Members(memb___id varchar(10) PRIMARY KEY,AccountLevel int NOT NULL,AccountExpireDate datetime NOT NULL);
        INSERT INTO dbo.Members VALUES('PwPlayer',0,'19000101'),('PwAdmin',0,'19000101');
        CREATE TABLE dbo.Coins(AccountID varchar(10) PRIMARY KEY,Balance int NOT NULL);
        CREATE TABLE dbo.ZendaWeb_CREDITS_CONFIG(config_id int PRIMARY KEY,config_title varchar(50),config_database varchar(20),config_table varchar(50),config_user_col varchar(50),config_credits_col varchar(50),config_user_col_id varchar(20),config_checkonline int);
        INSERT INTO dbo.ZendaWeb_CREDITS_CONFIG VALUES(1,'Fixture coins','MuOnline','Coins','AccountID','Balance','username',0);
        CREATE TABLE dbo.ZendaWeb_CREDITS_LOGS(log_config varchar(50),log_identifier varchar(50),log_credits int,log_transaction varchar(20),log_date int,log_inadmincp int,log_module varchar(50),log_ip varchar(50));");
    foreach(['timezone.php','webengine.tables.php','compatibility.php','xteam.tables.php'] as $file)copy($root.'/includes/config/'.$file,$directory.'/config/'.$file);
    file_put_contents($directory.'/config/vip.json',json_encode(['vip_database'=>'MuOnline','vip_table'=>'Members','vip_id_col'=>'memb___id','vip_level_col'=>'AccountLevel','vip_expire_col'=>'AccountExpireDate','vip_user_id'=>'username'],JSON_THROW_ON_ERROR));
    $writeSettings();
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException('Could not reserve a local test port.');
    $address=stream_socket_get_name($socket,false);fclose($socket);$base='http://'.$address;
    $environment=getenv();$environment['WE_PAYMENTWALL_HTTP_FIXTURE']=$directory;
    $process=proc_open([PHP_BINARY,'-d','display_errors=0','-d','error_log='.$directory.'/logs/server.log','-S',$address,'-t',$directory,__FILE__],
        [0=>['pipe','r'],1=>['file',$directory.'/logs/server.stdout.log','a'],2=>['file',$directory.'/logs/server.stderr.log','a']],$pipes,$root,$environment,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('Could not start the local fixture server.');
    fclose($pipes[0]);$pipes=[];
    $send=static function(array $event=[],string $path='/api/payments/paymentwall-webhook.php',string $method='GET',string $suffix='')use($base){
        $curl=curl_init($base.$path.($event?'?'.http_build_query($event,'','&',PHP_QUERY_RFC3986).$suffix:$suffix));
        curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false]);
        $raw=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$size=(int)curl_getinfo($curl,CURLINFO_HEADER_SIZE);$error=curl_error($curl);curl_close($curl);
        if($raw===false)throw new RuntimeException('Fixture HTTP request failed: '.$error);
        return ['status'=>$status,'headers'=>substr($raw,0,$size),'body'=>substr($raw,$size)];
    };
    $ready=false;for($attempt=0;$attempt<30;$attempt++){try{$send([],'/ready');$ready=true;break;}catch(RuntimeException $error){usleep(100000);}}
    if(!$ready)throw new RuntimeException('Fixture HTTP server did not become ready.');
    $sign=static function(array $event)use(&$cfg){
        unset($event['sig']);ksort($event,SORT_STRING);$base='';foreach($event as $key=>$value)$base.=$key.'='.$value;
        $event['sig']=hash('sha256',$base.$cfg['paymentwall_secret_key']);return $event;
    };
    $make=static function(string $type='coins',string $username='PwPlayer')use($db,$sign){
        $token=bin2hex(random_bytes(32));$ref='b'.bin2hex(random_bytes(12));
        $db->executeOrFail("INSERT INTO dbo.ZendaWeb_VIPSHOP_ORDERS(order_token,user_id,username,product_code,product_type,product_name,credits_type,credits_amount,vip_level,vip_days,price,currency,gateway,status,delivered,created_at) VALUES (?,?,?,'fixture',?,'Fixture purchase','credit:1',100,3,30,6,'USD','paymentwall','pending',0,GETDATE())",[$token,$username==='PwAdmin'?2:1,$username,$type]);
        return $sign(['uid'=>$username,'goodsid'=>$token,'slength'=>'','speriod'=>'','type'=>'0','ref'=>$ref,'sign_version'=>'3','pw_amount'=>'6.00','pw_currency'=>'USD']);
    };
    $order=static function($event)use($db){return $db->fetchOneOrFail('SELECT * FROM dbo.ZendaWeb_VIPSHOP_ORDERS WHERE order_token=?',[$event['goodsid']]);};
    $balance=static function($name='PwPlayer')use($db){return (int)($db->fetchOneOrFail('SELECT Balance FROM dbo.Coins WHERE AccountID=?',[$name])['Balance']??0);};
    $ledger=static function()use($db){return (int)$db->fetchOneOrFail('SELECT COUNT(*) AS count FROM dbo.ZendaWeb_CREDITS_LOGS')['count'];};
    $expect=static function($reply,$status,$body,$label){pwIntegrationCheck($reply['status']===$status&&$reply['body']===$body,$label.' (received '.$reply['status'].' '.substr($reply['body'],0,160).')');};

    $expect($send(),401,'Invalid signature','Missing authentication is rejected');
    $expect($send([],'/api/payments/paymentwall-webhook.php','POST'),405,'GET required','Wrong method is rejected');
    $event=$make();$bad=$event;$bad['uid']='Other';
    $expect($send($bad),401,'Invalid signature','Tampered signature is rejected');
    $expect($send($event,'/api/payments/paymentwall-webhook.php','GET','&uid=Other'),400,'Invalid pingback parameters','Ambiguous duplicate query keys are rejected');
    $expect($send($sign(array_replace($event,['goodsid'=>'wrong']))),400,'Invalid order reference','Malformed signed order is rejected');
    foreach(['pw_amount'=>'1.00','pw_currency'=>'EUR','uid'=>'Other'] as $key=>$value){
        pwIntegrationCheck($send($sign(array_replace($event,[$key=>$value])))['status']===503,'Signed '.$key.' mismatch cannot deliver');
    }
    $missing=$event;unset($missing['pw_amount']);pwIntegrationCheck($send($sign($missing))['status']===503,'Missing provider price prevents delivery');
    pwIntegrationCheck($balance()===0&&$ledger()===0&&$order($event)['status']==='pending','Rejected callbacks leave wallet, ledger and order unchanged');
    $reply=$send($event);$expect($reply,200,'OK','Real signed callback is acknowledged exactly');
    pwIntegrationCheck(stripos($reply['headers'],'Set-Cookie:')===false&&stripos($reply['headers'],'Location:')===false,'Signed callbacks start no browser session or redirect');
    pwIntegrationCheck(stripos($reply['headers'],'Cache-Control: no-store')!==false&&stripos($reply['headers'],'Content-Type: text/plain')!==false,'Acknowledgement is uncached plain text');
    pwIntegrationCheck($balance()===100&&$ledger()===1&&$order($event)['status']==='paid'&&(int)$order($event)['delivered']===1,'Native SQL wallet, audit ledger and order commit together');
    $expect($send($event,'/api/vipshop/paymentwall-webhook.php'),200,'OK','Compatibility adapter accepts a repeated callback');
    pwIntegrationCheck($balance()===100&&$ledger()===1,'Duplicate callback delivers and logs only once');
    $second=$make();pwIntegrationCheck($send($sign(array_replace($second,['ref'=>$event['ref']])))['status']===503&&$order($second)['status']==='pending','Transaction replay cannot fulfill another order');
    $negative=$sign(array_replace($event,['type'=>'2','reason'=>'9']));$expect($send($negative),200,'OK','Full refund is acknowledged');$expect($send($negative),200,'OK','Repeated full refund is acknowledged');
    pwIntegrationCheck($balance()===0&&$ledger()===2&&$order($event)['status']==='refunded','Native refund reverses currency only once');
    pwIntegrationCheck($send($event)['status']===503&&$balance()===0,'Late positive cannot deliver a refunded purchase');

    $retry=$make();$db->db->exec("CREATE TRIGGER dbo.FailPaymentwallPaid ON dbo.ZendaWeb_VIPSHOP_ORDERS AFTER UPDATE AS BEGIN IF EXISTS(SELECT 1 FROM inserted WHERE status='paid') BEGIN RAISERROR('Fixture rollback',16,1); ROLLBACK TRANSACTION; END END");
    pwIntegrationCheck($send($retry)['status']===503,'Database failure returns a retryable response');
    pwIntegrationCheck($balance()===0&&$ledger()===2&&$order($retry)['status']==='pending','SQL trigger rollback reverses wallet, ledger and order');
    $db->db->exec('DROP TRIGGER dbo.FailPaymentwallPaid');$expect($send($retry),200,'OK','Provider retry after a database failure succeeds');$expect($send($retry),200,'OK','Repeated retry is safe');
    pwIntegrationCheck($balance()===100&&$ledger()===3,'Retry commits the reward exactly once');
    $risk=$make();$expect($send($sign(array_replace($risk,['type'=>'200']))),200,'OK','Risk review is acknowledged without delivery');
    pwIntegrationCheck($order($risk)['status']==='pending'&&$balance()===100,'Risk review retains the pending order');
    $expect($send($sign(array_replace($risk,['type'=>'201']))),200,'OK','Risk approval completes delivery');
    pwIntegrationCheck($balance()===200&&$ledger()===4,'Approved payment uses the native reward transaction');
    foreach(['202','203'] as $type){$early=$make();$expect($send($sign(array_replace($early,['type'=>$type]))),200,'OK','Pre-delivery reversal '.$type.' is acknowledged');pwIntegrationCheck($order($early)['status']==='refunded'&&$send($early)['status']===503&&$balance()===200,'Reversal '.$type.' blocks later delivery');}
    $expect($send($sign(array_replace($risk,['type'=>'220']))),200,'OK','Partial refund is acknowledged for review');
    pwIntegrationCheck($order($risk)['status']==='refund_review'&&$balance()===200,'Partial refund retains currency for staff review');
    $vip=$make('vip');$expect($send($vip),200,'OK','Native VIP delivery is acknowledged');
    $member=$db->fetchOneOrFail("SELECT * FROM dbo.Members WHERE memb___id='PwPlayer'");$expiry=strtotime($member['AccountExpireDate']);
    pwIntegrationCheck((int)$member['AccountLevel']===3&&abs($expiry-time()-30*86400)<10,'Native VIP delivery grants the stored level and duration');
    $expect($send($vip),200,'OK','Repeated VIP delivery is acknowledged');
    pwIntegrationCheck(strtotime($db->fetchOneOrFail("SELECT AccountExpireDate FROM dbo.Members WHERE memb___id='PwPlayer'")['AccountExpireDate'])===$expiry,'Repeated callback does not extend VIP twice');
    $expect($send($sign(array_replace($vip,['type'=>'2']))),200,'OK','VIP refund is acknowledged for review');
    pwIntegrationCheck($order($vip)['status']==='refund_review'&&(int)$db->fetchOneOrFail("SELECT AccountLevel FROM dbo.Members WHERE memb___id='PwPlayer'")['AccountLevel']===3,'VIP refund retains membership for staff review');

    $cfg['paymentwall_test_mode']=true;$writeSettings();
    $sandbox=$make('coins','PwAdmin');$sandbox=$sign(array_replace($sandbox,['is_test'=>'1']));
    $expect($send($sandbox),200,'OK','Test Pingback Tool normal reference is accepted for an administrator');$expect($send($sandbox),200,'OK','Test Pingback Tool duplicate is acknowledged');
    pwIntegrationCheck($balance('PwAdmin')===100&&strpos($order($sandbox)['gateway_txn_id'],'t:')===0,'Test Tool reference is saved in the sandbox namespace');
    $expect($send($sign(array_replace($sandbox,['type'=>'2']))),200,'OK','Test Pingback Tool refund is acknowledged');
    pwIntegrationCheck($balance('PwAdmin')===0,'Test Tool refund reverses the native wallet');
    $nonAdmin=$make();pwIntegrationCheck($send($sign(array_replace($nonAdmin,['is_test'=>'1'])))['status']===503&&$order($nonAdmin)['status']==='pending','Sandbox callbacks cannot deliver ordinary player orders');
    $liveTest=$make('coins','PwAdmin');$liveTest=$sign(array_replace($liveTest,['is_test'=>'1','ref'=>'t1234567890']));
    $cfg['paymentwall_test_mode']=false;$writeSettings();pwIntegrationCheck($send($liveTest)['status']===503&&$balance('PwAdmin')===0,'Live mode rejects signed test-method callbacks');
    $cfg['gateways']['paymentwall']=false;$writeSettings();$outstanding=$make();$expect($send($outstanding),200,'OK','Disabling new checkouts still fulfills an outstanding live payment');
    pwIntegrationCheck($balance()===300,'Outstanding order receives its stored reward');
    echo "PASS: $checks signed HTTP, native SQL coin/VIP delivery, duplicate, refund, sandbox and rollback/retry checks. No live order, account or payment writes.\n";
}finally{
    if(is_resource($process)){proc_terminate($process);proc_close($process);}
    $db=null;
    if($created&&$server){$server->db->exec('USE [master]');$server->db->exec('ALTER DATABASE ['.$database.'] SET SINGLE_USER WITH ROLLBACK IMMEDIATE');$server->db->exec('DROP DATABASE ['.$database.']');}
    foreach(['config','logs'] as $folder){foreach(glob($directory.'/'.$folder.'/*') as $file)if(is_file($file))unlink($file);rmdir($directory.'/'.$folder);}
    if(is_file($directory.'/fixture.json'))unlink($directory.'/fixture.json');rmdir($directory);
}
