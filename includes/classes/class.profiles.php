<?php
require_once dirname(__DIR__).'/backend/autoload.php';
require_once dirname(__DIR__).'/backend/src/Game/Schema.php';
require_once dirname(__DIR__).'/backend/src/Game/Features.php';
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.0
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2019 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

class weProfiles {
	# PHP 8.2 no longer allows undeclared properties; these were created dynamically.
	public $common;
	public $dB;
	
	private $_request;
	private $_type;
	
	private $_reqMaxLen;
	private $_guildsCachePath;
	private $_playersCachePath;
	private $_cacheUpdateTime;
	/** Whether the profile cache directory is usable. The cache is an optimisation, never a requirement. */
	private $_guildsCacheReady = false;
	private $_playersCacheReady = false;
	
	private $_fileData;

	/**
	 * The character columns the public player profile states.
	 *
	 * Each role names one column, the mapping constant that decides it and
	 * whether the profile can be published without it. A required column the
	 * authority in force did not review is refused, because a profile that
	 * reports a level or a strength it never read states something false
	 * about a real character. An optional column it did not review is
	 * absent, and the profile says nothing about it.
	 */
	private const PLAYER_COLUMNS = [
		'name' => ['_CLMN_CHR_NAME_', 'Name', true],
		'class' => ['_CLMN_CHR_CLASS_', 'Class', true],
		'level' => ['_CLMN_CHR_LVL_', 'cLevel', true],
		'strength' => ['_CLMN_CHR_STAT_STR_', 'Strength', true],
		'agility' => ['_CLMN_CHR_STAT_AGI_', 'Dexterity', true],
		'vitality' => ['_CLMN_CHR_STAT_VIT_', 'Vitality', true],
		'energy' => ['_CLMN_CHR_STAT_ENE_', 'Energy', true],
		'pk_kills' => ['_CLMN_CHR_PK_KILLS_', 'PkCount', true],
		'map' => ['_CLMN_CHR_MAP_', 'MapNumber', true],
		'account' => ['_CLMN_CHR_ACCID_', 'AccountID', true],
		'zen' => ['_CLMN_CHR_ZEN_', 'Money', false],
		'map_x' => ['_CLMN_CHR_MAP_X_', 'MapPosX', false],
		'map_y' => ['_CLMN_CHR_MAP_Y_', 'MapPosY', false],
		'inventory' => ['_CLMN_CHR_INV_', 'Inventory', false],
		'resets' => ['_CLMN_CHR_RSTS_', 'ResetCount', false],
		'grand_resets' => ['_CLMN_CHR_GRSTS_', 'GrandResetCount', false],
		'leadership' => ['_CLMN_CHR_STAT_CMD_', 'Leadership', false],
	];

	/**
	 * The guild columns the public guild profile states.
	 *
	 * The emblem is optional, because the profile shows its own
	 * placeholder when a guild has none. The score, the master and the
	 * notice are stated by the page, so a profile that cannot read them
	 * would publish something false about a real guild.
	 */
	private const GUILD_COLUMNS = [
		'table' => ['_TBL_GUILD_', 'Guild', true],
		'name' => ['_CLMN_GUILD_NAME_', 'G_Name', true],
		'score' => ['_CLMN_GUILD_SCORE_', 'G_Score', true],
		'master' => ['_CLMN_GUILD_MASTER_', 'G_Master', true],
		'notice' => ['_CLMN_GUILD_NOTICE_', 'G_Notice', true],
		'logo' => ['_CLMN_GUILD_LOGO_', 'G_Mark', false],
	];

	/**
	 * The guild member columns the public profile reads.
	 */
	private const GUILD_MEMBER_COLUMNS = [
		'table' => ['_TBL_GUILDMEMB_', 'GuildMember', true],
		'character' => ['_CLMN_GUILDMEMB_CHAR_', 'Name', true],
		'name' => ['_CLMN_GUILDMEMB_NAME_', 'G_Name', true],
		'status' => ['_CLMN_GUILDMEMB_STATUS_', 'G_Status', false],
	];

