<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/**
 * Automatic Semantic Mapping Engine.
 *
 * Analyzes discovered SQL Server catalog structures, column sets, data types,
 * naming patterns, and relationships to determine what each table and column
 * represents semantically—without requiring hardcoded table names or manual
 * emulator selection.
 */
final class SemanticMapper
{
    /** @var array<string,array<string,mixed>>|null The shared role vocabulary, resolved once. */
    private static ?array $specifications = null;

    /** The shared role vocabulary, resolved once. */
    private static function specifications(): array
    {
        if (self::$specifications === null) self::$specifications = self::domainSpecifications();
        return self::$specifications;
    }

    /**
     * Domain definitions with known table aliases, structural anchor requirements,
     * and semantic column specifications.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function domainSpecifications(): array
    {
        return [
            'account' => [
                'constant' => '_TBL_MI_',
                'label' => 'Accounts & Authentication',
                'preferred_connections' => ['Me_MuOnline', 'MuOnline'],
                'required' => true,
                'table_aliases' => ['MEMB_INFO', 'Accounts', 'Account', 'MEMB_ACCOUNT', 'T_Account', 'Mu_Accounts'],
                'table_patterns' => ['/^memb_info$/i', '/account/i', '/^memb_/i'],
                'anchor_columns' => ['username', 'password'],
                'min_matched_columns' => 3,
                'columns' => [
                    'username' => [
                        'constant' => '_CLMN_USERNM_',
                        'label' => 'Username',
                        'family' => 'text',
                        'required' => true,
                        'aliases' => ['memb___id', 'AccountID', 'Account', 'username', 'userid', 'user_id', 'login', 'Acct_ID'],
                        'patterns' => ['/^(?:memb___id|account(?:_?id)?|user(?:_?name|_?id)?|login|acct_?id)$/i'],
                    ],
                    'password' => [
                        'constant' => '_CLMN_PASSWD_',
                        'label' => 'Password storage',
                        'family' => 'any',
                        'required' => true,
                        'aliases' => ['memb__pwd', 'Password', 'passwd', 'user_pwd', 'pwd', 'pass_hash', 'Acct_Pwd'],
                        'patterns' => ['/^(?:memb__pwd|pass(?:word|wd|_hash)?|user_pwd|acct_?pwd)$/i'],
                    ],
                    'member_guid' => [
                        'constant' => '_CLMN_MEMBID_',
                        'label' => 'Numeric member ID',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['memb_guid', 'guid', 'account_guid', 'id', 'user_guid', 'Acct_Guid'],
                        'patterns' => ['/^(?:memb_guid|account_guid|user_guid|guid|acct_?guid)$/i'],
                    ],
                    'email' => [
                        'constant' => '_CLMN_EMAIL_',
                        'label' => 'Email address',
                        'family' => 'text',
                        'required' => false,
                        'aliases' => ['mail_addr', 'email', 'EmailAddress', 'user_mail', 'e_mail', 'Acct_Email'],
                        'patterns' => ['/^(?:mail_addr|e?_?mail(?:_?address)?|user_mail|acct_?email)$/i'],
                    ],
                    'block_code' => [
                        'constant' => '_CLMN_BLOCCODE_',
                        'label' => 'Account block status',
                        'family' => 'any',
                        'required' => false,
                        'aliases' => ['bloc_code', 'block_code', 'Blocked', 'is_blocked', 'BanCode', 'Acct_Block'],
                        'patterns' => ['/^(?:bloc_?code|block_?code|is_blocked|ban_?code|acct_?block)$/i'],
                    ],
                    'personal_id' => [
                        'constant' => '_CLMN_SNONUMBER_',
                        'label' => 'Personal ID',
                        // The personal number is text in some deployments and a
                        // number in others, so the family does not narrow it.
                        // The name is what identifies the column, and the
                        // commerce contract compares the value as a string.
                        'family' => 'any',
                        'required' => false,
                        'aliases' => ['sno__numb', 'snonumber', 'personal_id', 'SecretCode', 'security_number', 'Acct_Sno'],
                        'patterns' => ['/^(?:sno__?numb(?:er)?|personal_id|security_number|acct_?sno)$/i'],
                    ],
                    'member_name' => [
                        'constant' => '_CLMN_MEMBNAME_',
                        'label' => 'Member name',
                        'family' => 'text',
                        'required' => false,
                        'aliases' => ['memb_name', 'MemberName', 'full_name', 'display_name', 'Acct_Name'],
                        'patterns' => ['/^(?:memb_name|member_?name|acct_?name)$/i'],
                    ],
                    'ctl_code' => [
                        'constant' => '_CLMN_CTLCODE_',
                        'label' => 'Account control code',
                        'family' => 'any',
                        'required' => false,
                        'aliases' => ['ctl1_code', 'ctlcode', 'control_code', 'Authority'],
                        'patterns' => ['/^(?:ctl1?_?code|control_?code)$/i'],
                    ],
                ],
            ],
            'online_status' => [
                'constant' => '_TBL_MS_',
                'label' => 'Online Status',
                'preferred_connections' => ['Me_MuOnline', 'MuOnline'],
                'required' => true,
                'table_aliases' => ['MEMB_STAT', 'AccountStatus', 'OnlineStatus', 'T_ConnectStat', 'ConnectStat'],
                'table_patterns' => ['/^memb_stat$/i', '/(?:account|online|connect)_?stat(?:us)?/i'],
                'anchor_columns' => ['account_id', 'connect_stat'],
                'min_matched_columns' => 2,
                'columns' => [
                    'account_id' => [
                        'constant' => '_CLMN_MS_MEMBID_',
                        'label' => 'Account username',
                        'family' => 'text',
                        'required' => true,
                        'aliases' => ['memb___id', 'AccountID', 'Account', 'userid', 'Acct_ID'],
                        'patterns' => ['/^(?:memb___id|account(?:_?id)?|user_?id|acct_?id)$/i'],
                    ],
                    'connect_stat' => [
                        'constant' => '_CLMN_CONNSTAT_',
                        'label' => 'Connection status',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['ConnectStat', 'Online', 'IsOnline', 'ConnectState', 'Status', 'Conn_Stat'],
                        'patterns' => ['/^(?:connect_?stat(?:e|us)?|is_?online|conn_?stat)$/i'],
                    ],
                    'server_name' => [
                        'constant' => '_CLMN_MS_GS_',
                        'label' => 'Game server name',
                        'family' => 'text',
                        'required' => false,
                        'aliases' => ['ServerName', 'GameServer', 'Server', 'SrvName', 'ServerCode'],
                        'patterns' => ['/^(?:server_?name|game_?server|srv_?name)$/i'],
                    ],
                    'ip' => [
                        'constant' => '_CLMN_MS_IP_',
                        'label' => 'IP address',
                        'family' => 'text',
                        'required' => false,
                        'aliases' => ['IP', 'ClientIP', 'ip_addr', 'RemoteIP'],
                        'patterns' => ['/^(?:ip|client_?ip|ip_?addr|remote_?ip)$/i'],
                    ],
                    'disconnected_at' => [
                        'constant' => null,
                        'label' => 'Last disconnect timestamp',
                        'family' => 'any',
                        'required' => false,
                        'aliases' => ['DisConnectTM', 'DisconnectTime', 'DisconnectedAt', 'disconnect_at'],
                        'patterns' => ['/^(?:disconnecttm|disconnect_?time|disconnected_?at|disconnect_at)$/i'],
                    ],
                    'online_hours' => [
                        'constant' => '_CLMN_MS_ONLINEHRS_',
                        'label' => 'Online hours',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['OnlineHours', 'TotalOnline', 'OnlineTime', 'PlayTime', 'OnlineMinutes'],
                        'patterns' => ['/^(?:online_?(?:hours|time|minutes)|total_?online|play_?time)$/i'],
                    ],
                ],
            ],
            'account_character' => [
                'constant' => '_TBL_AC_',
                'label' => 'Account Character Slots',
                'preferred_connections' => ['MuOnline'],
                'required' => true,
                'table_aliases' => ['AccountCharacter', 'AccountCharacters', 'T_AccountCharacter', 'AccountChar'],
                'table_patterns' => ['/account_?char(?:acter)?s?/i'],
                'anchor_columns' => ['account_id', 'active_character'],
                'min_matched_columns' => 3,
                'columns' => [
                    'account_id' => [
                        'constant' => '_CLMN_AC_ID_',
                        'label' => 'Account username',
                        'family' => 'text',
                        'required' => true,
                        'aliases' => ['Id', 'AccountID', 'Account', 'memb___id', 'Acct_ID'],
                        'patterns' => ['/^(?:id|account(?:_?id)?|memb___id|acct_?id)$/i'],
                    ],
                    'active_character' => [
                        'constant' => '_CLMN_GAMEIDC_',
                        'label' => 'Selected character',
                        'family' => 'text',
                        'required' => true,
                        'aliases' => ['GameIDC', 'LastCharacter', 'SelectedChar', 'ActiveChar', 'CurChar'],
                        'patterns' => ['/^(?:gameidc|last_?char(?:acter)?|selected_?char|active_?char)$/i'],
                    ],
                    // Three different native facts used to share one name.
                    //
                    // "ExtWarehouse" was read as the active vault in one
                    // place and as the vault count in another, and
                    // "WarehouseExpansion" was read as proof that the
                    // expansion existed. A column is now only offered as
                    // one of the three, and a name that could mean more
                    // than one of them is not offered at all: the reviewer
                    // says which one it is.
                    'vault_count' => [
                        'constant' => null,
                        'label' => 'Additional vault count',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['ExtWarehouseCount', 'WarehouseCount', 'VaultCount', 'WarehouseVaultCount'],
                        'patterns' => ['/^(?:ext_?warehouse_?count|warehouse_?count|vault_?count|warehouse_?vault_?count)$/i'],
                    ],
                    'warehouse_extension' => [
                        'constant' => '_CLMN_WHEXPANSION_',
                        'label' => 'Warehouse extension entitlement',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['WarehouseExpansion', 'ExtWarehouseSize', 'ExpansionFlag', 'ExtensionFlag'],
                        'patterns' => ['/^(?:warehouse_?expansion|ext_?warehouse_?size|expansion_?flag|extension_?flag)$/i'],
                    ],
                    'active_vault' => [
                        'constant' => null,
                        'label' => 'Active additional vault',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['ActiveVault', 'SelectedVault', 'CurrentVault', 'VaultIndex'],
                        'patterns' => ['/^(?:(?:active|selected|current)_?vault|vault_?index)$/i'],
                    ],
                    'security_code' => [
                        'constant' => '_CLMN_SECCODE_',
                        'label' => 'Security code',
                        'family' => 'any',
                        'required' => false,
                        'aliases' => ['SecCode', 'SecurityCode'],
                        'patterns' => ['/^(?:sec(?:urity)?_?code)$/i'],
                    ],
                    'account_index' => [
                        'constant' => '_CLMN_AC_ACCIDX_',
                        'label' => 'Stable account character ID',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['Number', 'AccountIndex'],
                        'patterns' => ['/^(?:number|account_?index)$/i'],
                    ],
                    'slot_1' => ['constant' => '_CLMN_AC_GAMEID_1_', 'label' => 'Character slot 1', 'family' => 'text', 'required' => false, 'aliases' => ['GameID1', 'Slot1', 'Char1'], 'patterns' => ['/^(?:gameid1|slot1|char1)$/i']],
                    'slot_2' => ['constant' => '_CLMN_AC_GAMEID_2_', 'label' => 'Character slot 2', 'family' => 'text', 'required' => false, 'aliases' => ['GameID2', 'Slot2', 'Char2'], 'patterns' => ['/^(?:gameid2|slot2|char2)$/i']],
                    'slot_3' => ['constant' => '_CLMN_AC_GAMEID_3_', 'label' => 'Character slot 3', 'family' => 'text', 'required' => false, 'aliases' => ['GameID3', 'Slot3', 'Char3'], 'patterns' => ['/^(?:gameid3|slot3|char3)$/i']],
                    'slot_4' => ['constant' => '_CLMN_AC_GAMEID_4_', 'label' => 'Character slot 4', 'family' => 'text', 'required' => false, 'aliases' => ['GameID4', 'Slot4', 'Char4'], 'patterns' => ['/^(?:gameid4|slot4|char4)$/i']],
                    'slot_5' => ['constant' => '_CLMN_AC_GAMEID_5_', 'label' => 'Character slot 5', 'family' => 'text', 'required' => false, 'aliases' => ['GameID5', 'Slot5', 'Char5'], 'patterns' => ['/^(?:gameid5|slot5|char5)$/i']],
                    'slot_6' => ['constant' => '_CLMN_AC_GAMEID_6_', 'label' => 'Character slot 6', 'family' => 'text', 'required' => false, 'aliases' => ['GameID6', 'Slot6', 'Char6'], 'patterns' => ['/^(?:gameid6|slot6|char6)$/i']],
                    'slot_7' => ['constant' => '_CLMN_AC_GAMEID_7_', 'label' => 'Character slot 7', 'family' => 'text', 'required' => false, 'aliases' => ['GameID7', 'Slot7', 'Char7'], 'patterns' => ['/^(?:gameid7|slot7|char7)$/i']],
                    'slot_8' => ['constant' => '_CLMN_AC_GAMEID_8_', 'label' => 'Character slot 8', 'family' => 'text', 'required' => false, 'aliases' => ['GameID8', 'Slot8', 'Char8'], 'patterns' => ['/^(?:gameid8|slot8|char8)$/i']],
                    'slot_9' => ['constant' => '_CLMN_AC_GAMEID_9_', 'label' => 'Character slot 9', 'family' => 'text', 'required' => false, 'aliases' => ['GameID9', 'Slot9', 'Char9'], 'patterns' => ['/^(?:gameid9|slot9|char9)$/i']],
                    'slot_10' => ['constant' => '_CLMN_AC_GAMEID_10_', 'label' => 'Character slot 10', 'family' => 'text', 'required' => false, 'aliases' => ['GameID10', 'Slot10', 'Char10'], 'patterns' => ['/^(?:gameid10|slot10|char10)$/i']],
                    'idx_slot_1' => ['constant' => '_CLMN_AC_CHARIDX_1_', 'label' => 'Character index slot 1', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex1'], 'patterns' => ['/^(?:character_?index_?1)$/i']],
                    'idx_slot_2' => ['constant' => '_CLMN_AC_CHARIDX_2_', 'label' => 'Character index slot 2', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex2'], 'patterns' => ['/^(?:character_?index_?2)$/i']],
                    'idx_slot_3' => ['constant' => '_CLMN_AC_CHARIDX_3_', 'label' => 'Character index slot 3', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex3'], 'patterns' => ['/^(?:character_?index_?3)$/i']],
                    'idx_slot_4' => ['constant' => '_CLMN_AC_CHARIDX_4_', 'label' => 'Character index slot 4', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex4'], 'patterns' => ['/^(?:character_?index_?4)$/i']],
                    'idx_slot_5' => ['constant' => '_CLMN_AC_CHARIDX_5_', 'label' => 'Character index slot 5', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex5'], 'patterns' => ['/^(?:character_?index_?5)$/i']],
                    'idx_slot_6' => ['constant' => '_CLMN_AC_CHARIDX_6_', 'label' => 'Character index slot 6', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex6'], 'patterns' => ['/^(?:character_?index_?6)$/i']],
                    'idx_slot_7' => ['constant' => '_CLMN_AC_CHARIDX_7_', 'label' => 'Character index slot 7', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex7'], 'patterns' => ['/^(?:character_?index_?7)$/i']],
                    'idx_slot_8' => ['constant' => '_CLMN_AC_CHARIDX_8_', 'label' => 'Character index slot 8', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex8'], 'patterns' => ['/^(?:character_?index_?8)$/i']],
                    'idx_slot_9' => ['constant' => '_CLMN_AC_CHARIDX_9_', 'label' => 'Character index slot 9', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex9'], 'patterns' => ['/^(?:character_?index_?9)$/i']],
                    'idx_slot_10' => ['constant' => '_CLMN_AC_CHARIDX_10_', 'label' => 'Character index slot 10', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex10'], 'patterns' => ['/^(?:character_?index_?10)$/i']],
                ],
            ],
            'character' => [
                'constant' => '_TBL_CHR_',
                'label' => 'Characters & Statistics',
                'preferred_connections' => ['MuOnline'],
                'required' => true,
                'table_aliases' => ['Character', 'Characters', 'T_Character', 'CharInfo', 'Mu_Characters'],
                'table_patterns' => ['/^(?:t_|mu_|custom_)?char(?:acter)?s?$/i'],
                'anchor_columns' => ['name', 'account_id', 'class', 'level', 'strength', 'agility', 'vitality', 'energy'],
                'min_matched_columns' => 8,
                'columns' => [
                    'name' => [
                        'constant' => '_CLMN_CHR_NAME_',
                        'label' => 'Character name',
                        'family' => 'text',
                        'required' => true,
                        'aliases' => ['Name', 'CharName', 'CharacterName', 'Char_Name', 'cName'],
                        'patterns' => ['/^(?:name|char(?:acter)?_?name|c_?name)$/i'],
                    ],
                    'account_id' => [
                        'constant' => '_CLMN_CHR_ACCID_',
                        'label' => 'Account username',
                        'family' => 'text',
                        'required' => true,
                        'aliases' => ['AccountID', 'Account', 'memb___id', 'Acct_ID', 'UserID'],
                        'patterns' => ['/^(?:account(?:_?id)?|memb___id|acct_?id|user_?id)$/i'],
                    ],
                    'class' => [
                        'constant' => '_CLMN_CHR_CLASS_',
                        'label' => 'Character class',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['Class', 'CharClass', 'cClass', 'ClassCode'],
                        'patterns' => ['/^(?:class|char_?class|c_?class|class_?code)$/i'],
                    ],
                    'zen' => [
                        'constant' => '_CLMN_CHR_ZEN_',
                        'label' => 'Zen balance',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['Money', 'Zen', 'CharZen', 'Gold'],
                        'patterns' => ['/^(?:money|zen|char_?zen)$/i'],
                    ],
                    'level' => [
                        'constant' => '_CLMN_CHR_LVL_',
                        'label' => 'Character level',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['cLevel', 'Level', 'CharLevel', 'Lvl'],
                        'patterns' => ['/^(?:c_?level|level|char_?level|lvl)$/i'],
                    ],
                    'experience' => [
                        'constant' => '_CLMN_CHR_EXP_',
                        'label' => 'Character experience',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['Experience', 'Exp', 'CharExp'],
                        'patterns' => ['/^(?:experience|exp|char_?exp)$/i'],
                    ],
                    'resets' => [
                        'constant' => '_CLMN_CHR_RSTS_',
                        'label' => 'Reset count',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['ResetCount', 'Resets', 'm_Resets', 'Reset', 'Rebirths', 'Reset_Total'],
                        'patterns' => ['/^(?:m_)?reset(?:s|_?count|_?total)?$/i'],
                    ],
                    'grand_resets' => [
                        'constant' => '_CLMN_CHR_GRSTS_',
                        'label' => 'Grand reset count',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['MasterResetCount', 'GrandResets', 'm_GrandResets', 'GReset', 'GResets', 'GrandReset', 'MasterReset', 'MResets', 'GrandReset_Total'],
                        'patterns' => ['/^(?:m_)?(?:grand_?reset|master_?reset|g_?reset|m_?reset)(?:s|_?count|_?total)?$/i'],
                    ],
                    'levelup_points' => [
                        'constant' => '_CLMN_CHR_LVLUP_POINT_',
                        'label' => 'Available stat points',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['LevelUpPoint', 'LevelUpPoints', 'Points', 'StatPoints', 'LvlUpPoint'],
                        'patterns' => ['/^(?:level_?up_?points?|lvl_?up_?points?|stat_?points?)$/i'],
                    ],
                    'strength' => [
                        'constant' => '_CLMN_CHR_STAT_STR_',
                        'label' => 'Strength',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['Strength', 'Str', 'StatStr'],
                        'patterns' => ['/^(?:strength|str|stat_?str)$/i'],
                    ],
                    'agility' => [
                        'constant' => '_CLMN_CHR_STAT_AGI_',
                        'label' => 'Agility',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['Dexterity', 'Agility', 'Agi', 'Dex', 'StatAgi'],
                        'patterns' => ['/^(?:dexterity|agility|agi|dex|stat_?agi)$/i'],
                    ],
                    'vitality' => [
                        'constant' => '_CLMN_CHR_STAT_VIT_',
                        'label' => 'Vitality',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['Vitality', 'Vit', 'StatVit'],
                        'patterns' => ['/^(?:vitality|vit|stat_?vit)$/i'],
                    ],
                    'energy' => [
                        'constant' => '_CLMN_CHR_STAT_ENE_',
                        'label' => 'Energy',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['Energy', 'Ene', 'StatEne'],
                        'patterns' => ['/^(?:energy|ene|stat_?ene)$/i'],
                    ],
                    'leadership' => [
                        'constant' => '_CLMN_CHR_STAT_CMD_',
                        'label' => 'Leadership',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['Leadership', 'Command', 'Cmd', 'Charisma'],
                        'patterns' => ['/^(?:leadership|command|cmd|charisma)$/i'],
                    ],
                    'pk_kills' => [
                        'constant' => '_CLMN_CHR_PK_KILLS_',
                        'label' => 'Player kill count',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['PkCount', 'PK_Count', 'Kills'],
                        'patterns' => ['/^(?:pk_?count|kills)$/i'],
                    ],
                    'pk_level' => [
                        'constant' => '_CLMN_CHR_PK_LEVEL_',
                        'label' => 'Player kill level',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['PkLevel', 'PK_Level'],
                        'patterns' => ['/^(?:pk_?level)$/i'],
                    ],
                    'pk_time' => [
                        'constant' => '_CLMN_CHR_PK_TIME_',
                        'label' => 'Player kill timer',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['PkTime', 'PK_Time'],
                        'patterns' => ['/^(?:pk_?time)$/i'],
                    ],
                    'map_number' => [
                        'constant' => '_CLMN_CHR_MAP_',
                        'label' => 'Map number',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['MapNumber', 'Map', 'MapId'],
                        'patterns' => ['/^(?:map_?number|map|map_?id)$/i'],
                    ],
                    'map_x' => [
                        'constant' => '_CLMN_CHR_MAP_X_',
                        'label' => 'Map position X',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['MapPosX', 'MapX', 'PosX'],
                        'patterns' => ['/^(?:map_?pos_?x|map_?x|pos_?x)$/i'],
                    ],
                    'map_y' => [
                        'constant' => '_CLMN_CHR_MAP_Y_',
                        'label' => 'Map position Y',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['MapPosY', 'MapY', 'PosY'],
                        'patterns' => ['/^(?:map_?pos_?y|map_?y|pos_?y)$/i'],
                    ],
                    'magic_list' => [
                        'constant' => '_CLMN_CHR_MAGIC_L_',
                        'label' => 'Learned skills',
                        'family' => 'binary',
                        'required' => false,
                        'aliases' => ['MagicList', 'Skills', 'SkillList'],
                        'patterns' => ['/^(?:magic_?list|skill_?list|skills)$/i'],
                    ],
                    'inventory' => [
                        'constant' => '_CLMN_CHR_INV_',
                        'label' => 'Inventory data',
                        'family' => 'binary',
                        'required' => true,
                        'aliases' => ['Inventory', 'Items', 'CharInventory'],
                        'patterns' => ['/^(?:inventory|items|char_?inventory)$/i'],
                    ],
                    'quest' => [
                        'constant' => '_CLMN_CHR_QUEST_',
                        'label' => 'Quest data',
                        'family' => 'binary',
                        'required' => false,
                        'aliases' => ['Quest', 'QuestData'],
                        'patterns' => ['/^(?:quest|quest_?data)$/i'],
                    ],
                    'character_index' => [
                        'constant' => '_CLMN_CHR_CHARIDX_',
                        'label' => 'Stable character ID',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['CharacterIndex', 'c_id', 'CharID', 'Guid'],
                        'patterns' => ['/^(?:character_?index|c_id|char_?id)$/i'],
                    ],
                    'account_index' => [
                        'constant' => '_CLMN_CHR_ACCIDX_',
                        'label' => 'Stable character owner account ID',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['AccountIndex'],
                        'patterns' => ['/^(?:account_?index)$/i'],
                    ],
                ],
            ],
            'master_level' => [
                'constant' => '_TBL_MASTERLVL_',
                'label' => 'Master Level Progression',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['MasterSkillTree', 'T_SkillTree_Info', 'IGC_MasterSkillTree', 'MasterLevel'],
                'table_patterns' => ['/master_?skill_?tree/i', '/skill_?tree_?info/i', '/master_?level/i'],
                'anchor_columns' => ['name', 'master_level'],
                'min_matched_columns' => 2,
                'columns' => [
                    'name' => [
                        'constant' => '_CLMN_ML_NAME_',
                        'label' => 'Character name',
                        'family' => 'text',
                        'required' => true,
                        'aliases' => ['Name', 'CHAR_NAME', 'CharName', 'CharacterName'],
                        'patterns' => ['/^(?:name|char(?:acter)?_?name)$/i'],
                    ],
                    'master_level' => [
                        'constant' => '_CLMN_ML_LVL_',
                        'label' => 'Master level',
                        'family' => 'numeric',
                        'required' => true,
                        'aliases' => ['MasterLevel', 'MASTER_LEVEL', 'mlLevel', 'MLevel', 'mLevel'],
                        'patterns' => ['/^(?:master_?level|ml_?level|m_?level)$/i'],
                    ],
                    'master_exp' => [
                        'constant' => '_CLMN_ML_EXP_',
                        'label' => 'Master experience',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['MasterExperience', 'ML_EXP', 'mlExperience', 'MasterExp'],
                        'patterns' => ['/^(?:master_?exp(?:erience)?|ml_?exp(?:erience)?)$/i'],
                    ],
                    'master_next_exp' => [
                        'constant' => '_CLMN_ML_NEXP_',
                        'label' => 'Next master level experience',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['MasterNextExp', 'ML_NEXTEXP', 'mlNextExp', 'NextMasterExp'],
                        'patterns' => ['/^(?:master_?next_?exp|ml_?next_?exp|next_?master_?exp)$/i'],
                    ],
                    'master_point' => [
                        'constant' => '_CLMN_ML_POINT_',
                        'label' => 'Master points',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['MasterPoint', 'ML_POINT', 'mlPoint', 'MasterPoints'],
                        'patterns' => ['/^(?:master_?points?|ml_?points?)$/i'],
                    ],
                    'master_skill' => [
                        'constant' => '_CLMN_ML_SKILL_',
                        'label' => 'Master skill data',
                        'family' => 'binary',
                        'required' => false,
                        'aliases' => ['MasterSkill', 'ML_SKILL', 'mlSkill'],
                        'patterns' => ['/^(?:master_?skill|ml_?skill)$/i'],
                    ],
                    'fourth_skill_point' => [
                        'constant' => '_CLMN_ML_I4SP_',
                        'label' => 'Fourth class skill points',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['i4thSkillPoint', 'FourthSkillPoint', 'EnhancePoint'],
                        'patterns' => ['/^(?:i4th_?skill_?point|fourth_?skill_?point)$/i'],
                    ],
                    'character_index' => [
                        'constant' => '_CLMN_ML_CHARIDX_',
                        'label' => 'Stable character ID',
                        'family' => 'numeric',
                        'required' => false,
                        'aliases' => ['CharacterIndex'],
                        'patterns' => ['/^(?:character_?index)$/i'],
                    ],
                    'account_id' => [
                        'constant' => '_CLMN_ML_ACCID_',
                        'label' => 'Master progression account',
                        'family' => 'text',
                        'required' => false,
                        'aliases' => ['AccountID'],
                        'patterns' => ['/^(?:account_?id)$/i'],
                    ],
                ],
            ],
            'enhance_skill_tree' => [
                'constant' => '_TBL_ENHANCE_',
                'label' => 'Fourth Class Skill Tree',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['EnhanceSkillTree', 'T_EnhanceSkillTree', 'IGC_EnhanceSkillTree'],
                'table_patterns' => ['/enhance_?skill_?tree/i'],
                'anchor_columns' => ['name', 'enhance_skill'],
                'min_matched_columns' => 2,
                'columns' => [
                    'name' => ['constant' => '_CLMN_ENH_NAME_', 'label' => 'Character name', 'family' => 'text', 'required' => true, 'aliases' => ['Name', 'CharName'], 'patterns' => ['/^(?:name|char_?name)$/i']],
                    'enhance_point' => ['constant' => '_CLMN_ENH_POINT_', 'label' => 'Fourth class points', 'family' => 'numeric', 'required' => false, 'aliases' => ['EnhancePoint', 'i4thSkillPoint', 'Point'], 'patterns' => ['/^(?:enhance_?point|i4th_?skill_?point)$/i']],
                    'enhance_skill' => ['constant' => '_CLMN_ENH_SKILL_', 'label' => 'Fourth class skill data', 'family' => 'binary', 'required' => true, 'aliases' => ['EnhanceSkill', 'Skill'], 'patterns' => ['/^(?:enhance_?skill)$/i']],
                    'enhance_passive' => ['constant' => '_CLMN_ENH_PASSIVE_', 'label' => 'Passive skill data', 'family' => 'binary', 'required' => false, 'aliases' => ['EnhancePassive', 'Passive'], 'patterns' => ['/^(?:enhance_?passive)$/i']],
                    'character_index' => ['constant' => '_CLMN_ENH_CHARIDX_', 'label' => 'Stable character ID', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex'], 'patterns' => ['/^(?:character_?index)$/i']],
                ],
            ],
            'warehouse' => [
                'constant' => null,
                'label' => 'Account Warehouse',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['warehouse', 'Warehouse', 'T_Warehouse', 'AccountWarehouse', 'Vault'],
                'table_patterns' => ['/^(?:t_|account_?)?warehouse$/i', '/^vault$/i'],
                'anchor_columns' => ['account_id', 'items'],
                'min_matched_columns' => 2,
                'columns' => [
                    'account_id' => ['constant' => null, 'label' => 'Account username', 'family' => 'text', 'required' => true, 'aliases' => ['AccountID', 'memb___id', 'Account'], 'patterns' => ['/^(?:account(?:_?id)?|memb___id)$/i']],
                    'items' => ['constant' => null, 'label' => 'Warehouse items', 'family' => 'binary', 'required' => true, 'aliases' => ['Items', 'Inventory', 'VaultItems'], 'patterns' => ['/^(?:items|inventory|vault_?items)$/i']],
                    'money' => ['constant' => null, 'label' => 'Warehouse Zen', 'family' => 'numeric', 'required' => false, 'aliases' => ['Money', 'Zen'], 'patterns' => ['/^(?:money|zen)$/i']],
                    'password' => ['constant' => null, 'label' => 'Warehouse password', 'family' => 'numeric', 'required' => false, 'aliases' => ['pw', 'Password'], 'patterns' => ['/^(?:pw|password)$/i']],
                    'db_version' => ['constant' => null, 'label' => 'Database version', 'family' => 'numeric', 'required' => false, 'aliases' => ['DbVersion'], 'patterns' => ['/^(?:db_?version)$/i']],
                ],
            ],
            'ext_warehouse' => [
                'constant' => null,
                'label' => 'Extended Warehouse',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['ExtWarehouse', 'ExtendedWarehouse', 'T_ExtWarehouse', 'IGC_ExtWarehouse', 'WarehouseExpansion'],
                'table_patterns' => ['/ext(?:ended)?_?warehouse/i'],
                'anchor_columns' => ['account_id', 'items', 'vault_number'],
                'min_matched_columns' => 3,
                'columns' => [
                    'account_id' => ['constant' => null, 'label' => 'Account username', 'family' => 'text', 'required' => true, 'aliases' => ['AccountID', 'memb___id', 'Account'], 'patterns' => ['/^(?:account(?:_?id)?|memb___id)$/i']],
                    'items' => ['constant' => null, 'label' => 'Warehouse items', 'family' => 'binary', 'required' => true, 'aliases' => ['Items', 'Inventory'], 'patterns' => ['/^(?:items|inventory)$/i']],
                    'money' => ['constant' => null, 'label' => 'Warehouse Zen', 'family' => 'numeric', 'required' => false, 'aliases' => ['Money', 'Zen'], 'patterns' => ['/^(?:money|zen)$/i']],
                    'vault_number' => ['constant' => null, 'label' => 'Vault number', 'family' => 'numeric', 'required' => true, 'aliases' => ['Number', 'VaultID', 'WarehouseID', 'ExtId'], 'patterns' => ['/^(?:number|vault_?id|warehouse_?id|ext_?id)$/i']],
                ],
            ],
            'guild' => [
                'constant' => '_TBL_GUILD_',
                'label' => 'Guilds',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['Guild', 'Guilds', 'T_Guild'],
                'table_patterns' => ['/^(?:t_)?guilds?$/i'],
                'anchor_columns' => ['name', 'master'],
                'min_matched_columns' => 3,
                'columns' => [
                    'name' => ['constant' => '_CLMN_GUILD_NAME_', 'label' => 'Guild name', 'family' => 'text', 'required' => true, 'aliases' => ['G_Name', 'GuildName', 'Name'], 'patterns' => ['/^(?:g_?name|guild_?name)$/i']],
                    'logo' => ['constant' => '_CLMN_GUILD_LOGO_', 'label' => 'Guild mark', 'family' => 'binary', 'required' => false, 'aliases' => ['G_Mark', 'GuildMark', 'Logo'], 'patterns' => ['/^(?:g_?mark|guild_?mark|logo)$/i']],
                    'score' => ['constant' => '_CLMN_GUILD_SCORE_', 'label' => 'Guild score', 'family' => 'numeric', 'required' => false, 'aliases' => ['G_Score', 'GuildScore', 'Score'], 'patterns' => ['/^(?:g_?score|guild_?score)$/i']],
                    'master' => ['constant' => '_CLMN_GUILD_MASTER_', 'label' => 'Guild master', 'family' => 'text', 'required' => true, 'aliases' => ['G_Master', 'GuildMaster', 'Master'], 'patterns' => ['/^(?:g_?master|guild_?master)$/i']],
                    'notice' => ['constant' => '_CLMN_GUILD_NOTICE_', 'label' => 'Guild notice', 'family' => 'text', 'required' => false, 'aliases' => ['G_Notice', 'GuildNotice', 'Notice'], 'patterns' => ['/^(?:g_?notice|guild_?notice)$/i']],
                    'union' => ['constant' => '_CLMN_GUILD_UNION_', 'label' => 'Guild union', 'family' => 'numeric', 'required' => false, 'aliases' => ['G_Union', 'GuildUnion'], 'patterns' => ['/^(?:g_?union|guild_?union)$/i']],
                    'number' => ['constant' => '_CLMN_GUILD_NUMBER_', 'label' => 'Numeric guild ID', 'family' => 'numeric', 'required' => false, 'aliases' => ['Number', 'G_Number', 'GuildNumber'], 'patterns' => ['/^(?:number|g_?number|guild_?number)$/i']],
                ],
            ],
            'guild_member' => [
                'constant' => '_TBL_GUILDMEMB_',
                'label' => 'Guild Members',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['GuildMember', 'GuildMembers', 'T_GuildMember'],
                'table_patterns' => ['/guild_?members?$/i'],
                'anchor_columns' => ['character_name', 'guild_name'],
                'min_matched_columns' => 2,
                'columns' => [
                    'character_name' => ['constant' => '_CLMN_GUILDMEMB_CHAR_', 'label' => 'Character name', 'family' => 'text', 'required' => true, 'aliases' => ['Name', 'CharName', 'CharacterName'], 'patterns' => ['/^(?:name|char(?:acter)?_?name)$/i']],
                    'guild_name' => ['constant' => '_CLMN_GUILDMEMB_NAME_', 'label' => 'Guild name', 'family' => 'text', 'required' => true, 'aliases' => ['G_Name', 'GuildName'], 'patterns' => ['/^(?:g_?name|guild_?name)$/i']],
                    'level' => ['constant' => '_CLMN_GUILDMEMB_LEVEL_', 'label' => 'Member level', 'family' => 'numeric', 'required' => false, 'aliases' => ['G_Level', 'MemberLevel'], 'patterns' => ['/^(?:g_?level|member_?level)$/i']],
                    'status' => ['constant' => '_CLMN_GUILDMEMB_STATUS_', 'label' => 'Member rank status', 'family' => 'numeric', 'required' => false, 'aliases' => ['G_Status', 'MemberStatus', 'Rank'], 'patterns' => ['/^(?:g_?status|member_?status)$/i']],
                ],
            ],
            'gens' => [
                'constant' => '_TBL_GENS_',
                'label' => 'Gens System',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['Gens_Rank', 'IGC_Gens', 'GensMember', 'T_Gens', 'Gens'],
                'table_patterns' => ['/gens/i'],
                'anchor_columns' => ['name', 'family', 'contribution'],
                'min_matched_columns' => 3,
                'columns' => [
                    'name' => ['constant' => '_CLMN_GENS_NAME_', 'label' => 'Character name', 'family' => 'text', 'required' => true, 'aliases' => ['Name', 'cName', 'CharName', 'CharacterName'], 'patterns' => ['/^(?:name|c_?name|char(?:acter)?_?name)$/i']],
                    'family' => ['constant' => '_CLMN_GENS_TYPE_', 'label' => 'Gens family', 'family' => 'numeric', 'required' => true, 'aliases' => ['Family', 'Influence', 'GensType'], 'patterns' => ['/^(?:family|influence|gens_?type)$/i']],
                    'rank' => ['constant' => '_CLMN_GENS_RANK_', 'label' => 'Gens rank', 'family' => 'numeric', 'required' => false, 'aliases' => ['Rank', 'GensRank', 'Ranking'], 'patterns' => ['/^(?:rank|gens_?rank|ranking)$/i']],
                    'contribution' => ['constant' => '_CLMN_GENS_POINT_', 'label' => 'Contribution points', 'family' => 'numeric', 'required' => true, 'aliases' => ['Contribution', 'Points', 'GensPoint', 'Point'], 'patterns' => ['/^(?:contribution|points?|gens_?points?)$/i']],
                    'character_index' => ['constant' => '_CLMN_GENS_CHARIDX_', 'label' => 'Stable character ID', 'family' => 'numeric', 'required' => false, 'aliases' => ['CharacterIndex'], 'patterns' => ['/^(?:character_?index)$/i']],
                ],
            ],
            'castle_siege' => [
                'constant' => '_TBL_MUCASTLE_DATA_',
                'label' => 'Castle Siege State',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['MuCastle_DATA', 'T_MuCastle_DATA'],
                'table_patterns' => ['/mucastle_?data/i'],
                'anchor_columns' => ['owner_guild', 'money'],
                'min_matched_columns' => 4,
                'columns' => [
                    'map_srv_group' => ['constant' => '_CLMN_MCD_MAPSRVGRP_', 'label' => 'Castle server group', 'family' => 'numeric', 'required' => false, 'aliases' => ['MAP_SVR_GROUP'], 'patterns' => ['/^map_svr_group$/i']],
                    'start_date' => ['constant' => '_CLMN_MCD_START_', 'label' => 'Castle siege cycle start', 'family' => 'date', 'required' => false, 'aliases' => ['SIEGE_START_DATE'], 'patterns' => ['/^siege_start_date$/i']],
                    'end_date' => ['constant' => '_CLMN_MCD_END_', 'label' => 'Castle siege cycle end', 'family' => 'date', 'required' => false, 'aliases' => ['SIEGE_END_DATE'], 'patterns' => ['/^siege_end_date$/i']],
                    'guild_list_set' => ['constant' => '_CLMN_MCD_LIST_SET_', 'label' => 'Castle siege guild list ready flag', 'family' => 'numeric', 'required' => false, 'aliases' => ['SIEGE_GUILDLIST_SETTED'], 'patterns' => ['/^siege_guildlist_setted$/i']],
                    'ended' => ['constant' => '_CLMN_MCD_ENDED_', 'label' => 'Castle siege completed flag', 'family' => 'numeric', 'required' => false, 'aliases' => ['SIEGE_ENDED'], 'patterns' => ['/^siege_ended$/i']],
                    'occupy' => ['constant' => '_CLMN_MCD_OCCUPY_', 'label' => 'Castle occupy flag', 'family' => 'numeric', 'required' => false, 'aliases' => ['CASTLE_OCCUPY'], 'patterns' => ['/^castle_occupy$/i']],
                    'owner_guild' => ['constant' => '_CLMN_MCD_GUILD_OWNER_', 'label' => 'Owner guild', 'family' => 'text', 'required' => true, 'aliases' => ['OWNER_GUILD'], 'patterns' => ['/^owner_guild$/i']],
                    'money' => ['constant' => '_CLMN_MCD_MONEY_', 'label' => 'Castle money', 'family' => 'numeric', 'required' => true, 'aliases' => ['MONEY'], 'patterns' => ['/^money$/i']],
                    'tax_chaos' => ['constant' => '_CLMN_MCD_TRC_', 'label' => 'Chaos tax rate', 'family' => 'numeric', 'required' => false, 'aliases' => ['TAX_RATE_CHAOS'], 'patterns' => ['/^tax_rate_chaos$/i']],
                    'tax_store' => ['constant' => '_CLMN_MCD_TRS_', 'label' => 'Store tax rate', 'family' => 'numeric', 'required' => false, 'aliases' => ['TAX_RATE_STORE'], 'patterns' => ['/^tax_rate_store$/i']],
                    'tax_hunt' => ['constant' => '_CLMN_MCD_THZ_', 'label' => 'Hunt zone tax', 'family' => 'numeric', 'required' => false, 'aliases' => ['TAX_HUNT_ZONE'], 'patterns' => ['/^tax_hunt_zone$/i']],
                ],
            ],
            'castle_reg' => [
                'constant' => '_TBL_MUCASTLE_RS_',
                'label' => 'Siege Registration',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['MuCastle_REG_SIEGE', 'T_MuCastle_REG_SIEGE'],
                'table_patterns' => ['/mucastle_?reg_?siege/i'],
                'anchor_columns' => ['guild_name', 'marks'],
                'min_matched_columns' => 2,
                'columns' => [
                    'map_srv_group' => ['constant' => '_CLMN_MCRS_MAPSRVGRP_', 'label' => 'Registration server group', 'family' => 'numeric', 'required' => false, 'aliases' => ['MAP_SVR_GROUP'], 'patterns' => ['/^map_svr_group$/i']],
                    'guild_name' => ['constant' => '_CLMN_MCRS_GUILD_', 'label' => 'Registered guild', 'family' => 'text', 'required' => true, 'aliases' => ['REG_SIEGE_GUILD'], 'patterns' => ['/^reg_siege_guild$/i']],
                    'marks' => ['constant' => '_CLMN_MCRS_MARKS_', 'label' => 'Registration marks', 'family' => 'numeric', 'required' => true, 'aliases' => ['REG_MARKS'], 'patterns' => ['/^reg_marks$/i']],
                    'giveup' => ['constant' => '_CLMN_MCRS_GIVEUP_', 'label' => 'Registration give-up flag', 'family' => 'numeric', 'required' => false, 'aliases' => ['IS_GIVEUP'], 'patterns' => ['/^is_giveup$/i']],
                    'seq_num' => ['constant' => '_CLMN_MCRS_SEQNUM_', 'label' => 'Sequence number', 'family' => 'numeric', 'required' => false, 'aliases' => ['SEQ_NUM'], 'patterns' => ['/^seq_num$/i']],
                ],
            ],
            'castle_guildlist' => [
                'constant' => '_TBL_MUCASTLE_SGL_',
                'label' => 'Siege Guild List',
                'preferred_connections' => ['MuOnline'],
                'required' => false,
                'table_aliases' => ['MuCastle_SIEGE_GUILDLIST', 'T_MuCastle_SIEGE_GUILDLIST'],
                'table_patterns' => ['/mucastle_?siege_?guildlist/i'],
                'anchor_columns' => ['guild_name'],
                'min_matched_columns' => 2,
                'columns' => [
                    'map_srv_group' => ['constant' => '_CLMN_MCSGL_MAPSRVGRP_', 'label' => 'Server group', 'family' => 'numeric', 'required' => false, 'aliases' => ['MAP_SVR_GROUP'], 'patterns' => ['/^map_svr_group$/i']],
                    'guild_name' => ['constant' => '_CLMN_MCSGL_GNAME_', 'label' => 'Guild name', 'family' => 'text', 'required' => true, 'aliases' => ['GUILD_NAME'], 'patterns' => ['/^guild_name$/i']],
                    'guild_id' => ['constant' => '_CLMN_MCSGL_GID_', 'label' => 'Guild ID', 'family' => 'numeric', 'required' => false, 'aliases' => ['GUILD_ID'], 'patterns' => ['/^guild_id$/i']],
                    'guild_involved' => ['constant' => '_CLMN_MCSGL_GINV_', 'label' => 'Guild involved', 'family' => 'numeric', 'required' => false, 'aliases' => ['GUILD_INVOLVED'], 'patterns' => ['/^guild_involved$/i']],
                    'guild_score' => ['constant' => '_CLMN_MCSGL_GSCORE_', 'label' => 'Guild score', 'family' => 'numeric', 'required' => false, 'aliases' => ['GUILD_SCORE'], 'patterns' => ['/^guild_score$/i']],
                ],
            ],
            'vip' => [
                'constant' => '_TBL_VIP_',
                'label' => 'VIP Membership',
                'preferred_connections' => ['Me_MuOnline', 'MuOnline'],
                'required' => false,
                'table_aliases' => ['T_VIPList', 'MEMB_INFO', 'VIP_Info', 'MEMB_VIP'],
                'table_patterns' => ['/vip_?list/i', '/memb_?vip/i'],
                'anchor_columns' => ['account_id', 'vip_date', 'vip_type'],
                'min_matched_columns' => 3,
                'columns' => [
                    'account_id' => ['constant' => '_CLMN_VIP_ID_', 'label' => 'Account username', 'family' => 'text', 'required' => true, 'aliases' => ['AccountID', 'memb___id', 'Account'], 'patterns' => ['/^(?:account(?:_?id)?|memb___id)$/i']],
                    'vip_date' => ['constant' => '_CLMN_VIP_DATE_', 'label' => 'VIP expiration', 'family' => 'any', 'required' => true, 'aliases' => ['Date', 'AccountExpireDate', 'VipExpiration', 'VIP_Date', 'ExpireDate'], 'patterns' => ['/^(?:date|account_?expire_?date|vip_?(?:date|expiration)|expire_?date)$/i']],
                    'vip_type' => ['constant' => '_CLMN_VIP_TYPE_', 'label' => 'VIP level', 'family' => 'numeric', 'required' => true, 'aliases' => ['Type', 'AccountLevel', 'VipType', 'VIP_Level', 'VipStatus'], 'patterns' => ['/^(?:type|account_?level|vip_?(?:type|level|status))$/i']],
                ],
            ],
            'cashshop' => [
                'constant' => '_TBL_CASHSHOP_',
                'label' => 'Cash Shop Currencies',
                'preferred_connections' => ['MuOnline', 'Me_MuOnline'],
                'required' => false,
                'table_aliases' => ['CashShopData', 'T_InGameShop_Point', 'T_CashShop_Point', 'IGC_CashShopData', 'CashShop'],
                'table_patterns' => ['/cash_?shop/i', '/in_?game_?shop_?point/i'],
                'anchor_columns' => ['account_id'],
                'min_matched_columns' => 2,
                'columns' => [
                    'account_id' => ['constant' => '_CLMN_CASH_ACCOUNT_', 'label' => 'Account username', 'family' => 'text', 'required' => true, 'aliases' => ['AccountID', 'memb___id', 'Account'], 'patterns' => ['/^(?:account(?:_?id)?|memb___id)$/i']],
                    'wcoinc' => ['constant' => '_CLMN_CASH_WCOINC_', 'label' => 'WCoin C', 'family' => 'numeric', 'required' => false, 'aliases' => ['WCoinC', 'WCoin'], 'patterns' => ['/^(?:wcoinc|wcoin)$/i']],
                    'wcoinp' => ['constant' => '_CLMN_CASH_WCOINP_', 'label' => 'WCoin P', 'family' => 'numeric', 'required' => false, 'aliases' => ['WCoinP'], 'patterns' => ['/^(?:wcoinp)$/i']],
                    'goblin' => ['constant' => '_CLMN_CASH_GOBLIN_', 'label' => 'Goblin points', 'family' => 'numeric', 'required' => false, 'aliases' => ['GoblinPoint', 'GoblinPoints', 'GP'], 'patterns' => ['/^(?:goblin_?points?)$/i']],
                    'ruud' => ['constant' => '_CLMN_CASH_RUUD_', 'label' => 'RD balance', 'family' => 'numeric', 'required' => false, 'aliases' => ['Ruud', 'RuudMoney'], 'patterns' => ['/^(?:ruud(?:_?money)?)$/i']],
                    'at' => ['constant' => '_CLMN_CASH_AT_', 'label' => 'AT balance', 'family' => 'numeric', 'required' => false, 'aliases' => ['AT', 'ATPoint'], 'patterns' => ['/^(?:at|at_?point)$/i']],
                ],
            ],
            'legacy_credits' => [
                'constant' => '_TBL_MC_',
                'label' => 'Legacy Credits',
                'preferred_connections' => ['Me_MuOnline', 'MuOnline'],
                'required' => false,
                'table_aliases' => ['MEMB_CREDITS', 'T_Credits', 'Web_Credits', 'XTeam_Credits'],
                'table_patterns' => ['/memb_?credits/i', '/credits/i'],
                'anchor_columns' => ['account_id', 'credits'],
                'min_matched_columns' => 2,
                'columns' => [
                    'account_id' => ['constant' => '_CLMN_MC_ID_', 'label' => 'Account username', 'family' => 'text', 'required' => true, 'aliases' => ['memb___id', 'AccountID', 'Account'], 'patterns' => ['/^(?:memb___id|account(?:_?id)?)$/i']],
                    'credits' => ['constant' => '_CLMN_MC_CREDITS_', 'label' => 'Credits balance', 'family' => 'numeric', 'required' => true, 'aliases' => ['credits', 'Credits', 'WebCredits'], 'patterns' => ['/^(?:web_?)?credits$/i']],
                    'used' => ['constant' => '_CLMN_MC_USED_', 'label' => 'Used credits', 'family' => 'numeric', 'required' => false, 'aliases' => ['used', 'UsedCredits'], 'patterns' => ['/^(?:used(?:_?credits)?)$/i']],
                ],
            ],
            'connection_history' => [
                'constant' => '_TBL_CH_',
                'label' => 'Connection History',
                'preferred_connections' => ['Me_MuOnline', 'MuOnline'],
                'required' => false,
                'table_aliases' => ['ConnectionHistory', 'IGC_ConnectionHistory', 'MEMB_DETA', 'T_ConnectionHistory'],
                'table_patterns' => ['/connection_?history/i', '/memb_?deta/i'],
                'anchor_columns' => ['account_id', 'ip', 'server_name'],
                'min_matched_columns' => 4,
                'columns' => [
                    'id' => ['constant' => '_CLMN_CH_ID_', 'label' => 'History ID', 'family' => 'numeric', 'required' => false, 'aliases' => ['ID', 'Number'], 'patterns' => ['/^(?:id|number)$/i']],
                    'account_id' => ['constant' => '_CLMN_CH_ACCID_', 'label' => 'Account username', 'family' => 'text', 'required' => true, 'aliases' => ['AccountID', 'memb___id', 'Account'], 'patterns' => ['/^(?:account(?:_?id)?|memb___id)$/i']],
                    'server_name' => ['constant' => '_CLMN_CH_SRVNM_', 'label' => 'Server name', 'family' => 'text', 'required' => false, 'aliases' => ['ServerName', 'Server'], 'patterns' => ['/^(?:server(?:_?name)?)$/i']],
                    'ip' => ['constant' => '_CLMN_CH_IP_', 'label' => 'IP address', 'family' => 'text', 'required' => false, 'aliases' => ['IP', 'ClientIP'], 'patterns' => ['/^(?:ip|client_?ip)$/i']],
                    'date' => ['constant' => '_CLMN_CH_DATE_', 'label' => 'Connection date', 'family' => 'any', 'required' => false, 'aliases' => ['Date', 'ConnectTime'], 'patterns' => ['/^(?:date|connect_?time)$/i']],
                    'state' => ['constant' => '_CLMN_CH_STATE_', 'label' => 'Connection state', 'family' => 'any', 'required' => false, 'aliases' => ['State', 'Status'], 'patterns' => ['/^(?:state|status)$/i']],
                    'hwid' => ['constant' => '_CLMN_CH_HWID_', 'label' => 'Hardware ID', 'family' => 'text', 'required' => false, 'aliases' => ['HWID', 'HardwareId'], 'patterns' => ['/^(?:hwid|hardware_?id)$/i']],
                ],
            ],
        ];
    }

    /**
     * The currency vocabulary.
     *
     * A currency code is the business identifier of a balance, and the domain
     * that owns it, the role that names the balance column and the role that
     * names its owner are part of that vocabulary. The discovery, the runtime
     * and a reviewed draft therefore agree on which identifier a currency
     * names, and the correspondence exists once.
     *
     * @return array<string,array{domain:string,role:string,identifier:string,scope:string,label:string}>
     */
    /**
     * The canonical list of supported currencies.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function canonicalCurrencies(): array
    {
        return [
            'WCOIN' => [
                'business_code' => 'WCOIN',
                'legacy_code' => 'wcoinc',
                'domain' => 'cashshop',
                'table_constant' => '_TBL_CASHSHOP_',
                'role' => 'wcoinc',
                'column_constant' => '_CLMN_CASH_WCOINC_',
                'identifier' => 'account_id',
                'id_constant' => '_CLMN_CASH_ACCID_',
                'scope' => 'account',
                'owner' => 'account',
                'label' => 'WCoinC',
                'default_columns' => ['WCoinC', 'WC', 'WCoin'],
                'default_active' => true,
                'logical' => 'game',
            ],
            'WCOIN_P' => [
                'business_code' => 'WCOIN_P',
                'legacy_code' => 'wcoinp',
                'domain' => 'cashshop',
                'table_constant' => '_TBL_CASHSHOP_',
                'role' => 'wcoinp',
                'column_constant' => '_CLMN_CASH_WCOINP_',
                'identifier' => 'account_id',
                'id_constant' => '_CLMN_CASH_ACCID_',
                'scope' => 'account',
                'owner' => 'account',
                'label' => 'WCoinP',
                'default_columns' => ['WCoinP', 'WP'],
                'default_active' => false,
                'logical' => 'game',
            ],
            'GOBLIN' => [
                'business_code' => 'GOBLIN',
                'legacy_code' => 'goblin',
                'domain' => 'cashshop',
                'table_constant' => '_TBL_CASHSHOP_',
                'role' => 'goblin',
                'column_constant' => '_CLMN_CASH_GOBLIN_',
                'identifier' => 'account_id',
                'id_constant' => '_CLMN_CASH_ACCID_',
                'scope' => 'account',
                'owner' => 'account',
                'label' => 'Goblin Points',
                'default_columns' => ['GoblinPoint', 'WG', 'Goblin'],
                'default_active' => false,
                'logical' => 'game',
            ],
            'RUUD' => [
                'business_code' => 'RUUD',
                'legacy_code' => 'ruud',
                'domain' => 'cashshop',
                'table_constant' => '_TBL_CASHSHOP_',
                'role' => 'ruud',
                'column_constant' => '_CLMN_CASH_RUUD_',
                'identifier' => 'account_id',
                'id_constant' => '_CLMN_CASH_ACCID_',
                'scope' => 'account',
                'owner' => 'account',
                'label' => 'Ruud',
                'default_columns' => ['RD', 'Ruud'],
                'default_active' => false,
                'logical' => 'game',
            ],
            'AT' => [
                'business_code' => 'AT',
                'legacy_code' => 'at',
                'domain' => 'cashshop',
                'table_constant' => '_TBL_CASHSHOP_',
                'role' => 'at',
                'column_constant' => '_CLMN_CASH_AT_',
                'identifier' => 'account_id',
                'id_constant' => '_CLMN_CASH_ACCID_',
                'scope' => 'account',
                'owner' => 'account',
                'label' => 'AT Points',
                'default_columns' => ['AT'],
                'default_active' => false,
                'logical' => 'game',
            ],
            'ZEN' => [
                'business_code' => 'ZEN',
                'legacy_code' => 'warehouse_zen',
                'domain' => 'warehouse',
                'table_constant' => '_TBL_VAULT_',
                'role' => 'money',
                'column_constant' => '_CLMN_VAULT_MONEY_',
                'identifier' => 'account_id',
                'id_constant' => '_CLMN_VAULT_ACCID_',
                'scope' => 'account',
                'owner' => 'account',
                'label' => 'Warehouse Zen',
                'default_columns' => ['Money'],
                'default_active' => true,
                'is_native' => true,
                'logical' => 'game',
            ],
            'CHAR_ZEN' => [
                'business_code' => 'CHAR_ZEN',
                'legacy_code' => 'character_zen',
                'domain' => 'character',
                'table_constant' => '_TBL_CHR_',
                'role' => 'zen',
                'column_constant' => '_CLMN_CHR_ZEN_',
                'identifier' => 'name',
                'id_constant' => '_CLMN_CHR_NAME_',
                'scope' => 'character',
                'owner' => 'character',
                'label' => 'Character Zen',
                'default_columns' => ['Money'],
                'default_active' => true,
                'is_native' => true,
                'logical' => 'game',
            ],
            'CREDITS' => [
                'business_code' => 'CREDITS',
                'legacy_code' => 'credits',
                'domain' => 'legacy_credits',
                'table_constant' => '_TBL_MC_',
                'role' => 'credits',
                'column_constant' => '_CLMN_MC_CREDITS_',
                'identifier' => 'account_id',
                'id_constant' => '_CLMN_MC_USERNM_',
                'scope' => 'account',
                'owner' => 'account',
                'label' => 'Web Credits',
                'default_columns' => ['credits'],
                'default_active' => false,
                'logical' => 'account',
            ],
        ];
    }

    /**
     * The currency vocabulary.
     *
     * The currency code is the business identifier of a balance. The vocabulary
     * defines the correspondences between business codes, legacy codes, schema
     * roles, tables, columns, identifiers, and ownership types.
     *
     * Indexed by canonical business codes (WCOIN, ZEN, CHAR_ZEN), lowercase forms,
     * and legacy aliases (wcoinc, warehouse_zen, character_zen) so lookups never fail.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function currencyVocabulary(): array
    {
        $canonical = self::canonicalCurrencies();
        $map = [];
        foreach ($canonical as $code => $entry) {
            $map[$code] = $entry;
            $lower = strtolower($code);
            if (!isset($map[$lower])) {
                $map[$lower] = $entry;
            }
            $legacy = $entry['legacy_code'] ?? null;
            if ($legacy !== null && !isset($map[$legacy])) {
                $map[$legacy] = $entry;
            }
        }
        return $map;
    }

    /**
     * Build commerce currencies directly from a universal draft's mapped tables and columns.
     *
     * @param array<string, mixed> $contract Universal draft contract
     * @param array<string, mixed> $site Deployment site settings
     * @return array<string, array<string, mixed>>
     */
    public static function currenciesFromDraft(array $contract, array $site = []): array
    {
        $currencies = [];
        $mappings = $contract['mappings'] ?? [];
        $catalog = $contract['catalog'] ?? [];
        $vocabulary = self::canonicalCurrencies();

        foreach ($vocabulary as $bCode => $entry) {
            $tableConst = $entry['table_constant'];
            $colConst = $entry['column_constant'];
            $idConst = $entry['id_constant'];

            $tableName = $mappings[$tableConst] ?? null;
            $colName = $mappings[$colConst] ?? null;
            $idColName = $mappings[$idConst] ?? null;

            if ($tableName !== null && $colName !== null && $idColName !== null) {
                $group = $catalog[$tableConst] ?? null;
                $conn = $group['connection'] ?? ($entry['logical'] === 'account' ? 'Me_MuOnline' : 'MuOnline');
                $db = ($conn === 'Me_MuOnline' && !empty($site['SQL_USE_2_DB'])) ? 'account' : 'game';

                $item = [
                    'database' => $db,
                    'schema' => 'dbo',
                    'table' => $tableName,
                    'key' => $idColName,
                    'column' => $colName,
                    'owner' => $entry['owner'],
                    'maximum' => 2000000000,
                    'active' => $entry['default_active'],
                ];
                if (!empty($entry['is_native'])) {
                    $item['is_native'] = true;
                }
                $currencies[$bCode] = $item;
            }
        }
        return $currencies;
    }

