<?php
require_once __DIR__.'/../backend/autoload.php';
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.2
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2020 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

class Character {
	# PHP 8.2 no longer allows undeclared properties; these were created dynamically.
	public $muonline;
	public $common;
	
	protected $_classData;
	
	protected $_userid;
	protected $_username;
	protected $_character;
	
	protected $_unstickMap = 0;
	protected $_unstickCoordX = 125;
	protected $_unstickCoordY = 125;
	
	protected $_clearPkLevel = 3;
	
	protected $_skilEnhanceTreeLevel = 800;
	
	protected $_strength = 0;
	protected $_agility = 0;
	protected $_vitality = 0;
	protected $_energy = 0;
	protected $_command = 0;

	/**
	 * The character columns the player pages display.
	 *
	 * Each role names one column, the mapping constant that decides it and
	 * whether a page can be rendered without it. A required column that the
	 * authority in force did not review is refused, and an optional column
	 * that it did not review is simply absent.
	 */
	private const CHARACTER_COLUMNS = [
		'name' => ['_CLMN_CHR_NAME_', 'Name', true],
		'class' => ['_CLMN_CHR_CLASS_', 'Class', true],
		'level' => ['_CLMN_CHR_LVL_', 'cLevel', true],
		'zen' => ['_CLMN_CHR_ZEN_', 'Money', true],
		'points' => ['_CLMN_CHR_LVLUP_POINT_', 'LevelUpPoint', true],
		'str' => ['_CLMN_CHR_STAT_STR_', 'Strength', true],
		'agi' => ['_CLMN_CHR_STAT_AGI_', 'Dexterity', true],
		'vit' => ['_CLMN_CHR_STAT_VIT_', 'Vitality', true],
		'ene' => ['_CLMN_CHR_STAT_ENE_', 'Energy', true],
		'resets' => ['_CLMN_CHR_RSTS_', null, false],
		'pk_level' => ['_CLMN_CHR_PK_LEVEL_', null, false],
		'cmd' => ['_CLMN_CHR_STAT_CMD_', null, false],
	];
	
	function __construct() {
		
		// load databases
		$this->muonline = Connection::Database('MuOnline');
		
		// common
		$this->common = new common();
		
		// class data
		$classData = custom('character_class');
		if(!is_array($classData)) throw new Exception(lang('error_108'));
		$this->_classData = $classData;
		
	}
	
	public function setUserid($userid) {
		if(!Validator::UnsignedNumber($userid)) throw new Exception(lang('error_111'));
		$this->_userid = $userid;
	}
	
	public function setUsername($username) {
		if(!Validator::UsernameLength($username)) throw new Exception(lang('error_112'));
		$this->_username = $username;
	}
	
	public function setCharacter($character) {
		$this->_character = $character;
	}
	
	public function setStrength($value) {
		if(!Validator::UnsignedNumber($value)) throw new Exception(lang('error_122'));
		$this->_strength = $value;
	}
	
	public function setAgility($value) {
		if(!Validator::UnsignedNumber($value)) throw new Exception(lang('error_122'));
		$this->_agility = $value;
	}
	
	public function setVitality($value) {
		if(!Validator::UnsignedNumber($value)) throw new Exception(lang('error_122'));
		$this->_vitality = $value;
	}
	
	public function setEnergy($value) {
		if(!Validator::UnsignedNumber($value)) throw new Exception(lang('error_122'));
		$this->_energy = $value;
	}
	
	public function setCommand($value) {
		if(!Validator::UnsignedNumber($value)) throw new Exception(lang('error_122'));
		$this->_command = $value;
	}
	
