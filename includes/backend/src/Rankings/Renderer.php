<?php
declare(strict_types=1);
namespace WebEngine\Backend\Rankings;

/** Standard ranking markup consumes prepared data and presentation fragments only. */
final class Renderer
{
	private array $copy;
	private string $baseUrl;
	public function __construct(array $copy, string $baseUrl) { $this->copy = $copy; $this->baseUrl = $baseUrl; }
	private function _text($key) { return isset($this->copy[$key]) ? $this->copy[$key] : $key; }
	public function notice($type, $text): void { \message($type, $text); }
	private function _hero($title, $subtitle) {
		echo '<header class="nr-hero"><div><span>'.htmlspecialchars($this->_text('eyebrow'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</span><h1>'.htmlspecialchars($title).'</h1><p>'.htmlspecialchars($subtitle).'</p></div><i class="fa-solid fa-trophy"></i></header>';
	}
	public function ranking(array $view): void {
		$def = $view['definition']; $data = $view['rows']; $cols = $view['columns'];
		$isGuild = $view['guild']; $ts = $view['updated_at']; $prepared = $view['cells'];
		$this->_hero($def['title'], $this->_text('subtitle'));
		if(!is_array($data) || empty($data)) { message('warning', $this->_text('empty')); return; }
		echo '<div class="nr-table-shell"><div class="table-responsive"><table class="table rankings-table">';
		echo '<thead><tr><th class="nr-position">#</th>';
		foreach($cols as $columnIndex=>$c) {
			if(($isGuild && $c['col'] === 'G_Mark') || (!$isGuild && $c['col'] === 'Class')) continue;
			echo '<th>'.htmlspecialchars($c['label']).'</th>';
		}
		echo '</tr></thead><tbody>';
		$pos = 1;
		foreach($data as $rowIndex=>$row) {
			$cls = renderRankingsRowClass($pos);
			echo '<tr class="'.$cls.'"><td class="nr-position"><span class="nr-rank nr-rank-'.$pos.'">'.$pos.'</span></td>';
			foreach($cols as $columnIndex=>$c) {
				$cn = $c['col']; $val = isset($row[$cn]) ? $row[$cn] : '';
				$type = isset($c['type']) ? $c['type'] : 'text';
				$fmt = isset($c['format']) ? $c['format'] : '';
				if(($isGuild && $cn === 'G_Mark') || (!$isGuild && $cn === 'Class')) continue;
				echo '<td>';
				switch($type) {
					case 'character_name':
						$class = isset($row['Class']) ? $row['Class'] : 0;
						echo '<div class="nr-player">'.$prepared[$rowIndex][$columnIndex]['avatar'].'<div><strong>'.$prepared[$rowIndex][$columnIndex]['profile'].'</strong><span>'.htmlspecialchars(getPlayerClass($class)).'</span>';
						if(!empty($row['_guild_name'])) echo '<a class="nr-player-guild" href="'.$this->baseUrl.'profile/guild/req/'.urlencode($row['_guild_name']).'/">'.(!empty($row['_guild_mark']) ? returnGuildLogo($row['_guild_mark'], 20) : '<i class="fa-solid fa-shield"></i>').'<em>'.htmlspecialchars($row['_guild_name']).'</em></a>';
						echo '</div></div>';
						break;
					case 'character_class': echo getPlayerClass($val); break;
					case 'guild_name':
						echo '<div class="nr-guild">'.(!empty($row['G_Mark']) ? returnGuildLogo($row['G_Mark'], 42) : '<i class="fa-solid fa-shield-halved"></i>').'<div><strong>'.$prepared[$rowIndex][$columnIndex]['profile'].'</strong><span>'.htmlspecialchars(isset($row['G_Master']) ? $row['G_Master'] : '').'</span></div></div>';
						break;
					case 'guild_logo': if(check_value($val)) echo returnGuildLogo($val); break;
					case 'map_name': if(check_value($val)) echo $prepared[$rowIndex][$columnIndex]['map']; break;
					case 'pk_level': echo returnPkLevel($val); break;
					case 'number':
						if($fmt) { $p = explode(',',$fmt); echo number_format(floatval($val), intval($p[0]), $p[1], $p[2]); }
						else echo number_format(floatval($val)); break;
					case 'avatar_class': echo $prepared[$rowIndex][$columnIndex]['avatar']; break;
					default: echo htmlspecialchars($val); break;
				}
				echo '</td>';
			}
			echo '</tr>'; $pos++;
		}
		echo '</tbody></table></div>';
		if($ts) echo '<footer class="nr-updated"><i class="fa-regular fa-clock"></i> '.$this->_text('updated').' · '.date('d/m/Y H:i',$ts).'</footer>';
		echo '</div>';
	}
	public function guildCenter(array $view): void {
		$guilds = $view['guilds']; $rankedGuilds = $view['ranked']; $copy = $view['guild_copy'];
		$capacity = $view['capacity']; $recruiting = $view['recruiting']; $full = $view['full']; $active = $view['active'];
		echo '<div class="nr-guild-center">';
		echo '<aside class="nr-guild-directory"><header><span><i class="fa-solid fa-shield-halved"></i> '.$this->_text('guilds').'</span><b>'.count($guilds).'</b></header>';
		echo '<label class="nr-guild-search"><i class="fa-solid fa-magnifying-glass"></i><input id="nrGuildSearch" type="search" placeholder="'.htmlspecialchars($copy['search']).'"></label>';
		echo '<div class="nr-guild-filters"><button type="button" class="active" data-filter="all">'.$copy['all'].'</button><button type="button" data-filter="recruiting">'.$copy['recruiting'].'</button></div><div class="nr-guild-scroll" id="nrGuildList">';
		foreach($guilds as $guild) {
			$isOpen = $guild['Admission'] !== 'invite' && (int)$guild['Members'] < $capacity;
			echo '<a data-name="'.htmlspecialchars(strtolower($guild['G_Name'])).'" data-state="'.($isOpen?'recruiting':'closed').'" href="'.$this->baseUrl.'profile/guild/req/'.urlencode($guild['G_Name']).'/">'.returnGuildLogo($guild['G_Mark'],36).'<span><strong>'.htmlspecialchars($guild['G_Name']).'</strong><small><i class="fa-solid fa-users"></i> '.(int)$guild['Members'].'/'.$capacity.' <i class="fa-solid fa-circle nr-online-dot"></i> '.(int)$guild['Online'].'</small></span><em class="'.($isOpen?'open':'closed').'">'.($isOpen?$copy['open']:$copy['closed']).'</em></a>';
		}
		echo '</div></aside>';
		echo '<main class="nr-guild-main"><header class="nr-guild-welcome"><div><span><i class="fa-solid fa-shield-halved"></i> '.$copy['center'].'</span><h1>'.$copy['find'].'</h1><p>'.$copy['intro'].'</p></div><strong>'.count($guilds).'<small>'.$copy['registered'].'</small></strong></header>';
		echo '<section class="nr-guild-stats"><div><i class="fa-solid fa-user-plus"></i><strong>'.count($recruiting).'</strong><span>'.$copy['recruiting'].'</span></div><div><i class="fa-solid fa-users-slash"></i><strong>'.$full.'</strong><span>'.$copy['full'].'</span></div></section>';
		echo '<div class="nr-guild-columns"><section class="nr-guild-panel"><header><span><i class="fa-solid fa-bullhorn"></i> '.$copy['recruiting'].'</span><b>'.count($recruiting).'</b></header><div class="nr-guild-feature-list">';
		foreach(array_slice($recruiting,0,6) as $guild) $this->_renderGuildFeature($guild,$capacity,$copy,true,0);
		echo '</div></section><section class="nr-guild-panel"><header><span><i class="fa-solid fa-trophy"></i> '.$copy['score'].'</span><b>TOP 5</b></header><div class="nr-guild-rank-list">';
		foreach(array_slice($rankedGuilds,0,5) as $i=>$guild) $this->_renderGuildFeature($guild,$capacity,$copy,false,$i+1);
		echo '</div></section></div>';
		echo '<div class="nr-guild-columns nr-guild-bottom"><section class="nr-guild-panel"><header><span><i class="fa-solid fa-signal"></i> '.$copy['active'].'</span><b>ONLINE</b></header><div class="nr-guild-rank-list">';
		foreach(array_slice($active,0,5) as $i=>$guild) $this->_renderGuildFeature($guild,$capacity,$copy,false,$i+1,true);
		echo '</div></section><section class="nr-guild-how"><h2><i class="fa-regular fa-window-maximize"></i> '.$copy['how'].'</h2>';
		$steps = array(array('fa-magnifying-glass','step1','step1d'),array('fa-address-card','step2','step2d'),array('fa-paper-plane','step3','step3d'));
		foreach($steps as $step) echo '<div><i class="fa-solid '.$step[0].'"></i><span><strong>'.$copy[$step[1]].'</strong><small>'.$copy[$step[2]].'</small></span></div>';
		echo '</section></div></main></div>';
		echo '<script>(function(){var q=document.getElementById("nrGuildSearch"),list=document.getElementById("nrGuildList"),filter="all";if(!q||!list)return;function run(){var term=q.value.toLowerCase().trim();list.querySelectorAll("a").forEach(function(a){a.hidden=(term&&a.dataset.name.indexOf(term)<0)||(filter!=="all"&&a.dataset.state!==filter);});}q.addEventListener("input",run);document.querySelectorAll(".nr-guild-filters button").forEach(function(b){b.addEventListener("click",function(){document.querySelectorAll(".nr-guild-filters button").forEach(function(x){x.classList.remove("active")});b.classList.add("active");filter=b.dataset.filter;run();});});})();</script>';
	}
	private function _renderGuildFeature($guild,$capacity,$copy,$badge=false,$position=0,$showOnline=false) {
		$url = $this->baseUrl.'profile/guild/req/'.urlencode($guild['G_Name']).'/';
		echo '<a href="'.$url.'">'.($position?'<em>#'.$position.'</em>':'').returnGuildLogo($guild['G_Mark'],38).'<span><strong>'.htmlspecialchars($guild['G_Name']).'</strong><small>'.(int)$guild['Members'].'/'.$capacity.' '.$copy['members'].' · '.(int)$guild['Online'].' '.$copy['online'].'</small></span>';
		if($badge) echo '<b>'.$copy['open'].'</b>'; else echo '<b>'.($showOnline?'<i class="fa-solid fa-circle"></i> '.(int)$guild['Online']:number_format((int)$guild['G_Score'])).'</b>';
		echo '</a>';
	}
	public function menu(array $view): void {
		$r = $view['definitions']; $guildSlug = $view['guild_slug']; $currentSlug = $view['current_slug'];
		echo '<nav class="nr-nav" aria-label="Rankings"><div class="nr-nav-main">';
		$playersActive = (!in_array($currentSlug,array('hall-of-fame','hall-of-honor','castlesiege'),true) && $currentSlug !== $guildSlug) ? ' active' : '';
		echo '<a class="'.$playersActive.'" href="'.$this->baseUrl.'rankings/"><i class="fa-solid fa-user-group"></i>'.$this->_text('players').'</a>';
		if($guildSlug) echo '<a class="'.($currentSlug === $guildSlug ? 'active' : '').'" href="'.$this->baseUrl.'rankings/'.$guildSlug.'/"><i class="fa-solid fa-shield-halved"></i>'.$this->_text('guilds').'</a>';
		if($view['fame_visible']??true) echo '<a class="'.($currentSlug === 'hall-of-fame' ? 'active' : '').'" href="'.$this->baseUrl.'rankings/hall-of-fame/"><i class="fa-solid fa-crown"></i>'.$this->_text('hall').'</a>';
		if($view['honor_visible']??true) echo '<a class="'.($currentSlug === 'hall-of-honor' ? 'active' : '').'" href="'.$this->baseUrl.'rankings/hall-of-honor/"><i class="fa-solid fa-medal"></i>Hall of Honor</a>';
        if(!empty($view['castle_enabled'])) echo '<a class="'.($currentSlug === 'castlesiege' ? 'active' : '').'"'.($currentSlug === 'castlesiege' ? ' aria-current="page"' : '').' href="'.$this->baseUrl.'rankings/castlesiege/"><i class="fa-solid fa-chess-rook" aria-hidden="true"></i>Castle Siege</a>';
        echo '</div>';
		echo '<div class="nr-nav-rankings">';
		if(!empty($r)) {
			foreach($r as $v) {
				if($v['guild'] && empty($v['standalone'])) continue;
				$a = ($v['slug'] == $currentSlug) ? ' active' : '';
				echo '<a href="'.$this->baseUrl.'rankings/'.$v['slug'].'/" class="'.$a.'">'.htmlspecialchars($v['title']).'</a>';
			}
		}
		echo '</div></nav>';
	}
	public function listing(array $view): void {
		$r = $view['definitions'];
		$this->_hero($this->_text('rankings'), $this->_text('explore'));
		if(empty($r)) { message('warning', $this->_text('empty')); return; }
		echo '<div class="nr-index-grid">';
		foreach($r as $v) {
			$icon = $v['guild'] ? 'fa-shield-halved' : 'fa-ranking-star';
			echo '<a class="nr-index-card" href="'.$this->baseUrl.'rankings/'.$v['slug'].'/"><i class="fa-solid '.$icon.'"></i><div><strong>'.htmlspecialchars($v['title']).'</strong><span>'.$this->_text('open').'</span></div><i class="fa-solid fa-arrow-right"></i></a>';
		}
		echo '</div>';
	}
}
