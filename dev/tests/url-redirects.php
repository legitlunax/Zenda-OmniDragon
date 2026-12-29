<?php
declare(strict_types=1);
/** Actual URL/redirect helpers and controllers with synthetic services only. */
if (!in_array(PHP_SAPI,['cli','cli-server'],true)) { http_response_code(404); exit; }

function redirectFixtureHelpers(): void
{
    // Load only function declarations; the installed bootstrap is never executed.
    $tokens=token_get_all(file_get_contents(dirname(__DIR__,2).'/includes/functions.php'),TOKEN_PARSE);
    $required=['check_value','websiteUrl','redirect']; $loaded=[];
    foreach ($tokens as $index=>$token) {
        if (!is_array($token) || $token[0]!==T_FUNCTION) continue;
        $nameIndex=$index+1;
        while (isset($tokens[$nameIndex]) && is_array($tokens[$nameIndex]) && $tokens[$nameIndex][0]===T_WHITESPACE) $nameIndex++;
        $name=$tokens[$nameIndex][1]??'';
        if (!in_array($name,$required,true)) continue;
        $code=''; $depth=0; $opened=false;
        for ($i=$index;isset($tokens[$i]);$i++) {
            $part=$tokens[$i]; $code.=is_array($part)?$part[1]:$part;
            if ($part==='{') { $depth++; $opened=true; }
            elseif ($part==='}' && --$depth===0 && $opened) break;
        }
        eval($code); $loaded[]=$name;
    }
    if (count($loaded)!==3) throw new RuntimeException('Cannot load the actual redirect helpers.');
}

$externalCases=[
    'vote'=> 'https://votes.example.invalid/server/42?vote=1&return=https%3A%2F%2Fgame.example.invalid%2F#daily',
    'http'=> 'http://votes.example.invalid:8080/vote?site=7',
    'uppercase'=> 'HTTPS://votes.example.invalid/vote',
    'paypal'=> 'https://www.paypal.com/checkoutnow?token=synthetic-only',
    'mercadopago'=> 'https://www.mercadopago.com.ar/checkout/v1/redirect?pref_id=synthetic-only',
    'tebex'=> 'https://checkout.tebex.io/basket/synthetic-only',
    'paymentwall'=> 'https://api.paymentwall.com/api/subscription?key=synthetic-only&uid=7',
    'xsolla'=> 'https://secure.xsolla.com/paystation4/?token=synthetic-only',
    'admin'=> 'https://game.example.invalid/cms/admincp/?module=cachemanager',
];
$invalidExternal=[
    'javascript'=>'javascript:alert(1)', 'data'=>'data:text/html,bad', 'file'=>'file:///private',
    'ftp'=>'ftp://example.invalid/file', 'relative'=>'//example.invalid/vote', 'nohost'=>'https:///vote',
    'header'=>"https://example.invalid/\r\nX-Injected: yes", 'backslash'=>'https://example.invalid\\evil/vote',
];

