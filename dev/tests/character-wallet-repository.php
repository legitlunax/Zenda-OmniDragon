<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if ($argc !== 1) { fwrite(STDERR, "This synthetic fixture accepts no options.\n"); exit(2); }
$root = dirname(__DIR__, 2);
require $root.'/includes/backend/autoload.php';
require $root.'/includes/classes/class.characterpanel.php';

use WebEngine\Backend\Character\LegacyWalletRepository;
use WebEngine\Backend\Character\WalletRepository;

$previousReporting = error_reporting(E_ALL);
$checks = 0;
function characterWalletCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}

/** Memory PDO boundary records native call/cursor ordering without a driver or connection. */
final class CharacterWalletPdo
{
    public array $trace = [];
    public $configurationRows, $balanceRows;
    public bool $active = true;
    public int $inspections = 0, $begins = 0, $commits = 0, $rollbacks = 0, $sequence = 0;
    public string $failureStage = '', $failureKind = 'false';
    public array $error = ['HY000', 1, 'Synthetic driver detail'];
    public ?Throwable $failure = null;
    public function __construct($configurationRows, $balanceRows)
    {
        $this->configurationRows = $configurationRows;
        $this->balanceRows = $balanceRows;
    }
    public function fail(string $stage): bool
    {
        if ($this->failureStage !== $stage) return false;
        if ($this->failureKind === 'throw') throw $this->failure;
        return true;
    }
    public function prepare($sql)
    {
        $sequence = ++$this->sequence;
        $this->trace[] = ['prepare', $sequence, $sql];
        if ($this->fail('prepare'.$sequence)) return false;
        return new CharacterWalletStatement($this, $sequence, $sql);
    }
    public function errorInfo(): array { $this->trace[] = ['pdo-error']; return $this->error; }
    public function inTransaction(): bool { ++$this->inspections; return $this->active; }
    public function beginTransaction() { ++$this->begins; throw new LogicException('Repository took transaction ownership.'); }
    public function commit() { ++$this->commits; throw new LogicException('Repository committed the owning transaction.'); }
    public function rollBack() { ++$this->rollbacks; throw new LogicException('Repository rolled back the owning transaction.'); }
}
final class CharacterWalletStatement
{
    private CharacterWalletPdo $pdo;
    private int $sequence;
    private string $sql;
    public function __construct(CharacterWalletPdo $pdo, int $sequence, string $sql)
    {
        $this->pdo = $pdo; $this->sequence = $sequence; $this->sql = $sql;
    }
    public function execute($arguments)
    {
        $this->pdo->trace[] = ['execute', $this->sequence, $arguments];
        if ($this->pdo->fail('execute'.$this->sequence)) return false;
        if (strpos($this->sql, 'UPDATE ') === 0) {
            foreach ($this->pdo->balanceRows as &$row) $row['balance'] = $arguments[0];
            unset($row);
        }
        return true;
    }
    public function fetchAll($mode)
    {
        $this->pdo->trace[] = ['fetch', $this->sequence, $mode];
        if ($this->pdo->fail('fetch'.$this->sequence)) return false;
        return strpos($this->sql, 'ZendaWeb_CREDITS_CONFIG') !== false ? $this->pdo->configurationRows : $this->pdo->balanceRows;
    }
    public function closeCursor()
    {
        $this->pdo->trace[] = ['close', $this->sequence];
        return !$this->pdo->fail('close'.$this->sequence);
    }
    public function errorInfo(): array { $this->pdo->trace[] = ['statement-error', $this->sequence]; return $this->pdo->error; }
}

function characterWalletRun(callable $operation): array
{
    $warnings = [];
    set_error_handler(static function($severity, $message) use (&$warnings) {
        if ((error_reporting() & $severity) !== 0) $warnings[] = [$severity, $message];
        return true;
    });
    ob_start();
    try {
        try { $value = $operation(); $error = null; }
        catch (Throwable $caught) { $value = null; $error = $caught; }
        $output = ob_get_clean();
    } finally { restore_error_handler(); }
    return ['value'=>$value, 'error'=>$error, 'warnings'=>$warnings, 'output'=>$output];
}

