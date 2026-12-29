<?php
declare(strict_types=1);
/**
 * The admin player moderation: the identifiers of the authority in force.
 *
 * A ban reads the blocked state of an account, proves that the account is
 * offline, writes the blocked state back and records the ban. The offline
 * proof joins the status table on the account, so a guessed join key would
 * make the proof wrong and a ban would reach an online account. The blocked
 * state is written, so a guessed column would write a column the authority
 * never reviewed.
 *
 * An activated draft owns those identifiers and refuses one it did not
 * review, before a transaction opens and before any write. A legacy
 * installation keeps its profile identifiers. The website tables of the ban
 * history, the scheduled bans, the unban task and the blocked addresses are
 * not game mappings and keep the name the deployment publishes.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Admin\PlayerModeration;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

$modes = ['legacy', 'draft', 'incomplete_block', 'incomplete_status', 'incomplete_character'];
if ((string)($argv[1] ?? '') === '') {
    $failed = [];
    foreach ($modes as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated player moderation mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft player moderation checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . ' draft player moderation checks across ' . count($modes) . " isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, $modes, true)) throw new RuntimeException('Unknown player moderation mode.');

function config($key, $unused = false) { return ['SQL_USE_2_DB' => false, 'SQL_DB_NAME' => 'FixtureGame'][$key] ?? null; }

/** In-memory SQL Server model; never opens the configured database or game files. */
final class ModerationPdo
{
    public array $data;
    public array $queries = [];
    public array $writes = [];
    public array $offlineTables = [];
    public bool $offlinePlayer = false;
    public bool $active = false;
    public int $rollbacks = 0;
    private array $before = [];

    public function __construct()
    {
        $this->data = [
            'MEMB_INFO' => [['memb___id' => 'Player', 'bloc_code' => 0]],
            'MEMB_STAT' => [['memb___id' => 'Player', 'ConnectStat' => 0]],
            'ZendaWeb_BANS' => [], 'ZendaWeb_BAN_LOG' => [],
            'ZendaWeb_CRON' => [], 'ZendaWeb_BLOCKED_IP' => [],
        ];
    }
    public function prepare(string $sql) { return new ModerationStatement($this, $sql); }
    public function beginTransaction(): bool { $this->before = $this->data; $this->active = true; return true; }
    public function inTransaction(): bool { return $this->active; }
    public function commit(): bool { $this->active = false; return true; }
    public function rollBack(): bool { $this->data = $this->before; $this->active = false; ++$this->rollbacks; return true; }
    public function execute(string $sql, array $parameters): array {
        $this->queries[] = [$sql, $parameters, $this->active];
        if (strpos($sql, 'INFORMATION_SCHEMA.COLUMNS') !== false) return isset($this->offlineTables[$parameters[1]]) ? [['COLUMN_NAME' => 'Name']] : [];
        if (strpos($sql, 'SELECT TOP 1 o.[Name]') === 0) return $this->offlinePlayer ? [['Name' => 'Hero']] : [];
        if (!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?dbo\.\[([^\]]+)\]/', $sql, $tableMatch)) throw new RuntimeException('Unexpected fixture SQL: '.$sql);
        $table = $tableMatch[1];
        $rows = $this->data[$table] ?? [];
        if (strpos($sql, 'SELECT ') === 0 || strpos($sql, 'WITH blocks AS') === 0) {
            if (strpos($sql, 'WITH blocks AS') === 0) return array_slice($rows, 0, $this->limitOf($sql));
            if (strpos($sql, 'CAST([cron_file_run] AS VARCHAR(260))=?') !== false) $rows = array_values(array_filter($rows, static fn(array $row): bool => (string)($row['cron_file_run'] ?? '') === (string)$parameters[0]));
            elseif (preg_match('/WHERE \[([^\]]+)\]=\?/', $sql, $where)) $rows = array_values(array_filter($rows, static fn(array $row): bool => (string)($row[$where[1]] ?? '') === (string)$parameters[0]));
            preg_match('/SELECT (?:TOP 1 )?(.+?) FROM /', $sql, $select);
            $selected = [];
            foreach ($rows as $row) {
                $result = [];
                foreach (explode(',', $select[1]) as $column) {
                    if (!preg_match('/\[([^\]]+)\](?: AS ([a-z_]+))?/', $column, $field)) throw new RuntimeException('Unexpected selected field.');
                    $result[$field[2] ?? $field[1]] = $row[$field[1]] ?? null;
                }
                $selected[] = $result;
            }
            return strpos($sql, 'SELECT TOP 1') === 0 ? array_slice($selected, 0, 1) : $selected;
        }
        if (!$this->active) throw new RuntimeException('Mutation outside a transaction.');
        $this->writes[] = [$sql, $parameters];
        if (strpos($sql, 'DELETE FROM ') === 0) {
            preg_match('/WHERE \[([^\]]+)\]=\?/', $sql, $where);
            $this->data[$table] = array_values(array_filter($rows, static fn(array $row): bool => (string)($row[$where[1]] ?? '') !== (string)$parameters[0]));
        } elseif (strpos($sql, 'UPDATE ') === 0) {
            preg_match('/SET (.+?) WHERE \[([^\]]+)\]=\?/', $sql, $update);
            $assignments = explode(',', $update[1]);
            foreach ($this->data[$table] as &$row) if ((string)($row[$update[2]] ?? '') === (string)$parameters[count($assignments)]) {
                foreach ($assignments as $index => $column) { preg_match('/\[([^\]]+)\]/', $column, $field); $row[$field[1]] = $parameters[$index]; }
            }
            unset($row);
        } elseif (strpos($sql, 'INSERT INTO ') === 0) {
            preg_match('/\((.+?)\) VALUES/', $sql, $insert);
            $row = [];
            foreach (explode(',', $insert[1]) as $index => $column) $row[trim($column, '[] ')] = $parameters[$index];
            if ($table === 'ZendaWeb_CRON') $row['cron_id'] = 1;
            if ($table === 'ZendaWeb_BLOCKED_IP') $row['id'] = count($rows) + 1;
            $this->data[$table][] = $row;
        } else throw new RuntimeException('Unexpected fixture mutation.');
        return [];
    }
    private function limitOf(string $sql): int
    {
        if (!preg_match('/WHERE row_num>(\d+) AND row_num<=(\d+)/', $sql, $paging)) throw new RuntimeException('Paging bounds must be validated integer literals for legacy ODBC.');
        return (int)$paging[2] - (int)$paging[1];
    }
}
final class ModerationStatement
{
    private ModerationPdo $pdo;
    private string $sql;
    private array $rows = [];
    public function __construct(ModerationPdo $pdo, string $sql) { $this->pdo = $pdo; $this->sql = $sql; }
    public function execute(array $parameters): bool { $this->rows = $this->pdo->execute($this->sql, $parameters); return true; }
    public function fetchAll($mode): array { return $this->rows; }
    public function closeCursor(): void {}
}

