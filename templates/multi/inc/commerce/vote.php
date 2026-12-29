<?php
if(!defined('access'))exit;

$voteTabsLabels=\WebEngine\Backend\Localization\Catalog::runtime()->group('vote-tabs');
$voteTab=isset($voteTab)&&in_array($voteTab,['voting','sharing','exchanging','discord'],true)?$voteTab:'voting';
$voteTabsLabels['discord']='Discord';
$voteTabs=\WebEngine\Backend\PublicSite\Presentation::instance()->commerce()['vote_tabs']??[];
if(empty($socialView['enabled']))unset($voteTabs['sharing']);
if(empty($discordView['enabled']))unset($voteTabs['discord']);
if(!isset($voteTabs[$voteTab]))$voteTab='voting';
?>
<div class="commerce-page commerce-vote" data-vote-tabs data-active-tab="<?php echo $e($voteTab); ?>">
<header class="commerce-hero commerce-hero-vote">
    <div class="commerce-hero-art" aria-hidden="true"></div>
    <div class="commerce-hero-content"><span class="commerce-eyebrow"><i class="fa-solid fa-star" aria-hidden="true"></i> <?php echo $e($t('voteKicker')); ?></span><h1><?php echo $e($shopTitle); ?></h1><p><?php echo $e($t('voteText')); ?></p>
        <div class="commerce-hero-links"><a href="<?php echo $e(__BASE_URL__.'usercp/voteshop/?tab=voting#commerce-vote-sites'); ?>"><?php echo $e($t('earn')); ?> <i class="fa-solid fa-arrow-down" aria-hidden="true"></i></a><a href="<?php echo $e(__BASE_URL__.'usercp/voteshop/?tab='.$voteTab.'#'.($voteTab==='discord'?'commerce-discord-link':($voteTab==='exchanging'?'commerce-exchange-history':($voteTab==='sharing'?'commerce-social-shares':'commerce-history')))); ?>" data-vote-history-link><?php echo $e($t('viewHistory')); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
    </div><div class="commerce-hero-mark" aria-hidden="true"><i class="fa-solid fa-check-to-slot"></i></div>
</header>
<?php require __DIR__.'/status.php'; ?>
<nav class="commerce-vote-tabs" id="commerce-vote-tabs" role="tablist" aria-label="<?php echo $e($voteTabsLabels['label']); ?>">
    <?php foreach($voteTabs as $tab=>$icon): ?>
    <a id="commerce-tab-link-<?php echo $tab; ?>" class="commerce-vote-tab" role="tab" href="<?php echo $e(__BASE_URL__.'usercp/voteshop/?tab='.$tab.'#commerce-vote-tabs'); ?>" aria-controls="commerce-tab-<?php echo $tab; ?>" aria-selected="<?php echo $voteTab===$tab?'true':'false'; ?>" tabindex="<?php echo $voteTab===$tab?'0':'-1'; ?>" data-vote-tab="<?php echo $tab; ?>"><i class="<?php echo $tab==='discord'?$icon:'fa-solid '.$icon; ?>" aria-hidden="true"></i><span><?php echo $e($voteTabsLabels[$tab]); ?></span></a>
    <?php endforeach; ?>
</nav>
<div id="commerce-tab-voting" class="commerce-vote-panel" role="tabpanel" aria-labelledby="commerce-tab-link-voting" tabindex="0" data-vote-panel="voting"<?php echo $voteTab!=='voting'?' hidden':''; ?>>
<section class="commerce-vote-sites" id="commerce-vote-sites" aria-labelledby="commerce-vote-heading">
    <div class="commerce-section-heading"><div><h2 id="commerce-vote-heading"><?php echo $e($t('sites')); ?></h2><p><?php echo $e($t('sitesHint')); ?></p></div><a class="commerce-refresh" href="<?php echo $e(__BASE_URL__.'usercp/voteshop/?tab=voting'); ?>"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i><?php echo $e($t('refresh')); ?></a></div>
    <div class="commerce-sites-grid">
    <?php foreach($voteSites as $index=>$site):$left=max(0,(int)$site['cooldown_left']);$minutes=(int)ceil($left/60); ?>
        <article class="commerce-site <?php echo $left?'commerce-site-wait':'commerce-site-ready'; ?>"><div class="commerce-site-top"><span class="commerce-site-number"><?php echo str_pad((string)($index+1),2,'0',STR_PAD_LEFT); ?></span><span class="commerce-state"><i class="fa-solid <?php echo $left?'fa-hourglass-half':'fa-circle-check'; ?>" aria-hidden="true"></i><?php echo $e($t($left?'cooldown':'ready')); ?></span></div><h3><?php echo $e($site['title']); ?></h3><div class="commerce-site-points"><i class="fa-solid fa-star" aria-hidden="true"></i>+<?php echo (int)$site['points']; ?><span><?php echo $e($pointsName); ?></span></div><p><?php echo $left?$e($t('nextVote').' '.intdiv($minutes,60).'h '.($minutes%60).'m'):$e($t('cycle').' · '.$site['cooldown_hours'].' '.$t('hours')); ?></p>
        <?php if($left): ?><button class="commerce-site-button" type="button" disabled><i class="fa-solid fa-clock" aria-hidden="true"></i><?php echo $e($t('cooldown')); ?></button><?php else: ?>
        <form action="<?php echo $e(__BASE_URL__.'usercp/voteshop/?tab=voting'); ?>" method="post"><?php echo csrf_field(); ?><input type="hidden" name="vote_site" value="<?php echo (int)$site['id']; ?>"><button class="commerce-site-button" type="submit" name="submit_vote" value="submit"><?php echo $e($t('vote')); ?><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></button></form>
        <?php endif; ?></article>
    <?php endforeach; ?>
    <?php if(!$voteSites): ?><p class="commerce-empty"><?php echo $e($t('noSites')); ?></p><?php endif; ?>
    </div>
