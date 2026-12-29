<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Each actual module runs in a CLI child with only the controlled helpers below.
if (($argv[1] ?? '') === '--worker') {
    $input = json_decode((string)base64_decode($argv[2] ?? '', true), true, 512, JSON_THROW_ON_ERROR);
    $allowed = ['register','forgotpassword','verifyemail','usercp/mypassword','usercp/myemail'];
    if (!is_array($input) || !in_array($input['module'] ?? null, $allowed, true)) throw new LogicException('Invalid fixture module.');
    define('__BASE_URL__', 'https://fixture.invalid/');
    $controllerCalls = []; $controllerMessages = []; $controllerRedirects = []; $controllerNotices = [];
    $controllerAccounts = 0; $controllerCommons = 0; $controllerCsrf = 0;
    $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
    $_SESSION = ['userid' => 1, 'username' => 'Player', 'language_display' => $input['language'], 'mu_js_token' => '0123456789abcdef0123456789abcdef'];
    $rateKey = 'reg_'.hash('sha256', $_SERVER['REMOTE_ADDR']);
    $_SESSION[$rateKey.'_n'] = $input['rate_count']; $_SESSION[$rateKey.'_t'] = $input['rate_first'];
    $_GET = array_replace(['op'=>null,'uid'=>null,'ac'=>null,'user'=>null,'email'=>null,'key'=>null,'ui'=>null,'ue'=>null], $input['get']);
    $_POST = array_replace(['webengineRegister_submit'=>null,'webengineEmail_submit'=>null,'webenginePassword_submit'=>null], $input['post']);
    $_REQUEST = ['page' => strpos($input['module'], 'usercp/') === 0 ? 'usercp' : $input['module'], 'subpage' => strpos($input['module'], 'usercp/') === 0 ? basename($input['module']) : ''];
    class ControllerFixtureRedirect extends Error {}
    class Connection { public static function Database($name) { throw new LogicException('Controller fixture must not resolve connections.'); } }
    class Account {
        public function __construct() { ++$GLOBALS['controllerAccounts']; }
        public function __call($method, $arguments) {
            $GLOBALS['controllerCalls'][] = [$method, $arguments];
            if ($GLOBALS['input']['account_failure']) throw new Exception('SYNTHETIC_ACCOUNT_FAILURE');
            if ($method === 'registerAccount') {
                if ($GLOBALS['input']['registration_mode'] === 'immediate') redirect(1, 'usercp/myaccount');
                if ($GLOBALS['input']['registration_mode'] === 'delayed') { message('success','success_1'); redirect(2,'login/',5); }
            }
        }
    }
    class common {
        public function __construct() { ++$GLOBALS['controllerCommons']; }
        public function hasActivePasswordChangeRequest($id): bool {
            $GLOBALS['controllerCalls'][] = ['hasActivePasswordChangeRequest', [$id]];
            return $GLOBALS['input']['pending'];
        }
    }
    function check_value($value): bool { return $value !== null && $value !== '' && $value !== false; }
    function isLoggedIn(): bool { return $GLOBALS['input']['logged_in']; }
    function mconfig($key) {
        if ($key === 'active') return $GLOBALS['input']['active'];
        if ($key === 'change_password_email_verification' || $key === 'require_verification') return $GLOBALS['input']['verification'];
        throw new LogicException('Unexpected controller configuration read.');
    }
    function lang($key, $return = true) { return $key; }
    function websiteUrl($path = '', array $query = []) { return __BASE_URL__.$path; }
    function Decode($value) { return $value; } function Decode_id($value) { return $value; }
    function csrf_validate(): bool { ++$GLOBALS['controllerCsrf']; return $GLOBALS['input']['csrf']; }
    function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture-token">'; }
    function message(...$arguments): void { $GLOBALS['controllerMessages'][] = $arguments; }
    function redirect(...$arguments): void {
        $GLOBALS['controllerRedirects'][] = $arguments;
        $type = $arguments[0] ?? 1; $location = $arguments[1] ?? null;
        if ($location === 'login') $_SESSION['login_last_location'] = $_REQUEST['page'].'/'.(check_value($_REQUEST['subpage']) ? $_REQUEST['subpage'].'/' : '');
        if ($type === 2) { echo '<meta http-equiv="REFRESH" content="'.($arguments[2] ?? 0).';url='.__BASE_URL__.$location.'">'; return; }
        throw new ControllerFixtureRedirect();
    }
    set_error_handler(static function (int $severity): bool { $GLOBALS['controllerNotices'][] = $severity; return true; });
    $redirected = false; ob_start();
    try { require dirname(__DIR__, 2).'/modules/'.$input['module'].'.php'; }
    catch (ControllerFixtureRedirect $redirect) { $redirected = true; }
    $html = ob_get_clean(); restore_error_handler();
    echo json_encode(['html'=>$html,'calls'=>$controllerCalls,'messages'=>$controllerMessages,'redirects'=>$controllerRedirects,
        'accounts'=>$controllerAccounts,'commons'=>$controllerCommons,'csrf'=>$controllerCsrf,'session'=>$_SESSION,
        'redirected'=>$redirected,'notices'=>$controllerNotices], JSON_THROW_ON_ERROR);
    exit;
}
require_once dirname(__DIR__, 2).'/includes/backend/autoload.php';
$checks = 0; $controllerMarkupHashes = [];
function workflowControllerCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function workflowControllerRun(string $module, array $options = []): array {
    $input = array_replace(['module'=>$module,'language'=>'en','logged_in'=>false,'active'=>true,'csrf'=>true,'verification'=>false,
        'pending'=>false,'account_failure'=>false,'registration_mode'=>'return','rate_count'=>0,'rate_first'=>0,'get'=>[],'post'=>[]], $options);
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', base64_encode(json_encode($input, JSON_THROW_ON_ERROR))],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, dirname(__DIR__,2));
    if (!is_resource($process)) throw new RuntimeException('Could not start controller fixture.');
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $status = proc_close($process);
    if ($status !== 0 || $errors !== '') throw new RuntimeException('Controller fixture worker failed.');
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}
function workflowControllerXPath(string $html): DOMXPath {
    $document = new DOMDocument(); $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<meta charset="UTF-8">'.$html, LIBXML_NONET); libxml_clear_errors(); libxml_use_internal_errors($previous);
    return new DOMXPath($document);
}
$registrationPost = ['webengineRegister_submit'=>'submit','webengineRegister_user'=>'NewUser','webengineRegister_pwd'=>'Good!secret','webengineRegister_pwdc'=>'Good!secret','webengineRegister_email'=>'new@example.test'];
$passwordPost = ['webenginePassword_submit'=>'submit','webenginePassword_current'=>'Old!secret','webenginePassword_new'=>'Next!secret','webenginePassword_newconfirm'=>'Next!secret'];
$emailPost = ['webengineEmail_submit'=>'submit','webengineEmail_newemail'=>'next@example.test'];
$rateKey = 'reg_'.hash('sha256','192.0.2.1');
foreach (['en'=>'Begin your legend','es'=>'Comenzá tu leyenda','pt'=>'Comece sua lenda','fr'=>'Begin your legend'] as $language => $title) {
    $view = workflowControllerRun('register', ['language'=>$language]); $xpath = workflowControllerXPath($view['html']);
    workflowControllerCheck(trim($xpath->query('//h1')->item(0)->textContent) === $title, 'Registration keeps translated title/fallback: '.$language);
    workflowControllerCheck($xpath->query('//form[@method="post"]')->length === 1 && $xpath->query('//input[@name="csrf_token"]')->length === 1
        && $xpath->query('//input[@name="mu_tk"]')->length === 1 && $xpath->query('//input[@name="mu_ts"]')->length === 1, 'Registration GET retains token/form contracts: '.$language);
    workflowControllerCheck($xpath->query('//input[@type="password"]')->length === 2 && $xpath->query('//input[@name="webengineRegister_user"]')->item(0)->getAttribute('maxlength') === '10'
        && $view['accounts'] === 0 && $view['csrf'] === 0 && $view['messages'] === [], 'Registration GET constructs no account or submission checks: '.$language);
    workflowControllerCheck($xpath->query('//form[@data-auth-session-url="https://fixture.invalid/api/v1/session" and @data-auth-session-error]')->length===1
        && $xpath->query('//script[@src="https://fixture.invalid/templates/default/js/auth-session.js?v=1" and @defer]')->length===1,'Registration includes same-origin session recovery: '.$language);
    // Compare the pre-existing UI after removing only the separately requested recovery hooks.
    // The reviewed fixture is compared as canonical content: a checkout's line endings
    // must not decide whether the rendered markup is the reviewed one.
    $legacyHtml=preg_replace('/ data-auth-session-url="[^"]*" data-auth-session-error="[^"]*"/','',$view['html']);
    $legacyHtml=preg_replace('~<script src="https://fixture.invalid/templates/default/js/auth-session.js\?v=1" defer></script>\R~','',$legacyHtml);
    $controllerMarkupHashes['register.'.$language] = \WebEngine\Backend\Integrity\CanonicalContent::digest($legacyHtml);
}
foreach ([['forgotpassword','webengineEmail_current',false],['usercp/mypassword','webenginePassword_current',true],['usercp/myemail','webengineEmail_newemail',true]] as [$module,$field,$signedIn]) {
    $view = workflowControllerRun($module,['logged_in'=>$signedIn]); $xpath = workflowControllerXPath($view['html']);
    workflowControllerCheck($xpath->query('//form[@method="post"]')->length === 1 && $xpath->query('//input[@name="'.$field.'"]')->length === 1, 'Existing GET form field/POST method preserved: '.$module);
    workflowControllerCheck($view['accounts'] === 0 && $view['csrf'] === 0 && !$view['redirected'], 'GET form performs no mutation/CSRF submission: '.$module);
    $controllerMarkupHashes[$module.'.en'] = \WebEngine\Backend\Integrity\CanonicalContent::digest($view['html']);
}
foreach (['register','forgotpassword'] as $module) {
    $view = workflowControllerRun($module,['logged_in'=>true]);
    workflowControllerCheck($view['redirected'] && $view['redirects'] === [[]] && $view['accounts'] === 0 && $view['html'] === '', 'Signed-in public account form exits via home redirect: '.$module);
}
foreach (['usercp/mypassword','usercp/myemail'] as $module) {
    $view = workflowControllerRun($module);
    workflowControllerCheck($view['redirected'] && $view['redirects'] === [[1,'login']] && $view['accounts'] === 0
        && $view['session']['login_last_location'] === $module.'/', 'Signed-out private form retains login return route: '.$module);
}
foreach (['register','forgotpassword','usercp/mypassword','usercp/myemail'] as $module) {
    $view = workflowControllerRun($module,['active'=>false,'logged_in'=>strpos($module,'usercp/')===0]);
    workflowControllerCheck($view['messages'] === [['error',$module === 'register' ? 'error_17' : 'error_47']] && $view['accounts'] === 0 && strpos($view['html'],'<form') === false, 'Inactive module prevents account construction/form: '.$module);
}
$view = workflowControllerRun('register',['post'=>$registrationPost]);
workflowControllerCheck($view['calls'] === [['registerAccount',['NewUser','Good!secret','Good!secret','new@example.test']]] && $view['csrf'] === 1, 'Registration forwards exact fields after CSRF check');
workflowControllerCheck($view['session'][$rateKey.'_n'] === 1 && $view['session'][$rateKey.'_t'] > 0 && !$view['redirected'], 'Successful returning registration increments session IP rate count');
foreach ([['csrf'=>false],['rate_count'=>3,'rate_first'=>time()],['post'=>array_replace($registrationPost,['webengineRegister_email'=>'bad-email'])],
    ['post'=>array_replace($registrationPost,['webengineRegister_user'=>'Bad_User'])],['account_failure'=>true]] as $options) {
    $view = workflowControllerRun('register',array_replace(['post'=>$registrationPost],$options));
    workflowControllerCheck(count($view['messages']) === 1 && $view['messages'][0][0] === 'error' && strpos($view['html'],'<form') !== false, 'Rejected registration retains message and usable form');
    workflowControllerCheck($view['session'][$rateKey.'_n'] === ($options['rate_count'] ?? 0), 'Failed registration does not increment throttle');
    workflowControllerCheck(count($view['calls']) === (!empty($options['account_failure']) ? 1 : 0), 'Invalid CSRF/rate/email/username reject before account work');
}
$view = workflowControllerRun('register',['post'=>$registrationPost,'rate_count'=>3,'rate_first'=>time()-1801]);
workflowControllerCheck(count($view['calls']) === 1 && $view['session'][$rateKey.'_n'] === 1 && $view['session'][$rateKey.'_t'] > time()-10, 'Expired registration rate window starts fresh after 30 minutes');
$first = time()-10; $view = workflowControllerRun('register',['post'=>$registrationPost,'rate_count'=>2,'rate_first'=>$first]);
workflowControllerCheck($view['session'][$rateKey.'_n'] === 3 && $view['session'][$rateKey.'_t'] === $first, 'Active rate window keeps its original timestamp');
$view = workflowControllerRun('register',['post'=>$registrationPost,'registration_mode'=>'immediate']);
workflowControllerCheck($view['redirected'] && $view['session'][$rateKey.'_n'] === 0 && strpos($view['html'],'<form') === false, 'Automatic login exit retains existing pre-increment throttle behavior');
$view = workflowControllerRun('register',['post'=>$registrationPost,'registration_mode'=>'delayed']);
workflowControllerCheck(!$view['redirected'] && $view['session'][$rateKey.'_n'] === 1 && strpos($view['html'],'5;url=https://fixture.invalid/login/') !== false && strpos($view['html'],'<form') !== false, 'Delayed signup redirect returns so rate counter/form remain');

