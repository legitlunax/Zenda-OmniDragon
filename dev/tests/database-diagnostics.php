<?php
/** Isolated diagnostics fixtures: fake PDO and in-memory SQLite only. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/includes/classes/class.database.php';

use WebEngine\Backend\Support\RequestContext;

$checks = 0;
function databaseDiagnosticCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function databaseDiagnosticRows(string $path): array {
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) throw new RuntimeException('Fixture log is unavailable.');
    return array_map(static function (string $line): array {
        return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }, $lines);
}
function databaseDiagnosticFailure(dB $db, string $path, string $operation, string $state, ?RequestContext $context = null): void {
    $rows = databaseDiagnosticRows($path); $row = end($rows);
    databaseDiagnosticCheck(!$db->ok && $db->error === 'Database '.$operation.' failed. Reference: '.$row['reference'],
        'Generic failure text retains the exact logged reference.');
    databaseDiagnosticCheck((bool)preg_match('/^[a-f0-9]{16}$/D', $row['reference']), 'Database reference format stays compatible.');
    databaseDiagnosticCheck($row['operation'] === $operation && $row['sqlstate'] === $state && isset($row['at']),
        'PDO stage, validated SQLSTATE and timestamp retain their existing fields.');
    databaseDiagnosticCheck($row['error_id'] === ($operation === 'connection' ? 'DATABASE_CONNECTION_FAILED' : 'DATABASE_QUERY_FAILED'),
        'Stable identifier distinguishes connection and query failures.');
    if ($context !== null) {
        databaseDiagnosticCheck($row['request_id'] === $context->id() && $row['module'] === $context->module()
            && $row['context_operation'] === $context->operation(), 'Trusted use-case context correlates with the database stage.');
    } else {
        databaseDiagnosticCheck(!array_key_exists('request_id', $row) && !array_key_exists('module', $row)
            && !array_key_exists('context_operation', $row), 'Standalone failures do not fabricate request context.');
    }
}
final class DiagnosticPdo extends PDO {
    public string $mode;
    public array $attributes = [];
    public ?DiagnosticStatement $lastStatement = null;
    public string $state = '42000';
    public function __construct(string $mode) { $this->mode = $mode; }
    public function setAttribute($attribute, $value) { $this->attributes[$attribute] = $value; return true; }
    public function prepare($sql, $options = []) {
        if ($this->mode === 'prepare') return false;
        return $this->lastStatement = new DiagnosticStatement($this->mode, $this->state);
    }
    public function errorInfo() { return [$this->state, 1234, 'private-driver-secret: private-account@example.invalid']; }
}
final class DiagnosticStatement extends PDOStatement {
    private string $mode, $state;
    public int $closed = 0;
    public array $bound = [];
    public function __construct(string $mode, string $state) { $this->mode = $mode; $this->state = $state; }
    private function injectedException(): PDOException {
        $error = new PDOException('private-exception-secret: SELECT private-sql-secret');
        $error->errorInfo = $this->errorInfo(); return $error;
    }
    public function execute($parameters = null) {
        $this->bound = $parameters;
        if ($this->mode === 'execute-throw') throw $this->injectedException();
        return $this->mode !== 'execute';
    }
    public function fetch($how = null, $orientation = PDO::FETCH_ORI_NEXT, $offset = 0) {
        if ($this->mode === 'fetch-throw') throw $this->injectedException();
        return false;
    }
    #[ReturnTypeWillChange]
    public function fetchAll($mode = null, ...$args) {
        if ($this->mode === 'fetch-all-throw') throw $this->injectedException();
        return false;
    }
    public function errorInfo() { return [$this->state, 1234, 'private-driver-secret: private-account@example.invalid']; }
    public function errorCode() { return $this->state; }
    public function closeCursor() { ++$this->closed; return true; }
}

$temporaryRoot = sys_get_temp_dir().'/webengine-database-diagnostics-'.bin2hex(random_bytes(8));
mkdir($temporaryRoot, 0700);
$logPath = $temporaryRoot.'/database.jsonl';
define('WEBENGINE_DATABASE_ERRORLOG', $logPath);
$autoloadCalls = 0;
$autoloadProbe = static function (string $class) use (&$autoloadCalls): void {
    ++$autoloadCalls; throw new RuntimeException('Standalone facade attempted to load '.$class);
};
spl_autoload_register($autoloadProbe);
try {
    databaseDiagnosticCheck(!class_exists(RequestContext::class, false), 'Standalone fixture begins without backend context loaded.');
    $pdo = new DiagnosticPdo('prepare'); $db = dB::fromPdo($pdo);
    databaseDiagnosticCheck($db->query('SELECT private-sql-secret', ['private-binding-secret']) === false,
        'Standalone failed prepare retains its false result.');
    databaseDiagnosticFailure($db, $logPath, 'prepare', '42000');
    databaseDiagnosticCheck($autoloadCalls === 0 && !class_exists(RequestContext::class, false),
        'Database failure never invokes the backend autoloader.');
    databaseDiagnosticCheck($pdo->attributes === [PDO::ATTR_ERRMODE=>PDO::ERRMODE_SILENT, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC],
        'Diagnostics retain facade PDO attribute initialization.');
    spl_autoload_unregister($autoloadProbe);

    require dirname(__DIR__, 2).'/includes/backend/src/Support/RequestContext.php';
    databaseDiagnosticCheck(RequestContext::current() === null, 'Loading the context class does not start a request.');
    $context = RequestContext::start('account', 'balances.read', '0123456789abcdef');
    foreach ([
        ['prepare', 'query', false, 'prepare'], ['execute', 'query', false, 'execute'],
        ['execute-throw', 'query', false, 'execute'], ['fetch', 'query_fetch_single', null, 'fetch'],
        ['fetch-throw', 'query_fetch_single', null, 'fetch'], ['fetch-all', 'query_fetch', false, 'fetch'],
        ['fetch-all-throw', 'query_fetch', false, 'fetch']
    ] as [$mode, $method, $expected, $stage]) {
        $pdo = new DiagnosticPdo($mode); $db = dB::fromPdo($pdo);
        $before = count(databaseDiagnosticRows($logPath));
        databaseDiagnosticCheck($db->$method('SELECT private-sql-secret WHERE value = ?', ['private-binding-secret']) === $expected,
            $mode.' retains the expected legacy failure result.');
        databaseDiagnosticCheck(count(databaseDiagnosticRows($logPath)) === $before + 1,
            $mode.' records exactly one failure.');
        databaseDiagnosticFailure($db, $logPath, $stage, '42000', $context);
        if ($pdo->lastStatement !== null) {
            databaseDiagnosticCheck($pdo->lastStatement->closed === 1 && $pdo->lastStatement->bound === ['private-binding-secret'],
                $mode.' retains parameter binding and cursor cleanup.');
        }
    }
    $pdo = new DiagnosticPdo('prepare'); $pdo->state = 'private-state-secret'; $db = dB::fromPdo($pdo);
    databaseDiagnosticCheck($db->query('SELECT private-sql-secret') === false, 'Invalid driver SQLSTATE retains the failure result.');
    databaseDiagnosticFailure($db, $logPath, 'prepare', 'unknown', $context);
    $connection = new dB('fixture-host', '1433', 'fixture-db', 'fixture-user', 'fixture-password', 0, new stdClass());
    databaseDiagnosticCheck($connection->dead && !$connection->ok && $connection->db === null,
        'Injected invalid connection retains unavailable state without opening a driver.');
    databaseDiagnosticFailure($connection, $logPath, 'connection', 'unknown', $context);
    $firstReference = $connection->error;
    databaseDiagnosticCheck($connection->query('SELECT private-sql-secret', ['private-binding-secret']) === false
        && $connection->error !== $firstReference, 'Querying a dead connection retains false and allocates a fresh reference.');
    databaseDiagnosticFailure($connection, $logPath, 'connection', 'unknown', $context);
    $previous = RequestContext::scope('account', 'history.read');
    $scopedContext = RequestContext::current();
    $db = dB::fromPdo(new DiagnosticPdo('prepare')); $db->query('SELECT private-sql-secret');
    databaseDiagnosticFailure($db, $logPath, 'prepare', '42000', $scopedContext);
    databaseDiagnosticCheck($scopedContext->id() === $context->id(), 'Nested diagnostic scope keeps the request correlation ID.');
    RequestContext::restore($previous); RequestContext::clear();
    $db = dB::fromPdo(new DiagnosticPdo('prepare')); $db->query('SELECT private-sql-secret');
    databaseDiagnosticFailure($db, $logPath, 'prepare', '42000');
    databaseDiagnosticCheck(RequestContext::current() === null, 'Standalone failure with the class loaded does not create a context.');

    $sqlite = dB::fromPdo(new PDO('sqlite::memory:'));
    $sqlite->executeOrFail('CREATE TABLE synthetic (id INTEGER PRIMARY KEY, value TEXT)');
    $sqlite->executeOrFail('INSERT INTO synthetic VALUES (?, ?)', [1, 'private-binding-secret']);
    $sqlite->transaction(static function (dB $db): void { $db->query('INSERT INTO synthetic VALUES (?, ?)', [2, 'fixture']); });
    $committedRow = $sqlite->query_fetch_single('SELECT id FROM synthetic WHERE id = ?', [2]);
    databaseDiagnosticCheck(is_array($committedRow) && array_keys($committedRow) === ['id'] && (int)$committedRow['id'] === 2,
        'Successful transaction and bound read retain their contracts.');
    try {
        $sqlite->transaction(static function (dB $db): void {
            $db->query('INSERT INTO synthetic VALUES (?, ?)', [3, 'rolled-back']);
            $db->query('INSERT INTO synthetic VALUES (?, ?)', [1, 'private-binding-secret']);
        });
        databaseDiagnosticCheck(false, 'An ignored failed query must reject transaction commit.');
    } catch (RuntimeException $error) {
        databaseDiagnosticCheck($error->getMessage() === 'Transaction contains a failed database operation.',
            'Ignored query failure still raises the existing transaction error.');
    }
    databaseDiagnosticCheck($sqlite->fetchOneOrFail('SELECT * FROM synthetic WHERE id = ?', [3]) === null,
        'Failure diagnostics preserve rollback of the owning transaction.');
    $sqlite->db->beginTransaction();
    try { $sqlite->transaction(static function (): void {}); databaseDiagnosticCheck(false, 'Nested transaction must fail.'); }
    catch (LogicException $error) { databaseDiagnosticCheck($sqlite->db->inTransaction(), 'Externally owned transaction remains active after refusal.'); }
    $sqlite->db->rollBack();
    $log = file_get_contents($logPath);
    foreach (['private-sql-secret', 'private-binding-secret', 'private-driver-secret', 'private-exception-secret', 'private-state-secret',
        'private-account@example.invalid', 'fixture-host', 'fixture-db', 'fixture-user', 'fixture-password'] as $secret) {
        databaseDiagnosticCheck(strpos($log, $secret) === false, 'Diagnostics exclude '.$secret.'.');
    }

    // Replacing the owned fixture file with a directory reliably rejects writes on Windows/Unix.
    unlink($logPath); mkdir($logPath, 0700);
    $warningCalls = 0; $unsuppressedWarnings = 0;
    set_error_handler(static function (int $severity) use (&$warningCalls, &$unsuppressedWarnings): bool {
        ++$warningCalls;
        if (error_reporting() & $severity) { ++$unsuppressedWarnings; throw new RuntimeException('Unsuppressed fixture log warning.'); }
        return true;
    });
    try {
        databaseDiagnosticCheck($sqlite->query('SELECT * FROM absent_fixture_table', ['private-binding-secret']) === false
            && !$sqlite->ok && (bool)preg_match('/^Database prepare failed\. Reference: [a-f0-9]{16}$/D', $sqlite->error),
            'A failed log sink preserves the original false result and safe database error.');
        try { $sqlite->fetchAllOrFail('SELECT * FROM absent_fixture_table'); databaseDiagnosticCheck(false, 'Strict failure must still throw.'); }
        catch (RuntimeException $error) { databaseDiagnosticCheck($error->getMessage() === $sqlite->error, 'A failed sink preserves the strict database exception.'); }
        try {
            $sqlite->transaction(static function (dB $db): void {
                $db->query('INSERT INTO synthetic VALUES (?, ?)', [4, 'rolled-back']);
                $db->query('INSERT INTO synthetic VALUES (?, ?)', [1, 'private-binding-secret']);
            });
            databaseDiagnosticCheck(false, 'Logging failure cannot permit commit.');
        } catch (RuntimeException $error) {
            databaseDiagnosticCheck($error->getMessage() === 'Transaction contains a failed database operation.',
                'Failed logging preserves transaction failure identity.');
        }
        databaseDiagnosticCheck($sqlite->fetchOneOrFail('SELECT * FROM synthetic WHERE id = ?', [4]) === null,
            'Failed logging does not prevent transaction rollback.');
        databaseDiagnosticCheck($warningCalls >= 3 && $unsuppressedWarnings === 0, 'Rejected log writes suppress warnings before shared error handling.');
    } finally { restore_error_handler(); }
    set_error_handler(static function (): bool { throw new RuntimeException('Fixture handler converts even suppressed warnings.'); });
    try {
        databaseDiagnosticCheck($sqlite->query('SELECT * FROM absent_fixture_table') === false,
            'Even a throwing custom warning handler cannot replace the database result.');
    } finally { restore_error_handler(); }
    databaseDiagnosticCheck($sqlite->query_fetch('SELECT * FROM synthetic WHERE id = 999') === null && $sqlite->ok && $sqlite->error === null,
        'Successful empty read clears prior failure after rejected logging.');
    echo 'PASS: '.$checks.' isolated database diagnostic checks. No installed connections or player data used.'.PHP_EOL;
} finally {
    spl_autoload_unregister($autoloadProbe);
    if (is_file($logPath)) unlink($logPath);
    if (is_dir($logPath)) rmdir($logPath);
    rmdir($temporaryRoot);
}
