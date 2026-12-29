<?php if(!defined('access'))exit; ?>
<section class="commerce-history" id="commerce-history" aria-labelledby="commerce-history-heading">
<div class="commerce-section-heading"><div><span class="commerce-eyebrow"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i> <?php echo $e($t('history')); ?></span><h2 id="commerce-history-heading"><?php echo $e($t($shopMode==='store'?'orderHistory':'history')); ?></h2></div></div>
<?php if($shopMode==='store'): ?>
    <?php if(!$orders): ?><div class="commerce-empty"><i class="fa-solid fa-receipt" aria-hidden="true"></i><p><?php echo $e($t('noHistory')); ?></p></div><?php else: ?>
    <div class="commerce-table-wrap"><table class="commerce-table"><thead><tr><th><?php echo $e($t('product')); ?></th><th><?php echo $e($t('total')); ?></th><th><?php echo $e($t('method')); ?></th><th><?php echo $e($t('status')); ?></th><th><?php echo $e($t('date')); ?></th><th><span class="sr-only"><?php echo $e($t('resume')); ?></span></th></tr></thead><tbody>
    <?php foreach($orders as $item):$status=in_array($item['status'],['pending','processing','paid','sandbox_paid','failed','refunded','refund_review','error'],true)?$item['status']:'error'; ?>
    <tr><td><strong><?php echo $e($displayProductName($item['product_name'],$item['credits_type']??null)); ?></strong></td><td><?php echo $e($commercePrice($item['price'],$item['currency'])); ?></td><td><span class="commerce-history-method"><i class="<?php echo $gatewayIcons[$item['gateway']]??'fa-solid fa-credit-card'; ?>" aria-hidden="true"></i><?php echo $e($gateways[$item['gateway']]??ucfirst($item['gateway'])); ?></span></td><td><span class="commerce-badge commerce-badge-<?php echo $status==='refund_review'?'refunded':$status; ?>"><?php echo $e($t($status)); ?></span></td><td><?php echo $e($viewDate($item['created_at'])); ?></td><td><?php if($status==='pending'&&!(int)$item['delivered']): ?><a class="commerce-resume" href="<?php echo __BASE_URL__.'usercp/vipshop/pay/'.rawurlencode($item['order_token']).'/'; ?>"><?php echo $e($t('resume')); ?> <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
<?php else: ?>
    <?php if(!$votesLog&&!$redemptions): ?><div class="commerce-empty"><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><p><?php echo $e($t('noHistory')); ?></p></div><?php else: ?>
    <div class="commerce-activity-grid">
    <section><h3><i class="fa-solid fa-check-to-slot" aria-hidden="true"></i><?php echo $e($t('votes')); ?></h3><div class="commerce-table-wrap"><table class="commerce-table"><thead><tr><th><?php echo $e($t('site')); ?></th><th><?php echo $e($t('points')); ?></th><th><?php echo $e($t('date')); ?></th></tr></thead><tbody>
    <?php foreach($votesLog as $item): ?><tr><td><?php echo $e($item['site_title']?:('Site #'.(int)$item['vote_site'])); ?></td><td class="commerce-earned">+<?php echo (int)$item['points']; ?> <?php echo $e($item['credit_name']??$t('points')); ?></td><td><?php echo $e($viewDate($item['created_at'])); ?></td></tr><?php endforeach; ?>
    <?php if(!$votesLog): ?><tr><td colspan="3"><?php echo $e($t('noHistory')); ?></td></tr><?php endif; ?>
    </tbody></table></div></section>
    <section><h3><i class="fa-solid fa-gift" aria-hidden="true"></i><?php echo $e($t('redemptions')); ?></h3><div class="commerce-table-wrap"><table class="commerce-table"><thead><tr><th><?php echo $e($t('product')); ?></th><th><?php echo $e($t('points')); ?></th><th><?php echo $e($t('date')); ?></th></tr></thead><tbody>
    <?php foreach($redemptions as $item): ?><tr><td><?php echo $e($displayProductName($item['reward_name'])); ?></td><td>−<?php echo (int)$item['points_spent']; ?> <?php echo $e($item['credit_name']??$t('points')); ?></td><td><?php echo $e($viewDate($item['created_at'])); ?></td></tr><?php endforeach; ?>
    <?php if(!$redemptions): ?><tr><td colspan="3"><?php echo $e($t('noHistory')); ?></td></tr><?php endif; ?>
    </tbody></table></div></section></div>
    <?php endif; ?>
<?php endif; ?>
</section>
