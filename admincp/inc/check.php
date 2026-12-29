<?php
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

// Short-circuit if paths were already validated in-process or during the current session
static $admincpPathsVerified = false;
$now = time();
if ($admincpPathsVerified || (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['admincp_paths_checked_at']) && ($now - (int)$_SESSION['admincp_paths_checked_at']) < 300)) {
    return true;
}

$configError = array();

$writablePaths = loadJsonFile(WEBENGINE_WRITABLE_PATHS);
if(!is_array($writablePaths)) throw new Exception('Could not load WebEngine CMS writable paths list.');

// File permission check
foreach($writablePaths as $thisPath) {
	if(file_exists(__PATH_INCLUDES__ . $thisPath)) {
		if(!is_writable(__PATH_INCLUDES__ . $thisPath)) {
			$configError[] = "<span class=\"mu-check-muted\">[Permission Error]</span> " . $thisPath . " <span class=\"mu-check-error\">(file must be writable)</span>";
		}
	} else {
        // Source packages and cache invalidation legitimately omit generated
        // state. Validate its destination, not the existence of a snapshot/log.
        // Keep this explicit: missing required config must still block startup.
        $generatedFiles = array('cache/blocked_ip.cache', 'cache/castle_siege.cache', 'cache/character_country.cache',
            'cache/downloads.cache', 'cache/news.cache', 'cache/online_characters.cache', 'cache/plugins.cache',
            'cache/server_info.cache', 'logs/database_errors.log', 'logs/php_errors.log');
        $generatedDirectories = array('cache/news/', 'cache/news/translations/', 'cache/profiles/guilds/', 'cache/profiles/players/');
        if(in_array($thisPath, $generatedFiles, true) || in_array($thisPath, $generatedDirectories, true)) {
            // Readers/writers own creation. Do not fabricate empty caches or
            // create runtime directories while merely opening administration.
            $parent = dirname(rtrim(__PATH_INCLUDES__ . $thisPath, '/\\'));
            $runtimeRoot = __PATH_INCLUDES__ . (strpos($thisPath, 'cache/') === 0 ? 'cache' : 'logs');
            while(!file_exists($parent) && strlen($parent) > strlen(rtrim($runtimeRoot, '/\\'))) $parent = dirname($parent);
            if(is_dir($runtimeRoot) && is_dir($parent) && is_writable($parent)) continue;
        }
		$configError[] = "<span class=\"mu-check-muted\">[Not Found]</span> " . $thisPath. " <span class=\"mu-check-missing\">(re-upload file)</span>";
	}
}

// Check cURL
if(!function_exists('curl_version')) $configError[] = "<span class=\"mu-check-muted\">[PHP]</span> <span class=\"mu-check-success\">curl not loaded (WebEngine required cURL)</span>";

if(count($configError) >= 1) {
	if (session_status() === PHP_SESSION_ACTIVE) {
		unset($_SESSION['admincp_paths_checked_at']);
	}
	throw new Exception("<strong>The following errors ocurred:</strong><br /><br />" . implode("<br />", $configError));
}

$admincpPathsVerified = true;
if (session_status() === PHP_SESSION_ACTIVE) {
	$_SESSION['admincp_paths_checked_at'] = $now;
}
return true;