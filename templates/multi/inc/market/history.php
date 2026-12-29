<?php
if(!defined('access'))exit;
?>
<div class="cp-market-heading"><div><h4><?php echo $esc($tr('Your market activity')); ?></h4><p><?php echo $esc($tr('Review your completed sales, withdrawals and purchases.')); ?></p></div></div>
<?php
$marketCanWithdraw=false;
$marketEntries=$marketPastSales;$marketTableTitle='Your sales';$marketTableEmpty='Your completed sales and withdrawals will appear here.';
require __DIR__.'/activity-table.php';
$marketEntries=$marketView['purchases'];$marketTableTitle='Your purchases';$marketTableEmpty='Your purchases will appear here.';
require __DIR__.'/activity-table.php';
