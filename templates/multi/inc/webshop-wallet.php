<?php if(!defined('access'))exit; ?>
<?php if(!empty($playerBalances)): ?>
<section class="webshop-wallet" aria-labelledby="webshop-wallet-title">
 <header class="webshop-wallet-heading"><span class="webshop-wallet-icon"><i class="fa-solid fa-wallet" aria-hidden="true"></i></span><div><h3 id="webshop-wallet-title">Your Balances</h3><p>Available currencies for your next upgrade.</p></div></header>
 <dl class="webshop-wallet-grid">
 <?php foreach($playerBalances as $code=>$balInfo): ?>
  <div class="webshop-wallet-currency"><dt><?php echo $esc($balInfo['name']??$code); ?></dt><dd><?php echo number_format((int)($balInfo['balance']??0)); ?></dd></div>
 <?php endforeach; ?>
 </dl>
</section>
<?php endif; ?>