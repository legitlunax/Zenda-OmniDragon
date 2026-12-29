<?php
if(!defined('access'))exit;
$stripeEscape=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$stripeConfig=loadConfig('vipshop');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Stripe checkout</title>
<link rel="stylesheet" href="<?php echo $stripeEscape(__BASE_URL__.'templates/default/css/components/paymentwall-email.css?v='.filemtime(__DIR__.'/../../css/components/paymentwall-email.css')); ?>"></head>
<body><main class="paymentwall-receipt"><section class="paymentwall-card">
<header><h1>Pay securely with Stripe</h1><p>Review your purchase before opening the hosted payment page.</p></header>
<dl class="paymentwall-order"><div><dt>Product</dt><dd><?php echo $stripeEscape($order['product_name']); ?></dd></div><div><dt>Total</dt><dd><?php echo $stripeEscape($shop->formatPrice($order['price'],$order['currency'])); ?></dd></div></dl>
<?php if(!empty($stripeConfig['stripe_test_mode'])): ?><p>TEST MODE — administrator checkout only. No real payment is collected.</p><?php endif; ?>
<form method="post" action="<?php echo $stripeEscape(__BASE_URL__.'api/payments/stripe.php?token='.$token); ?>"><?php echo csrf_field(); ?><button type="submit">Continue to Stripe</button></form>
<p>VIP or currency is delivered after the signed payment notification, not the return redirect.</p>
<a href="<?php echo $stripeEscape(__BASE_URL__.'usercp/vipshop/'); ?>">Back to VIP Store</a>
</section></main></body></html>