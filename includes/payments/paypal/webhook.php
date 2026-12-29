<?php
/* ============================================================
   CALLBACKS
   ============================================================ */
$rawBody = \WebEngine\Backend\Payments\Endpoint::body();

/* --- REST webhook? detected by the PayPal signature headers --- */
$isWebhook = check_value($_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ?? null)
	&& check_value($_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ?? null);

if($isWebhook && $restEnabled) {
	$event = json_decode($rawBody, true);
	if(!is_array($event)) { http_response_code(400); die('bad payload'); }

	/* signature verification requires the webhook id (optional but recommended) */
	if(check_value($webhookId)) {
		$at = \WebEngine\Backend\Payments\PayPal\Gateway::token($apiBase, $clientId, $clientSecret);
		if(!check_value($at)) { http_response_code(500); die('auth fail'); }

		$verifyBody = json_encode(array(
			'auth_algo' => $_SERVER['HTTP_PAYPAL_AUTH_ALGO'] ?? '',
			'cert_url' => $_SERVER['HTTP_PAYPAL_CERT_URL'] ?? '',
			'transmission_id' => $_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'] ?? '',
			'transmission_sig' => $_SERVER['HTTP_PAYPAL_TRANSMISSION_SIG'] ?? '',
			'transmission_time' => $_SERVER['HTTP_PAYPAL_TRANSMISSION_TIME'] ?? '',
			'webhook_id' => $webhookId,
			'webhook_event' => $event,
		));
		list($vCode, $verify) = \WebEngine\Backend\Payments\PayPal\Gateway::http('POST', $apiBase.'/v1/notifications/verify-webhook-signature', $at, $verifyBody);
		if(($verify['verification_status'] ?? '') != 'SUCCESS') { http_response_code(401); die('bad signature'); }
	}

	/* the event body is never trusted directly: re-query PayPal as source of truth */
	$eventType = $event['event_type'] ?? '';
	$resource = is_array($event['resource'] ?? null) ? $event['resource'] : array();

	if($eventType == 'CHECKOUT.ORDER.APPROVED') {
		$paypalOrderId = $resource['id'] ?? null;
		if(check_value($paypalOrderId)) {
			$at = \WebEngine\Backend\Payments\PayPal\Gateway::token($apiBase, $clientId, $clientSecret);
			if(!check_value($at)) throw new RuntimeException('PayPal authentication failed.');
			if(\WebEngine\Backend\Payments\PayPal\Gateway::captureOrder($vipShop, $apiBase, $at, $paypalOrderId) !== 'delivered') throw new RuntimeException('PayPal capture or delivery requires retry.');
		}
		http_response_code(200);
		die('ok');
	}

	if($eventType == 'PAYMENT.CAPTURE.COMPLETED') {
		$captureId = $resource['id'] ?? null;
		if(check_value($captureId)) {
			$at = \WebEngine\Backend\Payments\PayPal\Gateway::token($apiBase, $clientId, $clientSecret);
			if(!check_value($at)) throw new RuntimeException('PayPal authentication failed.');
			if(check_value($at)) {
				// re-query capture + order to get our order token
				$paypalOrderId = null;
				list($qCode, $capInfo) = \WebEngine\Backend\Payments\PayPal\Gateway::http('GET', $apiBase.'/v2/payments/captures/'.urlencode($captureId), $at);
				if(is_array($capInfo)) $paypalOrderId = $capInfo['supplementary_data']['related_ids']['order_id'] ?? null;
				if(!check_value($paypalOrderId)) throw new RuntimeException('PayPal capture lookup failed.');
				if(\WebEngine\Backend\Payments\PayPal\Gateway::captureOrder($vipShop, $apiBase, $at, $paypalOrderId) !== 'delivered') throw new RuntimeException('PayPal capture or delivery requires retry.');
			}
		}
		http_response_code(200);
		die('ok');
	}

	if($eventType == 'PAYMENT.CAPTURE.DENIED') {
		$captureId = $resource['id'] ?? null;
		if(check_value($captureId)) {
			$at = \WebEngine\Backend\Payments\PayPal\Gateway::token($apiBase, $clientId, $clientSecret);
			if(check_value($at)) {
				list($qCode, $capInfo) = \WebEngine\Backend\Payments\PayPal\Gateway::http('GET', $apiBase.'/v2/payments/captures/'.urlencode($captureId), $at);
				$paypalOrderId = is_array($capInfo) ? ($capInfo['supplementary_data']['related_ids']['order_id'] ?? null) : null;
				if(check_value($paypalOrderId)) {
					list($oCode, $ppOrder) = \WebEngine\Backend\Payments\PayPal\Gateway::http('GET', $apiBase.'/v2/checkout/orders/'.urlencode($paypalOrderId), $at);
					$orderToken = is_array($ppOrder) ? ($ppOrder['purchase_units'][0]['custom_id'] ?? null) : null;
					if(check_value($orderToken)) {
						$vipShop->failOrder($orderToken);
						@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL CAPTURE DENIED] ['.$orderToken.'] capture:'.$captureId."\n", FILE_APPEND);
					}
				}
			}
		}
		http_response_code(200);
		die('ok');
	}

	if($eventType == 'PAYMENT.CAPTURE.REFUNDED') {
		$at = \WebEngine\Backend\Payments\PayPal\Gateway::token($apiBase, $clientId, $clientSecret);
		if(!check_value($at)) throw new RuntimeException('PayPal authentication failed.');
		\WebEngine\Backend\Payments\PayPal\Gateway::refundCapture($vipShop, $apiBase, $at, $resource['id'] ?? null);
		http_response_code(200);
		die('ok');
	}

	http_response_code(200);
	die('ignored');
}