if (PHP_SAPI==='cli-server') {
    $fixture=realpath((string)getenv('WEBENGINE_REDIRECT_FIXTURE_ROOT'));
    if (!$fixture || realpath($_SERVER['DOCUMENT_ROOT'])!==$fixture) { http_response_code(403); exit; }
    require dirname(__DIR__,2).'/includes/backend/src/Http/Url.php';
    define('__BASE_URL__','https://game.example.invalid/cms/');
    redirectFixtureHelpers();
    $_SESSION=['userid'=>7,'username'=>'SyntheticFixture'];
    $_REQUEST=['page'=>'usercp','subpage'=>'voteshop'];
    function isLoggedIn(): bool { return true; }
    function csrf_validate(): bool { return ($_POST['csrf_token']??null)==='synthetic-only'; }
    function message($type,$text): void { throw new RuntimeException('Controller reported a fixture error.'); }
    class VoteShop {
        public function isActive(): bool { return true; }
        public function registerVote($id,$name,$site,$ip): void { header('X-Fixture-Vote-Credits: 1'); }
        public function findVoteSite($id): array { return ['url'=>$GLOBALS['externalCases']['vote']]; }
    }
    class RedirectFixtureShop {
        public function isActive(): bool { return true; }
        public function catalog(...$args): array {
            return [
                'presentation' => ['gateways' => []],
                'groups' => ['vip' => [], 'coins' => []]
            ];
        }
        public function vipProducts(): array { return []; }
        public function coinProducts(): array { return []; }
        public function availableGateways(): array { return []; }
        public function createOrder(...$args): string { header('X-Fixture-Orders: 1'); return str_repeat('a',64); }
        public function tebexCheckout(...$args): string { return $GLOBALS['externalCases']['tebex']; }
    }
    function backend() { return new class { public function services() { return new class {
        public function get($id) {
            if ($id === 'commerce.api') {
                return new class {
                    public function rewards() { return new VoteShop(); }
                    public function store() { return new RedirectFixtureShop(); }
                };
            }
            if ($id!=='payments.shop') throw new LogicException('Unexpected fixture service: '.$id);
            return new RedirectFixtureShop();
        }
    }; } }; }
    // The checkout's runtime seam is inert: no kernel, sessions, SQL or provider transport.
    eval('namespace WebEngine\\Backend\\Payments; final class Runtime { public static function boot($browser): void {} }');
    try {
        $case=$_GET['case']??'';
        if (isset($externalCases[$case])) redirect(3,$externalCases[$case]);
        if (isset($invalidExternal[$case])) redirect(3,$invalidExternal[$case]);
        switch ($case) {
            case 'internal': redirect(1,'usercp/voteshop/?tab=voting'); break;
            case 'login': register_shutdown_function(static function(): void { header('X-Fixture-Login-Return: '.($_SESSION['login_last_location']??'')); }); redirect(1,'login'); break;
            case 'default': redirect(); break;
            case 'external-empty': redirect(3); break;
            case 'delayed': redirect(2,'usercp/vipshop/?tab=orders',2); break;
            case 'internal-external': redirect(1,$externalCases['vote']); break;
            case 'traversal': redirect(1,'../private'); break;
            case 'community': require dirname(__DIR__,2).'/modules/usercp/voteshop.php'; break;
            case 'vipshop': require dirname(__DIR__,2).'/modules/usercp/vipshop.php'; break;
            case 'tebex-checkout': $_GET['token']=str_repeat('a',64); require dirname(__DIR__,2).'/includes/payments/tebex/checkout.php'; break;
            default: http_response_code(404);
        }
    } catch (InvalidArgumentException $error) { http_response_code(400); echo 'INVALID_DESTINATION'; }
    catch (Throwable $error) { http_response_code(500); echo 'FIXTURE_FAILED'; }
    exit;
}

