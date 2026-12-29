<?php
if(!defined('access'))exit;
$paymentwallEscape=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Paymentwall checkout</title>
    <link rel="stylesheet" href="<?php echo $paymentwallEscape(__BASE_URL__.'templates/default/css/components/paymentwall-email.css?v='.filemtime(__DIR__.'/../../css/components/paymentwall-email.css')); ?>">
</head>
<body>
<main class="paymentwall-receipt">
    <a class="paymentwall-back" href="<?php echo $paymentwallEscape(__BASE_URL__.'usercp/vipshop/pay/'.$token.'/'); ?>">&larr; Back to your order</a>
    <section class="paymentwall-card" aria-labelledby="paymentwall-title">
        <header><span class="paymentwall-eyebrow">VIP STORE / CHECKOUT</span><h1 id="paymentwall-title">Continue to Paymentwall</h1><p>Choose the email for this payment's receipt.</p></header>
        <dl class="paymentwall-order"><div><dt>Game account</dt><dd><?php echo $paymentwallEscape($order['username']); ?></dd></div><div><dt>Product</dt><dd><?php echo $paymentwallEscape($order['product_name']); ?></dd></div><div><dt>Total</dt><dd><?php echo $paymentwallEscape($shop->formatPrice($order['price'],$order['currency'])); ?></dd></div></dl>
        <form method="post" action="<?php echo $paymentwallEscape(__BASE_URL__.'api/payments/paymentwall.php?token='.$token); ?>">
            <?php echo csrf_field(); ?>
            <label for="paymentwall-email">Receipt email</label>
            <input id="paymentwall-email" type="email" name="payment_email" autocomplete="email" maxlength="254" placeholder="you@example.com" value="<?php echo $paymentwallEscape($paymentwallEmail); ?>" required aria-describedby="paymentwall-email-help<?php echo $paymentwallEmailError!==''?' paymentwall-email-error':''; ?>"<?php echo $paymentwallEmailError!==''?' aria-invalid="true"':''; ?>>
            <p id="paymentwall-email-help" class="paymentwall-note">Use any email you want for this purchase. It won't be saved to your game account. Your rewards go to the username shown above.</p>
            <?php if($paymentwallEmailError!==''): ?><p id="paymentwall-email-error" class="paymentwall-error" role="alert"><?php echo $paymentwallEscape($paymentwallEmailError); ?></p><?php endif; ?>
            <button type="submit">Continue to Paymentwall <span aria-hidden="true">&rarr;</span></button>
        </form>
        <footer>Payment details are entered on Paymentwall's checkout page.</footer>
    </section>
</main>
</body>
</html>
