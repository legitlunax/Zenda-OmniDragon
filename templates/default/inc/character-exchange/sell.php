<?php if(!defined('access'))exit; ?>
<header class="exchange-section-heading"><div><span class="exchange-eyebrow">YOUR TRADING DESK</span><h2>Sell &amp; Manage</h2><p>Prepare a character for sale and manage your active listings in one place.</p></div><span class="exchange-summary"><?php echo count($marketActiveListings); ?> active</span></header>
<?php if($account===''): require __DIR__.'/sign-in.php';else: ?>
<section class="exchange-management" id="exchange-sell">
 <form method="get" action="<?php echo $esc($marketUrl); ?>"><input type="hidden" name="tab" value="sell"><label>Choose your character<select class="form-control" name="char"><?php foreach($characters as $character): ?><option value="<?php echo $esc($character['Name']); ?>"<?php echo $current&&$current['Name']===$character['Name']?' selected':''; ?>><?php echo $esc($character['Name']); ?></option><?php endforeach; ?></select></label><button class="btn btn-default" type="submit">Select character</button></form>
 <?php require dirname(__DIR__).'/market/sell.php'; ?>
</section>
<?php endif; ?>