$legacyMethod = new ReflectionMethod(CharacterPanel::class, 'credits');
$legacyMethod->setAccessible(true);
$baseConfiguration = [
    'config_id'=>7, 'config_database'=>'MuOnline', 'config_table'=>'FixtureWallet',
    'config_credits_col'=>'Credits', 'config_user_col'=>'Owner', 'config_user_col_id'=>'username',
    'config_checkonline'=>1, 'config_display'=>0,
];
$defaultArguments = [7, 5, 'Player', '007', 'OldHero'];
$baseScenario = ['configuration'=>[$baseConfiguration], 'balances'=>[['balance'=>10]], 'web'=>['SQL_USE_2_DB'=>false], 'arguments'=>$defaultArguments];

function characterWalletCompare(string $label, array $scenario): array
{
    global $legacyMethod;
    $legacyPdo = new CharacterWalletPdo($scenario['configuration'], $scenario['balances']);
    $stagedPdo = new CharacterWalletPdo($scenario['configuration'], $scenario['balances']);
    foreach ([$legacyPdo, $stagedPdo] as $pdo) {
        $pdo->failureStage = $scenario['failure_stage'] ?? '';
        $pdo->failureKind = $scenario['failure_kind'] ?? 'false';
        $pdo->failure = $scenario['failure'] ?? null;
        $pdo->error = $scenario['error'] ?? $pdo->error;
    }
    // All constructor inputs are explicit; these real legacy methods never load configuration.
    $legacy = new CharacterPanel((object)['db'=>$legacyPdo], [], [], $scenario['web']);
    $staged = new LegacyWalletRepository($stagedPdo, $scenario['web']);
    $arguments = $scenario['arguments'];
    $old = characterWalletRun(static fn() => $legacyMethod->invokeArgs($legacy, $arguments));
    $new = characterWalletRun(static fn() => $staged->adjust(...$arguments));
    $oldError = $old['error'] === null ? null : [get_class($old['error']), $old['error']->getMessage()];
    $newError = $new['error'] === null ? null : [get_class($new['error']), $new['error']->getMessage()];
    characterWalletCheck($old['value'] === $new['value'] && $oldError === $newError, $label.' matches legacy return/error class/text');
    characterWalletCheck($legacyPdo->trace === $stagedPdo->trace && $legacyPdo->balanceRows === $stagedPdo->balanceRows,
        $label.' matches exact SQL/bindings/native call/cursor order and resulting rows');
    characterWalletCheck($old['warnings'] === $new['warnings'] && $old['output'] === $new['output'], $label.' matches native warnings and output');
    characterWalletCheck($stagedPdo->active && $stagedPdo->begins === 0 && $stagedPdo->commits === 0 && $stagedPdo->rollbacks === 0,
        $label.' preserves the caller-owned transaction without lifecycle calls');
    if (($scenario['failure_kind'] ?? '') === 'throw') {
        characterWalletCheck($old['error'] === $scenario['failure'] && $new['error'] === $scenario['failure'], $label.' preserves original Throwable identity');
    }
    if (isset($scenario['expected_error'])) characterWalletCheck($newError === $scenario['expected_error'], $label.' retains the characterized error');
    if (array_key_exists('expected_balance', $scenario)) {
        characterWalletCheck($new['error'] === null && $stagedPdo->balanceRows[0]['balance'] === $scenario['expected_balance'], $label.' retains the characterized balance');
    }
    return [$stagedPdo, $new];
}

$emptyPdo = new CharacterWalletPdo([], []);
$emptyRepository = new LegacyWalletRepository($emptyPdo, ['SQL_USE_2_DB'=>true, 'SQL_DB_2_NAME'=>'invalid database']);
characterWalletCheck($emptyRepository instanceof WalletRepository && $emptyPdo->trace === [] && $emptyPdo->inspections === 0,
    'Construction stores the explicit operation owner/settings without connection, configuration or SQL work');
foreach ([0, '0', 0.0, null, false, '', []] as $amount) {
    $emptyPdo->active = false;
    $result = $emptyRepository->adjust(null, $amount, null, null, null);
    characterWalletCheck($result === null && $emptyPdo->trace === [] && $emptyPdo->inspections === 0,
        'Zero-like amount remains a no-I/O operation even without a transaction or valid mapping');
}
$guard = characterWalletRun(static fn() => $emptyRepository->adjust(7, 1, 'Player', 7, 'Hero'));
characterWalletCheck($guard['error'] instanceof LogicException && $guard['error']->getMessage() === 'Character wallet adjustment requires the caller transaction.',
    'New staged API explicitly rejects a nonzero change without the caller transaction');
characterWalletCheck($emptyPdo->trace === [] && $emptyPdo->inspections === 1 && $emptyPdo->begins === 0 && $emptyPdo->commits === 0 && $emptyPdo->rollbacks === 0,
    'Inactive guard neither performs SQL nor takes transaction ownership');