$view = workflowControllerRun('forgotpassword',['post'=>['webengineEmail_submit'=>'submit','webengineEmail_current'=>'player@example.test']]);
workflowControllerCheck($view['calls'] === [['passwordRecoveryProcess',['player@example.test','192.0.2.1']]] && $view['csrf'] === 1, 'Recovery POST forwards original email/IP after the CSRF check');
$view = workflowControllerRun('forgotpassword',['csrf'=>false,'post'=>['webengineEmail_submit'=>'submit','webengineEmail_current'=>'player@example.test']]);
workflowControllerCheck($view['calls'] === [] && $view['messages'] === [['error','error_31']] && strpos($view['html'],'<form') !== false, 'Rejected recovery request CSRF never reaches the account workflow');
$view = workflowControllerRun('forgotpassword',['get'=>['ui'=>'1','ue'=>'player@example.test','key'=>'synthetic-key'],'post'=>['webengineEmail_submit'=>'submit','webengineEmail_current'=>'other@example.test']]);
workflowControllerCheck($view['calls'] === [['passwordRecoveryVerificationProcess',['1','player@example.test','synthetic-key']]] && strpos($view['html'],'<form') !== false, 'Complete recovery GET takes precedence over submitted form and opens the new password form');
$view = workflowControllerRun('forgotpassword',['get'=>['ui'=>'1','key'=>'synthetic-key'],'post'=>['webenginePassword_submit'=>'submit','webenginePassword_new'=>'Member!secret','webenginePassword_confirm'=>'Member!secret']]);
workflowControllerCheck($view['calls'] === [['passwordRecoveryVerificationProcess',['1','','synthetic-key']],['passwordRecoveryCompleteProcess',['1','','synthetic-key','Member!secret','Member!secret']]]
    && $view['csrf'] === 1, 'Recovery link POST completes the password chosen by the member');