    /**
     * Perform semantic mapping across the discovered catalog.
     *
     * @param array<string, mixed> $catalog Result of DiscoveryEngine::discover() or fromMetadata()
     * @param array<string, string> $manualOverrides Optional manual constant or domain overrides
     * @return array<string, mixed>
     */
    public function map(array $catalog, array $manualOverrides = []): array
    {
        $specs = self::domainSpecifications();
        $domains = [];
        $constants = [];
        $ambiguities = [];
        $warnings = $catalog['warnings'] ?? [];

        foreach ($specs as $domainKey => $spec) {
            $resolvedCharTable = isset($domains['character']['table']) && is_string($domains['character']['table'])
                ? $domains['character']['table']
                : null;
            $resolvedWarehouseTable = isset($domains['warehouse']['table']) && is_string($domains['warehouse']['table'])
                ? $domains['warehouse']['table']
                : null;
            $resolved = $this->resolveDomain($domainKey, $spec, $catalog, $manualOverrides, $resolvedCharTable, $resolvedWarehouseTable);
            $domains[$domainKey] = $resolved;

            if ($resolved['status'] === 'ambiguous') {
                $ambiguities[$domainKey] = [
                    'domain' => $domainKey,
                    'label' => $spec['label'],
                    'alternatives' => $resolved['alternatives'],
                ];
                $warnings[] = sprintf('Domain "%s" matched multiple candidate tables (%s). Review or specify an explicit override.', $spec['label'], implode(', ', $resolved['alternatives']));
            } elseif ($resolved['status'] === 'missing' && !empty($spec['required'])) {
                $warnings[] = sprintf('Required domain "%s" could not be located in the connected databases.', $spec['label']);
            }

            if ($resolved['status'] === 'matched' && $resolved['table'] !== null) {
                if (!empty($spec['constant'])) {
                    $constants[$spec['constant']] = $resolved['table'];
                }
                foreach ($resolved['columns'] as $colRole => $colInfo) {
                    if ($colInfo['status'] === 'matched' && $colInfo['column'] !== null && !empty($colInfo['constant'])) {
                        $constants[$colInfo['constant']] = $colInfo['column'];
                    } elseif ($colInfo['status'] === 'ambiguous') {
                        $ambiguities[$domainKey . '.' . $colRole] = [
                            'domain' => $domainKey,
                            'column_role' => $colRole,
                            'label' => $colInfo['label'],
                            'alternatives' => $colInfo['alternatives'],
                        ];
                    }
                }
            }
        }

        // Special fallback: if master_level table was not found as a separate table, check if Character table has inline master columns
        if (($domains['master_level']['status'] ?? '') !== 'matched' && ($domains['character']['status'] ?? '') === 'matched') {
            $inlineMaster = $this->resolveInlineMasterLevel($domains['character'], $catalog, $manualOverrides);
            if ($inlineMaster !== null) {
                $domains['master_level'] = $inlineMaster;
                $constants['_TBL_MASTERLVL_'] = $inlineMaster['table'];
                foreach ($inlineMaster['columns'] as $colInfo) {
                    if ($colInfo['status'] === 'matched' && $colInfo['column'] !== null && !empty($colInfo['constant'])) {
                        $constants[$colInfo['constant']] = $colInfo['column'];
                    }
                }
            }
        }

        // Discover currencies, events, offline systems, and recommended adapter family
        $currencies = $this->discoverCurrencies($domains, $catalog);
        $events = $this->discoverEventTables($catalog);
        $offlineSystems = $this->discoverOfflineSystems($catalog);
        $adapterRecommendation = $this->inferAdapterFamily($domains, $catalog);

        // Compute overall mapping confidence
        $requiredDomains = ['account', 'online_status', 'account_character', 'character'];
        $reqMatched = 0;
        foreach ($requiredDomains as $reqKey) {
            if (($domains[$reqKey]['status'] ?? '') === 'matched') {
                $reqMatched++;
            }
        }
        $overallConfidence = round(($reqMatched / count($requiredDomains)) * 100, 1);

        return [
            'fingerprint' => $catalog['fingerprint'] ?? '',
            'ready' => $reqMatched === count($requiredDomains) && empty($ambiguities),
            'confidence' => $overallConfidence,
            'adapter_family' => $adapterRecommendation,
            'domains' => $domains,
            'constants' => $constants,
            'currencies' => $currencies,
            'events' => $events,
            'offline_systems' => $offlineSystems,
            'ambiguities' => $ambiguities,
            'warnings' => $warnings,
        ];
    }

