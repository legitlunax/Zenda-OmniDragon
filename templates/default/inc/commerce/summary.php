<?php
if(!defined('access'))exit;
require_once dirname(__DIR__,4).'/includes/backend/src/Rankings/Visibility.php';
$commerceHonorEnabled=false;
if($shopMode==='store'){
    $commerceHonorConfig=function_exists('loadConfig')?loadConfig('hallofhonor'):null;
    $commerceHonorEnabled=(new \WebEngine\Backend\Rankings\Visibility([],is_array($commerceHonorConfig)?$commerceHonorConfig:[]))->hallEnabled('hallofhonor');
}
?>
<aside class="commerce-summary-wrap">
<section class="commerce-summary" aria-labelledby="commerce-summary-heading">
    <div class="commerce-summary-heading"><span class="commerce-summary-icon"><i class="fa-solid <?php echo $shopMode==='store'?'fa-bag-shopping':'fa-gift'; ?>" aria-hidden="true"></i></span><div><small><?php echo $e($t('stepTwo')); ?></small><h2 id="commerce-summary-heading"><?php echo $e($t($shopMode==='store'?'summary':'rewardSummary')); ?></h2></div></div>
    <div class="commerce-summary-selection" aria-live="polite"><strong data-summary="product"><?php echo $e($t($shopMode==='store'?'choose':'chooseReward')); ?></strong><span data-summary="receive">—</span></div>
    <?php if($shopMode==='store'): ?>
    <fieldset class="commerce-gateways"><legend><?php echo $e($t('method')); ?></legend>
    <?php $firstGateway=true;foreach($gateways as $code=>$name): ?>
        <label class="commerce-gateway"><input type="radio" name="gateway" value="<?php echo $e($code); ?>" <?php echo $firstGateway?'checked ':'';$firstGateway=false; ?>required><span><i class="<?php echo $gatewayIcons[$code]??'fa-solid fa-credit-card'; ?>" aria-hidden="true"></i><span><strong><?php echo $e($name); ?></strong><small><?php echo $e($t($code==='test'?'testHint':'providerHint')); ?></small></span><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span></label>
    <?php endforeach; ?>
    <?php if(!$gateways): ?><p class="commerce-empty"><?php echo $e($t('noMethods')); ?></p><?php endif; ?>
    </fieldset>
    <p class="commerce-provider-note" data-tebex-note <?php echo isset($gateways['tebex'])?'':'hidden'; ?>><?php echo $e($t('tebex')); ?></p>
    <div class="commerce-summary-discount" data-summary-discount hidden><span><?php echo $e($t('discount')); ?></span><strong data-summary="discount">—</strong></div>
    <?php else: ?>
    <div class="commerce-summary-row"><span><?php echo $e($pointsName); ?></span><strong><?php echo number_format((int)$pointsBalance); ?></strong></div>
    <div class="commerce-summary-row"><span><?php echo $e($t('remaining')); ?></span><strong data-summary="remaining">—</strong></div>
    <progress class="commerce-reward-progress" data-commerce-progress value="0" max="100" aria-label="<?php echo $e($t('available')); ?>"></progress>
    <p class="commerce-affordability" data-affordability aria-live="polite"><?php echo $e($t('chooseReward')); ?></p>
    <?php endif; ?>
    <div class="commerce-summary-total"><span><?php echo $e($t($shopMode==='store'?'total':'cost')); ?></span><strong data-summary="total">—</strong><small><?php echo $e($shopMode==='store'?($shopCurrency??''):$pointsName); ?></small></div>
    <button class="commerce-cta" data-commerce-submit type="submit" name="<?php echo $shopMode==='store'?'submit_order':'submit_redeem'; ?>" value="submit" <?php echo $shopMode==='store'&&!$gateways?'disabled':''; ?>><i class="fa-solid <?php echo $shopMode==='store'?'fa-arrow-right':'fa-gift'; ?>" aria-hidden="true"></i><?php echo $e($t($shopMode==='store'?'checkout':'redeem')); ?></button>
    <?php if($shopMode==='store'): ?><p class="commerce-delivery-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><?php echo $e($t('delivery')); ?></p><?php endif; ?>
    <a class="commerce-help" href="<?php echo __BASE_URL__; ?>usercp/supporttickets/"><?php echo $e($t('support')); ?> <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i></a>
</section>
<?php if($commerceHonorEnabled): ?><a class="commerce-honor-link" href="<?php echo __BASE_URL__; ?>rankings/hall-of-honor/"><i class="fa-solid fa-medal" aria-hidden="true"></i><span><?php echo $e($t('honor')); ?></span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><?php endif; ?>
</aside>