foreach ([false, true] as $split) {
    foreach (['username'=>'Player', 'userid'=>'007', 'character'=>'OldHero'] as $kind=>$owner) {
        $config = array_replace($baseConfiguration, ['config_user_col_id'=>$kind, 'config_database'=>$kind === 'userid' ? 'Me_MuOnline' : 'MuOnline']);
        $scenario = array_replace($baseScenario, ['configuration'=>[$config], 'web'=>['SQL_USE_2_DB'=>$split, 'SQL_DB_2_NAME'=>'FixtureAuth'], 'expected_balance'=>15]);
        [$pdo] = characterWalletCompare(($split ? 'split' : 'same').' '.$kind.' owner', $scenario);
        $prefix = $split ? '[FixtureAuth].dbo.' : 'dbo.';
        $walletPrefix = $config['config_database'] === 'MuOnline' ? 'dbo.' : $prefix;
        characterWalletCheck($pdo->trace[0][2] === 'SELECT * FROM '.$prefix.'[ZendaWeb_CREDITS_CONFIG] WHERE config_id=?'
            && $pdo->trace[4][2] === 'SELECT [Credits] AS balance FROM '.$walletPrefix.'[FixtureWallet] WITH (UPDLOCK,HOLDLOCK) WHERE [Owner]=?'
            && $pdo->trace[5][2] === [$owner], 'Owner selection and database qualification retain native SQL contract');
        characterWalletCheck($pdo->trace[8][2] === 'UPDATE '.$walletPrefix.'[FixtureWallet] SET [Credits]=? WHERE [Owner]=?' && $pdo->trace[9][2] === [15, $owner],
            'Adjustment remains an absolute update without ledger, metadata or confirmation SQL');
    }
}

$scenarios = [
    'unknown database uses account prefix'=>['configuration'=>[array_replace($baseConfiguration, ['config_database'=>'Other'])], 'web'=>['SQL_USE_2_DB'=>true, 'SQL_DB_2_NAME'=>'FixtureAuth'], 'expected_balance'=>15],
    'debit first'=>['arguments'=>[7, -5, 'Player', '007', 'OldHero'], 'expected_balance'=>5],
    'zero lower bound'=>['arguments'=>[7, -10, 'Player', '007', 'OldHero'], 'expected_balance'=>0],
    'exact upper bound'=>['balances'=>[['balance'=>1999999995]], 'expected_balance'=>2000000000],
    'existing over-limit balance can be reduced'=>['balances'=>[['balance'=>2000000005]], 'arguments'=>[7, -5, 'Player', '007', 'OldHero'], 'expected_balance'=>2000000000],
    'negative current balance can be raised'=>['balances'=>[['balance'=>-5]], 'expected_balance'=>0],
    'null current casts to zero'=>['balances'=>[['balance'=>null]], 'expected_balance'=>5],
    'decimal current truncates'=>['balances'=>[['balance'=>'12.8']], 'expected_balance'=>17],
    'nonnumeric current casts to zero'=>['balances'=>[['balance'=>'synthetic']], 'expected_balance'=>5],
    'array current retains integer cast'=>['balances'=>[['balance'=>['synthetic']]], 'expected_balance'=>6],
    'numeric amount string retains arithmetic'=>['arguments'=>['007', '2', 'Player', '007', 'OldHero'], 'expected_balance'=>12],
    'decimal amount retains arithmetic'=>['arguments'=>[7, '1.5', 'Player', '007', 'OldHero'], 'expected_balance'=>11.5],
    'duplicate balance uses first row'=>['balances'=>[['balance'=>10], ['balance'=>900]], 'expected_balance'=>15],
    'duplicate config uses first row'=>['configuration'=>[$baseConfiguration, array_replace($baseConfiguration, ['config_table'=>'OtherWallet'])], 'expected_balance'=>15],
    'missing balance key retains warning/cast'=>['balances'=>[['other'=>1]], 'expected_balance'=>5],
    'missing configuration'=>['configuration'=>[], 'expected_error'=>[DomainException::class, 'The credit cost/reward configuration is missing. Contact an administrator.']],
    'false configuration fetch'=>['configuration'=>false, 'expected_error'=>[DomainException::class, 'The credit cost/reward configuration is missing. Contact an administrator.']],
    'empty configuration row'=>['configuration'=>[[]], 'expected_error'=>[DomainException::class, 'The credit cost/reward configuration is missing. Contact an administrator.']],
    'missing reward balance'=>['balances'=>[], 'expected_error'=>[DomainException::class, 'Credit balance record is missing. Contact an administrator.']],
    'false balance fetch'=>['balances'=>false, 'expected_error'=>[DomainException::class, 'Credit balance record is missing. Contact an administrator.']],
    'empty balance row'=>['balances'=>[[]], 'expected_error'=>[DomainException::class, 'Credit balance record is missing. Contact an administrator.']],
    'email remains unsupported'=>['configuration'=>[array_replace($baseConfiguration, ['config_user_col_id'=>'email'])], 'expected_error'=>[DomainException::class, 'Unsupported credit identifier.']],
    'null identifier remains unsupported'=>['configuration'=>[array_replace($baseConfiguration, ['config_user_col_id'=>'userid'])], 'arguments'=>[7, 5, 'Player', null, 'OldHero'], 'expected_error'=>[DomainException::class, 'Unsupported credit identifier.']],
    'negative next fails'=>['arguments'=>[7, -11, 'Player', '007', 'OldHero'], 'expected_error'=>[DomainException::class, 'Insufficient credits or credit balance limit reached.']],
    'over-limit next fails'=>['balances'=>[['balance'=>1999999996]], 'expected_error'=>[DomainException::class, 'Insufficient credits or credit balance limit reached.']],
    'invalid split database'=>['web'=>['SQL_USE_2_DB'=>true, 'SQL_DB_2_NAME'=>'Invalid-Name'], 'expected_error'=>[RuntimeException::class, 'Invalid database identifier.']],
];
foreach (['config_table'=>'dbo.FixtureWallet', 'config_credits_col'=>'[Credits]', 'config_user_col'=>'Invalid-Owner'] as $field=>$bad) {
    $scenarios['invalid '.$field] = ['configuration'=>[array_replace($baseConfiguration, [$field=>$bad])], 'expected_error'=>[RuntimeException::class, 'Invalid database identifier.']];
}
foreach ($scenarios as $label=>$changes) characterWalletCompare($label, array_replace($baseScenario, $changes));

