<?php
if(!defined('__BASE_URL__'))exit;
$xsollaEscape=static function($value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Continue to Xsolla</title>
<link rel="stylesheet" href="<?php echo $xsollaEscape(__BASE_URL__.'templates/default/css/components/paymentwall-email.css'); ?>"></head>
<body><main class="paymentwall-receipt"><a class="paymentwall-back" href="<?php echo $xsollaEscape(__BASE_URL__.'usercp/vipshop/'); ?>">&larr; Back to the store</a>
<section class="paymentwall-card" aria-labelledby="xsolla-title"><header><span class="paymentwall-eyebrow">VIP STORE / CHECKOUT</span><h1 id="xsolla-title">Continue to Xsolla</h1><p>Review your purchase before opening checkout.</p></header>
<dl class="paymentwall-order"><div><dt>Game account</dt><dd><?php echo $xsollaEscape($order['username']); ?></dd></div><div><dt>Product</dt><dd><?php echo $xsollaEscape($order['product_name']); ?></dd></div><div><dt>Estimated subtotal</dt><dd><?php echo $xsollaEscape($shop->formatPrice($order['price'],$order['currency'])); ?></dd></div></dl>
<?php if($settings->sandbox()): ?><p class="paymentwall-note">Sandbox checkout. After payment confirmation, this test purchase will add the selected coins or VIP to your game account once.</p><?php endif; ?>
<form method="post" action="<?php echo $xsollaEscape(__BASE_URL__.'api/payments/xsolla.php?token='.$token); ?>"><?php echo csrf_field(); ?><button type="submit">Open Xsolla checkout &rarr;</button></form>
<p class="paymentwall-note">Xsolla sets the final item price and any applicable taxes or payment fees at checkout. Your selected game rewards stay the same. Your purchase status will update after payment confirmation.</p>
</section></main></body></html>
