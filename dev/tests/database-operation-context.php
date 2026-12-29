<?php
/** Synthetic per-facade diagnostic scopes; fake PDO and in-memory SQLite only. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 1) { fwrite(STDERR, "This synthetic fixture accepts no options.\n"); exit(2); }
require dirname(__DIR__, 2).'/includes/classes/class.database.php';

use WebEngine\Backend\Account\CredentialCreationException;
use WebEngine\Backend\Account\LegacyWorkflowRepository;
use WebEngine\Backend\Account\SqlConnectionHistoryReadRepository;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Support\RequestContext;

$checks = 0;
function operationCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function operationThrown(callable $work): Throwable {
    try { $work(); } catch (Throwable $error) { return $error; }
    throw new RuntimeException('FAIL: Expected a synthetic failure.');
}
function operationRows(): array {
    $lines = file(WEBENGINE_DATABASE_ERRORLOG, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) throw new RuntimeException('FAIL: Owned diagnostic log is unavailable.');
    return array_map(static function (string $line): array { return json_decode($line, true, 64, JSON_THROW_ON_ERROR); }, $lines);
}
function operationLast(): array { $rows = operationRows(); return $rows[count($rows)-1]; }
function operationFailure(dB $database): array {
    operationCheck($database->query('SELECT private-sql-secret WHERE private_column = ?', ['private-binding-secret']) === false,
        'Synthetic prepare failure retains the legacy false result');
    return operationLast();
}

final class OperationPdo extends PDO {
    public string $mode;
    public array $rows = [], $statements = [], $attributes = [];
    public $onCommit = null;
    public bool $active = false;
    public int $begins = 0, $commits = 0, $rollbacks = 0;
    public function __construct(string $mode = 'prepare') { $this->mode = $mode; }
    public function setAttribute($attribute, $value) { $this->attributes[$attribute] = $value; return true; }
    public function prepare($sql, $options = []) {
        if ($this->mode === 'prepare') return false;
        $mode = $this->mode === 'insert-false' && strpos($sql, 'INSERT INTO') === 0 ? 'execute' : $this->mode;
        return $this->statements[] = new OperationStatement($sql, $mode, $this->rows);
    }
    public function errorInfo() { return ['42000', 123, 'private-driver-secret; private-account@example.invalid']; }
    public function inTransaction() { return $this->active; }
    public function beginTransaction() { ++$this->begins; $this->active = true; return true; }
    public function commit() { ++$this->commits; if ($this->onCommit !== null) ($this->onCommit)(); $this->active = false; return true; }
    public function rollBack() { ++$this->rollbacks; $this->active = false; return true; }
}
final class OperationStatement extends PDOStatement {
    public string $sql;
    public array $bound = [];
    public int $closed = 0;
    private string $mode;
    private array $rows;
    public function __construct(string $sql, string $mode, array $rows) { $this->sql = $sql; $this->mode = $mode; $this->rows = $rows; }
    public function execute($parameters = null) { $this->bound = $parameters; return $this->mode !== 'execute'; }
    #[ReturnTypeWillChange]
    public function fetchAll($mode = null, ...$args) { return $this->mode === 'fetch-false' ? false : $this->rows; }
    public function fetch($how = null, $orientation = PDO::FETCH_ORI_NEXT, $offset = 0) { return $this->rows[0] ?? false; }
    public function errorInfo() { return ['42000', 123, 'private-driver-secret; private-account@example.invalid']; }
    public function errorCode() { return '00000'; }
    public function closeCursor() { ++$this->closed; return true; }
    public function rowCount() { return 3; }
}
/** A distinct callback facade catches accidental use of the outer transaction object. */
final class OperationTransactionOwner {
    public dB $owner;
    public int $transactions = 0;
    public function __construct(dB $owner) { $this->owner = $owner; }
    public function transaction(callable $work) { ++$this->transactions; return $this->owner->transaction($work); }
}

