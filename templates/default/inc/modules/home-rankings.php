<?php
if (!defined('access')) exit;
require_once dirname(__DIR__, 4).'/includes/backend/src/PublicSite/Copy.php';
$rankingCopy = \WebEngine\Backend\PublicSite\Copy::get('home-rankings',$homeLocale);
$rankingGroups = $homeRankingData['groups'] ?? [];
$rankingLimit = max(1, (int)($homeRankingData['limit'] ?? 10));
$rankingProfiles = (bool)config('player_profiles',true);
$rankingGuildProfiles = (bool)config('guild_profiles',true);
?>
<section class="gb-home-card gb-rankings-card" data-home-rankings data-groups="<?php echo count($rankingGroups); ?>">
    <header>
        <h2><i class="fa-solid fa-ranking-star" aria-hidden="true"></i><?php echo $he($rankingCopy['title']); ?></h2>
        <?php if(count($rankingGroups) > 1): ?>
        <nav class="gb-rankings-pager" aria-label="<?php echo $he($rankingCopy['title']); ?>">
            <button type="button" data-ranking-prev aria-label="<?php echo $he($rankingCopy['previous']); ?>"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
            <span role="status" aria-live="polite"><b data-ranking-page>1</b> / <?php echo count($rankingGroups); ?></span>
            <button type="button" data-ranking-next aria-label="<?php echo $he($rankingCopy['next']); ?>"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
        </nav>
        <?php endif; ?>
    </header>
    <?php if(!$rankingGroups): ?>
    <p class="gb-empty"><?php echo $he($rankingCopy['empty']); ?></p>
    <?php endif; ?>
    <?php foreach($rankingGroups as $groupIndex => $group): ?>
    <div class="gb-ranking-group" data-ranking-group="<?php echo $he($group['key']); ?>"<?php echo $groupIndex ? ' hidden' : ''; ?>>
        <h3><span><?php echo $he($group['title']); ?></span><a href="<?php echo $he(__BASE_URL__.$group['route']); ?>"><?php echo $he($rankingCopy['open']); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></h3>
        <ol class="gb-ranking-list" tabindex="0" aria-label="<?php echo $he($group['title']); ?>">
            <?php foreach($group['rows'] as $row): ?>
            <li class="gb-ranking-row gb-rank-<?php echo (int)$row['position']; ?><?php echo empty($row['values'])?' gb-ranking-identity-only':''; ?>">
                <span class="gb-ranking-position"><?php echo (int)$row['position']; ?></span>
                <?php $isGuild = ($row['kind']??'player')==='guild'; $profileEnabled = $isGuild?$rankingGuildProfiles:$rankingProfiles; ?>
                <span class="gb-ranking-identity">
                    <?php if($isGuild): ?><span class="gb-ranking-avatar gb-ranking-guild" aria-hidden="true"><?php if(!empty($row['mark'])): ?><?php echo returnGuildLogo($row['mark'],28); ?><?php else: ?><i class="fa-solid fa-shield-halved"></i><?php endif; ?></span><?php else: ?><?php echo getPlayerClassAvatar($row['class'],true,true,'gb-ranking-avatar'); ?><?php endif; ?>
                    <strong title="<?php echo $he($row['name']); ?>"><?php if($profileEnabled): ?><a href="<?php echo $he(__BASE_URL__.'profile/'.($isGuild?'guild':'player').'/req/'.rawurlencode($row['name']).'/'); ?>"><?php echo $he($row['name']); ?></a><?php else: ?><?php echo $he($row['name']); ?><?php endif; ?></strong>
                </span>
                <?php foreach($row['values'] as $metric): ?>
                <span class="gb-ranking-value" title="<?php echo $he($metric['label'].': '.$metric['value']); ?>"><b><?php echo $he($metric['value']); ?></b><small><?php echo $he($metric['label']); ?></small></span>
                <?php endforeach; ?>
            </li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?php endforeach; ?>
</section>
