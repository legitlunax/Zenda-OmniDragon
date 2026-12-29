<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\VipConfiguration;
use WebEngine\Backend\Database\Universal\AccountSlotAdapter;
use WebEngine\Backend\Database\Universal\GuildSchemaAdapter;
use WebEngine\Backend\Database\Universal\CharacterRowNormalizer;

/**
 * Universal Cross-Database Compatibility Integration Suite.
 *
 * Verifies that the universal engine safely and accurately handles all 11
 * active MU Online MSSQL databases discovered in this environment:
 * 1. DarksTeam (97d Classic)
 * 2. Kayito97k (97k Classic)
 * 3. MuDev99b (99b Classic)
 * 4. KGEmu (Season 6/8)
 * 5. MatrixEmu (Season 6/8)
 * 6. MSPro (Modern 10-slot)
 * 7. MuOnline31 (Modern S6+ 10-slot)
 * 8. MuOnline97D (Modern 10-slot 32B layout)
 * 9. SPK (SPK Mobile/PC S6-S13)
 * 10. ssemu (Louis / MuEmu modern)
 * 11. MuDevS21 (Season 21 contemporary 10-slot + dual-identity indexes)
 */
return static function(callable $check, callable $throws): void {
    $schemaFile = (require dirname(__DIR__, 3).'/dev/fixtures/schema-review.php')();
    if (!is_file($schemaFile)) {
        throw new \RuntimeException("Schema artifact not found at $schemaFile");
    }

    $json = json_decode((string)file_get_contents($schemaFile), true);
    $databases = $json['databases'] ?? [];
    $dbByName = [];
    foreach ($databases as $db) {
        $dbByName[$db['database_name']] = $db;
    }

    $gameDbs = [
        'DarksTeam', 'Kayito97k', 'MuDev99b', 'KGEmu', 'MatrixEmu',
        'MSPro', 'MuOnline31', 'MuOnline97D', 'SPK', 'ssemu', 'MuDevS21'
    ];

    $check(count(array_intersect(array_keys($dbByName), $gameDbs)) === 11, 'All 11 MU Online game databases discovered in schema artifact');

    // Helper to organize columns by table
    $tableColumns = static function(array $dbMeta): array {
        $tables = [];
        foreach ($dbMeta['columns'] ?? [] as $col) {
            $t = strtolower((string)$col['table_name']);
            $c = (string)$col['column_name'];
            $tables[$t][strtolower($c)] = $c;
        }
        return $tables;
    };

    // -------------------------------------------------------------
    // 1. AccountCharacter Slot Compatibility across all 11 DBs
    // -------------------------------------------------------------
    foreach ($gameDbs as $dbName) {
        $dbMeta = $dbByName[$dbName] ?? null;
        $check($dbMeta !== null, "Metadata exists for $dbName");
        $tables = $tableColumns($dbMeta);
        $acCols = $tables['accountcharacter'] ?? [];

        $schema = AccountSlotAdapter::inspectSchema($acCols);

        if (in_array($dbName, ['MSPro', 'MuOnline31', 'MuOnline97D'], true)) {
            $check($schema['slot_count'] === 10, "$dbName discovers exactly 10 slots");
            $check(!$schema['has_indexes'], "$dbName has no Season 21 indexes");
        } elseif ($dbName === 'MuDevS21') {
            $check($schema['slot_count'] === 10, "MuDevS21 discovers exactly 10 slots");
            $check($schema['has_indexes'], "MuDevS21 discovers Season 21 CharacterIndex slots");
            $check($schema['has_account_index'], "MuDevS21 discovers AccountIndex");
            $check(count($schema['index_slots']) === 10, "MuDevS21 has 10 CharacterIndex_1..10 columns");
        } else {
            $check($schema['slot_count'] === 5, "$dbName discovers standard 5 slots");
            $check(!$schema['has_indexes'], "$dbName has no index slots");
        }
    }

    // -------------------------------------------------------------
    // 2. Guild & Roster Schema Compatibility
    // -------------------------------------------------------------
    // DarksTeam (97d): no G_Status, no ResetCount (uses Resets)
    $dtTables = $tableColumns($dbByName['DarksTeam']);
    $dtGuild = new GuildSchemaAdapter($dtTables['guild'] ?? [], $dtTables['guildmember'] ?? [], $dtTables['character'] ?? []);
    $check(!$dtGuild->hasStatus(), 'DarksTeam: G_Status is absent in GuildMember');
    $check($dtGuild->hasLevel(), 'DarksTeam: G_Level is present in GuildMember');
    $check(!$dtGuild->hasResetCount(), 'DarksTeam: ResetCount is absent in Character');
    $check($dtGuild->hasResets(), 'DarksTeam: Resets is present in Character');
    $dtSql = $dtGuild->buildRosterQuery();
    $check(strpos($dtSql, 'c.Resets AS ResetCount') !== false, 'DarksTeam: roster query maps Resets to ResetCount');
    $check(strpos($dtSql, 'G_Level = 1 THEN 128') !== false, 'DarksTeam: roster query maps G_Level=1 to 128');

    // Kayito97k (97k): G_Status exists, G_Level absent, no G_Count
    $kyTables = $tableColumns($dbByName['Kayito97k']);
    $kyGuild = new GuildSchemaAdapter($kyTables['guild'] ?? [], $kyTables['guildmember'] ?? [], $kyTables['character'] ?? []);
    $check($kyGuild->hasStatus(), 'Kayito97k: G_Status is present in GuildMember');
    $check(!$kyGuild->hasLevel(), 'Kayito97k: G_Level is absent in GuildMember');
    $check(!$kyGuild->hasGuildCount(), 'Kayito97k: G_Count is absent in Guild');

    // ssemu: G_Count exists, MemberCount absent
    $ssTables = $tableColumns($dbByName['ssemu']);
    $ssGuild = new GuildSchemaAdapter($ssTables['guild'] ?? [], $ssTables['guildmember'] ?? [], $ssTables['character'] ?? []);
    $check($ssGuild->hasGuildCount(), 'ssemu: G_Count is present');
    $check(!$ssGuild->hasMemberCount(), 'ssemu: MemberCount is absent');

    // Modern (MuDevS21, MSPro, SPK): full capabilities
    foreach (['MuDevS21', 'MSPro', 'SPK'] as $modern) {
        $mTables = $tableColumns($dbByName[$modern]);
        $mGuild = new GuildSchemaAdapter($mTables['guild'] ?? [], $mTables['guildmember'] ?? [], $mTables['character'] ?? []);
        $check($mGuild->hasStatus(), "$modern: G_Status present");
        $check($mGuild->hasLevel(), "$modern: G_Level present");
        $check($mGuild->hasGuildCount(), "$modern: G_Count present");
        $check($mGuild->hasMemberCount(), "$modern: MemberCount present");
        $check($mGuild->hasUnion(), "$modern: G_Union present");
        $check($mGuild->hasResetCount(), "$modern: ResetCount present");
    }

    // -------------------------------------------------------------
    // 3. Native VIP & Identity Column Safeguards
    // -------------------------------------------------------------
    $standardVip = VipConfiguration::resolve([
        'vip_database' => 'MuOnline',
        'vip_table' => 'MEMB_INFO',
        'vip_id_col' => 'memb___id',
        'vip_level_col' => 'AccountLevel',
        'vip_expire_col' => 'AccountExpireDate',
        'vip_user_id' => 'username',
    ]);

    // DarksTeam lacks AccountLevel and AccountExpireDate
    $dtMiCols = $dtTables['memb_info'] ?? [];
    $check(!VipConfiguration::isVipSupported($standardVip, $dtMiCols), 'DarksTeam: VIP safely reported as unsupported in MEMB_INFO');

    // Kayito97k lacks memb_guid
    $kyMiCols = $kyTables['memb_info'] ?? [];
    $check(!isset($kyMiCols['memb_guid']), 'Kayito97k: memb_guid does not exist in MEMB_INFO');
    $kyUseridMapping = array_merge($standardVip, ['vip_user_id' => 'userid']);
    $safeAccountCol = VipConfiguration::safeAccountColumn($kyUseridMapping, $kyMiCols);
    $check($safeAccountCol === 'memb___id', 'Kayito97k: safeAccountColumn falls back to memb___id rather than crashing');

    // Modern databases support native VIP
    foreach (['MuDevS21', 'MSPro', 'KGEmu', 'MatrixEmu', 'MuOnline31'] as $modern) {
        $miCols = $tableColumns($dbByName[$modern])['memb_info'] ?? [];
        $check(VipConfiguration::isVipSupported($standardVip, $miCols), "$modern: native VIP columns confirmed");
    }

    // -------------------------------------------------------------
    // 4. CharacterRowNormalizer uniform behavior
    // -------------------------------------------------------------
    $dtCharRaw = ['Name' => 'ClassicHero', 'Class' => 0, 'cLevel' => 350, 'Resets' => 15, 'GrandResets' => 1, 'Money' => 50000000];
    $dtNorm = CharacterRowNormalizer::normalize($dtCharRaw);
    $check($dtNorm['Name'] === 'ClassicHero', 'Normalizer preserves character name');
    $check($dtNorm['Resets'] === 15, 'Normalizer preserves Resets from DarksTeam');
    $check($dtNorm['GrandResets'] === 1, 'Normalizer preserves GrandResets from DarksTeam');

    $s21CharRaw = ['Name' => 'S21Champion', 'Class' => 112, 'cLevel' => 1600, 'ResetCount' => 50, 'MasterResetCount' => 5, 'CharacterIndex' => 42];
    $s21Norm = CharacterRowNormalizer::normalize($s21CharRaw);
    $check($s21Norm['Name'] === 'S21Champion', 'Normalizer preserves S21 name');
    $check($s21Norm['ResetCount'] === 50, 'Normalizer preserves ResetCount');
    $check($s21Norm['CharacterIndex'] === 42, 'Normalizer preserves Season 21 CharacterIndex');
};
