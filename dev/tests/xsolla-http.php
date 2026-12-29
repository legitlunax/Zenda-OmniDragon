<?php
/** Loopback-only HTTP verification of real payment adapters with an isolated offline runtime. */
declare(strict_types=1);

namespace WebEngine\Backend\Payments {
    // Defined before the real autoloader: this suite must never boot the production CMS or SQL.
    final class Runtime {
        public static function boot(bool $browser):void {
            $GLOBALS['xsHttpRuntime'][]=$browser;
            if (($_GET['fixture_case']??'')==='runtime_error') throw new \RuntimeException('Fake sensitive exception: offline_fixture_api_key offline_fixture_webhook_secret');
            if ($browser) {
                $user=($_GET['fixture_case']??'')==='foreign'?43:42;
                $_SESSION=($_GET['fixture_case']??'')==='guest'?[]:['userid'=>$user,'username'=>'FixturePlayer','csrf_token'=>'offline-fixture-csrf'];
                if (!defined('__BASE_URL__')) define('__BASE_URL__','http://'.($_SERVER['HTTP_HOST']??'127.0.0.1').'/');
                if (!defined('__PATH_TEMPLATE_ROOT__')) define('__PATH_TEMPLATE_ROOT__',dirname(__DIR__,2).'/templates/default/');
            }
        }
    }
}

namespace {
    if (!in_array(PHP_SAPI,['cli','cli-server'],true)) { http_response_code(404);exit; }
    define('XSOLLA_FIXTURE_ONLY',true);
    require __DIR__.'/xsolla.php';

    use WebEngine\Backend\Payments\Xsolla\Client;
    use WebEngine\Backend\Payments\Xsolla\Service;
    use WebEngine\Backend\Payments\Xsolla\Settings;
    use WebEngine\Backend\Support\Logger;
    use WebEngine\Backend\Support\ErrorHandler;

    function isLoggedIn():bool { return !empty($_SESSION['userid']); }
    function csrf_field():string { return '<input type="hidden" name="csrf_token" value="offline-fixture-csrf">'; }
    function csrf_validate():bool { return is_string($_POST['csrf_token']??null) && hash_equals('offline-fixture-csrf',$_POST['csrf_token']); }

