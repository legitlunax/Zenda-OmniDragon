<?php
if(!defined('access'))exit;
$lotteryStandalone=true;
$dashboard=['username'=>(string)$_SESSION['username']];
?>
<div class="lottery-page">
    <?php if($lotteryUnavailable): ?>
        <?php message('error','The lottery is temporarily unavailable. Please try again or contact support.'); ?>
    <?php endif; ?>
    <?php require __DIR__.'/account/lottery.php'; ?>
</div>