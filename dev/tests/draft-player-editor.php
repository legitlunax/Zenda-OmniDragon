<?php
declare(strict_types=1);
/**
 * The admin player editor: the identifiers of the authority in force.
 *
 * The editor decides which columns of an account and of a character an
 * administrator may change, reads the row it changes and writes it back. It
 * also proves that the account is offline before it writes, and it renames a
 * character across every table that references it.
 *
 * The mappings a section edits are details of that section: a section the
 * authority in force does not review is offered without them, so the editor
 * never writes a column the authority never reviewed. The mappings that
 * name the row, the offline proof and the writes are required, and an
 * activated draft that did not review one refuses before it writes.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Admin\PlayerEditor;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

$modes = ['legacy', 'draft', 'incomplete_fields', 'incomplete_status', 'incomplete_master'];
if ((string)($argv[1] ?? '') === '') {
    $failed = [];
    foreach ($modes as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated player editor mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft player editor checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . ' draft player editor checks across ' . count($modes) . " isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, $modes, true)) throw new RuntimeException('Unknown player editor mode.');

/** The column names of the authority in force. */
final class EditorNames
{
    public array $names;
    public function __construct(array $names) { $this->names = $names; }
    public function __get(string $key) { return $this->names[$key]; }
}

/** In-memory SQL Server model with column metadata; never opens a database. */
final class EditorPdo
{
    public array $data = [], $schema = [], $queries = [], $writes = [];
    public bool $active = false;
    public int $rollbacks = 0;
    private array $before = [];