$checks=0;
function redirectCheck(bool $ok,string $label): void { global $checks; if (!$ok) throw new RuntimeException('FAIL: '.$label); $checks++; }
function redirectCleanup(string $path,string $owned): void
{
    $parent=str_replace('\\','/',(string)realpath($owned)); $resolved=str_replace('\\','/',(string)realpath($path));
    if ($parent==='' || ($resolved!==$parent && strpos($resolved,$parent.'/')!==0) || is_link($path)) throw new RuntimeException('Unsafe redirect-fixture cleanup.');
    foreach (new DirectoryIterator($path) as $item) { if ($item->isDot()) continue; if ($item->isDir() && !$item->isLink()) redirectCleanup($item->getPathname(),$owned); else unlink($item->getPathname()); }
    rmdir($path);
}
$fixtureRoot=dirname(__DIR__).'/artifacts/url-redirect-'.bin2hex(random_bytes(8));
if (!mkdir($fixtureRoot,0700,true)) throw new RuntimeException('Cannot create owned redirect fixture.');
$process=null;
try {
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);
    if (!$socket) throw new RuntimeException('Cannot reserve redirect fixture port.');
    $address=stream_socket_get_name($socket,false); fclose($socket);
    $process=proc_open([PHP_BINARY,'-d','display_errors=0','-d','log_errors=0','-S',$address,'-t',$fixtureRoot,__FILE__],
        [0=>['pipe','r'],1=>['file',$fixtureRoot.'/server.log','a'],2=>['file',$fixtureRoot.'/server.log','a']],$pipes,dirname(__DIR__,2),
        array_merge(getenv(),['WEBENGINE_REDIRECT_FIXTURE_ROOT'=>realpath($fixtureRoot)]));
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated redirect fixture.');
    fclose($pipes[0]); $ready=false;
    for ($i=0;$i<40;$i++) { $probe=@fsockopen('127.0.0.1',(int)explode(':',$address)[1],$errno,$error,0.1); if ($probe) { fclose($probe); $ready=true; break; } usleep(50000); }
    redirectCheck($ready,'isolated loopback server');
    $request=static function(string $case,?array $post=null) use ($address): array {
        $headers=[]; $curl=curl_init('http://'.$address.'/?case='.rawurlencode($case));
        curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_TIMEOUT=>5,
            CURLOPT_HEADERFUNCTION=>static function($curl,string $line) use (&$headers): int { if (strpos($line,':')!==false) { [$key,$value]=explode(':',$line,2); $headers[strtolower($key)]=trim($value); } return strlen($line); }]);
        if ($post!==null) curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($post)]);
        $body=curl_exec($curl); $status=(int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE); curl_close($curl);
        if ($body===false) throw new RuntimeException('Isolated redirect request failed.');
        return [$status,$headers,$body];
    };
    foreach ($externalCases as $case=>$url) {
        [$status,$headers,$body]=$request($case);
        redirectCheck($status===302 && ($headers['location']??null)===$url && $body==='','exact external redirect: '.$case);
    }
    foreach (array_keys($invalidExternal) as $case) {
        [$status,$headers,$body]=$request($case);
        redirectCheck($status===400 && !isset($headers['location']) && !isset($headers['x-injected']),'unsafe external destination rejected: '.$case);
    }
    foreach (['internal'=>'https://game.example.invalid/cms/usercp/voteshop/?tab=voting','default'=>'https://game.example.invalid/cms/',
        'external-empty'=>'https://game.example.invalid/cms/','login'=>'https://game.example.invalid/cms/login'] as $case=>$url) {
        [$status,$headers]=$request($case);
        redirectCheck($status===302 && ($headers['location']??null)===$url,'internal/default redirect: '.$case);
        if ($case==='login') redirectCheck(($headers['x-fixture-login-return']??null)==='usercp/voteshop/','login return location preserved');
    }
    [$status,$headers,$body]=$request('delayed');
    redirectCheck($status===200 && $body==='<meta http-equiv="REFRESH" content="2;url=https://game.example.invalid/cms/usercp/vipshop/?tab=orders">','delayed internal VIP Shop redirect preserved');
    foreach (['internal-external','traversal'] as $case) { [$status,$headers]=$request($case); redirectCheck($status===400 && !isset($headers['location']),'internal path validation remains strict: '.$case); }
    [$status,$headers,$body]=$request('community',['submit_vote'=>'1','vote_site'=>'0','csrf_token'=>'synthetic-only']);
    redirectCheck($status===302 && ($headers['location']??null)===$externalCases['vote'] && $body==='','actual Community Rewards controller opens configured vote site');
    redirectCheck(($headers['x-fixture-vote-credits']??null)==='1','vote service invoked once before redirect');
    foreach (['paypal','mercadopago','test','tebex','paymentwall','xsolla'] as $gateway) {
        [$status,$headers]=$request('vipshop',['submit_order'=>'1','product'=>'synthetic','gateway'=>$gateway,'csrf_token'=>'synthetic-only']);
        redirectCheck($status===302 && ($headers['location']??null)==='https://game.example.invalid/cms/api/payments/'.$gateway.'.php?token='.str_repeat('a',64)
            && ($headers['x-fixture-orders']??null)==='1','actual VIP Shop order routes to gateway: '.$gateway);
    }
    [$status,$headers]=$request('tebex-checkout');
    redirectCheck($status===303 && ($headers['location']??null)===$externalCases['tebex'],'actual hosted Tebex checkout redirects directly to external URL');
    echo 'PASS: '.$checks.' URL/redirect checks. Isolated HTTP and synthetic rewards/orders only; no external URLs followed.'."\n";
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    redirectCleanup($fixtureRoot,$fixtureRoot);
}
