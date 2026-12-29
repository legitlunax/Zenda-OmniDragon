<?php
if (!defined('access') || !access || !isset($siegeView)) return;
use WebEngine\Backend\CastleSiege\Copy;
$csTimezone = (string)($siegeView['timezone'] ?? 'UTC');
$csOwner = is_array($siegeView['owner'] ?? null) ? $siegeView['owner'] : null;
$csState = is_array($siegeView['state'] ?? null) ? $siegeView['state'] : [];
$csNext = is_array($siegeView['next_battle'] ?? null) ? $siegeView['next_battle'] : [];
$csRegistration = is_array($siegeView['registration'] ?? null) ? $siegeView['registration'] : [];
$csRewards = is_array($siegeView['rewards'] ?? null) ? $siegeView['rewards'] : [];
$csHistory = is_array($siegeView['history']['rows'] ?? null) ? $siegeView['history']['rows'] : [];
$csNow = (int)($siegeView['now'] ?? time());
$csInBattle = (int)($csNext['start_ts'] ?? 0) <= $csNow && (int)($csNext['end_ts'] ?? 0) > $csNow;
$csDeadline = (int)($csNext[$csInBattle ? 'end_ts' : 'start_ts'] ?? 0);
$csStateLabels = ['ended'=>'Castle Siege ended','battle_window'=>'Scheduled battle window','registration'=>'Registration','signs'=>'Marks of Lord','qualification'=>'Qualified guild announcement','preparation'=>'Preparation','schedule_unconfirmed'=>'Schedule awaiting server confirmation','unavailable'=>'Native data unavailable'];
$csGuildName = static function(array $guild): string { return (string)($guild['guild_name'] ?? $guild['G_Name'] ?? ''); };
$csMasterName = static function(array $guild): string { return (string)($guild['master_name'] ?? $guild['G_Master'] ?? ''); };
$csGuildLink = static function(string $name): string { return '<a href="'.Copy::escape(__BASE_URL__.'profile/guild/req/'.rawurlencode($name).'/').'">'.Copy::escape($name).'</a>'; };
$csMasterLink = static function(string $name): string { return '<a href="'.Copy::escape(__BASE_URL__.'profile/player/req/'.rawurlencode($name).'/').'">'.Copy::escape($name).'</a>'; };
$csLogo = static function(array $guild, int $size = 40): string {
    $mark = $guild['mark'] ?? $guild['G_Mark'] ?? '';
    return is_string($mark) && preg_match('/\A[a-fA-F0-9]{64}\z/D', $mark) ? returnGuildLogo($mark, $size) : '<span class="cs-emblem" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>';
};
$csGuildList = static function(array $guilds, string $title) use ($csGuildName, $csMasterName, $csGuildLink, $csMasterLink, $csLogo): void {
    echo '<section class="cs-card"><header class="cs-section-heading"><h2>'.Copy::html($title).'</h2><span class="cs-count">'.count($guilds).'</span></header>';
    if (!$guilds) echo '<p class="cs-empty">'.Copy::html('No guilds confirmed for this cycle.').'</p>';
    else {
        echo '<ul class="cs-guild-list">';
        foreach ($guilds as $guild) {
            if (!is_array($guild)) continue;
            echo '<li>'.$csLogo($guild).'<div><strong>'.$csGuildLink($csGuildName($guild)).'</strong><span>'.Copy::html('Guild Master').': '.$csMasterLink($csMasterName($guild)).'</span></div>';
            echo '<div class="cs-guild-details">';
            if(isset($guild['side']))echo '<span>'.Copy::html('Side').' '.(int)$guild['side'].' · '.Copy::html(!empty($guild['is_primary'])?'Alliance leader':'Allied guild').'</span>';
            if(isset($guild['marks']))echo '<span>'.Copy::html('Marks of Lord').': '.number_format((int)$guild['marks']).'</span><span>'.Copy::html(!empty($guild['give_up'])?'Withdrawn':'Registered in game').'</span>';
            echo '</div>';
            if (isset($guild['members']) || isset($guild['member_count'])) echo '<small>'.(int)($guild['members'] ?? $guild['member_count']).' '.Copy::html('Members').'</small>';
            echo '</li>';
        }
        echo '</ul>';
    }
    echo '</section>';
};
?>
<div class="cs-dashboard" data-castle-siege data-siege-refresh>
    <header class="cs-hero"><div><span class="cs-eyebrow"><?php echo Copy::html('CASTLE COMMAND'); ?></span><h1><?php echo Copy::html('The battle for the throne'); ?></h1><p><?php echo Copy::html('Follow the castle owner, the next battle and verified victories.'); ?></p></div><i class="fa-solid fa-chess-rook" aria-hidden="true"></i></header>
    <?php if (empty($siegeView['ready'])): ?><p class="cs-notice" role="status"><?php echo Copy::html('Native data unavailable'); ?><?php if (!empty($siegeView['message'])) echo ' · '.Copy::escape($siegeView['message']); ?></p><?php endif; ?>
    <?php if (array_key_exists('ledgers_ready', $siegeView) && !$siegeView['ledgers_ready']): ?><p class="cs-notice" role="status"><?php echo Copy::html('History and reward claims are temporarily unavailable.'); ?></p><?php endif; ?>
    <div class="cs-top-grid">
        <section class="cs-card cs-owner"><div class="cs-section-heading"><h2><i class="fa-solid fa-crown" aria-hidden="true"></i> <?php echo Copy::html('Current castle owner'); ?></h2><?php if ($csOwner): ?><span class="cs-badge"><?php echo Copy::html('Native data'); ?></span><?php endif; ?></div>
            <?php if ($csOwner): ?>
            <div class="cs-owner-identity"><?php echo $csLogo($csOwner, 76); ?><div><h3><?php echo $csGuildLink($csGuildName($csOwner)); ?></h3><p><?php echo Copy::html('Guild Master'); ?> · <?php echo $csMasterLink($csMasterName($csOwner)); ?></p></div></div>
            <h4><?php echo Copy::html('Alliance'); ?></h4><div class="cs-alliance">
                <?php $csAllies = is_array($csOwner['alliance'] ?? null) ? $csOwner['alliance'] : []; if (!$csAllies): ?><p class="cs-muted"><?php echo Copy::html('No allied guilds'); ?></p><?php else: foreach ($csAllies as $ally): if (!is_array($ally)) continue; ?><div><?php echo $csLogo($ally, 28); ?><span><?php echo $csGuildLink($csGuildName($ally)); ?><small><?php echo Copy::escape($csMasterName($ally)); ?></small></span></div><?php endforeach; endif; ?>
            </div>
            <?php else: ?><div class="cs-empty cs-owner-empty"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><p><?php echo Copy::html('No owner confirmed'); ?></p></div><?php endif; ?>
        </section>
        <section class="cs-card cs-next"><span class="cs-eyebrow"><?php echo Copy::html($csInBattle ? 'Scheduled battle window' : 'Next Castle Siege'); ?></span><h2><?php echo Copy::escape(Copy::date($csNext['start_ts'] ?? null, $csTimezone)); ?></h2><p class="cs-muted"><?php echo Copy::html('Until').' '.Copy::escape(Copy::date($csNext['end_ts'] ?? null, $csTimezone)); ?></p>
            <?php if(!empty($csNext['forecast'])): ?><p class="cs-muted"><?php echo Copy::html('Planned schedule; awaiting the next server cycle.'); ?></p><?php endif; ?>
            <p class="cs-countdown-label"><?php echo Copy::html($csInBattle ? 'Battle ends in' : 'Starts in'); ?></p><output class="cs-countdown" data-siege-deadline="<?php echo $csDeadline; ?>" data-siege-now="<?php echo $csNow; ?>" data-siege-finished="<?php echo Copy::html('Awaiting next update'); ?>"><?php echo $csDeadline > $csNow ? sprintf('%02d:%02d:%02d:%02d', intdiv($csDeadline-$csNow,86400), intdiv(($csDeadline-$csNow)%86400,3600), intdiv(($csDeadline-$csNow)%3600,60), ($csDeadline-$csNow)%60) : Copy::html('Awaiting next update'); ?></output>
            <dl class="cs-state"><dt><?php echo Copy::html('Current state'); ?></dt><dd><?php echo Copy::html($csStateLabels[$csState['name'] ?? 'unavailable'] ?? 'Native data unavailable'); ?></dd><?php if (!empty($csState['observed_at'])): ?><dt><?php echo Copy::html('Observed'); ?></dt><dd><?php echo Copy::escape(Copy::date($csState['observed_at'], $csTimezone)); ?></dd><?php endif; ?></dl>
        </section>
    </div>
    <?php $csTax=(array)($siegeView['tax']??[]);$csTaxReady=!empty($siegeView['ready']);foreach(['treasury','chaos','store','hunt'] as $taxKey)if(!isset($csTax[$taxKey])||!is_scalar($csTax[$taxKey]))$csTaxReady=false;if($csTaxReady): ?>
    <section class="cs-card" data-castle-tax><header class="cs-section-heading"><h2><?php echo Copy::html('Castle taxes and treasury'); ?></h2><span class="cs-badge"><?php echo Copy::html('Native data'); ?></span></header><div class="cs-schedule">
        <?php foreach(['treasury'=>'Castle treasury','chaos'=>'Chaos machine tax','store'=>'Store tax','hunt'=>'Hunting zone tax'] as $taxKey=>$taxTitle): ?><div data-castle-tax-field="<?php echo $taxKey; ?>"><span><?php echo Copy::html($taxTitle); ?></span><strong><?php echo Copy::escape($csTax[$taxKey]); ?></strong></div><?php endforeach; ?>
    </div></section><?php endif; ?>
    <section class="cs-card"><header class="cs-section-heading"><h2><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?php echo Copy::html('Schedule'); ?></h2><span class="cs-muted"><?php echo Copy::html('Server timezone').' · '.Copy::escape($csTimezone); ?></span></header>
        <div class="cs-schedule"><div><span><?php echo Copy::html('Registration'); ?></span><strong><?php echo Copy::html(!empty($csRegistration['open']) ? 'Open' : 'Closed'); ?></strong><p><?php echo Copy::escape(Copy::date($csRegistration['start_ts'] ?? null,$csTimezone)).' — '.Copy::escape(Copy::date($csRegistration['end_ts'] ?? null,$csTimezone)); ?></p></div><div><span><?php echo Copy::html('Battle'); ?></span><strong><?php echo Copy::escape(Copy::date($csNext['start_ts'] ?? null,$csTimezone)); ?></strong><p><?php echo Copy::html('Until').' '.Copy::escape(Copy::date($csNext['end_ts'] ?? null,$csTimezone)); ?></p></div><div><span><?php echo Copy::html('Minimum level'); ?></span><strong><?php echo (int)($csRegistration['min_level'] ?? 0); ?></strong><p><?php echo Copy::html('Minimum members').' · '.(int)($csRegistration['min_members'] ?? 0); ?></p></div></div>
        <?php if (!empty($siegeView['schedule'])): ?><div class="cs-table-wrap"><table class="cs-table"><thead><tr><th><?php echo Copy::html('Phase'); ?></th><th><?php echo Copy::html('From'); ?></th><th><?php echo Copy::html('Until'); ?></th></tr></thead><tbody><?php foreach ($siegeView['schedule'] as $stage): if (!is_array($stage)) continue; ?><tr><td><?php echo Copy::html((string)($stage['title'] ?? $stage['name'] ?? 'Castle Siege')); ?></td><td><?php echo Copy::escape(Copy::date($stage['start_ts'] ?? $stage['start_timestamp'] ?? null,$csTimezone)); ?></td><td><?php echo Copy::escape(Copy::date($stage['end_ts'] ?? $stage['end_timestamp'] ?? null,$csTimezone)); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        <p class="cs-muted cs-footnote"><?php echo Copy::html('The website schedule does not change the event inside the game.'); ?></p>
    </section>
    <section class="cs-card cs-guide"><h2><?php echo Copy::html('How Castle Siege works'); ?></h2><ol>
        <?php foreach(['The alliance leader registers with the Guardsman NPC in the game.','Registered guilds submit Marks of Lord to compete for attacking slots. The GameServer selects the participants.','The attacking Guild Master captures the seal while two switches are held. A capture can swap attacking and defending sides.','The final castle owner wins. Castle taxes and access benefits are managed in the game.'] as $step): ?><li><?php echo Copy::html($step); ?></li><?php endforeach; ?>
    </ol><p class="cs-muted"><?php echo Copy::html('Check the Guardsman NPC for the exact phases and rules on this server. Only configured phase times appear above.'); ?></p></section>
    <div class="cs-participant-grid"><?php $csGuildList((array)($siegeView['defenders'] ?? []),'Defenders'); $csGuildList((array)($siegeView['attackers'] ?? []),'Attackers'); $csGuildList((array)($siegeView['participants'] ?? []),'Native participants'); $csGuildList((array)($siegeView['registered_guilds'] ?? []),'Registered guilds'); ?></div>
    <section class="cs-card"><header class="cs-section-heading"><h2><i class="fa-solid fa-trophy" aria-hidden="true"></i> <?php echo Copy::html('Winner history'); ?></h2><span class="cs-badge"><?php echo Copy::html('Verified victories'); ?></span></header>
        <?php if (!$csHistory): ?><p class="cs-empty"><?php echo Copy::html('No verified victories recorded yet.'); ?></p><?php else: ?><div class="cs-table-wrap"><table class="cs-table"><thead><tr><th><?php echo Copy::html('Date'); ?></th><th><?php echo Copy::html('Guild'); ?></th><th><?php echo Copy::html('Guild Master'); ?></th><th><?php echo Copy::html('Result'); ?></th></tr></thead><tbody><?php foreach ($csHistory as $victory): ?><tr><td><?php echo Copy::escape($victory['event_label'] ?? Copy::date($victory['ended_at'] ?? $victory['end_ts'] ?? $victory['verified_at'] ?? null,$csTimezone)); ?></td><td><?php echo $csGuildLink((string)($victory['guild_name'] ?? $victory['winner_guild'] ?? '')); ?></td><td><?php echo Copy::escape($victory['master_name'] ?? $victory['winner_master'] ?? '—'); ?></td><td><?php echo Copy::html(!empty($victory['verified']) || ($victory['state'] ?? '') === 'verified' ? 'Verified' : 'Pending verification'); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
        <?php $csHistoryPage=(int)($siegeView['history']['page']??1);$csHistoryPages=(int)($siegeView['history']['pages']??1); if($csHistoryPages>1): ?><nav class="cs-history-pages" aria-label="<?php echo Copy::html('Winner history'); ?>"><?php if($csHistoryPage>1): ?><a class="cs-button" href="<?php echo Copy::escape(__BASE_URL__.'rankings/castlesiege/?siege_page='.($csHistoryPage-1)); ?>"><?php echo Copy::html('Previous'); ?></a><?php endif; ?><span><?php echo Copy::html('Page').' '.$csHistoryPage.' / '.$csHistoryPages; ?></span><?php if($csHistoryPage<$csHistoryPages): ?><a class="cs-button" href="<?php echo Copy::escape(__BASE_URL__.'rankings/castlesiege/?siege_page='.($csHistoryPage+1)); ?>"><?php echo Copy::html('Next'); ?></a><?php endif; ?></nav><?php endif; ?>
        <?php if (!empty($siegeView['statistics'])): ?><div class="cs-statistics" aria-label="<?php echo Copy::html('Statistics'); ?>"><?php foreach ($siegeView['statistics'] as $statKey=>$stat): if (is_array($stat)): ?><div><strong><?php echo number_format((int)($stat['value'] ?? $stat['victories'] ?? $stat['wins'] ?? 0)); ?></strong><span><?php echo Copy::escape($stat['label'] ?? $stat['guild_name'] ?? $statKey); ?> · <?php echo Copy::html('Victories'); ?></span></div><?php elseif (is_numeric($stat)): ?><div><strong><?php echo number_format((int)$stat); ?></strong><span><?php echo Copy::html(ucwords(str_replace('_',' ',(string)$statKey))); ?></span></div><?php endif; endforeach; ?></div><?php endif; ?>
    </section>
    <section class="cs-card"><header class="cs-section-heading"><h2><i class="fa-solid fa-gift" aria-hidden="true"></i> <?php echo Copy::html('Rewards and benefits'); ?></h2></header>
        <p><?php echo Copy::html('Website prizes are optional extras. One reward per account in the winning primary guild, using the pre-battle membership snapshot. The Guild Master reward takes priority over member characters on the same account. Allies are excluded; membership does not prove battle attendance.'); ?></p>
        <?php if (empty($csRewards['enabled'])): ?><p class="cs-notice"><?php echo Copy::html('Rewards are disabled.'); ?></p><?php endif; ?>
        <div class="cs-reward-grid"><?php foreach (['member'=>'Member reward','master'=>'Guild Master reward'] as $rewardRole=>$rewardTitle): ?><article class="cs-reward"><h3><?php echo Copy::html($rewardTitle); ?></h3><?php $roleRewards = (array)($csRewards[$rewardRole] ?? []); if (!$roleRewards): ?><p class="cs-muted"><?php echo Copy::html('No configured reward'); ?></p><?php else: ?><ul><?php foreach ($roleRewards as $reward): if (is_array($reward)): ?><li><i class="fa-solid fa-check" aria-hidden="true"></i> <?php echo Copy::escape(Copy::rewardLabel($reward)); ?></li><?php endif; endforeach; ?></ul><?php endif; ?></article><?php endforeach; ?></div>
        <p class="cs-muted"><?php echo Copy::html('Rewards are available only after the real result and winning roster have been verified.'); ?></p><a class="cs-button" href="<?php echo Copy::escape(__BASE_URL__.'usercp/guilds/?tab=castlesiege'); ?>"><i class="fa-solid fa-gift" aria-hidden="true"></i> <?php echo Copy::html('Claim rewards in your guild panel'); ?></a>
        <?php if (!empty($siegeView['benefits'])): ?><div class="cs-copy"><h3><?php echo Copy::html('Benefits'); ?></h3><p><?php echo nl2br(Copy::escape($siegeView['benefits'])); ?></p></div><?php endif; ?>
    </section>
    <?php foreach (['rules'=>'Rules','message'=>'Message'] as $copyKey=>$copyTitle): if (!empty($siegeView[$copyKey])): ?><section class="cs-card cs-copy"><h2><?php echo Copy::html($copyTitle); ?></h2><p><?php echo nl2br(Copy::escape($siegeView[$copyKey])); ?></p></section><?php endif; endforeach; ?>
</div>
