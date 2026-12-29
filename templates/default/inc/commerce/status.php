<?php if(!defined('access'))exit;
$activeVip=is_array($myVipStatus)&&!empty($myVipStatus['active']);
$currentLevel=$activeVip?(int)$myVipStatus['level']:0;
?>
<div class="commerce-wallet" aria-label="<?php echo $e($t('wallet')); ?>">
    <?php if($shopMode==='vote'): ?>
    <div class="commerce-wallet-item commerce-points"><i class="fa-solid fa-star" aria-hidden="true"></i><span><small><?php echo $e($pointsName); ?></small><strong><?php echo number_format((int)$pointsBalance); ?></strong></span></div>
    <?php endif; ?>
    <div class="commerce-wallet-item commerce-wallet-vip commerce-tier-<?php echo $currentLevel; ?>"><i class="fa-solid fa-crown" aria-hidden="true"></i><span><small><?php echo $e($t('activeVip')); ?></small><strong><?php echo $e($vipNames[$currentLevel]??$t('noVip')); ?></strong><?php if($activeVip&&!empty($myVipStatus['expire'])): ?><em><?php echo $e($t('expires').' '.$viewDate($myVipStatus['expire'])); ?></em><?php endif; ?></span></div>
    <?php foreach($myCurrencyLabels ?? [] as $key=>$name): ?>
    <?php if($shopMode==='vote' && $key===($pointsReference??''))continue; ?>
    <div class="commerce-wallet-item"><i class="fa-solid <?php echo $coinIcons[$key] ?? 'fa-coins'; ?>" aria-hidden="true"></i><span><small><?php echo $e($name); ?></small><strong><?php echo isset($myBalances[$key]) ? number_format((int)$myBalances[$key]) : '&mdash;'; ?></strong></span></div>
    <?php endforeach; ?>
</div>
