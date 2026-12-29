<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\GuildSchemaAdapter;

/**
 * Unit tests for GuildSchemaAdapter across DarksTeam (97d), Kayito97k (97k),
 * and Modern (Season 6 / Season 21) database schemas.
 */
return static function(callable $check, callable $throws): void {
    // -------------------------------------------------------------
    // Test Case 1: DarksTeam 97d Classic
    // -------------------------------------------------------------
    $darksTeamAdapter = new GuildSchemaAdapter(
        ['Number', 'G_Name', 'G_Mark', 'G_Score', 'G_Master', 'G_Count', 'G_Notice'],
        ['Name', 'G_Name', 'G_Level'],
        ['Name', 'AccountID', 'cLevel', 'Class', 'Resets', 'GrandResets']
    );

    $check(!$darksTeamAdapter->hasStatus(), 'DarksTeam: detects absence of G_Status');
    $check($darksTeamAdapter->hasLevel(), 'DarksTeam: detects presence of G_Level');
    $check(!$darksTeamAdapter->hasUnion(), 'DarksTeam: detects absence of G_Union');
    $check(!$darksTeamAdapter->hasRival(), 'DarksTeam: detects absence of G_Rival');
    $check($darksTeamAdapter->hasGuildCount(), 'DarksTeam: detects presence of G_Count');
    $check(!$darksTeamAdapter->hasMemberCount(), 'DarksTeam: detects absence of MemberCount');
    $check(!$darksTeamAdapter->hasResetCount(), 'DarksTeam: detects absence of ResetCount');
    $check($darksTeamAdapter->hasResets(), 'DarksTeam: detects presence of Resets');
    $check($darksTeamAdapter->hasGrandResets(), 'DarksTeam: detects presence of GrandResets');

    $statusSelect = $darksTeamAdapter->memberStatusSelect('m');
    $check(strpos($statusSelect, 'CASE WHEN m.G_Level = 1 THEN 128 ELSE 0 END') !== false, 'DarksTeam: projects G_Level into uniform G_Status expression');

    $resetSelect = $darksTeamAdapter->characterResetSelect('c');
    $check(strpos($resetSelect, 'c.Resets AS ResetCount') !== false, 'DarksTeam: projects Resets into ResetCount alias');

    $sql = $darksTeamAdapter->buildRosterQuery();
    $check(strpos($sql, 'm.Name') !== false, 'DarksTeam roster includes m.Name');
    $check(strpos($sql, 'G_Level = 1') !== false, 'DarksTeam roster includes G_Level projection');
    $check(strpos($sql, 'c.Resets AS ResetCount') !== false, 'DarksTeam roster includes Resets AS ResetCount');
    $check(strpos($sql, 'm.G_Status') === false, 'DarksTeam roster excludes m.G_Status column');
    $check(strpos($sql, 'c.ResetCount') === false, 'DarksTeam roster excludes raw c.ResetCount column');

    $insertMaster = $darksTeamAdapter->buildMemberInsert('Hero', 'Knights', true);
    $check(in_array('G_Level', $insertMaster['columns'], true), 'DarksTeam insert includes G_Level');
    $check(!in_array('G_Status', $insertMaster['columns'], true), 'DarksTeam insert excludes G_Status');
    $check($insertMaster['params'] === ['Hero', 'Knights', 1], 'DarksTeam master insert binds G_Level=1');

    $insertMember = $darksTeamAdapter->buildMemberInsert('Novice', 'Knights', false);
    $check($insertMember['params'] === ['Novice', 'Knights', 0], 'DarksTeam member insert binds G_Level=0');

    $guildInsert = $darksTeamAdapter->buildGuildInsert('Knights', 'Hero', str_repeat('AA', 32));
    $check(in_array('G_Count', $guildInsert['columns'], true), 'DarksTeam guild insert includes G_Count');
    $check(!in_array('MemberCount', $guildInsert['columns'], true), 'DarksTeam guild insert excludes MemberCount');
    $check(!in_array('G_Union', $guildInsert['columns'], true), 'DarksTeam guild insert excludes G_Union');
    $check(!in_array('G_Rival', $guildInsert['columns'], true), 'DarksTeam guild insert excludes G_Rival');

    $sync = $darksTeamAdapter->buildSyncCount('Knights', 10);
    $check(strpos($sync['sql'], 'G_Count = (SELECT COUNT(*)') !== false, 'DarksTeam sync updates G_Count');
    $check(strpos($sync['sql'], 'MemberCount') === false, 'DarksTeam sync excludes MemberCount');
    $check($sync['params'] === ['Knights', 10], 'DarksTeam sync binds correct parameters');

    // -------------------------------------------------------------
    // Test Case 2: Kayito97k Classic
    // -------------------------------------------------------------
    $kayitoAdapter = new GuildSchemaAdapter(
        ['Number', 'G_Name', 'G_Mark', 'G_Score', 'G_Master', 'G_Notice'],
        ['Name', 'G_Name', 'G_Status'],
        ['Name', 'AccountID', 'cLevel', 'Class', 'ResetCount']
    );

    $check($kayitoAdapter->hasStatus(), 'Kayito97k: detects G_Status');
    $check(!$kayitoAdapter->hasLevel(), 'Kayito97k: detects absence of G_Level');
    $check(!$kayitoAdapter->hasGuildCount(), 'Kayito97k: detects absence of G_Count');
    $check(!$kayitoAdapter->hasMemberCount(), 'Kayito97k: detects absence of MemberCount');

    $kayitoSync = $kayitoAdapter->buildSyncCount('Legends', 5);
    $check($kayitoSync['sql'] === '', 'Kayito97k: sync count returns empty without SQL error');
    $check($kayitoSync['params'] === [], 'Kayito97k: sync count params are empty');

    $kayitoMaster = $kayitoAdapter->buildMemberInsert('Leader', 'Legends', true);
    $check(in_array('G_Status', $kayitoMaster['columns'], true), 'Kayito97k insert includes G_Status');
    $check(!in_array('G_Level', $kayitoMaster['columns'], true), 'Kayito97k insert excludes G_Level');
    $check($kayitoMaster['params'] === ['Leader', 'Legends', 128], 'Kayito97k master binds G_Status=128');

    $kayitoRoster = $kayitoAdapter->buildRosterQuery();
    $check(strpos($kayitoRoster, 'm.G_Status') !== false, 'Kayito97k roster uses native G_Status');
    $check(strpos($kayitoRoster, 'c.ResetCount') !== false, 'Kayito97k roster uses native ResetCount');

    // -------------------------------------------------------------
    // Test Case 3: Modern Season 6+ / Season 21
    // -------------------------------------------------------------
    $modernAdapter = new GuildSchemaAdapter(
        ['G_Name', 'G_Mark', 'G_Score', 'G_Master', 'G_Count', 'G_Notice', 'Number', 'G_Type', 'G_Rival', 'G_Union', 'MemberCount', 'GuildPoint'],
        ['Name', 'G_Name', 'G_Level', 'G_Status', 'Devote'],
        ['Name', 'AccountID', 'cLevel', 'Class', 'ResetCount', 'MasterResetCount']
    );

    $check($modernAdapter->hasStatus(), 'Modern: detects G_Status');
    $check($modernAdapter->hasLevel(), 'Modern: detects G_Level');
    $check($modernAdapter->hasUnion(), 'Modern: detects G_Union');
    $check($modernAdapter->hasRival(), 'Modern: detects G_Rival');
    $check($modernAdapter->hasGuildCount(), 'Modern: detects G_Count');
    $check($modernAdapter->hasMemberCount(), 'Modern: detects MemberCount');
    $check($modernAdapter->hasGuildPoint(), 'Modern: detects GuildPoint');
    $check($modernAdapter->hasDevote(), 'Modern: detects Devote');

    $modernMaster = $modernAdapter->buildMemberInsert('Overlord', 'Empire', true);
    $check(in_array('G_Level', $modernMaster['columns'], true), 'Modern insert has G_Level');
    $check(in_array('G_Status', $modernMaster['columns'], true), 'Modern insert has G_Status');
    $check($modernMaster['params'] === ['Overlord', 'Empire', 1, 128], 'Modern master binds both G_Level=1 and G_Status=128');

    $modernSync = $modernAdapter->buildSyncCount('Empire', 42);
    $check(strpos($modernSync['sql'], 'G_Count = (SELECT COUNT(*)') !== false, 'Modern sync updates G_Count');
    $check(strpos($modernSync['sql'], 'MemberCount = (SELECT COUNT(*)') !== false, 'Modern sync updates MemberCount');
    $check($modernSync['params'] === ['Empire', 'Empire', 42], 'Modern sync binds params for both counters');

    $modernInsert = $modernAdapter->buildGuildInsert('Empire', 'Overlord', str_repeat('FF', 32));
    $check(in_array('G_Count', $modernInsert['columns'], true), 'Modern guild insert has G_Count');
    $check(in_array('MemberCount', $modernInsert['columns'], true), 'Modern guild insert has MemberCount');
    $check(in_array('G_Union', $modernInsert['columns'], true), 'Modern guild insert has G_Union');
    $check(in_array('G_Rival', $modernInsert['columns'], true), 'Modern guild insert has G_Rival');
    $check(in_array('GuildPoint', $modernInsert['columns'], true), 'Modern guild insert has GuildPoint');

    // -------------------------------------------------------------
    // Test Case 4: Normalization and Role Resolution
    // -------------------------------------------------------------
    $master = $modernAdapter->normalizeMemberRow(['Name' => 'Alpha', 'G_Status' => 128, 'cLevel' => 400, 'Class' => 16, 'ResetCount' => 50]);
    $check($master['role_name'] === 'Guild Master', 'Normalizer maps 128 to Guild Master');
    $check($master['G_Status'] === 128, 'Normalizer preserves status 128');

    $asst = $modernAdapter->normalizeMemberRow(['Name' => 'Beta', 'G_Status' => 64, 'cLevel' => 380, 'Class' => 1, 'ResetCount' => 30]);
    $check($asst['role_name'] === 'Assistant Master', 'Normalizer maps 64 to Assistant Master');

    $bm = $modernAdapter->normalizeMemberRow(['Name' => 'Gamma', 'G_Status' => 32, 'cLevel' => 350, 'Class' => 32, 'ResetCount' => 10]);
    $check($bm['role_name'] === 'Battle Master', 'Normalizer maps 32 to Battle Master');

    $member = $modernAdapter->normalizeMemberRow(['Name' => 'Delta', 'G_Status' => 0, 'cLevel' => 200, 'Class' => 48, 'ResetCount' => 2]);
    $check($member['role_name'] === 'Miembro', 'Normalizer maps 0 to Miembro');

    // -------------------------------------------------------------
    // Test Case 5: fromCatalog factory method
    // -------------------------------------------------------------
    $catalog = [
        'guild' => [
            'columns' => ['Number' => [], 'G_Name' => [], 'G_Master' => [], 'G_Mark' => []]
        ],
        'guildmember' => [
            'columns' => ['Name' => [], 'G_Name' => [], 'G_Level' => []]
        ],
        'character' => [
            'columns' => ['Name' => [], 'AccountID' => [], 'Resets' => []]
        ]
    ];

    $fromCat = GuildSchemaAdapter::fromCatalog($catalog);
    $check($fromCat->hasLevel(), 'fromCatalog discovers G_Level');
    $check(!$fromCat->hasStatus(), 'fromCatalog detects absence of G_Status');
    $check($fromCat->hasResets(), 'fromCatalog discovers Resets');
    $check(!$fromCat->hasResetCount(), 'fromCatalog detects absence of ResetCount');
};

