<?php if(!defined('access'))exit; ?>
<header class="exchange-section-heading"><div><span class="exchange-eyebrow">TRADE WITH CLARITY</span><h2>A character. A complete next chapter.</h2><p>Know what is included and what is required before you trade.</p></div></header>
<div class="exchange-guide-grid">
 <?php foreach([
 ['01','fa-magnifying-glass','Find your character','Filter by class, resets, and price. Open the armory to inspect the equipment and inventory captured when the character was listed.'],
 ['02','fa-shield-halved','Prepare for transfer','Both accounts must be offline. Sellers must leave their guild before listing. The buyer needs a free character slot and sufficient supported currency.'],
 ['03','fa-check-double','Confirm your purchase','Review the price and included snapshot. Inventory and progression are checked again inside the purchase transaction before payment and transfer.'],
 ] as [$step,$icon,$title,$description]): ?>
 <article class="exchange-guide-card"><span><?php echo $step; ?></span><i class="fa-solid <?php echo $icon; ?>" aria-hidden="true"></i><h3><?php echo $esc($title); ?></h3><p><?php echo $esc($description); ?></p></article>
 <?php endforeach; ?>
</div>
<div class="exchange-guide-notice"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><div><h3>Before you list or buy</h3><p>The character keeps its name, included items, and progression. Seller commission is shown before listing. Withdraw an active listing from Sell &amp; Manage to make your character available again. Older listings without a valid snapshot must be withdrawn and re-listed.</p><p>Character locking uses the server's existing block mechanism. Actual login and reconnect enforcement depends on game-server configuration; a snapshot is not detached-slot escrow.</p></div></div>
<a class="btn btn-primary" href="<?php echo $esc($marketUrl); ?>">Browse characters on sale</a>