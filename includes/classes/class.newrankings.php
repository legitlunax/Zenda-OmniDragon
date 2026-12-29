<?php
require_once dirname(__DIR__, 2).'/includes/classes/class.sitebranding.php';
require_once dirname(__DIR__).'/backend/src/Game/Schema.php';
require_once dirname(__DIR__).'/backend/src/Game/Features.php';
require_once dirname(__DIR__).'/backend/src/Game/RankingPresets.php';
require_once dirname(__DIR__).'/backend/src/Rankings/Renderer.php';
require_once dirname(__DIR__).'/backend/src/Rankings/Visibility.php';
require_once dirname(__DIR__).'/backend/src/Localization/Catalog.php';
require_once dirname(__DIR__).'/backend/src/Database/Universal/TwoTierConcurrencyEngine.php';
class NewRankings {
	/** The definition snapshot is a safety net; an administrator edit drops it at once. */
	const DEFINITIONS_TTL = 300;
	private $_me;
	private $_mu;
	private $_definitions = null;
	private $_definitionsBySlug = array();
	private $_rankingVisibility = null;
	
	function __construct() {
		// The databases are opened on first use. Reading the ranking definitions
		// no longer opens the game database when every snapshot is still fresh.
	}
	/** Website database handle; the game database is only used by the ranking reads. */
	private function me() {
		if($this->_me === null) {
			try {
				$this->_me = Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
			} catch (Throwable $e) {
				$this->_me = Connection::Database('Me_MuOnline');
			}
		}
		return $this->_me;
	}
	/** Game database handle. */
	private function mu() {
		if($this->_mu === null) $this->_mu = Connection::Database('MuOnline');
		return $this->_mu;
	}

	/**
	 * Apply Tier 1 Zero-Freeze Read (`WITH (NOLOCK)`) hints to a ranking `SELECT` query
	 * when targeting a live SQL Server driver (`sqlsrv`, `dblib`, `odbc`), while
	 * leaving SQLite and synthetic test doubles unchanged.
	 *
	 * @param string $sql
	 * @param bool $forceSqlServer
	 * @return string
	 */
	public function applyReadTierHints($sql, $forceSqlServer = false) {
		if($forceSqlServer) {
			return \WebEngine\Backend\Database\Universal\TwoTierConcurrencyEngine::injectNoLockHints((string)$sql);
		}
		return $this->_noLockSql((string)$sql);
	}

	private function _noLockSql($sql) {
		$mu = $this->mu();
		if(!($mu instanceof \dB) || !isset($mu->db) || !($mu->db instanceof \PDO)) {
			return $sql;
		}
		try {
			$driver = strtolower((string)$mu->db->getAttribute(\PDO::ATTR_DRIVER_NAME));
		} catch (Throwable $e) {
			return $sql;
		}
		if(!in_array($driver, array('sqlsrv', 'dblib', 'odbc'), true)) {
			return $sql;
		}
		return \WebEngine\Backend\Database\Universal\TwoTierConcurrencyEngine::injectNoLockHints((string)$sql);
	}
	