    /**
     * Resolve a single domain specification against the discovered catalog.
     *
     * @param string $domainKey
     * @param array<string, mixed> $spec
     * @param array<string, mixed> $catalog
     * @param array<string, string> $manualOverrides
     * @param string|null $resolvedCharacterTable
     * @return array<string, mixed>
     */
    private function resolveDomain(string $domainKey, array $spec, array $catalog, array $manualOverrides, ?string $resolvedCharacterTable = null, ?string $resolvedWarehouseTable = null): array
    {
        $tableConst = $spec['constant'] ?? null;
        $overrideTable = ($tableConst !== null && isset($manualOverrides[$tableConst]))
            ? $manualOverrides[$tableConst]
            : ($manualOverrides['domain.' . $domainKey . '.table'] ?? null);

        $candidates = [];
        $rejections = [];
        $connectionsOrder = $spec['preferred_connections'] ?? ['MuOnline', 'Me_MuOnline'];
        foreach (array_keys($catalog['connections'] ?? []) as $cKey) {
            if (!in_array($cKey, $connectionsOrder, true)) {
                $connectionsOrder[] = $cKey;
            }
        }

        foreach ($connectionsOrder as $conn) {
            $connTables = $catalog['connections'][$conn]['tables'] ?? [];
            foreach ($connTables as $tableName => $tableMeta) {
                // Avoid matching MEMB_INFO as VIP table unless it actually has VIP columns
                if ($domainKey === 'vip' && strcasecmp($tableName, 'MEMB_INFO') === 0) {
                    $colEval = $this->evaluateColumns($spec['columns'], $tableMeta['columns'], $manualOverrides);
                    if ($colEval['matched_count'] < 3) {
                        continue;
                    }
                }
                // Avoid matching Character (or already-resolved character table) as master_level during primary pass (handled in inline fallback)
                if ($domainKey === 'master_level' && (
                    in_array(strtolower($tableName), ['character', 'characters'], true)
                    || ($resolvedCharacterTable !== null && strcasecmp($tableName, $resolvedCharacterTable) === 0)
                )) {
                    continue;
                }
                // A storage container never binds to a table that another
                // container or domain owns. The character table carries the
                // same roles - account id, items and money - so a schema
                // without a warehouse table would otherwise bind the
                // character table as the account warehouse and read a
                // character's inventory as the account's vault. The extended
                // warehouse is a different container, so it never binds the
                // warehouse table either.
                if (in_array($domainKey, ['warehouse', 'ext_warehouse'], true)
                    && ($this->ownedByAnotherOwner($domainKey, $tableName)
                        || ($resolvedCharacterTable !== null && strcasecmp($tableName, $resolvedCharacterTable) === 0)
                        || ($resolvedWarehouseTable !== null && strcasecmp($tableName, $resolvedWarehouseTable) === 0))) {
                    continue;
                }

                $rejection = null;
                $scoreResult = $this->scoreTableForDomain($domainKey, $spec, $conn, $tableName, $tableMeta, $overrideTable, $manualOverrides, $rejection);
                if ($scoreResult !== null) {
                    $candidates[] = $scoreResult;
                } elseif (is_array($rejection)) {
                    // A rejected table is evidence, not noise. It is kept so a
                    // container that cannot be published can say what it saw.
                    $rejections[] = $rejection;
                }
            }
        }

        if (empty($candidates)) {
            return [
                'domain' => $domainKey,
                'label' => $spec['label'],
                'status' => 'missing',
                'connection' => $spec['preferred_connections'][0] ?? 'MuOnline',
                'table' => null,
                'confidence' => 0.0,
                'source' => null,
                'columns' => [],
                'alternatives' => [],
                'rejected' => array_slice($rejections, 0, 8),
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            return ($b['score'] <=> $a['score']) ?: strcmp($a['table'], $b['table']);
        });

        $best = $candidates[0];
        $second = $candidates[1] ?? null;

        // If two tables in the same preferred connection have the exact same top structural/pattern score without an exact alias match, mark ambiguous
        if (
            $second !== null
            && in_array($best['source'], ['structure', 'pattern'], true)
            && in_array($second['source'], ['structure', 'pattern'], true)
            && abs($best['score'] - $second['score']) < 0.01
            && $best['connection'] === $second['connection']
        ) {
            $alts = [];
            foreach ($candidates as $cand) {
                if (abs($cand['score'] - $best['score']) < 0.01) {
                    $alts[] = $cand['table'];
                }
            }
            return [
                'domain' => $domainKey,
                'label' => $spec['label'],
                'status' => 'ambiguous',
                'connection' => $best['connection'],
                'table' => null,
                'confidence' => $best['confidence'],
                'source' => $best['source'],
                'columns' => $best['columns'],
                'alternatives' => $alts,
            ];
        }

        return [
            'domain' => $domainKey,
            'label' => $spec['label'],
            'status' => 'matched',
            'connection' => $best['connection'],
            'table' => $best['table'],
            'schema' => $catalog['connections'][$best['connection']]['tables'][$best['table']]['schema'] ?? 'dbo',
            'database' => $catalog['connections'][$best['connection']]['database_name'] ?? null,
            'confidence' => $best['confidence'],
            'source' => $best['source'],
            'columns' => $best['columns'],
            'alternatives' => [],
        ];
    }

