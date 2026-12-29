<?php
declare(strict_types=1);
/**
 * Copied production entry adapters against an entirely owned temporary application.
 * CLI only: no HTTP server, installed configuration, database, scheduler or provider transport.
 * Native CLI does not expose response headers; header behavior remains unexecuted here.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$entryChecks = 0;
function entryCheck(bool $ok, string $label): void
{
    global $entryChecks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$entryChecks;
}
function entryWrite(string $root, string $relative, string $source): void
{
    $path = $root.'/'.$relative;
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
    if (file_put_contents($path, $source) === false) throw new RuntimeException('Could not write owned entry fixture.');
}
function entryCleanup(string $path, string $ownedRoot): void
{
    if (!file_exists($path) && !is_link($path)) return;
    $resolvedRoot = str_replace('\\', '/', (string)realpath($ownedRoot));
    $resolvedPath = str_replace('\\', '/', (string)realpath($path));
    if ($resolvedRoot === '' || ($resolvedPath !== $resolvedRoot
        && strpos($resolvedPath, $resolvedRoot.'/') !== 0)) {
        throw new RuntimeException('Refusing cleanup outside the owned entry fixture.');
    }
    foreach (new DirectoryIterator($path) as $item) {
        if ($item->isDot()) continue;
        if ($item->isDir() && !$item->isLink()) entryCleanup($item->getPathname(), $ownedRoot);
        else unlink($item->getPathname());
    }
    rmdir($path);
}
function entryRun(string $root, string $scenario, string $method = 'GET'): array
{
    $resultFile = $root.'/results/'.$scenario.'-'.$method.'.json';
    $log = $root.'/includes/logs/backend.jsonl';
    if (is_file($log)) unlink($log);
    // Array argv bypasses the command shell on Windows and preserves literal arguments.
    $process = proc_open([PHP_BINARY, $root.'/worker.php', $scenario, $method, $resultFile],
        [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('Could not start owned entry worker.');
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($process);
    entryCheck($exit === 0, $scenario.' worker exits successfully');
    entryCheck($stdout === '' && $stderr === '', $scenario.' emits no unmanaged output');
    entryCheck(is_file($resultFile), $scenario.' shutdown captures its response');
    $result = json_decode((string)file_get_contents($resultFile), true, 32, JSON_THROW_ON_ERROR);
    $rows = [];
    if (is_file($log)) {
        foreach (file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $rows[] = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
        }
    }
    $result['logs'] = $rows;
    entryCheck(strpos(json_encode($rows), 'Sensitive fixture failure details') === false,
        $scenario.' diagnostics discard synthetic private exception text');
    return $result;
}
function entryEnvelope(array $result, int $status, string $message, string $label): array
{
    entryCheck($result['status'] === $status, $label.' HTTP status');
    $body = json_decode($result['body'], true, 32, JSON_THROW_ON_ERROR);
    entryCheck($body['error']['status'] === $status && $body['error']['message'] === $message,
        $label.' keeps the API error envelope');
    entryCheck(preg_match('/^[a-f0-9]{16}$/D', $body['error']['request_id']) === 1,
        $label.' keeps the 16-hex request ID format');
    entryCheck($body['error']['request_id'] === $result['request_id'], $label.' shares the entry context ID');
    return $body;
}

$sourceRoot = dirname(__DIR__, 2);
$fixtureRoot = sys_get_temp_dir().'/webengine-entry-diagnostics-'.bin2hex(random_bytes(8));
foreach (['includes/logs', 'results'] as $directory) mkdir($fixtureRoot.'/'.$directory, 0700, true);
try {
    foreach (['index.php', 'admincp/index.php', 'api/v1/index.php', 'api/online.php',
        'includes/backend/src/Payments/Runtime.php', 'includes/error.html'] as $path) {
        entryWrite($fixtureRoot, $path, (string)file_get_contents($sourceRoot.'/'.$path));
    }
    entryWrite($fixtureRoot, 'includes/backend/autoload.php', '<?php require_once '.
        var_export($sourceRoot.'/includes/backend/autoload.php', true).';');
    // Owned theme assets. The configured theme serves its own error stylesheet, the
    // fallback theme does too, and one installed theme deliberately lacks it.
    foreach (['templates/fixture-theme/css/components/error.css','templates/default/css/components/error.css'] as $path) {
        entryWrite($fixtureRoot, $path, "/* Owned fixture theme stylesheet. */\n");
    }
    entryWrite($fixtureRoot, 'templates/theme-without-error/css/components/site.css', "/* Owned fixture theme without an error stylesheet. */\n");
    entryWrite($fixtureRoot, 'includes/webengine.php', <<<'PHP'
<?php
if ($GLOBALS['fixture_mode'] === 'runtime-browser') {
    $GLOBALS['fixture_runtime'][] = 'browser';
    echo 'Fixture browser CMS';
    return;
}
if (strpos($GLOBALS['fixture_mode'], 'admin-') === 0) {
    define('__PATH_ADMINCP_INC__', __DIR__.'/../admincp/inc/');
    $_SESSION = ['username'=>'FixtureStaff', 'admincp_rotated'=>true, 'admincp_bound_ip'=>'192.0.2.1'];
    if ($GLOBALS['fixture_mode'] === 'admin-failure') throw new RuntimeException('Sensitive fixture failure details');
    return 1;
}
$config = ['website_template'=>$GLOBALS['fixture_mode'] === 'website-missing-theme' ? 'theme-without-error' : 'fixture-theme'];
ob_start();
echo 'Unfinished fixture output';
if (in_array($GLOBALS['fixture_mode'], ['website-failure','website-missing-theme'], true)) throw new RuntimeException('Sensitive fixture failure details');
PHP
    );
    entryWrite($fixtureRoot, 'admincp/inc/functions.php', '<?php /* Owned empty admin functions fixture. */');
    entryWrite($fixtureRoot, 'admincp/inc/check.php', '<?php /* Owned empty admin configuration check fixture. */');
    entryWrite($fixtureRoot, 'admincp/inc/security.php', <<<'PHP'
<?php
throw new \WebEngine\Backend\Http\Exception(419, 'Please <retry> this safe request.', ['Retry-After'=>'7']);
PHP
    );
    entryWrite($fixtureRoot, 'api/bootstrap.php', <<<'PHP'
<?php
if (in_array($GLOBALS['fixture_mode'], ['v1-failure','online-failure'], true)) {
    throw new RuntimeException('Sensitive fixture failure details');
}
if ($GLOBALS['fixture_mode'] === 'v1-expected') {
    throw new \WebEngine\Backend\Http\Exception(419, 'A safe request token is required.', ['Retry-After'=>'7']);
}
return backend();
PHP
    );
    entryWrite($fixtureRoot, 'modules/usercp/expected.php', '<?php throw new DomainException("A safe fixture validation message.");');
    entryWrite($fixtureRoot, 'modules/usercp/crash.php', <<<'PHP'
<?php
$GLOBALS['fixture_thrown_error'] = new Error('Sensitive fixture failure details');
throw $GLOBALS['fixture_thrown_error'];
PHP
    );
    entryWrite($fixtureRoot, 'includes/payments/paypal/endpoint.php', <<<'PHP'
<?php
if ($GLOBALS['fixture_mode'] === 'payment-success') {
    http_response_code(202);
    echo 'Fixture provider acknowledgment';
    return;
}
throw new RuntimeException('Sensitive fixture failure details');
PHP
    );
    entryWrite($fixtureRoot, 'includes/functions.php', '<?php $GLOBALS["fixture_runtime"][] = "functions";');
    entryWrite($fixtureRoot, 'includes/config/timezone.php', '<?php $GLOBALS["fixture_runtime"][] = "timezone";');
    entryWrite($fixtureRoot, 'includes/config/webengine.tables.php', '<?php $GLOBALS["fixture_runtime"][] = "tables";');
    entryWrite($fixtureRoot, 'includes/config/compatibility.php', '<?php $GLOBALS["fixture_runtime"][] = "compatibility"; $webengine = ["file_compatibility"=>["fixture"=>true]];');
    entryWrite($fixtureRoot, 'worker.php', <<<'PHP'
<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(64);
require __DIR__.'/includes/backend/autoload.php';
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\RequestContext;
final class EntryFixtureConfiguration {
    public function legacy(): array { return ['server_files'=>'fixture']; }
}
final class EntryFixtureKernel {
    public function root(): string { return __DIR__; }
    public function settings(): array { return ['api'=>['max_body_bytes'=>1024], 'diagnostics'=>['mode'=>'production']]; }
    public function legacyEnabled(string $module): bool { return true; }
    public function config(): EntryFixtureConfiguration { return new EntryFixtureConfiguration(); }
    // The boot path resolves game configuration through one authority.
    public function loadGameConfiguration(): array {
        $webengine = [];
        $file = __DIR__.'/includes/config/compatibility.php';
        if (is_file($file)) require $file;
        $profile = 'fixture';
        if (!isset($webengine['file_compatibility'][$profile])) throw new RuntimeException('Game profile is not registered.');
        $GLOBALS['fixture_runtime'][] = 'profile.'.$profile;
        return ['fixture'=>'active'];
    }
    public function handle($request, ?string $requestId = null): Response {
        $GLOBALS['fixture_kernel_id'] = $requestId;
        $GLOBALS['fixture_kernel_path'] = $request->path;
        if ($GLOBALS['fixture_mode'] === 'v1-handle-failure') throw new RuntimeException('Sensitive fixture failure details');
        if ($GLOBALS['fixture_mode'] === 'online-kernel-failure') {
            return new Response(['error'=>['status'=>500, 'message'=>'An internal error occurred.', 'request_id'=>$requestId]], 500, ['X-Request-ID'=>$requestId]);
        }
        $data = strpos($GLOBALS['fixture_mode'], 'online-') === 0 ? ['online'=>7] : ['ready'=>true];
        return new Response(['data'=>$data], 200, ['X-Request-ID'=>$requestId]);
    }
}
function backend(): EntryFixtureKernel { static $kernel; return $kernel ?? ($kernel = new EntryFixtureKernel()); }
function check_value($value): bool { return $value !== null && $value !== ''; }
function isLoggedIn(): bool { return true; }
function canAccessAdminCP($name): bool { return true; }
function loadModuleConfigs($module): void { $GLOBALS['fixture_config_module'] = $module; }
function message($type, $message): void {
    $GLOBALS['fixture_messages'][] = [$type, $message];
    echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
}
$mode = $argv[1] ?? '';
$method = $argv[2] ?? '';
$resultFile = $argv[3] ?? '';
$allowed = ['website-failure','website-missing-theme','admin-failure','admin-expected','v1-success','v1-expected','v1-failure',
    'v1-handle-failure','online-success','online-failure','online-kernel-failure','module-expected',
    'module-crash','module-missing','payment-failure','payment-success','runtime-browser','runtime-callback'];
if (!in_array($mode, $allowed, true) || !in_array($method, ['GET','HEAD'], true)
    || realpath(dirname($resultFile)) !== realpath(__DIR__.'/results')) exit(64);
$GLOBALS['fixture_mode'] = $mode;
$GLOBALS['fixture_messages'] = [];
$GLOBALS['fixture_runtime'] = [];
$_SERVER = ['REQUEST_METHOD'=>$method, 'REQUEST_URI'=>'/api/v1/health', 'REMOTE_ADDR'=>'192.0.2.1',
    'SCRIPT_NAME'=>'/index.php', 'SCRIPT_FILENAME'=>__DIR__.'/index.php'];
$_GET = []; $_POST = []; $_SESSION = [];
ErrorHandler::install(__DIR__);
$parentContext = RequestContext::start('fixture', 'entry', '0123456789abcdef');
ob_start();
register_shutdown_function(static function () use ($resultFile, $parentContext): void {
    $body = '';
    while (ob_get_level() > 0) $body = ob_get_clean().$body;
    $context = RequestContext::current();
    $result = ['status'=>http_response_code() ?: 200, 'body'=>$body, 'request_id'=>$context ? $context->id() : null,
        'parent_restored'=>$context === $parentContext, 'kernel_id'=>$GLOBALS['fixture_kernel_id'] ?? null,
        'kernel_path'=>$GLOBALS['fixture_kernel_path'] ?? null, 'messages'=>$GLOBALS['fixture_messages'],
        'same_throwable'=>$GLOBALS['fixture_same_throwable'] ?? null, 'runtime'=>$GLOBALS['fixture_runtime'],
        'display_errors'=>(string)ini_get('display_errors'), 'log_errors'=>(string)ini_get('log_errors')];
    file_put_contents($resultFile, json_encode($result, JSON_THROW_ON_ERROR));
    ErrorHandler::uninstall();
});
if (in_array($mode, ['website-failure','website-missing-theme'], true)) { require __DIR__.'/index.php'; return; }
if (strpos($mode, 'admin-') === 0) {
    $_SERVER['SCRIPT_NAME'] = '/admincp/index.php';
    require __DIR__.'/admincp/index.php'; return;
}
if (strpos($mode, 'v1-') === 0) { require __DIR__.'/api/v1/index.php'; return; }
if (strpos($mode, 'online-') === 0) { require __DIR__.'/api/online.php'; return; }
if (strpos($mode, 'module-') === 0) {
    define('__PATH_MODULES__', __DIR__.'/modules/');
    define('__BASE_URL__', 'https://fixture.invalid/');
    $handler = new Handler();
    if ($mode === 'module-expected') $handler->loadModule('usercp', 'expected');
    elseif ($mode === 'module-missing') $handler->loadModule('usercp', 'missing');
    else {
        try { $handler->loadModule('usercp', 'crash'); }
        catch (Throwable $error) {
            $GLOBALS['fixture_same_throwable'] = $error === $GLOBALS['fixture_thrown_error'];
            ErrorHandler::report($error, 'website', 'bootstrap');
        }
    }
    return;
}
if (strpos($mode, 'payment-') === 0) {
    \WebEngine\Backend\Payments\Endpoint::dispatch('paypal'); return;
}
require __DIR__.'/includes/backend/src/Payments/Runtime.php';
\WebEngine\Backend\Payments\Runtime::boot($mode === 'runtime-browser');
PHP
    );

    $website = entryRun($fixtureRoot, 'website-failure');
    entryCheck($website['status'] === 503, 'Website bootstrap failure retains 503');
    entryCheck(strpos($website['body'], 'The website is temporarily unavailable. Reference: '.$website['request_id']) !== false,
        'Website failure retains HTML reference text');
    entryCheck(strpos($website['body'], '/templates/fixture-theme/css/components/error.css') !== false,
        'Website failure retains configured theme CSS URL');
    $missingTheme = entryRun($fixtureRoot, 'website-missing-theme');
    entryCheck($missingTheme['status'] === 503, 'Website failure without a theme error stylesheet retains 503');
    entryCheck(strpos($missingTheme['body'], '/templates/default/css/components/error.css') !== false,
        'A configured theme without an error stylesheet falls back to the default theme CSS URL');
    entryCheck(strpos($missingTheme['body'], '/templates/theme-without-error/css/components/error.css') === false,
        'A configured theme without an error stylesheet never references a missing stylesheet');
    entryCheck(strpos($website['body'], 'Sensitive fixture failure details') === false
        && strpos($website['body'], 'Unfinished fixture output') === false, 'Website failure clears partial output and private details');
    entryCheck(count($website['logs']) === 1 && $website['logs'][0]['module'] === 'website'
        && $website['logs'][0]['operation'] === 'bootstrap', 'Website bootstrap reports exactly one scoped failure');

    $admin = entryRun($fixtureRoot, 'admin-failure');
    entryCheck($admin['status'] === 503 && strpos($admin['body'], 'Administration is temporarily unavailable. Reference: '.$admin['request_id']) !== false,
        'Admin unexpected bootstrap failure retains 503 and reference text');
    entryCheck(strpos($admin['body'], '/admincp/css/components/error.css') !== false, 'Admin failure retains admin CSS URL');
    entryCheck(count($admin['logs']) === 1 && $admin['logs'][0]['module'] === 'admin', 'Admin bootstrap uses its shared context');
    $adminExpected = entryRun($fixtureRoot, 'admin-expected');
    entryCheck($adminExpected['status'] === 419, 'Admin expected HTTP failure preserves status');
    entryCheck(strpos($adminExpected['body'], 'Please &lt;retry&gt; this safe request.') !== false
        && strpos($adminExpected['body'], 'Please <retry>') === false, 'Admin expected message remains escaped');

    $v1 = entryRun($fixtureRoot, 'v1-success');
    entryCheck($v1['status'] === 200 && json_decode($v1['body'], true) === ['data'=>['ready'=>true]], 'API success retains its data envelope');
    entryCheck($v1['kernel_id'] === $v1['request_id'] && $v1['kernel_path'] === '/health', 'API passes the captured request and original ID to Kernel');
    entryCheck($v1['logs'] === [], 'API success emits no failure diagnostics');
    $v1Expected = entryRun($fixtureRoot, 'v1-expected');
    entryEnvelope($v1Expected, 419, 'A safe request token is required.', 'API expected bootstrap failure');
    entryCheck($v1Expected['logs'] === [], 'API expected HTTP error remains an unlogged domain response');
    $v1Failure = entryRun($fixtureRoot, 'v1-failure');
    entryEnvelope($v1Failure, 500, 'An internal error occurred.', 'API unexpected bootstrap failure');
    entryCheck(count($v1Failure['logs']) === 1 && $v1Failure['logs'][0]['request_id'] === $v1Failure['request_id'],
        'API bootstrap log and public envelope share one ID');
    $v1HandleFailure = entryRun($fixtureRoot, 'v1-handle-failure');
    entryEnvelope($v1HandleFailure, 500, 'An internal error occurred.', 'API unexpected dispatcher failure');
    entryCheck($v1HandleFailure['kernel_id'] === $v1HandleFailure['request_id'], 'API dispatcher exception keeps the original ID');
    foreach (['v1-success'=>200, 'v1-expected'=>419, 'v1-failure'=>500] as $scenario=>$status) {
        $head = entryRun($fixtureRoot, $scenario, 'HEAD');
        entryCheck($head['status'] === $status && $head['body'] === '', $scenario.' HEAD preserves status with no body');
    }

    $online = entryRun($fixtureRoot, 'online-success');
    entryCheck($online['status'] === 200 && json_decode($online['body'], true) === ['online'=>7], 'Legacy online success retains its original JSON shape');
    entryCheck($online['kernel_id'] === $online['request_id'] && $online['kernel_path'] === '/status', 'Legacy online shares its ID and status service path');
    $onlineFailure = entryRun($fixtureRoot, 'online-failure');
    entryEnvelope($onlineFailure, 503, 'Online count is unavailable.', 'Legacy online bootstrap failure');
    entryCheck(count($onlineFailure['logs']) === 1 && $onlineFailure['logs'][0]['module'] === 'online', 'Legacy online bootstrap reports its own scope');
    $onlineKernel = entryRun($fixtureRoot, 'online-kernel-failure');
    entryEnvelope($onlineKernel, 500, 'An internal error occurred.', 'Legacy online Kernel failure');
    entryCheck($onlineKernel['logs'] === [], 'Legacy online does not rewrite or duplicate a returned Kernel error');
    foreach (['online-success'=>200, 'online-failure'=>503, 'online-kernel-failure'=>500] as $scenario=>$status) {
        $head = entryRun($fixtureRoot, $scenario, 'HEAD');
        entryCheck($head['status'] === $status && $head['body'] === '', $scenario.' HEAD remains empty');
    }

    $expectedModule = entryRun($fixtureRoot, 'module-expected');
    entryCheck($expectedModule['messages'] === [['error','A safe fixture validation message.']], 'Legacy module preserves expected exception user message');
    entryCheck($expectedModule['parent_restored'], 'Expected module failure restores the parent context');
    entryCheck(count($expectedModule['logs']) === 1 && $expectedModule['logs'][0]['operation'] === 'module.usercp.expected',
        'Expected module diagnostics identify the validated source');
    $crash = entryRun($fixtureRoot, 'module-crash');
    entryCheck($crash['same_throwable'] === true && $crash['messages'] === [], 'Unexpected module Error is rethrown unchanged');
    entryCheck($crash['parent_restored'], 'Unexpected module failure restores the parent context');
    entryCheck(count($crash['logs']) === 1 && $crash['logs'][0]['operation'] === 'module.usercp.crash',
        'Outer reporting preserves one granular module diagnostic');
    $missing = entryRun($fixtureRoot, 'module-missing');
    entryCheck($missing['status'] === 404 && strpos($missing['body'], '<section class="page-not-found">') === 0
        && strpos($missing['body'], 'https://fixture.invalid/') !== false, 'Missing module preserves its 404 markup and home link');
    entryCheck($missing['logs'] === [] && $missing['parent_restored'], 'Missing module restores context without failure diagnostics');

    $payment = entryRun($fixtureRoot, 'payment-failure');
    entryCheck($payment['status'] === 503 && json_decode($payment['body'], true) ===
        ['error'=>'Payment processing is temporarily unavailable.', 'reference'=>'0123456789abcdef'],
        'Payment dispatcher retains its generic retryable failure JSON and shared ID');
    entryCheck(count($payment['logs']) === 1 && $payment['logs'][0]['operation'] === 'dispatch.paypal', 'Payment dispatcher logs the trusted provider');
    entryCheck($payment['parent_restored'], 'Payment failure restores the parent context');
    $paymentSuccess = entryRun($fixtureRoot, 'payment-success');
    entryCheck($paymentSuccess['status'] === 202 && $paymentSuccess['body'] === 'Fixture provider acknowledgment'
        && $paymentSuccess['logs'] === [] && $paymentSuccess['parent_restored'], 'Payment dispatcher preserves an existing provider acknowledgment');

    $browser = entryRun($fixtureRoot, 'runtime-browser');
    entryCheck($browser['body'] === 'Fixture browser CMS' && $browser['runtime'] === ['browser'], 'Copied browser runtime delegates only to the owned CMS');
    entryCheck($browser['parent_restored'] && $browser['request_id'] === '0123456789abcdef', 'Browser runtime retains ID and restores scope');
    $callback = entryRun($fixtureRoot, 'runtime-callback');
    entryCheck($callback['body'] === '' && $callback['runtime'] === ['functions','timezone','tables','compatibility','profile.fixture'],
        'Copied callback runtime preserves session-free bootstrap order');
    entryCheck($callback['parent_restored'] && $callback['request_id'] === '0123456789abcdef', 'Callback runtime retains ID and restores scope');
    entryCheck($callback['display_errors'] === '0' && $callback['log_errors'] === '0' && $callback['logs'] === [],
        'Callback runtime retains sanitized diagnostics without native raw logging');
    echo 'Entry diagnostics: '.$entryChecks.' checks passed. CLI headers are not verified.'.PHP_EOL;
} finally {
    entryCleanup($fixtureRoot, $fixtureRoot);
}
