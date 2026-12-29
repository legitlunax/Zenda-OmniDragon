<?php
declare(strict_types=1);
/** Real wallet execution against owned SQLite data; no installed configuration or network. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root.'/includes/backend/autoload.php';

use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$modes = ['legacy', 'draft', 'missing_email', 'missing_status', 'missing_owner'];
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
};
if (($argv[1] ?? '') === '') {
    foreach ($modes as $mode) {
        $process = proc_open([PHP_BINARY, __FILE__, $mode], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start wallet fixture.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0 || $errors !== '' || !preg_match('/PASS: (\d+) credit wallet checks/', $output, $match)) {
            throw new RuntimeException($mode.': '.$output.$errors);
        }
        $checks += (int)$match[1];
    }
    echo 'PASS: '.$checks.' credit wallet checks across '.count($modes)." isolated modes. No installed SQL, HTTP or activation.\n";
    exit;
}
$mode = (string)$argv[1];
if (!in_array($mode, $modes, true)) throw new RuntimeException('Unknown wallet fixture mode.');

/** Translate SQL Server surface syntax only; identities, balances and rollback use real SQL. */
final class DraftCreditWalletDatabase
{
    public PDO $db;
    public array $queries = [], $writes = [];
    public bool $failLog = false;
    public function __construct() { $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
    private function sql(string $sql): string
    {
        $sql = preg_replace('/\[Fixture(?:Game|Account)\]\.\[dbo\]\./', '', $sql);
        $sql = preg_replace('/^SELECT TOP [12] /', 'SELECT ', $sql);
        return str_replace([' WITH (UPDLOCK,HOLDLOCK)', ' WITH (HOLDLOCK)'], '', $sql);
    }
    public function fetchAllOrFail(string $sql, array $args = []): array
    {
        $this->queries[] = [$sql, $args, $this->db->inTransaction()];
        if (strpos($sql, '@@TRANCOUNT') !== false) return [['transaction_count'=>$this->db->inTransaction()?1:0, 'transaction_state'=>1]];
        if (strpos($sql, 'OBJECT_ID(') !== false) {
            preg_match('/\[([^\]]+)\]$/', $args[0], $match);
            $statement = $this->db->prepare('SELECT 1 AS object_id FROM sqlite_master WHERE type=? AND name=?');
            $statement->execute(['table', $match[1]]);
            return $statement->fetchAll(PDO::FETCH_ASSOC);
        }
        if (strpos($sql, 'sys.columns') !== false) {
            $result = [];
            foreach ($this->db->query('PRAGMA table_info(['.$args[1].'])')->fetchAll(PDO::FETCH_ASSOC) as $column) {
                $result[] = ['name'=>$column['name'], 'type'=>strtolower($column['type']), 'precision'=>10,
                    'scale'=>0, 'computed'=>0, 'identity_col'=>0, 'nullable'=>1, 'default_id'=>0];
            }
            return $result;
        }
        $statement = $this->db->prepare($this->sql($sql));
        $statement->execute($args);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
    public function fetchOneOrFail(string $sql, array $args = []): ?array { return $this->fetchAllOrFail($sql, $args)[0] ?? null; }
    public function executeOrFail(string $sql, array $args = []): void
    {
        if (!$this->db->inTransaction()) throw new LogicException('Wallet write outside transaction.');
        $this->writes[] = [$sql, $args];
        if ($this->failLog && strpos($sql, '[ZendaWeb_CREDITS_LOGS]') !== false) throw new RuntimeException('Synthetic log failure.');
        $statement = $this->db->prepare($this->sql($sql));
        $statement->execute($args);
    }
}

$map = ['_TBL_MI_'=>'ReviewedAccounts', '_CLMN_USERNM_'=>'ReviewedLogin', '_CLMN_PASSWD_'=>'ReviewedPassword',
    '_CLMN_MEMBID_'=>'ReviewedId', '_CLMN_EMAIL_'=>'ReviewedEmail', '_TBL_MS_'=>'ReviewedStatus',
    '_CLMN_MS_MEMBID_'=>'ReviewedStatusAccount', '_CLMN_CONNSTAT_'=>'ReviewedOnline',
    '_TBL_CHR_'=>'ReviewedHeroes', '_CLMN_CHR_NAME_'=>'ReviewedHero', '_CLMN_CHR_ACCID_'=>'ReviewedOwner'];
$groups = ['_TBL_MI_'=>['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_', '_CLMN_EMAIL_']],
    '_TBL_MS_'=>['Me_MuOnline', ['_CLMN_MS_MEMBID_', '_CLMN_CONNSTAT_']],
    '_TBL_CHR_'=>['MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_']]];