    /**
     * Score how well a table matches a semantic domain specification.
     *
     * @param string $domainKey
     * @param array<string, mixed> $spec
     * @param string $connection
     * @param string $tableName
     * @param array<string, mixed> $tableMeta
     * @param string|null $overrideTable
     * @param array<string, string> $manualOverrides
     * @return array<string, mixed>|null
     */
    /**
     * Whether a table is named by another owner.
     *
     * The account warehouse and the extended warehouse are different
     * containers, so neither may bind the table the other one names. The
     * character table carries the same roles - account id, items and money -
     * as the account warehouse, so a storage container may never bind it,
     * not even when the character domain itself did not resolve. The two
     * containers and the character domain share one vocabulary, so the rule
     * is one rule and not three spellings.
     */
    private function ownedByAnotherOwner(string $domainKey, string $tableName): bool
    {
        if ($this->namedBy($domainKey === 'warehouse' ? 'ext_warehouse' : 'warehouse', $tableName)) return true;
        if ($domainKey !== 'character' && $this->namedBy('character', $tableName)) return true;
        return false;
    }

    /** Whether a table is named by the aliases and the patterns of one domain. */
    private function namedBy(string $domainKey, string $tableName): bool
    {
        $spec = self::specifications()[$domainKey] ?? null;
        if (!is_array($spec)) return false;
        foreach (($spec['table_aliases'] ?? []) as $alias) {
            if ($tableName === $alias || strcasecmp($tableName, $alias) === 0) return true;
        }
        foreach (($spec['table_patterns'] ?? []) as $pattern) {
            if (preg_match($pattern, $tableName)) return true;
        }
        return false;
    }

