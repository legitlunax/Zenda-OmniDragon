<?php if(!defined('access'))exit;$selectedGateway=(string)$order['gateway']; ?>
<div class="commerce-page commerce-checkout">
    <a class="commerce-back" href="<?php echo __BASE_URL__; ?>usercp/vipshop/"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><?php echo $e($t('back')); ?></a>
    <header class="commerce-checkout-heading"><span class="commerce-eyebrow"><i class="fa-solid fa-receipt" aria-hidden="true"></i> CHECKOUT</span><h1><?php echo $e($t('checkoutTitle')); ?></h1><p><?php echo $e($t('checkoutText')); ?></p></header>
    <div class="commerce-checkout-grid">
    <section class="commerce-checkout-detail"><div class="commerce-checkout-product"><span class="commerce-crest"><i class="fa-solid <?php echo $order['product_type']==='vip'?'fa-crown':'fa-coins'; ?>" aria-hidden="true"></i></span><div><small><?php echo $e($t('product')); ?></small><h2><?php echo $e($displayProductName($order['product_name'],$order['credits_type']??null)); ?></h2></div></div>
    <dl><div><dt><?php echo $e($t('account')); ?></dt><dd><?php echo $e($order['username']); ?></dd></div>
    <?php if((int)($order['credits_amount']??0)>0): ?><div><dt><?php echo $e($t('receive')); ?></dt><dd><?php echo number_format((int)$order['credits_amount']).' '.$e($commerceCurrencyTitle($order['credits_type'])); ?></dd></div><?php endif; ?>
    <?php if((int)($order['vip_days']??0)>0): ?><div><dt><?php echo $e($t('duration')); ?></dt><dd><?php echo (int)$order['vip_days'].' '.$e($t('days')); ?></dd></div><?php endif; ?>
    <?php if($discountShown>0): ?><div><dt><?php echo $e($t('discount')); ?></dt><dd>−<?php echo $discountShown; ?>% · <?php echo $e($t('saved')); ?></dd></div><?php endif; ?>
    <div><dt><?php echo $e($t('order')); ?></dt><dd class="commerce-order-reference"><?php echo $e($order['order_token']); ?></dd></div></dl>
    <div class="commerce-checkout-total"><span><?php echo $e($t('total')); ?></span><strong><?php echo $e($commercePrice($order['price'],$order['currency'])); ?></strong></div></section>
    <section class="commerce-summary"><h2><?php echo $e($t('method')); ?></h2>
    <?php if(isset($gateways[$selectedGateway],$gatewayIcons[$selectedGateway])): ?><div class="commerce-checkout-provider"><i class="<?php echo $gatewayIcons[$selectedGateway]; ?>" aria-hidden="true"></i><div><small><?php echo $e($t('selected')); ?></small><strong><?php echo $e($gateways[$selectedGateway]); ?></strong></div></div><a class="commerce-cta" href="<?php echo __BASE_URL__.'api/payments/'.$e($selectedGateway).'.php?token='.rawurlencode($order['order_token']); ?>"><?php echo $e($t('continue').' '.$gateways[$selectedGateway]); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><?php else: ?><p class="commerce-empty"><?php echo $e($t('noMethods')); ?></p><?php endif; ?>
    <?php if($selectedGateway==='tebex'): ?><p class="commerce-delivery-note"><?php echo $e($t('tebex').' '.$t('tebexSwitch')); ?></p><?php elseif(in_array($selectedGateway,['paymentwall','xsolla','stripe'],true)): ?><p class="commerce-delivery-note"><?php echo $e($t('tebexSwitch')); ?></p><?php else: ?>
    <div class="commerce-checkout-alternatives">
    <?php foreach($gateways as $code=>$name):if(in_array($code,['tebex','paymentwall','xsolla','stripe'],true)||$code===$selectedGateway||!isset($gatewayIcons[$code]))continue; ?>
    <a href="<?php echo __BASE_URL__.'usercp/vipshop/pay/'.rawurlencode($order['order_token']).'/?switch='.rawurlencode($code); ?>"><i class="<?php echo $gatewayIcons[$code]; ?>" aria-hidden="true"></i><?php echo $e($t('switch').' '.$name); ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
    <?php endforeach; ?></div><p class="commerce-delivery-note"><?php echo $e($t('switchHint')); ?></p>
    <?php endif; ?>
    <a class="commerce-help" href="<?php echo __BASE_URL__; ?>usercp/supporttickets/"><?php echo $e($t('support')); ?></a></section>
    </div>
</div>
