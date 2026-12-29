<?php
declare(strict_types=1);
/**
 * The player's character service pages: one identifier owner.
 *
 * The pages that reset, re-stat, add stats, clear the PK level and unstick a
 * character read the columns of the character from the authority in force.
 * An activated draft owns the identifiers and refuses a column it did not
 * review, and a legacy installation keeps its profile identifiers. The
 * character service owns the columns, so every page asks the same owner and
 * a page that needs a column the draft did not review says so instead of
 * dying on an undefined constant.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';
require_once $root . '/includes/classes/class.validator.php';
require_once $root . '/includes/classes/class.character.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

if ((string)($argv[1] ?? '') === '') {
    $failed = [];
    foreach (['legacy', 'draft', 'incomplete'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated character service mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft character service checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft character service checks across three isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'incomplete'], true)) throw new RuntimeException('Unknown character service mode.');

function check_value($value): bool { return $value !== null && $value !== '' && $value !== false; }
function config($key, $return = false) { return $GLOBALS['characterServiceConfig'][$key] ?? null; }
function custom($key) { return $GLOBALS['custom'][$key] ?? null; }
function lang($key, $return = false) { return $key; }
function langf($key, $args = []) { return $key; }
function mconfig($key) { return $GLOBALS['characterServiceModule'][$key] ?? null; }
function isLoggedIn(): bool { return true; }
function redirect($type, $target): void { throw new RuntimeException('Unexpected redirect.'); }
function message($type, $text): void { $GLOBALS['characterServiceMessages'][] = [$type, (string)$text]; echo '<p class="msg-'.htmlspecialchars((string)$type).'">'.htmlspecialchars((string)$text).'</p>'; }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture">'; }
function csrf_validate(): bool { return true; }
function getPlayerClassAvatar($code = 0, $htmlImageTag = true, $tooltip = true, $cssClass = null): string {
    return '<img class="'.htmlspecialchars((string)$cssClass).'" data-class="'.htmlspecialchars((string)$code).'">';
}
function returnPkLevel($id) { return 'PK '.(int)$id; }
function backend() { return $GLOBALS['characterServiceBackend']; }
class Connection { public static function Database($logical) { return $GLOBALS['characterServiceDb']; } }
class common { public function accountOnline($account) { return false; } }

/** A recording database double for the character service pages. */
final class CharacterServiceDatabase
{
    public dB $memory;
    public array $queries = [];
    public function __construct(dB $memory) { $this->memory = $memory; }
    private function sql(string $sql): string
    {
        $this->queries[] = $sql;
        return preg_replace('/^SELECT TOP [0-9]+ /i', 'SELECT ', $sql);
    }
    public function query_fetch($sql, $params = []) { $rows = $this->memory->fetchAllOrFail($this->sql($sql), $params); return $rows ?: null; }
    public function query_fetch_single($sql, $params = []) { return $this->memory->fetchOneOrFail($this->sql($sql), $params); }
    public function query($sql, $params = []) { return $this->memory->executeOrFail($this->sql($sql), $params) >= 0; }
}

