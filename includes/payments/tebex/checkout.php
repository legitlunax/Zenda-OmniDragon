<?php
\WebEngine\Backend\Payments\Runtime::boot(true);
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
try {
	if(!isLoggedIn()) {
		header('Location: '.__BASE_URL__.'login/');
		exit;
	}
	$token = $_GET['token'] ?? '';
	if(!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) throw new Exception('Invalid order.');
	$shop = backend()->services()->get('payments.shop');
	$url = $shop->tebexCheckout($token, $_SESSION['userid'], $_SERVER['REMOTE_ADDR'] ?? '');
	header('Location: '.$url, true, 303);
} catch(Throwable $ex) {
	// Do not display provider responses, tokens or database errors to customers.
	$_SESSION['vipshop_tebex_error'] = 'Tebex checkout could not be opened. Please verify your selection or contact support if this continues.';
	if($ex instanceof VIPShopTebexAuthException) {
		$_SESSION['vipshop_tebex_error'] = canAccessAdminCP($_SESSION['username'])
			? $ex->getMessage() : 'Tebex checkout authentication is not configured correctly. Please contact support.';
	}
	\WebEngine\Backend\Support\ErrorHandler::report($ex,'payments.tebex','checkout','PAYMENT_CHECKOUT_FAILED');
	header('Location: '.__BASE_URL__.'usercp/vipshop/', true, 303);
}
exit;
