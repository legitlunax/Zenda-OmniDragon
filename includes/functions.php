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

require_once __DIR__ . '/backend/bootstrap.php';

function check_value($value) {
	# PHP 8 raises a TypeError for count() on a value that is not Countable, while
	# PHP 7.4 only warned and reported one item. Reproduce the legacy result
	# explicitly so the accepted inputs keep their PHP 7.4 meaning.
	if(is_array($value)) {
		$hasItems = count($value) > 0;
	} elseif($value instanceof Countable) {
		$hasItems = count($value) > 0;
	} elseif(is_object($value)) {
		$hasItems = true;
	} else {
		$hasItems = $value !== null;
	}
	if(($hasItems and !empty($value)) || $value=='0') {
		return true;
	}
}

/** Shared URL helpers preserve existing clean and query route families. */
function _webengineUrlHelper() {
	static $cache = array();
	$base = __BASE_URL__;
	return $cache[$base] ?? ($cache[$base] = new \WebEngine\Backend\Http\Url($base));
}
function websiteUrl($path = '', array $query = []) { return _webengineUrlHelper()->path((string)$path, $query); }
function moduleUrl($page, $subpage = '', array $query = [], $legacy = false) { return _webengineUrlHelper()->module((string)$page, (string)$subpage, $query, (bool)$legacy); }
function adminUrl($module = '', array $query = []) { return _webengineUrlHelper()->admin((string)$module, $query); }
function apiUrl($path = '', array $query = []) { return _webengineUrlHelper()->api((string)$path, $query); }
function assetUrl($path) { return websiteUrl($path); }

function redirect($type = 1, $location = null, $delay = 0) {
	if(!check_value($location)) {
		$to = __BASE_URL__;
	} else {
		$to = (int)$type === 3
			? \WebEngine\Backend\Http\Url::external((string)$location)
			: websiteUrl((string)$location);
		
		if($location == 'login') {
			$_SESSION['login_last_location'] = $_REQUEST['page'].'/';
			if(check_value($_REQUEST['subpage'])) {
				$_SESSION['login_last_location'] .= $_REQUEST['subpage'].'/';
			}
		}
	}

	switch($type) {
		default:
			header('Location: '.$to.'');
			die();
		break;
		case 1:
			header('Location: '.$to.'');
			die();
		break;
		case 2:
			echo '<meta http-equiv="REFRESH" content="'.$delay.';url='.$to.'">';
		break;
		case 3:
			header('Location: '.$to.'');
			die();
		break;
	}
}

function isLoggedIn() {
	return backend()->identity()->user()!==null;
}

function logOutUser() {
	$login = new login();
	$login->logout();
}

function message($type='info', $message="", $title="") {
	switch($type) {
		case 'error':
			$class = ' alert-danger';
		break;
		case 'success':
			$class = ' alert-success';
		break;
		case 'warning':
			$class = ' alert-warning';
		break;
		default:
			$class = ' alert-info';
		break;
	}
	
	if(check_value($title)) {
		echo '<div class="alert'.$class.'" role="alert"><strong>'.$title.'</strong><br />'.$message.'</div>';
	} else {
		echo '<div class="alert'.$class.'" role="alert">'.$message.'</div>';
	}
}

function lang($phrase, $return=true) {
	global $lang;
	$result = $lang[$phrase] ?? null;
	if(!$result) $result = 'ERROR';
	
	if(config('language_debug',true)) {
		if($return) {
			return '<span title="'.$phrase.'" alt="'.$phrase.'">'.$result.'</span>';
		} else {
			echo '<span title="'.$phrase.'" alt="'.$phrase.'">'.$result.'</span>';
		}
	} else {
		if($return) {
			return $result;
		} else {
			echo $result;
		}
	}
}

