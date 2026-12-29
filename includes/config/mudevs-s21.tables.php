<?php
/**
 * MUDevs Season 21 database mappings from the supplied MuOnline Create Script.sql.
 * Schema source SHA-256: 7d6686c49a65d26e53a29d14c167700a22bceda805505aa195c09af0351298a0
 * Base class stats checked against supplied DefaultClassType seeds.
 * Evolution names/IDs and map labels come from official WebEngine 1.2.7's shared catalog.
 * All editable identifiers below exist in that supplied DDL; live schema verification
 * and configured module capabilities still determine what may run on a deployment.
 */
if (!function_exists('webengine_define_game_mapping')) {
    function webengine_define_game_mapping(string $name, string $value): void {
        if (!defined($name)) define($name, $value);
    }
}

webengine_define_game_mapping('_TBL_MI_', 'MEMB_INFO');
	webengine_define_game_mapping('_CLMN_USERNM_', 'memb___id');
	webengine_define_game_mapping('_CLMN_PASSWD_', 'memb__pwd');
	webengine_define_game_mapping('_CLMN_MEMBID_', 'memb_guid');
	webengine_define_game_mapping('_CLMN_EMAIL_', 'mail_addr');
	webengine_define_game_mapping('_CLMN_BLOCCODE_', 'bloc_code');
	webengine_define_game_mapping('_CLMN_SNONUMBER_', 'sno__numb');
	webengine_define_game_mapping('_CLMN_MEMBNAME_', 'memb_name');
	webengine_define_game_mapping('_CLMN_CTLCODE_', 'ctl1_code');

webengine_define_game_mapping('_TBL_MS_', 'MEMB_STAT');
	webengine_define_game_mapping('_CLMN_CONNSTAT_', 'ConnectStat');
	webengine_define_game_mapping('_CLMN_MS_MEMBID_', 'memb___id');
	webengine_define_game_mapping('_CLMN_MS_GS_', 'ServerName');
	webengine_define_game_mapping('_CLMN_MS_IP_', 'IP');
	webengine_define_game_mapping('_CLMN_MS_ONLINEHRS_', 'OnlineHours');
	
webengine_define_game_mapping('_TBL_AC_', 'AccountCharacter');
	webengine_define_game_mapping('_CLMN_AC_ID_', 'Id');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_1_', 'GameID1');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_2_', 'GameID2');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_3_', 'GameID3');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_4_', 'GameID4');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_5_', 'GameID5');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_6_', 'GameID6');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_7_', 'GameID7');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_8_', 'GameID8');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_9_', 'GameID9');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_10_', 'GameID10');
	webengine_define_game_mapping('_CLMN_GAMEIDC_', 'GameIDC');
	webengine_define_game_mapping('_CLMN_WHEXPANSION_', 'ExtWarehouse');
	webengine_define_game_mapping('_CLMN_AC_ACCIDX_', 'AccountIndex');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_1_', 'CharacterIndex_1');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_2_', 'CharacterIndex_2');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_3_', 'CharacterIndex_3');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_4_', 'CharacterIndex_4');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_5_', 'CharacterIndex_5');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_6_', 'CharacterIndex_6');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_7_', 'CharacterIndex_7');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_8_', 'CharacterIndex_8');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_9_', 'CharacterIndex_9');
	webengine_define_game_mapping('_CLMN_AC_CHARIDX_10_', 'CharacterIndex_10');
	