	public function loadAll() {
		if($this->_definitions !== null) return $this->_definitions;
		$rows = $this->_readDefinitionRows();
		if($rows === null) {
			$r = $this->me()->query_fetch("SELECT * FROM ZendaWeb_NEWRANKINGS WHERE is_active=1 ORDER BY sort_order ASC, id ASC");
			if($r === false) throw new RuntimeException('Could not load ranking definitions.');
			$rows = is_array($r) ? array_values($r) : array();
			$this->_writeDefinitionRows($rows);
		}
		$rows = array_map(array('\\WebEngine\\Backend\\Game\\RankingPresets','compatibleDefinition'),$rows);
		$this->_definitions = array_values(array_filter($rows, static function($definition){return $definition !== null && \WebEngine\Backend\Game\RankingPresets::availableDefinition($definition);}));
		foreach($this->_definitions as $definition) $this->_definitionsBySlug[$definition['slug']] = $definition;
		return $this->_definitions;
	}
	/**
	 * The active ranking definitions change only when an administrator edits
	 * them. Reading them from a snapshot keeps the website database out of the
	 * path of every page view; the snapshot is dropped by every write.
	 */
	private function _definitionFile() {
		return __PATH_CACHE__.'newrankings_definitions.cache';
	}
	private function _readDefinitionRows() {
		$f = $this->_definitionFile();
		if(!is_file($f)) return null;
		$payload = json_decode(@file_get_contents($f),true);
		if(!is_array($payload) || ($payload['version']??null)!==1 || !is_array($payload['rows']??null)) return null;
		if(!is_int($payload['generated_at']??null) || $payload['generated_at']>time()) return null;
		if(time()-$payload['generated_at']>self::DEFINITIONS_TTL) return null;
		foreach($payload['rows'] as $row) if(!is_array($row)) return null;
		return $payload['rows'];
	}
	private function _writeDefinitionRows(array $rows) {
		// The snapshot mirrors a read of the website database. Any other data
		// source is read directly, so a fixture keeps its own read contract.
		if(!($this->_me instanceof \dB)) return false;
		$f = $this->_definitionFile();
		if(is_link($f) || !is_dir(dirname($f)) || !is_writable(dirname($f))) return false;
		try {
			$payload = json_encode(array('version'=>1,'generated_at'=>time(),'rows'=>$rows),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
		} catch (Throwable $error) { return false; }
		$temporary = tempnam(dirname($f),'.newrankings-');
		if($temporary===false) return false;
		try {
			if(file_put_contents($temporary,$payload,LOCK_EX)!==strlen($payload)) return false;
			return rename($temporary,$f);
		} finally { if(is_file($temporary)) unlink($temporary); }
	}
	public function loadAllAdmin() {
		$r = $this->me()->query_fetch("SELECT * FROM ZendaWeb_NEWRANKINGS ORDER BY sort_order ASC, id ASC");
		return is_array($r) ? $r : array();
	}
	/** Use the same active guild definition as the NewRankings navigation. */
	public function guildDefinition() {
		foreach($this->loadAll() as $definition) {
			if($this->_isGuildRanking($definition) && ($definition['display_template']??'') !== 'guild_event') return $definition;
		}
		return null;
	}
	public function playerDefinitions() {
		return array_values(array_filter($this->loadAll(),function($definition){return !$this->_isGuildRanking($definition);}));
	}
	/** Public ticker uses the same sorted snapshots as ranking and Hall of Fame pages. */
	public function tickerLeaders() {
		$leaders=array();$featured=null;
		foreach($this->loadAll() as $definition) {
			if($this->_isGuildRanking($definition) && ($definition['display_template']??'') !== 'guild_event' && !$this->_visibility()->guildsShown()) continue;
			try {
				$rows=$this->getOrFetch($definition['slug']);
				$guild=$this->_isGuildRanking($definition);
				$name=is_array($rows)&&isset($rows[0])?($rows[0][$guild?'G_Name':'Name']??null):null;
				if(!is_string($name)||trim($name)==='')continue;
				$entry=array('title'=>(string)$definition['title'],'slug'=>(string)$definition['slug'],'name'=>$name,'guild'=>$guild,'fame'=>false);
				$leaders[]=$entry;
				if(!$guild&&$featured===null)$featured=$entry;
			} catch(Throwable $error) {
				// One unavailable ranking must not break navigation or other leaders.
			}
		}
		if($featured!==null && $this->_visibility()->hallShown('halloffame')) {$featured['slug']='hall-of-fame';$featured['fame']=true;$leaders[]=$featured;}
		return $leaders;
	}
	public function getById($id) {
		$r = $this->me()->query_fetch("SELECT * FROM ZendaWeb_NEWRANKINGS WHERE id=?", array($id));
		return (is_array($r) && !empty($r)) ? $r[0] : null;
	}
	public function getBySlug($slug) {
		if(array_key_exists($slug, $this->_definitionsBySlug)) return $this->_definitionsBySlug[$slug];
		$r = $this->me()->query_fetch("SELECT * FROM ZendaWeb_NEWRANKINGS WHERE slug=? AND is_active=1", array($slug));
		$definition = is_array($r) && !empty($r) ? \WebEngine\Backend\Game\RankingPresets::compatibleDefinition($r[0]) : null;
		return $this->_definitionsBySlug[$slug] = ($definition !== null && \WebEngine\Backend\Game\RankingPresets::availableDefinition($definition)) ? $definition : null;
	}
	private function _forgetDefinitions() {
		$this->_definitions = null;
		$this->_definitionsBySlug = array();
		$f = $this->_definitionFile();
		if(is_file($f)) @unlink($f);
	}
	public function fetchData($def) {
		$def=\WebEngine\Backend\Game\RankingPresets::compatibleDefinition($def);
		if($def===null)throw new DomainException('This ranking requires tables or score columns absent from the discovered database.');
		if(!\WebEngine\Backend\Game\RankingPresets::availableDefinition($def))throw new DomainException('This native ranking is unavailable for the selected server mode.');
		// Special handling for online players ranking
		if($def['query_type'] == 'online') {
			return $this->_fetchOnlinePlayers($def);
		}
		
		$select = $def['query_select'];
		$from = $def['query_from'];
		$join = $def['query_join'] ? ' '.$def['query_join'] : '';
		$where = $def['query_where'] ? ' WHERE '.$def['query_where'] : '';
		$orderby = $def['query_orderby'];
		// Stable tie ordering keeps the homepage and guild center identical.
		if($this->_isGuildRanking($def) && !preg_match('/\bG_Name\b/i',$orderby)) $orderby .= ', G_Name ASC';
		$limit = max(1,min(1000,intval($def['results_limit'])));
		$sql = "SELECT TOP ".$limit." ".$select." FROM ".$from.$join.$where." ORDER BY ".$orderby;
		$r = $this->mu()->query_fetch($this->_noLockSql($sql));
		if($r === false) throw new RuntimeException('Could not read ranking data.');
		return is_array($r) ? $r : array();
	}
	
	private function _fetchOnlinePlayers($def) {
		// Load online characters from cache (JSON format)
		$onlineChars = loadCache('online_characters.cache');
		if(!is_array($onlineChars)) throw new RuntimeException('The online character snapshot is unavailable.');
		if(empty($onlineChars)) return array();
		
		$limit = max(1,min(1000,intval($def['results_limit'])));
		$orderby = $def['query_orderby'];
		$select = $def['query_select'];
		$from = $def['query_from'];
		
		// The built-in online ranking needs only currently online characters.
		// Keep custom FROM expressions and SQL Server's parameter limit compatible.
		$params = array(); $where = '';
		$mappedTable=\WebEngine\Backend\Game\Schema::mapped('_TBL_CHR_','Character');
		if(count($onlineChars) <= 2000 && preg_match('/^(?:(?:\[[^\]]+(?:\]\][^\]]*)*\]|[A-Za-z_][A-Za-z0-9_]*)\.){0,2}\[?'.preg_quote($mappedTable,'/').'\]?$/iD', trim($from))) {
			$params = array_values($onlineChars);
			$where = ' WHERE '.\WebEngine\Backend\Game\Schema::id('_CLMN_CHR_NAME_','Name').' IN ('.implode(',', array_fill(0, count($params), '?')).')';
		}
		$sql = $this->_noLockSql("SELECT ".$select." FROM ".$from.$where." ORDER BY ".$orderby);
		$onlineLookup = array_flip($onlineChars);
		$result = array();
		$count = 0;
		$muDb = $this->mu();
		if(method_exists($muDb, 'query_each')) {
			$ok = $muDb->query_each($sql, $params, static function(array $row) use ($onlineLookup, $limit, &$result, &$count): bool {
				if(isset($row['Name']) && isset($onlineLookup[$row['Name']])) {
					$result[] = $row;
					$count++;
					if($count >= $limit) return false;
				}
				return true;
			});
			if($ok === false) throw new RuntimeException('Could not read online ranking data.');
			return $result;
		}
		$chars = $muDb->query_fetch($sql, $params);
		if($chars === false) throw new RuntimeException('Could not read online ranking data.');
		if(!is_array($chars)) return array();
		
		foreach($chars as $row) {
			if(isset($row['Name']) && isset($onlineLookup[$row['Name']])) {
				$result[] = $row;
				$count++;
				if($count >= $limit) break;
			}
		}
		return $result;
	}
	private function _cacheFile($slug) {
		if(!is_string($slug)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$slug)) throw new InvalidArgumentException('Invalid ranking slug.');
		return __PATH_CACHE__.'newrankings_'.$slug.'.cache';
	}
	private function _cacheDefinitionHash($def) {
		$keys=array('query_type','query_select','query_from','query_join','query_where','query_orderby','results_limit','columns_definition','display_template');
		$values=array();foreach($keys as $key)$values[$key]=$def[$key]??null;
		$values['game_schema']=\WebEngine\Backend\Game\Schema::fingerprint();
		$values['ranking_schema']=\WebEngine\Backend\Game\RankingSchema::active()['fingerprint']??null;
		return hash('sha256',json_encode($values,JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR));
	}
	private function _readRankingCache($slug) {
		$f = $this->_cacheFile($slug);
		if(!is_file($f))return null;
		$payload=json_decode(file_get_contents($f),true);
		if(!is_array($payload)||($payload['version']??null)!==2||!is_array($payload['rows']??null)||!is_int($payload['generated_at']??null)||!is_string($payload['definition_hash']??null))return null;
		foreach($payload['rows'] as $row)if(!is_array($row))return null;
		return $payload;
	}
	public function isCacheStale($slug, $ttl, $def = null) {
		$cache=$this->_readRankingCache($slug);
		return $this->_isRankingCacheStale($cache, $ttl, $def);
	}
	private function _isRankingCacheStale($cache, $ttl, $def) {
		if(!$cache)return true;
		if($def && $cache['definition_hash']!==$this->_cacheDefinitionHash($def))return true;
		return time()-$cache['generated_at']>=max(1,(int)$ttl)||$cache['generated_at']>time();
	}
	public function loadFromCache($slug, $def = null) {
		$cache=$this->_readRankingCache($slug);
		if(!$cache)return array();
		if(!$def) $def = $this->getBySlug($slug);
		if(!$def||$cache['definition_hash']!==$this->_cacheDefinitionHash($def))return array();
		return $cache['rows'];
	}
	public function updateCache($slug, $data, $def = null) {
		if(!is_array($data)) return false;
		if(!$def)$def=$this->getBySlug($slug);
		if(!$def)return false;
		$f = $this->_cacheFile($slug);
		if(is_link($f)||!is_dir(dirname($f))||!is_writable(dirname($f)))return false;
		$cache=json_encode(array('version'=>2,'generated_at'=>time(),'definition_hash'=>$this->_cacheDefinitionHash($def),'rows'=>array_values($data)),JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
		$temporary=tempnam(dirname($f),'.newrankings-');
		if($temporary===false)return false;
		try {
			if(file_put_contents($temporary,$cache,LOCK_EX)!==strlen($cache))return false;
			return rename($temporary,$f);
		} finally {if(is_file($temporary))unlink($temporary);}
	}
	public function getOrFetch($slug) {
		$def = $this->getBySlug($slug);
		if(!$def) return null;
		$ttl = intval($def['cache_ttl']); if($ttl <= 0) $ttl = 300;
		$cache = $this->_readRankingCache($slug);
		if($this->_isRankingCacheStale($cache, $ttl, $def)) {
			try {
				if(function_exists('backend')) {
					$tasks = backend()->services()->get('tasks');
					if($tasks->taskByFile('rankings.php') !== null) {
						$tasks->refreshCache('newrankings_'.$slug.'.cache', true);
						return $this->loadFromCache($slug, $def);
					}
				}
				// Keep installations without a configured task compatible.
				$data = $this->fetchData($def);
				if(!$this->updateCache($slug, $data, $def)) throw new RuntimeException('Could not save ranking data.');
				return $data;
			} catch(Throwable $error) {
				error_log('Ranking refresh failed: '.$slug);
				return $this->loadFromCache($slug, $def);
			}
		}
		return $cache['rows'];
	}
	/** Refresh active snapshots; manual task runs rebuild even warm caches. */
	public function refreshCaches($force = false) {
		$failed = array();
		foreach($this->loadAll() as $definition) {
			$slug = $definition['slug'];
			try {
				$ttl = (int)$definition['cache_ttl'];
				if(!$force && !$this->isCacheStale($slug, $ttl > 0 ? $ttl : 300, $definition)) continue;
				$data = $this->fetchData($definition);
				if(!$this->updateCache($slug, $data, $definition)) throw new RuntimeException('Could not save ranking data.');
				unset($data);
			} catch(Throwable $error) {
				$failed[] = $slug;
			}
		}
		if($failed) throw new RuntimeException('Could not refresh rankings: '.implode(', ', $failed));
		return true;
	}
	public function getUserRankPosition($username, $slug) {
		$data = $this->getOrFetch($slug);
		if(empty($data)) return array('rank' => 0, 'found' => false);
		$pos = 1;
		foreach($data as $row) {
			$nameCol = isset($row['Name']) ? $row['Name'] : (isset($row['G_Name']) ? $row['G_Name'] : '');
			if(check_value($nameCol) && strcasecmp($nameCol, $username) == 0) {
				return array('rank' => $pos, 'found' => true);
			}
			$pos++;
		}
		return array('rank' => 0, 'found' => false);
	}
	public function findPositions($name, $guildRanking = false) {
		$result = array();
		foreach($this->loadAll() as $definition) {
			if($this->_isGuildRanking($definition) !== (bool)$guildRanking) continue;
			$data = $this->getOrFetch($definition['slug']);
			if(!is_array($data)) continue;
			$position = 1;
			foreach($data as $row) {
				$key = $guildRanking ? (isset($row['G_Name']) ? $row['G_Name'] : '') : (isset($row['Name']) ? $row['Name'] : '');
				if(check_value($key) && strcasecmp(trim($key), trim($name)) === 0) {
					$result[] = array('title'=>$definition['title'],'slug'=>$definition['slug'],'position'=>$position);
					break;
				}
				$position++;
			}
		}
		usort($result, function($a,$b) { return $a['position'] - $b['position']; });
		return $result;
	}
	private function _language() { return (string)($_SESSION['language_display']??'en'); }
	private function _text($key) {
        $copy=\WebEngine\Backend\Localization\Catalog::runtime()->group('rankings',$this->_language());
        $text=$copy[$key]??$key;
        return strpos($text,'{server}')===false?$text:str_replace('{server}',SiteBranding::name(),$text);
    }
	private function _isGuildRanking($def) {
		if(!$def) return false;
		if(isset($def['display_template']) && $def['display_template'] === 'guild_list') return true;
		$cols = json_decode($def['columns_definition'], true);
		if(is_array($cols)) foreach($cols as $col) if(isset($col['col']) && $col['col'] === 'G_Name') return true;
		return false;
	}
	private function _enrichCharacters($rows) {
		if(!is_array($rows) || empty($rows)) return array();
		$names = array();
		foreach($rows as $row) if(isset($row['Name']) && check_value($row['Name'])) $names[strtolower($row['Name'])] = $row['Name'];
		if(empty($names)) return $rows;
		$placeholders = implode(',', array_fill(0, count($names), '?'));
		$mapped=static function($key,$fallback){return \WebEngine\Backend\Game\Schema::id($key,$fallback);};
		$name='C.'.$mapped('_CLMN_CHR_NAME_','Name');$guildName='G.'.$mapped('_CLMN_GUILD_NAME_','G_Name');
		$sql = 'SELECT '.$name.' AS Name,C.'.$mapped('_CLMN_CHR_CLASS_','Class').' AS Class,GM.'.$mapped('_CLMN_GUILDMEMB_NAME_','G_Name').' AS G_Name,CONVERT(varchar(max),G.'.$mapped('_CLMN_GUILD_LOGO_','G_Mark').',2) AS G_Mark FROM '.$mapped('_TBL_CHR_','Character').' C LEFT JOIN '.$mapped('_TBL_GUILDMEMB_','GuildMember').' GM ON GM.'.$mapped('_CLMN_GUILDMEMB_CHAR_','Name').'='.$name.' LEFT JOIN '.$mapped('_TBL_GUILD_','Guild').' G ON '.$guildName.'=GM.'.$mapped('_CLMN_GUILDMEMB_NAME_','G_Name').' WHERE '.$name.' IN ('.$placeholders.')';
		$extra = $this->mu()->query_fetch($this->_noLockSql($sql), array_values($names));
		$map = array();
		if(is_array($extra)) foreach($extra as $item) $map[strtolower($item['Name'])] = $item;
		foreach($rows as &$row) {
			$key = isset($row['Name']) ? strtolower($row['Name']) : '';
			if(!isset($map[$key])) continue;
			$item = $map[$key];
			if(!isset($row['Class'])) $row['Class'] = $item['Class'];
			$row['_guild_name'] = isset($item['G_Name']) ? $item['G_Name'] : '';
			$row['_guild_mark'] = isset($item['G_Mark']) ? $item['G_Mark'] : '';
		}
		unset($row);
		return $rows;
	}
	private function _hero($title, $subtitle) {
		echo '<header class="nr-hero"><div><span>'.$this->_text('eyebrow').'</span><h1>'.htmlspecialchars($title).'</h1><p>'.htmlspecialchars($subtitle).'</p></div><i class="fa-solid fa-trophy"></i></header>';
	}
	private function _guildCopy() {

		return \WebEngine\Backend\Localization\Catalog::runtime()->group('guild-center',$this->_language());
	}
	private function _guildDirectoryData() {
		$mapped=static function($key,$fallback){return \WebEngine\Backend\Game\Schema::id($key,$fallback);};
		$name='g.'.$mapped('_CLMN_GUILD_NAME_','G_Name');$number='g.'.$mapped('_CLMN_GUILD_NUMBER_','Number');$master='g.'.$mapped('_CLMN_GUILD_MASTER_','G_Master');$score='g.'.$mapped('_CLMN_GUILD_SCORE_','G_Score');
		$sql = 'SELECT TOP 200 '.$number.' AS Number,'.$name.' AS G_Name,'.$master.' AS G_Master,'.$score.' AS G_Score,CONVERT(varchar(max),g.'.$mapped('_CLMN_GUILD_LOGO_','G_Mark').",2) AS G_Mark,COALESCE(s.Admission,'open') AS Admission,(SELECT COUNT(*) FROM ".$mapped('_TBL_GUILDMEMB_','GuildMember').' gm WHERE gm.'.$mapped('_CLMN_GUILDMEMB_NAME_','G_Name').'='.$name.') AS Members FROM '.$mapped('_TBL_GUILD_','Guild').' g LEFT JOIN ZendaWeb_GUILD_SETTINGS s ON s.GuildId='.$number.' AND s.GuildName='.$name.' AND s.MasterName='.$master.' ORDER BY '.$score.' DESC,'.$name.' ASC';
		$guilds = $this->mu()->query_fetch($this->_noLockSql($sql));
		if(!is_array($guilds)) return array();
		$online = loadCache('online_characters.cache');
		$onlineMap = array();
		if(is_array($online)) foreach($online as $name) $onlineMap[strtolower($name)] = true;
		$counts = array();
		// Only online members can contribute; do not load the whole guild roster.
		foreach(array_chunk(array_keys($onlineMap), 1000) as $names) {
			$members = $this->mu()->query_fetch($this->_noLockSql('SELECT '.$mapped('_CLMN_GUILDMEMB_CHAR_','Name').' AS Name,'.$mapped('_CLMN_GUILDMEMB_NAME_','G_Name').' AS G_Name FROM '.$mapped('_TBL_GUILDMEMB_','GuildMember').' WHERE LOWER('.$mapped('_CLMN_GUILDMEMB_CHAR_','Name').') IN ('.implode(',', array_fill(0, count($names), '?')).')'), $names);
			if(is_array($members)) foreach($members as $member) if(isset($onlineMap[strtolower($member['Name'])])) {
				$key = strtolower($member['G_Name']); $counts[$key] = isset($counts[$key]) ? $counts[$key]+1 : 1;
			}
		}
		foreach($guilds as &$guild) $guild['Online'] = isset($counts[strtolower($guild['G_Name'])]) ? $counts[strtolower($guild['G_Name'])] : 0;
		unset($guild);
		return $guilds;
	}
	public function create($data) {
		$sql = "INSERT INTO ZendaWeb_NEWRANKINGS (title,slug,query_type,query_select,query_from,query_join,query_where,query_orderby,results_limit,cache_ttl,display_template,columns_definition,is_active,sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
		$result = $this->me()->query($sql, array($data['title'],$data['slug'],$data['query_type'],$data['query_select'],$data['query_from'],$data['query_join'],$data['query_where'],$data['query_orderby'],$data['results_limit'],$data['cache_ttl'],$data['display_template'],$data['columns_definition'],$data['is_active'],$data['sort_order']));
		if($result !== false) $this->_forgetDefinitions();
		return $result;
	}
	public function update($id, $data) {
		$previous = $this->getById($id);
		$sql = "UPDATE ZendaWeb_NEWRANKINGS SET title=?,slug=?,query_type=?,query_select=?,query_from=?,query_join=?,query_where=?,query_orderby=?,results_limit=?,cache_ttl=?,display_template=?,columns_definition=?,is_active=?,sort_order=?,updated_at=GETDATE() WHERE id=?";
		$result = $this->me()->query($sql, array($data['title'],$data['slug'],$data['query_type'],$data['query_select'],$data['query_from'],$data['query_join'],$data['query_where'],$data['query_orderby'],$data['results_limit'],$data['cache_ttl'],$data['display_template'],$data['columns_definition'],$data['is_active'],$data['sort_order'],$id));
		if($result !== false) {
			$this->_forgetDefinitions();
			if($previous && $previous['slug'] !== $data['slug']) {
				$file = $this->_cacheFile($previous['slug']);
				if(is_file($file)) @unlink($file);
			}
		}
		return $result;
	}
	public function delete($id) {
		$def = $this->getById($id);
		$result = $this->me()->query("DELETE FROM ZendaWeb_NEWRANKINGS WHERE id=?", array($id));
		if($result !== false) {
			$this->_forgetDefinitions();
			if($def) { $f = $this->_cacheFile($def['slug']); if(is_file($f)) @unlink($f); }
		}
		return $result;
	}
	public function toggleActive($id) {
		$def = $this->getById($id); if(!$def) return false;
		$ns = $def['is_active'] == 1 ? 0 : 1;
		$result = $this->me()->query("UPDATE ZendaWeb_NEWRANKINGS SET is_active=? WHERE id=?", array($ns,$id));
		if($result !== false) $this->_forgetDefinitions();
		return $result;
	}
	/** Compatibility adapter: reads and config-dependent helper calls finish before markup. */
	public function renderRanking($slug) {
		$def = $this->getBySlug($slug);
		if(!$def) { $this->_rankingRenderer()->notice('warning', 'Ranking not found.'); return; }
		if($this->_isGuildRanking($def) && ($def['display_template']??'') !== 'guild_event' && !$this->_visibility()->guildsShown()) { $this->_rankingRenderer()->notice('warning','Ranking not found.'); return; }
		if($this->_isGuildRanking($def) && ($def['display_template']??'') !== 'guild_event') { $this->renderGuildCenter($def); return; }
		$data = $this->getOrFetch($slug);
		if(!$this->_isGuildRanking($def)) $data = $this->_enrichCharacters($data);
		$cols = json_decode($def['columns_definition'], true);
		if(!is_array($cols)) $cols = array();
		$isGuild = $this->_isGuildRanking($def);
		$ts = !empty($data) && file_exists($this->_cacheFile($slug)) ? filemtime($this->_cacheFile($slug)) : null;
		$cells = $this->_rankingCells($data, $cols, $isGuild);
		$this->_rankingRenderer()->ranking(array('definition'=>array('title'=>$def['title']), 'rows'=>$data,
			'columns'=>$cols, 'guild'=>$isGuild, 'updated_at'=>$ts, 'cells'=>$cells));
	}
	public function renderGuildCenter($def) {
		if(!$this->_visibility()->guildsShown()) { $this->_rankingRenderer()->notice('warning','Ranking not found.'); return; }
		$guilds = $this->_guildDirectoryData();
		// The score panel shares the exact NewRankings snapshot with the homepage.
		$rankingRows=$this->getOrFetch($def['slug']);
		$directoryByName=array();foreach($guilds as $guild)$directoryByName[strtolower($guild['G_Name'])]=$guild;
		$rankedGuilds=array();foreach(is_array($rankingRows)?$rankingRows:array() as $row){
			$key=strtolower($row['G_Name']??'');
			if(isset($directoryByName[$key]))$rankedGuilds[]=array_replace($directoryByName[$key],$row);
		}
		$copy = $this->_guildCopy();
		$cfg = loadConfig('guilds');
		$capacity = is_array($cfg) && !empty($cfg['max_members']) ? (int)$cfg['max_members'] : 40;
		$recruiting = array(); $full = 0;
		foreach($guilds as $guild) {
			if((int)$guild['Members'] >= $capacity) $full++;
			if($guild['Admission'] !== 'invite' && (int)$guild['Members'] < $capacity) $recruiting[] = $guild;
		}
		$active = $guilds;
		usort($active, function($a,$b) { return (int)$b['Online'] - (int)$a['Online']; });
		$this->_rankingRenderer()->guildCenter(array('guilds'=>$guilds, 'ranked'=>$rankedGuilds, 'guild_copy'=>$copy,
			'capacity'=>$capacity, 'recruiting'=>$recruiting, 'full'=>$full, 'active'=>$active));
	}
	public function renderMenu($currentSlug = '', $castleEnabled = false) {
		$definitions = $this->_rankingDefinitions($this->loadAll());
		$guildSlug = '';
		foreach($definitions as $item) if($item['guild'] && empty($item['standalone'])) { $guildSlug = $item['slug']; break; }
		$this->_rankingRenderer()->menu(array('definitions'=>$definitions, 'guild_slug'=>$guildSlug, 'current_slug'=>$currentSlug, 'castle_enabled'=>(bool)$castleEnabled,
			'fame_visible'=>$this->_visibility()->hallShown('halloffame'),'honor_visible'=>$this->_visibility()->hallShown('hallofhonor')));
	}
	private function _visibility() {
		if($this->_rankingVisibility===null) {
			$config=array();foreach(array('halloffame','hallofhonor','guilds') as $module){$value=function_exists('loadConfig')?loadConfig($module):array();$config[$module]=is_array($value)?$value:array();}
			$this->_rankingVisibility=new \WebEngine\Backend\Rankings\Visibility($config['halloffame'],$config['hallofhonor'],$config['guilds']);
		}
		return $this->_rankingVisibility;
	}
	public function hallEnabled($module) { return $this->_visibility()->hallEnabled($module); }
	public function rankingVisible($slug,$castleEnabled=false) {
		if($slug==='hall-of-fame')return $this->_visibility()->hallShown('halloffame');
		if($slug==='hall-of-honor')return $this->_visibility()->hallShown('hallofhonor');
		if($slug==='castlesiege')return (bool)$castleEnabled;
		$definition=$this->getBySlug($slug);return $definition && (!$this->_isGuildRanking($definition) || ($definition['display_template']??'') === 'guild_event' || $this->_visibility()->guildsShown());
	}
	private function _rankingRenderer() {
		$copy = array();
		foreach(array('eyebrow','subtitle','empty','updated','players','guilds','hall','rankings','explore','open') as $key) $copy[$key] = $this->_text($key);
		return new \WebEngine\Backend\Rankings\Renderer($copy, __BASE_URL__);
	}
	private function _rankingDefinitions($definitions) {
		$result = array();
		foreach($definitions as $definition) {
			$guild=$this->_isGuildRanking($definition);$standalone=($definition['display_template']??'') === 'guild_event';
			if($guild && !$standalone && !$this->_visibility()->guildsShown())continue;
			$result[] = array('title'=>$definition['title'], 'slug'=>$definition['slug'], 'guild'=>$guild, 'standalone'=>$standalone);
		}
		return $result;
	}
	/** These legacy helpers consult configuration; keep their conditional reads out of Renderer. */
	private function _rankingCells($rows, $columns, $guild) {
		$result = array();
		foreach($rows as $rowIndex=>$row) {
			$result[$rowIndex] = array();
			foreach($columns as $columnIndex=>$column) {
				$name = $column['col']; $value = isset($row[$name]) ? $row[$name] : '';
				if(($guild && $name === 'G_Mark') || (!$guild && $name === 'Class')) continue;
				$type = isset($column['type']) ? $column['type'] : 'text';
				$cell = array();
				switch($type) {
					case 'character_name':
						$class = isset($row['Class']) ? $row['Class'] : 0;
						$cell['avatar'] = getPlayerClassAvatar($class, true, true, 'nr-avatar');
						$cell['profile'] = playerProfile($value);
						break;
					case 'guild_name': $cell['profile'] = guildProfile($value); break;
					case 'map_name': if(check_value($value)) $cell['map'] = returnMapName($value); break;
					case 'avatar_class': $cell['avatar'] = getPlayerClassAvatar($value, true, true, ''); break;
				}
				$result[$rowIndex][$columnIndex] = $cell;
			}
		}
		return $result;
	}
	public function renderHallOfFame() {
		if(!$this->hallEnabled('halloffame')) { message('warning','Hall of Fame is disabled.'); return; }
		$rankings = $this->loadAll();
		$champions = array();
		foreach($rankings as $def) {
			if($this->_isGuildRanking($def)) continue;
			$rows = $this->_enrichCharacters($this->getOrFetch($def['slug']));
			if(!empty($rows) && isset($rows[0]['Name'])) $champions[] = array('ranking'=>$def, 'player'=>$rows[0]);
		}
        $copy = \WebEngine\Backend\Localization\Catalog::runtime()->group('hall-fame',$this->_language());
        $escape = static function($value):string { return htmlspecialchars((string)$value,ENT_QUOTES | ENT_SUBSTITUTE,'UTF-8'); };
        $profilesEnabled = (bool)config('player_profiles',true);
        $uniqueHeroes = array(); $uniqueGuilds = array();
        foreach($champions as $entry) {
            $uniqueHeroes[strtolower($entry['player']['Name'])] = true;
            if(!empty($entry['player']['_guild_name'])) $uniqueGuilds[strtolower($entry['player']['_guild_name'])] = true;
        }
        echo '<section class="nr-fame" aria-labelledby="nr-fame-title"><header class="nr-hero hof-hero"><div><span class="hof-eyebrow"><i class="fa-solid fa-crown" aria-hidden="true"></i> '.$escape($copy['eyebrow']).'</span><h1 id="nr-fame-title">'.$escape($this->_text('hall_title')).'</h1><p>'.$escape($copy['intro']).'</p><span class="hof-hero-note">'.$escape($this->_text('hall_subtitle')).'</span></div><div class="hof-hero-crest" aria-hidden="true"><i class="fa-solid fa-crown"></i><span>MU</span></div></header>';
        if(empty($champions)) { message('warning', $this->_text('empty')); echo '</section>'; return; }
        echo '<div class="hof-stats">';
        foreach(array(array(count($champions),$copy['categories'],'trophy'),array(count($uniqueHeroes),$copy['heroes'],'user-shield'),array(count($uniqueGuilds),$copy['guilds'],'shield-halved')) as $stat) {
            echo '<div><i class="fa-solid fa-'.$stat[2].'" aria-hidden="true"></i><strong>'.(int)$stat[0].'</strong><span>'.$escape($stat[1]).'</span></div>';
        }
        echo '</div>';
        $renderChampion = function(array $entry,int $index,bool $spotlight) use($copy,$escape,$profilesEnabled):void {
            $row=$entry['player'];$def=$entry['ranking'];$class=isset($row['Class'])?$row['Class']:0;
            $rankingUrl=__BASE_URL__.'rankings/'.$def['slug'].'/';
            $playerLabel=$escape($row['Name']);
            $playerMarkup=$profilesEnabled?'<a href="'.$escape(__BASE_URL__.'profile/player/req/'.urlencode($row['Name']).'/').'" target="_blank" rel="noopener">'.$playerLabel.'</a>':$playerLabel;
            echo '<article class="nr-champion hof-champion'.($spotlight?' hof-spotlight':'').($spotlight&&$index===0?' hof-featured':'').'" data-fame-ranking="'.$escape($def['slug']).'">';
            echo '<header class="hof-champion-category"><span><i class="fa-solid fa-trophy" aria-hidden="true"></i> '.$escape($def['title']).'</span><span class="hof-first" aria-label="'.$escape($copy['first'].' Â· '.$def['title']).'">#1</span></header>';
            echo '<div class="nr-champion-art hof-champion-art" aria-hidden="true">'.getPlayerClassAvatar($class,true,true,'nr-champion-avatar').'<span class="hof-crown" aria-hidden="true"><i class="fa-solid fa-crown"></i></span></div>';
            echo '<div class="nr-champion-body hof-champion-body"><span class="hof-champion-label">'.$escape($this->_text('champion')).'</span><h2>'.$playerMarkup.'</h2><p class="hof-class">'.$escape(getPlayerClass($class)).'</p>';
            if(!empty($row['_guild_name'])) echo '<a class="nr-champion-guild" href="'.$escape(__BASE_URL__.'profile/guild/req/'.urlencode($row['_guild_name']).'/').'">'.(!empty($row['_guild_mark'])?returnGuildLogo($row['_guild_mark'],28):'<i class="fa-solid fa-shield" aria-hidden="true"></i>').$escape($row['_guild_name']).'</a>';
            echo '<a class="nr-champion-link hof-ranking-link" href="'.$escape($rankingUrl).'">'.$escape($this->_text('open')).'<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div></article>';
        };
        echo '<section class="hof-spotlight-section" aria-labelledby="hof-spotlight-title"><header class="hof-section-heading"><h2 id="hof-spotlight-title">'.$escape($copy['spotlight']).'</h2><span><i class="fa-solid fa-crown" aria-hidden="true"></i> '.$escape($this->_text('champion')).'</span></header><div class="hof-podium hof-podium-'.min(3,count($champions)).'">';
        foreach(array_slice($champions,0,3) as $index=>$entry) $renderChampion($entry,$index,true);
        echo '</div></section>';
        if(count($champions)>3) {
            echo '<section class="hof-roster-section" aria-labelledby="hof-roster-title"><header class="hof-section-heading"><h2 id="hof-roster-title">'.$escape($copy['roster']).'</h2><span>'.(count($champions)-3).' '.$escape($this->_text('rankings')).'</span></header><div class="nr-hall-grid hof-roster">';
            foreach(array_slice($champions,3) as $index=>$entry) $renderChampion($entry,$index+3,false);
            echo '</div></section>';
        }
        echo '</section>';
	}
	public function renderHallOfHonor() {
		if(!$this->hallEnabled('hallofhonor')) { message('warning','Hall of Honor is disabled.'); return; }
		$copy=\WebEngine\Backend\Localization\Catalog::runtime()->group('hall-honor',$this->_language());$this->_hero('Hall of Honor',$copy['intro']);
		try {
			$service=backend()->services()->get('rankings.honor');
			$entries=$service->entries();
		} catch(Throwable $error){backend()->logger()->error(bin2hex(random_bytes(8)),$error);message('warning',$copy['unavailable']);return;}
		if(!$entries){message('info',$copy['empty']);return;}
		$size=$service->pageSize();$pages=max(1,(int)ceil(count($entries)/$size));
		$requested=filter_var($_GET['honor_page']??1,FILTER_VALIDATE_INT);
		$page=max(1,min($pages,$requested===false?1:$requested));
		$escape=function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
		echo '<div class="nr-honor-grid">';
		foreach(array_slice($entries,($page-1)*$size,$size) as $entry){
			$position=(int)$entry['position'];
			echo '<article class="nr-honor-card'.($position<=3?' nr-honor-leading':'').'"><header><span class="nr-honor-position"><i class="fa-solid fa-medal"></i>#'.$position.'</span><div><h2>'.$escape($copy['supporter']).' #'.$position.'</h2><span>'.$escape($copy['characters']).'</span></div></header><div class="nr-honor-characters">';
			if(!$entry['characters'])echo '<p>'.$escape($copy['none']).'</p>';
			foreach($entry['characters'] as $character){
				echo '<a class="nr-honor-character" href="'.__BASE_URL__.'profile/player/req/'.rawurlencode($character['name']).'/">'.getPlayerClassAvatar($character['class'],true,true,'nr-honor-avatar').'<span><strong>'.$escape($character['name']).'</strong><small>'.$escape(strip_tags(getPlayerClass($character['class']))).'</small></span><i class="fa-solid fa-arrow-up-right-from-square"></i></a>';
			}
			echo '</div></article>';
		}
		echo '</div>';
		if($pages>1){
			$base=__BASE_URL__.'rankings/hall-of-honor/';
			echo '<nav class="nr-honor-pagination" aria-label="Hall of Honor">';
			if($page>1)echo '<a href="'.$base.'?honor_page='.($page-1).'"><i class="fa-solid fa-chevron-left"></i>'.$escape($copy['previous']).'</a>';
			echo '<span>'.$escape($copy['page']).' '.$page.' / '.$pages.'</span>';
			if($page<$pages)echo '<a href="'.$base.'?honor_page='.($page+1).'">'.$escape($copy['next']).'<i class="fa-solid fa-chevron-right"></i></a>';
			echo '</nav>';
		}
	}
	public function renderDashboard($accountUser) {
		$rankings = $this->loadAll();
		echo '<div class="page-title"><span>Your Characters Rankings</span></div>';
		echo '<p class="text-muted">Account: <strong>'.htmlspecialchars($accountUser).'</strong></p>';
		if(empty($rankings)) { message('warning','No rankings available.'); return; }
		
		$Character = new Character();
		$characters = $Character->AccountCharacter($accountUser);
		if(!is_array($characters) || empty($characters)) {
			message('warning','No characters found on this account.');
			return;
		}
		
		$hasData = false;
		$rows = array();
		foreach($rankings as $ranking) {
			foreach($characters as $charName) {
				$p = $this->getUserRankPosition($charName, $ranking['slug']);
				if($p['found']) {
					$rows[] = array(
						'charName' => $charName,
						'rankingTitle' => $ranking['title'],
						'rankingSlug' => $ranking['slug'],
						'rank' => $p['rank']
					);
					$hasData = true;
				}
			}
		}
		
		if(!$hasData) {
			message('info','None of your characters are ranked yet. Keep playing to appear on the rankings!');
			return;
		}
		
		usort($rows, function($a, $b) { return $a['rank'] - $b['rank']; });
		
		echo '<table class="table table-striped table-hover">';
		echo '<thead><tr><th>Character</th><th>Ranking</th><th>Position</th></tr></thead><tbody>';
		foreach($rows as $r) {
			echo '<tr>';
			echo '<td>'.playerProfile($r['charName']).'</td>';
			echo '<td>'.htmlspecialchars($r['rankingTitle']).'</td>';
			echo '<td><span class="label label-success">#'.$r['rank'].'</span></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
	
	public function renderList() {
		$definitions = $this->_rankingDefinitions($this->loadAll());
		$this->_rankingRenderer()->listing(array('definitions'=>$definitions));
	}
}
