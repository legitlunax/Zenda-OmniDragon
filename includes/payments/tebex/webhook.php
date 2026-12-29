<?php
/** Public endpoint: POST /api/payments/tebex-webhook.php (no player session required). */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$root = backend()->root();
require_once $root.'/includes/classes/class.vipshoptebex.php';
$reply = function($status, array $body) {
	http_response_code($status);
	echo json_encode($body);
	exit;
};
if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	header('Allow: POST');
	$reply(405, array('error' => 'POST required'));
}
$raw = \WebEngine\Backend\Payments\Endpoint::body();
$cfg = backend()->config()->json('vipshop');
$secret = $cfg['tebex_webhook_secret'] ?? '';
if(!is_string($secret) || $secret === '') $reply(503, array('error' => 'Webhook is not configured'));
$signature = $_SERVER['HTTP_X_SIGNATURE'] ?? $_SERVER['HTTP_X_BC_SIGNATURE'] ?? $_SERVER['HTTP_X_TEBEX_SIGNATURE'] ?? '';
if(!VIPShopTebex::verifySignature($raw, $signature, $secret)) $reply(401, array('error' => 'Invalid signature'));
$event = json_decode($raw, true);
if(!is_array($event) || !is_string($event['id'] ?? null) || !is_string($event['type'] ?? null)) $reply(400, array('error' => 'Invalid event'));
if($event['type'] === 'validation.webhook') $reply(200, array('id' => $event['id']));
$token = $event['subject']['custom']['vipshop_order'] ?? null;
// Unrelated purchases from the same Tebex store belong to other integrations.
if($token === null) $reply(200, array('ignored' => true));
if(!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) $reply(400, array('error' => 'Invalid order reference'));
if($event['type'] !== 'payment.completed') {
	// No automatic balance subtraction: spent currency and VIP upgrades require staff review.
	error_log('VIPShop Tebex review event: '.preg_replace('/[^a-zA-Z0-9._-]/', '', $event['type']).' order='.$token.PHP_EOL, 3, $root.'/includes/logs/vipshop-tebex-review.log');
	$reply(200, array('received' => true, 'delivery' => false));
}
try {
	// A verified server callback must not depend on browser sessions, plugins or maintenance redirects.
	\WebEngine\Backend\Payments\Runtime::boot(false);
	$shop = backend()->services()->get('payments.shop');
	$order = $shop->getOrderByToken($token);
	if(!is_array($order)) throw new Exception('Tebex order not found.');
	$transaction = VIPShopTebex::validatePayment($event, $order);
	$shop->completeVerifiedOrder($token, $transaction, 'tebex', $event);
	$reply(200, array('received' => true));
} catch(Throwable $ex) {
	\WebEngine\Backend\Support\ErrorHandler::report($ex,'payments.tebex','webhook','PAYMENT_CONFIRMATION_FAILED');
	// The failure detail stays in the structured diagnostic: an exception
	// message can carry SQL, payloads or credentials and never belongs in the
	// provider answer nor in a plain text log.
	@file_put_contents($root.'/includes/logs/vipshop.log', '['.date('Y-m-d H:i:s').'] [TEBEX ERROR] '.get_class($ex).' order='.$token."\n", FILE_APPEND | LOCK_EX);
	// Retry on database/fulfillment failure; never acknowledge an undelivered payment.
	$reply(503, array('error' => 'Payment could not be delivered; retry required'));
}
