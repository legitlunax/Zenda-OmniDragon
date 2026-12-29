<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.1
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2020 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */
/**
 * File Compatibility
 * List of server files compatible with WebEngine
 */

$webengine['file_compatibility'] = array(
	'kayito97k' => array(
		'name'=>'Kayito 0.97k','file'=>'kayito97k.tables.php','family'=>'kayito','season'=>0,
		'validate_password_storage'=>true,
		'source'=>'Kayito vendor commit 2bd0991436c5f2b654e098b466a85207564e6e7a; MuOnline97k test catalog inspected 2026-10-14',
		'description'=>'Native Kayito 0.97k accounts, five slots, four stats, resets/grand resets and classic classes. WebEngine-owned account IDs and an account view reside in the same game database; native table definitions stay unchanged. No native master progression, Gens, cash shop or Castle Siege. Match the JoinServer password mode.',
		'inventory_format'=>'kayito97k','item_bytes'=>10,'inventory_bytes'=>760,'class_change_inventory'=>'full',
		'account_identity'=>'webengine_addon',
		'rename_references'=>array(array('OptionData','Name'),array('ResetInfo','Name'),array('RankingBloodCastle','Name'),array('RankingDevilSquare','Name')),
		'capabilities'=>array('website_account_identity'=>true,'case_sensitive_password'=>true,'leadership'=>false,'master_progression'=>false,'gens'=>false,'castle_siege'=>false,'guild_unions'=>false,'guild_ranks'=>false,'account_control_code'=>false,'event_weekly_scores'=>false,'modern_event_rankings'=>false,'master_skill_reset'=>false,'legacy_character_mutations'=>false,'legacy_character_market'=>false,'legacy_class_change'=>false,'legacy_inventory_decoder'=>true,'character_class_change'=>true),
	),
	'igcn' => array(
		'name' => 'IGCN',
		'file' => 'igcn.tables.php',
	),
	'xteam' => array(
		'name' => 'X-Team, MuEmu, Louis',
		'file' => 'xteam.tables.php',
	),
	'custom' => array(
		'name' => 'Custom (IGCN Based)',
		'file' => 'custom.tables.php',
	),
	'spk' => array(
		'name' => 'SPK',
		'file' => 'spk.tables.php',
		'family' => 'spk',
		'gens_rank_mode' => 'spk',
		'validate_password_storage' => true,
		'source' => 'SPK5.2 metadata inspected 2026-10-10; live SPK schema validated read-only 2026-10-14',
		'class_change_inventory' => 'full',
		'inventory_bytes' => 3776,
		'description' => 'Native SPK defaults: five name-based character slots, separate MasterSkillTree, CashShopData WC/WP/WG/RD/AT, and MEMB_INFO AccountLevel/AccountExpireDate VIP. Gens uses the server dense-rank threshold. Seven classic class families are available. Unified class changes use the configured website base stats and require an entirely empty native inventory. Creation presets are not imported. Inventory previews remain gated until item decoding is verified. Website ledgers and Coins/VIP reward settings are installed separately.',
		'capabilities' => array('legacy_character_mutations'=>false, 'legacy_character_market'=>false, 'legacy_class_change'=>false, 'legacy_inventory_decoder'=>false, 'character_class_change'=>true),
	),
	'igcn-s21' => array(
		'name' => 'IGCN Season 21',
		'file' => 'igcn-s21.tables.php',
		'family' => 'igcn',
		'season' => 210,
		'validate_password_storage' => true,
		'legacy_bases' => array('igcn'),
		'source' => 'Official WebEngine 1.2.7, commit 5cf16f1284abb970e29bde2a937dbec412d1bc94',
		'description' => 'IGCN mappings with Season 21 classes, fifth advancements and maps. Master progression stays in Character. Match the password format and database connections to your IGCN DataServer settings.',
		'capabilities' => array('legacy_character_mutations'=>false, 'legacy_character_market'=>false, 'legacy_class_change'=>false, 'legacy_inventory_decoder'=>false, 'character_class_change'=>true),
	),
	'mudevs-s21' => array(
		'name' => 'MUDevs Season 21',
		'file' => 'mudevs-s21.tables.php',
		'family' => 'mudevs',
		'season' => 210,
		'validate_password_storage' => true,
		'legacy_bases' => array('xteam'),
		'source' => 'Supplied MUDevs S21 MuOnline database script, SHA256 7d6686c49a65d26e53a29d14c167700a22bceda805505aa195c09af0351298a0',
		'description' => 'Native MUDevs schema: indexed characters, separate MasterSkillTree and EnhanceSkillTree, CashShopData WCoin, and MEMB_INFO VIP. Class changes use the unified panel with an empty inventory and progression reset. Skill-tree refunds still require vendor allocation rules.',
		'capabilities' => array('legacy_character_mutations'=>false, 'legacy_character_market'=>false, 'legacy_class_change'=>false, 'legacy_inventory_decoder'=>false, 'character_class_change'=>true, 'master_skill_reset'=>false),
	),
);
