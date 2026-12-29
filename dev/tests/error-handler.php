<?php
/** Synthetic diagnostic hooks and API objects; no installed configuration, SQL or HTTP. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Http\Exception as HttpException;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\RequestContext;

if (($argv[1] ?? '') === '--worker') {
    $mode = $argv[2] ?? ''; $fixtureRoot = $argv[3] ?? '';
    if (!in_array($mode, ['uncaught', 'bootstrap', 'fatal', 'user-fatal'], true) || !is_dir($fixtureRoot.'/includes/logs')) exit(2);
    RequestContext::start('fixture', $mode === 'user-fatal' ? 'user.fatal' : $mode, '0123456789abcdef');
    ErrorHandler::install($fixtureRoot);
    if ($mode === 'uncaught') throw new RuntimeException('private-uncaught-secret: SELECT private-sql-secret');
    if ($mode === 'bootstrap') require $fixtureRoot.'/bootstrap-failure.php';
    register_shutdown_function(static function () use ($fixtureRoot): void {
        // A synthetic-only sentinel verifies that the observer leaves the original last error intact.
        file_put_contents($fixtureRoot.'/last-error.json', json_encode(error_get_last(), JSON_THROW_ON_ERROR));
    });
    echo 'FIXTURE ACK';
    if ($mode === 'fatal') require $fixtureRoot.'/fatal-inheritance.php';
    trigger_error('private-user-fatal-secret', E_USER_ERROR);
    echo 'UNREACHABLE'; exit(0);
}
if (count($argv) > 1) { fwrite(STDERR, 'Unsupported fixture mode.'.PHP_EOL); exit(2); }

$checks = 0;
function handlerCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function handlerRows(string $path): array {
    if (!is_file($path)) return [];
    return array_map(static function (string $line): array { return json_decode($line, true, 512, JSON_THROW_ON_ERROR); },
        file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
}
function handlerLast(string $path): array { $rows = handlerRows($path); return end($rows) ?: []; }
function handlerIni(): array {
    $state = ['reporting'=>error_reporting()];
    foreach (['display_errors', 'display_startup_errors', 'log_errors'] as $key) $state[$key] = ini_get($key);
    return $state;
}
function handlerCurrentErrorHook() {
    $previous = set_error_handler(static function (): bool { return false; }); restore_error_handler(); return $previous;
}
function handlerCurrentExceptionHook() {
    $previous = set_exception_handler(static function (Throwable $error): void {}); restore_exception_handler(); return $previous;
}
function handlerSyntheticException(string $privateArgument): Throwable {
    try { throw new RuntimeException('private-exception-secret '.$privateArgument); }
    catch (Throwable $error) { return $error; }
}
function handlerCleanup(string $path): void {
    // Called only on the unique fixture directory below; never follows directory symlinks.
    if (!is_dir($path)) return;
    foreach (new DirectoryIterator($path) as $item) {
        if ($item->isDot()) continue;
        if ($item->isDir() && !$item->isLink()) handlerCleanup($item->getPathname());
        else unlink($item->getPathname());
    }
    rmdir($path);
}
function handlerWorker(string $mode, string $root): array {
    $pipes = [];
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', $mode, $root], [1=>['pipe', 'w'], 2=>['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Could not start the synthetic hook worker.');
    $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    return [proc_close($process), $out, $err];
}
function backend(): Kernel { return $GLOBALS['handlerFixtureKernel']; }

$temporaryRoot = sys_get_temp_dir().'/webengine-error-handler-'.bin2hex(random_bytes(8));
foreach (['/includes/config', '/includes/logs', '/includes/cache'] as $directory) mkdir($temporaryRoot.$directory, 0700, true);
$log = $temporaryRoot.'/includes/logs/backend.jsonl';
$originalSession = $_SESSION ?? null;
$originalServerId = $_SERVER['HTTP_X_REQUEST_ID'] ?? null;
$originalIni = handlerIni();
$originalErrorHook = handlerCurrentErrorHook(); $originalExceptionHook = handlerCurrentExceptionHook();
try {
    RequestContext::clear();
    $_SERVER['HTTP_X_REQUEST_ID'] = 'aaaaaaaaaaaaaaaa';
    $detached = new RequestContext('account', 'read', '0123456789abcdef');
    handlerCheck(RequestContext::current() === null && $detached->id() === '0123456789abcdef', 'Constructing context does not activate hooks or a request.');
    $fresh = RequestContext::start('account', 'read');
    handlerCheck((bool)preg_match('/^[a-f0-9]{16}$/D', $fresh->id()) && $fresh->id() !== $_SERVER['HTTP_X_REQUEST_ID'],
        'Request IDs are generated locally instead of trusting client headers.');
    foreach (['0123456789abcdef', '0123456789abcdef0123456789abcdef'] as $id) {
        handlerCheck(RequestContext::start('account', 'read', $id)->id() === $id, 'Existing trusted ID format is adopted exactly.');
    }
    foreach (['private-invalid-id', "0123456789abcdef\n", 'ABCDEF0123456789', str_repeat('a', 17)] as $id) {
        $context = RequestContext::start('account', 'read', $id);
        handlerCheck((bool)preg_match('/^[a-f0-9]{16}$/D', $context->id()) && $context->id() !== $id, 'Invalid IDs are replaced safely.');
    }
    $parent = RequestContext::start('account', 'read', '0123456789abcdef');
    $previous = RequestContext::scope('account', 'history.read'); $child = RequestContext::current();
    handlerCheck($previous === $parent && $child !== $parent && $child->id() === $parent->id() && $child->operation() === 'history.read',
        'Nested scope preserves correlation while setting a trusted operation.');
    RequestContext::restore($previous);
    handlerCheck(RequestContext::current() === $parent, 'Scope restoration restores the original object.');
    $invalid = new RequestContext('private-label@example.invalid', 'SELECT private-sql-secret');
    handlerCheck($invalid->module() === 'application' && $invalid->operation() === 'request', 'Unsafe scope labels use neutral defaults.');
    RequestContext::clear(); $previous = RequestContext::scope('fixture', 'scope');
    handlerCheck($previous === null && RequestContext::current() !== null, 'A scope can safely start without an existing request.');
    RequestContext::restore($previous); handlerCheck(RequestContext::current() === null, 'Restoring an absent scope clears active context.');

    $repo = new Repository($temporaryRoot.'/includes/config');
    $repo->save('webengine', ['webengine_cms_installed'=>true, 'system_active'=>true, 'ip_block_system_enable'=>false, 'admins'=>[]]);
    $repo->save('backend', ['api'=>['requests_per_minute'=>10000], 'diagnostics'=>['mode'=>'production']]);
    $kernel = $GLOBALS['handlerFixtureKernel'] = new Kernel($temporaryRoot, $repo);
    $connectionAttempts = 0;
    $kernel->services()->replace('connections', static function () use (&$connectionAttempts) {
        ++$connectionAttempts; throw new RuntimeException('No database is allowed in this fixture.');
    });
    $bootstrapResult = require dirname(__DIR__, 2).'/includes/backend/bootstrap.php';
    handlerCheck($bootstrapResult === $kernel, 'CLI bootstrap uses the explicitly supplied fixture Kernel.');
    handlerCheck(handlerCurrentErrorHook() === $originalErrorHook && handlerCurrentExceptionHook() === $originalExceptionHook
        && handlerIni() === $originalIni && !is_file($log), 'Automatic CLI bootstrap leaves handlers, INI and logs untouched.');
    $reference = ErrorHandler::report(handlerSyntheticException('private-argument-secret'), 'fixture', 'uninstalled');
    handlerCheck($reference === RequestContext::current()->id() && !is_file($log), 'Reporting before explicit installation performs no log IO.');

    RequestContext::start('fixture', 'runtime', '0123456789abcdef');
    $handler = ErrorHandler::install($temporaryRoot);
    handlerCheck(ini_get('display_errors') === '0' && ini_get('display_startup_errors') === '0'
        && ini_get('log_errors') === '0' && error_reporting() === E_ALL, 'Installed production hooks disable raw output and native raw logging.');
    handlerCheck(ErrorHandler::install($temporaryRoot) === $handler, 'Repeated installation reuses the observer.');
    ob_start();
    try {
        trigger_error('private-warning-secret', E_USER_WARNING);
        trigger_error('private-notice-secret', E_USER_NOTICE);
        @trigger_error('private-suppressed-secret', E_USER_WARNING);
        error_reporting(E_ERROR); trigger_error('private-masked-secret', E_USER_WARNING); error_reporting(E_ALL);
    } finally { $output = ob_get_clean(); error_reporting(E_ALL); }
    $rows = handlerRows($log);
    handlerCheck($output === '' && count($rows) === 2, 'Warnings and notices remain nonthrowing, silent, and honor suppression/reporting masks.');
    foreach ($rows as $row) {
        handlerCheck($row['level'] === 'warning' && $row['error_id'] === 'PHP_RUNTIME_ERROR' && $row['request_id'] === '0123456789abcdef'
            && $row['module'] === 'fixture' && $row['operation'] === 'runtime' && $row['file'] === basename(__FILE__)
            && $row['line'] > 0 && !array_key_exists('message', $row) && !array_key_exists('trace', $row),
            'Runtime diagnostics retain safe metadata and request correlation.');
    }
    $before = count($rows);
    handlerCheck($handler->handleError(E_RECOVERABLE_ERROR, 'private-recoverable-secret', __FILE__, __LINE__) === false,
        'Recoverable fatal severity retains native termination behavior.');
    handlerCheck(count(handlerRows($log)) === $before + 1 && handlerLast($log)['level'] === 'error', 'Fatal runtime severity records one sanitized error.');
    @trigger_error('private-last-error-secret', E_USER_WARNING); $lastBefore = error_get_last();
    ob_start();
    $handler->handleShutdown(['type'=>E_ERROR, 'message'=>'private-fatal-message', 'file'=>'C:/private/fixture-fatal.php', 'line'=>41]);
    $handler->handleShutdown(['type'=>E_WARNING, 'message'=>'private-warning-secret', 'file'=>__FILE__, 'line'=>42]);
    $handler->handleShutdown(null); $fatalOutput = ob_get_clean();
    $row = handlerLast($log);
    handlerCheck($fatalOutput === '' && error_get_last() === $lastBefore, 'Fatal observation emits no body and does not clear the scheduler last-error signal.');
    handlerCheck(count(handlerRows($log)) === $before + 2 && $row['level'] === 'critical' && $row['error_id'] === 'APPLICATION_FATAL_ERROR'
        && $row['php_severity'] === E_ERROR && $row['file'] === 'fixture-fatal.php' && $row['line'] === 41 && !isset($row['message']),
        'Only fatal shutdown records add sanitized critical metadata.');

    $error = handlerSyntheticException('private-argument-secret');
    ErrorHandler::report($error, 'fixture', 'production', 'FIXTURE_FAILED'); $row = handlerLast($log);
    handlerCheck($row['error_id'] === 'FIXTURE_FAILED' && $row['exception'] === RuntimeException::class && !array_key_exists('trace', $row),
        'Production exception reports omit trace and messages.');
    $before = count(handlerRows($log)); ErrorHandler::report($error, 'fixture', 'outer-catch', 'FIXTURE_FAILED');
    handlerCheck(count(handlerRows($log)) === $before, 'Nested catches do not diagnose the same exception twice within one request.');
    ErrorHandler::configure(true);
    ErrorHandler::report(handlerSyntheticException('private-argument-secret'), 'fixture', 'development', 'FIXTURE_FAILED'); $row = handlerLast($log);
    handlerCheck(is_array($row['trace']) && count($row['trace']) > 0, 'Development mode records sanitized trace locations.');
    foreach ($row['trace'] as $frame) {
        handlerCheck(array_diff(array_keys($frame), ['file', 'line']) === [] && strpos($frame['file'], '/') === false
            && strpos($frame['file'], '\\') === false, 'Development frames omit arguments, function names and full paths.');
    }
    ErrorHandler::configure(false);
    $privateLog = file_get_contents($log);
    foreach (['private-warning-secret', 'private-notice-secret', 'private-suppressed-secret', 'private-masked-secret', 'private-recoverable-secret',
        'private-last-error-secret', 'private-fatal-message', 'private-exception-secret', 'private-argument-secret', 'C:/private/'] as $secret) {
        handlerCheck(strpos($privateLog, $secret) === false, 'Observer diagnostics exclude synthetic sensitive detail.');
    }

    rename($log, $temporaryRoot.'/includes/logs/baseline.jsonl'); mkdir($log, 0700);
    $nestedCalls = 0;
    set_error_handler(static function (int $severity, string $message, string $file, int $line) use ($handler, &$nestedCalls): bool {
        ++$nestedCalls;
        if ($nestedCalls > 4) throw new RuntimeException('Synthetic logger recursion.');
        return $handler->handleError($severity, $message, $file, $line);
    });
    ob_start();
    try { trigger_error('private-bad-sink-secret', E_USER_WARNING); $badSinkOutput = ob_get_contents(); }
    finally { ob_end_clean(); restore_error_handler(); }
    handlerCheck($badSinkOutput === '' && $nestedCalls >= 1 && $nestedCalls <= 2, 'A rejected log sink cannot recurse or emit a raw warning.');
    ErrorHandler::report(handlerSyntheticException('private-argument-secret'), 'fixture', 'bad-sink');
    handlerCheck(is_dir($log), 'A rejected log sink leaves caught failures nonthrowing.');
    rmdir($log);
    ErrorHandler::uninstall();
    handlerCheck(handlerCurrentErrorHook() === $originalErrorHook && handlerCurrentExceptionHook() === $originalExceptionHook
        && handlerIni() === $originalIni, 'Uninstall restores previous handlers and all modified INI state.');
    handlerCheck($handler->handleError(E_USER_WARNING, 'private-inactive-secret', __FILE__, __LINE__) === false,
        'Uninstalled observer instances remain inactive.');
    ErrorHandler::report($error, 'fixture', 'after-uninstall');
    handlerCheck(!is_file($log), 'Uninstalled reports do not recreate a log sink.');

    $_SESSION = [];
    $kernel->router()->add('GET', '/fixture/{id}', static function (): Response { throw new RuntimeException('private-api-secret'); });
    $kernel->router()->add('GET', '/expected', static function (): Response { throw new HttpException(429, 'Fixture retry later.', ['Retry-After'=>'7']); });
    $kernel->router()->add('GET', '/previous', static function (): Response {
        throw new HttpException(503, 'Fixture unavailable.', ['Retry-After'=>'9'], new RuntimeException('private-previous-secret'));
    });
    $suppliedId = '0123456789abcdef0123456789abcdef';
    $response = $kernel->handle(new Request('GET', '/fixture/private-player-id', ['password'=>'private-request-secret'], ['X-Request-ID'=>'private-client-id']), $suppliedId);
    handlerCheck($response->status === 500 && $response->payload === ['error'=>['status'=>500, 'message'=>'An internal error occurred.', 'request_id'=>$suppliedId]]
        && $response->headers['X-Request-ID'] === $suppliedId, 'Unexpected API failure preserves the generic status/body and adopted request ID.');
    $row = handlerLast($log);
    handlerCheck($row['error_id'] === 'API_REQUEST_FAILED' && $row['request_id'] === $suppliedId && $row['module'] === 'api.v1'
        && $row['operation'] === 'get.fixture.id', 'API failure logs the registered route pattern rather than actual parameters.');
    $first = $kernel->handle(new Request('GET', '/fixture/private-player-id')); $second = $kernel->handle(new Request('GET', '/fixture/private-player-id'));
    handlerCheck($first->headers['X-Request-ID'] !== $second->headers['X-Request-ID']
        && (bool)preg_match('/^[a-f0-9]{16}$/D', $first->headers['X-Request-ID']) && (bool)preg_match('/^[a-f0-9]{16}$/D', $second->headers['X-Request-ID']),
        'Independent Kernel requests receive fresh compatible IDs.');
    $invalidId = $kernel->handle(new Request('GET', '/fixture/private-player-id'), 'private-client-id');
    handlerCheck((bool)preg_match('/^[a-f0-9]{16}$/D', $invalidId->headers['X-Request-ID']), 'Invalid externally supplied correlation IDs are replaced.');
    $before = count(handlerRows($log)); $expected = $kernel->handle(new Request('GET', '/expected'));
    handlerCheck($expected->status === 429 && $expected->payload['error']['message'] === 'Fixture retry later.' && $expected->headers['Retry-After'] === '7'
        && count(handlerRows($log)) === $before, 'Expected domain HTTP failures retain status, safe message and headers without unexpected logs.');
    $previous = $kernel->handle(new Request('GET', '/previous'));
    handlerCheck($previous->status === 503 && $previous->headers['Retry-After'] === '9' && $previous->payload['error']['message'] === 'Fixture unavailable.'
        && count(handlerRows($log)) === $before + 1 && handlerLast($log)['exception'] === RuntimeException::class,
        'Previous technical exceptions are diagnosed without changing expected API response fields.');
    $head = $kernel->handle(new Request('HEAD', '/fixture/private-player-id'));
    ob_start(); $head->send($head->headers['X-Request-ID'], true); $headBody = ob_get_clean();
    handlerCheck($head->status === 500 && $headBody === '', 'HEAD failure retains status and emits no JSON body.');
    ob_start(); $response->send($suppliedId); $getBody = ob_get_clean();
    handlerCheck(json_decode($getBody, true, 512, JSON_THROW_ON_ERROR) === $response->payload, 'GET response serialization preserves the API envelope.');
    $apiLog = file_get_contents($log);
    foreach (['private-api-secret', 'private-previous-secret', 'private-player-id', 'private-request-secret', 'private-client-id'] as $secret) {
        handlerCheck(strpos($apiLog, $secret) === false, 'API diagnostics exclude request content and technical messages.');
    }
    handlerCheck($connectionAttempts === 0, 'All bootstrap and API fixture operations leave database factories unresolved.');

    foreach (['uncaught', 'bootstrap', 'fatal', 'user-fatal'] as $mode) {
        $workerRoot = $temporaryRoot.'/workers/'.$mode; mkdir($workerRoot.'/includes/logs', 0700, true);
        if ($mode === 'bootstrap') file_put_contents($workerRoot.'/bootstrap-failure.php', '<?php throw new RuntimeException("private-bootstrap-secret");');
        if ($mode === 'fatal') file_put_contents($workerRoot.'/fatal-inheritance.php', '<?php final class SyntheticFinal {} class PrivateFatalSecret extends SyntheticFinal {}');
        [$exit, $stdout, $stderr] = handlerWorker($mode, $workerRoot);
        $workerRows = handlerRows($workerRoot.'/includes/logs/backend.jsonl');
        handlerCheck($exit !== 0 && count($workerRows) === 1, 'Opt-in '.$mode.' subprocess terminates and records exactly one diagnostic.');
        if (in_array($mode, ['uncaught', 'bootstrap'], true)) {
            handlerCheck($exit === 1 && $stdout === '' && $stderr === 'An internal error occurred. Reference: 0123456789abcdef'.PHP_EOL,
                'Uncaught '.$mode.' subprocess retains safe STDERR and exit code one.');
            handlerCheck($workerRows[0]['level'] === 'error' && $workerRows[0]['error_id'] === 'UNEXPECTED_ERROR'
                && $workerRows[0]['request_id'] === '0123456789abcdef' && !array_key_exists('trace', $workerRows[0]),
                'Uncaught '.$mode.' diagnostic retains safe production metadata.');
        } else {
            $last = json_decode(file_get_contents($workerRoot.'/last-error.json'), true, 512, JSON_THROW_ON_ERROR);
            handlerCheck($stdout === 'FIXTURE ACK' && $stderr === '' && $last['type'] === ($mode === 'fatal' ? E_COMPILE_ERROR : E_USER_ERROR),
                'Native '.$mode.' termination preserves existing body and last-error signal without technical output.');
            handlerCheck($workerRows[0]['level'] === ($mode === 'fatal' ? 'critical' : 'error')
                && $workerRows[0]['error_id'] === ($mode === 'fatal' ? 'APPLICATION_FATAL_ERROR' : 'PHP_RUNTIME_ERROR'),
                'Native '.$mode.' termination retains the appropriate safe diagnostic category.');
        }
        $serialized = json_encode($workerRows, JSON_THROW_ON_ERROR).$stdout.$stderr;
        foreach (['private-uncaught-secret', 'private-bootstrap-secret', 'PrivateFatalSecret', 'private-user-fatal-secret', 'private-sql-secret'] as $secret) {
            handlerCheck(strpos($serialized, $secret) === false, 'Subprocess output and diagnostics omit synthetic secrets.');
        }
    }
    echo 'PASS: '.$checks.' isolated request-context, error-handler and API boundary checks. No installed data or transports used.'.PHP_EOL;
} finally {
    ErrorHandler::uninstall(); RequestContext::clear();
    if ($originalSession === null) unset($_SESSION); else $_SESSION = $originalSession;
    if ($originalServerId === null) unset($_SERVER['HTTP_X_REQUEST_ID']); else $_SERVER['HTTP_X_REQUEST_ID'] = $originalServerId;
    unset($GLOBALS['handlerFixtureKernel']);
    handlerCleanup($temporaryRoot);
}
