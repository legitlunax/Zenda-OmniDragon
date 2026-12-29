<?php
declare(strict_types=1);
/**
 * The admin currency adjustment: the identifiers of the authority in force.
 *
 * An adjustment resolves the account a currency belongs to, proves that the
 * account is offline, reads the balance and writes the new balance and the
 * transaction log. The account can be identified by its user name, its
 * numeric id, its address or a character, and the offline proof joins the
 * status table on the account. An activated draft owns those identifiers and
 * refuses one it did not review, so a balance is never moved through a
 * column the authority never reviewed and an account is never proven
 * offline on a guessed key.
 *
 * The identifiers are needed exactly where they are used, so a draft that
 * does not review one refuses only the operation that would have needed it.
 * A legacy installation keeps its profile identifiers.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Admin\PlayerCurrencyAdjustment;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

$modes = ['legacy', 'draft', 'incomplete_email', 'incomplete_status', 'incomplete_character'];
if ((string)($argv[1] ?? '') === '') {
    $failed = [];
    foreach ($modes as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated currency adjustment mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft currency adjustment checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . ' draft currency adjustment checks across ' . count($modes) . " isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, $modes, true)) throw new RuntimeException('Unknown currency adjustment mode.');

/** The account and character names of the authority in force. */
final class CurrencyNames
{
    public array $names;
    public function __construct(array $names) { $this->names = $names; }
    public function __get(string $key) { return $this->names[$key]; }
}

/** In-memory SQL Server model with column metadata; never opens a database. */
final class CurrencyPdoFixture
{
    public array $data = [], $schema = [], $queries = [], $writes = [];
    public bool $active = false, $offlineAttack = false, $offlineStore = false;
    public int $begins = 0, $commits = 0, $rollbacks = 0;
    private array $snapshot = [];