	public function CharacterReset() {
		$this->_requireLegacyMutationSupport();
		// filters
		if(!check_value($this->_username)) throw new Exception(lang('error_21'));
		if(!check_value($this->_character)) throw new Exception(lang('error_21'));
		if(!check_value($this->_userid)) throw new Exception(lang('error_21'));
		if(!$this->CharacterExists($this->_character)) throw new Exception(lang('error_32'));
		if(!$this->CharacterBelongsToAccount($this->_character, $this->_username)) throw new Exception(lang('error_32'));
		
		// check online status
		$Account = new Account();
		if($Account->accountOnline($this->_username)) throw new Exception(lang('error_14'));
		
		// character data
		$characterData = $this->CharacterData($this->_character);
		
		// next reset
		$currentResets = (int)(defined('_CLMN_CHR_RSTS_') && isset($characterData[constant('_CLMN_CHR_RSTS_')]) ? $characterData[constant('_CLMN_CHR_RSTS_')] : ($characterData['ResetCount'] ?? $characterData['Resets'] ?? 0));
		$resetNumber = $currentResets + 1;
		
		// level requirement
		if(mconfig('required_level') >= 1) {
			if($characterData[_CLMN_CHR_LVL_] < mconfig('required_level')) throw new Exception(lang('error_33'));
		}
		
		// maximum resets
		$maxResets = mconfig('maximum_resets');
		if($maxResets > 0) {
			if($resetNumber > $maxResets) throw new Exception(lang('error_127'));
		}
		
		// stats
		$clearStats = mconfig('keep_stats') == 1 ? false : true;
		
		// points
		$newLevelUpPoints = mconfig('points_reward') >= 1 ? mconfig('points_reward') : 0;
		if(mconfig('multiply_points_by_resets') == 1) {
			$newLevelUpPoints = $newLevelUpPoints*$resetNumber;
		}
		
		// existing lvl up points (only when keeping stats)
		if(!$clearStats) {
			$newLevelUpPoints += $characterData[_CLMN_CHR_LVLUP_POINT_];
		}
		
		// class
		$revertClass = mconfig('revert_class_evolution') == 1 ? true : false;
		if($revertClass) {
			if(!array_key_exists('class_group', $this->_classData[$characterData[_CLMN_CHR_CLASS_]])) throw new Exception(lang('error_128'));
			$classGroup = $this->_classData[$characterData[_CLMN_CHR_CLASS_]]['class_group'];
		}
		
		// zen requirement
		$zenRequirement = mconfig('zen_cost');
		if($zenRequirement > 0) if($characterData[_CLMN_CHR_ZEN_] < $zenRequirement) throw new Exception(lang('error_34'));
		$newZen = $characterData[_CLMN_CHR_ZEN_]-$zenRequirement;
		
		// credit requirement
		$creditConfig = mconfig('credit_config');
		$creditCost = mconfig('credit_cost');
		if($creditCost > 0 && $creditConfig != 0) {
			$creditSystem = new CreditSystem();
			$creditSystem->setConfigId($creditConfig);
			$configSettings = $creditSystem->showConfigs(true);
			switch($configSettings['config_user_col_id']) {
				case 'userid':
					$creditSystem->setIdentifier($this->_userid);
					break;
				case 'username':
					$creditSystem->setIdentifier($this->_username);
					break;
				case 'character':
					$creditSystem->setIdentifier($this->_character);
					break;
				default:
					throw new Exception("Invalid identifier (credit system).");
			}
			if($creditSystem->getCredits() < $creditCost) throw new Exception(langf('error_126', array($configSettings['config_title'])));
		}
		
		// base stats
		$base_stats = $this->_getClassBaseStats($characterData[_CLMN_CHR_CLASS_]);
		
		// inventory
		$clearInventory = mconfig('clear_inventory') == 1 ? true : false;
		
		// query data
		$hasCmd = defined('_CLMN_CHR_STAT_CMD_') && array_key_exists(constant('_CLMN_CHR_STAT_CMD_'), $characterData);
		if($revertClass) $data['class'] = $classGroup;
		if($clearStats) $data['str'] = $base_stats['str'];
		if($clearStats) $data['agi'] = $base_stats['agi'];
		if($clearStats) $data['vit'] = $base_stats['vit'];
		if($clearStats) $data['ene'] = $base_stats['ene'];
		if($clearStats && $hasCmd && isset($base_stats['cmd'])) $data['cmd'] = $base_stats['cmd'];
		$data['points'] = $newLevelUpPoints;
		if($zenRequirement > 0) $data['zen'] = $newZen;
		$data['name'] = $characterData[_CLMN_CHR_NAME_];
		
		// query
		$chrTable = defined('_TBL_CHR_') ? constant('_TBL_CHR_') : 'Character';
		$resetsCol = defined('_CLMN_CHR_RSTS_') ? constant('_CLMN_CHR_RSTS_') : (isset($characterData['ResetCount']) ? 'ResetCount' : 'Resets');
		$query = "UPDATE ".$this->_mappingIdentifier($chrTable)." SET ";
		$query .= _CLMN_CHR_LVL_ . " = 1, ";
		if($revertClass) $query .= _CLMN_CHR_CLASS_ . " = :class, ";
		if($revertClass) $query .= _CLMN_CHR_QUEST_ . " = NULL, ";
		if($clearStats) $query .= _CLMN_CHR_STAT_STR_ . " = :str, ";
		if($clearStats) $query .= _CLMN_CHR_STAT_AGI_ . " = :agi, ";
		if($clearStats) $query .= _CLMN_CHR_STAT_VIT_ . " = :vit, ";
		if($clearStats) $query .= _CLMN_CHR_STAT_ENE_ . " = :ene, ";
		if($clearStats && $hasCmd) $query .= constant('_CLMN_CHR_STAT_CMD_') . " = :cmd, ";
		if($zenRequirement > 0) $query .= _CLMN_CHR_ZEN_ . " = :zen, ";
		if($clearInventory) $query .= _CLMN_CHR_INV_ . " = NULL, ";
		$query .= _CLMN_CHR_LVLUP_POINT_ . " = :points, ";
		$query .= $resetsCol . " = ".$resetsCol."+1 ";
		$query .= "WHERE "._CLMN_CHR_NAME_." = :name";
		
		// reset + credit operations (atomic transaction)
		$this->_executeTransactionalMutation(function() use ($query, $data, $creditCost, $creditConfig, $creditSystem) {
			$result = $this->muonline->query($query, $data);
			if(!$result) throw new Exception(lang('error_23'));
			
			// subtract credits
			if($creditCost > 0 && $creditConfig != 0) $creditSystem->subtractCredits($creditCost);
			
			// reward credits
			$creditRewardConfig = mconfig('credit_reward_config');
			$creditReward = mconfig('credit_reward');
			if($creditReward > 0 && $creditRewardConfig != 0) {
				$rewardSystem = new CreditSystem();
				$rewardSystem->setConfigId($creditRewardConfig);
				$configSettings = $rewardSystem->showConfigs(true);
				switch($configSettings['config_user_col_id']) {
					case 'userid':
						$rewardSystem->setIdentifier($this->_userid);
						break;
					case 'username':
						$rewardSystem->setIdentifier($this->_username);
						break;
					case 'character':
						$rewardSystem->setIdentifier($this->_character);
						break;
					default:
						throw new Exception("Invalid identifier (credit system).");
				}
				$rewardSystem->addCredits($creditReward);
			}
		});
		
		// success
		message('success', lang('success_8'));
	}
	
