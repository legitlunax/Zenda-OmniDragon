<?php
if(!defined('access'))exit;
$marketTab=$marketTab??'browse';
if(!in_array($marketTab,['browse','sell','history','guide'],true))$marketTab='browse';
$exchangeTabs=['browse'=>['Characters on Sale','fa-store',null],'sell'=>['Sell & Manage','fa-tags',count($marketActiveListings)],'history'=>['Activity','fa-clock-rotate-left',null],'guide'=>['How It Works','fa-circle-info',null]];
?>
<section class="character-exchange cp-market" aria-label="Character Market">
 <header class="exchange-hero">
  <div class="exchange-hero-copy"><span class="exchange-eyebrow"><i class="fa-solid fa-compass" aria-hidden="true"></i> THE NEXT CHAPTER STARTS HERE</span><h1>Character Market<span>Find your next legend.</span></h1><p>Explore complete characters, inspect their equipment, and choose the progression that fits your journey.</p><div class="exchange-badges"><span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Snapshot-backed listings</span><span><i class="fa-solid fa-cube" aria-hidden="true"></i> CommerceCore item inspection</span></div></div>
  <div class="exchange-hero-action"><i class="fa-solid fa-user-shield" aria-hidden="true"></i><strong>A new adventure awaits</strong><span>Ready to pass the torch?</span><a class="btn btn-primary" href="<?php echo $esc($marketUrl.'?tab=sell'); ?>">Sell My Character <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>
 </header>
 <?php if(isset($_SESSION['character_flash'])){[$type,$text]=$_SESSION['character_flash'];unset($_SESSION['character_flash']);message($type,$esc($tr($text)));} ?>
 <div class="exchange-metrics" aria-label="Market overview">
  <div><i class="fa-solid fa-users" aria-hidden="true"></i><span>On the market<strong><?php echo number_format((int)$telemetry['active']); ?> <small>characters</small></strong></span></div>
  <div><i class="fa-solid fa-chart-line" aria-hidden="true"></i><span>Trading volume · 24 hours<strong><?php if(!$telemetry['volume'])echo '0';foreach($telemetry['volume'] as $volume)echo $esc(number_format((int)$volume['total']).' '.$volume['currency_title']).' '; ?></strong></span></div>
  <div><i class="fa-solid fa-fingerprint" aria-hidden="true"></i><span>Purchase validation<strong>Inventory &amp; progression</strong></span></div>
 </div>
 <nav class="exchange-tabs" aria-label="Character Market sections">
  <?php foreach($exchangeTabs as $key=>[$label,$icon,$count]): ?><a id="exchange-tab-<?php echo $key; ?>" class="<?php echo $marketTab===$key?'is-active':''; ?>" href="<?php echo $esc($marketUrl.'?tab='.$key); ?>"<?php echo $marketTab===$key?' aria-current="page"':''; ?>><i class="fa-solid <?php echo $icon; ?>" aria-hidden="true"></i><?php echo $esc($tr($label)); ?><?php if($count!==null&&$account!==''): ?><span class="exchange-tab-count"><?php echo (int)$count; ?></span><?php endif; ?></a><?php endforeach; ?>
 </nav>
 <section class="exchange-panel" aria-labelledby="exchange-tab-<?php echo $marketTab; ?>"><?php require __DIR__.'/character-exchange/'.$marketTab.'.php'; ?></section>
 <footer class="exchange-footnote"><i class="fa-solid fa-lock" aria-hidden="true"></i> Both accounts must be offline to trade. Inventory and progression are rechecked before payment. <a href="<?php echo $esc($marketUrl.'?tab=guide'); ?>">Read the trading guide</a></footer>
 <dialog class="exchange-dialog exchange-inspection-dialog" id="exchange-inspection-dialog" aria-label="Character armory inspection"><button type="button" data-close-dialog aria-label="Close inspection">×</button><div data-inspection-content aria-live="polite"></div></dialog>
</section>