$temporaryRoot = sys_get_temp_dir().'/webengine-operation-context-'.bin2hex(random_bytes(8));
if (!mkdir($temporaryRoot, 0700)) throw new RuntimeException('FAIL: Cannot create owned fixture root.');
$logPath = $temporaryRoot.'/database.jsonl';
define('WEBENGINE_DATABASE_ERRORLOG', $logPath);
$autoloadCalls = 0;
$autoloadProbe = static function (string $class) use (&$autoloadCalls): void { ++$autoloadCalls; throw new RuntimeException('FAIL: Unexpected standalone autoload.'); };
spl_autoload_register($autoloadProbe);
try {
    $database = dB::fromPdo(new OperationPdo());
    $database->setDiagnosticConnection('MuOnline');
    $row = $database->withOperation('standalone.read', static function (dB $owner) use ($database): array {
        operationCheck($owner === $database, 'Scope callback receives the exact facade');
        return operationFailure($owner);
    });
    operationCheck($row['repository_operation'] === 'standalone.read' && $row['connection'] === 'MuOnline'
        && !array_intersect(['request_id', 'module', 'context_operation'], array_keys($row)), 'Standalone scope adds only its per-facade fields');
    operationCheck($autoloadCalls === 0 && !class_exists(RequestContext::class, false), 'Standalone scopes never load the backend context');
    operationCheck(!isset(operationFailure($database)['repository_operation']), 'Scope completion removes its operation label');
    spl_autoload_unregister($autoloadProbe);
    require dirname(__DIR__, 2).'/includes/backend/autoload.php';

    $request = RequestContext::start('website.usercp', 'myaccount', str_repeat('a', 32));
    $other = dB::fromPdo(new OperationPdo()); $other->setDiagnosticConnection('Me_MuOnline');
    $values = [false, null, [], ['key'=>'value'], 7, 2.5, 'value', new stdClass()];
    foreach ($values as $value) {
        $returned = $database->withOperation('account.outer', static function (dB $owner) use ($value) { return $value; });
        operationCheck($returned === $value && RequestContext::current() === $request, 'Scope preserves exact result and global request context');
    }
    $database->withOperation('account.outer', static function (dB $owner) use ($other, $request): void {
        $inner = $owner->withOperation('account.inner', static function (dB $innerOwner) use ($other): array {
            operationCheck(!isset(operationFailure($other)['repository_operation']), 'Another facade does not inherit the operation');
            return operationFailure($innerOwner);
        });
        operationCheck($inner['repository_operation'] === 'account.inner' && $inner['request_id'] === $request->id()
            && $inner['module'] === $request->module() && $inner['context_operation'] === $request->operation()
            && $inner['operation'] === 'prepare', 'Repository operation stays separate from request context and PDO stage');
        operationCheck(operationFailure($owner)['repository_operation'] === 'account.outer', 'Inner success restores the immediate outer label');
        foreach ([new RuntimeException('private-exception-secret'), new Error('private-error-secret')] as $failure) {
            $caught = operationThrown(static function () use ($owner, $failure): void {
                $owner->withOperation('account.failing', static function () use ($failure): void { throw $failure; });
            });
            operationCheck($caught === $failure && operationFailure($owner)['repository_operation'] === 'account.outer', 'Exception and Error identity survive nested restoration');
        }
        $other->withOperation('other.read', static function (dB $different) use ($owner): void {
            operationCheck(operationFailure($different)['repository_operation'] === 'other.read'
                && operationFailure($owner)['repository_operation'] === 'account.outer', 'Concurrent facade labels remain independent');
        });
    });
    operationCheck(!isset(operationFailure($database)['repository_operation']) && RequestContext::current() === $request,
        'Outer scope restores null without changing RequestContext');
    foreach ([new RuntimeException('private-exception-secret'), new Error('private-error-secret')] as $failure) {
        $caught = operationThrown(static function () use ($database, $failure): void {
            $database->withOperation('account.failing', static function () use ($failure): void { throw $failure; });
        });
        operationCheck($caught === $failure && !isset(operationFailure($database)['repository_operation']), 'Top-level Throwable restores the unlabelled facade');
    }
    $invalidLabels = ['', 'private/account@example.invalid', "private\nlabel", str_repeat('a', 81), 1, null, [], new stdClass()];
    $database->withOperation('account.outer', static function (dB $owner) use ($invalidLabels): void {
        foreach ($invalidLabels as $label) {
            $row = $owner->withOperation($label, static function (dB $inner): array { return operationFailure($inner); });
            operationCheck(!isset($row['repository_operation']) && operationFailure($owner)['repository_operation'] === 'account.outer', 'Invalid labels are omitted and still restore the parent');
        }
        $row = $owner->withOperation('A'.str_repeat('a', 79), static function (dB $inner): array { return operationFailure($inner); });
        operationCheck(strlen($row['repository_operation']) === 80, 'The bounded operation label accepts its exact maximum');
    });
    foreach (['private-host-secret', 'muonline', null, 1] as $name) {
        $database->setDiagnosticConnection($name);
        operationCheck(!isset(operationFailure($database)['connection']), 'Only exact logical connection names can be logged');
    }
    $database->setDiagnosticConnection('MuOnline');
    operationCheck(operationFailure($database)['connection'] === 'MuOnline', 'Logical connection persists outside an operation scope');

    $pdo = new OperationPdo('success'); $read = dB::fromPdo($pdo);
    foreach ([['query_fetch', null], ['query_fetch_single', null], ['fetchAllOrFail', []], ['fetchOneOrFail', null], ['query', true], ['executeOrFail', 3]] as [$method, $expected]) {
        $result = $read->withOperation('repository.read', static function (dB $owner) use ($method) { return $owner->$method('SELECT private-sql-secret', ['private-binding-secret']); });
        $statement = end($pdo->statements);
        operationCheck($result === $expected && $statement->bound === ['private-binding-secret'] && $statement->closed === 1,
            'Scope preserves empty/read/write contract, exact bindings and cursor cleanup');
    }
    $pdo->rows = [['value'=>7]];
    operationCheck($read->withOperation('repository.read', static function (dB $owner): array { return $owner->query_fetch('SELECT value'); }) === [['value'=>7]], 'Legacy nonempty reads retain their rows');
    foreach ([['execute', 'query', false, 'execute'], ['fetch-false', 'query_fetch', false, 'fetch']] as [$mode, $method, $expected, $stage]) {
        $pdo->mode = $mode;
        operationCheck($read->withOperation('repository.failed', static function (dB $owner) use ($method) { return $owner->$method('SELECT private-sql-secret', ['private-binding-secret']); }) === $expected,
            'Scope preserves legacy execute and fetch failures');
        $row = operationLast(); $statement = end($pdo->statements);
        operationCheck($row['repository_operation'] === 'repository.failed' && $row['operation'] === $stage && $statement->closed === 1,
            'Failure retains its PDO stage and one cursor close');
    }
    $pdo->mode = 'prepare';
    $error = operationThrown(static function () use ($read): void { $read->withOperation('repository.strict', static function (dB $owner): void { $owner->fetchAllOrFail('SELECT private-sql-secret'); }); });
    $row = operationLast();
    operationCheck($error instanceof RuntimeException && $error->getMessage() === $read->error
        && $row['repository_operation'] === 'repository.strict' && strpos($error->getMessage(), $row['reference']) !== false,
        'Strict failure retains its generic exception and independent database reference');
    operationCheck(!isset(operationFailure($read)['repository_operation']), 'Strict failure does not leak its label into later queries');

    $factoryCalls = 0;
    $history = new SqlConnectionHistoryReadRepository(static function () use (&$factoryCalls, $database): dB { ++$factoryCalls; return $database; });
    operationCheck($history->recent('Player') === null && $factoryCalls === 0, 'Unmapped history stays lazy and null');
    foreach (['_TBL_CH_'=>'FixtureHistory', '_CLMN_CH_DATE_'=>'SeenAt', '_CLMN_CH_SRVNM_'=>'Server', '_CLMN_CH_IP_'=>'Address', '_CLMN_CH_STATE_'=>'State', '_CLMN_CH_ACCID_'=>'Username', '_CLMN_CH_ID_'=>'HistoryId'] as $key=>$value) define($key, $value);
    operationCheck($history->recent('Player') === false && $factoryCalls === 1, 'Actual history adapter retains failed legacy read');
    operationCheck(operationLast()['repository_operation'] === 'account.connection-history.read' && !isset(operationFailure($database)['repository_operation']), 'Actual history read supplies and restores its fixed label');
    $legacyHistory = new SqlConnectionHistoryReadRepository(static function () { return new class { public function query_fetch($sql, $arguments) { return false; } }; });
    operationCheck($legacyHistory->recent('Player') === false, 'History compatibility doubles without dB keep their old path');
    $historyPdo = new OperationPdo('success'); $historyDb = dB::fromPdo($historyPdo);
    $history = new SqlConnectionHistoryReadRepository(static function () use ($historyDb): dB { return $historyDb; });
    operationCheck($history->recent('Player') === null, 'Actual mapped history retains empty legacy null');
    $historyPdo->rows = [['SeenAt'=>'fixture-date']];
    operationCheck($history->recent('Player') === [['SeenAt'=>'fixture-date']], 'Actual mapped history retains nonempty rows');
    $statement = end($historyPdo->statements);
    operationCheck($statement->sql === 'SELECT TOP 10 SeenAt, Server, Address, State FROM FixtureHistory WHERE Username = ? ORDER BY HistoryId DESC'
        && $statement->bound === ['Player'] && $statement->closed === 1, 'Actual history retains its SQL, account binding and cursor lifetime');
    $factoryError = new Error('private-error-secret');
    $history = new SqlConnectionHistoryReadRepository(static function () use ($factoryError): void { throw $factoryError; });
    operationCheck(operationThrown(static function () use ($history): void { $history->recent('Player'); }) === $factoryError,
        'History factory Throwable identity remains unchanged');

    foreach (['_TBL_MI_'=>'FixtureAccounts', '_CLMN_USERNM_'=>'Username', '_CLMN_PASSWD_'=>'Password', '_CLMN_MEMBNAME_'=>'DisplayName', '_CLMN_SNONUMBER_'=>'Serial', '_CLMN_EMAIL_'=>'Email', '_CLMN_BLOCCODE_'=>'Blocked', '_CLMN_CTLCODE_'=>'Control', '_CLMN_MEMBID_'=>'AccountId'] as $key=>$value) define($key, $value);
    $credentials = ['username'=>'Player', 'password'=>'private-password-secret', 'name'=>'Fixture', 'serial'=>'1234567890123', 'email'=>'private-account@example.invalid'];
    foreach (['prepare', 'insert-false'] as $mode) {
        $ownerPdo = new OperationPdo($mode); $owner = dB::fromPdo($ownerPdo); $outer = new OperationTransactionOwner($owner);
        $repository = new LegacyWorkflowRepository(new stdClass(), $outer, PasswordCodec::fromConfig([]));
        $error = operationThrown(static function () use ($repository, $credentials): void { $repository->createCredentials($credentials); });
        operationCheck($mode === 'prepare' ? ($error instanceof RuntimeException && !($error instanceof CredentialCreationException))
            : ($error instanceof CredentialCreationException && $error->reason() === CredentialCreationException::INSERT_FAILED), 'Credential lock/write errors retain their original exception contracts');
        operationCheck(operationLast()['repository_operation'] === 'account.credentials.create' && $outer->transactions === 1
            && $ownerPdo->begins === 1 && $ownerPdo->commits === 0 && $ownerPdo->rollbacks === 1, 'Credential diagnostics and rollback use the exact callback owner');
        $ownerPdo->mode = 'prepare';
        operationCheck(!isset(operationFailure($owner)['repository_operation']), 'Credential failure restores the callback owner label');
    }
    $ownerPdo = new OperationPdo('success'); $owner = dB::fromPdo($ownerPdo);
    $outer = new OperationTransactionOwner($owner);
    $repository = new LegacyWorkflowRepository(new stdClass(), $outer, PasswordCodec::fromConfig([]));
    $commitRow = null;
    $ownerPdo->onCommit = static function () use ($owner, $ownerPdo, &$commitRow): void {
        // Observe the label after the callback, at the existing commit stage. A fake
        // query failure here occurs after the facade's transactionFailed check;
        // this observer deliberately leaves that existing ordering unchanged.
        $ownerPdo->mode = 'prepare';
        try { $commitRow = operationFailure($owner); }
        finally { $ownerPdo->mode = 'success'; }
    };
    $result = $owner->withOperation('account.existing', static function () use ($repository, $credentials) { return $repository->createCredentials($credentials); });
    operationCheck($result === null && $outer->transactions === 1 && $ownerPdo->begins === 1 && $ownerPdo->commits === 1
        && $ownerPdo->rollbacks === 0 && !$ownerPdo->active, 'Actual dB credential success keeps its callback owner and original commit ordering');
    operationCheck(count($ownerPdo->statements) === 2 && $ownerPdo->statements[0]->bound === ['Player']
        && $ownerPdo->statements[1]->bound === ['Player', 'private-password-secret', 'Fixture', '1234567890123', 'private-account@example.invalid']
        && $ownerPdo->statements[0]->closed === 1 && $ownerPdo->statements[1]->closed === 1,
        'Successful actual dB credentials retain ordered lock/write bindings and cursor cleanup');
    operationCheck(is_array($commitRow) && $commitRow['repository_operation'] === 'account.existing'
        && $commitRow['request_id'] === $request->id(), 'Credential label restores its preexisting parent before commit runs');
    $ownerPdo->mode = 'prepare';
    operationCheck(!isset(operationFailure($owner)['repository_operation']), 'Successful credential transaction leaves no scope after its caller returns');

    $ownerPdo = new OperationPdo('success'); $ownerPdo->rows = [['AccountId'=>7]]; $owner = dB::fromPdo($ownerPdo);
    $outer = new OperationTransactionOwner($owner);
    $repository = new LegacyWorkflowRepository(new stdClass(), $outer, PasswordCodec::fromConfig([]));
    $error = operationThrown(static function () use ($repository, $credentials): void { $repository->createCredentials($credentials); });
    operationCheck($error instanceof CredentialCreationException && $error->reason() === CredentialCreationException::DUPLICATE_ACCOUNT
        && count($ownerPdo->statements) === 1 && $ownerPdo->commits === 0 && $ownerPdo->rollbacks === 1,
        'Actual dB duplicate credentials keep the typed reason and rollback before any INSERT');
    $ownerPdo->mode = 'prepare';
    operationCheck(!isset(operationFailure($owner)['repository_operation']), 'Duplicate credential failure also restores the callback owner label');
    $compatibility = new class {
        public $owner;
        public function __construct() { $this->owner = new class {
            public array $calls = [];
            public function fetchOneOrFail($sql, $values) { $this->calls[] = ['read', $values]; return null; }
            public function query($sql, $values) { $this->calls[] = ['write', $values]; return true; }
        }; }
        public function transaction(callable $work) { return $work($this->owner); }
    };
    $repository = new LegacyWorkflowRepository(new stdClass(), $compatibility, PasswordCodec::fromConfig([]));
    operationCheck($repository->createCredentials($credentials) === null && $compatibility->owner->calls === [
        ['read', ['Player']], ['write', ['Player', 'private-password-secret', 'Fixture', '1234567890123', 'private-account@example.invalid']]
    ], 'Non-dB credential doubles preserve exact callback-owner reads and bindings');

    $sqlite = dB::fromPdo(new PDO('sqlite::memory:'));
    $sqlite->executeOrFail('CREATE TABLE synthetic (id INTEGER PRIMARY KEY)');
    $sqlite->withOperation('repository.transaction', static function (dB $owner) use ($sqlite): void {
        $owner->transaction(static function (dB $transaction) use ($sqlite): void {
            operationCheck($transaction === $sqlite, 'Scope does not replace the transaction callback owner');
            $transaction->executeOrFail('INSERT INTO synthetic VALUES (1)');
        });
    });
    $committed = $sqlite->fetchOneOrFail('SELECT id FROM synthetic');
    operationCheck(is_array($committed) && count($committed) === 1 && (int)$committed['id'] === 1, 'Scoped transaction commits normally');
    $error = operationThrown(static function () use ($sqlite): void {
        $sqlite->withOperation('repository.rollback', static function (dB $owner): void {
            $owner->transaction(static function (dB $transaction): void { $transaction->query('INSERT INTO synthetic VALUES (2)'); $transaction->query('INSERT INTO absent_fixture_table VALUES (3)'); });
        });
    });
    operationCheck($error->getMessage() === 'Transaction contains a failed database operation.'
        && $sqlite->fetchOneOrFail('SELECT id FROM synthetic WHERE id=2') === null, 'Ignored legacy failure still poisons and rolls back the owned transaction');
    operationCheck(operationLast()['repository_operation'] === 'repository.rollback', 'Rollback failure record retains the owning scope');
    $sqlite->db->beginTransaction();
    $error = operationThrown(static function () use ($sqlite): void { $sqlite->withOperation('repository.external', static function (dB $owner): void { $owner->transaction(static function (): void {}); }); });
    operationCheck($error instanceof LogicException && $sqlite->db->inTransaction(), 'Scope preserves refusal to take over an external transaction');
    $sqlite->db->rollBack();

    $config = ['SQL_DB_HOST'=>'private-host-secret', 'SQL_DB_PORT'=>'1433', 'SQL_DB_NAME'=>'FixtureGame', 'SQL_DB_2_NAME'=>'FixtureAccounts', 'SQL_DB_USER'=>'private-user-secret', 'SQL_DB_PASS'=>'private-password-secret', 'SQL_PDO_DRIVER'=>3, 'SQL_USE_2_DB'=>false];
    file_put_contents($temporaryRoot.'/webengine.json', json_encode($config, JSON_THROW_ON_ERROR));
    $settings = new Repository($temporaryRoot); $created = [];
    $make = static function (string $logical) use (&$created): dB { $db = dB::fromPdo(new OperationPdo()); $created[] = [$logical, $db]; return $db; };
    $provider = new ConnectionProvider($settings, false, $make);
    $game = $provider->get('MuOnline'); $account = $provider->get('Me_MuOnline');
    operationCheck($game !== $account && count($created) === 2 && $created[0][0] === 'MuOnline' && $created[1][0] === 'MuOnline', 'Default provider still creates fresh connections with the effective logical alias');
    operationCheck(operationFailure($account)['connection'] === 'MuOnline', 'One-database account alias logs its effective game connection');
    $created = []; $shared = new ConnectionProvider($settings, true, $make);
    operationCheck($shared->get('MuOnline') === $shared->get('Me_MuOnline') && count($created) === 1, 'Explicit shared provider retains its existing cache behavior');
    $config['SQL_USE_2_DB'] = true;
    file_put_contents($temporaryRoot.'/webengine.json', json_encode($config, JSON_THROW_ON_ERROR)); $settings->forget('webengine');
    $created = []; $provider = new ConnectionProvider($settings, false, $make);
    $game = $provider->get('MuOnline'); $account = $provider->get('Me_MuOnline');
    operationCheck(operationFailure($game)['connection'] === 'MuOnline' && operationFailure($account)['connection'] === 'Me_MuOnline'
        && count($created) === 2, 'Split database facades retain independent effective connection labels');
    operationCheck($game->db->attributes === [PDO::ATTR_ERRMODE=>PDO::ERRMODE_SILENT, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC], 'Connection labels do not change PDO attributes');
    operationCheck(operationThrown(static function () use ($provider): void { $provider->get('private-host-secret'); }) instanceof InvalidArgumentException,
        'Unknown logical aliases remain rejected');
    $dead = dB::fromPdo(new OperationPdo()); $dead->dead = true;
    $invalidProvider = new ConnectionProvider($settings, false, static function () use ($dead): dB { return $dead; });
    $error = operationThrown(static function () use ($invalidProvider): void { $invalidProvider->get('Me_MuOnline'); });
    operationCheck($error instanceof RuntimeException && $error->getMessage() === 'Database connection unavailable.', 'Dead factory facade retains the provider failure contract');
    $row = operationFailure($dead);
    operationCheck($row['operation'] === 'connection' && !isset($row['connection']), 'An invalid construction is rejected before logical connection tagging');

    $raw = file_get_contents($logPath);
    foreach (['private-sql-secret', 'private-binding-secret', 'private-driver-secret', 'private-account@example.invalid', 'private-password-secret', 'private-host-secret', 'private-user-secret', 'private-exception-secret', 'private-error-secret', $temporaryRoot] as $secret) {
        operationCheck(strpos($raw, $secret) === false, 'Diagnostics exclude synthetic private data');
    }
    operationCheck(RequestContext::current() === $request, 'Every scoped database and repository call preserves the original RequestContext object');
    $shortRequest = RequestContext::start('api.account', 'read', '0123456789abcdef');
    $database->withOperation('repository.short-id', static function (dB $owner) use ($shortRequest): void {
        operationCheck(operationFailure($owner)['request_id'] === '0123456789abcdef' && RequestContext::current() === $shortRequest,
            'Per-facade scope also preserves the original 16-hex request context');
    });
    RequestContext::clear();
    $database->withOperation('repository.no-request', static function (dB $owner): void {
        operationCheck(!isset(operationFailure($owner)['request_id']) && RequestContext::current() === null, 'Per-facade scopes do not create a global request');
    });
    $unsuppressedWarnings = 0;
    unlink($logPath); mkdir($logPath, 0700);
    set_error_handler(static function (int $severity) use (&$unsuppressedWarnings): bool {
        if ((error_reporting() & $severity) !== 0) ++$unsuppressedWarnings;
        return true;
    });
    try {
        operationCheck($database->withOperation('repository.rejected-sink', static function (dB $owner): bool { return $owner->query('SELECT private-sql-secret'); }) === false,
            'Rejected diagnostic sink preserves legacy false');
        $error = operationThrown(static function () use ($database): void { $database->withOperation('repository.rejected-sink', static function (dB $owner): void { $owner->fetchOneOrFail('SELECT private-sql-secret'); }); });
        operationCheck($error instanceof RuntimeException && $error->getMessage() === $database->error && $unsuppressedWarnings === 0,
            'Rejected sink preserves strict generic error without unsuppressed warnings');
        $error = operationThrown(static function () use ($sqlite): void {
            $sqlite->withOperation('repository.rejected-sink', static function (dB $owner): void {
                $owner->transaction(static function (dB $transaction): void { $transaction->query('INSERT INTO synthetic VALUES (4)'); $transaction->query('INSERT INTO absent_fixture_table VALUES (5)'); });
            });
        });
        operationCheck($error->getMessage() === 'Transaction contains a failed database operation.'
            && $sqlite->fetchOneOrFail('SELECT id FROM synthetic WHERE id=4') === null && $unsuppressedWarnings === 0,
            'Rejected sink preserves rollback of a scoped owning transaction');
    } finally { restore_error_handler(); rmdir($logPath); }
    operationCheck(!isset(operationFailure($database)['repository_operation']) && RequestContext::current() === null, 'Rejected sink cannot leak operation or request context');
    echo 'PASS: '.$checks.' isolated database operation-context checks. No installed configuration, connections or accounts used.'.PHP_EOL;
} finally {
    spl_autoload_unregister($autoloadProbe);
    if (class_exists(RequestContext::class, false)) RequestContext::clear();
    // Only fixed children of this unique, owned root are created by the fixture.
    if (is_file($logPath)) unlink($logPath);
    elseif (is_dir($logPath)) rmdir($logPath);
    if (is_file($temporaryRoot.'/webengine.json')) unlink($temporaryRoot.'/webengine.json');
    rmdir($temporaryRoot);
}