	public function CharacterResetStats() {
		$this->_requireLegacyMutationSupport();
		// filters
		if(!check_value($this->_username)) throw new Exception(lang('error_21'));
		if(!check_value($this->_character)) throw new Exception(lang('error_21'));
		if(!check_value($this->_userid)) throw new Exception(lang('error_21'));
		if(!$this->CharacterExists($this->_character)) throw new Exception(lang('error_35'));
		if(!$this->CharacterBelongsToAccount($this->_character, $this->_username)) throw new Exception(lang('error_35'));
		
		// check online status
		$Account = new Account();
		if($Account->accountOnline($this->_username)) throw new Exception(lang('error_14'));
		
		// character data
		$characterData = $this->CharacterData($this->_character);
		
		// zen requirement
		$zenRequirement = mconfig('zen_cost');
		
		// credit requirement
		$creditConfig = mconfig('credit_config');
		$creditCost = mconfig('credit_cost');
		if($creditCost > 0 && $creditConfig != 0) {
			$creditSystem = new CreditSystem();
			$creditSystem->setConfigId($creditConfig);
			$configSettings = $creditSystem->showConfigs(true);
			switch($configSettings['config_user_col_id']) {
				case 'userid':
					$creditSystem->setIdentifier($this->_userid);
					break;
				case 'username':
					$creditSystem->setIdentifier($this->_username);
					break;
				case 'character':
					$creditSystem->setIdentifier($this->_character);
					break;
				default:
					throw new Exception("Invalid identifier (credit system).");
			}
			if($creditSystem->getCredits() < $creditCost) throw new Exception(langf('error_113', array($configSettings['config_title'])));
		}
		
		// check zen
		if($zenRequirement > 0) if($characterData[_CLMN_CHR_ZEN_] < $zenRequirement) throw new Exception(lang('error_34'));
		
		// base stats
		$base_stats = $this->_getClassBaseStats($characterData[_CLMN_CHR_CLASS_]);
		$base_stats_points = array_sum($base_stats);
		
		// calculate new level up points
		$levelUpPoints = $characterData[_CLMN_CHR_STAT_STR_]+$characterData[_CLMN_CHR_STAT_AGI_]+$characterData[_CLMN_CHR_STAT_VIT_]+$characterData[_CLMN_CHR_STAT_ENE_];
		$hasCmd = defined('_CLMN_CHR_STAT_CMD_') && array_key_exists(constant('_CLMN_CHR_STAT_CMD_'), $characterData);
		if($hasCmd) {
			$levelUpPoints += $characterData[constant('_CLMN_CHR_STAT_CMD_')];
		}
		if($base_stats_points > 0) {
			$levelUpPoints -= $base_stats_points;
		}
		
		// query data
		$chrTable = defined('_TBL_CHR_') ? constant('_TBL_CHR_') : 'Character';
		$strCol = defined('_CLMN_CHR_STAT_STR_') ? constant('_CLMN_CHR_STAT_STR_') : 'Strength';
		$agiCol = defined('_CLMN_CHR_STAT_AGI_') ? constant('_CLMN_CHR_STAT_AGI_') : 'Dexterity';
		$vitCol = defined('_CLMN_CHR_STAT_VIT_') ? constant('_CLMN_CHR_STAT_VIT_') : 'Vitality';
		$eneCol = defined('_CLMN_CHR_STAT_ENE_') ? constant('_CLMN_CHR_STAT_ENE_') : 'Energy';
		$zenCol = defined('_CLMN_CHR_ZEN_') ? constant('_CLMN_CHR_ZEN_') : 'Money';
		$ptsCol = defined('_CLMN_CHR_LVLUP_POINT_') ? constant('_CLMN_CHR_LVLUP_POINT_') : 'LevelUpPoint';
		$nameCol = defined('_CLMN_CHR_NAME_') ? constant('_CLMN_CHR_NAME_') : 'Name';

		$data = array(
			'player' => $characterData[$nameCol],
			'points' => $levelUpPoints,
			'zen' => $zenRequirement,
			'str' => $base_stats['str'] ?? 0,
			'agi' => $base_stats['agi'] ?? 0,
			'vit' => $base_stats['vit'] ?? 0,
			'ene' => $base_stats['ene'] ?? 0,
		);

		// query
		$query = "UPDATE ".$this->_mappingIdentifier($chrTable)." SET ".$this->_mappingIdentifier($strCol)." = :str, ".$this->_mappingIdentifier($agiCol)." = :agi, ".$this->_mappingIdentifier($vitCol)." = :vit, ".$this->_mappingIdentifier($eneCol)." = :ene";
		if($hasCmd && isset($base_stats['cmd'])) {
			$cmdCol = constant('_CLMN_CHR_STAT_CMD_');
			$query .= ", ".$this->_mappingIdentifier($cmdCol)." = :cmd";
			$data['cmd'] = $base_stats['cmd'];
		}
		$query .= ", ".$this->_mappingIdentifier($zenCol)." = ".$this->_mappingIdentifier($zenCol)." - :zen";
		$query .= ", ".$this->_mappingIdentifier($ptsCol)." = ".$this->_mappingIdentifier($ptsCol)." + :points WHERE ".$this->_mappingIdentifier($nameCol)." = :player";
		
		// reset stats + credit deduction (atomic transaction)
		$creditSystemRef = ($creditCost > 0 && $creditConfig != 0) ? $creditSystem : null;
		$this->_executeTransactionalMutation(function() use ($query, $data, $creditCost, $creditConfig, $creditSystemRef) {
			$result = $this->muonline->query($query, $data);
			if(!$result) throw new Exception(lang('error_21'));
			if($creditCost > 0 && $creditConfig != 0 && $creditSystemRef !== null) {
				$creditSystemRef->subtractCredits($creditCost);
			}
		});
		
		// success
		message('success', lang('success_9'));
	}
	
	public function CharacterClearPK() {
		$this->_requireLegacyMutationSupport();
		// filters
		if(!check_value($this->_username)) throw new Exception(lang('error_21'));
		if(!check_value($this->_character)) throw new Exception(lang('error_21'));
		if(!check_value($this->_userid)) throw new Exception(lang('error_21'));
		if(!$this->CharacterExists($this->_character)) throw new Exception(lang('error_36'));
		if(!$this->CharacterBelongsToAccount($this->_character, $this->_username)) throw new Exception(lang('error_36'));
		
		// check online status
		$Account = new Account();
		if($Account->accountOnline($this->_username)) throw new Exception(lang('error_14'));
		
		// character data
		$characterData = $this->CharacterData($this->_character);
		
		// check pk status
		if($characterData[_CLMN_CHR_PK_LEVEL_] == $this->_clearPkLevel) throw new Exception(lang('error_117'));
		
		// zen requirement
		$zenRequirement = mconfig('zen_cost');
		
		// credit requirement
		$creditConfig = mconfig('credit_config');
		$creditCost = mconfig('credit_cost');
		if($creditCost > 0 && $creditConfig != 0) {
			$creditSystem = new CreditSystem();
			$creditSystem->setConfigId($creditConfig);
			$configSettings = $creditSystem->showConfigs(true);
			switch($configSettings['config_user_col_id']) {
				case 'userid':
					$creditSystem->setIdentifier($this->_userid);
					break;
				case 'username':
					$creditSystem->setIdentifier($this->_username);
					break;
				case 'character':
					$creditSystem->setIdentifier($this->_character);
					break;
				default:
					throw new Exception("Invalid identifier (credit system).");
			}
			if($creditSystem->getCredits() < $creditCost) throw new Exception(langf('error_116', array($configSettings['config_title'])));
		}
		
		// check zen
		if($zenRequirement > 0) if($characterData[_CLMN_CHR_ZEN_] < $zenRequirement) throw new Exception(lang('error_34'));
		
		// query data
		$data = array(
			'player' => $characterData[_CLMN_CHR_NAME_],
			'pklevel' => $this->_clearPkLevel,
			'zen' => $zenRequirement,
		);
		
		// query
		$chrTable = defined('_TBL_CHR_') ? constant('_TBL_CHR_') : 'Character';
		$zenCol = defined('_CLMN_CHR_ZEN_') ? constant('_CLMN_CHR_ZEN_') : 'Money';
		$nameCol = defined('_CLMN_CHR_NAME_') ? constant('_CLMN_CHR_NAME_') : 'Name';
		$pkLevelCol = defined('_CLMN_CHR_PK_LEVEL_') ? constant('_CLMN_CHR_PK_LEVEL_') : 'PkLevel';
		$pkTimeCol = defined('_CLMN_CHR_PK_TIME_') ? constant('_CLMN_CHR_PK_TIME_') : 'PkTime';
		$pkKillsCol = defined('_CLMN_CHR_PK_KILLS_') ? constant('_CLMN_CHR_PK_KILLS_') : 'PkCount';

		$setClauses = [$this->_mappingIdentifier($pkLevelCol) . " = :pklevel"];
		if(array_key_exists($pkTimeCol, $characterData)) {
			$setClauses[] = $this->_mappingIdentifier($pkTimeCol) . " = 0";
		}
		if(array_key_exists($pkKillsCol, $characterData)) {
			$setClauses[] = $this->_mappingIdentifier($pkKillsCol) . " = 0";
		}
		$setClauses[] = $this->_mappingIdentifier($zenCol) . " = " . $this->_mappingIdentifier($zenCol) . " - :zen";
		$query = "UPDATE " . $this->_mappingIdentifier($chrTable) . " SET " . implode(", ", $setClauses) . " WHERE " . $this->_mappingIdentifier($nameCol) . " = :player";
		
		// clear pk + credit deduction (atomic transaction)
		$creditSystemRef = ($creditCost > 0 && $creditConfig != 0) ? $creditSystem : null;
		$this->_executeTransactionalMutation(function() use ($query, $data, $creditCost, $creditConfig, $creditSystemRef) {
			$result = $this->muonline->query($query, $data);
			if(!$result) throw new Exception(lang('error_21'));
			if($creditCost > 0 && $creditConfig != 0 && $creditSystemRef !== null) {
				$creditSystemRef->subtractCredits($creditCost);
			}
		});
		
		// success
		message('success', lang('success_10'));
	}
	
