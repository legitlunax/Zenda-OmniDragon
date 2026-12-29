<?php
if (!defined('access') || !isLoggedIn()) return;
use WebEngine\Backend\CastleSiege\Copy;
try {
    if (!$siegeModuleEnabled) throw new DomainException(Copy::text('The Castle Siege module is disabled.'));
    $guildSiegeView = backend()->services()->get('castle.siege')->guildView((int)$_SESSION['userid'],(string)$_SESSION['username'],$character);
    $guildSiegeTimezone = (string)($guildSiegeView['timezone'] ?? $siegeSettings['timezone'] ?? 'UTC');
    $guildSiegeRegistration = (array)($guildSiegeView['registration'] ?? []);
    echo '<section class="wg-card cs-guild-heading"><span class="wg-eyebrow">CASTLE SIEGE</span><h3>'.Copy::html('Your Castle Siege rewards').'</h3><p>'.Copy::html('Claims belong to your account and retain their identity when a character is renamed.').'</p><a class="wg-link" href="'.Copy::escape(__BASE_URL__.'rankings/castlesiege/').'">'.Copy::html('View Castle Siege').' <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></section>';
    if (empty($guildSiegeView['ready'])) echo '<p class="wg-notice">'.Copy::html('Castle information is temporarily unavailable.').'</p>';
    echo '<section class="wg-card"><h3>'.Copy::html('In-game registration').'</h3><p>'.Copy::html('The alliance leader registers with the Guardsman NPC in the game.').'</p></section>';
    if($guildSiegeRegistration['enabled']??true){
    echo '<section class="wg-card"><h3><i class="fa-solid fa-flag" aria-hidden="true"></i> '.Copy::html('Website registration request').'</h3><p class="wg-muted">'.Copy::html('This optional request is for website staff only.').' '.Copy::html('Approval on the website does not register your guild inside the game.').' '.Copy::html('Your guild must complete the native registration in the game.').'</p>';
    if (!empty($guildSiegeRegistration['status'])) echo '<p class="wg-badge">'.Copy::escape($guildSiegeRegistration['status']).'</p>';
    if (!empty($guildSiegeRegistration['can_register'])) {
        $form('siege_register',$gid);
        echo '<button type="submit">'.Copy::html('Send registration request').'</button></form>';
    } elseif (!empty($guildSiegeRegistration['reason'])) echo '<p class="wg-muted">'.Copy::escape(Copy::text($guildSiegeRegistration['reason'])).'</p>';
    echo '</section>';
    }
    echo '<section class="wg-card"><h3><i class="fa-solid fa-gift" aria-hidden="true"></i> '.Copy::html('Rewards and benefits').'</h3><p class="wg-muted">'.Copy::html('Website prizes are optional extras. One reward per account in the winning primary guild, using the pre-battle membership snapshot. The Guild Master reward takes priority over member characters on the same account. Allies are excluded; membership does not prove battle attendance.').'</p>';
    $guildSiegeAwards = (array)($guildSiegeView['awards'] ?? []);
    if (!$guildSiegeAwards) echo '<p class="wg-empty">'.Copy::html('No rewards available for your account.').'</p>';
    foreach ($guildSiegeAwards as $award) {
        if (!is_array($award)) continue;
        $awardStatus = (string)($award['status'] ?? (!empty($award['claimed_at']) ? 'claimed' : 'pending'));
        if($awardStatus === 'available') $awardStatus = !empty($award['expires_at']) && (int)$award['expires_at'] < time() ? 'expired' : 'pending';
        $claimable = array_key_exists('claimable',$award) ? (bool)$award['claimable'] : ($awardStatus === 'pending' && !empty($guildSiegeView['ready']) && !empty($guildSiegeView['rewards_enabled']));
        echo '<article class="cs-guild-award"><header><div><strong>'.Copy::escape($award['event_label'] ?? 'Castle Siege').'</strong><p class="wg-muted">'.Copy::escape($award['guild_name'] ?? '').' · '.Copy::html(($award['role'] ?? '') === 'master' ? 'Guild Master reward' : 'Member reward').'</p></div><span class="wg-badge">'.Copy::html(ucfirst($awardStatus)).'</span></header><ul>';
        foreach ((array)($award['rewards'] ?? []) as $reward) if (is_array($reward)) echo '<li>'.Copy::escape(Copy::rewardLabel($reward)).'</li>';
        echo '</ul>';
        if (!empty($award['expires_at'])) echo '<p class="wg-muted">'.Copy::html('Claim expires').': '.Copy::escape(Copy::date($award['expires_at'],$guildSiegeTimezone)).'</p>';
        if (!empty($award['claimed_at'])) echo '<p class="wg-muted">'.Copy::html('Claimed').': '.Copy::escape(Copy::date($award['claimed_at'],$guildSiegeTimezone)).'</p>';
        if ($claimable) {
            $form('siege_claim',$gid,['award_id'=>(int)$award['id']]);
            echo '<button type="submit">'.Copy::html('Claim').'</button></form>';
        }
        echo '</article>';
    }
    echo '</section>';
    if (!empty($guildSiegeView['message'])) echo '<p class="wg-notice">'.Copy::escape($guildSiegeView['message']).'</p>';
} catch (DomainException $error) {
    echo '<div class="wg-alert" role="alert">'.Copy::escape($error->getMessage()).'</div>';
} catch (Throwable $error) {
    $reference = \WebEngine\Backend\Support\ErrorHandler::report($error,'castle.siege','guild-view','CASTLE_SIEGE_GUILD_VIEW_FAILED');
    echo '<div class="wg-alert" role="alert">'.Copy::html('Castle information is temporarily unavailable.').' '.Copy::html('Reference').': '.Copy::escape($reference).'</div>';
}