$draftMap = ['_TBL_MI_' => 'Draft_Accounts', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
    '_CLMN_MEMBID_' => 'DraftId', '_CLMN_EMAIL_' => 'DraftEmail', '_CLMN_BLOCCODE_' => 'DraftBlocked',
    '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnected', '_CLMN_MS_MEMBID_' => 'DraftStatusAccount',
    '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero', '_CLMN_CHR_ACCID_' => 'DraftOwner'];
$draftGroups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_', '_CLMN_EMAIL_', '_CLMN_BLOCCODE_']],
    '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_', '_CLMN_MS_MEMBID_']],
    '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_']]];

$directory_path = sys_get_temp_dir() . '/omni-player-moderation-' . bin2hex(random_bytes(8));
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
        // no draft, so the moderation reads and writes the profile columns.
        require $root . '/includes/config/xteam.tables.php';
        $repository->save('webengine', $settings);
    } else {
        $map = $draftMap;
        // The incomplete modes leave out one reviewed mapping each, so the
        // refusals can be observed.
        if ($mode === 'incomplete_block') unset($map['_CLMN_BLOCCODE_']);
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
    }

    $expected = $mode === 'legacy'
        ? ['table' => 'MEMB_INFO', 'username' => 'memb___id', 'blocked' => 'bloc_code',
            'status_table' => 'MEMB_STAT', 'online' => 'ConnectStat', 'status_account' => 'memb___id']
        : ['table' => 'Draft_Accounts', 'username' => 'DraftLogin', 'blocked' => 'DraftBlocked',
            'status_table' => 'Draft_Status', 'online' => 'DraftConnected', 'status_account' => 'DraftStatusAccount'];

    $pdo = new ModerationPdo();
    if ($mode !== 'legacy') {
        $pdo->data = [
            $expected['table'] => [[$expected['username'] => 'Player', $expected['blocked'] => 0]],
            $expected['status_table'] => [[$expected['status_account'] => 'Player', $expected['online'] => 0]],
            'ZendaWeb_BANS' => [], 'ZendaWeb_BAN_LOG' => [],
            'ZendaWeb_CRON' => [], 'ZendaWeb_BLOCKED_IP' => [],
        ];
    }
    $moderation = new PlayerModeration($pdo);

    // The ban reads the blocked state, proves the account is offline, writes
    // the blocked state back and records the ban.
    $error = '';
    try { $moderation->ban('Player', 0, 'Rule violation', 'Staff'); }
    catch (\Throwable $failure) { $error = $failure->getMessage(); }
    $sql = implode("\n", array_column($pdo->queries, 0));

    if ($mode === 'incomplete_block') {
        // The blocked state is written, so the ban refuses before it opens a
        // transaction and before it writes anything.
        $check($error !== '' && strpos($error, 'does not review the mapping: _CLMN_BLOCCODE_') !== false,
            'The refusal names the blocked state the draft did not review: '.$error);
        $check($pdo->writes === [], 'The refused ban wrote nothing: '.json_encode($pdo->writes));
        $check($pdo->rollbacks === 0 && $pdo->active === false, 'The refused ban opened no transaction.');
        $check(strpos($sql, 'bloc_code') === false, 'No guessed blocked column reached the SQL: '.$sql);
    } elseif ($mode === 'incomplete_status') {
        // The offline proof joins the status table on the account, so the ban
        // refuses before it opens a transaction rather than proving an
        // account offline on a guessed key.
        $check($error !== '' && strpos($error, 'does not review the mapping: _CLMN_MS_MEMBID_') !== false,
            'The refusal names the status account the draft did not review: '.$error);
        $check($pdo->writes === [], 'The refused ban wrote nothing: '.json_encode($pdo->writes));
        $check($pdo->rollbacks === 0 && $pdo->active === false, 'The refused ban opened no transaction.');
        $check(strpos($sql, 'MEMB_STAT') === false && strpos($sql, 'Draft_Status') === false,
            'The refused ban read no status: '.$sql);
    } elseif ($mode === 'incomplete_character') {
        // The offline store check resolves the owning account only when the
        // deployment has the tables it reads, so a deployment without them
        // bans normally and a deployment with them refuses before any write.
        $check($error === '', 'The ban raises no error without the offline store tables: '.$error);
        $check($pdo->writes !== [], 'The ban wrote its blocked state: '.json_encode($pdo->writes));
        $check(strpos($sql, 'AccountID') === false && strpos($sql, 'DraftOwner') === false,
            'The absent owning account reached no SQL: '.$sql);

        $offline = new ModerationPdo();
        if ($mode !== 'legacy') {
            $offline->data = [
                $expected['table'] => [[$expected['username'] => 'Player', $expected['blocked'] => 0]],
                $expected['status_table'] => [[$expected['status_account'] => 'Player', $expected['online'] => 0]],
                'ZendaWeb_BANS' => [], 'ZendaWeb_BAN_LOG' => [],
                'ZendaWeb_CRON' => [], 'ZendaWeb_BLOCKED_IP' => [],
            ];
        }
        $offline->offlineTables['CustomAttackOffline'] = true;
        $offline->offlinePlayer = true;
        $guarded = new PlayerModeration($offline);
        $error = '';
        try { $guarded->ban('Player', 0, 'Rule violation', 'Staff'); }
        catch (\Throwable $failure) { $error = $failure->getMessage(); }
        $check($error !== '' && strpos($error, 'does not review the mapping: _CLMN_CHR_ACCID_') !== false,
            'The offline store refusal names the owning account the draft did not review: '.$error);
        $check($offline->writes === [], 'The refused ban wrote nothing: '.json_encode($offline->writes));
        $check($offline->rollbacks === 1, 'The refused ban rolled its transaction back.');
    } else {
        $check($error === '', 'The ban raises no error: '.$error);
        $check($pdo->writes !== [], 'The ban wrote its blocked state: '.json_encode($pdo->writes));
        $check(strpos($sql, '['.$expected['blocked'].']=? WHERE ['.$expected['username'].']=?') !== false,
            'The ban wrote the reviewed blocked state: '.$sql);
        $check(strpos($sql, 'dbo.['.$expected['table'].']') !== false, 'The ban read the reviewed account table: '.$sql);
        $check(strpos($sql, '['.$expected['online'].'] AS online') !== false, 'The offline proof read the reviewed connection state: '.$sql);
        $check(strpos($sql, 'dbo.['.$expected['status_table'].']') !== false, 'The offline proof read the reviewed status table: '.$sql);
        $check(strpos($sql, '['.$expected['status_account'].']=?') !== false, 'The offline proof joined the reviewed status account: '.$sql);
        $check(strpos($sql, 'bloc_code') === false || $mode === 'legacy', 'No other profile column reached the SQL: '.$sql);

        // The unban writes the same identifiers back.
        $before = count($pdo->writes);
        $moderation->unban('Player', 'Staff');
        $unban = implode("\n", array_slice(array_column($pdo->queries, 0), count($pdo->queries) - 4));
        $check(count($pdo->writes) > $before, 'The unban wrote the blocked state back.');
        $check(strpos($unban, '['.$expected['blocked'].']=? WHERE ['.$expected['username'].']=?') !== false,
            'The unban wrote the reviewed blocked state: '.$unban);

        // The website tables are not game mappings and keep the name the
        // deployment publishes.
        $check(strpos($sql, 'ZendaWeb_BAN_LOG') !== false, 'The ban recorded its history in the website table: '.$sql);
        $check(strpos($sql, 'ZendaWeb_BANS') !== false, 'The ban used the website table of the scheduled bans: '.$sql);
    }

    echo 'PASS: ' . $checks . " draft player moderation checks. Synthetic schema and configuration only; no database, HTTP or activation.\n";
} finally {
    foreach (glob($directory_path . '/*') ?: [] as $leftover) @unlink($leftover);
    @rmdir($directory_path);
}