$temporary = sys_get_temp_dir().'/omni-credit-wallet-'.bin2hex(random_bytes(8));
mkdir($temporary, 0700);
try {
    $repository = new Repository($temporary);
    $settings = ['SQL_DB_HOST'=>'fixture', 'SQL_DB_PORT'=>1433, 'SQL_DB_NAME'=>'FixtureGame',
        'SQL_DB_2_NAME'=>'FixtureAccount', 'SQL_USE_2_DB'=>true, 'SQL_DB_USER'=>'', 'SQL_DB_PASS'=>'',
        'SQL_PDO_DRIVER'=>3, 'SQL_PASSWORD_ENCRYPTION'=>'none', 'SQL_ENABLE_MD5'=>false, 'server_files'=>'xteam'];
    $physical = $map;
    if ($mode === 'legacy') {
        require $root.'/includes/config/xteam.tables.php';
        foreach ($physical as $key=>$unused) $physical[$key] = constant($key);
    } else {
        $missing = ['missing_email'=>'_CLMN_EMAIL_', 'missing_status'=>'_CLMN_MS_MEMBID_', 'missing_owner'=>'_CLMN_CHR_ACCID_'];
        if (isset($missing[$mode])) unset($map[$missing[$mode]]);
        $catalog = [];
        foreach ($groups as $table=>$group) {
            $columns = [];
            foreach ($group[1] as $key) if (isset($map[$key])) $columns[$key] = ['label'=>$key];
            $catalog[$table] = ['label'=>$table, 'connection'=>$group[0], 'table'=>['key'=>$table], 'columns'=>$columns];
        }
        $capabilities = ['case_sensitive_password'=>false];
        $contract = ['version'=>1, 'target'=>AutoDraftRuntime::target($settings), 'mappings'=>$map, 'catalog'=>$catalog,
            'adapter'=>['name'=>'Reviewed standalone wallet', 'commerce_family'=>'unconfigured', 'capabilities'=>$capabilities],
            'content'=>[], 'capabilities'=>$capabilities, 'limits'=>['character_slots'=>1], 'gens_rank_mode'=>'ordinal'];
        $repository->save('webengine', array_replace($settings, ['game_autodraft'=>['active'=>$contract]]));
        (new AutoDraftRuntime($repository))->load();
        // An ambient constant is not evidence that the active contract reviewed it.
        $ambient = ['missing_email'=>['_CLMN_EMAIL_', 'mail_addr'],
            'missing_status'=>['_CLMN_MS_MEMBID_', 'memb___id'],
            'missing_owner'=>['_CLMN_CHR_ACCID_', 'AccountID']];
        if (isset($ambient[$mode])) define($ambient[$mode][0], $ambient[$mode][1]);
    }
    $n = $physical;
    $database = new DraftCreditWalletDatabase(); $pdo = $database->db;
    $pdo->exec('CREATE TABLE ['.$n['_TBL_MI_'].'] (['.$n['_CLMN_USERNM_'].'] TEXT, ['.$n['_CLMN_MEMBID_'].'] INT, ['.$n['_CLMN_EMAIL_'].'] TEXT)');
    $pdo->exec('CREATE TABLE ['.$n['_TBL_MS_'].'] (['.$n['_CLMN_MS_MEMBID_'].'] TEXT, ['.$n['_CLMN_CONNSTAT_'].'] INT)');
    $pdo->exec('CREATE TABLE ['.$n['_TBL_CHR_'].'] (['.$n['_CLMN_CHR_NAME_'].'] TEXT, ['.$n['_CLMN_CHR_ACCID_'].'] TEXT)');
    $pdo->exec("INSERT INTO [".$n['_TBL_MI_']."] VALUES ('Player',7,'player@example.test')");
    $pdo->exec("INSERT INTO [".$n['_TBL_MS_']."] VALUES ('Player',0)");
    $pdo->exec("INSERT INTO [".$n['_TBL_CHR_']."] VALUES ('Hero','Player')");
    // Plausible legacy columns must not rescue a mapping the draft never reviewed.
    foreach (['missing_email'=>['_TBL_MI_', 'mail_addr', 'player@example.test'],
        'missing_status'=>['_TBL_MS_', 'memb___id', 'Player'],
        'missing_owner'=>['_TBL_CHR_', 'AccountID', 'Player']] as $missingMode=>$decoy) {
        if ($mode !== $missingMode) continue;
        $pdo->exec('ALTER TABLE ['.$n[$decoy[0]].'] ADD COLUMN ['.$decoy[1].'] TEXT');
        $pdo->prepare('UPDATE ['.$n[$decoy[0]].'] SET ['.$decoy[1].']=?')->execute([$decoy[2]]);
    }
    $pdo->exec('CREATE TABLE CustomStoreOffline (Name TEXT)');
    $pdo->exec('CREATE TABLE Wallet (Owner TEXT, Balance INT)');
    $pdo->exec("INSERT INTO Wallet VALUES ('Player',100),('7',100),('player@example.test',100),('Hero',100)");
    $pdo->exec('CREATE TABLE ZendaWeb_CREDITS_CONFIG (config_id INT, config_title TEXT, config_database TEXT, config_table TEXT, config_credits_col TEXT, config_user_col TEXT, config_user_col_id TEXT, config_checkonline INT)');
    $pdo->exec('CREATE TABLE ZendaWeb_CREDITS_LOGS (log_config TEXT,log_identifier TEXT,log_credits INT,log_transaction TEXT,log_date INT,log_inadmincp INT,log_module TEXT,log_ip TEXT)');
    foreach (['username', 'userid', 'email', 'character'] as $index=>$type) {
        $pdo->prepare('INSERT INTO ZendaWeb_CREDITS_CONFIG VALUES (?,?,?,?,?,?,?,?)')->execute([$index+1, 'Tokens', 'MuOnline', 'Wallet', 'Balance', 'Owner', $type, 1]);
    }
    $wallet = new CreditCurrencies($database, $settings);
    $reject = static function (callable $operation, string $mapping) use ($check, $database, $pdo): void {
        $before = $pdo->query('SELECT * FROM Wallet')->fetchAll(PDO::FETCH_ASSOC);
        $database->writes = [];
        try { $operation(); } catch (DomainException $error) {
            $check(strpos($error->getMessage(), $mapping) !== false, 'Missing reviewed identifier is explicitly reported.');
            $check($database->writes === [] && $pdo->query('SELECT * FROM Wallet')->fetchAll(PDO::FETCH_ASSOC) === $before, 'Missing identifiers never reach a balance or log write.');
            $check(!$pdo->inTransaction(), 'Owned failed transaction rolls back.');
            return;
        }
        $check(false, 'Unreviewed mapping must be refused: '.$mapping);
    };
    if ($mode === 'missing_email') {
        $reject(static function () use ($wallet): void { $wallet->adjust(1, 'Player', 5); }, '_CLMN_EMAIL_');
        $check($wallet->usernameForId(7) === 'Player', 'An unrelated numeric account lookup still works without email.');
    } elseif ($mode === 'missing_status') {
        $reject(static function () use ($wallet): void { $wallet->adjust(1, 'Player', 5); }, '_CLMN_MS_MEMBID_');
        $check($wallet->balance(1, 'Player') === 100, 'Read-only balances do not require an offline proof.');
    } elseif ($mode === 'missing_owner') {
        $reject(static function () use ($wallet): void { $wallet->adjust(1, 'Player', 5); }, '_CLMN_CHR_ACCID_');
        $reject(static function () use ($wallet): void { $wallet->balance(4, 'Player', 'Hero'); }, '_CLMN_CHR_ACCID_');
        $check($wallet->balance(1, 'Player') === 100, 'Account balance reads are independent of character ownership.');
    } else {
        foreach (['Player', 7, 'player@example.test', 'Hero'] as $index=>$owner) {
            $check($wallet->adjustIdentifier($index+1, $owner, 5) === 105, 'Each owner type resolves and changes its own wallet.');
        }
        $check((int)$pdo->query('SELECT COUNT(*) FROM ZendaWeb_CREDITS_LOGS')->fetchColumn() === 4, 'Every adjustment records its transaction log.');
        $sql = implode("\n", array_column($database->queries, 0));
        $check(strpos($sql, '[FixtureAccount].[dbo].['.$n['_TBL_MS_'].'] WITH (UPDLOCK,HOLDLOCK) WHERE ['.$n['_CLMN_MS_MEMBID_'].']=?') !== false, 'Offline proof uses the reviewed account key and locked account database.');
        $check(strpos($sql, 'c.['.$n['_CLMN_CHR_ACCID_'].']=?') !== false, 'Offline store proof joins the reviewed character owner.');
        foreach ($database->queries as $query) if (strpos($query[0], ' AS online ') !== false || strpos($query[0], 'o.[Name]') !== false) $check($query[2], 'Offline proofs execute inside the owning transaction.');
        $database->failLog = true;
        try { $wallet->adjust(1, 'Player', 5); $check(false, 'Log failure must reject adjustment.'); }
        catch (RuntimeException $error) { $check($error->getMessage() === 'Synthetic log failure.', 'Expected log failure is propagated.'); }
        $check($wallet->balance(1, 'Player') === 105 && !$pdo->inTransaction(), 'Log failure rolls back the balance.');
        $database->failLog = false;
        $pdo->beginTransaction();
        $check($wallet->adjust(1, 'Player', 5) === 110 && $pdo->inTransaction(), 'Caller-owned transaction remains open.');
        $pdo->rollBack();
        $check($wallet->balance(1, 'Player') === 105, 'Caller can roll back the wallet and log together.');
        $pdo->exec('UPDATE ['.$n['_TBL_MS_'].'] SET ['.$n['_CLMN_CONNSTAT_'].']=1');
        $database->writes = [];
        try { $wallet->adjust(1, 'Player', 5); $check(false, 'Online player must be refused.'); }
        catch (DomainException $error) { $check(strpos($error->getMessage(), 'Disconnect') !== false && $database->writes === [], 'Online proof prevents every write.'); }
    }
    echo 'PASS: '.$checks." credit wallet checks.\n";
} finally {
    foreach (glob($temporary.'/*') ?: [] as $file) if (is_file($file)) unlink($file);
    rmdir($temporary);
}