	public function CharacterUnstick() {
		$this->_requireLegacyMutationSupport();
		// filters
		if(!check_value($this->_username)) throw new Exception(lang('error_21'));
		if(!check_value($this->_character)) throw new Exception(lang('error_21'));
		if(!check_value($this->_userid)) throw new Exception(lang('error_21'));
		if(!$this->CharacterExists($this->_character)) throw new Exception(lang('error_37'));
		if(!$this->CharacterBelongsToAccount($this->_character, $this->_username)) throw new Exception(lang('error_37'));
		
		// check online status
		$Account = new Account();
		if($Account->accountOnline($this->_username)) throw new Exception(lang('error_14'));
		
		// character data
		$characterData = $this->CharacterData($this->_character);
		
		// check position
		if($characterData[_CLMN_CHR_MAP_] == $this->_unstickMap) {
			if($characterData[_CLMN_CHR_MAP_X_] == $this->_unstickCoordX && $characterData[_CLMN_CHR_MAP_Y_] == $this->_unstickCoordY) throw new Exception(lang('error_115'));
		}
		
		// zen requirement
		$zenRequirement = mconfig('zen_cost');
		
		// credit requirement
		$creditConfig = mconfig('credit_config');
		$creditCost = mconfig('credit_cost');
		if($creditCost > 0 && $creditConfig != 0) {
			$creditSystem = new CreditSystem();
			$creditSystem->setConfigId($creditConfig);
			$configSettings = $creditSystem->showConfigs(true);
			switch($configSettings['config_user_col_id']) {
				case 'userid':
					$creditSystem->setIdentifier($this->_userid);
					break;
				case 'username':
					$creditSystem->setIdentifier($this->_username);
					break;
				case 'character':
					$creditSystem->setIdentifier($this->_character);
					break;
				default:
					throw new Exception("Invalid identifier (credit system).");
			}
			if($creditSystem->getCredits() < $creditCost) throw new Exception(langf('error_114', array($configSettings['config_title'])));
		}
		
		// check zen
		if($zenRequirement > 0) if($characterData[_CLMN_CHR_ZEN_] < $zenRequirement) throw new Exception(lang('error_34'));
		
		// deduct zen + move character + subtract credits (atomic transaction)
		$creditSystemRef = ($creditCost > 0 && $creditConfig != 0) ? $creditSystem : null;
		$this->_executeTransactionalMutation(function() use ($zenRequirement, $creditCost, $creditConfig, $creditSystemRef) {
			if($zenRequirement > 0) if(!$this->DeductZEN($this->_character, $zenRequirement)) throw new Exception(lang('error_34'));
			$update = $this->_moveCharacter($this->_character, $this->_unstickMap, $this->_unstickCoordX, $this->_unstickCoordY);
			if(!$update) throw new Exception(lang('error_21'));
			if($creditCost > 0 && $creditConfig != 0 && $creditSystemRef !== null) {
				$creditSystemRef->subtractCredits($creditCost);
			}
		});
		
		// success
		message('success', lang('success_11'));
	}
	
