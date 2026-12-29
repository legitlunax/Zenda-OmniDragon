<?php
loadModuleConfigs('newrankings');
if(!mconfig('active')) throw new Exception(lang('error_47'));

$NewRankings = backend()->services()->get('rankings.reader');
$subpage = is_string($_REQUEST['subpage'] ?? null) ? trim($_REQUEST['subpage']) : '';
$castleRankingSettings = loadConfig('castlesiege');
$castleRankingEnabled = is_array($castleRankingSettings) && in_array($castleRankingSettings['active'] ?? false,array(true,1,'1'),true);
if(function_exists('backend')) $castleRankingEnabled = $castleRankingEnabled && backend()->legacyEnabled('castlesiege');
echo '<section class="nr-page">';
$NewRankings->renderMenu($subpage,$castleRankingEnabled);
if(!check_value($subpage)) {
	$storedDefaultRanking = mconfig('default_ranking');
	$defaultRanking = is_string($storedDefaultRanking) ? trim($storedDefaultRanking," \t\r\n") : '';
	if(!preg_match('/\A[a-zA-Z0-9_-]+\z/',$defaultRanking)) $defaultRanking = '';
	if(check_value($defaultRanking) && $NewRankings->rankingVisible($defaultRanking,$castleRankingEnabled)) redirect(1, 'rankings/'.$defaultRanking.'/');
	else $NewRankings->renderList();
} elseif($subpage === 'hall-of-fame') {
	if(!$NewRankings->hallEnabled('halloffame')) throw new DomainException(lang('error_47'));
	$NewRankings->renderHallOfFame();
} elseif($subpage === 'hall-of-honor') {
	if(!$NewRankings->hallEnabled('hallofhonor')) throw new DomainException(lang('error_47'));
	$NewRankings->renderHallOfHonor();
} elseif($subpage === 'castlesiege') {
    if(!$castleRankingEnabled) throw new DomainException(\WebEngine\Backend\CastleSiege\Copy::text('The Castle Siege module is disabled.'));
    $castleSiegeWithinRankings = true;
    require __DIR__.'/castlesiege.php';
} else {
	$NewRankings->renderRanking($subpage);
}
echo '</section>';
