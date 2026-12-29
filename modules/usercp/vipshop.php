<?php
/**
 * VIP Store controller.
 *
 * Every backend call goes through the Commerce Core store gateway: the module
 * never opens a connection, never reads the store configuration and never
 * names a payment gateway. Presentation belongs to the active template.
 */
if(!isLoggedIn()){\WebEngine\Backend\PublicSite\VisitorMode::render('vipshop');return;}
try {
    $vipShop=backend()->services()->get('commerce.api')->store();
    if(!$vipShop->isActive())throw new Exception('The store is currently unavailable, please try again later.');
    if(check_value($_POST['submit_order']??null)){
        try {
            if(!csrf_validate())throw new Exception('Invalid request token, please try again.');
            $token=$vipShop->createOrder((int)$_SESSION['userid'],(string)$_SESSION['username'],(string)($_POST['product']??''),(string)($_POST['gateway']??''),(int)($_POST['quantity']??1),$_POST['vip_days']??null);
            $selected=$_POST['gateway']??'';
            if(in_array($selected,['paypal','mercadopago','test','tebex','paymentwall','xsolla','stripe'],true))redirect(1,'api/payments/'.$selected.'.php?token='.$token);
            redirect(1,'usercp/vipshop/pay/'.$token.'/');
        }catch(Exception $ex){message('error',$ex->getMessage());}
    }
    // Money and currency labels are gateway answers, not template lookups.
    $commercePrice=static function($price,$currency=null)use($vipShop){return $vipShop->formatPrice($price,$currency);};
    $commerceCurrencyTitle=static function($reference)use($vipShop){return $vipShop->currencyTitle($reference);};
    $commerceVipDiscount=static function($days)use($vipShop){return $vipShop->vipDiscountPercent($days);};
    $commerceCoinsDiscount=static function($multiplier)use($vipShop){return $vipShop->coinsDiscountPercent($multiplier);};
    $shopSymbol=$vipShop->currencySymbol();
    require __PATH_TEMPLATE_ROOT__.'inc/commerce/helpers.php';
    if(check_value($_GET['pay']??null)){
        $token=$_GET['pay'];
        if(!preg_match('/^[a-f0-9]{64}$/i',$token))throw new Exception('Invalid order.');
        $order=$vipShop->order($token,(int)$_SESSION['userid']);
        if(!is_array($order))throw new Exception('Order not found.');
        if($order['status']==='refund_review')throw new Exception($t('refundReviewHint'));
        if($order['status']==='sandbox_paid'){message('info',$t('sandboxPaidHint'));return;}
        if((int)$order['delivered']===1){redirect(2,'usercp/vipshop',5);message('success','This order was already paid, the goods have been credited to your account.');return;}
        if($order['status']==='failed')throw new Exception('This order was cancelled.');
        if(check_value($_GET['switch']??null)&&in_array($_GET['switch'],['paypal','mercadopago','test'],true)){
            $switch=$_GET['switch'];
            if((string)$order['gateway']!==$switch&&!$vipShop->switchOrderGateway($token,$switch,(int)$_SESSION['userid']))throw new Exception('Please create a new order to use a different payment method.');
            redirect(1,'api/payments/'.$switch.'.php?token='.$token);
        }
        $discountShown=0;$product=$vipShop->product((string)($order['product_code']??''));
        if(is_array($product)){
            $nominal=(float)$order['price'];
            if($order['product_type']==='coins'&&(int)$product['amount']>0)$nominal=(float)$product['price']*((int)$order['credits_amount']/(int)$product['amount']);
            elseif($order['product_type']==='vip'&&(int)$product['days']>0)$nominal=(float)$product['price']*((int)$order['vip_days']/(int)$product['days']);
            if($nominal>0)$discountShown=max(0,(int)round((1-(float)$order['price']/$nominal)*100));
        }
        $presentation=$vipShop->presentation();
        $gateways=$presentation['gateways'];
        require __PATH_TEMPLATE_ROOT__.'inc/commerce/checkout.php';
        return;
    }
    $storeView=$vipShop->catalog((string)$_SESSION['username'],(int)$_SESSION['userid'],15);
    $presentation=$storeView['presentation'];
    $vips=$storeView['groups']['vip'];$coins=$storeView['groups']['coins'];$gateways=$presentation['gateways'];
    if(!is_array($vips)||!is_array($coins))throw new Exception('The store has no products configured.');
    if(isset($_SESSION['vipshop_tebex_error'])){message('warning',htmlspecialchars($_SESSION['vipshop_tebex_error'],ENT_QUOTES,'UTF-8'));unset($_SESSION['vipshop_tebex_error']);}
    if(isset($_GET['tb']))message('info',$_GET['tb']==='cancel'?'Tebex checkout was cancelled. You can resume your pending order below.':'Your Tebex purchase will be credited after payment confirmation. Check your order history for its delivery status.');
    if(isset($_SESSION['vipshop_paymentwall_error'])){message('warning',htmlspecialchars($_SESSION['vipshop_paymentwall_error'],ENT_QUOTES,'UTF-8'));unset($_SESSION['vipshop_paymentwall_error']);}
    if(isset($_SESSION['vipshop_xsolla_error'])){message('warning',htmlspecialchars($_SESSION['vipshop_xsolla_error'],ENT_QUOTES,'UTF-8'));unset($_SESSION['vipshop_xsolla_error']);}
    if(isset($_SESSION['vipshop_stripe_error'])){message('warning',htmlspecialchars($_SESSION['vipshop_stripe_error'],ENT_QUOTES,'UTF-8'));unset($_SESSION['vipshop_stripe_error']);}
    if(isset($_GET['stripe']))message('info',$_GET['stripe']==='cancel'?'Stripe checkout was cancelled. You can resume the pending purchase from your history.':'Your Stripe payment is being confirmed. Check purchase history for delivery; returning here does not confirm payment.');
    if(isset($_GET['xsolla']))message('info',$t('xsollaReturnHint'));
    if(isset($_GET['pw']))message('info',$_GET['pw']==='cancel'?'Paymentwall checkout was cancelled. You can resume your pending order below.':'Your Paymentwall purchase will be credited after payment confirmation. Check your order history for delivery status.');
    $pp=$_GET['pp']??'';$mp=$_GET['mp']??'';
    if(in_array($pp,['delivered','paid'],true))message('success','Your PayPal payment was approved. The purchase has been credited to your account.');
    elseif($pp==='captured')message('info','Your PayPal payment was approved. The purchase is being credited to your account.');
    elseif(in_array($pp,['error','failed'],true))message('warning','We could not confirm your PayPal payment yet. Check your purchase history or contact support if you were charged.');
    elseif($mp==='success')message('success','Your MercadoPago payment was approved. The purchase has been credited to your account.');
    elseif($mp==='pending')message('info','Your MercadoPago payment is being processed. The purchase will be credited as soon as it is confirmed.');
    elseif($mp==='failure')message('error','Your MercadoPago payment was not completed. You can try again at any time.');
    $shopMode='store';$shopTitle=$presentation['title'];$shopCurrency=$presentation['currency'];
    $myVipStatus=$storeView['vip'];$myBalances=$storeView['balances'];
    $myCurrencyLabels=$presentation['currencies'];$myCurrencyCodes=$presentation['currency_codes'];
    $durationsList=$presentation['durations'];$maxMult=$presentation['coin_max_multiplier'];$defaultDays=in_array(30,$durationsList,true)?30:$durationsList[0];
    if(!$vips&&!$coins)throw new Exception('The store has no products available right now.');
    $catalogGroups=$storeView['groups'];$orders=$storeView['orders'];
    $shopClient=['mode'=>'store','currency'=>$presentation['currency'],'symbol'=>$presentation['symbol'],'discounts'=>$presentation['discounts'],'copy'=>$commerceCopy];
    require __PATH_TEMPLATE_ROOT__.'inc/commerce/store.php';
}catch(Exception $ex){message('error',$ex->getMessage());}