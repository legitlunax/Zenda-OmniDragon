<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Exercise the original direct-include entry point before adding the application's autoloader.
require dirname(__DIR__, 2).'/includes/backend/src/Support/Logger.php';

use WebEngine\Backend\Support\Logger;
use WebEngine\Backend\Support\RequestContext;

$checks = 0;
function diagnosticLoggerCheck(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function diagnosticLoggerRows(string $path): array
{
    $rows = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        diagnosticLoggerCheck(is_array($row), 'Each diagnostic line is an independent JSON object');
        $rows[] = $row;
    }
    return $rows;
}
final class DiagnosticLoggerFixtureException extends RuntimeException {}
final class DiagnosticLoggerUntrustedValue
{
    public int $casts = 0;
    public function __toString(): string { ++$this->casts; return 'private-fixture-secret'; }
}
function diagnosticLoggerException(string $privateArgument, int $depth = 0): Throwable
{
    if ($depth > 0) return diagnosticLoggerException($privateArgument, $depth - 1);
    try {
        throw new DiagnosticLoggerFixtureException($privateArgument, 0, new RuntimeException('private-previous-fixture'));
    } catch (Throwable $error) {
        return $error;
    }
}

// All files belong to this unique temporary directory; no installed logs/configuration, SQL or transport is used.
$temporaryRoot = sys_get_temp_dir().'/webengine-diagnostic-logger-'.bin2hex(random_bytes(8));
if (!mkdir($temporaryRoot, 0700)) throw new RuntimeException('Could not create diagnostic fixture directory.');
$originalErrorLog = ini_get('error_log');
$originalContext = null;
try {
    ini_set('error_log', $temporaryRoot.'/fallback.jsonl');
    $standalonePath = $temporaryRoot.'/standalone.jsonl';
    $standalone = new Logger($standalonePath);
    $standalone->error('standalone-reference', new RuntimeException('private-fixture-secret'));
    diagnosticLoggerCheck(is_file($standalonePath) && !class_exists(RequestContext::class, false), 'Direct include without autoloader/context still writes the compatible error');
    $standaloneRows = diagnosticLoggerRows($standalonePath);
    diagnosticLoggerCheck($standaloneRows[0]['request_id'] === 'standalone-reference' && $standaloneRows[0]['module'] === 'application', 'Direct include uses safe context defaults');
    require dirname(__DIR__, 2).'/includes/backend/autoload.php';
    $originalContext = RequestContext::current();
    RequestContext::clear();
    $path = $temporaryRoot.'/production.jsonl';
    $logger = new Logger($path);
    $private = 'private-fixture-secret SQL SELECT password token payment payload';
    $exception = diagnosticLoggerException($private);
    $logger->error('fixture-reference', $exception);
    $rows = diagnosticLoggerRows($path);
    $row = $rows[0];
    diagnosticLoggerCheck(count($rows) === 1, 'Compatible constructor/error write one row');
    diagnosticLoggerCheck($row['level'] === 'error' && $row['request_id'] === 'fixture-reference', 'Existing error level and request ID remain compatible');
    diagnosticLoggerCheck($row['exception'] === DiagnosticLoggerFixtureException::class, 'Existing named exception class is retained');
    diagnosticLoggerCheck($row['file'] === basename(__FILE__) && $row['line'] === $exception->getLine(), 'Existing source basename and line are retained');
    diagnosticLoggerCheck((bool) preg_match('/^\d{4}-\d{2}-\d{2}T.*\+00:00$/D', $row['at']), 'Existing timestamp remains UTC ISO 8601');
    diagnosticLoggerCheck($row['module'] === 'application' && $row['operation'] === 'request' && $row['error_id'] === 'UNEXPECTED_ERROR', 'Missing request context has safe default labels');
    diagnosticLoggerCheck(array_intersect_key($row, ['trace' => true, 'message' => true, 'previous' => true]) === [], 'Production error records omit trace, message and previous exception');
    diagnosticLoggerCheck(strpos(file_get_contents($path), 'private-') === false, 'Exception messages, previous exception and arguments stay private');
    diagnosticLoggerCheck(strpos(file_get_contents($path), str_replace('\\', '/', dirname(__FILE__))) === false, 'Diagnostic rows exclude absolute source directories');

    $firstContext = RequestContext::start('account', 'read', '0123456789abcdef');
    $logger->log('warning', 'DATABASE_QUERY_FAILED', ['reference' => 'database-reference', 'sqlstate' => 'HY000']);
    $previous = RequestContext::scope('database', 'fetch.all');
    $logger->log('error', 'DATABASE_QUERY_FAILED');
    RequestContext::restore($previous);
    $logger->error('legacy-reference', $exception, ['error_id' => 'ACCOUNT_READ_FAILED', 'operation' => 'dashboard.read']);
    RequestContext::start('admin', 'configuration', 'fedcba9876543210');
    $logger->log('info', 'CONFIGURATION_UPDATED');
    $rows = diagnosticLoggerRows($path);
    diagnosticLoggerCheck($rows[1]['request_id'] === $firstContext->id() && $rows[1]['module'] === 'account' && $rows[1]['operation'] === 'read', 'Existing logger resolves active request context lazily');
    diagnosticLoggerCheck($rows[1]['level'] === 'warning' && $rows[1]['reference'] === 'database-reference' && $rows[1]['sqlstate'] === 'HY000', 'Warning and safe database reference/SQLSTATE are structured');
    diagnosticLoggerCheck($rows[2]['request_id'] === $firstContext->id() && $rows[2]['module'] === 'database' && $rows[2]['operation'] === 'fetch.all', 'Scoped operation keeps request correlation ID');
    diagnosticLoggerCheck($rows[3]['module'] === 'account' && $rows[3]['request_id'] === 'legacy-reference' && $rows[3]['operation'] === 'dashboard.read' && $rows[3]['error_id'] === 'ACCOUNT_READ_FAILED', 'Legacy explicit request ID and optional safe labels override defaults');
    diagnosticLoggerCheck($rows[4]['request_id'] === 'fedcba9876543210' && $rows[4]['module'] === 'admin', 'A reused logger does not retain the previous current context');

    $injectedPath = $temporaryRoot.'/injected.jsonl';
    $injected = new Logger($injectedPath, new RequestContext('scheduler', 'task.run', 'aaaaaaaaaaaaaaaa'));
    $injected->log('critical', 'TASK_FAILED');
    $injectedRows = diagnosticLoggerRows($injectedPath);
    diagnosticLoggerCheck($injectedRows[0]['request_id'] === 'aaaaaaaaaaaaaaaa' && $injectedRows[0]['module'] === 'scheduler' && $injectedRows[0]['operation'] === 'task.run', 'Explicit injected context is independent of ambient scope');
    diagnosticLoggerCheck($injectedRows[0]['level'] === 'critical', 'Critical severity is available');

    $filteredPath = $temporaryRoot.'/filtered.jsonl';
    $filtered = new Logger($filteredPath);
    $untrusted = new DiagnosticLoggerUntrustedValue();
    $filtered->log('warning', 'PHP_ERROR', ['module' => 'account', 'operation' => 'read',
        'request_id' => 'safe-request', 'reference' => 'safe-reference', 'sqlstate' => '42S02',
        'php_severity' => '2', 'file' => 'C:\\private-fixture-directory\\Query.php', 'line' => '42',
        'message' => $private, 'sql' => 'SELECT private-fixture-secret', 'bindings' => [$private],
        'request_body' => ['password' => $private], 'credentials' => $private, 'trace' => [$private],
        'exception' => $private, 'context' => [$private], 'at' => $private, 'level' => $private, 'error_id' => $private]);
    $filtered->log('unrecognized', 'unsafe identifier', ['module' => "module\nprivate-fixture-secret", 'operation' => str_repeat('x', 81),
        'request_id' => '../private-fixture-secret', 'reference' => $untrusted, 'sqlstate' => 'HY000 private-fixture-secret',
        'php_severity' => '2 private-fixture-secret', 'line' => '-1', 'file' => "private-fixture-secret\n.php"]);
    $filtered->log('info', 'SAFE_TEST', ['module' => $untrusted, 'operation' => [], 'reference' => ['private-fixture-secret'],
        'sqlstate' => $untrusted, 'request_id' => $untrusted, 'line' => 1.5, 'php_severity' => true, 'file' => $untrusted]);
    $filtered->log('info', 'SAFE_TEST', ['file' => '/private-fixture-directory/Source.php', 'line' => '2147483648', 'php_severity' => '32768']);
    $filteredRows = diagnosticLoggerRows($filteredPath);
    $safeRow = $filteredRows[0];
    diagnosticLoggerCheck(array_keys($safeRow) === ['at', 'level', 'request_id', 'module', 'operation', 'reference', 'sqlstate', 'file', 'line', 'php_severity', 'error_id'], 'Diagnostic context contains only its documented allowlist');
    diagnosticLoggerCheck($safeRow['file'] === 'Query.php' && $safeRow['line'] === 42 && $safeRow['php_severity'] === E_WARNING, 'Windows basename and numeric strings are normalized');
    diagnosticLoggerCheck($safeRow['error_id'] === 'PHP_ERROR' && $safeRow['level'] === 'warning', 'Context cannot override envelope fields');
    diagnosticLoggerCheck($filteredRows[1]['level'] === 'error' && $filteredRows[1]['error_id'] === 'UNEXPECTED_ERROR', 'Invalid severity/error labels fall back safely');
    diagnosticLoggerCheck($filteredRows[1]['request_id'] === 'fedcba9876543210' && $filteredRows[1]['module'] === 'admin' && $filteredRows[1]['operation'] === 'configuration', 'Invalid diagnostic labels cannot replace valid context');
    $optionalKeys = ['reference' => true, 'sqlstate' => true, 'file' => true, 'line' => true, 'php_severity' => true];
    diagnosticLoggerCheck(array_intersect_key($filteredRows[1], $optionalKeys) === [], 'Unsafe scalar values are omitted');
    diagnosticLoggerCheck(array_intersect_key($filteredRows[2], $optionalKeys) === [] && $untrusted->casts === 0, 'Arrays, objects, floats and booleans are rejected without object conversion');
    diagnosticLoggerCheck($filteredRows[3]['file'] === 'Source.php' && array_intersect_key($filteredRows[3], ['line' => true, 'php_severity' => true]) === [], 'Unix basename is normalized and out-of-range numbers are rejected');
    diagnosticLoggerCheck(strpos(file_get_contents($filteredPath), 'private-fixture') === false, 'Discarded diagnostic fields never reach the file');

    $developmentPath = $temporaryRoot.'/development.jsonl';
    $development = new Logger($developmentPath, null, true);
    $deepException = diagnosticLoggerException($private, 30);
    $development->error('development-reference', $deepException);
    $anonymous = new class($private) extends RuntimeException {};
    $development->error('anonymous-reference', $anonymous);
    $developmentRows = diagnosticLoggerRows($developmentPath);
    diagnosticLoggerCheck(isset($developmentRows[0]['trace']) && count($developmentRows[0]['trace']) === 20, 'Development mode adds a bounded trace');
    foreach ($developmentRows[0]['trace'] as $frame) {
        diagnosticLoggerCheck(array_keys($frame) === ['file', 'line'] && $frame['file'] === basename(__FILE__) && is_int($frame['line']), 'Development frame includes only safe basename and line');
    }
    diagnosticLoggerCheck(array_intersect_key($developmentRows[0], ['message' => true, 'previous' => true]) === [] && strpos(file_get_contents($developmentPath), 'private-') === false, 'Development mode excludes messages, arguments, payloads and previous exceptions');
    diagnosticLoggerCheck(strpos(file_get_contents($developmentPath), str_replace('\\', '/', dirname(__FILE__))) === false, 'Development trace excludes absolute directories');
    diagnosticLoggerCheck($developmentRows[1]['exception'] === 'Throwable', 'Anonymous exception names cannot leak their embedded source path');

    $auditPath = $temporaryRoot.'/audit.jsonl';
    $audit = new Logger($auditPath);
    $audit->audit('modules.toggle', 'fixture-owner', 'fixture-module', ['enabled' => true, 'extra' => 42]);
    $audit->audit('legacy-module.toggle', null, 'fixture-legacy', []);
    $auditRows = diagnosticLoggerRows($auditPath);
    diagnosticLoggerCheck(array_keys($auditRows[0]) === ['at', 'level', 'action', 'actor', 'target', 'context'], 'Existing audit record shape stays unchanged');
    diagnosticLoggerCheck($auditRows[0]['level'] === 'audit' && $auditRows[0]['action'] === 'modules.toggle' && $auditRows[0]['actor'] === 'fixture-owner' && $auditRows[0]['target'] === 'fixture-module' && $auditRows[0]['context'] === ['enabled' => true, 'extra' => 42], 'Trusted audit payload remains compatible');
    diagnosticLoggerCheck($auditRows[1]['actor'] === null && $auditRows[1]['context'] === [], 'Audit keeps null actor and empty context');
    try { $audit->audit('fixture', null, 'fixture', ['invalid_utf8' => "\xB1\x31"]); diagnosticLoggerCheck(false, 'Audit JSON failure must throw'); }
    catch (JsonException $expected) { diagnosticLoggerCheck(true, 'Audit retains JSON failure exception contract'); }
    $audit->log('info', 'SAFE_TEST');
    diagnosticLoggerCheck(count(diagnosticLoggerRows($auditPath)) === 3, 'A JSON failure releases the writer guard for later diagnostics');

    $failed = new Logger($temporaryRoot.'/missing-directory/failure.jsonl');
    $warnings = 0; $suppressed = 0;
    set_error_handler(static function (int $severity) use ($failed, &$warnings, &$suppressed): bool {
        ++$warnings;
        if ((error_reporting() & $severity) === 0) ++$suppressed;
        $failed->log('critical', 'LOGGER_WRITE_FAILED');
        return true;
    });
    try {
        ob_start();
        $failed->error('failed-reference', $exception);
        $failed->log('error', 'UNEXPECTED_ERROR');
        $output = ob_get_clean();
        diagnosticLoggerCheck($output === '', 'Failed diagnostic writes produce no raw warning output');
        diagnosticLoggerCheck($warnings === 2 && $suppressed === 2, 'Suppressed file warnings cannot re-enter the writer');
        try { $failed->audit('fixture', null, 'fixture'); diagnosticLoggerCheck(false, 'Audit write failure must throw'); }
        catch (RuntimeException $expected) { diagnosticLoggerCheck($expected->getMessage() === 'Could not write backend log.', 'Audit retains its safe write failure exception'); }
    } finally { restore_error_handler(); }
    diagnosticLoggerCheck($warnings === 3 && $suppressed === 3, 'Audit write warnings also remain suppressed and nonrecursive');
    diagnosticLoggerCheck(!is_file($temporaryRoot.'/fallback.jsonl'), 'Failed writes do not invoke a raw fallback logger');
    set_error_handler(static function (): bool { throw new RuntimeException('private-fixture-handler-message'); });
    try {
        $failed->error('failed-reference', $exception);
        $failed->log('error', 'UNEXPECTED_ERROR');
        diagnosticLoggerCheck(true, 'Diagnostic writes remain best effort when another PHP handler throws');
    } finally { restore_error_handler(); }
    $filtered->log('info', 'SAFE_TEST', ['module' => "\xB1\x31", 'operation' => "\xB1\x31", 'request_id' => "\xB1\x31"]);
    diagnosticLoggerCheck(count(diagnosticLoggerRows($filteredPath)) === 5, 'Malformed UTF-8 context is discarded without losing the diagnostic');

    echo "PASS: $checks diagnostic logger contracts. Synthetic context and owned temporary files only.\n";
} finally {
    if (class_exists(RequestContext::class, false)) RequestContext::restore($originalContext);
    ini_set('error_log', $originalErrorLog === false ? '' : $originalErrorLog);
    foreach (['standalone.jsonl', 'production.jsonl', 'injected.jsonl', 'filtered.jsonl', 'development.jsonl', 'audit.jsonl', 'fallback.jsonl'] as $name) {
        $ownedPath = $temporaryRoot.'/'.$name;
        if (is_file($ownedPath)) unlink($ownedPath);
    }
    rmdir($temporaryRoot);
}