    /**
     * The reason a candidate table did not become this container.
     *
     * A container that cannot be published must say what it saw. The role
     * outcomes are the evidence: a column that exists but carries the wrong
     * family is the difference between a container that is absent and a
     * container that is one declaration away.
     *
     * @param array<string, mixed> $colEval
     * @return array<string, mixed>
     */
    private function rejection(string $domainKey, string $tableName, string $connection, string $reason, array $colEval): array
    {
        $roles = [];
        foreach ((array)($colEval['columns'] ?? []) as $role => $info) {
            if (!is_array($info)) {
                continue;
            }
            $roles[$role] = [
                'status' => (string)($info['status'] ?? 'missing'),
                'column' => isset($info['column']) && is_string($info['column']) ? $info['column'] : null,
                'data_type' => isset($info['data_type']) && is_string($info['data_type']) ? $info['data_type'] : null,
            ];
        }
        return [
            'domain' => $domainKey,
            'table' => $tableName,
            'connection' => $connection,
            'reason' => $reason,
            'roles' => $roles,
        ];
    }

    private function scoreTableForDomain(
        string $domainKey,
        array $spec,
        string $connection,
        string $tableName,
        array $tableMeta,
        ?string $overrideTable,
        array $manualOverrides,
        ?array &$rejection = null
    ): ?array {
        $colEval = $this->evaluateColumns($spec['columns'], $tableMeta['columns'] ?? [], $manualOverrides);

        if ($overrideTable !== null) {
            if (strcasecmp($tableName, $overrideTable) !== 0) {
                return null;
            }
            return [
                'connection' => $connection,
                'table' => $tableName,
                'source' => 'override',
                'score' => 1000.0 + $colEval['score'],
                'confidence' => 1.0,
                'columns' => $colEval['columns'],
            ];
        }

        $nameSource = null;
        $nameBonus = 0.0;
        foreach ($spec['table_aliases'] ?? [] as $idx => $alias) {
            if ($tableName === $alias) {
                $nameSource = $idx === 0 ? 'default' : 'alias';
                $nameBonus = $idx === 0 ? 50.0 : 42.0;
                break;
            }
            if (strcasecmp($tableName, $alias) === 0) {
                $nameSource = $idx === 0 ? 'case' : 'alias';
                $nameBonus = $idx === 0 ? 48.0 : 40.0;
                break;
            }
        }

        if ($nameSource === null) {
            foreach ($spec['table_patterns'] ?? [] as $pattern) {
                if (preg_match($pattern, $tableName)) {
                    $nameSource = 'pattern';
                    $nameBonus = 20.0;
                    break;
                }
            }
        }

        // Verify anchor columns
        $anchorsMatched = 0;
        $anchorsTotal = count($spec['anchor_columns'] ?? []);
        foreach ($spec['anchor_columns'] ?? [] as $anchorRole) {
            if (($colEval['columns'][$anchorRole]['status'] ?? '') === 'matched') {
                $anchorsMatched++;
            }
        }

        $minMatched = (int)($spec['min_matched_columns'] ?? 2);
        // Only a table that named this container, or that answered at least
        // one of its roles, is evidence about this container. Every other
        // table in the database is not a candidate and is not reported.
        $plausible = $nameSource !== null || (int)$colEval['matched_count'] > 0;
        if ($colEval['matched_count'] < $minMatched) {
            if ($plausible) {
                $rejection = $this->rejection($domainKey, $tableName, $connection, sprintf(
                    'Only %d of the %d required roles matched this table.',
                    (int)$colEval['matched_count'],
                    $minMatched
                ), $colEval);
            }
            return null;
        }
        if ($anchorsTotal > 0 && $anchorsMatched < $anchorsTotal && $nameSource === null) {
            if ($plausible) {
                $rejection = $this->rejection($domainKey, $tableName, $connection, 'The required anchor roles did not match and the table name does not name this container.', $colEval);
            }
            return null;
        }
        if ($anchorsTotal > 0 && $anchorsMatched === 0) {
            if ($plausible) {
                $rejection = $this->rejection($domainKey, $tableName, $connection, 'No required anchor role matched this table.', $colEval);
            }
            return null;
        }

        // Preferred connection bonus
        $preferredConns = $spec['preferred_connections'] ?? ['MuOnline'];
        $connBonus = ($connection === ($preferredConns[0] ?? '')) ? 5.0 : 0.0;

        $totalScore = $nameBonus + $colEval['score'] + ($anchorsMatched * 12.0) + $connBonus;
        $source = $nameSource ?? 'structure';
        $confidence = min(1.0, round(($colEval['matched_count'] / max(1, count($spec['columns']))) * ($nameSource !== null ? 1.15 : 0.95), 2));

        return [
            'connection' => $connection,
            'table' => $tableName,
            'source' => $source,
            'score' => $totalScore,
            'confidence' => $confidence,
            'columns' => $colEval['columns'],
        ];
    }

