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

require_once __DIR__.'/actions.php';
require_once __DIR__.'/configuration.php';

function admincp_nonce() {
	if(!isset($GLOBALS['admincp_nonce'])) $GLOBALS['admincp_nonce']=base64_encode(random_bytes(24));
	return $GLOBALS['admincp_nonce'];
}

function admincp_allowed($module, $method='GET') {
	return \WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),(string)$module,(string)$method);
}

function admincp_base($module="") {
	if(!is_string($module))throw new InvalidArgumentException('Invalid administration link.');
	if($module==='')return __PATH_ADMINCP_HOME__;
	$parts=explode('&',$module,2);
	if(!preg_match('/\A[a-zA-Z0-9_-]+\z/D',$parts[0]))throw new InvalidArgumentException('Invalid administration page.');
	$params=[];if(isset($parts[1]))parse_str($parts[1],$params);
	unset($params['module']);
	// Canonical commerce administration now lives under Backend API. Preserve all
	// query fields (including tab, gallery and preview parameters) without redirects.
	if($parts[0]==='commerce_core'||($parts[0]==='modules_manager'&&($params['config']??null)==='commerce_core')){
		$parts[0]='backend_commerce';unset($params['config']);
	}
	if(!empty($GLOBALS['admin_module_workspace_rendering'])&&in_array($parts[0],['giftcodes','lottery'],true)){
		$params=['config'=>$parts[0]]+$params;
		$parts[0]='modules_manager';
	}
	return __PATH_ADMINCP_HOME__.'?'.http_build_query(['module'=>$parts[0]]+$params,'','&',PHP_QUERY_RFC3986);
}

function enabledisableCheckboxes($name,$checked,$e_txt,$d_txt) {
	// Exactly one option must always be checked. A stored value that is neither
	// 0 nor 1 used to leave the group unselected, so the form posted no value at
	// all and the typed validators rejected it ("Active must be text.").
	if(is_bool($checked)) $enabled = $checked;
	elseif(is_scalar($checked)) $enabled = in_array(strtolower(trim((string)$checked)), ['1','true','on','yes','enabled'], true);
	else $enabled = $checked !== null;
	$value = $enabled ? '1' : '0';
	echo '<div class="radio">';
	// Falls back to the current state when nothing in the group is submitted,
	// so re-saving a page never silently flips the setting.
	echo '<input type="hidden" name="'.$name.'" value="'.$value.'">';
	echo '<label class="radio"><input type="radio" name="'.$name.'" value="1"'.($value==='1'?' checked':'').'>'.$e_txt.'</label>';
	echo '<label class="radio"><input type="radio" name="'.$name.'" value="0"'.($value==='0'?' checked':'').'>'.$d_txt.'</label>';
	echo '</div>';
}

function tableExists($table_name, $db) {
	$tableExists = $db->query_fetch_single("SELECT * FROM sysobjects WHERE xtype = 'U' AND name = ?", array($table_name));
	if(!$tableExists) return false;
	return true;
}

function checkVersion() {
	$url = 'http://version.webenginecms.org/1.0/index.php';
	
	$fields = array(
		'version' => urlencode(__WEBENGINE_VERSION__),
		'baseurl' => urlencode(__BASE_URL__),
	);
	
	foreach($fields as $key => $value) {
		$fieldsArray[] = $key . '=' . $value;
	}
	
	$ch = curl_init();
	
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_POST, count($fields));
	curl_setopt($ch, CURLOPT_POSTFIELDS, implode("&", $fieldsArray));
	curl_setopt($ch, CURLOPT_TIMEOUT, 10);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($ch, CURLOPT_USERAGENT, 'WebEngine');
	curl_setopt($ch, CURLOPT_HEADER, false);

	$result = curl_exec($ch);
	curl_close($ch);
	
	if(!$result) return;
	$resultArray = json_decode($result, true);
	if($resultArray['update']) return true;
	return;
}

function getDownloadsList() {
	$db = Connection::Database('ZendaWeb');
	$result = $db->query_fetch("SELECT * FROM ".ZendaWeb_DOWNLOADS." ORDER BY download_type ASC, download_id ASC");
	if(!is_array($result)) return;
	return $result;
}

function addDownload($title, $description='', $link, $size=0, $type=1) {
	$db = Connection::Database('ZendaWeb');
	if(!check_value($title)) return;
	if(!check_value($link)) return;
	if(!check_value($size)) return;
	if(!check_value($type)) return;
	if(strlen($title) > 100) return;
	if(strlen($description) > 100) return;
	
	$result = $db->query("INSERT INTO ".ZendaWeb_DOWNLOADS." (download_title, download_description, download_link, download_size, download_type) VALUES (?, ?, ?, ?, ?)", array($title, $description, $link, $size, $type));
	if(!$result) return;
	
	@updateDownloadsCache();
	return true;
}

function editDownload($id, $title, $description='', $link, $size=0, $type=1) {
	$db = Connection::Database('ZendaWeb');
	if(!check_value($id)) return;
	if(!check_value($title)) return;
	if(!check_value($link)) return;
	if(!check_value($size)) return;
	if(!check_value($type)) return;
	if(strlen($title) > 100) return;
	if(strlen($description) > 100) return;
	
	$result = $db->query("UPDATE ".ZendaWeb_DOWNLOADS." SET download_title = ?, download_description = ?, download_link = ?, download_size = ?, download_type = ? WHERE download_id = ?", array($title, $description, $link, $size, $type, $id));
	if(!$result) return;
	
	@updateDownloadsCache();
	return true;
}

function deleteDownload($id) {
	$db = Connection::Database('ZendaWeb');
	if(!check_value($id)) return;
	$result = $db->query("DELETE FROM ".ZendaWeb_DOWNLOADS." WHERE download_id = ?", array($id));
	if(!$result) return;
	
	@updateDownloadsCache();
	return true;
}

function updateDownloadsCache() {
	$db = Connection::Database('ZendaWeb');
	$downloadsData = $db->query_fetch("SELECT * FROM ".ZendaWeb_DOWNLOADS." ORDER BY download_type ASC, download_id ASC");
	$cacheData = encodeCache($downloadsData);
	updateCacheFile('downloads.cache', $cacheData);
	return true;
}

function weekDaySelectOptions($selected='Monday') {
	$days = array('Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday');
	$result = '';
	foreach($days as $row) {
		if($selected == $row) {
			$result .= '<option value="'.$row.'" selected>'.$row.'</option>';
		} else {
			$result .= '<option value="'.$row.'">'.$row.'</option>';
		}
	}
	return $result;
}
