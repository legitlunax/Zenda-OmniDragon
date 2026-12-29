<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.7
 * @author Lautaro Angelico <https://lautaroangelico.com/>
 * @copyright (c) 2013-2026 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * https://opensource.org/licenses/MIT
 */


/**
 * IGCN Season 21 catalog ported from official WebEngine CMS 1.2.7.
 * Source: https://github.com/lautaroangelico/WebEngine/blob/5cf16f1284abb970e29bde2a937dbec412d1bc94/includes/config/igcn.tables.php
 * Schema identifiers remain customizable through AdminCP Server Mode.
 * These definitions do not assert that a particular live vendor database was verified.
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
	
webengine_define_game_mapping('_TBL_AC_', 'AccountCharacter');
	webengine_define_game_mapping('_CLMN_AC_ID_', 'Id');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_1_', 'GameID1');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_2_', 'GameID2');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_3_', 'GameID3');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_4_', 'GameID4');
	webengine_define_game_mapping('_CLMN_AC_GAMEID_5_', 'GameID5');
	webengine_define_game_mapping('_CLMN_GAMEIDC_', 'GameIDC');
	webengine_define_game_mapping('_CLMN_WHEXPANSION_', 'WarehouseExpansion');
	webengine_define_game_mapping('_CLMN_SECCODE_', 'SecCode');
	
webengine_define_game_mapping('_TBL_CHR_', 'Character');
	webengine_define_game_mapping('_CLMN_CHR_NAME_', 'Name');
	webengine_define_game_mapping('_CLMN_CHR_ACCID_', 'AccountID');
	webengine_define_game_mapping('_CLMN_CHR_CLASS_', 'Class');
	webengine_define_game_mapping('_CLMN_CHR_ZEN_', 'Money');
	webengine_define_game_mapping('_CLMN_CHR_LVL_', 'cLevel');
	webengine_define_game_mapping('_CLMN_CHR_EXP_', 'Experience');
	webengine_define_game_mapping('_CLMN_CHR_RSTS_', 'RESETS');
	webengine_define_game_mapping('_CLMN_CHR_GRSTS_', 'GrandResets');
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

webengine_define_game_mapping('_TBL_MASTERLVL_', 'Character');
	webengine_define_game_mapping('_CLMN_ML_NAME_', 'Name');
	webengine_define_game_mapping('_CLMN_ML_LVL_', 'mLevel');
	webengine_define_game_mapping('_CLMN_ML_EXP_', 'mlExperience');
	webengine_define_game_mapping('_CLMN_ML_NEXP_', 'mlNextExp');
	webengine_define_game_mapping('_CLMN_ML_POINT_', 'mlPoint');
	webengine_define_game_mapping('_CLMN_ML_I4SP_', 'i4thSkillPoint');
	
webengine_define_game_mapping('_TBL_MC_', 'MEMB_CREDITS');
	webengine_define_game_mapping('_CLMN_MC_ID_', 'memb___id');
	webengine_define_game_mapping('_CLMN_MC_CREDITS_', 'credits');
	webengine_define_game_mapping('_CLMN_MC_USED_', 'used');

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
	
webengine_define_game_mapping('_TBL_GENS_', 'IGC_Gens');
	webengine_define_game_mapping('_CLMN_GENS_NAME_', 'Name');
	webengine_define_game_mapping('_CLMN_GENS_TYPE_', 'Influence');
	webengine_define_game_mapping('_CLMN_GENS_RANK_', 'Class');
	webengine_define_game_mapping('_CLMN_GENS_POINT_', 'Points');
	
webengine_define_game_mapping('_TBL_VIP_', 'T_VIPList');
	webengine_define_game_mapping('_CLMN_VIP_ID_', 'AccountID');
	webengine_define_game_mapping('_CLMN_VIP_DATE_', 'Date');
	webengine_define_game_mapping('_CLMN_VIP_TYPE_', 'Type');

webengine_define_game_mapping('_TBL_CH_', 'ConnectionHistory');
	webengine_define_game_mapping('_CLMN_CH_ID_', 'ID');
	webengine_define_game_mapping('_CLMN_CH_ACCID_', 'AccountID');
	webengine_define_game_mapping('_CLMN_CH_SRVNM_', 'ServerName');
	webengine_define_game_mapping('_CLMN_CH_IP_', 'IP');
	webengine_define_game_mapping('_CLMN_CH_DATE_', 'Date');
	webengine_define_game_mapping('_CLMN_CH_STATE_', 'State');
	webengine_define_game_mapping('_CLMN_CH_HWID_', 'HWID');
	
// Shared content has no database constants and is safe for vendor-specific adapters.
$custom = require __DIR__.'/season21-content.php';