    /**
     * Evaluate semantic column roles against a table's physical columns.
     *
     * @param array<string, array<string, mixed>> $colSpecs
     * @param array<string, array<string, mixed>> $availableColumns
     * @param array<string, string> $manualOverrides
     * @return array<string, mixed>
     */
    private function evaluateColumns(array $colSpecs, array $availableColumns, array $manualOverrides): array
    {
        $resolved = [];
        $usedColumns = [];
        $matchedCount = 0;
        $score = 0.0;

        foreach ($colSpecs as $role => $spec) {
            $const = $spec['constant'] ?? null;
            $expectedFamily = $spec['family'] ?? 'any';
            $overrideCol = ($const !== null && isset($manualOverrides[$const]))
                ? $manualOverrides[$const]
                : ($manualOverrides['column.' . $role] ?? null);

            if ($overrideCol !== null && isset($availableColumns[$overrideCol])) {
                $colMeta = $availableColumns[$overrideCol];
                if ($this->isFamilyCompatible($expectedFamily, $colMeta['family'] ?? 'unknown')) {
                    $resolved[$role] = [
                        'role' => $role,
                        'constant' => $const,
                        'label' => $spec['label'],
                        'status' => 'matched',
                        'column' => $overrideCol,
                        'data_type' => $colMeta['data_type'],
                        'max_length' => $colMeta['max_length'],
                        'source' => 'override',
                        'alternatives' => [],
                    ];
                    $usedColumns[strtolower($overrideCol)][] = $role;
                    $matchedCount++;
                    $score += 15.0;
                    continue;
                }
            }

            $matches = [];
            $incompatibleMatches = [];

            // 1. Check exact / case-insensitive aliases
            foreach ($spec['aliases'] ?? [] as $idx => $alias) {
                foreach ($availableColumns as $cName => $cMeta) {
                    if (strcasecmp($cName, $alias) === 0) {
                        if ($this->isFamilyCompatible($expectedFamily, $cMeta['family'] ?? 'unknown')) {
                            $matches[] = [
                                'name' => $cName,
                                'meta' => $cMeta,
                                'source' => $cName === $alias ? ($idx === 0 ? 'default' : 'alias') : 'case',
                                'priority' => $idx === 0 ? 10 : 8,
                            ];
                        } else {
                            $incompatibleMatches[] = $cName;
                        }
                    }
                }
                if (!empty($matches)) {
                    break;
                }
            }

            // 2. Check regex naming patterns if no direct alias matched
            if (empty($matches) && empty($incompatibleMatches)) {
                foreach ($spec['patterns'] ?? [] as $pattern) {
                    foreach ($availableColumns as $cName => $cMeta) {
                        if (preg_match($pattern, $cName)) {
                            if ($this->isFamilyCompatible($expectedFamily, $cMeta['family'] ?? 'unknown')) {
                                $matches[] = [
                                    'name' => $cName,
                                    'meta' => $cMeta,
                                    'source' => 'pattern',
                                    'priority' => 5,
                                ];
                            } else {
                                $incompatibleMatches[] = $cName;
                            }
                        }
                    }
                    if (!empty($matches)) {
                        break;
                    }
                }
            }

            if (count($matches) === 1) {
                $m = $matches[0];
                $resolved[$role] = [
                    'role' => $role,
                    'constant' => $const,
                    'label' => $spec['label'],
                    'status' => 'matched',
                    'column' => $m['name'],
                    'data_type' => $m['meta']['data_type'],
                    'max_length' => $m['meta']['max_length'],
                    'source' => $m['source'],
                    'alternatives' => [],
                ];
                $usedColumns[strtolower($m['name'])][] = $role;
                $matchedCount++;
                $score += $m['priority'];
            } elseif (count($matches) > 1) {
                $alts = array_map(static function (array $m): string {
                    return $m['name'];
                }, $matches);
                $resolved[$role] = [
                    'role' => $role,
                    'constant' => $const,
                    'label' => $spec['label'],
                    'status' => 'ambiguous',
                    'column' => null,
                    'data_type' => null,
                    'max_length' => null,
                    'source' => null,
                    'alternatives' => $alts,
                ];
            } elseif (!empty($incompatibleMatches)) {
                $resolved[$role] = [
                    'role' => $role,
                    'constant' => $const,
                    'label' => $spec['label'],
                    'status' => 'incompatible',
                    'column' => $incompatibleMatches[0],
                    'data_type' => $availableColumns[$incompatibleMatches[0]]['data_type'] ?? null,
                    'max_length' => $availableColumns[$incompatibleMatches[0]]['max_length'] ?? null,
                    'source' => 'incompatible',
                    'alternatives' => [],
                ];
                $score -= 8.0;
            } else {
                $resolved[$role] = [
                    'role' => $role,
                    'constant' => $const,
                    'label' => $spec['label'],
                    'status' => 'missing',
                    'column' => null,
                    'data_type' => null,
                    'max_length' => null,
                    'source' => null,
                    'alternatives' => [],
                ];
            }
        }

        // Prevent two semantic roles in the same domain from silently mapping to the same physical column
        foreach ($usedColumns as $roles) {
            if (count($roles) > 1) {
                foreach ($roles as $r) {
                    $resolved[$r]['status'] = 'ambiguous';
                    $resolved[$r]['alternatives'] = [$resolved[$r]['column']];
                    $resolved[$r]['column'] = null;
                    $matchedCount = max(0, $matchedCount - 1);
                }
            }
        }

        return [
            'columns' => $resolved,
            'matched_count' => $matchedCount,
            'score' => $score,
        ];
    }