/* --- legacy IPN callback (email-only mode) --- */
if(!check_value($rawBody)) $rawBody = http_build_query($_POST);
if(!check_value($rawBody)) die();

$rawPostArray = explode('&', $rawBody);
$myPost = array();
foreach($rawPostArray as $keyval) {
	$keyval = explode('=', $keyval, 2);
	if(count($keyval) == 2) $myPost[$keyval[0]] = urldecode($keyval[1]);
}

$req = 'cmd=_notify-validate';
foreach($myPost as $key => $value) {
	$value = urlencode($value);
	$req .= "&$key=$value";
}

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $webscrUrl);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, $req);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 1);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
curl_setopt($ch, CURLOPT_HTTPHEADER, array('Connection: Close', 'User-Agent: WebEngineVIPShop'));
$res = curl_exec($ch);
curl_close($ch);

$token = check_value($myPost['custom']) ? $myPost['custom'] : (check_value($myPost['item_number']) ? $myPost['item_number'] : '');

if(strcmp($res, 'VERIFIED') == 0) {

	$payment_status = $myPost['payment_status'] ?? '';
	$txn_type = $myPost['txn_type'] ?? '';
	$receiver_email = $myPost['receiver_email'] ?? '';
	$mc_currency = $myPost['mc_currency'] ?? '';
	$mc_gross = $myPost['mc_gross'] ?? '';
	$txn_id = $myPost['txn_id'] ?? '';

	# Every delivery or reversal must belong to the configured recipient.
	if(!is_string($receiver_email) || !filter_var($receiver_email, FILTER_VALIDATE_EMAIL) || trim((string)$sellerEmail) === '' || strtolower(trim($receiver_email)) !== strtolower(trim((string)$sellerEmail))) die('INVALID RECEIVER');

	# A canceled reversal restores merchant funds and requires staff review, never another deduction.
	if($payment_status === 'Canceled_Reversal') {
		if(is_string($token) && preg_match('/\A[a-f0-9]{64}\z/Di', $token)) @file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL CANCELED REVERSAL REVIEW] ['.$token."]\n", FILE_APPEND | LOCK_EX);
		die('OK');
	}

	if($payment_status === 'Reversed' || $payment_status === 'Refunded') {
		if(!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/Di', $token)) die('NO ORDER');
		$order = $vipShop->getOrderByToken($token);
		if(!is_array($order)) die('ORDER NOT FOUND');
		$originalTransaction = $myPost['parent_txn_id'] ?? '';
		if($order['gateway'] !== 'paypal' || !is_string($originalTransaction) || !preg_match('/\A[A-Za-z0-9]{1,100}\z/D', $originalTransaction)
			|| !is_string($txn_id) || !preg_match('/\A[A-Za-z0-9]{1,100}\z/D', $txn_id) || $txn_id === $originalTransaction
			|| ($order['gateway_txn_id'] ?? '') !== $originalTransaction) throw new RuntimeException('PayPal reversal does not match the recorded purchase payment; review required.');
		if(strtoupper((string)$mc_currency) !== strtoupper((string)$order['currency']) || !is_numeric($mc_gross) || !is_finite((float)$mc_gross)
			|| (float)$mc_gross >= 0 || !is_numeric($order['price']) || (float)$order['price'] <= 0) throw new RuntimeException('PayPal reversed amount or currency mismatch; review required.');
		$reversedAmount = -(float)$mc_gross;
		if($reversedAmount < (float)$order['price'] - 0.009) {
			@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL PARTIAL REVERSAL REVIEW] ['.$token.'] parent:'.$originalTransaction."\n", FILE_APPEND | LOCK_EX);
			die('OK');
		}
		if(abs($reversedAmount - (float)$order['price']) >= 0.01) throw new RuntimeException('PayPal reversed amount does not match the purchase; review required.');
		$vipShop->refundOrder($token);
		die('OK');
	}

	# basic checks
	if(!in_array($txn_type, array('web_accept', 'cart'), true)) die('INVALID TXN TYPE');
	if($payment_status != 'Completed') die('NOT COMPLETED');
	if(!check_value($token)) die('NO ORDER');

	$order = $vipShop->getOrderByToken($token);
	if(!is_array($order)) die('ORDER NOT FOUND');
	if($order['gateway'] != 'paypal') die('GATEWAY MISMATCH');

	if(!\WebEngine\Backend\Payments\PayPal\Gateway::applyCapture($vipShop, $token, $txn_id, $mc_gross, $mc_currency)) {
		# amount mismatch: never deliver (leave order for review)
		@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL AMOUNT MISMATCH] ['.$token.'] paid:'.$mc_gross.' '.$mc_currency.' order:'.$order['price'].' '.$order['currency']."\n", FILE_APPEND);
		throw new RuntimeException('PayPal delivery requires review or retry.');
	}
} else if(strcmp($res, 'INVALID') == 0) {
	@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL INVALID IPN] ['.$token.']'."\n", FILE_APPEND);
}