	public function CharacterClearSkillTree() {
		$this->_requireLegacyMutationSupport();
		// filters
		if(!check_value($this->_username)) throw new Exception(lang('error_21'));
		if(!check_value($this->_character)) throw new Exception(lang('error_21'));
		if(!check_value($this->_userid)) throw new Exception(lang('error_21'));
		if(!$this->CharacterExists($this->_character)) throw new Exception(lang('error_38'));
		if(!$this->CharacterBelongsToAccount($this->_character, $this->_username)) throw new Exception(lang('error_38'));
		
		// check online status
		$Account = new Account();
		if($Account->accountOnline($this->_username)) throw new Exception(lang('error_14'));
		
		// character data
		$characterData = $this->CharacterData($this->_character);
		
		// check required level (regular)
		if($characterData[_CLMN_CHR_LVL_] < mconfig('required_level')) throw new Exception(lang('error_120'));
		
		// character master level data
		$characterMasterLvlData = _TBL_CHR_ != _TBL_MASTERLVL_ ? $this->getMasterLevelInfo($this->_character) : $characterData;
		if(!is_array($characterMasterLvlData)) throw new Exception(lang('error_119'));
		
		// check required level (master)
		if($characterMasterLvlData[_CLMN_ML_LVL_] < mconfig('required_master_level')) throw new Exception(lang('error_121'));
		
		// combined character level
		$characterLevel = $characterData[_CLMN_CHR_LVL_]+$characterMasterLvlData[_CLMN_ML_LVL_];
		
		// skill enhancement tree points
		$skillEnhancementPoints = 0;
		
		// skill enhancement support
		$skillEnhancementTreeEnabled = false;
		if(defined('_CLMN_ML_I4SP_')) {
			$skillEnhancementTreeEnabled = array_key_exists(_CLMN_ML_I4SP_, $characterMasterLvlData) ? true : false;
		}
		
		// skill enhancement points
		if($skillEnhancementTreeEnabled) {
			if($characterLevel > $this->_skilEnhanceTreeLevel) {
				$skillEnhancementPoints = $characterLevel-$this->_skilEnhanceTreeLevel;
			}
		}
		
		// zen requirement
		$zenRequirement = mconfig('zen_cost');
		
		// credit requirement
		$creditConfig = mconfig('credit_config');
		$creditCost = mconfig('credit_cost');
		if($creditCost > 0 && $creditConfig != 0) {
			$creditSystem = new CreditSystem();
			$creditSystem->setConfigId($creditConfig);
			$configSettings = $creditSystem->showConfigs(true);
			switch($configSettings['config_user_col_id']) {
				case 'userid':
					$creditSystem->setIdentifier($this->_userid);
					break;
				case 'username':
					$creditSystem->setIdentifier($this->_username);
					break;
				case 'character':
					$creditSystem->setIdentifier($this->_character);
					break;
				default:
					throw new Exception("Invalid identifier (credit system).");
			}
			if($creditSystem->getCredits() < $creditCost) throw new Exception(langf('error_118', array($configSettings['config_title'])));
		}
		
		// check zen
		if($zenRequirement > 0) if($characterData[_CLMN_CHR_ZEN_] < $zenRequirement) throw new Exception(lang('error_34'));
		
		// data
		$data = array(
			'player' => $this->_character,
			'masterpoints' => $characterMasterLvlData[_CLMN_ML_LVL_]-$skillEnhancementPoints,
		);
		
		if($skillEnhancementTreeEnabled && $skillEnhancementPoints > 0) {
			$data['skillenhancementpoints'] = $skillEnhancementPoints;
		}
		
		// query
		$mlTable = defined('_TBL_MASTERLVL_') ? constant('_TBL_MASTERLVL_') : 'MasterSkillTree';
		$mlPtsCol = defined('_CLMN_ML_POINT_') ? constant('_CLMN_ML_POINT_') : 'MasterPoint';
		$mlNameCol = defined('_CLMN_ML_NAME_') ? constant('_CLMN_ML_NAME_') : 'Name';

		$query = "UPDATE ".$this->_mappingIdentifier($mlTable)." SET ".$this->_mappingIdentifier($mlPtsCol)." = :masterpoints";
		if(defined('_CLMN_ML_EXP_') && array_key_exists(constant('_CLMN_ML_EXP_'), $characterMasterLvlData)) {
			$query .= ", ".$this->_mappingIdentifier(constant('_CLMN_ML_EXP_'))." = 0";
		}
		if(defined('_CLMN_ML_NEXP_') && array_key_exists(constant('_CLMN_ML_NEXP_'), $characterMasterLvlData)) {
			$query .= ", ".$this->_mappingIdentifier(constant('_CLMN_ML_NEXP_'))." = 0";
		}
		if($skillEnhancementTreeEnabled && $skillEnhancementPoints > 0 && defined('_CLMN_ML_I4SP_')) {
			$query .= ", ".$this->_mappingIdentifier(constant('_CLMN_ML_I4SP_'))." = :skillenhancementpoints";
		}
		$query .= " WHERE ".$this->_mappingIdentifier($mlNameCol)." = :player";
		
		// clear magic list + master skill tree + deduct zen + subtract credits (atomic transaction)
		$creditSystemRef = ($creditCost > 0 && $creditConfig != 0) ? $creditSystem : null;
		$this->_executeTransactionalMutation(function() use ($query, $data, $zenRequirement, $creditCost, $creditConfig, $creditSystemRef) {
			$resetMagicList = $this->_resetMagicList($this->_character);
			if(!$resetMagicList) throw new Exception(lang('error_21'));
			$clearMasterSkillTree = $this->muonline->query($query, $data);
			if(!$clearMasterSkillTree) throw new Exception(lang('error_21'));
			if($zenRequirement > 0) if(!$this->DeductZEN($this->_character, $zenRequirement)) throw new Exception(lang('error_34'));
			if($creditCost > 0 && $creditConfig != 0 && $creditSystemRef !== null) {
				$creditSystemRef->subtractCredits($creditCost);
			}
		});
		
		// success
		message('success', lang('success_12'));
	}
	