    /**
     * Detect inline master level columns on the Character table (e.g. XTeam / MuEmu / IGCN inline master level).
     *
     * @param array<string, mixed> $characterDomain
     * @param array<string, mixed> $catalog
     * @param array<string, string> $manualOverrides
     * @return array<string, mixed>|null
     */
    private function resolveInlineMasterLevel(array $characterDomain, array $catalog, array $manualOverrides): ?array
    {
        $conn = $characterDomain['connection'];
        $table = $characterDomain['table'];
        $available = $catalog['connections'][$conn]['tables'][$table]['columns'] ?? [];
        if (empty($available)) {
            return null;
        }

        $spec = self::domainSpecifications()['master_level'];
        $colEval = $this->evaluateColumns($spec['columns'], $available, $manualOverrides);
        if (($colEval['columns']['master_level']['status'] ?? '') !== 'matched') {
            return null;
        }

        return [
            'domain' => 'master_level',
            'label' => $spec['label'] . ' (Inline on Character)',
            'status' => 'matched',
            'inline' => true,
            'connection' => $conn,
            'table' => $table,
            'confidence' => 0.9,
            'source' => 'inline_character',
            'columns' => $colEval['columns'],
            'alternatives' => [],
        ];
    }

    /**
     * Automatically discover all game currencies across CashShop, Credits, MEMB_INFO, and Character tables.
     *
     * @param array<string, array<string, mixed>> $domains
     * @param array<string, mixed> $catalog
     * @return array<string, array<string, mixed>>
     */
    private function discoverCurrencies(array $domains, array $catalog): array
    {
        $currencies = [];

        // 1. CashShop currencies
        if (($domains['cashshop']['status'] ?? '') === 'matched') {
            $cs = $domains['cashshop'];
            $idCol = $cs['columns']['account_id']['column'] ?? 'AccountID';
            foreach (self::canonicalCurrencies() as $bCode => $entry) {
                if ($entry['domain'] !== 'cashshop') continue;
                $col = $cs['columns'][$entry['role']]['column'] ?? null;
                if ($col !== null) {
                    $item = [
                        'code' => $bCode,
                        'business_code' => $bCode,
                        'label' => $entry['label'],
                        'scope' => $entry['scope'],
                        'owner' => $entry['owner'],
                        'connection' => $cs['connection'],
                        'table' => $cs['table'],
                        'identifier_column' => $idCol,
                        'value_column' => $col,
                        'active' => $entry['default_active'],
                    ];
                    $currencies[$bCode] = $item;
                    $currencies[$entry['legacy_code']] = $item;
                }
            }
        }

        // 2. Legacy Credits (MEMB_CREDITS)
        if (($domains['legacy_credits']['status'] ?? '') === 'matched') {
            $mc = $domains['legacy_credits'];
            $idCol = $mc['columns']['account_id']['column'] ?? 'memb___id';
            foreach (self::canonicalCurrencies() as $bCode => $entry) {
                if ($entry['domain'] !== 'legacy_credits') continue;
                $valCol = $mc['columns'][$entry['role']]['column'] ?? null;
                if ($valCol !== null) {
                    $item = [
                        'code' => $bCode,
                        'business_code' => $bCode,
                        'label' => $entry['label'],
                        'scope' => $entry['scope'],
                        'owner' => $entry['owner'],
                        'connection' => $mc['connection'],
                        'table' => $mc['table'],
                        'identifier_column' => $idCol,
                        'value_column' => $valCol,
                        'active' => $entry['default_active'],
                    ];
                    $currencies[$bCode] = $item;
                    $currencies[$entry['legacy_code']] = $item;
                }
            }
        }

        // 3. Character-scoped currencies (Zen, inline Ruud, inline GoblinPoint)
        if (($domains['character']['status'] ?? '') === 'matched') {
            $chr = $domains['character'];
            $charCol = $chr['columns']['name']['column'] ?? 'Name';
            foreach (self::canonicalCurrencies() as $bCode => $entry) {
                if ($entry['domain'] !== 'character') continue;
                $zenCol = $chr['columns'][$entry['role']]['column'] ?? null;
                if ($zenCol !== null) {
                    $item = [
                        'code' => $bCode,
                        'business_code' => $bCode,
                        'label' => $entry['label'],
                        'scope' => $entry['scope'],
                        'owner' => $entry['owner'],
                        'connection' => $chr['connection'],
                        'table' => $chr['table'],
                        'identifier_column' => $charCol,
                        'value_column' => $zenCol,
                        'active' => $entry['default_active'],
                    ];
                    $currencies[$bCode] = $item;
                    $currencies[$entry['legacy_code']] = $item;
                }
            }
            $chrTableCols = $catalog['connections'][$chr['connection']]['tables'][$chr['table']]['columns'] ?? [];
            foreach ($chrTableCols as $cName => $cMeta) {
                if ($cMeta['family'] === 'numeric' && preg_match('/^(?:ruud|ruud_?money)$/i', $cName) && !isset($currencies['ruud'])) {
                    $currencies['ruud'] = [
                        'code' => 'ruud',
                        'label' => 'Ruud',
                        'scope' => 'character',
                        'connection' => $chr['connection'],
                        'table' => $chr['table'],
                        'identifier_column' => $charCol,
                        'value_column' => $cName,
                    ];
                }
            }
        }

        // 4. Account Warehouse Zen
        if (($domains['warehouse']['status'] ?? '') === 'matched') {
            $wh = $domains['warehouse'];
            $idCol = $wh['columns']['account_id']['column'] ?? 'AccountID';
            $moneyCol = $wh['columns']['money']['column'] ?? null;
            if ($moneyCol !== null) {
                $currencies['warehouse_zen'] = [
                    'code' => 'warehouse_zen',
                    'label' => 'Warehouse Zen',
                    'scope' => 'account',
                    'connection' => $wh['connection'],
                    'table' => $wh['table'],
                    'identifier_column' => $idCol,
                    'value_column' => $moneyCol,
                ];
            }
        }

        // 5. Custom currency columns on MEMB_INFO (e.g., WCoinC, Credits, VipMoney)
        if (($domains['account']['status'] ?? '') === 'matched') {
            $acc = $domains['account'];
            $idCol = $acc['columns']['username']['column'] ?? 'memb___id';
            $accCols = $catalog['connections'][$acc['connection']]['tables'][$acc['table']]['columns'] ?? [];
            foreach ($accCols as $cName => $cMeta) {
                if ($cMeta['family'] !== 'numeric') {
                    continue;
                }
                if (preg_match('/^(?:wcoinc|wcoinp|goblin_?points?|web_?credits|vip_?money|donate_?points?)$/i', $cName)) {
                    $code = strtolower((string)preg_replace('/[^a-zA-Z0-9]/', '', $cName));
                    if (!isset($currencies[$code])) {
                        $currencies[$code] = [
                            'code' => $code,
                            'label' => $cName,
                            'scope' => 'account',
                            'connection' => $acc['connection'],
                            'table' => $acc['table'],
                            'identifier_column' => $idCol,
                            'value_column' => $cName,
                        ];
                    }
                }
            }
        }

        return $currencies;
    }

