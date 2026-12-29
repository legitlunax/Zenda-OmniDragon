<?php
declare(strict_types=1);
/**
 * The player's character pages: one identifier owner and no fatal path.
 *
 * The page reads the character identifiers from the authority in force. An
 * activated draft owns them and refuses an identifier it did not review, and
 * a legacy installation keeps its profile identifiers. The identifier helper
 * of the character class takes the identifier it holds, so a mapping
 * constant name can never reach the SQL as a guessed column.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 *
 * The main mode submits the page action as well. The write that makes a
 * character the main character and the block check that guards it address
 * the identifiers of the authority in force, and a blocked character is
 * refused instead of written.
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
    foreach (['legacy', 'draft', 'incomplete', 'main'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated character page mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft character page checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft character page checks across four isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'incomplete', 'main'], true)) throw new RuntimeException('Unknown character page mode.');

function check_value($value): bool { return $value !== null && $value !== '' && $value !== false; }
function config($key, $return = false) { return $GLOBALS['characterPageConfig'][$key] ?? null; }
function custom($key) { return $GLOBALS['custom'][$key] ?? null; }
function lang($key, $return = false) { return $key; }
function isLoggedIn(): bool { return true; }
function redirect($type, $target): void { throw new RuntimeException('Unexpected redirect.'); }
function message($type, $text): void { $GLOBALS['characterPageMessages'][] = [$type, (string)$text]; echo '<p class="msg-'.htmlspecialchars((string)$type).'">'.htmlspecialchars((string)$text).'</p>'; }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="fixture">'; }
function csrf_validate(): bool { return true; }
function getPlayerClassAvatar($code = 0, $htmlImageTag = true, $tooltip = true, $cssClass = null): string {
    return '<img class="'.htmlspecialchars((string)$cssClass).'" data-class="'.htmlspecialchars((string)$code).'">';
}
function backend() { return $GLOBALS['characterPageBackend']; }
class Connection { public static function Database($logical) { return $GLOBALS['characterPageDb']; } }
class common { public function accountOnline($account) { return false; } }
require_once $root . '/includes/classes/class.account.php';

/** The mutation gate double: the legacy character mutations are available. */
final class CharacterPageServerModes
{
    public function supports(string $capability, ?string $id = null): bool
    {
        return $capability === 'legacy_character_mutations';
    }
}

final class CharacterPageBackend
{
    public function serverModes(): CharacterPageServerModes { return new CharacterPageServerModes(); }
}

/** A recording database double for the character page path. */
final class CharacterPageDatabase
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

