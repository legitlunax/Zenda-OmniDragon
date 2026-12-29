<?php
/** Owned browser checkout: GET displays confirmation; POST creates one checkout. */
use WebEngine\Backend\Payments\Xsolla\Settings;
$requestId=bin2hex(random_bytes(16));
\WebEngine\Backend\Support\RequestContext::start('payments.xsolla','checkout',$requestId);
header('X-Request-ID: '.$requestId);
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
try {
    $settings=Settings::load(backend()->root());
    if(!$settings->ready()) { http_response_code(503);header('Content-Type: application/json; charset=utf-8');echo json_encode(['error'=>'Xsolla checkout is unavailable.','request_id'=>$requestId]);exit; }
    \WebEngine\Backend\Payments\Runtime::boot(true);
    if(!isLoggedIn()){header('Location: '.__BASE_URL__.'login/',true,303);exit;}
    $token=\WebEngine\Backend\Payments\Xsolla\Protocol::local($_GET['token']??null);
    $shop=backend()->services()->get('payments.shop');$xsolla=$shop->xsolla();
    if($method==='POST') {
        if(!csrf_validate())throw new DomainException('Invalid request token.');
        header('Location: '.$xsolla->checkout($token,(int)$_SESSION['userid'],$requestId),true,303);
        exit;
    }
    $order=$xsolla->checkoutOrder($token,(int)$_SESSION['userid']);
    $view=__PATH_TEMPLATE_ROOT__.'inc/commerce/xsolla-checkout.php';
    if(!is_file($view))$view=backend()->root().'/templates/default/inc/commerce/xsolla-checkout.php';
    require $view;
} catch(Throwable $error) {
    $errorId=$error instanceof \WebEngine\Backend\Payments\Xsolla\CheckoutException?$error->diagnosticId():'PAYMENT_CHECKOUT_FAILED';
    $logContext=['module'=>'payments.xsolla','operation'=>'checkout','error_id'=>$errorId];
    if($error instanceof \WebEngine\Backend\Payments\Xsolla\CheckoutException && $error->providerRequestId()!==null)$logContext['reference']='xsolla-'.$error->providerRequestId();
    try { backend()->logger()->error($requestId,$error,$logContext); } catch(Throwable $ignored) {}
    if(isset($_SESSION)&&defined('__BASE_URL__')) {
        $_SESSION['vipshop_xsolla_error']='Xsolla checkout could not be opened. Reference: '.$requestId;
        header('Location: '.__BASE_URL__.'usercp/vipshop/',true,303);
    } else {
        http_response_code(503);header('Content-Type: application/json; charset=utf-8');echo json_encode(['error'=>'Checkout temporarily unavailable.','request_id'=>$requestId]);
    }
}
exit;