webengine_define_game_mapping('_TBL_CHR_', 'Character');
	webengine_define_game_mapping('_CLMN_CHR_NAME_', 'Name');
	webengine_define_game_mapping('_CLMN_CHR_ACCID_', 'AccountID');
	webengine_define_game_mapping('_CLMN_CHR_CLASS_', 'Class');
	webengine_define_game_mapping('_CLMN_CHR_ZEN_', 'Money');
	webengine_define_game_mapping('_CLMN_CHR_LVL_', 'cLevel');
	webengine_define_game_mapping('_CLMN_CHR_EXP_', 'Experience');
	webengine_define_game_mapping('_CLMN_CHR_RSTS_', 'ResetCount');
	webengine_define_game_mapping('_CLMN_CHR_GRSTS_', 'MasterResetCount');
	webengine_define_game_mapping('_CLMN_CHR_LVLUP_POINT_', 'LevelUpPoint');
	webengine_define_game_mapping('_CLMN_CHR_STAT_STR_', 'Strength');
	webengine_define_game_mapping('_CLMN_CHR_STAT_AGI_', 'Dexterity');
	webengine_define_game_mapping('_CLMN_CHR_STAT_VIT_', 'Vitality');
	webengine_define_game_mapping('_CLMN_CHR_STAT_ENE_', 'Energy');
	webengine_define_game_mapping('_CLMN_CHR_STAT_CMD_', 'Leadership');
	webengine_define_game_mapping('_CLMN_CHR_PK_KILLS_', 'PkCount');
	webengine_define_game_mapping('_CLMN_CHR_PK_LEVEL_', 'PkLevel');
	webengine_define_game_mapping('_CLMN_CHR_PK_TIME_', 'PkTime');
	webengine_define_game_mapping('_CLMN_CHR_MAP_', 'MapNumber');
	webengine_define_game_mapping('_CLMN_CHR_MAP_X_', 'MapPosX');
	webengine_define_game_mapping('_CLMN_CHR_MAP_Y_', 'MapPosY');
	webengine_define_game_mapping('_CLMN_CHR_MAGIC_L_', 'MagicList');
	webengine_define_game_mapping('_CLMN_CHR_INV_', 'Inventory');
	webengine_define_game_mapping('_CLMN_CHR_QUEST_', 'Quest');
	webengine_define_game_mapping('_CLMN_CHR_CHARIDX_', 'CharacterIndex');

webengine_define_game_mapping('_TBL_MASTERLVL_', 'MasterSkillTree');
	webengine_define_game_mapping('_CLMN_ML_NAME_', 'Name');
	webengine_define_game_mapping('_CLMN_ML_LVL_', 'MasterLevel');
	webengine_define_game_mapping('_CLMN_ML_EXP_', 'MasterExperience');
	webengine_define_game_mapping('_CLMN_ML_POINT_', 'MasterPoint');
	webengine_define_game_mapping('_CLMN_ML_SKILL_', 'MasterSkill');
	webengine_define_game_mapping('_CLMN_ML_CHARIDX_', 'CharacterIndex');

webengine_define_game_mapping('_TBL_MUCASTLE_DATA_', 'MuCastle_DATA');
	webengine_define_game_mapping('_CLMN_MCD_MAPSRVGRP_', 'MAP_SVR_GROUP');
	webengine_define_game_mapping('_CLMN_MCD_START_', 'SIEGE_START_DATE');
	webengine_define_game_mapping('_CLMN_MCD_END_', 'SIEGE_END_DATE');
	webengine_define_game_mapping('_CLMN_MCD_ENDED_', 'SIEGE_ENDED');
	webengine_define_game_mapping('_CLMN_MCD_LIST_SET_', 'SIEGE_GUILDLIST_SETTED');
	webengine_define_game_mapping('_CLMN_MCD_GUILD_OWNER_', 'OWNER_GUILD');
	webengine_define_game_mapping('_CLMN_MCD_MONEY_', 'MONEY');
	webengine_define_game_mapping('_CLMN_MCD_TRC_', 'TAX_RATE_CHAOS');
	webengine_define_game_mapping('_CLMN_MCD_TRS_', 'TAX_RATE_STORE');
	webengine_define_game_mapping('_CLMN_MCD_THZ_', 'TAX_HUNT_ZONE');
	webengine_define_game_mapping('_CLMN_MCD_OCCUPY_', 'CASTLE_OCCUPY');
	
webengine_define_game_mapping('_TBL_GUILD_', 'Guild');
	webengine_define_game_mapping('_CLMN_GUILD_NUMBER_', 'Number');
	webengine_define_game_mapping('_CLMN_GUILD_NAME_', 'G_Name');
	webengine_define_game_mapping('_CLMN_GUILD_LOGO_', 'G_Mark');
	webengine_define_game_mapping('_CLMN_GUILD_SCORE_', 'G_Score');
	webengine_define_game_mapping('_CLMN_GUILD_MASTER_', 'G_Master');
	webengine_define_game_mapping('_CLMN_GUILD_NOTICE_', 'G_Notice');
	webengine_define_game_mapping('_CLMN_GUILD_UNION_', 'G_Union');
	
webengine_define_game_mapping('_TBL_GUILDMEMB_', 'GuildMember');
	webengine_define_game_mapping('_CLMN_GUILDMEMB_CHAR_', 'Name');
	webengine_define_game_mapping('_CLMN_GUILDMEMB_NAME_', 'G_Name');
	webengine_define_game_mapping('_CLMN_GUILDMEMB_LEVEL_', 'G_Level');
	webengine_define_game_mapping('_CLMN_GUILDMEMB_STATUS_', 'G_Status');
	
