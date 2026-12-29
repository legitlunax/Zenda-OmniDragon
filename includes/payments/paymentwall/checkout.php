<?php
$method=$_SERVER['REQUEST_METHOD']??'GET';
if(!in_array($method,['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
\WebEngine\Backend\Payments\Runtime::boot(true);
if(!isLoggedIn()){header('Location: '.__BASE_URL__.'login/');exit;}
try{
    $token=$_GET['token']??'';
    if(!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token))throw new DomainException('Invalid order.');
    $shop=backend()->services()->get('payments.shop');
    $order=$shop->paymentwallCheckoutOrder($token,$_SESSION['userid']);
    $paymentwallEmail='';$paymentwallEmailError='';
    if($method==='POST'){
        if(!csrf_validate())throw new DomainException('Invalid request token.');
        $paymentwallEmail=is_string($_POST['payment_email']??null)?trim($_POST['payment_email']):'';
        try{
            $profile=['email'=>VIPShopPaymentwall::receiptEmail($paymentwallEmail)];
            header('Location: '.$shop->paymentwallCheckout($token,$_SESSION['userid'],$profile),true,303);
            exit;
        }catch(VIPShopPaymentwallEmailException $error){$paymentwallEmailError=$error->getMessage();}
    }
    // Receipt details are transient and are never written to the MU account or order.
    $view=__PATH_TEMPLATE_ROOT__.'inc/commerce/paymentwall-email.php';
    if(!is_file($view))$view=backend()->root().'/templates/default/inc/commerce/paymentwall-email.php';
    require $view;
}catch(Throwable $error){
    \WebEngine\Backend\Support\ErrorHandler::report($error,'payments.paymentwall','checkout','PAYMENT_CHECKOUT_FAILED');
    $_SESSION['vipshop_paymentwall_error']='Paymentwall checkout could not be opened. Please try again or contact support.';
    header('Location: '.__BASE_URL__.'usercp/vipshop/',true,303);
}
exit;
