<?php
/** Standalone fake-PDO characterization; no configuration, autoloader or driver connection. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 1) { fwrite(STDERR, "This synthetic fixture accepts no options.\n"); exit(2); }
require dirname(__DIR__, 2).'/includes/classes/class.database.php';

$checks = 0;
function transactionFailureCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function transactionFailureCatch(callable $operation): Throwable
{
    try { $operation(); }
    catch (Throwable $error) { return $error; }
    throw new RuntimeException('FAIL: expected synthetic failure was not raised.');
}
function transactionFailureRows(string $path): array
{
    if (!is_file($path)) return [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) throw new RuntimeException('FAIL: owned fixture log could not be read.');
    return array_map(static function(string $line): array {
        return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }, $lines);
}
function transactionFailureNativeError(string $kind): PDOException
{
    $error = new PDOException('private-native-secret-'.$kind);
    $error->errorInfo = ['HY000', 123, 'private-driver-secret'];
    return $error;
}

/** Pending/committed markers model ownership effects, without executing SQL. */
final class TransactionFailurePdo extends PDO
{
    public bool $active = false, $beginResult = true, $commitResult = true, $rollbackResult = true;
    public ?Throwable $beginError = null, $commitError = null, $rollbackError = null;
    public array $trace = [], $plans = [], $statements = [], $pending = [], $committed = [];
    public function __construct() {}
    public function setAttribute($attribute, $value) { return true; }
    public function inTransaction() { $this->trace[] = 'inspect'; return $this->active; }
    public function beginTransaction() {
        $this->trace[] = 'begin';
        if ($this->beginError !== null) throw $this->beginError;
        if (!$this->beginResult) return false;
        $this->active = true; $this->pending = []; return true;
    }
    public function commit() {
        $this->trace[] = 'commit';
        if ($this->commitError !== null) throw $this->commitError;
        if (!$this->commitResult) return false;
        $this->committed = array_merge($this->committed, $this->pending);
        $this->pending = []; $this->active = false; return true;
    }
    public function rollBack() {
        $this->trace[] = 'rollback';
        if ($this->rollbackError !== null) throw $this->rollbackError;
        if (!$this->rollbackResult) return false;
        $this->pending = []; $this->active = false; return true;
    }
    public function prepare($sql, $options = []) {
        $this->trace[] = 'prepare';
        $plan = $this->plans ? array_shift($this->plans) : [];
        $statement = new TransactionFailureStatement($this, $plan);
        $this->statements[] = $statement; return $statement;
    }
    public function exec($sql) { $this->trace[] = 'raw-failure'; return false; }
    public function errorInfo() { return ['HY000', 123, 'private-driver-secret']; }
    public function write(array $parameters): void {
        if (!$parameters) return;
        if ($this->active) $this->pending[] = $parameters[0];
        else $this->committed[] = $parameters[0];
    }
}
final class TransactionFailureStatement extends PDOStatement
{
    private TransactionFailurePdo $pdo;
    private array $plan;
    public int $closed = 0;
    public array $bound = [];
    public function __construct(TransactionFailurePdo $pdo, array $plan) { $this->pdo = $pdo; $this->plan = $plan; }
    private function result(string $stage, $default) {
        $result = array_key_exists($stage, $this->plan) ? $this->plan[$stage] : $default;
        if ($result instanceof Throwable) throw $result;
        return $result;
    }
    public function execute($parameters = null) {
        $this->pdo->trace[] = 'execute'; $this->bound = $parameters;
        $result = $this->result('execute', true);
        if ($result) $this->pdo->write($parameters);
        return $result;
    }
    public function fetch($how = null, $orientation = PDO::FETCH_ORI_NEXT, $offset = 0) {
        $this->pdo->trace[] = 'fetch'; return $this->result('fetch', ['value'=>'synthetic']);
    }
    #[ReturnTypeWillChange]
    public function fetchAll($mode = null, ...$args) {
        $this->pdo->trace[] = 'fetch-all'; return $this->result('fetch-all', [['value'=>'synthetic']]);
    }
    public function rowCount() { $this->pdo->trace[] = 'row-count'; return $this->result('row-count', 1); }
    public function closeCursor() { ++$this->closed; $this->pdo->trace[] = 'close'; return $this->result('close', true); }
    public function errorInfo() { return ['HY000', 123, 'private-driver-secret']; }
    public function errorCode() { return 'HY000'; }
}
function transactionFailureFacade(): array
{
    $pdo = new TransactionFailurePdo();
    return [dB::fromPdo($pdo), $pdo];
}
function transactionFailureSafeError(dB $db, string $path, string $stage): void
{
    $rows = transactionFailureRows($path); $row = end($rows);
    transactionFailureCheck(!$db->ok && $db->error === 'Database '.$stage.' failed. Reference: '.$row['reference'],
        'Facade failure text retains the sanitized logged reference.');
    transactionFailureCheck($row['operation'] === $stage && $row['sqlstate'] === 'HY000',
        'Failure retains its PDO stage and validated SQLSTATE.');
}