	public function CharacterAddStats() {
		$this->_requireLegacyMutationSupport();
		// filters
		if(!check_value($this->_username)) throw new Exception(lang('error_21'));
		if(!check_value($this->_character)) throw new Exception(lang('error_21'));
		if(!check_value($this->_userid)) throw new Exception(lang('error_21'));
		if(!$this->CharacterExists($this->_character)) throw new Exception(lang('error_64'));
		if(!$this->CharacterBelongsToAccount($this->_character, $this->_username)) throw new Exception(lang('error_64'));
		
		// points
		$pointsTotal = $this->_strength+$this->_agility+$this->_vitality+$this->_energy+$this->_command;
		
		// points minimum limit
		if($pointsTotal < mconfig('minimum_limit')) throw new Exception(langf('error_54', array(mconfig('minimum_limit'))));
		
		// check online status
		$Account = new Account();
		if($Account->accountOnline($this->_username)) throw new Exception(lang('error_14'));
		
		// character data
		$characterData = $this->CharacterData($this->_character);
		
		// check level up points
		if($characterData[_CLMN_CHR_LVLUP_POINT_] < $pointsTotal) throw new Exception(lang('error_51'));
		
		// new stats
		$str = $characterData[_CLMN_CHR_STAT_STR_]+$this->_strength;
		$agi = $characterData[_CLMN_CHR_STAT_AGI_]+$this->_agility;
		$vit = $characterData[_CLMN_CHR_STAT_VIT_]+$this->_vitality;
		$ene = $characterData[_CLMN_CHR_STAT_ENE_]+$this->_energy;
		
		// check stat limits
		if($str > mconfig('max_stats')) throw new Exception(langf('error_53', array(number_format(mconfig('max_stats')))));
		if($agi > mconfig('max_stats')) throw new Exception(langf('error_53', array(number_format(mconfig('max_stats')))));
		if($vit > mconfig('max_stats')) throw new Exception(langf('error_53', array(number_format(mconfig('max_stats')))));
		if($ene > mconfig('max_stats')) throw new Exception(langf('error_53', array(number_format(mconfig('max_stats')))));
		
		// cmd
		$hasCmd = defined('_CLMN_CHR_STAT_CMD_') && array_key_exists(constant('_CLMN_CHR_STAT_CMD_'), $characterData);
		$cmd = 0;
		if($hasCmd && $this->_command >= 1) {
			if(!in_array($characterData[_CLMN_CHR_CLASS_], custom('character_cmd') ?? [])) throw new Exception(lang('error_52'));
			$cmd = $characterData[constant('_CLMN_CHR_STAT_CMD_')]+$this->_command;
			if($cmd > mconfig('max_stats')) throw new Exception(langf('error_53', array(number_format(mconfig('max_stats')))));
		}
		
		// check required level (regular)
		if($characterData[_CLMN_CHR_LVL_] < mconfig('required_level')) throw new Exception(lang('error_123'));
		
		if(mconfig('required_master_level') >= 1) {
			// character master level data
			$characterMasterLvlData = _TBL_CHR_ != _TBL_MASTERLVL_ ? $this->getMasterLevelInfo($this->_character) : $characterData;
			if(!is_array($characterMasterLvlData)) throw new Exception(lang('error_119'));
			
			// check required level (master)
			if($characterMasterLvlData[_CLMN_ML_LVL_] < mconfig('required_master_level')) throw new Exception(lang('error_124'));
		}
		
		// zen requirement
		$zenRequirement = mconfig('zen_cost');
		
		// check zen
		if($zenRequirement > 0) if($characterData[_CLMN_CHR_ZEN_] < $zenRequirement) throw new Exception(lang('error_34'));
		
		// credit requirement
		$creditConfig = mconfig('credit_config');
		$creditCost = mconfig('credit_cost');
		if($creditCost > 0 && $creditConfig != 0) {
			$creditSystem = new CreditSystem();
			$creditSystem->setConfigId($creditConfig);
			$configSettings = $creditSystem->showConfigs(true);
			switch($configSettings['config_user_col_id']) {
				case 'userid':
					$creditSystem->setIdentifier($this->_userid);
					break;
				case 'username':
					$creditSystem->setIdentifier($this->_username);
					break;
				case 'character':
					$creditSystem->setIdentifier($this->_character);
					break;
				default:
					throw new Exception("Invalid identifier (credit system).");
			}
			if($creditSystem->getCredits() < $creditCost) throw new Exception(langf('error_125', array($configSettings['config_title'])));
		}
		
		// add stats + deduct zen + subtract credits (atomic transaction)
		$chrTable = defined('_TBL_CHR_') ? constant('_TBL_CHR_') : 'Character';
		$ptsCol = defined('_CLMN_CHR_LVLUP_POINT_') ? constant('_CLMN_CHR_LVLUP_POINT_') : 'LevelUpPoint';
		$strCol = defined('_CLMN_CHR_STAT_STR_') ? constant('_CLMN_CHR_STAT_STR_') : 'Strength';
		$agiCol = defined('_CLMN_CHR_STAT_AGI_') ? constant('_CLMN_CHR_STAT_AGI_') : 'Dexterity';
		$vitCol = defined('_CLMN_CHR_STAT_VIT_') ? constant('_CLMN_CHR_STAT_VIT_') : 'Vitality';
		$eneCol = defined('_CLMN_CHR_STAT_ENE_') ? constant('_CLMN_CHR_STAT_ENE_') : 'Energy';
		$nameCol = defined('_CLMN_CHR_NAME_') ? constant('_CLMN_CHR_NAME_') : 'Name';

		$data = array(
			'str' => $str,
			'agi' => $agi,
			'vit' => $vit,
			'ene' => $ene,
			'total' => $pointsTotal,
			'player' => $characterData[$nameCol],
		);
		if($hasCmd && $cmd >= 1) $data['cmd'] = $cmd;
		
		$query = "UPDATE ".$this->_mappingIdentifier($chrTable)." SET ".$this->_mappingIdentifier($ptsCol)." = ".$this->_mappingIdentifier($ptsCol)." - :total, ";
		if($hasCmd && $cmd >= 1) $query .= $this->_mappingIdentifier(constant('_CLMN_CHR_STAT_CMD_')) . " = :cmd, ";
		$query .= $this->_mappingIdentifier($strCol) . " = :str, ";
		$query .= $this->_mappingIdentifier($agiCol) . " = :agi, ";
		$query .= $this->_mappingIdentifier($vitCol) . " = :vit, ";
		$query .= $this->_mappingIdentifier($eneCol) . " = :ene";
		$query .= " WHERE ".$this->_mappingIdentifier($nameCol)." = :player";
		
		$creditSystemRef = ($creditCost > 0 && $creditConfig != 0) ? $creditSystem : null;
		$this->_executeTransactionalMutation(function() use ($zenRequirement, $query, $data, $creditCost, $creditConfig, $creditSystemRef) {
			if($zenRequirement > 0) if(!$this->DeductZEN($this->_character, $zenRequirement)) throw new Exception(lang('error_34'));
			$result = $this->muonline->query($query, $data);
			if(!$result) throw new Exception(lang('error_21'));
			unset($this->_characterDataCache[$this->_character]);
			if($creditCost > 0 && $creditConfig != 0 && $creditSystemRef !== null) {
				$creditSystemRef->subtractCredits($creditCost);
			}
		});
		
		// success
		message('success', lang('success_17'));
	}	
	
	/**
	 * The character columns of the authority in force.
	 *
	 * The player pages display the same columns of the same character, so
	 * the identifiers are owned here and resolved once: an activated draft
	 * owns them and refuses a required column it did not review, and a
	 * legacy installation keeps its profile identifiers. A page that asks
	 * for an unknown role is a programming error and stops at once.
	 *
	 * @param string[] $roles The roles the caller displays.
	 * @return array<string,string> The identifier of every resolved role.
	 */
	public function characterColumns(array $roles): array {
		$resolved = [];
		foreach($roles as $role) {
			if(!isset(self::CHARACTER_COLUMNS[$role])) throw new InvalidArgumentException('Unknown character column role: ' . $role);
			list($constant, $fallback, $required) = self::CHARACTER_COLUMNS[$role];
			if($required) {
				$resolved[$role] = \WebEngine\Backend\Game\Schema::reviewed($constant, $fallback);
				continue;
			}
			// An optional column that the authority in force did not review
			// is absent, and the page keeps its own display fallback.
			$optional = \WebEngine\Backend\Game\Schema::reviewedOptional($constant);
			if($optional !== null) $resolved[$role] = $optional;
		}
		return $resolved;
	}
	
	public function AccountCharacter($username) {
		if(!check_value($username)) return;
		if(!Validator::UsernameLength($username)) return;
		if(!Validator::AlphaNumeric($username)) return;
		// The read identifiers belong to the authority in force: an activated
		// draft owns them and refuses an identifier it did not review, and a
		// legacy installation keeps its profile identifiers.
		$nameCol = \WebEngine\Backend\Game\Schema::reviewed('_CLMN_CHR_NAME_', 'Name');
		$chrTable = \WebEngine\Backend\Game\Schema::reviewed('_TBL_CHR_', 'Character');
		$ownerCol = \WebEngine\Backend\Game\Schema::reviewed('_CLMN_CHR_ACCID_', 'AccountID');
		$result = $this->muonline->query_fetch("SELECT ".$this->_mappingIdentifier($nameCol)." FROM ".$this->_mappingIdentifier($chrTable)." WHERE ".$this->_mappingIdentifier($ownerCol)." = ?", array($username));
		if(!is_array($result)) return;
		
		foreach($result as $row) {
			if(!check_value($row[$nameCol])) continue;
			$return[] = $row[$nameCol];
		}
		
		if(!is_array($return)) return;
		return $return;
	}
	
	public function CharacterData($character_name) {
		if(!check_value($character_name)) return;
		$chrTable = \WebEngine\Backend\Game\Schema::reviewed('_TBL_CHR_', 'Character');
		$nameCol = \WebEngine\Backend\Game\Schema::reviewed('_CLMN_CHR_NAME_', 'Name');
		$result = $this->muonline->query_fetch("SELECT TOP 2 * FROM ".$this->_mappingIdentifier($chrTable)." WHERE ".$this->_mappingIdentifier($nameCol)." = ?", array($character_name));
		if(!is_array($result) || count($result) !== 1 || !is_array($result[0])) return;
		return $result[0];
	}
	
