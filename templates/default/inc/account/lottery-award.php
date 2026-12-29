<?php
/** Prepared award card shared by claimable rewards and collapsed history. */
if(!defined('access'))exit;
$pending=$award['claimed_at']===null&&!$award['expired'];
$awardState=$award['claimed_at']!==null?'claimed':($award['expired']?'expired':'pending');
$requiresCharacter=false;foreach($award['rewards'] as $reward)if(($reward['owner_type']??'')==='character')$requiresCharacter=true;
?>
<article class="lottery-card lottery-award lottery-award-<?php echo $awardState; ?>">
    <div class="lottery-award-content">
    <div class="lottery-award-heading"><span class="lottery-winner-emblem" aria-hidden="true"><i class="fa-solid fa-trophy"></i></span><div><small><?php echo $le($lt('place')); ?> #<?php echo (int)$award['place']; ?></small><h4 class="lottery-card-title"><?php echo $le($award['prize_label']); ?></h4><p><?php echo $le($award['lottery_title']); ?></p></div></div>
    <span class="lottery-badge lottery-badge-<?php echo $awardState; ?>"><i class="fa-solid <?php echo $pending?'fa-gift':($awardState==='claimed'?'fa-circle-check':'fa-hourglass-end'); ?>" aria-hidden="true"></i><?php echo $le($lt($awardState)); ?></span>
    <ul class="lottery-reward-list lottery-award-rewards"><?php foreach($award['rewards'] as $reward): ?><li><i class="fa-solid <?php echo $reward['type']==='vip'?'fa-crown':'fa-coins'; ?>" aria-hidden="true"></i><?php echo $le(\WebEngine\Backend\Lottery\Rules::rewardLabel($reward)); ?></li><?php endforeach; ?></ul>
    <?php if($award['admin_message']!==''):$personalMessage=strtr($award['admin_message'],['{account}'=>$dashboard['username'],'{lottery}'=>$award['lottery_title'],'{prize}'=>$award['prize_label'],'{place}'=>(string)$award['place']]); ?>
    <div class="lottery-message"><strong><i class="fa-regular fa-comment-dots" aria-hidden="true"></i><?php echo $le($lt('message')); ?></strong><p><?php echo nl2br($le($personalMessage)); ?></p><small><?php echo $le($lt('winnerMessage')); ?></small></div>
    <?php endif; ?>
    </div>
    <?php if($pending): ?>
    <div class="lottery-card-footer">
        <div class="lottery-claim-deadline"><i class="fa-regular fa-clock" aria-hidden="true"></i><div><?php if($award['expires_at']): ?><span data-lottery-until="<?php echo (int)$award['expires_at']; ?>" data-lottery-ended="<?php echo $le($lt('expired')); ?>"><?php echo $le($lt('remaining')); ?></span><small><?php echo $le($lt('expiry').' '.$ld($award['expires_at'])); ?></small><?php else: ?><span><?php echo $le($lt('noExpiry')); ?></span><?php endif; ?></div></div>
        <form method="post" action="<?php echo $le(__BASE_URL__.'lottery/'); ?>" class="lottery-action"><?php echo csrf_field(); ?><input type="hidden" name="lottery_action" value="claim"><input type="hidden" name="lottery_id" value="<?php echo (int)$award['id']; ?>">
            <?php if($requiresCharacter): ?><label for="lottery-character-<?php echo (int)$award['id']; ?>"><?php echo $le($lt('character')); ?></label><select name="character" id="lottery-character-<?php echo (int)$award['id']; ?>" required><option value=""><?php echo $le($lt('select')); ?></option><?php foreach($lotteryCharacters as $character): ?><option value="<?php echo $le($character['Name']); ?>"><?php echo $le($character['Name']); ?></option><?php endforeach; ?></select><?php endif; ?>
            <button type="submit" class="btn btn-primary lottery-button lottery-button-claim"><i class="fa-solid fa-gift" aria-hidden="true"></i><?php echo $le($lt('claim')); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button><small class="lottery-offline"><i class="fa-solid fa-plug-circle-xmark" aria-hidden="true"></i><?php echo $le($lt('offline')); ?></small>
        </form>
    </div>
    <?php endif; ?>
</article>
