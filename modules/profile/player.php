<?php
require_once dirname(__DIR__, 2).'/includes/backend/src/PublicSite/Copy.php';
require_once dirname(__DIR__, 2).'/includes/classes/class.sitebranding.php';
/**
 * WebEngine CMS - Premium RPG-Style Character Profile
 * https://webenginecms.org/
 * 
 * @version 1.3.0
 * @author Lautaro Angelico & AI Collaborator
 * @copyright (c) 2013-2026, All Rights Reserved
 */

if(!defined('access') or !access) die();

echo '<div class="page-title"><span><i class="fa-solid fa-user-shield mu-profile-player-style-051" ></i> '.lang('profiles_txt_2',true).'</span></div>';

loadModuleConfigs('profiles');
if(mconfig('active')) {
	if(check_value($_GET['req'])) {
		try {
			$weProfiles = new weProfiles();
			$weProfiles->setType("player");
			$weProfiles->setRequest($_GET['req']);
			$cData = $weProfiles->data();
            if(!is_array($cData)) throw new Exception("Character not found.");
            
            // Extract avatar details
            $classCode = (int)$cData[2];
            $class = \WebEngine\Backend\Game\CharacterClasses::resolve($classCode,is_array($custom['character_class']??null)?$custom['character_class']:[]);
            $imageFileName = $class['image'];
            $avatarUrl = __PATH_TEMPLATE_IMG__ . config('character_avatars_dir', true) . '/' . $imageFileName;
            $className = $class['name'];
            
            // Status calculations
            $isOnline = $cData[13] ? true : false;
            $profileReads=backend()->services()->get('public.profiles');
            $maxStatLimit = $profileReads->maximumStats();
            $rankingPositions = backend()->services()->get('rankings.reader')->findPositions($cData[1], false);
            $profileLanguage = isset($_SESSION['language_display']) ? strtolower($_SESSION['language_display']) : 'en';
            $rankingText = \WebEngine\Backend\PublicSite\Copy::get('player-rankings', $profileLanguage);
            $profileDiscord=$profileReads->discord((string)$cData[1]);
            require __PATH_TEMPLATE_ROOT__.'inc/character-profile-armory.php';
		} catch(Exception $e) {
			message('error', htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
		}
	} else {
		message('error', lang('error_25',true));
	}
} else {
	message('error', lang('error_47',true));
}
