<?php
/** Native Kayito 0.97k mappings, vendor commit 2bd0991436c5f2b654e098b466a85207564e6e7a.
 * Numeric member identity belongs to WebEngine-owned objects, not the native account table.
 */
if(!function_exists('webengine_define_game_mapping')){
    function webengine_define_game_mapping(string $name,string $value):void{if(!defined($name))define($name,$value);}
}
if(!defined('WEBENGINE_GAME_CAPABILITIES'))define('WEBENGINE_GAME_CAPABILITIES',[
    'leadership'=>false,'master_progression'=>false,'gens'=>false,'castle_siege'=>false,
    'guild_unions'=>false,'guild_ranks'=>false,'account_control_code'=>false,'event_weekly_scores'=>false,'modern_event_rankings'=>false,
    'website_account_identity'=>true,'case_sensitive_password'=>true,
]);
if(!defined('WEBENGINE_GAME_LIMITS'))define('WEBENGINE_GAME_LIMITS',['guild_members'=>40]);
webengine_define_game_mapping('_TBL_MI_', 'ZendaWeb_KAYITO_ACCOUNTS');
webengine_define_game_mapping('_CLMN_USERNM_', 'memb___id');
webengine_define_game_mapping('_CLMN_PASSWD_', 'memb__pwd');
webengine_define_game_mapping('_CLMN_MEMBID_', 'memb_guid');
webengine_define_game_mapping('_CLMN_EMAIL_', 'mail_addr');
webengine_define_game_mapping('_CLMN_BLOCCODE_', 'bloc_code');
webengine_define_game_mapping('_CLMN_SNONUMBER_', 'sno__numb');
webengine_define_game_mapping('_CLMN_MEMBNAME_', 'memb_name');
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
webengine_define_game_mapping('_CLMN_GAMEIDC_', 'GameIDC');
webengine_define_game_mapping('_TBL_CHR_', 'Character');
webengine_define_game_mapping('_CLMN_CHR_NAME_', 'Name');
webengine_define_game_mapping('_CLMN_CHR_ACCID_', 'AccountID');
webengine_define_game_mapping('_CLMN_CHR_CLASS_', 'Class');
webengine_define_game_mapping('_CLMN_CHR_ZEN_', 'Money');
webengine_define_game_mapping('_CLMN_CHR_LVL_', 'cLevel');
webengine_define_game_mapping('_CLMN_CHR_EXP_', 'Experience');
webengine_define_game_mapping('_CLMN_CHR_BLOCK_', 'CtlCode');
webengine_define_game_mapping('_CLMN_CHR_RSTS_', 'ResetCount');
webengine_define_game_mapping('_CLMN_CHR_GRSTS_', 'GrandResetCount');
webengine_define_game_mapping('_CLMN_CHR_LVLUP_POINT_', 'LevelUpPoint');
webengine_define_game_mapping('_CLMN_CHR_STAT_STR_', 'Strength');
webengine_define_game_mapping('_CLMN_CHR_STAT_AGI_', 'Dexterity');
webengine_define_game_mapping('_CLMN_CHR_STAT_VIT_', 'Vitality');
webengine_define_game_mapping('_CLMN_CHR_STAT_ENE_', 'Energy');
webengine_define_game_mapping('_CLMN_CHR_PK_KILLS_', 'PkCount');
webengine_define_game_mapping('_CLMN_CHR_PK_LEVEL_', 'PkLevel');
webengine_define_game_mapping('_CLMN_CHR_PK_TIME_', 'PkTime');
webengine_define_game_mapping('_CLMN_CHR_MAP_', 'MapNumber');
webengine_define_game_mapping('_CLMN_CHR_MAP_X_', 'MapPosX');
webengine_define_game_mapping('_CLMN_CHR_MAP_Y_', 'MapPosY');
webengine_define_game_mapping('_CLMN_CHR_MAGIC_L_', 'MagicList');
webengine_define_game_mapping('_CLMN_CHR_INV_', 'Inventory');
webengine_define_game_mapping('_CLMN_CHR_QUEST_', 'Quest');
webengine_define_game_mapping('_TBL_GUILD_', 'Guild');
webengine_define_game_mapping('_CLMN_GUILD_NUMBER_', 'Number');
webengine_define_game_mapping('_CLMN_GUILD_NAME_', 'G_Name');
webengine_define_game_mapping('_CLMN_GUILD_LOGO_', 'G_Mark');
webengine_define_game_mapping('_CLMN_GUILD_SCORE_', 'G_Score');
webengine_define_game_mapping('_CLMN_GUILD_MASTER_', 'G_Master');
webengine_define_game_mapping('_CLMN_GUILD_NOTICE_', 'G_Notice');
webengine_define_game_mapping('_TBL_GUILDMEMB_', 'GuildMember');
webengine_define_game_mapping('_CLMN_GUILDMEMB_CHAR_', 'Name');
webengine_define_game_mapping('_CLMN_GUILDMEMB_NAME_', 'G_Name');
webengine_define_game_mapping('_CLMN_GUILDMEMB_STATUS_', 'G_Status');
webengine_define_game_mapping('_TBL_VIP_', 'ZendaWeb_KAYITO_ACCOUNTS');
webengine_define_game_mapping('_CLMN_VIP_ID_', 'memb___id');
webengine_define_game_mapping('_CLMN_VIP_DATE_', 'AccountExpireDate');
webengine_define_game_mapping('_CLMN_VIP_TYPE_', 'AccountLevel');
$custom=[];
$custom['character_class']=[
    0=>['Dark Wizard','DW','dw.jpg','base_stats'=>['str'=>18,'agi'=>18,'vit'=>15,'ene'=>30,'cmd'=>0],'class_group'=>0],
    1=>['Soul Master','SM','dw.jpg','base_stats'=>['str'=>18,'agi'=>18,'vit'=>15,'ene'=>30,'cmd'=>0],'class_group'=>0],
    16=>['Dark Knight','DK','dk.jpg','base_stats'=>['str'=>28,'agi'=>20,'vit'=>25,'ene'=>10,'cmd'=>0],'class_group'=>16],
    17=>['Blade Knight','BK','dk.jpg','base_stats'=>['str'=>28,'agi'=>20,'vit'=>25,'ene'=>10,'cmd'=>0],'class_group'=>16],
    32=>['Fairy Elf','FE','elf.jpg','base_stats'=>['str'=>22,'agi'=>25,'vit'=>20,'ene'=>15,'cmd'=>0],'class_group'=>32],
    33=>['Muse Elf','ME','elf.jpg','base_stats'=>['str'=>22,'agi'=>25,'vit'=>20,'ene'=>15,'cmd'=>0],'class_group'=>32],
    48=>['Magic Gladiator','MG','mg.jpg','base_stats'=>['str'=>26,'agi'=>26,'vit'=>26,'ene'=>26,'cmd'=>0],'class_group'=>48],
];
$custom['map_list']=[0=>'Lorencia',1=>'Dungeon',2=>'Devias',3=>'Noria',4=>'Lost Tower',5=>'Dare Devil',6=>'Arena',7=>'Atlans',8=>'Tarkan',9=>'Devil Square',10=>'Icarus',11=>'Blood Castle 1',12=>'Blood Castle 2',13=>'Blood Castle 3',14=>'Blood Castle 4',15=>'Blood Castle 5',16=>'Blood Castle 6'];