webengine_define_game_mapping('_TBL_MUCASTLE_RS_', 'MuCastle_REG_SIEGE');
	webengine_define_game_mapping('_CLMN_MCRS_MAPSRVGRP_', 'MAP_SVR_GROUP');
	webengine_define_game_mapping('_CLMN_MCRS_MARKS_', 'REG_MARKS');
	webengine_define_game_mapping('_CLMN_MCRS_GIVEUP_', 'IS_GIVEUP');
	webengine_define_game_mapping('_CLMN_MCRS_GUILD_', 'REG_SIEGE_GUILD');
	webengine_define_game_mapping('_CLMN_MCRS_SEQNUM_', 'SEQ_NUM');
	
webengine_define_game_mapping('_TBL_MUCASTLE_SGL_', 'MuCastle_SIEGE_GUILDLIST');
	webengine_define_game_mapping('_CLMN_MCSGL_MAPSRVGRP_', 'MAP_SVR_GROUP');
	webengine_define_game_mapping('_CLMN_MCSGL_GNAME_', 'GUILD_NAME');
	webengine_define_game_mapping('_CLMN_MCSGL_GID_', 'GUILD_ID');
	webengine_define_game_mapping('_CLMN_MCSGL_GINV_', 'GUILD_INVOLVED');
	webengine_define_game_mapping('_CLMN_MCSGL_GSCORE_', 'GUILD_SCORE');
	
webengine_define_game_mapping('_TBL_GENS_', 'Gens_Rank');
	webengine_define_game_mapping('_CLMN_GENS_NAME_', 'Name');
	webengine_define_game_mapping('_CLMN_GENS_TYPE_', 'Family');
	webengine_define_game_mapping('_CLMN_GENS_POINT_', 'Contribution');
	webengine_define_game_mapping('_CLMN_GENS_CHARIDX_', 'CharacterIndex');
	
webengine_define_game_mapping('_TBL_VIP_', 'MEMB_INFO');
	webengine_define_game_mapping('_CLMN_VIP_ID_', 'memb___id');
	webengine_define_game_mapping('_CLMN_VIP_DATE_', 'AccountExpireDate');
	webengine_define_game_mapping('_CLMN_VIP_TYPE_', 'AccountLevel');
	
webengine_define_game_mapping('_TBL_ENHANCE_', 'EnhanceSkillTree');
    webengine_define_game_mapping('_CLMN_ENH_NAME_', 'Name');
    webengine_define_game_mapping('_CLMN_ENH_POINT_', 'EnhancePoint');
    webengine_define_game_mapping('_CLMN_ENH_SKILL_', 'EnhanceSkill');
    webengine_define_game_mapping('_CLMN_ENH_PASSIVE_', 'EnhanceSkillPassive');
    webengine_define_game_mapping('_CLMN_ENH_CHARIDX_', 'CharacterIndex');

webengine_define_game_mapping('_TBL_CASHSHOP_', 'CashShopData');
    webengine_define_game_mapping('_CLMN_CASH_ACCOUNT_', 'AccountID');
    webengine_define_game_mapping('_CLMN_CASH_WCOINC_', 'WCoinC');
    webengine_define_game_mapping('_CLMN_CASH_WCOINP_', 'WCoinP');
    webengine_define_game_mapping('_CLMN_CASH_GOBLIN_', 'GoblinPoint');

// No IGCN table file is included: shared content defines no database constants.
$custom = require __DIR__.'/season21-content.php';
$muDevsBaseStats = [
    32=>['str'=>22,'agi'=>25,'vit'=>20,'ene'=>15,'cmd'=>0],
    48=>['str'=>26,'agi'=>26,'vit'=>26,'ene'=>26,'cmd'=>0],
    160=>['str'=>20,'agi'=>18,'vit'=>20,'ene'=>25,'cmd'=>0],
    224=>['str'=>15,'agi'=>20,'vit'=>23,'ene'=>25,'cmd'=>0],
];
foreach ($custom['character_class'] as &$muDevsClass) {
    $muDevsFamily = $muDevsClass['class_group'];
    if (isset($muDevsBaseStats[$muDevsFamily])) $muDevsClass['base_stats'] = $muDevsBaseStats[$muDevsFamily];
}
unset($muDevsClass, $muDevsBaseStats, $muDevsFamily);
