<?php
declare(strict_types=1);
/**
 * The public profile: the identifiers of the authority in force.
 *
 * The player profile and the guild profile publish a character and a guild
 * of a real deployment. An activated draft owns their identifiers and
 * refuses one it did not review, and a legacy installation keeps its
 * profile identifiers. A column the profile states is refused when it
 * cannot be read, because a profile that reports a level it never read
 * states something false about a real character. A column the profile only
 * adds as a detail is absent instead of guessed.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';
require_once $root . '/includes/classes/class.validator.php';
require_once $root . '/includes/classes/class.common.php';
require_once $root . '/includes/classes/class.character.php';
require_once $root . '/includes/classes/class.profiles.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

if ((string)($argv[1] ?? '') === '') {
    $failed = [];
    foreach (['legacy', 'premaster', 'draft', 'incomplete', 'incomplete_guild', 'no_cache'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated public profile mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        if (!preg_match('/PASS: (\d+) draft public profile checks/', $output, $reported)) {
            $failed[] = $child . ': the mode did not report its checks.';
            continue;
        }
        $checks += (int)$reported[1];
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft public profile checks across six isolated modes. Synthetic schema and configuration only; no database, HTTP or activation.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'premaster', 'draft', 'incomplete', 'incomplete_guild', 'no_cache'], true)) throw new RuntimeException('Unknown public profile mode.');

function config($key, $return = false) { return $GLOBALS['profileConfig'][$key] ?? null; }
function check_value($value) { return $value !== null && $value !== '' && $value !== false; }
function lang($key, $return = false) { return $key; }
function custom($key) { return $GLOBALS['profileCustom'][$key] ?? null; }
class Connection { public static function Database($logical) { return $GLOBALS['profileDb']; } }

/** A recording database double for the public profile. */
final class ProfileDatabase
{
    public dB $memory;
    public array $queries = [];
    public function __construct(dB $memory) { $this->memory = $memory; }
    private function sql(string $sql): string
    {
        $this->queries[] = $sql;
        $sql = preg_replace('/^SELECT TOP [0-9]+ /i', 'SELECT ', $sql);
        // The synthetic schema stores the emblem as text: SQLite has no CONVERT().
        return preg_replace('/CONVERT\(varchar\(max\), \[?([A-Za-z0-9_]+)\]?, 2\)/i', '[$1]', $sql);
    }
    public function query_fetch($sql, $params = []) { $rows = $this->memory->fetchAllOrFail($this->sql($sql), $params); return $rows ?: null; }
    public function query_fetch_single($sql, $params = []) { return $this->memory->fetchOneOrFail($this->sql($sql), $params); }
    public function query($sql, $params = []) { return $this->memory->executeOrFail($this->sql($sql), $params) >= 0; }
}

// The identifiers of the authority in force, and the groups that own them.
$characterColumns = ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_', '_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_', '_CLMN_CHR_STAT_STR_',
    '_CLMN_CHR_STAT_AGI_', '_CLMN_CHR_STAT_VIT_', '_CLMN_CHR_STAT_ENE_', '_CLMN_CHR_STAT_CMD_', '_CLMN_CHR_PK_KILLS_',
    '_CLMN_CHR_MAP_', '_CLMN_CHR_MAP_X_', '_CLMN_CHR_MAP_Y_', '_CLMN_CHR_ZEN_', '_CLMN_CHR_INV_', '_CLMN_CHR_RSTS_',
    '_CLMN_CHR_GRSTS_'];
$guildColumns = ['_CLMN_GUILD_NAME_', '_CLMN_GUILD_LOGO_', '_CLMN_GUILD_SCORE_', '_CLMN_GUILD_MASTER_', '_CLMN_GUILD_NOTICE_',
    '_CLMN_GUILD_UNION_'];