    public function __construct(EditorNames $names)
    {
        $n = $names->names;
        $this->data = [
            $n['account_table'] => [[$n['username'] => 'Player', $n['userid'] => 1, $n['password'] => 'oldsecret',
                $n['email'] => 'player@example.com', $n['display'] => 'Player', $n['serial'] => '1111111111111',
                $n['blocked'] => 0, $n['control'] => 0]],
            $n['status_table'] => [[$n['status_account'] => 'Player', $n['online'] => 0]],
            $n['character_table'] => [[$n['character_name'] => 'Hero', $n['character_owner'] => 'Player',
                $n['character_class'] => 0, $n['level'] => 400, $n['money'] => 5000, $n['points'] => 50,
                $n['strength'] => 100, $n['agility'] => 100, $n['vitality'] => 100, $n['energy'] => 100,
                $n['command'] => 0, $n['map'] => 0, $n['map_x'] => 125, $n['map_y'] => 125, $n['pk_level'] => 3,
                $n['pk_kills'] => 0, $n['pk_time'] => 0, $n['resets'] => 5, $n['grand_resets'] => 2, $n['inventory'] => 'FF']],
            $n['master_table'] => [[$n['master_name'] => 'Hero', $n['master_level'] => 10, $n['master_experience'] => '100', $n['master_points'] => 20]],
        ];
        foreach ($this->data as $table => $rows) foreach ($rows[0] as $column => $value)
            $this->schema[$table][$column] = ['COLUMN_NAME' => $column, 'DATA_TYPE' => is_int($value) ? 'int' : 'varchar',
                'CHARACTER_MAXIMUM_LENGTH' => 100, 'IS_NULLABLE' => 'YES'];
        foreach (['strength', 'agility', 'vitality', 'energy', 'command', 'level'] as $role)
            $this->schema[$n['character_table']][$n[$role]]['DATA_TYPE'] = 'smallint';
    }
    public function prepare($sql) { return new EditorStatement($this, $sql); }
    public function beginTransaction() { $this->active = true; $this->before = $this->data; return true; }
    public function inTransaction() { return $this->active; }
    public function commit() { $this->active = false; return true; }
    public function rollBack() { $this->data = $this->before; $this->active = false; ++$this->rollbacks; return true; }
    public function execute(string $sql, array $args): array
    {
        $this->queries[] = [$sql, $args];
        if (strpos($sql, 'INFORMATION_SCHEMA') !== false) return array_values($this->schema[$args[1]] ?? []);
        if (strpos($sql, 'sys.foreign_key_columns') !== false) return [];
        if (strpos($sql, 'CONVERT(varchar(8000),SUBSTRING') !== false) return [['worn' => str_repeat('F', 384)]];
        if (!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?\[?dbo\]?\.\[([^\]]+)\]/', $sql, $match)) throw new RuntimeException('Unhandled fixture SQL: ' . $sql);
        $table = $match[1]; $rows = $this->data[$table] ?? [];
        if (strpos($sql, 'SELECT ') === 0) {
            if (preg_match('/WHERE \[([^\]]+)\](?: COLLATE [A-Za-z0-9_]+)?(?:=| = )\?/', $sql, $where)) $rows = array_values(array_filter($rows, fn($r) => (string)($r[$where[1]] ?? '') === (string)$args[0]));
            if (preg_match('/AND \[([^\]]+)\]<>/', $sql, $exclude)) $rows = array_values(array_filter($rows, fn($r) => (string)($r[$exclude[1]] ?? '') !== (string)$args[1]));
            if (preg_match('/AND \[([^\]]+)\]=\?/', $sql, $owner)) $rows = array_values(array_filter($rows, fn($r) => (string)($r[$owner[1]] ?? '') === (string)$args[1]));
            preg_match('/SELECT (?:TOP [0-9]+ )?(.+?) FROM /', $sql, $select);
            if ($select[1] === '*') return $rows;
            $result = [];
            foreach ($rows as $row) {
                $selected = [];
                foreach (explode(',', $select[1]) as $column) {
                    if (preg_match('/\[([^\]]+)\](?: AS ([A-Za-z_]+))?/', $column, $field)) $selected[$field[2] ?? $field[1]] = $row[$field[1]] ?? null;
                    else { $key = trim($column); $selected[$key] = $row[$key] ?? null; }
                }
                $result[] = $selected;
            }
            return $result;
        }
        if (!$this->active) throw new RuntimeException('Write outside transaction.');
        $this->writes[] = [$sql, $args];
        if (strpos($sql, 'UPDATE ') === 0) {
            preg_match('/SET (.+?) WHERE \[([^\]]+)\]=\?/', $sql, $update);
            $columns = explode(',', $update[1]); $key = $update[2]; $identity = $args[count($columns)];
            foreach ($this->data[$table] as &$row) if ((string)($row[$key] ?? '') === (string)$identity) {
                foreach ($columns as $i => $column) { preg_match('/\[([^\]]+)\]/', $column, $field); $row[$field[1]] = $args[$i]; }
            }
            unset($row);
        } elseif (strpos($sql, 'DELETE ') === 0) {
            if (preg_match('/WHERE \[([^\]]+)\]=\?/', $sql, $where)) $this->data[$table] = array_values(array_filter($rows, fn($r) => (string)($r[$where[1]] ?? '') !== (string)$args[0]));
        }
        return [];
    }
}
final class EditorStatement
{
    private EditorPdo $pdo; private string $sql; private array $rows = [];
    public function __construct($pdo, $sql) { $this->pdo = $pdo; $this->sql = $sql; }
    public function execute($args) { $this->rows = $this->pdo->execute($this->sql, $args); return true; }
    public function fetchAll($unused) { return $this->rows; }
    public function closeCursor() {}
}
/** The currency wallet of the editor reads the configured currencies. */
final class EditorWalletDatabase
{
    public function fetchAllOrFail(string $sql, array $args = []): array { return []; }
}

$legacyNames = ['account_table' => 'MEMB_INFO', 'username' => 'memb___id', 'password' => 'memb__pwd', 'userid' => 'memb_guid',
    'email' => 'mail_addr', 'display' => 'memb_name', 'serial' => 'sno__numb', 'blocked' => 'bloc_code', 'control' => 'ctl1_code',
    'status_table' => 'MEMB_STAT', 'status_account' => 'memb___id', 'online' => 'ConnectStat',
    'character_table' => 'Character', 'character_name' => 'Name', 'character_owner' => 'AccountID', 'character_class' => 'Class',
    'level' => 'cLevel', 'money' => 'Money', 'points' => 'LevelUpPoint', 'strength' => 'Strength', 'agility' => 'Dexterity',
    'vitality' => 'Vitality', 'energy' => 'Energy', 'command' => 'Leadership', 'map' => 'MapNumber', 'map_x' => 'MapPosX',
    'map_y' => 'MapPosY', 'pk_level' => 'PkLevel', 'pk_kills' => 'PkCount', 'pk_time' => 'PkTime', 'resets' => 'ResetCount',
    'grand_resets' => 'MasterResetCount', 'inventory' => 'Inventory', 'master_table' => 'MasterSkillTree',
    'master_name' => 'Name', 'master_level' => 'MasterLevel', 'master_experience' => 'MasterExperience', 'master_points' => 'MasterPoint'];