	public function CharacterBelongsToAccount($character_name,$username) {
		if(!check_value($character_name)) return;
		if(!check_value($username)) return;
		if(!Validator::UsernameLength($username)) return;
		if(!Validator::AlphaNumeric($username)) return;
		$characterData = $this->CharacterData($character_name);
		if(!is_array($characterData)) return;
		$ownerCol = \WebEngine\Backend\Game\Schema::reviewed('_CLMN_CHR_ACCID_', 'AccountID');
		if(strtolower($characterData[$ownerCol] ?? '') != strtolower($username)) return;
		return true;
		
	}
	
	public function CharacterExists($character_name) {
		if(!check_value($character_name)) return;
		$check = $this->CharacterData($character_name);
		if(!is_array($check)) return;
		return true;
	}
	
	public function DeductZEN($character_name,$zen_amount) {
		$this->_requireLegacyMutationSupport();
		if(!check_value($character_name)) return;
		if(!check_value($zen_amount)) return;
		if(!Validator::UnsignedNumber($zen_amount)) return;
		if($zen_amount < 1) return;
		if(!$this->CharacterExists($character_name)) return;
		$characterData = $this->CharacterData($character_name);
		if(!is_array($characterData)) return;
		$zenCol = defined('_CLMN_CHR_ZEN_') ? constant('_CLMN_CHR_ZEN_') : \WebEngine\Backend\Game\Schema::reviewed('_CLMN_CHR_ZEN_', 'Money');
		$chrTable = defined('_TBL_CHR_') ? constant('_TBL_CHR_') : $this->_mappingIdentifier(\WebEngine\Backend\Game\Schema::reviewed('_TBL_CHR_', 'Character'));
		$nameCol = defined('_CLMN_CHR_NAME_') ? constant('_CLMN_CHR_NAME_') : $this->_mappingIdentifier(\WebEngine\Backend\Game\Schema::reviewed('_CLMN_CHR_NAME_', 'Name'));
		$zenColSql = defined('_CLMN_CHR_ZEN_') ? $zenCol : $this->_mappingIdentifier($zenCol);
		if(($characterData[$zenCol] ?? 0) < $zen_amount) return;
		$deduct = $this->muonline->query("UPDATE ".$chrTable." SET ".$zenColSql." = ".$zenColSql." - ? WHERE ".$nameCol." = ? AND ".$zenColSql." >= ?", array($zen_amount, $character_name, $zen_amount));
		if(!$deduct) return;
		return true;
	}
	
	public function AccountCharacterIDC($username) {
		if(!check_value($username)) return;
		if(!Validator::UsernameLength($username)) return;
		if(!Validator::AlphaNumeric($username)) return;
		$data = $this->muonline->query_fetch_single("SELECT * FROM "._TBL_AC_." WHERE "._CLMN_AC_ID_." = ?", array($username));
		if(!is_array($data)) return;
		return $data[_CLMN_GAMEIDC_];
	}

	public function AccountCharacterMain($username) {
		if(!check_value($username)) return array();
		if(!Validator::UsernameLength($username)) return array();
		if(!Validator::AlphaNumeric($username)) return array();
		$acTable = \WebEngine\Backend\Game\Schema::reviewed('_TBL_AC_', 'AccountCharacter');
		$idCol = \WebEngine\Backend\Game\Schema::reviewed('_CLMN_AC_ID_', 'Id');
		$idcCol = defined('_CLMN_GAMEIDC_') ? constant('_CLMN_GAMEIDC_') : 'GameIDC';
		$data = $this->muonline->query_fetch_single("SELECT * FROM ".$this->_mappingIdentifier($acTable)." WHERE ".$this->_mappingIdentifier($idCol)." = ?", array($username));
		if(!is_array($data)) return array($idcCol => '');
		return $data;
	}

	public function SetMainCharacter($username, $character_name) {
		$this->_requireLegacyMutationSupport();
		if(!check_value($username) || !check_value($character_name)) return;
		if(!$this->CharacterBelongsToAccount($character_name, $username)) throw new Exception(lang('error_32'));
		$Account = new Account();
		if($Account->accountOnline($username)) throw new Exception(lang('error_14'));
		$acTable = defined('_TBL_AC_') ? constant('_TBL_AC_') : 'AccountCharacter';
		$idCol = defined('_CLMN_AC_ID_') ? constant('_CLMN_AC_ID_') : 'Id';
		$idcCol = defined('_CLMN_GAMEIDC_') ? constant('_CLMN_GAMEIDC_') : 'GameIDC';
		return $this->_executeTransactionalMutation(function() use ($acTable, $idcCol, $idCol, $character_name, $username) {
			return $this->muonline->query("UPDATE ".$this->_mappingIdentifier($acTable)." SET ".$this->_mappingIdentifier($idcCol)." = ? WHERE ".$this->_mappingIdentifier($idCol)." = ?", array($character_name, $username));
		});
	}
	
	// To be removed (backwards compatibility)
	public function GenerateCharacterClassAvatar($code=0,$alt=true,$img_tags=true) {
		return getPlayerClassAvatar($code, $img_tags, $alt, 'tables-character-class-img');
	}
	