$directory = sys_get_temp_dir() . '/omni-character-pages-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'password_max_len' => 10, 'username_max_len' => 10];

    // The synthetic schema carries the identifiers of the authority in force.
    // A page that addresses a guessed column therefore cannot read a row by
    // accident: the column it names either exists or the read fails.
    if ($mode === 'legacy' || $mode === 'main') {
        require $root . '/includes/config/kayito97k.tables.php';
        $characterTable = 'Character';
        $accountTable = 'AccountCharacter';
        $characterColumns = ['name' => 'Name', 'owner' => 'AccountID', 'class' => 'Class', 'level' => 'cLevel',
            'resets' => 'ResetCount', 'str' => 'Strength', 'agi' => 'Dexterity', 'vit' => 'Vitality', 'ene' => 'Energy',
            'ctl' => 'CtlCode'];
        $accountColumns = ['id' => 'Id', 'gameid1' => 'GameID1', 'gameidc' => 'GameIDC'];
    } else {
        $characterTable = 'Draft_Heroes';
        $accountTable = 'Draft_AccountCharacters';
        $characterColumns = ['name' => 'DraftHero', 'owner' => 'DraftAccount', 'class' => 'DraftClass',
            'level' => 'DraftLevel', 'resets' => 'DraftResets', 'str' => 'DraftStrength', 'agi' => 'DraftAgility',
            'vit' => 'DraftVitality', 'ene' => 'DraftEnergy', 'ctl' => 'DraftCtlCode'];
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
        $characterColumns['class'] => 16, $characterColumns['level'] => 120, $characterColumns['resets'] => 3,
        $characterColumns['str'] => 100, $characterColumns['agi'] => 200, $characterColumns['vit'] => 300,
        $characterColumns['ene'] => 400, $characterColumns['ctl'] => 0];
    $memory->executeOrFail('INSERT INTO '.$quote($characterTable).' ('.implode(',', array_map($quote, array_keys($characterValues)))
        .') VALUES ('.implode(',', array_fill(0, count($characterValues), '?')).')', array_values($characterValues));
    // The main mode starts with another main character, so the write of the
    // page action is observable in the rendered page.
    $accountValues = [$accountColumns['id'] => 'owner', $accountColumns['gameid1'] => 'Hero',
        $accountColumns['gameidc'] => $mode === 'main' ? 'Other' : 'Hero'];
    $memory->executeOrFail('INSERT INTO '.$quote($accountTable).' ('.implode(',', array_map($quote, array_keys($accountValues)))
        .') VALUES ('.implode(',', array_fill(0, count($accountValues), '?')).')', array_values($accountValues));
    $GLOBALS['characterPageDb'] = new CharacterPageDatabase($memory);

    if ($mode !== 'legacy' && $mode !== 'main') {
        // The activated draft publishes the identifiers the page reads.
        $mappings = ['_TBL_MI_' => 'Draft_Logins', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
            '_CLMN_MEMBID_' => 'DraftMemberId', '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnectStat',
            '_TBL_AC_' => 'Draft_AccountCharacters', '_CLMN_AC_ID_' => 'DraftAccountId', '_TBL_CHR_' => 'Draft_Heroes',
            '_CLMN_CHR_NAME_' => 'DraftHero', '_CLMN_CHR_ACCID_' => 'DraftAccount', '_CLMN_CHR_CLASS_' => 'DraftClass',
            '_CLMN_GAMEIDC_' => 'DraftGameIDC', '_CLMN_CHR_LVL_' => 'DraftLevel', '_CLMN_CHR_RSTS_' => 'DraftResets',
            '_CLMN_CHR_BLOCK_' => 'DraftCtlCode',
            '_CLMN_CHR_STAT_STR_' => 'DraftStrength', '_CLMN_CHR_STAT_AGI_' => 'DraftAgility',
            '_CLMN_CHR_STAT_VIT_' => 'DraftVitality', '_CLMN_CHR_STAT_ENE_' => 'DraftEnergy'];
        if ($mode === 'incomplete') unset($mappings['_CLMN_CHR_CLASS_']);
        $groups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_']],
            '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_']],
            '_TBL_AC_' => ['MuOnline', ['_CLMN_AC_ID_', '_CLMN_GAMEIDC_']],
            '_TBL_CHR_' => ['MuOnline', ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_', '_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_',
                '_CLMN_CHR_RSTS_', '_CLMN_CHR_BLOCK_', '_CLMN_CHR_STAT_STR_', '_CLMN_CHR_STAT_AGI_', '_CLMN_CHR_STAT_VIT_',
                '_CLMN_CHR_STAT_ENE_']]];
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

    $GLOBALS['characterPageConfig'] = $settings;
    $GLOBALS['custom'] = ['character_class' => [0 => ['Class 0'], 16 => ['Class 16']]];
    $GLOBALS['characterPageMessages'] = [];
    $GLOBALS['characterPageBackend'] = new CharacterPageBackend();
    $_SESSION = ['username' => 'owner'];
    $_GET = [];
    // The main mode submits the page action, so the write that makes a
    // character the main character is part of the rendered page.
    $_POST = $mode === 'main' ? ['submit' => 'submit', 'Character' => 'Hero'] : [];
    $_SERVER['REQUEST_METHOD'] = $mode === 'main' ? 'POST' : 'GET';
    ob_start();
    try { require $root . '/modules/usercp/characters.php'; }
    finally { $html = ob_get_clean(); }

    if ($mode === 'incomplete') {
        $messages = $GLOBALS['characterPageMessages'];
        $check(count($messages) === 1 && $messages[0][0] === 'error',
            'A draft that does not review a character column shows one clear error: '.json_encode($messages));
        $check(strpos($messages[0][1] ?? '', 'does not review the mapping: _CLMN_CHR_CLASS_') !== false,
            'The refusal names the identifier the draft did not review.');
        $check(strpos($html, 'Hero') === false, 'The page lists no character when the draft does not review its identifiers.');
    } else {
        $check($GLOBALS['characterPageMessages'] === [],
            'The character page raises no error: '.json_encode($GLOBALS['characterPageMessages']));
        $check(strpos($html, 'Hero') !== false, 'The character page lists the character of the account.');
        $check(strpos($html, '>120<') !== false, 'The character page shows the reviewed level.');
        $check(strpos($html, '>100<') !== false, 'The character page shows the reviewed strength.');
        $check(strpos($html, 'data-class="16"') !== false, 'The character page shows the reviewed class.');
        $check(strpos($html, '<td>3</td>') !== false, 'The character page shows the reviewed reset count.');
        $check(strpos($html, '>400<') !== false, 'The character page shows the reviewed energy.');
        $queries = $GLOBALS['characterPageDb']->queries;
        $sql = implode(' | ', $queries);
        $check(strpos($sql, '['.$characterTable.']') !== false, 'The character page addresses the table of the authority in force.');
        $check(strpos($sql, '[_TBL_CHR_]') === false, 'No mapping constant name reaches the SQL as an identifier.');
        $check(strpos($sql, '['.$accountTable.']') !== false, 'The character page addresses the account character table of the authority in force.');
        // The read addresses the name and the owner column of the authority
        // in force, and never the ones of the other authority, so a guessed
        // column cannot answer the page.
        $check(strpos($sql, '['.$characterColumns['name'].']') !== false,
            'The character page addresses the name column of the authority in force.');
        $check(strpos($sql, '['.$characterColumns['owner'].']') !== false,
            'The character page addresses the owner column of the authority in force.');
        $foreign = ($mode === 'legacy' || $mode === 'main')
            ? ['[DraftHero]', '[DraftAccount]', '[Draft_Heroes]']
            : ['[Name]', '[AccountID]', '[Character]', '[cLevel]'];
        foreach ($foreign as $identifier) {
            $check(strpos($sql, $identifier) === false,
                'The character page never addresses the identifier of the other authority: '.$identifier);
        }
        if ($mode === 'main') {
            $check(strpos($sql, 'UPDATE [AccountCharacter] SET [GameIDC] = ? WHERE [Id] = ?') !== false,
                'The main character write addresses the account character table of the authority in force.');
            $check(strpos($html, 'Main Character') !== false,
                'The page shows the chosen character as the main character.');
            // The block check that guards the character services addresses the
            // identifiers of the authority in force as well.
            $service = new Character();
            $service->setCharacter('Hero');
            $service->SetMainCharacter('owner', 'Hero');
            $guardSql = implode(' | ', $GLOBALS['characterPageDb']->queries);
            $check(strpos($guardSql, 'FROM [Character] WHERE [Name]=?') !== false,
                'The block check addresses the character table and the name column of the authority in force.');
            $check(strpos($guardSql, '[_TBL_CHR_]') === false && strpos($guardSql, '[_CLMN_CHR_NAME_]') === false,
                'No mapping constant name reaches the block check SQL.');
            // A blocked character is refused instead of written.
            $memory->executeOrFail('UPDATE '.$quote($characterTable).' SET '.$quote($characterColumns['ctl'])
                .' = 1 WHERE '.$quote($characterColumns['name']).' = ?', ['Hero']);
            $blocked = new Character();
            $blocked->setCharacter('Hero');
            $refusal = '';
            try { $blocked->SetMainCharacter('owner', 'Hero'); }
            catch (Exception $error) { $refusal = $error->getMessage(); }
            $check(strpos($refusal, 'character block') !== false,
                'A blocked character is refused by the character services: '.$refusal);
        }
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft character page checks in the " . $mode . " authority. Synthetic schema and configuration only; no database, HTTP or activation.\n";
