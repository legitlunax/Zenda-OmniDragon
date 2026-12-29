<?php
if(!defined('access'))exit;

$discordText=\WebEngine\Backend\Localization\Catalog::runtime()->group('discord');
$discordView=is_array($discordView??null)?$discordView:[];
$discordReward=max(0,(int)($discordView['reward_points']??50));
$discordLinked=!empty($discordView['linked']);
$discordUsername=(string)($discordView['discord_username']??'');
$discordDisplayName=(string)($discordView['display_name']??'');
$discordProfileUrl=(string)($discordView['profile_url']??'');
$discordProfileSafe=preg_match('/^https:\/\/discord\.com\/users\/[0-9]{17,20}$/D',$discordProfileUrl)===1;
?>
<section class="community-discord" id="commerce-discord-link" aria-labelledby="community-discord-heading">
    <div class="community-discord-heading"><span class="community-discord-icon"><i class="fa-brands fa-discord" aria-hidden="true"></i></span><div><h2 id="community-discord-heading"><?php echo $e($discordLinked?$discordText['connected']:$discordText['title']); ?></h2><p><?php echo $e($discordLinked?$discordText['linkedHint']:$discordText['intro']); ?></p></div><?php if(!$discordLinked): ?><span class="community-discord-reward"><strong>+<?php echo number_format($discordReward); ?> <?php echo $e($pointsName); ?></strong><small><?php echo $e($discordText['once']); ?></small></span><?php endif; ?></div>
    <?php if($discordLinked): ?>
    <div class="community-discord-identity"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><div><?php if($discordDisplayName!==''&&$discordDisplayName!==$discordUsername): ?><strong><?php echo $e($discordDisplayName); ?></strong><?php endif; ?><?php if($discordProfileSafe): ?><a href="<?php echo $e($discordProfileUrl); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo $e($discordText['profile']); ?>">@<?php echo $e($discordUsername); ?><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a><?php else: ?><span>@<?php echo $e($discordUsername); ?></span><?php endif; ?></div></div>
    <dl class="community-discord-facts"><?php if((int)($discordView['awarded_points']??0)>0): ?><div><dt><?php echo $e($discordText['earned']); ?></dt><dd><?php echo number_format((int)$discordView['awarded_points']); ?> <?php echo $e($discordView['awarded_currency_name']??$t('points')); ?></dd></div><?php endif; ?><?php if(!empty($discordView['linked_at'])): ?><div><dt><?php echo $e($discordText['date']); ?></dt><dd><?php echo $e($viewDate($discordView['linked_at'])); ?></dd></div><?php endif; ?></dl>
    <p class="community-discord-notice"><?php echo $e($discordText['permanent']); ?></p>
    <?php elseif(empty($discordView['enabled'])||empty($discordView['configured'])||!empty($discordView['unavailable'])): ?>
    <p class="commerce-empty" role="status"><?php echo $e($discordText['unavailable']); ?></p>
    <?php else: ?>
    <p class="community-discord-notice" id="community-discord-permanent"><?php echo $e($discordText['permanent']); ?></p>
    <form action="<?php echo $e(__BASE_URL__.'usercp/voteshop/?tab=discord'); ?>" method="post" class="community-discord-form">
        <?php echo csrf_field(); ?><label class="community-discord-confirm"><input type="checkbox" name="confirm_permanent" value="1" required aria-describedby="community-discord-permanent"><span><?php echo $e($discordText['confirm']); ?></span></label>
        <button type="submit" name="submit_discord_link" value="1" class="commerce-cta"><i class="fa-brands fa-discord" aria-hidden="true"></i><?php echo $e($discordText['connect']); ?><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></button>
    </form>
    <?php endif; ?>
</section>