$view = workflowControllerRun('forgotpassword',['get'=>['ui'=>'1','key'=>'synthetic-key'],'csrf'=>false,'post'=>['webenginePassword_submit'=>'submit','webenginePassword_new'=>'Member!secret','webenginePassword_confirm'=>'Member!secret']]);
workflowControllerCheck(count($view['calls']) === 1 && $view['messages'] === [['error','error_31']] && strpos($view['html'],'<form') !== false, 'Rejected recovery completion CSRF never writes the new password');
$view = workflowControllerRun('forgotpassword',['get'=>['ui'=>'1','ue'=>'player@example.test'],'account_failure'=>true,'post'=>['webengineEmail_submit'=>'submit','webengineEmail_current'=>'player@example.test']]);
workflowControllerCheck($view['calls'][0][0] === 'passwordRecoveryProcess' && $view['messages'] === [['error','SYNTHETIC_ACCOUNT_FAILURE']] && strpos($view['html'],'<form') !== false, 'Incomplete recovery GET falls back to request form/error mapping');
foreach ([false,true] as $verification) {
    $view = workflowControllerRun('usercp/mypassword',['logged_in'=>true,'verification'=>$verification,'post'=>$passwordPost]);
    $expected = ['changePasswordProcess', [1,'Player','Old!secret','Next!secret','Next!secret']];
    if ($verification) { $expected[0] .= '_verifyEmail'; $expected[1][] = '192.0.2.1'; }
    workflowControllerCheck(end($view['calls']) === $expected && $view['accounts'] === 1 && $view['csrf'] === 0, 'Password POST selects exact verification path/arguments');
    workflowControllerCheck(count($view['calls']) === ($verification ? 2 : 1) && $view['commons'] === 1 && strpos($view['html'],'<form') !== false, 'Password request precheck remains conditional and form survives');
}
$view = workflowControllerRun('usercp/mypassword',['logged_in'=>true,'verification'=>true,'pending'=>true,'post'=>$passwordPost]);
workflowControllerCheck($view['calls'] === [['hasActivePasswordChangeRequest',[1]]] && $view['messages'] === [['error','error_19']] && $view['accounts'] === 0 && strpos($view['html'],'<form') === false, 'Active password request blocks module before account call/form');
$view = workflowControllerRun('usercp/mypassword',['logged_in'=>true,'account_failure'=>true,'post'=>$passwordPost]);
workflowControllerCheck($view['messages'] === [['error','SYNTHETIC_ACCOUNT_FAILURE']] && strpos($view['html'],'<form') !== false, 'Password service failure retains module message/form');
foreach ([false,true] as $verification) {
    $view = workflowControllerRun('usercp/myemail',['logged_in'=>true,'verification'=>$verification,'post'=>$emailPost]);
    workflowControllerCheck($view['calls'] === [['changeEmailAddress',[1,'next@example.test','192.0.2.1']]] && $view['csrf'] === 0, 'Email POST retains account/address/IP arguments');
    workflowControllerCheck($view['messages'] === [['success',$verification ? 'success_19' : 'success_20']] && strpos($view['html'],'<form') !== false, 'Email module selects existing requested/changed success text');
}
$view = workflowControllerRun('usercp/myemail',['logged_in'=>true,'account_failure'=>true,'post'=>$emailPost]);
workflowControllerCheck($view['messages'] === [['error','SYNTHETIC_ACCOUNT_FAILURE']] && strpos($view['html'],'<form') !== false, 'Email failure keeps original error message and form');
foreach ([[1,['uid'=>'1','ac'=>'123456'],'changePasswordVerificationProcess',['1','123456']],
    [2,['user'=>'Verify','key'=>'synthetic-key'],'verifyRegistrationProcess',['Verify','synthetic-key']],
    [3,['uid'=>'1','email'=>'next@example.test','key'=>'synthetic-key'],'changeEmailVerificationProcess',['1','next@example.test','synthetic-key']],
    [99,['uid'=>'1','email'=>'next@example.test','key'=>'synthetic-key'],'changeEmailVerificationProcess',['1','next@example.test','synthetic-key']]] as [$operation,$fields,$method,$arguments]) {
    $view = workflowControllerRun('verifyemail',['active'=>false,'get'=>array_replace(['op'=>$operation],$fields)]);
    workflowControllerCheck($view['calls'] === [[$method,$arguments]] && !$view['redirected'], 'Verification GET preserves op routing including legacy default operation');
    workflowControllerCheck($view['messages'] === (in_array($operation,[3,99],true) ? [['success','success_20']] : []) && strpos($view['html'],'page-container') !== false, 'Verification wrapper/success ownership remains compatible');
}
foreach ([[],['op'=>1,'uid'=>'1'],['op'=>2,'user'=>'Verify'],['op'=>3,'uid'=>'1','email'=>'next@example.test']] as $get) {
    $view = workflowControllerRun('verifyemail',['get'=>$get]);
    workflowControllerCheck($view['redirected'] && $view['redirects'] === [[]] && $view['accounts'] === 0, 'Incomplete verification exits through existing default redirect');
}
$view = workflowControllerRun('verifyemail',['get'=>['op'=>3,'uid'=>'1','email'=>'next@example.test','key'=>'synthetic-key'],'account_failure'=>true]);
workflowControllerCheck($view['messages'] === [['error','SYNTHETIC_ACCOUNT_FAILURE']] && !$view['redirected'], 'Verification service failure preserves error adapter');
foreach (['register.en'=>'9d65e8922ce9a0e445f708110b56d6d8c64e09ec9ebe56dbab526e0fa1f57701',
    'register.es'=>'7717f85c71f17c636d606c573d1674e569adacedf4af9e54853e3878f2ac5d6a',
    'register.pt'=>'ae6a40f37fa21f0c88716a67b1b402372d780df0b94e720f0778ec9d6e07da8e',
    'register.fr'=>'9d65e8922ce9a0e445f708110b56d6d8c64e09ec9ebe56dbab526e0fa1f57701',
    'forgotpassword.en'=>'73d66f2ea3781b8bfbae35e8276105342c843ea0288f48900a05835f39ce12b9',
    'usercp/mypassword.en'=>'24b37b35789801ce04fa2213a80197f2c104e2fd5e65c1c24b33c2345a52d351',
    'usercp/myemail.en'=>'726e28b30da63a4cdd7b9fef82c5c956620de031a0b515b3b65c52b2b83687d0'] as $case => $baseline) {
    if (!in_array('--markup-hashes', $argv, true)) workflowControllerCheck($controllerMarkupHashes[$case] === $baseline, 'Actual form HTML matches the reviewed fixture exactly: '.$case);
}
if (in_array('--markup-hashes',$argv,true)) echo json_encode($controllerMarkupHashes,JSON_THROW_ON_ERROR)."\n";
echo "PASS: $checks account controller form/session/redirect contracts. Actual modules in synthetic CLI workers; no installed bootstrap/DB/mail/HTTP.\n";
