<?php
if(!defined('access'))exit;
$lotteryCopy=\WebEngine\Backend\Localization\Catalog::runtime()->group('lottery');


$le=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
$lt=static function($key)use($lotteryCopy){return $lotteryCopy[$key]??$key;};
$ld=static function($timestamp){return date('d M Y H:i',(int)$timestamp).' '.date('T',(int)$timestamp);};
if(isset($_SESSION['lottery_flash'])){$lotteryFlash=$_SESSION['lottery_flash'];unset($_SESSION['lottery_flash']);message($lotteryFlash[0],$le($lotteryFlash[1]));}
if(empty($lotteryView['visible'])&&empty($lotteryStandalone))return;
$lotteryPending=[];$lotteryHistory=[];
foreach($lotteryView['awards'] as $award){
    if($award['claimed_at']===null&&!$award['expired'])$lotteryPending[]=$award;else $lotteryHistory[]=$award;
}
?>
<section id="lottery" class="ma-panel lottery-panel" aria-labelledby="lottery-title" data-lottery-clock="<?php echo (int)$lotteryView['now']; ?>" data-lottery-ended="<?php echo $le($lt('ended')); ?>">
    <header class="lottery-heading">
        <span class="lottery-emblem" aria-hidden="true"><i class="fa-solid fa-ticket"></i></span>
        <div class="lottery-heading-copy"><?php if(!empty($lotteryStandalone)): ?><h1 id="lottery-title"><?php echo $le($lt('title')); ?></h1><?php else: ?><h2 id="lottery-title"><?php echo $le($lt('title')); ?></h2><?php endif; ?><p><?php echo $le($lt('intro')); ?></p></div>
        <div class="lottery-overview"><span><b><?php echo count($lotteryView['lotteries']); ?></b><?php echo $le($lt('available')); ?></span><?php if($lotteryPending): ?><span class="lottery-overview-ready"><b><?php echo count($lotteryPending); ?></b><?php echo $le($lt('pending')); ?></span><?php endif; ?></div>
    </header>
    <div class="lottery-body">
    <?php if(!empty($lotteryStandalone)&&!$lotteryPending&&!$lotteryView['lotteries']): ?>
        <p class="lottery-status lottery-empty"><?php echo $le($lotteryCopy['empty']??'There are no lotteries available for your account right now. Check back later.'); ?></p>
    <?php endif; ?>
    <?php if($lotteryPending): ?>
        <section class="lottery-section lottery-ready" aria-labelledby="lottery-ready-title">
            <div class="lottery-section-heading"><div><h3 id="lottery-ready-title"><i class="fa-solid fa-gift" aria-hidden="true"></i><?php echo $le($lt('pending')); ?></h3><p><?php echo $le($lt('readyHint')); ?></p></div><span class="lottery-section-count"><?php echo count($lotteryPending); ?></span></div>
            <div class="lottery-grid"><?php foreach($lotteryPending as $award): require __DIR__.'/lottery-award.php';endforeach; ?></div>
        </section>
    <?php endif; ?>
    <?php if($lotteryView['lotteries']): ?>
        <section class="lottery-section lottery-available" aria-labelledby="lottery-available-title">
            <div class="lottery-section-heading"><div><h3 id="lottery-available-title"><i class="fa-solid fa-ticket" aria-hidden="true"></i><?php echo $le($lt('available')); ?></h3><p><?php echo $le($lt('availableHint')); ?></p></div><span class="lottery-section-count"><?php echo count($lotteryView['lotteries']); ?></span></div>
            <div class="lottery-grid">
            <?php foreach($lotteryView['lotteries'] as $lottery): $winnerCount=array_sum(array_column($lottery['prizes'],'winners')); ?>
                <article class="lottery-card lottery-draw<?php echo $lottery['joined']?' lottery-draw-joined':''; ?>">
                    <div class="lottery-card-top"><span class="lottery-badge<?php echo $lottery['joined']?' lottery-badge-joined':''; ?>"><i class="fa-solid <?php echo $lottery['joined']?'fa-circle-check':'fa-circle-dot'; ?>" aria-hidden="true"></i><?php echo $le($lt($lottery['joined']?'joined':'open')); ?></span><?php if($lottery['vip_levels']): ?><span class="lottery-vip"><i class="fa-solid fa-crown" aria-hidden="true"></i><?php echo $le($lt('vip')); ?></span><?php endif; ?></div>
                    <h4 class="lottery-card-title"><?php echo $le($lottery['title']); ?></h4>
                    <?php if($lottery['description']!==''): ?><p class="lottery-description"><?php echo nl2br($le($lottery['description'])); ?></p><?php endif; ?>
                    <div class="lottery-timer"><i class="fa-regular fa-clock" aria-hidden="true"></i><div><small><?php echo $le($lt('remaining')); ?></small><?php if($lottery['ends_at']): ?><span data-lottery-until="<?php echo (int)$lottery['ends_at']; ?>"><?php echo $le($ld($lottery['ends_at'])); ?></span><small><?php echo $le($lt('until').' '.$ld($lottery['ends_at'])); ?></small><?php else: ?><span class="lottery-timer-manual"><?php echo $le($lt('manual')); ?></span><?php endif; ?></div></div>
                    <dl class="lottery-metrics"><div><dt><i class="fa-solid fa-users" aria-hidden="true"></i><?php echo $le($lt('participants')); ?></dt><dd><?php echo number_format((int)$lottery['participant_count']); ?><?php if($lottery['max_participants']): ?><small> / <?php echo number_format((int)$lottery['max_participants']); ?></small><?php endif; ?></dd></div><div><dt><i class="fa-solid fa-trophy" aria-hidden="true"></i><?php echo $le($lt('winners')); ?></dt><dd><?php echo number_format((int)$winnerCount); ?></dd></div></dl>
                    <?php if($lottery['max_participants']): ?><meter class="lottery-capacity" min="0" max="<?php echo (int)$lottery['max_participants']; ?>" value="<?php echo (int)$lottery['participant_count']; ?>" aria-label="<?php echo $le($lt('capacity')); ?>"><?php echo (int)$lottery['participant_count']; ?> / <?php echo (int)$lottery['max_participants']; ?></meter><?php endif; ?>
                    <div class="lottery-prize-heading"><h5><?php echo $le($lt('prizes')); ?></h5><i class="fa-solid fa-gift" aria-hidden="true"></i></div>
                    <ul class="lottery-prizes"><?php foreach($lottery['prizes'] as $prize): ?><li><div class="lottery-prize-title"><strong><?php echo $le($prize['label']); ?></strong><small><i class="fa-solid fa-trophy" aria-hidden="true"></i> &times; <?php echo (int)$prize['winners']; ?></small></div><ul class="lottery-reward-list"><?php foreach($prize['rewards'] as $reward): ?><li><i class="fa-solid <?php echo $reward['type']==='vip'?'fa-crown':'fa-coins'; ?>" aria-hidden="true"></i><?php echo $le(\WebEngine\Backend\Lottery\Rules::rewardLabel($reward)); ?></li><?php endforeach; ?></ul></li><?php endforeach; ?></ul>
                    <div class="lottery-card-footer">
                    <?php if($lottery['joined']): ?><p class="lottery-status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><?php echo $le($lt('joined')); ?></p>
                    <?php elseif(!$lottery['full']): ?><form method="post" action="<?php echo $le(__BASE_URL__.'lottery/'); ?>" class="lottery-action"><?php echo csrf_field(); ?><input type="hidden" name="lottery_action" value="join"><input type="hidden" name="lottery_id" value="<?php echo (int)$lottery['id']; ?>"><button type="submit" class="btn btn-primary lottery-button"><i class="fa-solid fa-ticket" aria-hidden="true"></i><?php echo $le($lt('join')); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button></form>
                    <?php else: ?><p class="lottery-status lottery-status-muted"><?php echo $le($lt('full')); ?></p><?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <?php if($lotteryHistory): ?>
        <details class="lottery-history"><summary><i class="fa-solid fa-clock-rotate-left" aria-hidden="true"></i><span><strong><?php echo $le($lt('history')); ?></strong><small><?php echo $le($lt('historyHint')); ?></small></span><b><?php echo count($lotteryHistory); ?></b><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><div class="lottery-grid"><?php foreach($lotteryHistory as $award): require __DIR__.'/lottery-award.php';endforeach; ?></div></details>
    <?php endif; ?>
    </div>
</section>
<script src="<?php echo $le(__BASE_URL__.'templates/default/js/lottery.js?v='.filemtime(dirname(__DIR__,2).'/js/lottery.js')); ?>" defer></script>
