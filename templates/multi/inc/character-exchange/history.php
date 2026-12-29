<?php if(!defined('access'))exit; ?>
<header class="exchange-section-heading"><div><span class="exchange-eyebrow">YOUR MARKET RECORD</span><h2>Trading activity</h2><p>Review completed sales, withdrawn listings, and purchased characters.</p></div></header>
<?php if($account===''): require __DIR__.'/sign-in.php';else: ?>
<section class="exchange-management"><?php $marketView=['purchases'=>$purchases];require dirname(__DIR__).'/market/history.php'; ?></section>
<?php endif; ?>