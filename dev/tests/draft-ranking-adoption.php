<?php
declare(strict_types=1);
/**
 * Ranking adoption: an activated draft owns the identifiers a generated
 * ranking preset addresses, and its reviewed domain views decide which native
 * fields exist. The discovery keeps the native event tables, because the
 * draft vocabulary has no name for them, and it keeps every alias the draft
 * is silent about.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Game\RankingPresets;

/** The ranking schema reads the active discovery mapping through the kernel. */
function backend()
{
    return new class {
        public function services(): self { return $this; }
        public function universalDb(): object {
            return new class {
                public function mapping(): array { return $GLOBALS['rankingDiscoveryMapping'] ?? []; }
            };
        }
    };
}

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

if ((string)($argv[1] ?? '') === '') {
    // Parent: every authority runs in its own process, because PHP constants
    // cannot be redefined.
    $failed = [];
    foreach (['legacy', 'draft', 'draft-partial', 'draft-silent'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated ranking adoption mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        ++$checks;
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    echo 'PASS: ' . $checks . " draft ranking adoption checks across four isolated authorities. Synthetic mapping and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'draft', 'draft-partial', 'draft-silent'], true)) {
    throw new RuntimeException('Unknown ranking adoption mode.');
}

// The capabilities are the same in every mode, so the fixture isolates the
// mapping decision and nothing else.
define('WEBENGINE_GAME_CAPABILITIES', ['gens' => true, 'master_progression' => true, 'leadership' => true,
    'modern_event_rankings' => true, 'event_weekly_scores' => true]);

// The vocabulary of the draft. Every value is the reviewed identifier the
// draft publishes for that constant.
$draftMapping = [
    '_TBL_CHR_' => 'Draft_Heroes',
    '_CLMN_CHR_NAME_' => 'DraftHero',
    '_CLMN_CHR_CLASS_' => 'DraftClass',
    '_CLMN_CHR_LVL_' => 'DraftLevel',
    '_CLMN_CHR_RSTS_' => 'DraftResets',
    '_CLMN_CHR_GRSTS_' => 'DraftGrandResets',
    '_CLMN_CHR_PK_KILLS_' => 'DraftKills',
    '_CLMN_CHR_PK_LEVEL_' => 'DraftPkLevel',
    '_CLMN_CHR_ZEN_' => 'DraftZen',
    '_CLMN_CHR_MAP_' => 'DraftMap',
    '_CLMN_CHR_STAT_STR_' => 'DraftStr',
    '_CLMN_CHR_STAT_AGI_' => 'DraftAgi',
    '_CLMN_CHR_STAT_VIT_' => 'DraftVit',
    '_CLMN_CHR_STAT_ENE_' => 'DraftEne',
    '_CLMN_CHR_STAT_CMD_' => 'DraftCmd',
    '_TBL_MASTERLVL_' => 'Draft_MasterLevels',
    '_CLMN_ML_LVL_' => 'DraftMasterLevel',
    '_TBL_GENS_' => 'Draft_Gens_Rank',
    '_CLMN_GENS_NAME_' => 'DraftGensName',
    '_CLMN_GENS_TYPE_' => 'DraftGensFamily',
    '_CLMN_GENS_POINT_' => 'DraftGensPoint',
    '_TBL_GUILD_' => 'Draft_Guilds',
    '_CLMN_GUILD_NAME_' => 'DraftGuildName',
    '_CLMN_GUILD_MASTER_' => 'DraftGuildMaster',
    '_CLMN_GUILD_SCORE_' => 'DraftGuildScore',
    '_CLMN_GUILD_LOGO_' => 'DraftGuildLogo',
    '_TBL_GUILDMEMB_' => 'Draft_GuildMembers',
    '_CLMN_GUILDMEMB_CHAR_' => 'DraftMemberChar',
    '_CLMN_GUILDMEMB_NAME_' => 'DraftMemberName',
];

if ($mode !== 'legacy') {
    $published = [];
    define('WEBENGINE_GAME_AUTHORITY', 'draft');
    define('WEBENGINE_GAME_CONNECTIONS', ['_TBL_CHR_' => 'MuOnline', '_TBL_MASTERLVL_' => 'MuOnline',
        '_TBL_GENS_' => 'MuOnline', '_TBL_GUILD_' => 'MuOnline', '_TBL_GUILDMEMB_' => 'MuOnline']);
    foreach ($draftMapping as $constant => $value) {
        // The draft reviews every column of the character table except the map
        // column, and it says nothing about the guild at all.
        if ($mode === 'draft-partial' && $constant === '_CLMN_CHR_MAP_') continue;
        if ($mode === 'draft-silent' && (strpos($constant, '_TBL_GUILD') === 0 || strpos($constant, '_CLMN_GUILD') === 0)) continue;
        define($constant, $value);
        $published[$constant] = $value;
    }
    define('WEBENGINE_GAME_MAPPINGS', $published);
}

// The discovery inference: other tables and other columns for every domain.
$discoveryColumns = [
    'character' => ['name' => 'DiscoveredHero', 'class' => 'DiscoveredClass', 'level' => 'DiscoveredLevel',
        'resets' => 'DiscoveredResets', 'grand_resets' => 'DiscoveredGrandResets', 'pk_kills' => 'DiscoveredKills',
        'pk_level' => 'DiscoveredPkLevel', 'zen' => 'DiscoveredZen', 'map_number' => 'DiscoveredMap',
        'strength' => 'DiscoveredStr', 'agility' => 'DiscoveredAgi', 'vitality' => 'DiscoveredVit',
        'energy' => 'DiscoveredEne', 'leadership' => 'DiscoveredCmd'],
    'master_level' => ['master_level' => 'DiscoveredMasterLevel'],
    'gens' => ['name' => 'DiscoveredGensName', 'type' => 'DiscoveredGensFamily', 'point' => 'DiscoveredGensPoint'],
    'guild' => ['name' => 'DiscoveredGuildName', 'master' => 'DiscoveredGuildMaster',
        'score' => 'DiscoveredGuildScore', 'logo' => 'DiscoveredGuildLogo'],
    'guild_member' => ['character_name' => 'DiscoveredMemberChar', 'guild_name' => 'DiscoveredMemberName'],
];
$discoveryTables = ['character' => 'Discovered_Heroes', 'master_level' => 'Discovered_MasterLevels',
    'gens' => 'Discovered_Gens_Rank', 'guild' => 'Discovered_Guilds', 'guild_member' => 'Discovered_GuildMembers'];
$discoveryConstants = [
    '_TBL_CHR_' => 'Discovered_Heroes',
    '_CLMN_CHR_NAME_' => 'DiscoveredHero', '_CLMN_CHR_CLASS_' => 'DiscoveredClass', '_CLMN_CHR_LVL_' => 'DiscoveredLevel',
    '_CLMN_CHR_RSTS_' => 'DiscoveredResets', '_CLMN_CHR_GRSTS_' => 'DiscoveredGrandResets',
    '_CLMN_CHR_PK_KILLS_' => 'DiscoveredKills', '_CLMN_CHR_PK_LEVEL_' => 'DiscoveredPkLevel',
    '_CLMN_CHR_ZEN_' => 'DiscoveredZen', '_CLMN_CHR_MAP_' => 'DiscoveredMap',
    '_CLMN_CHR_STAT_STR_' => 'DiscoveredStr', '_CLMN_CHR_STAT_AGI_' => 'DiscoveredAgi',
    '_CLMN_CHR_STAT_VIT_' => 'DiscoveredVit', '_CLMN_CHR_STAT_ENE_' => 'DiscoveredEne',
    '_CLMN_CHR_STAT_CMD_' => 'DiscoveredCmd',
    '_TBL_MASTERLVL_' => 'Discovered_MasterLevels', '_CLMN_ML_LVL_' => 'DiscoveredMasterLevel',
    '_TBL_GENS_' => 'Discovered_Gens_Rank', '_CLMN_GENS_TYPE_' => 'DiscoveredGensFamily',
    '_CLMN_GENS_POINT_' => 'DiscoveredGensPoint', '_CLMN_GENS_NAME_' => 'DiscoveredGensName',
    '_TBL_GUILD_' => 'Discovered_Guilds', '_CLMN_GUILD_NAME_' => 'DiscoveredGuildName',
    '_CLMN_GUILD_MASTER_' => 'DiscoveredGuildMaster', '_CLMN_GUILD_SCORE_' => 'DiscoveredGuildScore',
    '_CLMN_GUILD_LOGO_' => 'DiscoveredGuildLogo',
    '_TBL_GUILDMEMB_' => 'Discovered_GuildMembers', '_CLMN_GUILDMEMB_CHAR_' => 'DiscoveredMemberChar',
    '_CLMN_GUILDMEMB_NAME_' => 'DiscoveredMemberName',
];
$domains = [];
foreach ($discoveryColumns as $domain => $columns) {
    $measured = [];
    foreach ($columns as $role => $column) $measured[$role] = ['status' => 'matched', 'column' => $column, 'data_type' => 'int', 'max_length' => 4];
    $domains[$domain] = ['domain' => $domain, 'status' => 'matched', 'connection' => 'MuOnline',
        'table' => $discoveryTables[$domain], 'schema' => 'dbo', 'database' => 'FixtureGame',
        'confidence' => 1.0, 'source' => 'alias', 'columns' => $measured, 'alternatives' => []];
}
$GLOBALS['rankingDiscoveryMapping'] = [
    'domains' => $domains,
    'constants' => $discoveryConstants,
    'events' => ['bloodcastle' => ['event' => 'bloodcastle', 'connection' => 'MuOnline',
        'table' => 'RankingBloodCastle', 'schema' => 'dbo', 'database' => 'FixtureGame',
        'columns' => ['Name', 'Score', 'Score_semanal']]],
];

$presets = RankingPresets::definitions([], $GLOBALS['rankingDiscoveryMapping']);
$filters = RankingPresets::filters([]);

if ($mode === 'legacy') {
    $check(isset($presets['levels']), 'A legacy installation keeps the discovered level preset.');
    $check(strpos((string)$presets['levels']['from'], '[Discovered_Heroes]') !== false,
        'A legacy installation keeps the discovered character table.');
    $check(strpos((string)$presets['levels']['select'], '[DiscoveredHero]') !== false,
        'A legacy installation keeps the discovered character column.');
    $check(strpos((string)$presets['guilds']['from'], '[Discovered_Guilds]') !== false,
        'A legacy installation keeps the discovered guild table.');
    $check(strpos((string)$presets['bloodcastle']['from'], 'RankingBloodCastle') !== false,
        'A legacy installation keeps the discovered event table.');
    $check(isset($filters["C.[DiscoveredResets] > 0"]), 'A legacy installation keeps the discovered filter columns.');
} elseif ($mode === 'draft') {
    $check(isset($presets['levels']), 'The draft keeps the level preset.');
    $check(strpos((string)$presets['levels']['from'], '[Draft_Heroes]') !== false,
        'The draft owns the character table a generated preset addresses.');
    $check(strpos((string)$presets['levels']['select'], '[DraftHero]') !== false,
        'The draft owns the character column a generated preset addresses.');
    $check(strpos((string)$presets['levels']['from'], 'Discovered_') === false,
        'No discovered identifier survives in a drafted preset.');
    $check(strpos((string)$presets['guilds']['from'], '[Draft_Guilds]') !== false,
        'The draft owns the guild table a generated preset addresses.');
    $check(strpos((string)$presets['gens']['join'], '[Draft_Gens_Rank]') !== false,
        'The draft owns the Gens table a generated preset addresses.');
    $check(strpos((string)$presets['bloodcastle']['from'], 'RankingBloodCastle') !== false,
        'The native event table keeps the discovery answer, because the draft vocabulary has no name for it.');
    $check(strpos((string)$presets['bloodcastle']['join'], '[Draft_Heroes]') !== false,
        'The drafted character table joins the discovered event table.');
    $check(isset($presets['onlineplayers']) && strpos((string)$presets['onlineplayers']['from'], '[Draft_Heroes]') !== false,
        'The draft owns the online players preset.');
    $check(strpos((string)$presets['general']['join'], '[Draft_Guilds]') !== false,
        'The draft owns the guild join of the custom column preset.');
    $check(strpos((string)$presets['general']['join'], 'Discovered_') === false,
        'No discovered identifier survives in a drafted join.');
    $check(isset($filters["C.[DraftResets] > 0"]), 'The draft owns the filter columns.');
    $check(!isset($filters["C.[DiscoveredResets] > 0"]), 'No discovered filter column survives under the draft.');
} elseif ($mode === 'draft-partial') {
    $check(!isset($presets['levels']),
        'A preset that names a column the draft does not review is not offered.');
    $check(isset($presets['wealth']),
        'A preset that names only reviewed columns is still offered.');
    $check(strpos((string)$presets['wealth']['from'], '[Draft_Heroes]') !== false,
        'A partially reviewed domain still uses the reviewed table.');
    $check(!isset($filters['C.[DiscoveredMap] > 0']),
        'An unreviewed column is not offered as a filter.');
} elseif ($mode === 'draft-silent') {
    $check(strpos((string)$presets['levels']['from'], '[Draft_Heroes]') !== false,
        'The draft owns the character table a generated preset addresses.');
    $check(strpos((string)$presets['guilds']['from'], '[Discovered_Guilds]') !== false,
        'A domain the draft does not name keeps the discovered table.');
    $check(strpos((string)$presets['guilds']['select'], '[DiscoveredGuildName]') !== false,
        'A domain the draft does not name keeps the discovered column.');
}

echo 'PASS: ' . $checks . " ranking adoption checks in the " . $mode . " authority. Synthetic mapping and no database.\n";