$memberColumns = ['_CLMN_GUILDMEMB_CHAR_', '_CLMN_GUILDMEMB_NAME_', '_CLMN_GUILDMEMB_STATUS_'];
$draftMap = ['_TBL_MI_' => 'Draft_Logins', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
    '_CLMN_MEMBID_' => 'DraftMemberId', '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnectStat',
    '_CLMN_MS_MEMBID_' => 'DraftStatusAccount', '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero',
    '_CLMN_CHR_ACCID_' => 'DraftOwner', '_CLMN_CHR_CLASS_' => 'DraftClass', '_CLMN_CHR_LVL_' => 'DraftLevel',
    '_CLMN_CHR_STAT_STR_' => 'DraftStrength', '_CLMN_CHR_STAT_AGI_' => 'DraftAgility', '_CLMN_CHR_STAT_VIT_' => 'DraftVitality',
    '_CLMN_CHR_STAT_ENE_' => 'DraftEnergy', '_CLMN_CHR_STAT_CMD_' => 'DraftLeadership', '_CLMN_CHR_PK_KILLS_' => 'DraftKillCount',
    '_CLMN_CHR_MAP_' => 'DraftMap', '_CLMN_CHR_MAP_X_' => 'DraftMapX', '_CLMN_CHR_MAP_Y_' => 'DraftMapY',
    '_CLMN_CHR_ZEN_' => 'DraftMoney', '_CLMN_CHR_INV_' => 'DraftInventory', '_CLMN_CHR_RSTS_' => 'DraftResets',
    '_CLMN_CHR_GRSTS_' => 'DraftGrandResets', '_TBL_GUILD_' => 'Draft_Guilds', '_CLMN_GUILD_NAME_' => 'DraftGuildName',
    '_CLMN_GUILD_LOGO_' => 'DraftGuildMark', '_CLMN_GUILD_SCORE_' => 'DraftGuildScore', '_CLMN_GUILD_MASTER_' => 'DraftGuildMaster',
    '_CLMN_GUILD_NOTICE_' => 'DraftGuildNotice', '_CLMN_GUILD_UNION_' => 'DraftGuildUnion', '_TBL_GUILDMEMB_' => 'Draft_GuildMembers',
    '_CLMN_GUILDMEMB_CHAR_' => 'DraftMemberCharacter', '_CLMN_GUILDMEMB_NAME_' => 'DraftMemberGuild',
    '_CLMN_GUILDMEMB_STATUS_' => 'DraftMemberStatus'];