foreach ([1, 2, 3] as $sequence) {
    foreach (['prepare'=>'Database prepare failed', 'execute'=>'Database operation failed'] as $stage=>$message) {
        foreach ([['HY000', 1, 'Synthetic driver detail'], ['HY000']] as $error) {
            characterWalletCompare($stage.$sequence.' false result', array_replace($baseScenario, [
                'failure_stage'=>$stage.$sequence, 'error'=>$error,
                'expected_error'=>[RuntimeException::class, $message.(isset($error[2]) ? ': '.$error[2] : '.')],
            ]));
        }
    }
}
foreach (['prepare1', 'execute1', 'fetch1', 'close1', 'prepare2', 'execute2', 'fetch2', 'close2', 'prepare3', 'execute3', 'close3'] as $stage) {
    foreach ([new RuntimeException('Synthetic native exception.'), new Error('Synthetic native engine error.')] as $failure) {
        characterWalletCompare($stage.' thrown '.get_class($failure), array_replace($baseScenario, [
            'failure_stage'=>$stage, 'failure_kind'=>'throw', 'failure'=>$failure,
        ]));
    }
}
foreach ([1, 2] as $sequence) characterWalletCompare('fetch'.$sequence.' false native result', array_replace($baseScenario, ['failure_stage'=>'fetch'.$sequence]));
foreach ([1, 2, 3] as $sequence) characterWalletCompare('close'.$sequence.' false native result', array_replace($baseScenario, ['failure_stage'=>'close'.$sequence, 'expected_balance'=>15]));

// The caller can apply cost then reward without either repository call ending its transaction.
$pdo = new CharacterWalletPdo([$baseConfiguration], [['balance'=>20]]);
$repository = new LegacyWalletRepository($pdo, ['SQL_USE_2_DB'=>false]);
$repository->adjust(7, -5, 'Player', 7, 'OldHero');
$repository->adjust(7, 8, 'Player', 7, 'OldHero');
characterWalletCheck($pdo->balanceRows === [['balance'=>23]] && $pdo->active && $pdo->inspections === 2 && $pdo->begins === 0 && $pdo->commits === 0 && $pdo->rollbacks === 0,
    'Cost then reward use the exact owner without creating an independent transaction');

error_reporting($previousReporting);
echo "PASS: $checks staged character wallet repository contracts. Legacy routes unchanged; synthetic PDO only, no SQL/configuration/HTTP.\n";