    public function __construct(CurrencyNames $names)
    {
        $n = $names->names;
        $this->data = [
            $n['account_table'] => [[$n['username'] => 'Under_scr', $n['userid'] => 7, $n['email'] => 'player@example.test']],
            $n['status_table'] => [[$n['status_account'] => 'Under_scr', $n['online'] => 0]],
            $n['character_table'] => [[$n['character_name'] => 'H_', $n['character_owner'] => 'Under_scr']],
            'Currency' => [['UserKey' => 'Under_scr', 'Balance' => '100'], ['UserKey' => '7', 'Balance' => '100'],
                ['UserKey' => 'player@example.test', 'Balance' => '100'], ['UserKey' => 'H_', 'Balance' => '100']],
            'ZendaWeb_CREDITS_LOGS' => [], 'ZendaWeb_CREDITS_CONFIG' => [],
        ];
        foreach (['username', 'userid', 'email', 'character'] as $index => $type) $this->data['ZendaWeb_CREDITS_CONFIG'][] =
            ['config_id' => $index + 1, 'config_title' => 'Points', 'config_database' => 'MuOnline', 'config_table' => 'Currency',
                'config_credits_col' => 'Balance', 'config_user_col' => 'UserKey', 'config_user_col_id' => $type, 'config_checkonline' => 1];
        foreach ($this->data as $table => $rows) if ($rows) foreach ($rows[0] as $column => $value) $this->column($table, $column, is_int($value) ? 'int' : 'varchar');
        $this->column('Currency', 'Balance', 'int');
        foreach (['CustomAttackOffline', 'CustomStoreOffline'] as $table) $this->column($table, 'Name', 'varchar');
        foreach (['log_config', 'log_identifier', 'log_transaction', 'log_date', 'log_module', 'log_ip'] as $column) $this->column('ZendaWeb_CREDITS_LOGS', $column, 'varchar');
        $this->column('ZendaWeb_CREDITS_LOGS', 'log_credits', 'int');
        $this->column('ZendaWeb_CREDITS_LOGS', 'log_inadmincp', 'tinyint');
    }
    public function column($table, $column, $type, $precision = 10, $scale = 0)
    { $this->schema[$table][$column] = ['COLUMN_NAME' => $column, 'DATA_TYPE' => $type, 'NUMERIC_PRECISION' => $precision, 'NUMERIC_SCALE' => $scale, 'MAX_LENGTH' => 50, 'IS_COMPUTED' => 0, 'IS_IDENTITY' => 0]; }
    public function prepare($sql) { return new CurrencyStatementFixture($this, $sql); }
    public function inTransaction() { return $this->active; }
    public function beginTransaction() { ++$this->begins; $this->active = true; $this->snapshot = $this->data; return true; }
    public function commit() { ++$this->commits; $this->active = false; return true; }
    public function rollBack() { ++$this->rollbacks; $this->data = $this->snapshot; $this->active = false; return true; }
    public function execute(string $sql, array $args): array
    {
        $this->queries[] = [$sql, $args, $this->active];
        if (strpos($sql, 'sys.columns') !== false) return array_values($this->schema[$args[1]] ?? []);
        if (strpos($sql, 'SELECT TOP 1 o.[Name]') === 0) return (strpos($sql, 'CustomAttackOffline') !== false ? $this->offlineAttack : $this->offlineStore) ? [['Name' => 'H_']] : [];
        if (!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?dbo\.\[([^\]]+)\]/', $sql, $match)) throw new RuntimeException('Unhandled fixture SQL: ' . $sql);
        $table = $match[1]; $rows = $this->data[$table] ?? [];
        if (strpos($sql, 'SELECT ') === 0) {
            if (preg_match('/WHERE \[([^\]]+)\]=\?/', $sql, $where)) $rows = array_values(array_filter($rows, fn($row) => (string)($row[$where[1]] ?? '') === (string)$args[0]));
            if (preg_match('/SELECT \[([^\]]+)\] AS (account|balance|online) FROM/', $sql, $projection)) return array_map(fn($row) => [$projection[2] => $row[$projection[1]] ?? null], $rows);
            return $rows;
        }
        if (!$this->active) throw new RuntimeException('Write outside transaction.');
        if (strpos($sql, 'UPDATE ') === 0) {
            preg_match('/SET \[([^\]]+)\]=\? WHERE \[([^\]]+)\]=\?/', $sql, $update);
            foreach ($this->data[$table] as &$row) if ((string)($row[$update[2]] ?? '') === (string)$args[1]) $row[$update[1]] = $args[0];
            unset($row);
        } elseif (strpos($sql, 'INSERT ') === 0) {
            preg_match('/\(([^)]+)\) VALUES/', $sql, $insert); $row = [];
            foreach (explode(',', $insert[1]) as $index => $column) $row[trim($column, '[] ')] = $args[$index];
            $this->data[$table][] = $row;
        } else throw new RuntimeException('Unhandled fixture write.');
        $this->writes[] = [$sql, $args];
        return [];
    }
}
final class CurrencyStatementFixture
{
    private CurrencyPdoFixture $pdo; private string $sql; private array $rows = [];
    public function __construct($pdo, $sql) { $this->pdo = $pdo; $this->sql = $sql; }
    public function execute($args) { $this->rows = $this->pdo->execute($this->sql, $args); return true; }
    public function fetchAll($mode) { return $this->rows; }
    public function closeCursor() {}
}

$draftMap = ['_TBL_MI_' => 'Draft_Accounts', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
    '_CLMN_MEMBID_' => 'DraftId', '_CLMN_EMAIL_' => 'DraftEmail', '_TBL_MS_' => 'Draft_Status',
    '_CLMN_CONNSTAT_' => 'DraftConnected', '_CLMN_MS_MEMBID_' => 'DraftStatusAccount', '_TBL_CHR_' => 'Draft_Heroes',
    '_CLMN_CHR_NAME_' => 'DraftHero', '_CLMN_CHR_ACCID_' => 'DraftOwner'];
$draftGroups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_', '_CLMN_EMAIL_']],
    '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_', '_CLMN_MS_MEMBID_']],
    '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_']]];