	public function getMasterLevelInfo($character_name) {
		if(!defined('_TBL_MASTERLVL_') || !defined('_CLMN_ML_NAME_')) return;
		if(function_exists('backend') && !backend()->serverModes()->supports('master_progression')) return;
		if(!check_value($character_name)) return;
		$character = $this->CharacterData($character_name);
		if(!is_array($character)) return;
		$key = '_CLMN_ML_NAME_'; $identifier = $character_name;
		if(defined('_CLMN_ML_CHARIDX_')) {
			if(!defined('_CLMN_CHR_CHARIDX_')) return;
			$index = $character[constant('_CLMN_CHR_CHARIDX_')] ?? null;
			if(!is_scalar($index) || !preg_match('/^[0-9]{1,19}$/D', (string)$index)) return;
			$key = '_CLMN_ML_CHARIDX_'; $identifier = $index;
		}
		$mlTable = defined('_TBL_MASTERLVL_') ? constant('_TBL_MASTERLVL_') : 'MasterSkillTree';
		$mlNameCol = defined($key) ? constant($key) : 'Name';
		$CharInfo = $this->muonline->query_fetch("SELECT TOP 2 * FROM ".$this->_mappingIdentifier($mlTable)." WHERE ".$this->_mappingIdentifier($mlNameCol)." = ?", array($identifier));
		if(!is_array($CharInfo) || count($CharInfo) !== 1 || !is_array($CharInfo[0])) return;
		return $CharInfo[0];
	}
	private function _mappingIdentifier($identifier) {
		// The caller resolves the mapping constant to the identifier it holds
		// and passes that value here. A mapping constant name is not an
		// identifier, and accepting one would address a guessed column.
		if(!is_string($identifier) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $identifier)) throw new RuntimeException('Invalid character database mapping.');
		return '['.$identifier.']';
	}
	private function _requireLegacyMutationSupport() {
		if(!function_exists('backend') || !backend()->serverModes()->supports('legacy_character_mutations')) throw new DomainException('This character operation is unavailable for the selected server mode.');
		if(is_string($this->_character)&&$this->_character!==''){
			$control=defined('_CLMN_CHR_BLOCK_')?constant('_CLMN_CHR_BLOCK_'):'CtlCode';
			// The block check addresses the identifiers of the authority in
			// force, so a mapping constant name never reaches the SQL as a
			// guessed table or column.
			$chrTable=\WebEngine\Backend\Game\Schema::reviewed('_TBL_CHR_','Character');
			$nameCol=\WebEngine\Backend\Game\Schema::reviewed('_CLMN_CHR_NAME_','Name');
			$rows=$this->muonline->query_fetch('SELECT TOP 2 '.$this->_mappingIdentifier($control).' AS control_code FROM '.$this->_mappingIdentifier($chrTable).' WHERE '.$this->_mappingIdentifier($nameCol).'=?',[$this->_character]);
			if(!is_array($rows)||count($rows)!==1||(int)$rows[0]['control_code']!==0)throw new DomainException('Withdraw the market listing or resolve the character block before using character services.');
		}
	}
	
	protected function _moveCharacter($character_name,$map=0,$x=125,$y=125) {
		$this->_requireLegacyMutationSupport();
		if(!check_value($character_name)) return;
		$chrTable = defined('_TBL_CHR_') ? constant('_TBL_CHR_') : 'Character';
		$mapCol = defined('_CLMN_CHR_MAP_') ? constant('_CLMN_CHR_MAP_') : 'MapNumber';
		$mapXCol = defined('_CLMN_CHR_MAP_X_') ? constant('_CLMN_CHR_MAP_X_') : 'MapPosX';
		$mapYCol = defined('_CLMN_CHR_MAP_Y_') ? constant('_CLMN_CHR_MAP_Y_') : 'MapPosY';
		$nameCol = defined('_CLMN_CHR_NAME_') ? constant('_CLMN_CHR_NAME_') : 'Name';
		$move = $this->muonline->query("UPDATE ".$this->_mappingIdentifier($chrTable)." SET ".$this->_mappingIdentifier($mapCol)." = ?, ".$this->_mappingIdentifier($mapXCol)." = ?, ".$this->_mappingIdentifier($mapYCol)." = ? WHERE ".$this->_mappingIdentifier($nameCol)." = ?", array($map, $x, $y, $character_name));
		if(!$move) return;
		return true;
	}
	
	protected function _resetMagicList($character) {
		$this->_requireLegacyMutationSupport();
		$chrTable = defined('_TBL_CHR_') ? constant('_TBL_CHR_') : 'Character';
		$magicCol = defined('_CLMN_CHR_MAGIC_L_') ? constant('_CLMN_CHR_MAGIC_L_') : 'MagicList';
		$nameCol = defined('_CLMN_CHR_NAME_') ? constant('_CLMN_CHR_NAME_') : 'Name';
		$result = $this->muonline->query("UPDATE ".$this->_mappingIdentifier($chrTable)." SET ".$this->_mappingIdentifier($magicCol)." = null WHERE ".$this->_mappingIdentifier($nameCol)." = ?", array($character));
		if(!$result) return;
		return true;
	}
	
	protected function _getClassBaseStats($class) {
		if(!array_key_exists($class, $this->_classData)) throw new Exception(lang('error_109'));
		if(!array_key_exists('base_stats', $this->_classData[$class])) throw new Exception(lang('error_110'));
		if(!is_array($this->_classData[$class]['base_stats'])) throw new Exception(lang('error_110'));
		return $this->_classData[$class]['base_stats'];
	}

	/**
	 * Execute a multi-step character mutation inside an atomic database transaction
	 * with in-transaction offline verification and SQL Server `WITH (ROWLOCK, UPDLOCK)`
	 * row locking when a live PDO connection is available.
	 *
	 * @param callable $operation
	 * @return mixed
	 */
	protected function _executeTransactionalMutation(callable $operation) {
		$pdo = $this->_resolveMutationPdo();
		$started = false;
		if($pdo !== null && !$pdo->inTransaction()) {
			$started = (bool)$pdo->beginTransaction();
		}
		try {
			if(is_string($this->_username) && $this->_username !== '' && class_exists('Account')) {
				$Account = new Account();
				if($Account->accountOnline($this->_username)) {
					throw new Exception(lang('error_14'));
				}
			}
			if($pdo !== null && is_string($this->_character) && $this->_character !== '') {
				$driver = '';
				try {
					$driver = strtolower((string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME));
				} catch (\Throwable $driverError) {
					$driver = '';
				}
				if(in_array($driver, array('sqlsrv', 'dblib', 'odbc'), true)) {
					$chrTable = defined('_TBL_CHR_') ? constant('_TBL_CHR_') : \WebEngine\Backend\Game\Schema::reviewed('_TBL_CHR_', 'Character');
					$nameCol = defined('_CLMN_CHR_NAME_') ? constant('_CLMN_CHR_NAME_') : \WebEngine\Backend\Game\Schema::reviewed('_CLMN_CHR_NAME_', 'Name');
					$lockStmt = $pdo->prepare('SET LOCK_TIMEOUT 3000; SELECT 1 FROM '.$this->_mappingIdentifier($chrTable).' WITH (ROWLOCK, UPDLOCK) WHERE '.$this->_mappingIdentifier($nameCol).' = ?');
					if($lockStmt !== false) {
						$lockStmt->execute(array($this->_character));
						$lockStmt->closeCursor();
					}
				}
			}
			$result = $operation();
			if($started && $pdo !== null && $pdo->inTransaction()) {
				$pdo->commit();
			}
			return $result;
		} catch (\Throwable $error) {
			if($started && $pdo !== null && $pdo->inTransaction()) {
				$pdo->rollBack();
			}
			throw $error;
		}
	}

	/**
	 * Resolve the underlying PDO connection for atomic character mutations when present.
	 *
	 * @return \PDO|null
	 */
	private function _resolveMutationPdo() {
		if($this->muonline instanceof \PDO) {
			return $this->muonline;
		}
		if(is_object($this->muonline) && isset($this->muonline->db) && $this->muonline->db instanceof \PDO) {
			return $this->muonline->db;
		}
		if(is_object($this->muonline) && isset($this->muonline->memory) && is_object($this->muonline->memory) && isset($this->muonline->memory->db) && $this->muonline->memory->db instanceof \PDO) {
			return $this->muonline->memory->db;
		}
		return null;
	}
	
}
