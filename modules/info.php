<?php
require_once dirname(__DIR__, 1).'/includes/backend/src/PublicSite/Copy.php';
require_once dirname(__DIR__, 1).'/includes/classes/class.sitebranding.php';
if(!defined('access') or !access) die();
$locale=$_SESSION['language_display']??config('language_default',true);

$copy=\WebEngine\Backend\PublicSite\Copy::get('information',$locale);
$infoData=backend()->services()->get('public.content')->information($locale,$custom['character_class']??[]);
// The event calendar is part of the information page. A missing or disabled calendar drops the tab.
$eventPanel='';$eventsAvailable=false;
try {
	$eventCopy=\WebEngine\Backend\Localization\Catalog::runtime()->group('events',$locale);
	$eventCalendar=backend()->services()->get('calendar');
	$eventConfig=$eventCalendar->config();
	$eventsAvailable=!empty($eventConfig['active'])&&defined('__PATH_TEMPLATE_ROOT__')&&is_file(__PATH_TEMPLATE_ROOT__.'inc/events/calendar.php');
	if($eventsAvailable){
		$eventZone=new DateTimeZone($eventConfig['timezone']);
		$eventNow=new DateTimeImmutable((new DateTimeImmutable('now',$eventZone))->format(DATE_ATOM));
		$eventList=$eventCalendar->upcoming(0,$eventNow);
		$eventCategoryIcons=\WebEngine\Backend\PublicSite\Presentation::instance()->eventCategoryIcons();
		$eventFilter=(isset($_GET['category'])&&is_string($_GET['category'])&&array_key_exists($_GET['category'],$eventCategoryIcons))?$_GET['category']:'all';
		$eventCountdown=static function(DateTimeImmutable $target)use($eventNow):string{$seconds=max(0,$target->getTimestamp()-$eventNow->getTimestamp());return sprintf('%02d:%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60),$seconds%60);};
		$eventFilterBase=__BASE_URL__.'info/?tab=events';
		ob_start();
		require __PATH_TEMPLATE_ROOT__.'inc/events/calendar.php';
		$eventPanel=ob_get_clean();
	}
} catch(\Throwable $error) {
	// The information page keeps working when the calendar service is unavailable.
	$eventsAvailable=false;
}
$infoTabs=\WebEngine\Backend\PublicSite\Presentation::instance()->infoTabs();
if(!$eventsAvailable)unset($infoTabs['events']);
$infoTab=(isset($_GET['tab'])&&is_string($_GET['tab'])&&isset($infoTabs[$_GET['tab']]))?$_GET['tab']:'overview';
$commands=$infoData['commands'];
$maps=$infoData['maps'];
$mixCopy=\WebEngine\Backend\PublicSite\Copy::get('mixes',$locale);
$mixGroups=[];
foreach(\WebEngine\Backend\PublicSite\Dataset::instance()->mixGroups() as $key=>$style){
    $rows=[];
    foreach($infoData['mixes'] as $mix)if($mix['group']===$key)$rows[]=[$mix['name'],$mix['rate'],$mix['icon']];
    if($rows)$mixGroups[]=['title'=>$mixCopy[$key],'icon'=>$style[0],'tone'=>$style[1],'rows'=>$rows];
}
$mixRates=array_column($infoData['mixes'],'rate');
$mixRange=$mixRates?min($mixRates).'–'.max($mixRates).'%':'—';
$esc=function($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$row=function($label,$value)use($esc){echo '<div><dt>'.$esc($label).'</dt><dd>'.$esc($value).'</dd></div>';};
echo '<div class="page-title">'.$esc($copy['title']).'</div>';
?>
<div class="page-content zi-page">
<section class="zi-hero"><div><span><?php echo SiteBranding::html(); ?><?php if (config('server_info_season', true)): ?> · <?php echo $esc(config('server_info_season', true)); ?><?php endif; ?></span><h1><?php echo $esc($copy['title']); ?></h1><p><?php echo $esc($copy['lead']); ?></p><div class="zi-actions"><a href="<?php echo __BASE_URL__; ?>register"><?php echo $esc($copy['register']); ?></a><a href="<?php echo __BASE_URL__; ?>downloads"><?php echo $esc($copy['download']); ?></a></div></div><aside><small>BASE RATE</small><strong><?php echo $esc(config('server_info_exp', true) ?: '—'); ?></strong><b>EXP · <?php echo $esc(config('server_info_drop', true) ?: '—'); ?> DROP</b></aside></section>
<nav class="zi-tabs" role="tablist"><?php foreach($infoTabs as $key=>$tabDefinition): ?><button type="button" role="tab" data-zi-tab="<?php echo $key; ?>" class="<?php echo $key===$infoTab?'active':''; ?>" aria-selected="<?php echo $key===$infoTab?'true':'false'; ?>"><i class="fa-solid <?php echo $tabDefinition['icon']; ?>"></i><?php echo $esc($copy[$key]); ?></button><?php endforeach; ?></nav>

<section class="zi-panel<?php echo $infoTab==='overview'?' active':''; ?>" data-zi-panel="overview">
 <div class="zi-stats"><article><i class="fa-solid fa-server"></i><small><?php echo $esc($copy['version']); ?></small><strong><?php echo $esc(config('server_info_season', true) ?: '—'); ?></strong><span>Classic</span></article><article><i class="fa-solid fa-bolt"></i><small><?php echo $esc($copy['experience']); ?></small><strong><?php echo $esc(config('server_info_exp', true) ?: '—'); ?></strong><span><?php echo $esc($copy['normal']); ?></span></article><article><i class="fa-solid fa-gem"></i><small><?php echo $esc($copy['drop']); ?></small><strong><?php echo $esc(config('server_info_drop', true) ?: '—'); ?></strong><span><?php echo $esc($copy['normal']); ?></span></article><article><i class="fa-solid fa-chart-simple"></i><small><?php echo $esc($copy['maxstats']); ?></small><strong><?php echo number_format($infoData['max_stats']); ?></strong><span><?php echo $esc($copy['level'].' '.$infoData['max_level']); ?></span></article></div>
 <div class="zi-cols"><div class="zi-card"><header><i class="fa-solid fa-circle-info"></i><div><h2><?php echo $esc($copy['gameplay']); ?></h2><p><?php echo $esc($copy['source']); ?></p></div></header><dl><?php $row($copy['maxlevel'],$infoData['max_level']);$row($copy['master'],$infoData['master']?:$copy['disabled']);$row($copy['connections'],$infoData['connections']);if($infoData['capacity']!=='')$row($copy['capacity'],$infoData['capacity'].' '.$copy['players']);$row('PvP / PK',$copy[$infoData['pvp']?'enabled':'disabled']);$row('Self Defense',$infoData['self_defense']); ?></dl></div><div class="zi-card"><header><i class="fa-solid fa-crown"></i><div><h2><?php echo $esc($copy['vip']); ?></h2><p>EXP · DROP · ZEN</p></div></header><div class="zi-vip"><div><b>Free</b><strong><?php echo $esc(config('server_info_exp', true) ?: '—'); ?></strong><span><?php echo $esc(config('server_info_drop',true)?:'—'); ?> · 100%</span></div><?php foreach($infoData['vip'] as $vip): ?><div><b><?php echo $esc($vip['name']); ?></b><strong><?php echo $esc($vip['exp']); ?></strong><span><?php echo $esc($vip['drop'].' · '.$vip['zen']); ?></span></div><?php endforeach; ?></div></div></div>
</section>

<section class="zi-panel<?php echo $infoTab==='progress'?' active':''; ?>" data-zi-panel="progress"><div class="zi-cols"><div class="zi-card"><header><i class="fa-solid fa-rotate"></i><div><h2><?php echo $esc($copy['reset']); ?></h2><p>/reset · /reset auto</p></div></header><dl><?php $row($copy['resetlevel'],$infoData['reset_level']);$row($copy['cost'],$infoData['reset_cost']);$row($copy['points'],$infoData['reset_points']);$row($copy['start'],$infoData['reset_start']);$row($copy['skills'],$copy[$infoData['reset_skills']?'kept':'disabled']);$row($copy['autoreset'],$copy[$infoData['auto_reset']?'enabled':'disabled']); ?></dl></div><div class="zi-card"><header><i class="fa-solid fa-users"></i><div><h2><?php echo $esc($copy['guild']); ?></h2><p>Guild War · Alliance</p></div></header><dl><?php $row($copy['createlevel'],$infoData['guild_level']);$row($copy['members'],$infoData['guild_members'].' / '.$infoData['guild_extended']);$row($copy['alliances'],$infoData['guild_alliances']);$row($copy['war'],$infoData['guild_war']);$row('Battle Masters',$infoData['battle_masters']);$row('Guild Buff',$infoData['guild_buff']); ?></dl></div></div><div class="zi-card zi-wide"><header><i class="fa-solid fa-hat-wizard"></i><div><h2><?php echo $esc($copy['classes']); ?></h2><p><?php echo $esc(implode(' · ',$infoData['classes'])); ?></p></div></header><div class="zi-classes"><?php foreach($infoData['classes'] as $className): ?><span><?php echo $esc($className); ?><b><?php echo $esc($copy['level'].' '.$infoData['class_level']); ?></b></span><?php endforeach; ?></div></div></section>

<section class="zi-panel<?php echo $infoTab==='systems'?' active':''; ?>" data-zi-panel="systems"><div class="zi-systems"><?php foreach($infoData['systems'] as $system): ?><article><i class="fa-solid <?php echo $system['icon']; ?>"></i><div><h3><?php echo $esc($system['name']); ?></h3><span class="<?php echo $system['enabled']?'on':'off'; ?>"><?php echo $esc($system['enabled']?$copy['enabled']:$copy['disabled']); ?></span></div></article><?php endforeach; ?></div></section>

<section class="zi-panel<?php echo $infoTab==='mixes'?' active':''; ?>" data-zi-panel="mixes"><div class="zi-mix-layout"><div class="zi-card zi-mix-hero-card"><header class="zi-mix-heading"><i class="fa-solid fa-flask-vial"></i><div><span class="zi-mix-eyebrow"><?php echo $esc($mixCopy['eyebrow']); ?></span><h2><?php echo $esc($copy['mixes']); ?></h2><p><?php echo $esc($copy['rateinfo']); ?></p></div><span class="zi-mix-count"><?php echo count($infoData['mixes']).' '.$esc($mixCopy['recipes']); ?></span></header><div class="zi-mix-feature"><div class="zi-mix-emblem" aria-hidden="true"><i class="fa-solid fa-hammer"></i><span>CRAFT<br>FORGE</span></div><div class="zi-mix-feature-copy"><strong><?php echo $esc($mixCopy['eyebrow']); ?></strong><h3><?php echo $esc($mixCopy['headline']); ?></h3><p><?php echo $esc($mixCopy['intro']); ?></p></div><div class="zi-mix-signal"><span><?php echo $esc($mixCopy['success']); ?></span><b><?php echo $esc($mixRange); ?></b><small><?php echo $esc($mixCopy['configured']); ?></small></div></div><div class="zi-mix-tip"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span><?php echo $esc($mixCopy['ratehint']); ?></span></div></div><div class="zi-mix-grid"><?php foreach($mixGroups as $group): ?><article class="zi-mix-group zi-mix-group-<?php echo $esc($group['tone']); ?>"><header><span class="zi-mix-group-icon"><i class="fa-solid <?php echo $esc($group['icon']); ?>" aria-hidden="true"></i></span><div><h3><?php echo $esc($group['title']); ?></h3><span><?php echo count($group['rows']); ?> <?php echo $esc($mixCopy['recipes']); ?></span></div></header><ul><?php foreach($group['rows'] as $row): ?><li class="zi-mix-rate-row"><span class="zi-mix-rate-name"><i class="fa-solid <?php echo $esc($row[2]); ?>" aria-hidden="true"></i><b><?php echo $esc($row[0]); ?></b></span><strong><?php echo $row[1]; ?>%</strong><span class="zi-mix-progress" aria-hidden="true"><i class="zi-mix-progress-fill mu-info-style-001" data-css-rate="<?php echo $row[1]; ?>%"></i></span></li><?php endforeach; ?></ul></article><?php endforeach; ?></div></div></section>

<section class="zi-panel<?php echo $infoTab==='commands'?' active':''; ?>" data-zi-panel="commands"><div class="zi-card"><header><i class="fa-solid fa-terminal"></i><div><h2><?php echo $esc($copy['commands']); ?></h2><p><?php echo $esc($copy['commandinfo']); ?></p></div></header><div class="zi-table"><table><thead><tr><th><?php echo $esc($copy['command']); ?></th><th><?php echo $esc($copy['description']); ?></th></tr></thead><tbody><?php foreach($commands as $i=>$command): ?><tr><td><code><?php echo $esc($command['command']); ?></code></td><td><?php echo $esc($command['description']); ?></td></tr><?php endforeach; ?></tbody></table></div></div></section>

<section class="zi-panel<?php echo $infoTab==='maps'?' active':''; ?>" data-zi-panel="maps"><div class="zi-card"><header><i class="fa-solid fa-map-location-dot"></i><div><h2><?php echo $esc($copy['maps']); ?></h2><p><?php echo $esc($copy['mapinfo']); ?></p></div></header><div class="zi-table"><table><thead><tr><th><?php echo $esc($copy['map']); ?></th><th><?php echo $esc($copy['requirement']); ?></th><th><?php echo $esc($copy['cost']); ?></th></tr></thead><tbody><?php foreach($maps as $map): ?><tr><td><strong><?php echo $esc($map['name']); ?></strong></td><td><?php echo $esc($copy['level'].' '.$map['level']); ?></td><td><?php echo $esc($map['zen']?number_format($map['zen'],0,'.','.').' Zen':$copy['free']); ?></td></tr><?php endforeach; ?></tbody></table></div></div></section>
<?php if($eventsAvailable): ?><section class="zi-panel<?php echo $infoTab==='events'?' active':''; ?>" data-zi-panel="events"><?php echo $eventPanel; ?></section><?php endif; ?>
<p class="zi-note"><i class="fa-solid fa-circle-info"></i><?php echo $esc($copy['note']); ?></p>
</div>
<script>(function(){var tabs=document.querySelectorAll('[data-zi-tab]'),panels=document.querySelectorAll('[data-zi-panel]');function select(tab){var id=tab.dataset.ziTab;tabs.forEach(function(t){var on=t===tab;t.classList.toggle('active',on);t.setAttribute('aria-selected',on?'true':'false')});panels.forEach(function(p){p.classList.toggle('active',p.dataset.ziPanel===id)});}tabs.forEach(function(tab){tab.addEventListener('click',function(){select(tab);if(!window.history||!window.history.replaceState)return;try{var url=new URL(window.location.href);url.searchParams.set('tab',tab.dataset.ziTab);window.history.replaceState(window.history.state,'',url.toString());}catch(error){}});});})();</script>