$temporaryRoot = sys_get_temp_dir().'/webengine-transaction-failures-'.bin2hex(random_bytes(8));
if (!mkdir($temporaryRoot, 0700)) throw new RuntimeException('Could not create owned fixture directory.');
$logPath = $temporaryRoot.'/database.jsonl';
define('WEBENGINE_DATABASE_ERRORLOG', $logPath);
$autoloadCalls = 0;
$autoloadProbe = static function(string $class) use (&$autoloadCalls): void {
    ++$autoloadCalls; throw new RuntimeException('Fixture attempted to autoload a dependency.');
};
spl_autoload_register($autoloadProbe);
$privateSql = 'INSERT INTO fixture_private_table VALUES (?)';
try {
    transactionFailureCheck(!class_exists('WebEngine\\Backend\\Support\\RequestContext', false),
        'Standalone fixture begins without backend request context.');

    foreach (['false', 'throw'] as $mode) {
        [$db, $pdo] = transactionFailureFacade(); $called = false;
        $native = transactionFailureNativeError('begin');
        if ($mode === 'false') $pdo->beginResult = false; else $pdo->beginError = $native;
        $error = transactionFailureCatch(static function() use ($db, &$called): void {
            $db->transaction(static function() use (&$called): void { $called = true; });
        });
        transactionFailureCheck($mode === 'throw' ? $error === $native : $error instanceof RuntimeException && $error->getMessage() === 'Could not start database transaction.',
            'Begin '.$mode.' retains its current exception contract.');
        transactionFailureCheck(!$called && !$pdo->active && $pdo->trace === ['inspect', 'begin'],
            'Begin '.$mode.' invokes no callback, commit or rollback.');
        transactionFailureCheck(transactionFailureRows($logPath) === [], 'Begin failures do not fabricate query diagnostics.');
        $pdo->beginResult = true; $pdo->beginError = null; $pdo->trace = [];
        transactionFailureCheck($db->transaction(static fn() => 'recovered') === 'recovered' && $pdo->trace === ['inspect', 'begin', 'commit'],
            'Begin '.$mode.' leaves no facade ownership state behind.');
    }

    foreach (['false', 'throw'] as $mode) {
        [$db, $pdo] = transactionFailureFacade(); $native = transactionFailureNativeError('commit');
        if ($mode === 'false') $pdo->commitResult = false; else $pdo->commitError = $native;
        $error = transactionFailureCatch(static function() use ($db, $pdo, $privateSql): void {
            $db->transaction(static function(dB $owner) use ($db, $pdo, $privateSql): int {
                transactionFailureCheck($owner === $db && $owner->db === $pdo, 'Transaction passes its exact facade and PDO owner.');
                $owner->query($privateSql, ['private-binding-secret']); return 37;
            });
        });
        transactionFailureCheck($mode === 'throw' ? $error === $native : $error instanceof RuntimeException && $error->getMessage() === 'Could not commit database transaction.',
            'Commit '.$mode.' retains its exception contract.');
        transactionFailureCheck(!$pdo->active && $pdo->pending === [] && $pdo->committed === [],
            'Commit '.$mode.' attempts rollback of the owning pending writes.');
        transactionFailureCheck($pdo->trace === ['inspect', 'begin', 'prepare', 'execute', 'close', 'commit', 'inspect', 'rollback'],
            'Commit '.$mode.' preserves callback, cursor and rollback ordering.');
        transactionFailureCheck($pdo->statements[0]->closed === 1 && transactionFailureRows($logPath) === [],
            'Commit '.$mode.' closes the statement without inventing query diagnostics.');
    }

    [$db, $pdo] = transactionFailureFacade();
    $resultObject = new stdClass();
    foreach ([null, false, 0, 37, 'synthetic-result', [], $resultObject] as $expected) {
        $pdo->trace = [];
        transactionFailureCheck($db->transaction(static fn() => $expected) === $expected,
            'Transaction preserves callback return value and object identity.');
        transactionFailureCheck($pdo->trace === ['inspect', 'begin', 'commit'] && !$pdo->active,
            'A successful callback commits exactly once without rollback.');
    }
    foreach ([new RuntimeException('private-callback-secret'), transactionFailureNativeError('callback'), new Error('private-callback-secret')] as $native) {
        [$db, $pdo] = transactionFailureFacade();
        $error = transactionFailureCatch(static function() use ($db, $native, $privateSql): void {
            $db->transaction(static function(dB $owner) use ($native, $privateSql): void {
                $owner->query($privateSql, ['pending-marker']); throw $native;
            });
        });
        transactionFailureCheck($error === $native, 'Callback Throwable retains original identity after successful rollback.');
        transactionFailureCheck(!$pdo->active && $pdo->pending === [] && $pdo->committed === [] && end($pdo->trace) === 'rollback',
            'Callback Throwable rolls back only the owning writes.');
    }

    [$db, $pdo] = transactionFailureFacade(); $pdo->plans = [['execute'=>false], []];
    $before = count(transactionFailureRows($logPath));
    $error = transactionFailureCatch(static function() use ($db, $privateSql): void {
        $db->transaction(static function(dB $owner) use ($privateSql): void {
            transactionFailureCheck($owner->query($privateSql, ['private-binding-secret']) === false,
                'Ignored facade failure still returns legacy false.');
            transactionFailureCheck($owner->query($privateSql, ['pending-marker']) === true && $owner->ok && $owner->error === null,
                'Later successful query clears public error state.');
        });
    });
    transactionFailureCheck($error instanceof RuntimeException && $error->getMessage() === 'Transaction contains a failed database operation.',
        'Successful query cannot clear a poisoned owning transaction.');
    transactionFailureCheck(!$pdo->active && $pdo->pending === [] && $pdo->committed === [] && !in_array('commit', $pdo->trace, true),
        'Poisoned transaction rolls back without attempting commit.');
    transactionFailureCheck($pdo->statements[0]->closed === 1 && $pdo->statements[1]->closed === 1 && count(transactionFailureRows($logPath)) === $before + 1,
        'Both cursors close while the ignored failure records once.');
    transactionFailureCheck($db->transaction(static fn() => 'next-operation') === 'next-operation' && !$pdo->active,
        'Finished rollback resets the private failure flag for the next operation.');

    [$db, $pdo] = transactionFailureFacade(); $pdo->beginTransaction(); $pdo->trace = []; $called = false;
    $error = transactionFailureCatch(static function() use ($db, &$called): void {
        $db->transaction(static function() use (&$called): void { $called = true; });
    });
    transactionFailureCheck($error instanceof LogicException && !$called && $pdo->active && $pdo->trace === ['inspect'],
        'Externally owned transaction is refused without taking ownership.');
    $pdo->plans = [['execute'=>false]];
    transactionFailureCheck($db->query($privateSql, ['private-binding-secret']) === false && $pdo->active,
        'Failed facade query leaves the external transaction active.');
    transactionFailureSafeError($db, $logPath, 'execute');
    transactionFailureCheck(!in_array('commit', $pdo->trace, true) && !in_array('rollback', $pdo->trace, true),
        'External query failure invokes neither commit nor rollback.');
    $pdo->rollBack();
    transactionFailureCheck($db->transaction(static fn() => 'external-complete') === 'external-complete',
        'An external failure does not poison a later facade-owned transaction.');

    [$db, $pdo] = transactionFailureFacade(); $before = count(transactionFailureRows($logPath));
    $value = $db->transaction(static function(dB $owner) use ($privateSql): string {
        transactionFailureCheck($owner->db->exec($privateSql) === false, 'Raw PDO exposes its independent false result.');
        $owner->query($privateSql, ['raw-failure-ignored']); return 'raw-contract';
    });
    transactionFailureCheck($value === 'raw-contract' && $pdo->committed === ['raw-failure-ignored'] && !$pdo->active,
        'Current raw PDO failure bypasses the facade failed flag and permits commit.');
    transactionFailureCheck($db->ok && $db->error === null && count(transactionFailureRows($logPath)) === $before,
        'Raw PDO failure does not synthesize facade state or diagnostic entries.');

    foreach (['false', 'throw'] as $mode) {
        [$db, $pdo] = transactionFailureFacade();
        $primary = new RuntimeException('private-primary-secret'); $cleanup = transactionFailureNativeError('rollback');
        if ($mode === 'false') $pdo->rollbackResult = false; else $pdo->rollbackError = $cleanup;
        $error = transactionFailureCatch(static function() use ($db, $primary, $privateSql): void {
            $db->transaction(static function(dB $owner) use ($primary, $privateSql): void {
                $owner->query($privateSql, ['pending-marker']); throw $primary;
            });
        });
        transactionFailureCheck($error === ($mode === 'false' ? $primary : $cleanup),
            'Current rollback '.$mode.' behavior preserves or replaces the primary Throwable as characterized.');
        transactionFailureCheck($pdo->active && $pdo->pending === ['pending-marker'] && $pdo->committed === [] && end($pdo->trace) === 'rollback',
            'Failed rollback leaves the fake native transaction and pending writes active.');
        $refusal = transactionFailureCatch(static function() use ($db): void { $db->transaction(static function(): void {}); });
        transactionFailureCheck($refusal instanceof LogicException && $pdo->active,
            'Facade refuses to start again while failed rollback remains active.');
        $pdo->rollbackResult = true; $pdo->rollbackError = null; $pdo->rollBack();
        transactionFailureCheck($db->transaction(static fn() => 'cleanup-complete') === 'cleanup-complete',
            'Caller cleanup permits a fresh transaction after failed rollback.');
    }

    [$db, $pdo] = transactionFailureFacade(); $pdo->plans = [['close'=>false]];
    transactionFailureCheck($db->query($privateSql) === true && $db->ok && $db->error === null && $pdo->statements[0]->closed === 1,
        'Current closeCursor false return is ignored after a successful query.');
    [$db, $pdo] = transactionFailureFacade(); $cleanup = new Error('private-cleanup-secret'); $pdo->plans = [['close'=>$cleanup]];
    $before = count(transactionFailureRows($logPath));
    transactionFailureCheck(transactionFailureCatch(static fn() => $db->query($privateSql)) === $cleanup,
        'Successful query propagates the original cursor cleanup Throwable.');
    transactionFailureCheck($db->ok && $db->error === null && $pdo->statements[0]->closed === 1 && count(transactionFailureRows($logPath)) === $before,
        'Cursor cleanup Throwable does not create a facade query failure.');

    [$db, $pdo] = transactionFailureFacade(); $cleanup = new Error('private-cleanup-secret');
    $pdo->plans = [['execute'=>false, 'close'=>$cleanup]]; $before = count(transactionFailureRows($logPath));
    transactionFailureCheck(transactionFailureCatch(static fn() => $db->executeOrFail($privateSql, ['private-binding-secret'])) === $cleanup,
        'Current execute failure cleanup Throwable masks the strict generic database error.');
    transactionFailureSafeError($db, $logPath, 'execute');
    transactionFailureCheck($pdo->statements[0]->closed === 1 && count(transactionFailureRows($logPath)) === $before + 1,
        'Masked execute failure still closes once and records one sanitized failure.');

    foreach (['fetchOneOrFail'=>'fetch', 'fetchAllOrFail'=>'fetch-all'] as $method => $stage) {
        [$db, $pdo] = transactionFailureFacade(); $native = transactionFailureNativeError('fetch'); $cleanup = new Error('private-cleanup-secret');
        $pdo->plans = [[$stage=>$native, 'close'=>$cleanup]]; $before = count(transactionFailureRows($logPath));
        transactionFailureCheck(transactionFailureCatch(static fn() => $db->$method($privateSql)) === $cleanup,
            'Current '.$method.' cleanup Throwable masks its caught PDO failure.');
        transactionFailureSafeError($db, $logPath, 'fetch');
        transactionFailureCheck($pdo->statements[0]->closed === 1 && count(transactionFailureRows($logPath)) === $before + 1,
            'Masked '.$method.' failure retains one cursor close and sanitized record.');
    }

    foreach ([0, 3] as $count) {
        [$db, $pdo] = transactionFailureFacade(); $pdo->plans = [['row-count'=>$count]];
        transactionFailureCheck($db->executeOrFail($privateSql) === $count && $pdo->trace === ['prepare', 'execute', 'row-count', 'close'],
            'Strict write returns the exact native row count and closes afterward.');
    }
    foreach ([null, new Error('private-cleanup-secret')] as $cleanup) {
        [$db, $pdo] = transactionFailureFacade(); $native = transactionFailureNativeError('row-count');
        $pdo->plans = [['row-count'=>$native, 'close'=>$cleanup ?? true]]; $before = count(transactionFailureRows($logPath));
        transactionFailureCheck(transactionFailureCatch(static fn() => $db->executeOrFail($privateSql)) === ($cleanup ?? $native),
            'Current rowCount and cleanup Throwables retain their propagation or masking contract.');
        transactionFailureCheck($pdo->statements[0]->closed === 1 && $db->ok && $db->error === null && count(transactionFailureRows($logPath)) === $before,
            'rowCount Throwable triggers cleanup without synthesizing facade diagnostics.');
    }
    [$db, $pdo] = transactionFailureFacade(); $native = new Error('private-row-count-secret'); $pdo->plans = [['row-count'=>$native]];
    $value = $db->transaction(static function(dB $owner) use ($native, $privateSql): string {
        $error = transactionFailureCatch(static fn() => $owner->executeOrFail($privateSql, ['row-count-ignored']));
        transactionFailureCheck($error === $native, 'Ignored rowCount Error retains identity inside the callback.'); return 'count-contract';
    });
    transactionFailureCheck($value === 'count-contract' && $pdo->committed === ['row-count-ignored'] && !$pdo->active,
        'Current ignored rowCount Error does not poison the facade transaction.');

    [$db, $pdo] = transactionFailureFacade(); $cleanup = new Error('private-cleanup-secret'); $pdo->plans = [['close'=>$cleanup]];
    $error = transactionFailureCatch(static function() use ($db, $privateSql): void {
        $db->transaction(static function(dB $owner) use ($privateSql): void { $owner->query($privateSql, ['pending-marker']); });
    });
    transactionFailureCheck($error === $cleanup && !$pdo->active && $pdo->pending === [] && $pdo->committed === [],
        'Uncaught cursor cleanup Error still rolls back the callback owning transaction.');

    $rows = transactionFailureRows($logPath);
    transactionFailureCheck(count($rows) === 5, 'Only the five facade execution/fetch failures write diagnostics.');
    foreach ($rows as $row) {
        transactionFailureCheck(array_keys($row) === ['at', 'level', 'reference', 'operation', 'sqlstate', 'error_id'],
            'Standalone unscoped failures contain no fabricated request, repository or connection labels.');
        transactionFailureCheck($row['level'] === 'error' && $row['error_id'] === 'DATABASE_QUERY_FAILED' && preg_match('/^[a-f0-9]{16}$/D', $row['reference']) === 1,
            'Standalone failure severity, identifier and random reference remain valid.');
    }
    $log = file_get_contents($logPath);
    foreach (['fixture_private_table', 'private-binding-secret', 'private-driver-secret', 'private-native-secret',
        'private-callback-secret', 'private-primary-secret', 'private-cleanup-secret', 'private-row-count-secret', 'pending-marker'] as $secret) {
        transactionFailureCheck(strpos($log, $secret) === false, 'Diagnostic log excludes synthetic SQL, bindings and native Throwable details.');
    }
    transactionFailureCheck($autoloadCalls === 0 && !class_exists('WebEngine\\Backend\\Support\\RequestContext', false),
        'All transaction and cleanup paths remain standalone without backend autoload.');
    echo 'PASS: '.$checks.' isolated database transaction failure checks. No driver connection or installed configuration used.'.PHP_EOL;
} finally {
    spl_autoload_unregister($autoloadProbe);
    if (is_file($logPath)) unlink($logPath);
    rmdir($temporaryRoot);
}
