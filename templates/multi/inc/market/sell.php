<?php
if(!defined('access'))exit;
$marketSellAction=strpos((string)$marketUrl,'?')!==false?$marketUrl.'&market_tab=sell':$marketUrl.'?tab=sell';
?>
<div class="cp-market-heading"><div><h4><?php echo $esc($tr('Sell selected character')); ?></h4><p><?php echo $esc($tr('Set your price and manage characters you have listed.')); ?></p></div></div>
<div class="cp-market-sell-workspace"><div class="cp-market-sell-editor">
  <?php if(!$current): ?><p><?php echo $esc($tr('Create a character in the game before listing one for sale.')); ?></p>
  <?php elseif($myListing): ?><p><strong><?php echo $esc($current['Name']); ?></strong> · <?php echo number_format((int)$myListing['price']).' '.$esc($myListing['currency_title']); ?></p><p><?php echo $esc($tr('You receive')).' '.number_format((int)$myListing['seller_amount']).' '.$esc($myListing['currency_title']); ?> (<?php echo (int)$myListing['commission_percent']; ?>% <?php echo $esc($tr('commission')); ?>)</p><form method="post" action="<?php echo $esc($marketSellAction); ?>"><?php $marketForm('cancel',(int)$myListing['id'],'sell'); ?><button class="btn btn-danger cp-market-withdraw" type="submit"><?php echo $esc($tr('Withdraw listing')); ?></button></form>
  <?php else: ?>
   <p><?php echo $esc($tr('Selected character')).': <strong>'.$esc($current['Name']).'</strong>'; ?></p>
   <div class="cp-market-requirements"><?php foreach(['precio_level'=>'Required level','precio_reset'=>'Required resets','precio_mreset'=>'Required grand resets','precio_min'=>'Minimum price'] as $key=>$label): ?><span><?php echo $esc($tr($label)); ?> <b><?php echo number_format((int)($marketConfig[$key]??0)); ?></b></span><?php endforeach; ?></div>
   <form method="post" action="<?php echo $esc($marketSellAction); ?>"><?php $marketForm('list',null,'sell'); ?><label><?php echo $esc($tr('Sale price')).' ('.$esc($marketCurrency['title']).')'; ?><input class="form-control" type="number" name="price" min="<?php echo max(1,(int)($marketConfig['precio_min']??1)); ?>" max="<?php echo min(2000000000,(int)$marketCurrency['maximum']); ?>" step="1" required></label><p><?php echo !empty($marketConfig['comission'])?(int)$marketConfig['comission_porc']:0; ?>% <?php echo $esc($tr('commission is deducted when sold.')); ?></p><button class="btn btn-primary" type="submit"><?php echo $esc($tr('List character')); ?></button></form>
  <?php endif; ?>

</div><aside class="cp-market-sell-guide"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><h5><?php echo $esc($tr('Before you sell')); ?></h5><p><?php echo $esc($tr('Leave your guild before listing. The buyer receives the character with its current name, items and progression.')); ?></p><p><?php echo $esc($tr('A listed character is locked until sold or withdrawn.')); ?></p></aside></div>
<?php $marketEntries=$marketActiveListings;$marketTableTitle='Active listings';$marketTableEmpty='You have no active listings.';$marketCanWithdraw=true;require __DIR__.'/activity-table.php'; ?>