function langf($phrase, $args=array(), $print=false) {
	global $lang;
	$result = isset($lang[$phrase]) ? @vsprintf($lang[$phrase], $args) : false;
	if(!$result) $result = 'ERROR';
	
	if(config('language_debug',true)) {
		if($print) {
			echo '<span title="'.$phrase.'" alt="'.$phrase.'">'.$result.'</span>';
		} else {
			return '<span title="'.$phrase.'" alt="'.$phrase.'">'.$result.'</span>';
		}
	} else {
		if($print) {
			echo $result;
		} else {
			return $result;
		}
	}
}

# to be removed
function Encode($txt) {
	return $txt;
}

# to be removed
function Decode($txt) {
	return $txt;
}


function canAccessAdminCP($username) {
	if(!is_string($username)||$username==='') return false;
	return \WebEngine\Backend\Security\AdminPolicy::level((array)config('admins',true),$username)>0;
}

# to be removed
function Encode_id($id) {
	return $id;
}

# to be removed
function Decode_id($id) {
	return $id;
}

function BuildCacheData($data_array) {
	$result = null;
	if(is_array($data_array)) {
		foreach($data_array as $row) {
			$count = count($row);
			$i = 1;
			foreach($row as $data) {
				$result .= $data;
				if($i < $count) {
					$result .= '¦';
				}
				$i++;
			}
			$result .= "\n";
		}
		return $result;
	} else {
		return null;
	}
}

function UpdateCache($file_name, $data) {
	return updateCacheFile($file_name, time()."\n".(string)$data);
}

function LoadCacheData($file_name) {
	refreshAutomaticCache($file_name);
	$file = __PATH_CACHE__.$file_name;
	if(!file_exists($file)) return;
	if(!is_readable($file)) return;
	
	$cache_file = file_get_contents($file);
	$file_lanes = explode("\n",$cache_file);
	$nlines = count($file_lanes);
	for($i=0; $i<$nlines; $i++) {
		if(check_value($file_lanes[$i])) {
			$line_data[$i] = explode("¦",$file_lanes[$i]);
		}
	}
	return $line_data;
}

function sec_to_hms($input_seconds=0) {
	$result = sec_to_dhms($input_seconds);
	if(!is_array($result)) return array(0,0,0);
	return array((($result[0]*24)+$result[1]), $result[2], $result[3]);
}

function sec_to_dhms($input_seconds=0) {
	if($input_seconds < 1) return array(0,0,0,0);
	$days_module = $input_seconds % 86400;
	$days = ($input_seconds-$days_module)/86400;
	$hours_module = $days_module % 3600;
	$hours = ($days_module-$hours_module)/3600;
	$minutes_module = $hours_module % 60;
	$minutes = ($hours_module-$minutes_module)/60;
	$seconds = $minutes_module;
	return array($days,$hours,$minutes,$seconds);
}

function cs_CalculateTimeLeft() {
	$data = loadCache('castle_siege.cache');
	$start = is_array($data) ? ($data['warfare_stage']['start_timestamp'] ?? 0) : 0;
	return is_numeric($start) ? max(0, (int)$start - time()) : 0;
}

function updateCronLastRun($file) {
	try {
		$database = Connection::Database('ZendaWeb') ?? Connection::Database('Me_MuOnline');
	} catch (Throwable $e) {
		$database = Connection::Database('Me_MuOnline');
	}
	// Existing installations may store filenames as SQL Server TEXT, which cannot use '=' directly.
	$update = $database->query("UPDATE ".ZendaWeb_CRON." SET cron_last_run = ? WHERE CAST(cron_file_run AS VARCHAR(260)) = ?", array(time(), $file));
	if(!$update) return;
	return true;
}

function returnGuildLogo($binaryData="", $size=40) {
	$imgSize = Validator::UnsignedNumber($size) ? $size : 40;
	return '<img src="'.__PATH_API__.'guildmark.php?data='.$binaryData.'&size='.urlencode($size).'" width="'.$imgSize.'" height="'.$imgSize.'" alt="">';
}