$draftGroups = ['_TBL_MI_' => ['Me_MuOnline', ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_']],
    '_TBL_MS_' => ['Me_MuOnline', ['_CLMN_CONNSTAT_', '_CLMN_MS_MEMBID_']],
    '_TBL_CHR_' => ['MuOnline', $characterColumns],
    '_TBL_GUILD_' => ['MuOnline', $guildColumns],
    '_TBL_GUILDMEMB_' => ['MuOnline', $memberColumns]];
$legacyConstants = array_merge(['_TBL_CHR_', '_TBL_MS_', '_CLMN_CONNSTAT_', '_CLMN_MS_MEMBID_', '_TBL_GUILD_', '_TBL_GUILDMEMB_',
    '_TBL_MASTERLVL_', '_CLMN_ML_NAME_', '_CLMN_ML_LVL_'], $characterColumns, $guildColumns, $memberColumns);

$directory = sys_get_temp_dir() . '/omni-public-profile-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
mkdir($directory . '/profiles', 0700);
// The no_cache mode never creates the profile cache directories, so the
// profile proves that the cache is an optimisation and never a requirement.
if ($mode !== 'no_cache') {
    mkdir($directory . '/profiles/players', 0700);
    mkdir($directory . '/profiles/guilds', 0700);
}
define('__PATH_CACHE__', $directory . '/');
try {
    $settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
        'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
        'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
        'SQL_PASSWORD_ENCRYPTION' => 'none', 'SQL_ENABLE_MD5' => false, 'SQL_SHA256_SALT' => '',
        'server_files' => 'xteam', 'error_reporting' => false,
        'username_max_len' => 10, 'password_max_len' => 10];
    $GLOBALS['profileConfig'] = $settings;
    $GLOBALS['profileCustom'] = ['character_class' => [0 => ['Class 0'], 16 => ['Class 16']]];

    // The identifiers of the authority in force. A legacy installation
    // keeps its profile identifiers, and an activated draft publishes its
    // own reviewed ones.
    $map = [];
    if ($mode === 'legacy' || $mode === 'premaster') {
        require $root . '/includes/config/' . ($mode === 'legacy' ? 'xteam' : 'kayito97k') . '.tables.php';
        foreach ($legacyConstants as $constant) if (defined($constant)) $map[$constant] = constant($constant);
    } else {
        $map = $draftMap;
        // The incomplete mode leaves out the class the player profile
        // states, so its refusal can be observed.
        if ($mode === 'incomplete') unset($map['_CLMN_CHR_CLASS_']);
        // The incomplete guild mode leaves out the whole guild group, so
        // the guild profile has no subject to publish.
        if ($mode === 'incomplete_guild') {
            unset($map['_TBL_GUILD_']);
            foreach ($guildColumns as $constant) unset($map[$constant]);
        }
    }

    // The synthetic schema carries the identifiers of the authority in
    // force, so a read that addresses a guessed column cannot find a row
    // by accident: the column it names either exists or the read fails.
    $memory = dB::fromPdo(new PDO('sqlite::memory:'));
    $quote = static function (string $name): string { return '['.$name.']'; };
    $create = static function (string $table, array $columns) use ($memory, $quote): void {
        $definition = [];
        foreach ($columns as $column => $type) $definition[] = $quote($column).' '.$type;
        $memory->executeOrFail('CREATE TABLE '.$quote($table).' ('.implode(', ', $definition).')');
    };
    $insert = static function (string $table, array $values) use ($memory, $quote): void {
        $memory->executeOrFail('INSERT INTO '.$quote($table).' ('.implode(',', array_map($quote, array_keys($values)))
            .') VALUES ('.implode(',', array_fill(0, count($values), '?')).')', array_values($values));
    };
    $text = static function (string $constant) use ($map): ?string { return $map[$constant] ?? null; };

    $characterTable = $text('_TBL_CHR_');
    $characterDefinition = ['name' => 'TEXT', 'account' => 'TEXT', 'class' => 'INTEGER', 'level' => 'INTEGER',
        'strength' => 'INTEGER', 'agility' => 'INTEGER', 'vitality' => 'INTEGER', 'energy' => 'INTEGER',
        'leadership' => 'INTEGER', 'pk_kills' => 'INTEGER', 'map' => 'INTEGER', 'map_x' => 'INTEGER',
        'map_y' => 'INTEGER', 'zen' => 'INTEGER', 'inventory' => 'TEXT', 'resets' => 'INTEGER',
        'grand_resets' => 'INTEGER'];
    $characterRoles = ['name' => '_CLMN_CHR_NAME_', 'account' => '_CLMN_CHR_ACCID_', 'class' => '_CLMN_CHR_CLASS_',
        'level' => '_CLMN_CHR_LVL_', 'strength' => '_CLMN_CHR_STAT_STR_', 'agility' => '_CLMN_CHR_STAT_AGI_',
        'vitality' => '_CLMN_CHR_STAT_VIT_', 'energy' => '_CLMN_CHR_STAT_ENE_', 'leadership' => '_CLMN_CHR_STAT_CMD_',
        'pk_kills' => '_CLMN_CHR_PK_KILLS_', 'map' => '_CLMN_CHR_MAP_', 'map_x' => '_CLMN_CHR_MAP_X_',
        'map_y' => '_CLMN_CHR_MAP_Y_', 'zen' => '_CLMN_CHR_ZEN_', 'inventory' => '_CLMN_CHR_INV_',
        'resets' => '_CLMN_CHR_RSTS_', 'grand_resets' => '_CLMN_CHR_GRSTS_'];
    $characterValues = ['name' => 'Hero', 'account' => 'owner', 'class' => 16, 'level' => 120, 'strength' => 100,
        'agility' => 200, 'vitality' => 300, 'energy' => 400, 'leadership' => 50, 'pk_kills' => 12, 'map' => 7,
        'map_x' => 125, 'map_y' => 125, 'zen' => 5000, 'inventory' => '0xABCDEF0123', 'resets' => 3, 'grand_resets' => 1];
    $character = [];
    foreach ($characterRoles as $role => $constant) {
        $column = $text($constant);
        if ($column === null) continue;
        $character[$column] = $characterDefinition[$role];
    }
    $create($characterTable, $character);
    $row = [];
    foreach ($characterRoles as $role => $constant) {
        $column = $text($constant);
        if ($column === null) continue;
        $row[$column] = $characterValues[$role];
    }
    $insert($characterTable, $row);

    $statusTable = $text('_TBL_MS_');
    $status = [];
    if ($text('_CLMN_CONNSTAT_') !== null) $status[$text('_CLMN_CONNSTAT_')] = 'INTEGER';
    if ($text('_CLMN_MS_MEMBID_') !== null) $status[$text('_CLMN_MS_MEMBID_')] = 'TEXT';
    $create($statusTable, $status);
    $statusRow = [];
    if ($text('_CLMN_CONNSTAT_') !== null) $statusRow[$text('_CLMN_CONNSTAT_')] = 0;
    if ($text('_CLMN_MS_MEMBID_') !== null) $statusRow[$text('_CLMN_MS_MEMBID_')] = 'owner';
    $insert($statusTable, $statusRow);

    $guildTable = $text('_TBL_GUILD_');
    $memberTable = $text('_TBL_GUILDMEMB_');
    $emblem = str_repeat('ab', 32);
    if ($guildTable !== null) {
        $guild = [];
        foreach (['name' => '_CLMN_GUILD_NAME_', 'logo' => '_CLMN_GUILD_LOGO_', 'score' => '_CLMN_GUILD_SCORE_',
            'master' => '_CLMN_GUILD_MASTER_', 'notice' => '_CLMN_GUILD_NOTICE_', 'union' => '_CLMN_GUILD_UNION_'] as $role => $constant) {
            $column = $text($constant);
            if ($column === null) continue;
            $guild[$column] = in_array($role, ['name', 'logo', 'master', 'notice', 'union'], true) ? 'TEXT' : 'INTEGER';
        }
        $create($guildTable, $guild);
        $guildRow = [];
        foreach (['name' => '_CLMN_GUILD_NAME_', 'logo' => '_CLMN_GUILD_LOGO_', 'score' => '_CLMN_GUILD_SCORE_',
            'master' => '_CLMN_GUILD_MASTER_', 'notice' => '_CLMN_GUILD_NOTICE_', 'union' => '_CLMN_GUILD_UNION_'] as $role => $constant) {
            $column = $text($constant);
            if ($column === null) continue;
            $guildRow[$column] = ['name' => 'Raiders', 'logo' => $emblem, 'score' => 250, 'master' => 'Hero',
                'notice' => 'Welcome to the guild', 'union' => 'Alliance'][$role];
        }
        $insert($guildTable, $guildRow);
        $rival = [];
        foreach ($guildRow as $column => $value) $rival[$column] = $column === $text('_CLMN_GUILD_NAME_') ? 'Rivals' : $value;
        $insert($guildTable, $rival);
    }
    $memberRoles = ['_CLMN_GUILDMEMB_CHAR_', '_CLMN_GUILDMEMB_NAME_', '_CLMN_GUILDMEMB_STATUS_'];
    $member = [];
    foreach ($memberRoles as $position => $constant) {
        $column = $text($constant);
        if ($column === null) continue;
        $member[$column] = $position === 2 ? 'INTEGER' : 'TEXT';
    }
    $create($memberTable, $member);
    foreach ([['Hero', 'Raiders', 128], ['Friend', 'Raiders', 0]] as $entry) {
        $memberRow = [];
        foreach ($memberRoles as $position => $constant) {
            $column = $text($constant);
            if ($column === null) continue;
            $memberRow[$column] = $entry[$position];
        }
        $insert($memberTable, $memberRow);
    }
    $GLOBALS['profileDb'] = new ProfileDatabase($memory);

    if ($mode !== 'legacy' && $mode !== 'premaster') {
        // The activated draft publishes the identifiers the profile reads.
        $catalog = [];
        foreach ($draftGroups as $table => $group) {
            if (!isset($map[$table])) continue;
            $groupColumns = [];
            foreach ($group[1] as $key) if (isset($map[$key])) $groupColumns[$key] = ['label' => $key];
            $catalog[$table] = ['label' => $table, 'connection' => $group[0], 'table' => ['key' => $table], 'columns' => $groupColumns];
        }
        $capabilities = ['resets' => true, 'master_progression' => true, 'guild_unions' => true, 'leadership' => true];
        $contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $map, 'catalog' => $catalog,
            'adapter' => ['name' => 'Reviewed standalone contract', 'commerce_family' => 'unconfigured', 'capabilities' => $capabilities],
            'content' => [], 'capabilities' => $capabilities, 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];
        $repository = new Repository($directory);
        $repository->save('webengine', array_replace($settings, ['game_autodraft' => ['active' => $contract]]));
        (new AutoDraftRuntime($repository))->load();
    }

    // The master level is a detail of the profile: a deployment without a
    // reviewed master level table publishes none.
    $masterLevel = 0;
    $masterTable = $text('_TBL_MASTERLVL_');
    $masterLevelColumn = $text('_CLMN_ML_LVL_');
    if ($masterTable !== null && $masterLevelColumn !== null && $masterTable !== $characterTable) {
        $master = [];
        if ($text('_CLMN_ML_NAME_') !== null) $master[$text('_CLMN_ML_NAME_')] = 'TEXT';
        if ($masterLevelColumn !== null) $master[$masterLevelColumn] = 'INTEGER';
        $create($masterTable, $master);
        $masterRow = [];
        if ($text('_CLMN_ML_NAME_') !== null) $masterRow[$text('_CLMN_ML_NAME_')] = 'Hero';
        if ($masterLevelColumn !== null) $masterRow[$masterLevelColumn] = 55;
        $insert($masterTable, $masterRow);
        $masterLevel = 55;
    }

    $profiles = new weProfiles();
    $profiles->setType('player');
    $profiles->setRequest('Hero');
    $player = null;
    $playerError = '';
    try { $player = $profiles->data(); }
    catch (\Exception $error) { $playerError = $error->getMessage(); }

    $guilds = new weProfiles();
    $guilds->setType('guild');
    $guilds->setRequest('Raiders');
    $guild = null;
    $guildError = '';
    try { $guild = $guilds->data(); }
    catch (\Exception $error) { $guildError = $error->getMessage(); }

    $sql = implode(' | ', $GLOBALS['profileDb']->queries);

    if ($mode === 'incomplete') {
        // The player profile refuses the class the draft did not review,
        // and the guild profile still publishes its guild.
        $check($player === null, 'The player profile publishes nothing when the draft did not review its class.');
        $check(strpos($playerError, 'does not review the mapping: _CLMN_CHR_CLASS_') !== false,
            'The refusal names the identifier the draft did not review: ' . $playerError);
        $check($guildError === '', 'The guild profile still answers: ' . $guildError);
        $check(is_array($guild) && $guild[1] === 'Raiders', 'The guild profile publishes the guild of the draft.');
    } elseif ($mode === 'incomplete_guild') {
        // The guild profile refuses the guild table the draft did not
        // review, and the player profile still publishes its character.
        $check($guild === null, 'The guild profile publishes nothing when the draft did not review the guild table.');
        $check(strpos($guildError, 'does not review the mapping: _TBL_GUILD_') !== false,
            'The refusal names the identifier the draft did not review: ' . $guildError);
        $check($playerError === '', 'The player profile still answers: ' . $playerError);
        $check(is_array($player) && $player[1] === 'Hero', 'The player profile publishes the character of the draft.');
    } elseif ($mode === 'no_cache') {
        // The cache directory was never created. The profile is an
        // optimisation, so the page still publishes the character, and the
        // directory is created on demand.
        $check($playerError === '', 'The player profile raises no error without a cache directory: ' . $playerError);
        $check(is_array($player) && $player[1] === 'Hero', 'The player profile publishes its character without a cache directory.');
        $check($guildError === '', 'The guild profile raises no error without a cache directory: ' . $guildError);
        $check(is_array($guild) && $guild[1] === 'Raiders', 'The guild profile publishes its guild without a cache directory.');
        $check(is_dir($directory . '/profiles/players'), 'The player cache directory is created on demand.');
        $check(is_dir($directory . '/profiles/guilds'), 'The guild cache directory is created on demand.');
    } else {
        $check($playerError === '', 'The player profile raises no error: ' . $playerError);
        $check($guildError === '', 'The guild profile raises no error: ' . $guildError);
        $check(is_array($player), 'The player profile publishes its character.');
        $check(count($player) === 20, 'The player profile keeps its published shape.');
        $check($player[1] === 'Hero', 'The player profile publishes the name of the character.');
        $check((int)$player[2] === 16, 'The player profile publishes the class of the character.');
        $check((int)$player[3] === 120, 'The player profile publishes the level of the character.');
        $check((int)$player[4] === 3, 'The player profile publishes the reset count of the character.');
        $check((int)$player[5] === 100, 'The player profile publishes the strength of the character.');
        $check((int)$player[6] === 200, 'The player profile publishes the dexterity of the character.');
        $check((int)$player[7] === 300, 'The player profile publishes the vitality of the character.');
        $check((int)$player[8] === 400, 'The player profile publishes the energy of the character.');
        $check((int)$player[9] === ($text('_CLMN_CHR_STAT_CMD_') === null ? 0 : 50),
            'The player profile publishes the leadership the authority in force reviewed.');
        $check((int)$player[10] === 12, 'The player profile publishes the kill count of the character.');
        $check((int)$player[11] === 1, 'The player profile publishes the grand reset count of the character.');
        $check($player[12] === 'Raiders', 'The player profile publishes the guild of the character.');
        $check((int)$player[13] === 0, 'The player profile publishes the offline status of the character.');
        $check((int)$player[14] === $masterLevel, 'The player profile publishes the master level of the authority in force.');
        $check((int)$player[15] === 5000, 'The player profile publishes the zen of the character.');
        $check((int)$player[16] === 7, 'The player profile publishes the map of the character.');
        $check((int)$player[17] === 125, 'The player profile publishes the map position of the character.');
        $check((int)$player[18] === 125, 'The player profile publishes the map position of the character.');
        $check($player[19] === 'ABCDEF0123', 'The player profile publishes the inventory of the character without its prefix.');
        $check(is_array($guild), 'The guild profile publishes its guild.');
        $check(count($guild) === 8, 'The guild profile keeps its published shape.');
        $check($guild[1] === 'Raiders', 'The guild profile publishes the name of the guild.');
        $check($guild[2] === $emblem, 'The guild profile publishes the emblem of the guild.');
        $check((int)$guild[3] === 250, 'The guild profile publishes the score of the guild.');
        $check($guild[4] === 'Hero', 'The guild profile publishes the master of the guild.');
        $check($guild[5] === 'Welcome to the guild', 'The guild profile publishes the notice of the guild.');
        $check($guild[6] === 'Hero-128,Friend-0', 'The guild profile publishes the members of the guild.');
        if ($text('_CLMN_GUILD_UNION_') === null) {
            $check($guild[7] === '', 'A deployment without a reviewed alliance column publishes no alliance.');
        } else {
            $check(strpos((string)$guild[7], 'Rivals') !== false, 'The guild profile publishes the alliance of the guild.');
        }
        // The reads address the identifiers of the authority in force.
        $check(strpos($sql, '[' . $characterTable . ']') !== false, 'The profile addresses the character table of the authority in force.');
        $check(strpos($sql, '[' . $guildTable . ']') !== false, 'The profile addresses the guild table of the authority in force.');
        $check(strpos($sql, '[' . $memberTable . ']') !== false, 'The profile addresses the guild member table of the authority in force.');
        $check(strpos($sql, '[_TBL_CHR_]') === false && strpos($sql, '[_CLMN_CHR_NAME_]') === false,
            'No mapping constant name reaches the SQL as an identifier.');
        $foreign = ($mode === 'legacy' || $mode === 'premaster')
            ? ['[Draft_Heroes]', '[DraftHero]', '[DraftClass]', '[DraftLevel]', '[DraftStrength]', '[Draft_Guilds]',
                '[DraftGuildName]', '[Draft_GuildMembers]', '[DraftMemberCharacter]', '[Draft_Status]', '[DraftConnectStat]']
            : ['[Character]', '[Name]', '[Class]', '[cLevel]', '[Strength]', '[Dexterity]', '[Guild]', '[G_Name]',
                '[G_Score]', '[G_Master]', '[G_Notice]', '[GuildMember]', '[MEMB_STAT]', '[ConnectStat]', '[memb___id]'];
        foreach ($foreign as $identifier) {
            $check(strpos($sql, $identifier) === false,
                'The profile never addresses the identifier of the other authority: ' . $identifier);
        }
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) {
        if (is_dir($file)) { foreach (glob($file . '/*') ?: [] as $nested) @unlink($nested); @rmdir($file); continue; }
        @unlink($file);
    }
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft public profile checks in the " . $mode . " authority. Synthetic schema and configuration only; no database, HTTP or activation.\n";