	/**
	 * The identifiers of one profile read belong to the authority in force.
	 *
	 * An activated draft owns them and refuses one it did not review, and
	 * a legacy installation keeps its profile identifiers. A required
	 * identifier that cannot be read stops the read, because the profile
	 * cannot state a value it never read. An optional identifier that
	 * cannot be read is absent, and the profile reports nothing about it.
	 *
	 * @param array<string,array{0:string,1:string,2:bool}> $map The columns of the read.
	 * @param string[] $roles The roles the read publishes.
	 * @param bool $optional Whether every role of the read is optional.
	 * @return array<string,string> The identifier of every resolved role.
	 */
	private function _identifiers(array $map, array $roles, bool $optional = false): array {
		$resolved = [];
		foreach($roles as $role) {
			if(!isset($map[$role])) throw new InvalidArgumentException('Unknown profile column role: '.$role);
			list($constant, $fallback, $required) = $map[$role];
			if($optional) $required = false;
			if($required) {
				$resolved[$role] = \WebEngine\Backend\Game\Schema::reviewed($constant, $fallback);
				continue;
			}
			$value = \WebEngine\Backend\Game\Schema::reviewedOptional($constant);
			if($value !== null) $resolved[$role] = $value;
		}
		return $resolved;
	}

	/**
	 * The identifier of a resolved column, bracketed for the SQL.
	 *
	 * The caller resolves the mapping constant to the identifier it holds
	 * and passes that value here, so a mapping constant name can never
	 * reach the SQL as a guessed table or column.
	 */
	private function _identifier(string $identifier): string {
		if(!is_string($identifier) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $identifier)) throw new RuntimeException('Invalid profile database mapping.');
		return '['.$identifier.']';
	}
	
	function __construct() {
		
		# database
		$this->common = new common();
		$this->dB = Connection::Database('MuOnline');

		# settings
		$this->_guildsCachePath = __PATH_CACHE__ . 'profiles/guilds/';
		$this->_playersCachePath = __PATH_CACHE__ . 'profiles/players/';
		$this->_cacheUpdateTime = 300;
		
		# The profile cache is an optimisation, so its directory is created on
		# demand. A profile page must never fail because the cache was never
		# created; the profile is then read live instead.
		$this->_guildsCacheReady = $this->checkCacheDir($this->_guildsCachePath);
		$this->_playersCacheReady = $this->checkCacheDir($this->_playersCachePath);
		
	}

	
	public function setType($input) {
		switch($input) {
			case "guild":
				$this->_type = "guild";
				$this->_reqMaxLen = 8;
				break;
			default:
				$this->_type = "player";
				$this->_reqMaxLen = 10;
		}
	}
	
	public function setRequest($input) {
		if(!Validator::AlphaNumeric($input)) throw new Exception(lang('error_25',true));
		if(strlen($input) > $this->_reqMaxLen) throw new Exception(lang('error_25',true));
		if(strlen($input) < 4) throw new Exception(lang('error_25',true));
		$this->_request = $input;
	}
	
	private function checkCacheDir($path): bool {
		if(!check_value($path)) return false;
		if(!is_dir($path)) {
			// The cache directory is created on demand. It was never created on
			// a deployment that had no profile page open yet, and the page
			// refused to render for that reason alone.
			@mkdir($path, 0755, true);
		}
		if(!is_dir($path) || !is_writable($path)) {
			// The cache cannot be used, so the profile is read live. This is
			// reported and never fatal: a profile page is not a cache service.
			if(class_exists('\WebEngine\Backend\Support\ErrorHandler')) {
				\WebEngine\Backend\Support\ErrorHandler::report(new \RuntimeException('Profile cache directory is unusable: '.$path),'profiles.cache','profile','PROFILE_CACHE_UNAVAILABLE');
			}
			return false;
		}
		return true;
	}
	
	private function checkCache() {
		switch($this->_type) {
			case 'guild':
				if(!$this->_guildsCacheReady) {
					// No usable cache: the guild is read live.
					$this->cacheGuildData();
					return;
				}
				$reqFile=$this->cacheFile('guild');
				if(!file_exists($reqFile)) {
					$this->cacheGuildData();
				}
				$fileData=file_get_contents($reqFile);
				$fileData=explode("|",$fileData);
				if(is_array($fileData)) {
					if(time() > ($fileData[0]+$this->_cacheUpdateTime)) {
						$this->cacheGuildData();
					}
				} else {
					throw new Exception(lang('error_21',true));
				}
				$this->_fileData=file_get_contents($reqFile);
				break;
			default:
				if(!$this->_playersCacheReady) {
					// No usable cache: the player is read live.
					$this->cachePlayerData();
					return;
				}
				$reqFile=$this->cacheFile('player');
				if(!file_exists($reqFile)) {
					$this->cachePlayerData();
				}
				$fileData=file_get_contents($reqFile);
				$fileData=explode("|",$fileData);
				if(is_array($fileData)) {
					if(time() > ($fileData[0]+$this->_cacheUpdateTime)) {
						$this->cachePlayerData();
					}
				} else {
					throw new Exception(lang('error_21',true));
				}
				$this->_fileData=file_get_contents($reqFile);
		}
	}

	private function cacheFile($type) {
		$directory=$type==='guild'?$this->_guildsCachePath:$this->_playersCachePath;
		return $directory.strtolower($this->_request).'.'.substr(\WebEngine\Backend\Game\Schema::fingerprint(),0,24).'.cache';
	}
	
	private function cacheGuildData() {
		$guild = $this->_identifiers(self::GUILD_COLUMNS, array('table','name','score','master','notice','logo'));
		$memberColumns = $this->_identifiers(self::GUILD_MEMBER_COLUMNS, array('table','character','name','status'));
		
		// General Data
		// The emblem is optional, so a deployment without a reviewed emblem
		// column reads the guild without one and the page shows its own
		// placeholder instead of an emblem it never read.
		$logo = $guild['logo'] ?? null;
		$select = 'SELECT *';
		if($logo !== null) $select = 'SELECT *, CONVERT(varchar(max), '.$this->_identifier($logo).', 2) as '.$this->_identifier($logo);
		$guildData = $this->dB->query_fetch_single($select.' FROM '.$this->_identifier($guild['table']).' WHERE '.$this->_identifier($guild['name']).' = ?', array($this->_request));
		if(!$guildData) throw new Exception(lang('error_25',true));

		// Guild Alianzas
		$Alianzas_memb = '';
		$union = \WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_GUILD_UNION_');
		if(\WebEngine\Backend\Game\Features::supports('guild_unions') && $union !== null && !empty($guildData[$union])){
			$guildAliData = $this->dB->query_fetch('SELECT '.$this->_identifier($guild['name']).' FROM '.$this->_identifier($guild['table']).' WHERE '.$this->_identifier($union).' = ?', array($guildData[$union]));
			if(is_array($guildAliData)) {
				$Alianzas = array();
				foreach($guildAliData as $gali) {
					if(!empty($gali[$guild['name']])) $Alianzas[] = $gali[$guild['name']];
				}
				$Alianzas_memb = implode(",", $Alianzas);
			}
		}

		// Members
		$guildMembers = $this->dB->query_fetch('SELECT * FROM '.$this->_identifier($memberColumns['table']).' WHERE '.$this->_identifier($memberColumns['name']).' = ?', array($this->_request));
		$members = array();
		if(is_array($guildMembers)) {
			foreach($guildMembers as $gmember) {
				$status = isset($memberColumns['status']) ? ($gmember[$memberColumns['status']] ?? 0) : 0;
				$members[] = $gmember[$memberColumns['character']].'-'.$status;
			}
		}
		$gmembers_str = implode(",", $members);

		// Cache
		$data = array(
			time(),
			$guildData[$guild['name']],
			$logo !== null ? ($guildData[$logo] ?? '') : '',
			$guildData[$guild['score']],
			$guildData[$guild['master']],
			$guildData[$guild['notice']],
			$gmembers_str,
			$Alianzas_memb,
		);
		
		// Cache Ready Data
		$cacheData = implode("|", $data);
		
		// Update Cache File
		// The profile is always available: when the cache cannot be written the
		// data is kept in memory for this request instead.
		$this->_fileData = $cacheData;
		if(!$this->_guildsCacheReady) return;
		$reqFile = $this->cacheFile('guild');
		$fp = @fopen($reqFile, 'w+');
		if($fp === false) return;
		fwrite($fp, $cacheData);
		fclose($fp);
	}
	
	private function cachePlayerData() {
		$Character = new Character();
		$columns = $this->_identifiers(self::PLAYER_COLUMNS, array('name','class','level','strength','agility','vitality','energy','pk_kills','map','account','zen','map_x','map_y','inventory','resets','grand_resets','leadership'));
		
		// general player data
		$playerData = $Character->CharacterData($this->_request);
		if(!$playerData) throw new Exception(lang('error_25',true));
		
		// master level data
		$playerMasterLevel = 0;
		if(\WebEngine\Backend\Game\Features::supports('master_progression')) {
			// The master level is optional: a deployment without a reviewed
			// master level table keeps the public cache shape stable for
			// native pre-master game versions.
			$masterTable = \WebEngine\Backend\Game\Schema::reviewedOptional('_TBL_MASTERLVL_');
			$masterLevel = \WebEngine\Backend\Game\Schema::reviewedOptional('_CLMN_ML_LVL_');
			if($masterTable !== null && $masterLevel !== null) {
				if($masterTable === \WebEngine\Backend\Game\Schema::reviewed('_TBL_CHR_', 'Character')) {
					$playerMasterLevel = $playerData[$masterLevel] ?? 0;
				} else {
					$masterLevelInfo = $Character->getMasterLevelInfo($this->_request);
					if(is_array($masterLevelInfo)) {
						$playerMasterLevel = $masterLevelInfo[$masterLevel] ?? 0;
					}
				}
			}
		}
		
		// guild data
		// The guild of a character is a detail of the profile, so a
		// deployment without a reviewed guild member table has none.
		$guild = "";
		$memberColumns = $this->_identifiers(self::GUILD_MEMBER_COLUMNS, array('table','character','name'), true);
		if(count($memberColumns) === 3) {
			$guildData = $this->dB->query_fetch_single('SELECT * FROM '.$this->_identifier($memberColumns['table']).' WHERE '.$this->_identifier($memberColumns['character']).' = ?', array($this->_request));
			if($guildData) $guild = $guildData[$memberColumns['name']] ?? '';
		}
		
		// online status
		// The offline proof refuses when the authority in force cannot answer
		// it, and the profile publishes that refusal instead of a status it
		// never proved.
		$status = 0;
		if($this->common->accountOnline($playerData[$columns['account']] ?? '')) {
			$status = 1;
		}
		
		// Cache
		$resets = 0;
		if(isset($columns['resets']) && isset($playerData[$columns['resets']])) $resets = $playerData[$columns['resets']];
		else $resets = $playerData['ResetCount'] ?? $playerData['Resets'] ?? 0;
		$grandResets = 0;
		if(isset($columns['grand_resets']) && check_value($playerData[$columns['grand_resets']] ?? null)) $grandResets = $playerData[$columns['grand_resets']];
		else $grandResets = $playerData['MasterResetCount'] ?? $playerData['GrandResets'] ?? 0;
		$leadership = 0;
		if(\WebEngine\Backend\Game\Features::supports('leadership') && isset($columns['leadership'])) $leadership = $playerData[$columns['leadership']] ?? 0;
		$inventory = isset($columns['inventory']) && isset($playerData[$columns['inventory']]) ? substr((string)$playerData[$columns['inventory']],2) : '';
		$data = array(
			time(),
			$playerData[$columns['name']] ?? '',
			$playerData[$columns['class']] ?? '',
			$playerData[$columns['level']] ?? '',
			$resets,
			$playerData[$columns['strength']] ?? '',
			$playerData[$columns['agility']] ?? '',
			$playerData[$columns['vitality']] ?? '',
			$playerData[$columns['energy']] ?? '',
			$leadership,
			$playerData[$columns['pk_kills']] ?? '',
			$grandResets,
			$guild,
			$status,
			check_value($playerMasterLevel) ? $playerMasterLevel : 0,
			isset($columns['zen']) ? ($playerData[$columns['zen']] ?? '') : '',
			$playerData[$columns['map']] ?? '',
			isset($columns['map_x']) ? ($playerData[$columns['map_x']] ?? '') : '',
			isset($columns['map_y']) ? ($playerData[$columns['map_y']] ?? '') : '',
			$inventory,
		);
		
		// Cache Ready Data
		$cacheData = implode("|", $data);
		
		// Update Cache File
		// The profile is always available: when the cache cannot be written the
		// data is kept in memory for this request instead.
		$this->_fileData = $cacheData;
		if(!$this->_playersCacheReady) return;
		$reqFile = $this->cacheFile('player');
		$fp = @fopen($reqFile, 'w+');
		if($fp === false) return;
		fwrite($fp, $cacheData);
		fclose($fp);
	}
	
	public function data() {
		if(!check_value($this->_type)) throw new Exception(lang('error_21',true));
		if(!check_value($this->_request)) throw new Exception(lang('error_21',true));
		$this->checkCache();
		return(explode("|", $this->_fileData));
	}
	
	
}