$draftMap = ['_TBL_MI_' => 'Draft_Accounts', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
    '_CLMN_MEMBID_' => 'DraftId', '_CLMN_EMAIL_' => 'DraftEmail', '_CLMN_MEMBNAME_' => 'DraftDisplay',
    '_CLMN_SNONUMBER_' => 'DraftSerial', '_CLMN_BLOCCODE_' => 'DraftBlocked', '_CLMN_CTLCODE_' => 'DraftControl',
    '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnected', '_CLMN_MS_MEMBID_' => 'DraftStatusAccount',
    '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero', '_CLMN_CHR_ACCID_' => 'DraftOwner',
    '_CLMN_CHR_CLASS_' => 'DraftClass', '_CLMN_CHR_LVL_' => 'DraftLevel', '_CLMN_CHR_ZEN_' => 'DraftMoney',
    '_CLMN_CHR_LVLUP_POINT_' => 'DraftPoints', '_CLMN_CHR_STAT_STR_' => 'DraftStrength', '_CLMN_CHR_STAT_AGI_' => 'DraftAgility',
    '_CLMN_CHR_STAT_VIT_' => 'DraftVitality', '_CLMN_CHR_STAT_ENE_' => 'DraftEnergy', '_CLMN_CHR_STAT_CMD_' => 'DraftCommand',
    '_CLMN_CHR_MAP_' => 'DraftMap', '_CLMN_CHR_MAP_X_' => 'DraftMapX', '_CLMN_CHR_MAP_Y_' => 'DraftMapY',
    '_CLMN_CHR_PK_LEVEL_' => 'DraftPkLevel', '_CLMN_CHR_PK_KILLS_' => 'DraftPkKills', '_CLMN_CHR_PK_TIME_' => 'DraftPkTime',
    '_CLMN_CHR_RSTS_' => 'DraftResets', '_CLMN_CHR_GRSTS_' => 'DraftGrandResets', '_CLMN_CHR_INV_' => 'DraftInventory',
    '_TBL_MASTERLVL_' => 'Draft_Master', '_CLMN_ML_NAME_' => 'DraftMasterName', '_CLMN_ML_LVL_' => 'DraftMasterLevel',
    '_CLMN_ML_EXP_' => 'DraftMasterExperience', '_CLMN_ML_POINT_' => 'DraftMasterPoints'];
$draftGroups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_', '_CLMN_EMAIL_', '_CLMN_MEMBNAME_', '_CLMN_SNONUMBER_', '_CLMN_BLOCCODE_', '_CLMN_CTLCODE_']],
    '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_', '_CLMN_MS_MEMBID_']],
    '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_', '_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_', '_CLMN_CHR_ZEN_',
        '_CLMN_CHR_LVLUP_POINT_', '_CLMN_CHR_STAT_STR_', '_CLMN_CHR_STAT_AGI_', '_CLMN_CHR_STAT_VIT_', '_CLMN_CHR_STAT_ENE_',
        '_CLMN_CHR_STAT_CMD_', '_CLMN_CHR_MAP_', '_CLMN_CHR_MAP_X_', '_CLMN_CHR_MAP_Y_', '_CLMN_CHR_PK_LEVEL_', '_CLMN_CHR_PK_KILLS_',
        '_CLMN_CHR_PK_TIME_', '_CLMN_CHR_RSTS_', '_CLMN_CHR_GRSTS_', '_CLMN_CHR_INV_']],
    '_TBL_MASTERLVL_' => ['MuOnline', ['_CLMN_ML_NAME_', '_CLMN_ML_LVL_', '_CLMN_ML_EXP_', '_CLMN_ML_POINT_']]];