$directory_path = sys_get_temp_dir() . '/omni-player-currency-' . bin2hex(random_bytes(8));
mkdir($directory_path, 0700);
try {
    $repository = new Repository($directory_path);
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_ENABLE_MD5' => false, 'SQL_SHA256_SALT' => '',
        'server_files' => 'xteam', 'error_reporting' => false,
        'username_max_len' => 10, 'password_max_len' => 10];

    if ($mode === 'legacy') {
        // The legacy profile owns the identifiers of a deployment that has
        // no draft, so the adjustment reads and writes the profile columns.
        require $root . '/includes/config/xteam.tables.php';
        $repository->save('webengine', $settings);
        $names = new CurrencyNames(['account_table' => 'MEMB_INFO', 'username' => 'memb___id', 'userid' => 'memb_guid',
            'email' => 'mail_addr', 'status_table' => 'MEMB_STAT', 'status_account' => 'memb___id', 'online' => 'ConnectStat',
            'character_table' => 'Character', 'character_name' => 'Name', 'character_owner' => 'AccountID']);
    } else {
        $map = $draftMap;
        // The incomplete modes leave out one reviewed mapping each, so the
        // refusals can be observed.
        if ($mode === 'incomplete_email') unset($map['_CLMN_EMAIL_']);
        if ($mode === 'incomplete_status') unset($map['_CLMN_MS_MEMBID_']);
        if ($mode === 'incomplete_character') unset($map['_CLMN_CHR_ACCID_']);

        $catalog = [];
        foreach ($draftGroups as $table => $group) {
            if (!isset($map[$table])) continue;
            $groupColumns = [];
            foreach ($group[1] as $key) if (isset($map[$key])) $groupColumns[$key] = ['label' => $key];
            $catalog[$table] = ['label' => $table, 'connection' => $group[0], 'table' => ['key' => $table], 'columns' => $groupColumns];
        }
        $capabilities = ['resets' => true, 'case_sensitive_password' => false];
        $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $map, 'catalog' => $catalog,
            'adapter' => ['name' => 'Reviewed standalone contract', 'commerce_family' => 'unconfigured', 'capabilities' => $capabilities],
            'content' => [], 'capabilities' => $capabilities, 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        (new AutoDraftRuntime($repository))->load();
        $names = new CurrencyNames(['account_table' => 'Draft_Accounts', 'username' => 'DraftLogin', 'userid' => 'DraftId',
            'email' => 'DraftEmail', 'status_table' => 'Draft_Status', 'status_account' => 'DraftStatusAccount', 'online' => 'DraftConnected',
            'character_table' => 'Draft_Heroes', 'character_name' => 'DraftHero', 'character_owner' => 'DraftOwner']);
    }

    /** The outcome of one adjustment: the rows it changed, or the refusal. */
    $adjust = static function (CurrencyPdoFixture $pdo, int $config, string $identifier) use ($names): array {
        $before = $pdo->data;
        try { (new PlayerCurrencyAdjustment($pdo, []))->adjust($config, $identifier, 25, 'add', 'Staff'); }
        catch (\Throwable $failure) { return ['error' => $failure->getMessage(), 'unchanged' => $pdo->data === $before]; }
        return ['error' => '', 'unchanged' => false];
    };

    if ($mode === 'incomplete_email') {
        // The address identifies the account, so the adjustment that uses it
        // refuses. The adjustment identified by the user name does not need
        // the address and still works.
        $pdo = new CurrencyPdoFixture($names);
        $outcome = $adjust($pdo, 3, 'player@example.test');
        $check($outcome['error'] !== '' && strpos($outcome['error'], 'does not review the mapping: _CLMN_EMAIL_') !== false,
            'The refusal names the address the draft did not review: '.$outcome['error']);
        $check($outcome['unchanged'], 'The refused adjustment left the balance and the log unchanged.');
        $check($pdo->rollbacks === 1 && !$pdo->active, 'The refused adjustment rolled its transaction back.');
        $check($pdo->writes === [], 'The refused adjustment wrote nothing: '.json_encode($pdo->writes));

        $pdo = new CurrencyPdoFixture($names);
        $outcome = $adjust($pdo, 1, 'Under_scr');
        $check($outcome['error'] === '', 'The adjustment identified by the user name raises no error: '.$outcome['error']);
        $check($pdo->data['Currency'][0]['Balance'] === '125', 'The adjustment identified by the user name still moves the balance.');
        $check(count($pdo->data['ZendaWeb_CREDITS_LOGS']) === 1, 'The adjustment identified by the user name still records its log.');
    } elseif ($mode === 'incomplete_status') {
        // The offline proof joins the status table on the account, so the
        // adjustment that needs the proof refuses. A configuration that
        // allows online adjustments does not need the proof and still works.
        $pdo = new CurrencyPdoFixture($names);
        $outcome = $adjust($pdo, 1, 'Under_scr');
        $check($outcome['error'] !== '' && strpos($outcome['error'], 'does not review the mapping: _CLMN_MS_MEMBID_') !== false,
            'The refusal names the status account the draft did not review: '.$outcome['error']);
        $check($outcome['unchanged'], 'The refused adjustment left the balance and the log unchanged.');
        $check($pdo->rollbacks === 1 && !$pdo->active, 'The refused adjustment rolled its transaction back.');
        $check($pdo->writes === [], 'The refused adjustment wrote nothing: '.json_encode($pdo->writes));

        $pdo = new CurrencyPdoFixture($names);
        $pdo->data['ZendaWeb_CREDITS_CONFIG'][0]['config_checkonline'] = 0;
        $outcome = $adjust($pdo, 1, 'Under_scr');
        $check($outcome['error'] === '', 'The adjustment that allows online accounts raises no error: '.$outcome['error']);
        $check($pdo->data['Currency'][0]['Balance'] === '125', 'The adjustment that allows online accounts still moves the balance.');
    } elseif ($mode === 'incomplete_character') {
        // The offline store check reads the owning account of a character, so
        // it refuses when the draft did not review it, and so does the
        // adjustment identified by a character.
        $pdo = new CurrencyPdoFixture($names);
        $outcome = $adjust($pdo, 1, 'Under_scr');
        $check($outcome['error'] !== '' && strpos($outcome['error'], 'does not review the mapping: _CLMN_CHR_ACCID_') !== false,
            'The refusal names the owning account the draft did not review: '.$outcome['error']);
        $check($outcome['unchanged'], 'The refused adjustment left the balance and the log unchanged.');
        $check($pdo->rollbacks === 1 && !$pdo->active, 'The refused adjustment rolled its transaction back.');

        $pdo = new CurrencyPdoFixture($names);
        $outcome = $adjust($pdo, 4, 'H_');
        $check($outcome['error'] !== '' && strpos($outcome['error'], 'does not review the mapping: _CLMN_CHR_ACCID_') !== false,
            'The character identified adjustment refuses on the same mapping: '.$outcome['error']);
        $check($outcome['unchanged'], 'The refused character adjustment left the balance and the log unchanged.');
    } else {
        $pdo = new CurrencyPdoFixture($names);
        $outcome = $adjust($pdo, 1, 'Under_scr');
        $check($outcome['error'] === '', 'The adjustment raises no error: '.$outcome['error']);
        $check($pdo->data['Currency'][0]['Balance'] === '125', 'The adjustment moved the balance.');
        $check(count($pdo->data['ZendaWeb_CREDITS_LOGS']) === 1, 'The adjustment recorded its log.');
        $check($pdo->begins === 1 && $pdo->commits === 1 && $pdo->rollbacks === 0, 'The balance and the log commit in one transaction.');
        $sql = implode("\n", array_column($pdo->queries, 0));
        $check(strpos($sql, '['.$names->username.'] AS account') !== false, 'The adjustment read the reviewed account column: '.$sql);
        $check(strpos($sql, '['.$names->status_account.']=?') !== false, 'The offline proof joined the reviewed status account: '.$sql);
        $check(strpos($sql, '['.$names->online.'] AS online') !== false, 'The offline proof read the reviewed connection state: '.$sql);
        $check(strpos($sql, 'dbo.['.$names->account_table.']') !== false, 'The adjustment read the reviewed account table: '.$sql);
        $check(strpos($sql, 'dbo.['.$names->status_table.']') !== false, 'The offline proof read the reviewed status table: '.$sql);
        if ($mode === 'draft') {
            $check(strpos($sql, 'memb___id') === false && strpos($sql, 'MEMB_INFO') === false && strpos($sql, 'MEMB_STAT') === false,
                'The adjustment names no other profile column: '.$sql);
        }

        // The address and the character identifiers are resolved only where
        // they are used, so those adjustments work as well.
        foreach ([[3, 'player@example.test'], [4, 'H_']] as [$config, $identifier]) {
            $other = new CurrencyPdoFixture($names);
            $outcome = $adjust($other, $config, $identifier);
            $check($outcome['error'] === '', 'The adjustment identified by '.$identifier.' raises no error: '.$outcome['error']);
        }
    }

    echo 'PASS: ' . $checks . " draft currency adjustment checks. Synthetic schema and configuration only; no database, HTTP or activation.\n";
} finally {
    foreach (glob($directory_path . '/*') ?: [] as $leftover) @unlink($leftover);
    @rmdir($directory_path);
}
