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

function templateDisplayCSBanner() {
	$siegeSettings = loadConfig('castlesiege');
	if(!is_array($siegeSettings) || !in_array($siegeSettings['active'] ?? false, array(true,1,'1'), true)) return;
	if(isset($siegeSettings['show_widget']) && !in_array($siegeSettings['show_widget'], array(true,1,'1'), true)) return;
	if(function_exists('backend') && !backend()->legacyEnabled('castlesiege')) return;
	
	$ranking_data = loadCache('castle_siege.cache');
	if(is_array($ranking_data) && !empty($ranking_data['castle'][_CLMN_MCD_GUILD_OWNER_])) {
		$logo = returnGuildLogo($ranking_data['castle'][_CLMN_GUILD_LOGO_], 100);
		$guildName = (string)$ranking_data['castle'][_CLMN_MCD_GUILD_OWNER_];
		$masterName = (string)$ranking_data['castle'][_CLMN_GUILD_MASTER_];
		$guild = htmlspecialchars($guildName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$master = htmlspecialchars($masterName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		if(config('guild_profiles',true)) $guild = '<a href="'.htmlspecialchars(__BASE_URL__.'profile/guild/req/'.rawurlencode($guildName).'/',ENT_QUOTES,'UTF-8').'" target="_blank" rel="noopener">'.$guild.'</a>';
		if(config('player_profiles',true)) $master = '<a href="'.htmlspecialchars(__BASE_URL__.'profile/player/req/'.rawurlencode($masterName).'/',ENT_QUOTES,'UTF-8').'" target="_blank" rel="noopener">'.$master.'</a>';
	} else {
		$logo = returnGuildLogo('1111111111111111111111111114411111144111111111111111111111111111', 100);
		$guild = '-';
		$master = '-';
	}
	
	$cs = cs_CalculateTimeLeft();
	$timeleft = sec_to_dhms($cs);
	
	echo '<div class="castle-siege-banner">';
		echo '<div class="col-xs-2 text-center vcenter">';
			echo $logo;
		echo '</div>';
		echo '<div class="col-xs-3 text-center vcenter">';
			echo ''.lang('csbanner_txt_1',true).'<br />';
			echo '<span class="guild_owner">'.$guild.'</span>';
		echo '</div>';
		echo '<div class="col-xs-3 text-center vcenter">';
			echo ''.lang('csbanner_txt_3',true).'<br />';
			echo '<span class="guild_master">'.$master.'</span>';
		echo '</div>';
		echo '<div class="col-xs-4 text-center vcenter">';
			echo lang('csbanner_txt_2',true).'<br />';
			echo '<span class="guild_countdown" id="cscountdown">';
				if($cs > 86400) echo $timeleft[0] . '<span>d</span> ';
				if($cs > 3600) echo $timeleft[1] . '<span>h</span> ';
				if($cs > 60) echo $timeleft[2] . '<span>m</span> ';
				echo $timeleft[3] . '<span>s</span> ';
			echo '</span>';
		echo '</div>';
	echo '</div>';
}

/**
 * Menu entries are grouped so the bar can stay compact: `main` renders in the
 * navigation strip while `extras` is collected by the EXTRAS dropdown.
 */
function templateNavbarEntries() {
	$cfg = loadConfig('navbar');
	if(!is_array($cfg)) return array();
	$currentPath=rtrim((string)parse_url($_SERVER['REQUEST_URI']??__BASE_URL__,PHP_URL_PATH),'/');
	$rootPath=rtrim((string)parse_url(__BASE_URL__,PHP_URL_PATH),'/');
	$entries=array();
	foreach($cfg as $index=>$element) {
		if(!is_array($element)) continue;
		if(empty($element['active'])) continue;
		$group=(string)($element['group']??'main');
		if($group!=='main'&&$group!=='extras') $group='main';
		$link = ($element['type'] == 'internal' ? __BASE_URL__ . $element['link'] : $element['link']);
		$targetPath=rtrim((string)parse_url($link,PHP_URL_PATH),'/');
		$current=$element['type']==='internal'&&($currentPath===$targetPath||($targetPath!==$rootPath&&strpos($currentPath,$targetPath.'/')===0));
		$title = (check_value(lang($element['phrase'], true)) ? lang($element['phrase'], true) : 'Unk_phrase');
		if($element['visibility'] == 'guest') if(isLoggedIn()) continue;
		if($element['visibility'] == 'user') if(!isLoggedIn()) continue;
		// The administrator picks the neon tone of every entry in the AdminCP navigation screen.
		$configured=strtolower(trim((string)($element['glow']??'')));
		$glow=preg_match('/^#[0-9a-f]{6}$/D',$configured)?$configured:templateNavbarGlowColor(count($entries));
		$entries[]=array(
			'group'=>$group,
			'key'=>'nav-'.$index,
			'glow'=>$glow,
			'link'=>$link,
			'newtab'=>!empty($element['newtab']),
			'current'=>$current,
			'icon'=>check_value($element['icon'] ?? null) ? $element['icon'].' ' : '',
			'title'=>$title,
		);
	}
	return $entries;
}

/** Server configured neon tones so every menu tab owns a recognizable glow. */
function templateNavbarGlowColor($position) {
	$glow=\WebEngine\Backend\PublicSite\Presentation::instance()->navbarGlow();
	$palette=$glow['palette'];
	return $palette[$position % count($palette)];
}

function templateBuildNavbarLinks($group = 'main') {
	$group=($group==='extras')?'extras':'main';
	foreach(templateNavbarEntries() as $entry) {
		if($entry['group']!==$group) continue;
		$linkAttributes=$entry['current']?' aria-current="page"':'';
		$style=' style="--nav-glow:'.$entry['glow'].'"';
		if($entry['newtab']) {
			echo '<li><a href="'.htmlspecialchars($entry['link'],ENT_QUOTES,'UTF-8').'"'.$linkAttributes.$style.' data-nav-glow="'.$entry['key'].'" data-nav-glow-default="'.$entry['glow'].'" target="_blank" rel="noopener">'.$entry['icon'].'<span>'.htmlspecialchars($entry['title'],ENT_QUOTES,'UTF-8').'</span></a></li>';
		} else {
			echo '<li><a href="'.htmlspecialchars($entry['link'],ENT_QUOTES,'UTF-8').'"'.$linkAttributes.$style.' data-nav-glow="'.$entry['key'].'" data-nav-glow-default="'.$entry['glow'].'">'.$entry['icon'].'<span>'.htmlspecialchars($entry['title'],ENT_QUOTES,'UTF-8').'</span></a></li>';
		}
	}
}

function templateBuildNavbar($group = 'main') {
	echo '<ul>';
	templateBuildNavbarLinks($group);
	echo '</ul>';
}

function templateBuildUsercp() {
	$cfg = loadConfig('usercp');
	if(!is_array($cfg)) return;
	
	echo '<ul>';
	foreach($cfg as $element) {
		if(!is_array($element)) continue;
		
		# active
		if(!$element['active']) continue;
		
		# type
		$link = ($element['type'] == 'internal' ? __BASE_URL__ . $element['link'] : $element['link']);
		
		# title
		$title = (check_value(lang($element['phrase'], true)) ? lang($element['phrase'], true) : 'Unk_phrase');
		
		# icon
		$icon = (check_value($element['icon']) ? __PATH_TEMPLATE_IMG__ . 'icons/' . $element['icon'] : __PATH_TEMPLATE_IMG__ . 'icons/usercp_default.png');
		
		# visibility
		if($element['visibility'] == 'guest') if(isLoggedIn()) continue;
		if($element['visibility'] == 'user') if(!isLoggedIn()) continue;
		
		# print
		if($element['newtab']) {
			echo '<li><img src="'.$icon.'" alt=""><a href="'.$link.'" target="_blank">'.$title.'</a></li>';
		} else {
			echo '<li><img src="'.$icon.'" alt=""><a href="'.$link.'">'.$title.'</a></li>';
		}
	}
	echo '</ul>';
}

function templateBuildUsercpHubMenu($current = 'myaccount') {
	if(!isLoggedIn()) return;
	$cfg = loadConfig('usercp');
	if(!is_array($cfg)) return;
	$presentation = \WebEngine\Backend\PublicSite\Presentation::instance();
	$allowed = $presentation->usercpModuleOrder();
	$icons = $presentation->usercpModuleIcons();
	$items = array();
	foreach($cfg as $element) {
		if(!is_array($element) || empty($element['active'])) continue;
		$module = basename(str_replace('\\', '/', (string)$element['link']));
		if(!in_array($module, $allowed, true)) continue;
		$title = check_value(lang($element['phrase'], true)) ? lang($element['phrase'], true) : ucfirst($module);
		$items[$module] = array('title' => $title, 'link' => __BASE_URL__.$element['link']);
	}
	if(!$items) return;
	echo '<nav class="ucp-hub-nav" aria-label="User Control Panel">';
	echo '<div class="ucp-hub-links">';
	foreach($allowed as $module) {
		if(!isset($items[$module])) continue;
		$active = ($current === $module || ($current === '' && $module === 'myaccount')) ? ' active' : '';
		echo '<a class="ucp-hub-link'.$active.'" href="'.$items[$module]['link'].'"><i class="fa-solid '.$icons[$module].'"></i><span>'.$items[$module]['title'].'</span></a>';
	}
	echo '</div>';
	echo '<a class="ucp-hub-logout" href="'.__BASE_URL__.'logout"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a>';
	echo '</nav>';
}

function CheckGS($ip, $port) {
	if(!@fsockopen($ip,$port,$err,$err_str,0.1)) {
		return false;
	} else {
		return true;
	}
}
