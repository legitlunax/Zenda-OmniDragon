<?php
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','POST'],true)){header('Allow: GET, POST');http_response_code(405);exit;}
\WebEngine\Backend\Payments\Runtime::boot(true);
if(!isLoggedIn()){header('Location: '.__BASE_URL__.'login/');exit;}
try {
    $token=$_GET['token']??'';
    if(!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token)) throw new DomainException('Invalid order.');
    $shop=backend()->services()->get('payments.shop');
    $order=$shop->getOrderByTokenAndUser($token,(int)$_SESSION['userid']);
    if(!is_array($order)||$order['gateway']!=='stripe'||$order['status']!=='pending'||(int)$order['delivered']!==0) throw new DomainException('This order cannot be opened.');
    if($method==='POST') {
        if(!csrf_validate()) throw new DomainException('Invalid request token.');
        $url=$shop->stripeCheckout($token,(int)$_SESSION['userid']);
        session_write_close();
        header('Location: '.$url,true,303);exit;
    }
    $view=__PATH_TEMPLATE_ROOT__.'inc/commerce/stripe-checkout.php';
    if(!is_file($view))$view=backend()->root().'/templates/default/inc/commerce/stripe-checkout.php';
    require $view;
} catch(Throwable $error) {
    \WebEngine\Backend\Support\ErrorHandler::report($error,'payments.stripe','checkout','PAYMENT_CHECKOUT_FAILED');
    $_SESSION['vipshop_stripe_error']='Stripe checkout could not be opened. Check your purchase history, retry, or contact support. An expired checkout requires a new order.';
    header('Location: '.__BASE_URL__.'usercp/vipshop/',true,303);
}
exit;