function getGensRank($contributionPoints) {
	global $custom;
	foreach($custom['gens_ranks'] as $points => $title) {
		if($contributionPoints >= $points) return $title;
	}
	return $title;
}

function getGensLeadershipRank($rankPosition) {
	global $custom;
	foreach($custom['gens_ranks_leadership'] as $title => $range) {
		if($rankPosition >= $range[0] && $rankPosition <= $range[1]) return $title;
	}
	return;
}

function webengineConfigs() {
	return backend()->config()->legacy();
}

function config($config_name, $return = false) {
	$value = backend()->config()->legacyValue((string)$config_name);
	if($return) {
		return $value;
	} else {
		echo $value ?? '';
	}
}

function convertXML($object) {
	return json_decode(json_encode($object), true);
}

function loadModuleConfigs($module) {
	global $mconfig;
	$mconfig = backend()->config()->xml($module) ?? array();
}

function moduleConfigExists($module) {
	if(!is_string($module) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/D', $module) || strpos($module, '..') !== false) return false;
	if(file_exists(__PATH_MODULE_CONFIGS__.$module.'.xml')) {
		return true;
	}
}

function globalConfigExists($config_file) {
	if(!is_string($config_file) || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*$/D', $config_file) || strpos($config_file, '..') !== false) return false;
	if(file_exists(__PATH_CONFIGS__.$config_file.'.xml')) {
		return true;
	}
}

function mconfig($configuration) {
	global $mconfig;
	if(@array_key_exists($configuration, $mconfig)) {
		return $mconfig[$configuration];
	} else {
		return null;
	}
}

function gconfig($config_file,$return=true) {
	global $gconfig;
	$data = backend()->config()->xml($config_file, false);
	if($return) return $data;
	$gconfig = $data ?? array();
}

function loadConfigurations($file) {
	if(!check_value($file)) return;
	return backend()->config()->xml($file);
}

function loadConfig($name="webengine") {
	if(!check_value($name)) return;
	\WebEngine\Backend\Support\SafePath::name($name);
	if(!is_file(__PATH_CONFIGS__ . $name . '.json')) return;
	return $name === 'webengine' ? webengineConfigs() : backend()->config()->json($name);
}

/**
 * The class content of the deployment (code => entry).
 *
 * The class vocabulary owns the display name of a class code; this helper only
 * hands it the content the deployment published, so a reviewed name always wins.
 */
function playerClassContent() {
	global $custom;
	return is_array($custom['character_class'] ?? null) ? $custom['character_class'] : [];
}

function getPlayerClassAvatar($code=0, $htmlImageTag=true, $tooltip=true, $cssClass=null) {
	global $custom;
	$class = \WebEngine\Backend\Game\CharacterClasses::resolve((int)$code, playerClassContent());
	$imageFileName = $class['image'];
	$imageFullPath = __PATH_TEMPLATE_IMG__ . config('character_avatars_dir', true) . '/' . $imageFileName;
	$className = $class['name'];
	if(!$htmlImageTag) return $imageFullPath;
	$result = '<img';
	if(check_value($cssClass)) $result .= ' class="'.$cssClass.'"';
	if($tooltip) $result .= ' data-bs-toggle="tooltip" data-bs-placement="top" data-bs-html="true" data-bs-title="'.$className.'"';
	$result .= ' src="'.$imageFullPath.'" alt="" />';
	return $result;
}

function playerProfile($playerName) {
	if(!config('player_profiles',true)) return $playerName;
	return '<a href="'.__BASE_URL__.'profile/player/req/'.urlencode($playerName).'/" target="_blank">'.$playerName.'</a>';
}

function guildProfile($guildName) {
	if(!config('guild_profiles',true)) return $guildName;
	return '<a href="'.__BASE_URL__.'profile/guild/req/'.urlencode($guildName).'/" target="_blank">'.$guildName.'</a>';
}

function encodeCache($data, $pretty=false) {
	if($pretty) return json_encode($data, JSON_PRETTY_PRINT);
	return json_encode($data);
}

function decodeCache($data) {
	return json_decode($data, true);
}

function updateCacheFile($fileName, $data) {
	try { \WebEngine\Backend\Support\SafePath::name($fileName); } catch(\Throwable $error) { return false; }
	$file = __PATH_CACHE__ . $fileName;
	if(is_link($file)||!is_dir(__PATH_CACHE__)||!is_writable(__PATH_CACHE__))return false;
	$temporary=tempnam(__PATH_CACHE__,'.cache-');
	if($temporary===false)return false;
	try {
		$contents=(string)$data;
		return file_put_contents($temporary,$contents,LOCK_EX)===strlen($contents)&&rename($temporary,$file);
	} finally { if(is_file($temporary))unlink($temporary); }
}

function refreshAutomaticCache($fileName) {
	if(!is_string($fileName)||!defined('access')||!in_array(access,['index','admincp'],true)||!\WebEngine\Backend\Tasks\Scheduler::handlesCache($fileName))return;
	try { backend()->services()->get('tasks')->refreshCache($fileName); } catch(\Throwable $ignored) { }
}

function loadCache($fileName) {
	static $memoryCache = [];
	refreshAutomaticCache($fileName);
	$file = __PATH_CACHE__ . $fileName;
	if (isset($memoryCache[$file])) {
		clearstatcache(true, $file);
		$stat = @stat($file);
		if (is_array($stat) && $stat['mtime'] === $memoryCache[$file]['mtime'] && $stat['size'] === $memoryCache[$file]['size']) {
			return $memoryCache[$file]['data'];
		}
	}
	if(!file_exists($file)) return;
	if(!is_readable($file)) return;
	
	$cacheDataRaw = file_get_contents($file);
	if(!check_value($cacheDataRaw)) return;
	
	$cacheData = decodeCache($cacheDataRaw);
	unset($cacheDataRaw);
	if(!is_array($cacheData)) return;

	$stat = @stat($file);
	$memoryCache[$file] = [
		'mtime' => is_array($stat) ? $stat['mtime'] : false,
		'size' => is_array($stat) ? $stat['size'] : false,
		'data' => $cacheData
	];
	
	return $cacheData;
}

function checkBlockedIp() {
	if(in_array(access, array('cron'))) return;
	if(!check_value($_SERVER['REMOTE_ADDR'])) return true;
	if(!Validator::Ip($_SERVER['REMOTE_ADDR'])) return true;
	$blockedIpCache = loadCache('blocked_ip.cache');
	if(!is_array($blockedIpCache)) return;
	if(in_array($_SERVER['REMOTE_ADDR'], $blockedIpCache)) return true;
}

function getCronList() {
	$db = Connection::Database('ZendaWeb');
	$result = $db->query_fetch("SELECT * FROM ".ZendaWeb_CRON." ORDER BY cron_id ASC");
	if(!is_array($result)) return;
	return $result;
}

function loadJsonFile($filePath) {
	if(!file_exists($filePath)) return;
	if(!is_readable($filePath)) return;
	$jsonData = file_get_contents($filePath);
	if($jsonData == false) return;
	$result = json_decode($jsonData, true);
	if(!is_array($result)) return;	
	return $result;
}

function getCountryCodeFromIp($ip) {
	if(!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return;
	$api = 'http://ip-api.com/json/'.$ip.'?fields=status,countryCode';
    $handle = curl_init();
    curl_setopt($handle, CURLOPT_URL, $api);
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($handle, CURLOPT_CONNECTTIMEOUT_MS, 400);
    curl_setopt($handle, CURLOPT_TIMEOUT_MS, 1000);
    curl_setopt($handle, CURLOPT_NOSIGNAL, true);
    curl_setopt($handle, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
    curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);
    $json = curl_exec($handle);
    curl_close($handle);
    if(!check_value($json)) return;
    $result = json_decode($json, true);
	if(!is_array($result)) return;
	if(($result['status']??null)!=='success') return;
	if(!is_string($result['countryCode']??null)||!preg_match('/\A[A-Z]{2}\z/D',$result['countryCode'])) return;
	return $result['countryCode'];
}

function getCountryFlag($countryCode='default') {
	if(!check_value($countryCode)) $countryCode = 'default';
	return __PATH_COUNTRY_FLAGS__ . strtolower($countryCode) . '.gif';
}

function returnMapName($id=0) {
	global $custom;
	if(!is_array($custom['map_list'])) return 'Lorencia Bar';
	if(!array_key_exists($id, $custom['map_list'])) {
		if(config('error_reporting',true)) return 'Map Number ('.$id.')';
		return 'Lorencia Bar';
	}
	return $custom['map_list'][$id];
}

function returnPkLevel($id) {
	global $custom;
	if(!is_array($custom['pk_level'])) return;
	if(!array_key_exists($id, $custom['pk_level'])) return;
	return $custom['pk_level'][$id];
}

function getDirectoryListFromPath($path) {
	if(!file_exists($path)) return;
	$files = scandir($path);
	foreach($files as $row) {
		if(in_array($row, array('.','..'))) continue;
		if(!is_dir($path.$row)) continue;
		$result[] = $row;
	}
	if(!is_array($result)) return;
	return $result;
}

function getInstalledLanguagesList() {
	$languageDir = getDirectoryListFromPath(__PATH_LANGUAGES__);
	if(!is_array($languageDir)) return;
	foreach($languageDir as $language) {
		if(!file_exists(__PATH_LANGUAGES__.$language.'/language.php')) continue;
		$result[] = $language;
	}
	if(!is_array($result)) return;
	return $result;
}

// https://www.php.net/manual/en/function.filesize.php#106569
function readableFileSize($bytes, $decimals = 2) {
	$sz = 'BKMGTP';
	$factor = floor((strlen($bytes) - 1) / 3);
	return sprintf("%.{$decimals}f", $bytes / pow(1024, $factor)) . @$sz[$factor];
}

function getPlayerClass($class=0) {
	$name = \WebEngine\Backend\Game\CharacterClasses::name((int)$class, playerClassContent());
	return $name !== '' ? $name : 'Unknown';
}

function custom($index) {
	global $custom;
	if(!is_array($custom)) return;
	if(!array_key_exists($index, $custom)) return;
	return $custom[$index];
}

/* ============================================================
   ENTERPRISE SECURITY — CSRF Protection
   ============================================================ */

/**
 * Genera o recupera el token CSRF de la sesión actual.
 */
function csrf_token() {
	if(!is_string($_SESSION['csrf_token']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',$_SESSION['csrf_token'])) {
		$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
	}
	return $_SESSION['csrf_token'];
}

/**
 * Devuelve el campo hidden HTML con el token CSRF.
 */
function csrf_field() {
	return '<input type="hidden" name="csrf_token" value="'.csrf_token().'">';
}

/**
 * Valida el token CSRF recibido por POST contra el de la sesión.
 * Devuelve true si es válido, false en caso contrario.
 */
function csrf_validate() {
	if(!isset($_POST['csrf_token'], $_SESSION['csrf_token'])) return false;
	if(!is_string($_POST['csrf_token']) || !is_string($_SESSION['csrf_token'])) return false;
	if(!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) return false;
	return true;
}

/* ============================================================
   CENTRAL MODULE RENDER API
   Helpers reutilizables para que los módulos no dupliquen lógica.
   ============================================================ */



/**
 * Devuelve la clase CSS de la fila según la posición (Top 3 destacado).
 */
function renderRankingsRowClass($position) {
	$class = 'ranking-custom-row';
	if($position == 1) $class .= ' mu-row-top1';
	else if($position == 2) $class .= ' mu-row-top2';
	else if($position == 3) $class .= ' mu-row-top3';
	return $class;
}