    /**
     * Discover available event ranking tables in the game database.
     *
     * @param array<string, mixed> $catalog
     * @return array<string, array<string, mixed>>
     */
    private function discoverEventTables(array $catalog): array
    {
        $events = [];
        $knownEvents = [
            'bloodcastle' => ['RankingBloodCastle', 'EVENT_INFO_BC', 'BLOODCASTLE_POINT_5TH', 'T_BloodCastle'],
            'chaoscastle' => ['RankingChaosCastle', 'EVENT_INFO_CC', 'T_ChaosCastle'],
            'devilsquare' => ['RankingDevilSquare', 'EVENT_INFO', 'DEVILSQUARE_INFORMATION', 'T_DevilSquare'],
            'illusiontemple' => ['RankingIllusionTemple', 'EVENT_INFO_IT', 'T_IllusionTemple'],
            'duel' => ['RankingDuel', 'T_DuelRanking'],
            'battleroyale' => ['RankingBattleRoyale'],
            'pvpchampionship' => ['RankingPvpChampionship'],
            'tvt' => ['RankingTvT'],
            'gvg' => ['RankingGvG'],
            'event_score' => ['T_EventScore'],
        ];

        foreach ($catalog['connections'] ?? [] as $conn => $cat) {
            foreach ($cat['tables'] ?? [] as $tName => $tMeta) {
                foreach ($knownEvents as $eventKey => $aliases) {
                    foreach ($aliases as $alias) {
                        if (strcasecmp($tName, $alias) === 0) {
                            // Prefer the game catalog; never silently replace it with an account copy.
                            if (isset($events[$eventKey]) && ($events[$eventKey]['connection'] === 'MuOnline' || $conn !== 'MuOnline')) continue;
                            $events[$eventKey] = [
                                'event' => $eventKey,
                                'connection' => $conn,
                                'table' => $tName,
                                'schema' => $tMeta['schema'] ?? 'dbo',
                                'database' => $cat['database_name'] ?? null,
                                'columns' => array_keys($tMeta['columns']),
                            ];
                        }
                    }
                }
            }
        }
        return $events;
    }

    /**
     * Discover offline attack / store / leveling tables.
     *
     * @param array<string, mixed> $catalog
     * @return array<string, array<string, string>>
     */
    private function discoverOfflineSystems(array $catalog): array
    {
        $found = [];
        $candidates = [
            'custom_attack' => ['CustomAttack', 'OffAttack', 'OfflineAttack'],
            'custom_store' => ['CustomStore', 'OffTrade', 'OfflineStore'],
            'offline_leveling' => ['OfflineLevelling', 'IGC_OfflineLevelling'],
        ];
        foreach ($catalog['connections'] ?? [] as $conn => $cat) {
            foreach ($cat['tables'] ?? [] as $tName => $tableMeta) {
                foreach ($candidates as $key => $aliases) {
                    foreach ($aliases as $alias) {
                        if (strcasecmp($tName, $alias) === 0) {
                            $activity = ['connection' => $conn, 'table' => $tName];
                            $columns = [];
                            foreach ($tableMeta['columns'] ?? [] as $column => $_meta) {
                                $columns[strtolower($column)] = $column;
                            }
                            foreach (['accountid', 'memb___id', 'account', 'userid'] as $aliasKey) {
                                if (isset($columns[$aliasKey])) {
                                    $activity['owner'] = 'account';
                                    $activity['key'] = $columns[$aliasKey];
                                    break;
                                }
                            }
                            if (!isset($activity['owner'])) {
                                foreach (['name', 'charname', 'charactername'] as $aliasKey) {
                                    if (isset($columns[$aliasKey])) {
                                        $activity['owner'] = 'character';
                                        $activity['key'] = $columns[$aliasKey];
                                        break;
                                    }
                                }
                            }
                            foreach (['isactive', 'active', 'offlinemode', 'offlinestatus', 'offline', 'status'] as $aliasKey) {
                                if (isset($columns[$aliasKey])) {
                                    $activity['active_column'] = $columns[$aliasKey];
                                    break;
                                }
                            }
                            $found[$key] = $activity;
                        }
                    }
                }
            }
        }
        // Some emulators keep offline attack/store flags directly on Character.
        foreach ($catalog['connections'] ?? [] as $conn => $cat) {
            foreach ($cat['tables'] ?? [] as $tName => $tableMeta) {
                if (strcasecmp($tName, 'Character') !== 0) continue;
                $columns = [];
                foreach ($tableMeta['columns'] ?? [] as $column => $_meta) $columns[strtolower($column)] = $column;
                $owner = $columns['accountid'] ?? $columns['memb___id'] ?? null;
                foreach (['customattackoffline', 'customstoreoffline', 'offlineattack', 'offlinestore'] as $flag) {
                    if (!isset($columns[$flag])) continue;
                    $activity = ['connection' => $conn, 'table' => $tName, 'active_column' => $columns[$flag]];
                    if ($owner !== null) {
                        $activity['owner'] = 'account';
                        $activity['key'] = $owner;
                    }
                    $found['character_' . $flag] = $activity;
                }
            }
        }
        return $found;
    }

    /**
     * Infer the closest behavioral adapter family from structural evidence.
     *
     * @param array<string, array<string, mixed>> $domains
     * @param array<string, mixed> $catalog
     * @return string
     */
    private function inferAdapterFamily(array $domains, array $catalog): string
    {
        // Check for Kayito 0.97k signatures (website identity addon or 10-byte ResetCount/GrandResetCount)
        $accConn = $domains['account']['connection'] ?? 'Me_MuOnline';
        $accTable = (string)($domains['account']['table'] ?? '');
        $tables = $catalog['connections'][$accConn]['tables'] ?? [];
        $gameTables = $catalog['connections']['MuOnline']['tables'] ?? [];
        $chrCols = $domains['character']['columns'] ?? [];
        $invBytes = (int)($chrCols['inventory']['max_length'] ?? 0);
        $hasKayitoAddon = isset($tables['ZendaWeb_KAYITO_ACCOUNTS']) || isset($tables['ZendaWeb_KAYITO_ACCOUNT_IDS']) || isset($gameTables['ZendaWeb_KAYITO_ACCOUNTS']);
        $hasKayitoColumns = (isset($chrCols['resets']['column']) && strcasecmp((string)$chrCols['resets']['column'], 'ResetCount') === 0)
            || (isset($chrCols['grand_resets']['column']) && strcasecmp((string)$chrCols['grand_resets']['column'], 'GrandResetCount') === 0);
        $is10Byte = $invBytes === 760 || (isset($domains['warehouse']['columns']['items']['max_length']) && (int)$domains['warehouse']['columns']['items']['max_length'] === 1200);

        if ($hasKayitoAddon || ($is10Byte && $hasKayitoColumns) || strcasecmp($accTable, 'ZendaWeb_KAYITO_ACCOUNTS') === 0) {
            return 'kayito97k';
        }

        // Check for Season 21 indexed character slots
        $acCols = $domains['account_character']['columns'] ?? [];
        $chrCols = $domains['character']['columns'] ?? [];
        if (($acCols['idx_slot_1']['status'] ?? '') === 'matched' && ($chrCols['character_index']['status'] ?? '') === 'matched') {
            if (($domains['gens']['table'] ?? '') === 'IGC_Gens' || ($domains['cashshop']['table'] ?? '') === 'T_InGameShop_Point') {
                return 'igcn-s21';
            }
            return 'mudevs-s21';
        }

        // Check for IGCN signatures
        if (strcasecmp((string)($domains['gens']['table'] ?? ''), 'IGC_Gens') === 0
            || strcasecmp((string)($domains['master_level']['table'] ?? ''), 'T_SkillTree_Info') === 0
            || strcasecmp((string)($domains['cashshop']['table'] ?? ''), 'T_InGameShop_Point') === 0) {
            return 'igcn';
        }

        // Check for SPK signatures (Character.m_Resets / Character.m_GrandResets or CashShopData.AT)
        if (strcasecmp((string)($chrCols['resets']['column'] ?? ''), 'm_Resets') === 0
            || (($domains['cashshop']['columns']['at']['status'] ?? '') === 'matched')) {
            return 'spk';
        }

        // Check for Custom (Resets / GrandResets plural naming)
        if (strcasecmp((string)($chrCols['resets']['column'] ?? ''), 'Resets') === 0
            && strcasecmp((string)($chrCols['grand_resets']['column'] ?? ''), 'GrandResets') === 0) {
            return 'custom';
        }

        return 'xteam';
    }

    private function isFamilyCompatible(string $expected, string $actual): bool
    {
        if ($expected === 'any' || $expected === 'unknown' || $actual === 'unknown') {
            return true;
        }
        return $expected === $actual;
    }
}
