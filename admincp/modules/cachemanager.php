<?php
require_once dirname(__DIR__).'/inc/actions.php';
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.5
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2023 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

echo '<h1 class="page-header">Cache Manager</h1>';

try {
	
	$cacheManager = new CacheManager();
	
	if(isset($_POST['action'])) {
		try {
			admincp_require_post();
			switch($_POST['action']) {
				case 'deleteallcache':
					$deleted = $cacheManager->deleteAllCache();
					message('success', number_format($deleted).' generated cache files deleted. Caches will renew on access or through their scheduled tasks.');
					break;
				case 'clear':
					if(!is_string($_POST['file']??null)) throw new Exception('Select a valid cache file.');
					$cacheManager->setFile($_POST['file']);
					$cacheManager->clearCacheData();
					redirect(3, admincp_base('cachemanager'));
					break;
				case 'deleteguildcache':
					$cacheManager->deleteGuildCache();
					redirect(3, admincp_base('cachemanager'));
					break;
				case 'deleteplayercache':
					$cacheManager->deletePlayerCache();
					redirect(3, admincp_base('cachemanager'));
					break;
				default:
					throw new Exception('The requested action is not valid.');
			}
		} catch(Exception $ex) {
			message('error', $ex->getMessage());
		}
	}
	$cacheFileList = $cacheManager->getCacheFileListAndData();
	if(!is_array($cacheFileList)) $cacheFileList = array();
	echo '<div class="card"><div class="card-body"><h3>Full Cache Renewal</h3><p>Delete all generated site, player and guild profile caches in one click. Caches rebuild on access or through scheduled tasks. Login sessions, protected content caches and automatic-task state are preserved.</p>';
	echo admincp_action_form('cachemanager',['action'=>'deleteallcache'],'Delete All Caches / Renew on Access','btn btn-danger');
	echo '</div></div>';
	echo '<div class="card">
	<div class="card-body">';
	echo '<table class="table table-hover">';
		echo '<thead>';
			echo '<tr>';
				echo '<th>Cache File</th>';
				echo '<th>Size</th>';
				echo '<th>Last Modification</th>';
				echo '<th>Writable</th>';
				echo '<th>Actions</th>';
			echo '</tr>';
		echo '</thead>';
		echo '<tbody>';
		foreach($cacheFileList as $row) {
			echo '<tr>';
				echo '<td>'.admincp_e($row['file']).'</td>';
				echo '<td>'.readableFileSize($row['size'], 2).'</td>';
				echo '<td>'.admincp_e($row['edit']).'</td>';
				echo '<td>'.($row['write'] == 1 ? '<span class="label label-success">Yes</span>' : '<span class="label label-danger">Not Writable</span>').'</td>';
				echo '<td>'.admincp_action_form('cachemanager',['action'=>'clear','file'=>$row['file']],'Clear Data','btn btn-xs btn-danger').'</td>';
			echo '</tr>';
		}
		echo '</tbody>';
	echo '</table>';
	echo '</div></div>';
	
	echo '<div class="row">';
		
		// GUILD PROFILES CACHE
		echo '<div class="col-xs-12 col-md-6 col-lg-6">';
			$guildProfilesCache = $cacheManager->getCacheFileListAndData('guild');
			$guildCacheTotalSize = 0;
			if(is_array($guildProfilesCache)) {
				$guildProfilesCacheCount = count($guildProfilesCache);
				foreach($guildProfilesCache as $guildCache) {
					$guildCacheTotalSize += $guildCache['size'];
				}
			} else {
				$guildProfilesCacheCount = 0;
			}
			echo '<h3>Guild Profiles Cache:</h3>';
			echo '<div class="card">
	<div class="card-body">';
			echo '<table class="table table-hover">';
				echo '<tbody>';
					echo '<tr>';
						echo '<th>Cache Files:</th>';
						echo '<td>'.number_format($guildProfilesCacheCount).'</td>';
					echo '</tr>';
					echo '<tr>';
						echo '<th>Total Files Size:</th>';
						echo '<td>'.readableFileSize($guildCacheTotalSize, 2).'</td>';
					echo '</tr>';
					if($guildProfilesCacheCount > 0) {
						echo '<tr>';
							echo '<th></th>';
						echo '<td>'.admincp_action_form('cachemanager',['action'=>'deleteguildcache'],'Delete Guild Profiles Cache','btn btn-xs btn-danger').'</td>';
						echo '</tr>';
					}
				echo '</tbody>';
			echo '</table>';
			echo '</div></div>';
		echo '</div>';
		
		// PLAYER PROFILES CACHE
		echo '<div class="col-xs-12 col-md-6 col-lg-6">';
			$playerProfilesCache = $cacheManager->getCacheFileListAndData('player');
			$playerCacheTotalSize = 0;
			if(is_array($playerProfilesCache)) {
				$playerProfilesCacheCount = count($playerProfilesCache);
				foreach($playerProfilesCache as $playerCache) {
					$playerCacheTotalSize += $playerCache['size'];
				}
			} else {
				$playerProfilesCacheCount = 0;
			}
			echo '<h3>Player Profiles Cache:</h3>';
			echo '<div class="card">
	<div class="card-body">';
			echo '<table class="table table-hover">';
				echo '<tbody>';
					echo '<tr>';
						echo '<th>Cache Files:</th>';
						echo '<td>'.number_format($playerProfilesCacheCount).'</td>';
					echo '</tr>';
					echo '<tr>';
						echo '<th>Total Files Size:</th>';
						echo '<td>'.readableFileSize($playerCacheTotalSize, 2).'</td>';
					echo '</tr>';
					if($playerProfilesCacheCount > 0) {
						echo '<tr>';
							echo '<th></th>';
						echo '<td>'.admincp_action_form('cachemanager',['action'=>'deleteplayercache'],'Delete Player Profiles Cache','btn btn-xs btn-danger').'</td>';
						echo '</tr>';
					}
				echo '</tbody>';
			echo '</table>';
			echo '</div></div>';
		echo '</div>';
		
	echo '</div>';
	
} catch(Exception $ex) {
	message('error', $ex->getMessage());
}