</section>
<details class="commerce-vote-history" id="commerce-history"><summary><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><?php echo $e($t('votes')); ?><span><?php echo count($votesLog); ?></span></summary>
    <div class="commerce-table-wrap"><table class="commerce-table"><thead><tr><th><?php echo $e($t('site')); ?></th><th><?php echo $e($t('points')); ?></th><th><?php echo $e($t('date')); ?></th></tr></thead><tbody>
    <?php foreach($votesLog as $item): ?><tr><td><?php echo $e($item['site_title']?:('Site #'.(int)$item['vote_site'])); ?></td><td class="commerce-earned">+<?php echo (int)$item['points']; ?></td><td><?php echo $e($viewDate($item['created_at'])); ?></td></tr><?php endforeach; ?>
    <?php if(!$votesLog): ?><tr><td colspan="3"><?php echo $e($t('noHistory')); ?></td></tr><?php endif; ?>
    </tbody></table></div>
</details>
</div>
<?php if(isset($voteTabs['sharing'])): ?>
<div id="commerce-tab-sharing" class="commerce-vote-panel" role="tabpanel" aria-labelledby="commerce-tab-link-sharing" tabindex="0" data-vote-panel="sharing"<?php echo $voteTab!=='sharing'?' hidden':''; ?>>
<?php if(!empty($socialView['enabled'])||!empty($socialView['unavailable'])):require __DIR__.'/social-shares.php';else: ?><p class="commerce-empty"><?php echo $e($voteTabsLabels['sharingDisabled']); ?></p><?php endif; ?>
</div>
<?php endif; ?>
<div id="commerce-tab-exchanging" class="commerce-vote-panel" role="tabpanel" aria-labelledby="commerce-tab-link-exchanging" tabindex="0" data-vote-panel="exchanging"<?php echo $voteTab!=='exchanging'?' hidden':''; ?>>
<?php if($vips||$coins): ?>
<form action="<?php echo $e(__BASE_URL__.'usercp/voteshop/?tab=exchanging'); ?>" method="post" class="commerce-form" data-commerce-form data-config="<?php echo $e(json_encode($shopClient,JSON_INVALID_UTF8_SUBSTITUTE)); ?>">
    <?php echo csrf_field(); ?><input type="hidden" name="quantity" value="1"><input type="hidden" name="vip_days" value="<?php echo $defaultDays; ?>">
    <div class="commerce-layout"><section id="commerce-packages" class="commerce-catalog"><?php require __DIR__.'/catalog.php'; ?></section><?php require __DIR__.'/summary.php'; ?></div>
</form>
<?php else: ?><p class="commerce-empty"><?php echo $e($t('noRewards')); ?></p><?php endif; ?>
<details class="commerce-vote-history" id="commerce-exchange-history"><summary><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><?php echo $e($t('redemptions')); ?><span><?php echo count($redemptions); ?></span></summary>
    <div class="commerce-table-wrap"><table class="commerce-table"><thead><tr><th><?php echo $e($t('product')); ?></th><th><?php echo $e($t('points')); ?></th><th><?php echo $e($t('date')); ?></th></tr></thead><tbody>
    <?php foreach($redemptions as $item): ?><tr><td><?php echo $e($displayProductName($item['reward_name'])); ?></td><td>−<?php echo (int)$item['points_spent']; ?></td><td><?php echo $e($viewDate($item['created_at'])); ?></td></tr><?php endforeach; ?>
    <?php if(!$redemptions): ?><tr><td colspan="3"><?php echo $e($t('noHistory')); ?></td></tr><?php endif; ?>
    </tbody></table></div>
</details>
</div>
<?php if(isset($voteTabs['discord'])): ?>
<div id="commerce-tab-discord" class="commerce-vote-panel" role="tabpanel" aria-labelledby="commerce-tab-link-discord" tabindex="0" data-vote-panel="discord"<?php echo $voteTab!=='discord'?' hidden':''; ?>>
<?php require __DIR__.'/discord-link.php'; ?>
</div>
<?php endif; ?>
</div>