    final class XsollaHttpShop extends VIPShop {
        private Service $fixtureService;
        public function __construct(Service $service) { $this->fixtureService=$service; }
        public function xsolla():Service { return $this->fixtureService; }
        public function isActive() { return true; }
        public function formatPrice($price,$currency=null) { return ($currency??'USD').' '.number_format((float)$price,2,'.',''); }
    }
    final class XsollaHttpContainer {
        public function get(string $name):VIPShop {
            if ($name!=='payments.shop') throw new LogicException('Unexpected fixture service.');
            if (!isset($GLOBALS['xsHttpFixture'])) {
                $webhook=strpos(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH),'-webhook.php')!==false;
                $case=$_GET['fixture_case']??'';
                $separate=in_array($case,['separate_no_order','separate_join','separate_orphan'],true);
                $fixture=xsFixture($separate?'separate':'combined',true,'coins',$webhook);
                $fixture['db']->orders[$fixture['token']]['product_name']='Fixture WCoin package';
                // Use the actual outside-document-root settings loader in both adapter and service.
                $settings=Settings::load(dirname(__DIR__,2));
                if($separate)$settings=new Settings(array_replace($settings->configuration(),['webhook_model'=>'separate']));
                $client=new Client($settings,$fixture['transport']);
                if(in_array($case,['opaque_401','opaque_404'],true))$fixture['transport']->orderStatus=(int)substr($case,-3);
                if($case==='token_rejected')$fixture['transport']->postResponse=[422,'{"errorCode":2000,"transactionId":"c9e1a123456789abcdef0123456789abcd","errorMessage":"offline_fixture_api_key offline_fixture_webhook_secret"}'];
                $account=static function(int $id)use($case):string {
                    if ($case==='account_error') throw new RuntimeException('Fake secret SQL/API failure: offline_fixture_api_key offline_fixture_webhook_secret');
                    if ($id!==42) throw new DomainException('No fixture account.');
                    return 'FixturePlayer';
                };
                $fixture['settings']=$settings;
                $fixture['client']=$client;
                $fixture['service']=new Service($fixture['db'],$fixture['shop'],$settings,$client,$account);
                if($case==='separate_join')xsSend($fixture,xsEvent($fixture,'separate-order-paid.json'));
                if ($case==='database_error') $fixture['db']->failure='read';
                $GLOBALS['xsHttpFixture']=$fixture;
            }
            return new XsollaHttpShop($GLOBALS['xsHttpFixture']['service']);
        }
    }
    final class XsollaHttpKernel {
        private string $root;
        private Logger $logger;
        private XsollaHttpContainer $container;
        public function __construct(string $root,string $directory) {
            $this->root=$root;
            $this->logger=new Logger($directory.(($_GET['fixture_case']??'')==='log_error'?'/missing/application.jsonl':'/application.jsonl'));
            $this->container=new XsollaHttpContainer();
        }
        public function root():string { return $this->root; }
        public function settings():array { return ['diagnostics'=>['mode'=>'production']]; }
        public function logger():Logger { return $this->logger; }
        public function services():XsollaHttpContainer { return $this->container; }
    }
    function backend():XsollaHttpKernel { return $GLOBALS['xsHttpKernel']; }

    if (PHP_SAPI==='cli-server') {
        $directory=getenv('XSOLLA_HTTP_FIXTURE_DIRECTORY');
        if (!$directory || !is_dir($directory) || !is_file($directory.'/private-config.json')) { http_response_code(404);exit; }
        $path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
        $allowed=['/api/payments/xsolla.php','/api/payments/xsolla-webhook.php','/api/vipshop/xsolla.php','/api/vipshop/xsolla-webhook.php'];
        if ($path==='/fixture-ready') { header('Content-Type: text/plain');echo 'offline-xsolla-ready';return; }
        if (!in_array($path,$allowed,true)) { http_response_code(404);echo 'Not found';return; }
        $GLOBALS['xsHttpRuntime']=[];
        $GLOBALS['xsHttpKernel']=new XsollaHttpKernel(dirname(__DIR__,2),$directory);
        // The real bootstrap must reuse owned fixture hooks, never installed logs.
        ErrorHandler::install($directory);
        register_shutdown_function(static function()use($directory,$path):void {
            $f=$GLOBALS['xsHttpFixture']??null;
            $snapshot=['tag'=>$_SERVER['HTTP_X_FIXTURE_REQUEST']??'','path'=>$path,'runtime'=>$GLOBALS['xsHttpRuntime']??[],
                'transport_calls'=>$f?count($f['transport']->calls):0,'db_reads'=>$f?$f['db']->reads:0,'db_writes'=>$f?$f['db']->writes:0,
                'rewards'=>$f?count($f['db']->rewards):0,'status'=>$f?$f['db']->orders[$f['token']]['status']:null,
                'checkout_state'=>$f?$f['db']->bindings[$f['token']]['checkout_state']:null];
            file_put_contents($directory.'/diagnostics.jsonl',json_encode($snapshot,JSON_THROW_ON_ERROR).PHP_EOL,FILE_APPEND|LOCK_EX);
        });
        if(($_GET['fixture_case']??'')==='native_authorization')unset($_SERVER['HTTP_AUTHORIZATION'],$_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        require dirname(__DIR__,2).$path;
        return;
    }

    $checks=0;
    function xsHttpCheck(bool $condition,string $message):void { global $checks;if(!$condition)throw new RuntimeException($message);++$checks; }
    $root=dirname(__DIR__,2);
    $directory=rtrim(sys_get_temp_dir(),'/\\').DIRECTORY_SEPARATOR.'we-xsolla-http-'.bin2hex(random_bytes(8));
    if (!mkdir($directory,0700)) throw new RuntimeException('Could not create isolated HTTP fixture directory.');
    if (!mkdir($directory.'/includes/logs',0700,true)) throw new RuntimeException('Could not create isolated diagnostic directory.');
    $process=null;$pipes=[];
    try {
        // This file is outside the public tree and contains synthetic credentials only.
        $config=xsConfig('combined',true);
        $config['production_enabled']=false;$config['sandbox_verified']=false;$config['security_review_passed']=false;
        file_put_contents($directory.'/private-config.json',json_encode($config,JSON_THROW_ON_ERROR));
        $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
        if (!$socket) throw new RuntimeException('Could not reserve a loopback port.');
        $address=stream_socket_get_name($socket,false);fclose($socket);$base='http://'.$address;
        $environment=getenv();$environment['XSOLLA_CONFIG_FILE']=$directory.'/private-config.json';$environment['XSOLLA_HTTP_FIXTURE_DIRECTORY']=$directory;
        $process=proc_open([PHP_BINARY,'-d','display_errors=0','-d','log_errors=1','-d','error_log='.$directory.'/php.log','-S',$address,'-t',$root,__FILE__],
            [0=>['pipe','r'],1=>['file',$directory.'/server.stdout.log','a'],2=>['file',$directory.'/server.stderr.log','a']],$pipes,$root,$environment,['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Could not start the local PHP fixture server.');
        fclose($pipes[0]);$pipes=[];
        $send=static function(string $path,string $method='GET',?string $body=null,array $headers=[])use($base,$directory):array {
            $tag=bin2hex(random_bytes(8));$headers[]='X-Fixture-Request: '.$tag;
            $curl=curl_init($base.$path);
            curl_setopt_array($curl,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>5,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>$headers,CURLOPT_PROXY=>'']);
            if ($body!==null) curl_setopt($curl,CURLOPT_POSTFIELDS,$body);
            $raw=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$size=(int)curl_getinfo($curl,CURLINFO_HEADER_SIZE);$message=curl_error($curl);curl_close($curl);
            if ($raw===false) throw new RuntimeException('Loopback HTTP failed: '.$message);
            $diagnostic=null;
            if (strpos($path,'/api/')===0) {
                for($attempt=0;$attempt<20;$attempt++) {
                    $lines=is_file($directory.'/diagnostics.jsonl')?file($directory.'/diagnostics.jsonl',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES):[];
                    foreach ($lines as $line) { $entry=json_decode($line,true);if(($entry['tag']??'')===$tag)$diagnostic=$entry; }
                    if ($diagnostic!==null) break;
                    usleep(10000);
                }
            }
            return ['status'=>$status,'headers'=>substr($raw,0,$size),'body'=>substr($raw,$size),'diagnostic'=>$diagnostic];
        };
        $ready=false;
        for($attempt=0;$attempt<40;$attempt++) { try { $reply=$send('/fixture-ready');if($reply['status']===200&&$reply['body']==='offline-xsolla-ready'){$ready=true;break;} } catch(RuntimeException $ignored) {}usleep(50000); }
        if (!$ready) throw new RuntimeException('Loopback fixture server failed to start.');

        $f=xsFixture('combined',true);$token=$f['token'];$secret=$config['webhook_secret'];
        $signed=static function(string $raw)use($secret):array { return ['Content-Type: application/json','Authorization: Signature '.sha1($raw.$secret)]; };
        $safe=static function(array $reply):void {
            xsHttpCheck(stripos($reply['headers'],'Cache-Control: no-store')!==false,'Adapter response can be cached.');
            xsHttpCheck(stripos($reply['headers'],'Referrer-Policy: no-referrer')!==false,'Adapter referrer protection missing.');
            xsHttpCheck(stripos($reply['headers'],'X-Content-Type-Options: nosniff')!==false,'Adapter MIME protection missing.');
            xsHttpCheck(preg_match('/X-Request-ID: ([a-f0-9]{32})/i',$reply['headers'])===1,'Adapter request ID missing.');
            xsHttpCheck(strpos($reply['body'],'offline_fixture_api_key')===false&&strpos($reply['body'],'offline_fixture_webhook_secret')===false,'Adapter exposed a credential in its error.');
        };
        $webhookNoSession=static function(array $reply):void {
            xsHttpCheck(stripos($reply['headers'],'Set-Cookie:')===false && stripos($reply['headers'],'Location:')===false,'Webhook used a browser cookie or redirect.');
        };
        $logs=static function(array $reply)use($directory):array {
            preg_match('/X-Request-ID: ([a-f0-9]{32})/i',$reply['headers'],$match);$request=$match[1]??'';$rows=[];
            foreach(is_file($directory.'/application.jsonl')?file($directory.'/application.jsonl',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES):[] as $line){
                $entry=json_decode($line,true);
                if(($entry['request_id']??$entry['context']['request_id']??null)===$request)$rows[]=$entry;
            }
            return $rows;
        };
        $processed=static function(array $reply,string $type,string $outcome)use($logs):void {
            $rows=$logs($reply);$ids=array_column($rows,'error_id');
            xsHttpCheck(in_array('XSOLLA_WEBHOOK_RECEIVED',$ids,true)&&in_array('XSOLLA_WEBHOOK_AUTHENTICATED',$ids,true)&&in_array('XSOLLA_WEBHOOK_PROCESSED',$ids,true),'Successful webhook log lost a processing stage.');
            $matches=array_filter($rows,static function(array $entry)use($type,$outcome):bool {
                return ($entry['action']??'')==='xsolla_webhook_processed'&&($entry['context']['notification_type']??'')===$type&&($entry['context']['outcome']??'')===$outcome;
            });
            xsHttpCheck(count($matches)===1,'Processed webhook log lost its bounded event/outcome/request context.');
        };
        $rejected=static function(array $reply,string $id,string $code,string $phase)use($logs):void {
            $rows=$logs($reply);
            xsHttpCheck(in_array($id,array_column($rows,'error_id'),true),'Rejected webhook log lost its reason identifier.');
            $matches=array_filter($rows,static function(array $entry)use($code,$phase):bool {
                return ($entry['action']??'')==='xsolla_webhook_rejected'&&($entry['context']['code']??'')===$code&&($entry['context']['phase']??'')===$phase;
            });
            xsHttpCheck(count($matches)===1,'Rejected webhook log lost its bounded failure context.');
        };
        foreach (['/api/payments/','/api/vipshop/'] as $prefix) {
            $hook=$prefix.'xsolla-webhook.php';$checkout=$prefix.'xsolla.php?token='.$token;
            $valid=xsRaw(xsEvent($f,'user-validation.json'));
            $reply=$send($hook,'POST',$valid,$signed($valid));
            xsHttpCheck($reply['status']===204 && $reply['body']==='','Signed user validation did not return 204.');$safe($reply);$webhookNoSession($reply);
            $processed($reply,'user_validation','user_validated');
            xsHttpCheck($reply['diagnostic']['runtime']===[false] && $reply['diagnostic']['rewards']===0,'Webhook booted browser runtime or granted a reward.');
            $reply=$send($hook.'?fixture_case=native_authorization','POST',$valid,$signed($valid));
            xsHttpCheck($reply['status']===204,'Native Authorization did not survive absent Apache server variables.');$safe($reply);$webhookNoSession($reply);
            $raw='{';$reply=$send($hook.'?fixture_case=native_authorization','POST',$raw,$signed($raw));
            xsHttpCheck($reply['status']===400&&(json_decode($reply['body'],true)['error']['code']??'')==='INVALID_PARAMETER','Native signed malformed request did not authenticate.');
            xsHttpCheck($reply['diagnostic']['runtime']===[]&&$reply['diagnostic']['db_reads']===0,'Native malformed request reached database/runtime.');
            $minimal=xsRaw(xsEvent($f,'user-validation-without-settings.json'));
            $reply=$send($hook,'POST',$minimal,$signed($minimal));xsHttpCheck($reply['status']===204,'Minimal signed validation wrongly required settings.');$webhookNoSession($reply);
            foreach (['43','FixturePlayer','test_xsolla_fixture_0001',null,'2147483648'] as $invalidUser) {
                $event=xsEvent($f,'user-validation.json');$event['user']['id']=$invalidUser;$raw=xsRaw($event);
                $reply=$send($hook,'POST',$raw,$signed($raw));
                xsHttpCheck($reply['status']===400 && (json_decode($reply['body'],true)['error']['code']??'')==='INVALID_USER','Invalid account validation did not return INVALID_USER.');$safe($reply);$webhookNoSession($reply);
                $rejected($reply,'XSOLLA_WEBHOOK_REJECTED','INVALID_USER','processing');
                xsHttpCheck($reply['diagnostic']['status']==='pending'&&$reply['diagnostic']['rewards']===0,'Invalid account validation changed a purchase or reward.');
            }
            $separateFixture=xsFixture('separate',true);$financial=xsEvent($separateFixture,'separate-payment.json');unset($financial['purchase']['order']);$raw=xsRaw($financial);
            $reply=$send($hook.'?fixture_case=separate_no_order','POST',$raw,$signed($raw));
            xsHttpCheck($reply['status']===204,'Separate payment wrongly required optional financial order.');$safe($reply);$webhookNoSession($reply);
            xsHttpCheck($reply['diagnostic']['status']==='pending'&&$reply['diagnostic']['rewards']===0,'Separate payment alone changed fulfillment.');
            $processed($reply,'payment','awaiting_evidence');
            $reply=$send($hook.'?fixture_case=separate_join','POST',$raw,$signed($raw));
            xsHttpCheck($reply['status']===204,'Separate evidence without optional financial order did not join.');$safe($reply);$webhookNoSession($reply);
            xsHttpCheck($reply['diagnostic']['status']==='sandbox_paid'&&$reply['diagnostic']['rewards']===1,'Separate sandbox evidence did not grant its saved reward once.');
            $processed($reply,'payment','sandbox_fulfilled');
            unset($financial['transaction']['external_id'],$financial['custom_parameters']);$raw=xsRaw($financial);
            $reply=$send($hook.'?fixture_case=separate_orphan','POST',$raw,$signed($raw));
            xsHttpCheck($reply['status']===204&&$reply['diagnostic']['status']==='pending'&&$reply['diagnostic']['rewards']===0,'Financial callback without local reference was not held safely.');$webhookNoSession($reply);
            $processed($reply,'payment','awaiting_order');

            $reply=$send($hook.'?fixture_case=runtime_error','POST',$valid,['Content-Type: application/json','Authorization: Signature '.str_repeat('0',40)]);
            $error=json_decode($reply['body'],true);xsHttpCheck($reply['status']===400 && ($error['error']['code']??'')==='INVALID_SIGNATURE','Invalid signature did not return documented error.');$safe($reply);$webhookNoSession($reply);
            $rejected($reply,'XSOLLA_WEBHOOK_INVALID_SIGNATURE','INVALID_SIGNATURE','received');
            xsHttpCheck($reply['diagnostic']['runtime']===[]&&$reply['diagnostic']['db_reads']===0&&$reply['diagnostic']['db_writes']===0,'Invalid signature reached runtime/database.');
            $raw='{';$reply=$send($hook,'POST',$raw,$signed($raw));xsHttpCheck($reply['status']===400 && (json_decode($reply['body'],true)['error']['code']??'')==='INVALID_PARAMETER','Signed malformed JSON accepted.');
            $rejected($reply,'XSOLLA_WEBHOOK_INVALID_PAYLOAD','INVALID_PARAMETER','authenticated');
            xsHttpCheck($reply['diagnostic']['runtime']===[]&&$reply['diagnostic']['db_reads']===0,'Malformed JSON booted runtime.');
            $oversized=str_repeat('x',1048577);$reply=$send($hook,'POST',$oversized,$signed($oversized));xsHttpCheck($reply['status']===413,'Oversized webhook was accepted.');$webhookNoSession($reply);
            $rejected($reply,'XSOLLA_WEBHOOK_INVALID_PAYLOAD','INVALID_PARAMETER','received');
            xsHttpCheck($reply['diagnostic']['runtime']===[]&&$reply['diagnostic']['db_reads']===0,'Oversized body reached runtime/database.');

            foreach (['runtime_error','account_error','database_error'] as $case) {
                $payment=xsRaw(xsEvent($f));$raw=$case==='account_error'?$valid:$payment;
                $reply=$send($hook.'?fixture_case='.$case,'POST',$raw,$signed($raw));$error=json_decode($reply['body'],true);
                xsHttpCheck($reply['status']===503 && ($error['error']['code']??'')==='INTERNAL_SERVER_ERROR','Transient '.$case.' did not return retryable 503.');
                xsHttpCheck(preg_match('/\A[a-f0-9]{32}\z/D',(string)($error['request_id']??''))===1,'Failure response lost correlation ID.');$safe($reply);$webhookNoSession($reply);
                xsHttpCheck($reply['diagnostic']['rewards']===0,'Transient failure credited a reward.');
                $rows=$logs($reply);xsHttpCheck(in_array('PAYMENT_CONFIRMATION_FAILED',array_column($rows,'error_id'),true)&&in_array('xsolla_webhook_retry',array_column($rows,'action'),true),'Transient failure lost its retry log.');
            }
            $payment=xsRaw(xsEvent($f));$reply=$send($hook,'POST',$payment,$signed($payment));xsHttpCheck($reply['status']===204,'Successful sandbox payment webhook failed.');
            xsHttpCheck($reply['diagnostic']['status']==='sandbox_paid'&&$reply['diagnostic']['rewards']===1,'Sandbox callback did not grant its saved reward once.');$webhookNoSession($reply);
            $processed($reply,'order_paid','sandbox_fulfilled');
            $tax=xsEvent($f);$tax['billing']['purchase']['total']=['amount'=>'11.9000','currency'=>'USD'];
            $tax['billing']['payment_details']['payment']=['amount'=>'11.90','currency'=>'USD'];
            $tax['billing']['payment_details']['sales_tax']=['amount'=>'1.90','currency'=>'USD'];
            $tax['billing']['payment_details']['country_wht']=['amount'=>'0.30','currency'=>'USD'];
            $tax['billing']['payment_details']['user_acquisition_fee']=['amount'=>'0.20','currency'=>'USD'];
            $tax['billing']['payment_details']['saved_account']=['name'=>'offline_fixture_sensitive_account'];
            $tax['billing']['payment_details']['card_bin']='offline_fixture_sensitive_bin';
            $tax['billing']['payment_details']['card_suffix']='offline_fixture_sensitive_suffix';
            $tax['billing']['payment_details']['card_brand']='offline_fixture_sensitive_brand';
            $tax['billing']['payment_details']['payment']['three_d_secure']='offline_fixture_sensitive_3ds';
            $tax['user']['email']='offline_fixture_sensitive_email';$raw=xsRaw($tax);
            $reply=$send($hook,'POST',$raw,$signed($raw));
            xsHttpCheck($reply['status']===204&&$reply['diagnostic']['status']==='sandbox_paid'&&$reply['diagnostic']['rewards']===1,'Tax/optional payment permission fields prevented sandbox fulfillment.');$webhookNoSession($reply);
            $processed($reply,'order_paid','sandbox_fulfilled');
            $reply=$send($hook.'?fixture_case=log_error','POST',$payment,$signed($payment));
            xsHttpCheck($reply['status']===204&&$reply['body']===''&&$reply['diagnostic']['status']==='sandbox_paid'&&$reply['diagnostic']['rewards']===1,'Log sink failure changed committed fulfillment acknowledgment.');$webhookNoSession($reply);
            $reply=$send($hook,'GET');xsHttpCheck($reply['status']===405 && stripos($reply['headers'],'Allow: POST')!==false,'Webhook did not restrict its HTTP method.');$safe($reply);
            $rejected($reply,'XSOLLA_WEBHOOK_METHOD_REJECTED','INVALID_PARAMETER','received');

            $reply=$send($checkout);xsHttpCheck($reply['status']===200 && strpos($reply['body'],'Continue to Xsolla')!==false && strpos($reply['body'],'name="csrf_token"')!==false,'Owned GET failed to render confirmation/CSRF.');$safe($reply);
            xsHttpCheck($reply['diagnostic']['runtime']===[true]&&$reply['diagnostic']['transport_calls']===0&&$reply['diagnostic']['checkout_state']==='new','GET created an Xsolla checkout.');
            $reply=$send($checkout,'POST','csrf_token=wrong',['Content-Type: application/x-www-form-urlencoded']);xsHttpCheck($reply['status']===303&&stripos($reply['headers'],'/usercp/vipshop/')!==false,'Invalid CSRF was not rejected.');
            xsHttpCheck($reply['diagnostic']['transport_calls']===0&&$reply['diagnostic']['checkout_state']==='new','Invalid CSRF contacted Xsolla.');
            foreach (['GET','POST'] as $method) {
                $reply=$send($checkout.'&fixture_case=foreign',$method,$method==='POST'?'csrf_token=offline-fixture-csrf':null,$method==='POST'?['Content-Type: application/x-www-form-urlencoded']:[]);
                xsHttpCheck($reply['status']===303&&stripos($reply['headers'],'/usercp/vipshop/')!==false,'Foreign owner was permitted checkout.');
                xsHttpCheck($reply['diagnostic']['transport_calls']===0&&$reply['diagnostic']['checkout_state']==='new','Foreign owner contacted checkout API.');
            }
            $reply=$send($checkout,'POST','csrf_token=offline-fixture-csrf',['Content-Type: application/x-www-form-urlencoded']);
            xsHttpCheck($reply['status']===303&&stripos($reply['headers'],'Location: https://sandbox-secure.xsolla.com/paystation4/?token=fixture_token_0123456789abcdef')!==false,'Sandbox checkout did not redirect to fixed Xsolla host.');$safe($reply);
            xsHttpCheck($reply['diagnostic']['transport_calls']===2&&$reply['diagnostic']['checkout_state']==='ready'&&$reply['diagnostic']['rewards']===0,'POST did not complete mocked create/preflight safely.');
            $reply=$send($checkout.'&fixture_case=token_rejected','POST','csrf_token=offline-fixture-csrf',['Content-Type: application/x-www-form-urlencoded']);
            xsHttpCheck($reply['status']===303&&stripos($reply['headers'],'/usercp/vipshop/')!==false,'Provider rejection was not returned to the store.');$safe($reply);
            xsHttpCheck($reply['diagnostic']['transport_calls']===1&&$reply['diagnostic']['checkout_state']==='uncertain'&&$reply['diagnostic']['rewards']===0,'Rejected checkout did not retain safe uncertainty.');
            foreach(['opaque_401','opaque_404'] as $case) {
                $reply=$send($checkout.'&fixture_case='.$case,'POST','csrf_token=offline-fixture-csrf',['Content-Type: application/x-www-form-urlencoded']);
                xsHttpCheck($reply['status']===303&&stripos($reply['headers'],'Location: https://sandbox-secure.xsolla.com/paystation4/?token=fixture_token_0123456789abcdef')!==false,'Opaque sandbox token did not redirect after catalog verification.');$safe($reply);
                xsHttpCheck($reply['diagnostic']['transport_calls']===3&&$reply['diagnostic']['checkout_state']==='ready'&&$reply['diagnostic']['rewards']===0,'Sandbox fallback did not preserve reservation and reward isolation.');
            }
            $reply=$send($checkout.'&fixture_case=guest');xsHttpCheck($reply['status']===303&&stripos($reply['headers'],'/login/')!==false,'Guest checkout did not require login.');
            xsHttpCheck($reply['diagnostic']['transport_calls']===0&&$reply['diagnostic']['db_reads']===0,'Guest request reached fixture database/API.');
            $reply=$send($checkout,'DELETE');xsHttpCheck($reply['status']===405&&stripos($reply['headers'],'Allow: GET, POST')!==false,'Browser checkout did not restrict methods.');$safe($reply);
        }
        xsHttpCheck($send('/includes/payments/xsolla/webhook.php')['status']===404,'Loopback router exposed private implementation.');
        xsHttpCheck($send('/dev/tests/xsolla.php')['status']===404,'Loopback router exposed test harness.');
        $log=(string)file_get_contents($directory.'/application.jsonl');
        xsHttpCheck(strpos($log,'INVALID_SIGNATURE')!==false && strpos($log,'request_id')!==false,'Rejected payment logging omitted safe code/request ID.');
        xsHttpCheck(strpos($log,'XSOLLA_TOKEN_HTTP_422_CODE_2000')!==false,'Checkout logging lost provider status/code.');
        xsHttpCheck(strpos($log,'"reference":"xsolla-c9e1a123456789abcdef0123456789abcd"')!==false,'Checkout logging lost the safe provider request trace.');
        xsHttpCheck(strpos($log,'offline_fixture_api_key')===false&&strpos($log,'offline_fixture_webhook_secret')===false&&strpos($log,'Fake sensitive exception')===false&&strpos($log,'Fake secret SQL/API failure')===false,'Payment log leaked exception text or credentials.');
        xsHttpCheck(strpos($log,'offline_fixture_sensitive_')===false&&strpos($log,'fixture@example.com')===false&&strpos($log,'FixturePlayer')===false&&strpos($log,'card_bin')===false&&strpos($log,'purchase')===false,'Webhook logging leaked payload, user or payment account data.');
        echo 'PASS: '.$checks.' loopback Xsolla HTTP adapter checks. Real adapters; offline runtime, HTTP and reward fixtures; no SQL or charges.'.PHP_EOL;
    } finally {
        if (is_resource($process)) { proc_terminate($process);proc_close($process); }
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        // Delete only this generated temp directory's known files after checking its resolved scope.
        $resolved=realpath($directory);$tempRoot=realpath(sys_get_temp_dir());
        if ($resolved!==false && $tempRoot!==false && strcasecmp(dirname($resolved),$tempRoot)===0 && strpos(basename($resolved),'we-xsolla-http-')===0) {
            foreach (['private-config.json','application.jsonl','diagnostics.jsonl','php.log','server.stdout.log','server.stderr.log'] as $name) {
                $file=$resolved.DIRECTORY_SEPARATOR.$name;$fileResolved=realpath($file);
                if ($fileResolved!==false && strcasecmp(dirname($fileResolved),$resolved)===0 && is_file($fileResolved)) unlink($fileResolved);
            }
            $diagnosticFile=$resolved.'/includes/logs/backend.jsonl';
            if(is_file($diagnosticFile)&&strcasecmp(dirname((string)realpath($diagnosticFile)),(string)realpath($resolved.'/includes/logs'))===0)unlink($diagnosticFile);
            if(is_dir($resolved.'/includes/logs'))rmdir($resolved.'/includes/logs');
            if(is_dir($resolved.'/includes'))rmdir($resolved.'/includes');
            rmdir($resolved);
        }
    }
}