$directory = sys_get_temp_dir() . '/omni-character-services-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'password_max_len' => 10, 'username_max_len' => 10];

    // The synthetic schema carries the identifiers of the authority in force.
    // A page that addresses a guessed column therefore cannot read a row by
    // accident: the column it names either exists or the read fails.
    $characterTable = 'Character';
    $accountTable = 'AccountCharacter';
    $characterColumns = ['name' => 'Name', 'owner' => 'AccountID', 'class' => 'Class', 'level' => 'cLevel',
        'zen' => 'Money', 'points' => 'LevelUpPoint', 'str' => 'Strength', 'agi' => 'Dexterity',
        'vit' => 'Vitality', 'ene' => 'Energy', 'resets' => 'ResetCount', 'pk_level' => 'PkLevel'];
    $accountColumns = ['id' => 'Id', 'gameid1' => 'GameID1', 'gameidc' => 'GameIDC'];
    if ($mode === 'legacy') {
        require $root . '/includes/config/kayito97k.tables.php';
    } else {
        $characterTable = 'Draft_Heroes';
        $accountTable = 'Draft_AccountCharacters';
        $characterColumns = ['name' => 'DraftHero', 'owner' => 'DraftAccount', 'class' => 'DraftClass',
            'level' => 'DraftLevel', 'zen' => 'DraftZen', 'points' => 'DraftPoints', 'str' => 'DraftStrength',
            'agi' => 'DraftAgility', 'vit' => 'DraftVitality', 'ene' => 'DraftEnergy', 'resets' => 'DraftResets',
            'pk_level' => 'DraftPkLevel'];
        $accountColumns = ['id' => 'DraftAccountId', 'gameid1' => 'DraftGameId1', 'gameidc' => 'DraftGameIDC'];
    }

    $memory = dB::fromPdo(new PDO('sqlite::memory:'));
    $quote = static function (string $name): string { return '['.$name.']'; };
    $characterDefinition = [];
    foreach ($characterColumns as $role => $column) {
        $characterDefinition[] = $quote($column).' '.($role === 'name' || $role === 'owner' ? 'TEXT' : 'INTEGER');
    }
    $accountDefinition = [];
    foreach ($accountColumns as $column) $accountDefinition[] = $quote($column).' TEXT';
    $memory->executeOrFail('CREATE TABLE '.$quote($characterTable).' ('.implode(', ', $characterDefinition).')');
    $memory->executeOrFail('CREATE TABLE '.$quote($accountTable).' ('.implode(', ', $accountDefinition).')');
    $characterValues = [$characterColumns['name'] => 'Hero', $characterColumns['owner'] => 'owner',
        $characterColumns['class'] => 16, $characterColumns['level'] => 120, $characterColumns['zen'] => 500,
        $characterColumns['points'] => 50, $characterColumns['str'] => 100, $characterColumns['agi'] => 200,
        $characterColumns['vit'] => 300, $characterColumns['ene'] => 400, $characterColumns['resets'] => 3,
        $characterColumns['pk_level'] => 2];
    $memory->executeOrFail('INSERT INTO '.$quote($characterTable).' ('.implode(',', array_map($quote, array_keys($characterValues)))
        .') VALUES ('.implode(',', array_fill(0, count($characterValues), '?')).')', array_values($characterValues));
    $accountValues = [$accountColumns['id'] => 'owner', $accountColumns['gameid1'] => 'Hero',
        $accountColumns['gameidc'] => 'Hero'];
    $memory->executeOrFail('INSERT INTO '.$quote($accountTable).' ('.implode(',', array_map($quote, array_keys($accountValues)))
        .') VALUES ('.implode(',', array_fill(0, count($accountValues), '?')).')', array_values($accountValues));
    $GLOBALS['characterServiceDb'] = new CharacterServiceDatabase($memory);

    if ($mode !== 'legacy') {
        // The activated draft publishes the identifiers the pages read.
        $mappings = ['_TBL_MI_' => 'Draft_Logins', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
            '_CLMN_MEMBID_' => 'DraftMemberId', '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnectStat',
            '_TBL_AC_' => 'Draft_AccountCharacters', '_CLMN_AC_ID_' => 'DraftAccountId', '_CLMN_GAMEIDC_' => 'DraftGameIDC',
            '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero', '_CLMN_CHR_ACCID_' => 'DraftAccount',
            '_CLMN_CHR_CLASS_' => 'DraftClass', '_CLMN_CHR_LVL_' => 'DraftLevel', '_CLMN_CHR_STAT_STR_' => 'DraftStrength',
            '_CLMN_CHR_STAT_AGI_' => 'DraftAgility', '_CLMN_CHR_STAT_VIT_' => 'DraftVitality',
            '_CLMN_CHR_STAT_ENE_' => 'DraftEnergy', '_CLMN_CHR_LVLUP_POINT_' => 'DraftPoints',
            '_CLMN_CHR_RSTS_' => 'DraftResets', '_CLMN_CHR_PK_LEVEL_' => 'DraftPkLevel'];
        // The incomplete mode leaves out one column that three of the pages
        // display, so their refusal can be observed.
        if ($mode === 'incomplete') unset($mappings['_CLMN_CHR_ZEN_']);
        else $mappings['_CLMN_CHR_ZEN_'] = 'DraftZen';
        $groups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_']],
            '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_']],
            '_TBL_AC_' => ['MuOnline', ['_CLMN_AC_ID_', '_CLMN_GAMEIDC_']],
            '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_', '_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_',
                '_CLMN_CHR_ZEN_', '_CLMN_CHR_LVLUP_POINT_', '_CLMN_CHR_RSTS_', '_CLMN_CHR_PK_LEVEL_',
                '_CLMN_CHR_STAT_STR_', '_CLMN_CHR_STAT_AGI_', '_CLMN_CHR_STAT_VIT_', '_CLMN_CHR_STAT_ENE_']]];
        $catalog = [];
        foreach ($groups as $table=>$group) {
            $groupColumns = [];
            foreach ($group[1] as $key) if (isset($mappings[$key])) $groupColumns[$key] = ['label'=>$key];
            $catalog[$table] = ['label'=>$table, 'connection'=>$group[0], 'table'=>['key'=>$table], 'columns'=>$groupColumns];
        }
        $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings, 'catalog' => $catalog,
            'adapter' => ['name' => 'Reviewed standalone contract', 'commerce_family' => 'unconfigured', 'capabilities' => ['resets' => true]],
            'content' => [], 'capabilities' => ['resets' => true], 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];
        $repository = new Repository($directory);
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        (new AutoDraftRuntime($repository))->load();
    }

    $GLOBALS['characterServiceConfig'] = $settings;
    $GLOBALS['characterServiceModule'] = ['active' => 1, 'required_level' => 10, 'required_master_level' => 1,
        'zen_cost' => 100, 'credit_cost' => 0, 'maximum_resets' => 5, 'credit_reward' => 0, 'clear_inventory' => 0,
        'addstats_max_stats' => 65535, 'max_stats' => 65535, 'minimum_limit' => 0];
    $GLOBALS['custom'] = ['character_class' => [0 => ['Class 0'], 16 => ['Class 16']], 'character_cmd' => [16], 'pk_level' => [2 => 'M']];
    $_SESSION = ['username' => 'owner', 'userid' => 7];
    $_GET = []; $_POST = []; $_SERVER['REQUEST_METHOD'] = 'GET';

    // The pages of the player character services.
    $pages = ['reset', 'resetstats', 'addstats', 'clearpk', 'unstick'];
    $rendered = [];
    foreach ($pages as $page) {
        $GLOBALS['characterServiceMessages'] = [];
        ob_start();
        try { require $root . '/modules/usercp/'.$page.'.php'; }
        finally { $html = ob_get_clean(); }
        $rendered[$page] = ['html'=>$html, 'messages'=>$GLOBALS['characterServiceMessages']];
    }

    $sql = implode(' | ', $GLOBALS['characterServiceDb']->queries);
    $serviceSql = $sql;

    if ($mode === 'incomplete') {
        // The three pages that display the zen column refuse clearly, and
        // the pages that do not need it keep working.
        foreach (['reset', 'clearpk', 'unstick'] as $page) {
            $messages = $rendered[$page]['messages'];
            $check(count($messages) === 1 && $messages[0][0] === 'error',
                'The '.$page.' page refuses a character column the draft did not review: '.json_encode($messages));
            $check(strpos($messages[0][1] ?? '', 'does not review the mapping: _CLMN_CHR_ZEN_') !== false,
                'The refusal of the '.$page.' page names the column the draft did not review.');
            $check(strpos($rendered[$page]['html'], 'Hero') === false,
                'The '.$page.' page lists no character when the draft did not review its columns.');
        }
        foreach (['resetstats', 'addstats'] as $page) {
            $check($rendered[$page]['messages'] === [],
                'The '.$page.' page still renders when the draft did not review a column it does not display.');
            $check(strpos($rendered[$page]['html'], 'Hero') !== false,
                'The '.$page.' page lists the character of the account.');
        }
    } else {
        foreach ($pages as $page) {
            $check($rendered[$page]['messages'] === [],
                'The '.$page.' page raises no error: '.json_encode($rendered[$page]['messages']));
            $check(strpos($rendered[$page]['html'], 'Hero') !== false,
                'The '.$page.' page lists the character of the account.');
            $check(strpos($rendered[$page]['html'], 'data-class="16"') !== false,
                'The '.$page.' page shows the reviewed class.');
        }
        // The values the pages display come from the columns of the
        // authority in force.
        $check(strpos($rendered['reset']['html'], '>120<') !== false, 'The reset page shows the reviewed level.');
        $check(strpos($rendered['reset']['html'], '>500<') !== false, 'The reset page shows the reviewed zen.');
        $check(strpos($rendered['reset']['html'], '>3<') !== false, 'The reset page shows the reviewed reset count.');
        $check(strpos($rendered['resetstats']['html'], '>100<') !== false, 'The reset stats page shows the reviewed strength.');
        $check(strpos($rendered['resetstats']['html'], '>200<') !== false, 'The reset stats page shows the reviewed agility.');
        $check(strpos($rendered['resetstats']['html'], '>300<') !== false, 'The reset stats page shows the reviewed vitality.');
        $check(strpos($rendered['resetstats']['html'], '>400<') !== false, 'The reset stats page shows the reviewed energy.');
        $check(strpos($rendered['addstats']['html'], '>50<') !== false, 'The add stats page shows the reviewed points.');
        $check(strpos($rendered['addstats']['html'], '>100<') !== false, 'The add stats page shows the reviewed strength.');
        $check(strpos($rendered['clearpk']['html'], '>500<') !== false, 'The clear pk page shows the reviewed zen.');
        $check(strpos($rendered['clearpk']['html'], 'PK 2') !== false, 'The clear pk page shows the reviewed pk level.');
        $check(strpos($rendered['unstick']['html'], '>500<') !== false, 'The unstick page shows the reviewed zen.');
        // The reads address the identifiers of the authority in force and
        // never the ones of the other authority.
        $check(strpos($sql, '['.$characterTable.']') !== false, 'The pages address the table of the authority in force.');
        $check(strpos($sql, '[_TBL_CHR_]') === false, 'No mapping constant name reaches the SQL as an identifier.');
        $check(strpos($sql, '['.$characterColumns['name'].']') !== false,
            'The pages address the name column of the authority in force.');
        $check(strpos($sql, '['.$characterColumns['owner'].']') !== false,
            'The pages address the owner column of the authority in force.');
        $foreign = $mode === 'legacy'
            ? ['[DraftHero]', '[DraftAccount]', '[Draft_Heroes]']
            : ['[Name]', '[AccountID]', '[Character]', '[cLevel]'];
        foreach ($foreign as $identifier) {
            $check(strpos($sql, $identifier) === false,
                'The pages never address the identifier of the other authority: '.$identifier);
        }
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft character service checks in the " . $mode . " authority. Synthetic schema and configuration only; no database, HTTP or activation.\n";
