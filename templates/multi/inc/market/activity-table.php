<?php
if(!defined('access'))exit;
$marketSellAction=strpos((string)$marketUrl,'?')!==false?$marketUrl.'&market_tab=sell':$marketUrl.'?tab=sell';
?>
<section class="cp-market-activity">
 <header><h5><?php echo $esc($tr($marketTableTitle)); ?></h5><span><?php echo count($marketEntries); ?></span></header>
 <?php if(!$marketEntries): ?>
 <p class="cp-market-empty"><?php echo $esc($tr($marketTableEmpty)); ?></p>
 <?php else: ?>
 <div class="cp-market-table"><table class="table"><thead><tr><th><?php echo $esc($tr('Character')); ?></th><th><?php echo $esc($tr('Price')); ?></th><th><?php echo $esc($tr('Status')); ?></th><?php if($marketCanWithdraw): ?><th><?php echo $esc($tr('Actions')); ?></th><?php endif; ?></tr></thead><tbody>
 <?php foreach($marketEntries as $entry): ?>
 <tr><td><strong><?php if($entry['state']==='listed'): ?><a href="<?php echo $esc(__BASE_URL__.'profile/player/req/'.urlencode($entry['character_name']).'/'); ?>"><?php echo $esc($entry['character_name']); ?></a><?php else: echo $esc($entry['character_name']); endif; ?></strong></td><td><?php echo number_format((int)$entry['price']); ?> <small><?php echo $esc($entry['currency_title']); ?></small></td><td><span class="cp-market-status cp-market-status-<?php echo $esc($entry['state']); ?>"><?php echo $esc($tr(ucfirst($entry['state']))); ?></span></td><?php if($marketCanWithdraw): ?><td><form method="post" action="<?php echo $esc($marketSellAction); ?>"><?php $marketForm('cancel',(int)$entry['id'],'sell'); ?><button class="btn btn-danger cp-market-withdraw btn-sm" type="submit"><?php echo $esc($tr('Withdraw listing')); ?></button></form></td><?php endif; ?></tr>
 <?php endforeach; ?>
 </tbody></table></div>
 <?php endif; ?>
</section>