$directory_path = sys_get_temp_dir() . '/omni-player-editor-' . bin2hex(random_bytes(8));
mkdir($directory_path, 0700);
try {
    $repository = new Repository($directory_path);
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => false,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_ENABLE_MD5' => false, 'SQL_SHA256_SALT' => '',
        'server_files' => 'xteam', 'error_reporting' => false,
        'username_max_len' => 10, 'password_max_len' => 10];

    if ($mode === 'legacy') {
        // The legacy profile owns the identifiers of a deployment that has
        // no draft, so the editor reads and writes the profile columns.
        require $root . '/includes/config/xteam.tables.php';
        $repository->save('webengine', $settings);
        $names = new EditorNames($legacyNames);
    } else {
        $map = $draftMap;
        // The incomplete modes leave out one reviewed mapping each, so the
        // refusals and the absences can be observed.
        if ($mode === 'incomplete_fields') unset($map['_CLMN_CHR_LVL_']);
        if ($mode === 'incomplete_status') unset($map['_CLMN_MS_MEMBID_']);
        if ($mode === 'incomplete_master') {
            // The container and its columns are reviewed together, so a draft
            // that names no master container names none of its columns.
            unset($map['_TBL_MASTERLVL_'], $map['_CLMN_ML_NAME_'], $map['_CLMN_ML_LVL_'], $map['_CLMN_ML_EXP_'], $map['_CLMN_ML_POINT_']);
        }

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
        $names = new EditorNames(['account_table' => 'Draft_Accounts', 'username' => 'DraftLogin', 'password' => 'DraftPassword',
            'userid' => 'DraftId', 'email' => 'DraftEmail', 'display' => 'DraftDisplay', 'serial' => 'DraftSerial',
            'blocked' => 'DraftBlocked', 'control' => 'DraftControl', 'status_table' => 'Draft_Status',
            'status_account' => 'DraftStatusAccount', 'online' => 'DraftConnected', 'character_table' => 'Draft_Heroes',
            'character_name' => 'DraftHero', 'character_owner' => 'DraftOwner', 'character_class' => 'DraftClass',
            'level' => 'DraftLevel', 'money' => 'DraftMoney', 'points' => 'DraftPoints', 'strength' => 'DraftStrength',
            'agility' => 'DraftAgility', 'vitality' => 'DraftVitality', 'energy' => 'DraftEnergy', 'command' => 'DraftCommand',
            'map' => 'DraftMap', 'map_x' => 'DraftMapX', 'map_y' => 'DraftMapY', 'pk_level' => 'DraftPkLevel',
            'pk_kills' => 'DraftPkKills', 'pk_time' => 'DraftPkTime', 'resets' => 'DraftResets', 'grand_resets' => 'DraftGrandResets',
            'inventory' => 'DraftInventory', 'master_table' => 'Draft_Master', 'master_name' => 'DraftMasterName',
            'master_level' => 'DraftMasterLevel', 'master_experience' => 'DraftMasterExperience', 'master_points' => 'DraftMasterPoints']);
    }

    $web = array_replace($settings, ['SQL_USE_2_DB' => false]);
    $pdo = new EditorPdo($names);
    $wallet = new \WebEngine\Backend\Commerce\CreditCurrencies(new EditorWalletDatabase(), $web);
    $editor = new PlayerEditor($pdo, $web, ['vips' => [['level' => 1, 'name' => 'Bronze']]], [], ['0' => ['Base'], '16' => ['Master']], $wallet);

    /** The input of a section: every offered field, with the overrides applied. */
    $input = static function (array $fields, array $overrides): array {
        $values = [];
        foreach ($fields as $name => $definition) $values[$name] = '0';
        foreach ($overrides as $name => $value) $values[$name] = $value;
        return $values;
    };

    // The roster lists the characters of the account with the details the
    // authority in force has.
    $roster = $editor->characters('Player');
    $check(count($roster) === 1 && $roster[0]['Name'] === 'Hero', 'The roster lists the character: '.json_encode($roster));

    if ($mode === 'incomplete_fields') {
        // The level is a detail of the roster and of the progression section,
        // so it is absent instead of read from a guessed column.
        $check(!array_key_exists('Level', $roster[0]), 'The absent level is not projected: '.json_encode($roster));
        $fields = $editor->fields('progression');
        $check(!isset($fields['level']), 'The absent level is not offered for editing: '.json_encode($fields));
        $check(isset($fields['resets']) && isset($fields['zen']), 'The reviewed progression fields are still offered: '.json_encode($fields));
        $check(isset($editor->fields('stats')['strength']), 'The reviewed stats fields are still offered: '.json_encode($editor->fields('stats')));
        $state = $editor->group('progression', 'Player', 'Hero');
        $editor->save('Player', 'Hero', 'progression', $input($fields, ['level' => '400', 'resets' => '7', 'grand_resets' => '2', 'zen' => '5000']), $state['version']);
        $check($pdo->data[$names->character_table][0][$names->resets] === '7', 'The reviewed progression field still saves.');
        $check($pdo->writes === [] || !strpos(implode("\n", array_column($pdo->writes, 0)), 'cLevel'), 'No guessed level column reached the write: '.json_encode($pdo->writes));
    } elseif ($mode === 'incomplete_status') {
        // The offline proof joins the status table on the account, so the
        // edit refuses before it writes rather than proving an account
        // offline on a guessed key.
        $state = $editor->group('stats', 'Player', 'Hero');
        $error = '';
        try { $editor->save('Player', 'Hero', 'stats', ['strength' => '200'], $state['version']); }
        catch (\Throwable $failure) { $error = $failure->getMessage(); }
        $check($error !== '' && strpos($error, 'does not review the mapping: _CLMN_MS_MEMBID_') !== false,
            'The refusal names the status account the draft did not review: '.$error);
        $check($pdo->writes === [], 'The refused edit wrote nothing: '.json_encode($pdo->writes));
        $check($pdo->rollbacks === 1, 'The refused edit rolled its transaction back.');
    } elseif ($mode === 'incomplete_master') {
        // The master progression container is absent, so its section is
        // empty and the character sections are unaffected.
        $check($editor->fields('master') === [], 'The absent master section offers no field: '.json_encode($editor->fields('master')));
        $fields = $editor->fields('stats');
        $check(isset($fields['strength']), 'The reviewed stats fields are still offered: '.json_encode($fields));
        $state = $editor->group('stats', 'Player', 'Hero');
        $editor->save('Player', 'Hero', 'stats', $input($fields, ['strength' => '200']), $state['version']);
        $check($pdo->data[$names->character_table][0][$names->strength] === '200', 'The reviewed stat field still saves.');
    } else {
        $check(array_key_exists('Level', $roster[0]) && (int)$roster[0]['Level'] === 400, 'The roster publishes the reviewed level: '.json_encode($roster));
        $fields = $editor->fields('progression');
        $check(isset($fields['level']) && $fields['level']['column'] === $names->level, 'The progression section edits the reviewed level column: '.json_encode($fields));
        $check(isset($fields['zen']) && $fields['zen']['column'] === $names->money, 'The progression section edits the reviewed money column: '.json_encode($fields));
        $state = $editor->group('stats', 'Player', 'Hero');
        $editor->save('Player', 'Hero', 'stats', $input($editor->fields('stats'), ['strength' => '200']), $state['version']);
        $check($pdo->data[$names->character_table][0][$names->strength] === '200', 'The reviewed stat column was written.');
        $written = implode("\n", array_column($pdo->writes, 0));
        $check(strpos($written, '['.$names->strength.']=?') !== false, 'The write named the reviewed stat column: '.$written);
        if ($mode === 'draft') {
            $check(strpos($written, '[Strength]') === false && strpos($written, '[cLevel]') === false && strpos($written, '[Character]') === false,
                'The write named no other profile column: '.$written);
        }
    }

    echo 'PASS: ' . $checks . " draft player editor checks. Synthetic schema and configuration only; no database, HTTP or activation.\n";
} finally {
    foreach (glob($directory_path . '/*') ?: [] as $leftover) @unlink($leftover);
    @rmdir($directory_path);
}
