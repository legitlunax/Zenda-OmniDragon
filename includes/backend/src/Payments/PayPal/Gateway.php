<?php
namespace WebEngine\Backend\Payments\PayPal;
/** PayPal requests and capture verification, independent of HTTP routing. */
final class Gateway {
public static function http($method, $url, $accessToken = null, $bodyJson = null, $requestId = null) {
	self::assertApiUrl($url);
	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
	curl_setopt($ch, CURLOPT_TIMEOUT, 25);
	curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 1);
	curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
	$headers = array('Content-Type: application/json');
	if(check_value($accessToken)) $headers[] = 'Authorization: Bearer '.$accessToken;
	// PayPal-Request-Id makes create/capture idempotent:
	// safe retries never double-charge or double-create.
	if(check_value($requestId)) $headers[] = 'PayPal-Request-Id: '.$requestId;
	curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
	if(check_value($bodyJson)) curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyJson);
	$res = curl_exec($ch);
	$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($code, json_decode((string)$res, true));
}

public static function token($apiBase, $clientId, $clientSecret) {
	self::assertApiUrl($apiBase.'/v1/oauth2/token');
	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $apiBase.'/v1/oauth2/token');
	curl_setopt($ch, CURLOPT_POST, 1);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
	curl_setopt($ch, CURLOPT_TIMEOUT, 20);
	curl_setopt($ch, CURLOPT_POSTFIELDS, 'grant_type=client_credentials');
	curl_setopt($ch, CURLOPT_USERPWD, $clientId.':'.$clientSecret);
	curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/x-www-form-urlencoded'));
	$res = curl_exec($ch);
	curl_close($ch);
	$data = json_decode((string)$res, true);
	return (is_array($data) && check_value($data['access_token'])) ? $data['access_token'] : null;
}

/**
 * shared "bookkeeping" for a completed PayPal capture:
 * validates amount/currency, then uses the shop's atomic fulfillment.
 */
public static function applyCapture($vipShop, $orderToken, $captureId, $amountValue, $currencyCode) {
	if(!is_string($orderToken) || !preg_match('/^[a-f0-9]{64}$/iD', $orderToken)
		|| !is_string($captureId) || $captureId === '' || !is_numeric($amountValue) || !is_finite((float)$amountValue)) return false;
	$order = $vipShop->getOrderByToken($orderToken);
	if(!is_array($order)) return false;
	if($order['gateway'] != 'paypal') return false;
	if((int)$order['delivered'] === 1 && !empty($order['gateway_txn_id']) && $order['gateway_txn_id'] !== $captureId) return false;

	// amount + currency match
	if(strtoupper((string)$currencyCode) != strtoupper((string)$order['currency'])) {
		@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL AMOUNT MISMATCH] ['.$orderToken.'] paid:'.$amountValue.' '.$currencyCode.' order:'.$order['price'].' '.$order['currency']."\n", FILE_APPEND);
		return false;
	}
	if(abs((float)$order['price'] - (float)$amountValue) > 0.01) {
		@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL AMOUNT MISMATCH] ['.$orderToken.'] paid:'.$amountValue.' '.$currencyCode.' order:'.$order['price'].' '.$order['currency']."\n", FILE_APPEND);
		return false;
	}

	// The shop locks the order, checks transaction reuse and commits reward + status together.
	return $vipShop->completeVerifiedOrder($orderToken, $captureId, 'paypal');
}

/**
 * captures an approved v2 order and delivers the goods.
 * returns 'delivered' (captured + goods credited), 'captured' (captured,
 * delivery pending — webhook retries will finish it) or 'failed'.
 */
public static function captureOrder($vipShop, $apiBase, $accessToken, $paypalOrderId, ?callable $request = null) {
	$request = $request ?? [self::class, 'http'];
	// re-query the order so we know our own order token
	list($code, $paypalOrder) = $request('GET', $apiBase.'/v2/checkout/orders/'.urlencode($paypalOrderId), $accessToken);
	if(!is_array($paypalOrder)) return 'failed';

	$orderToken = $paypalOrder['purchase_units'][0]['custom_id'] ?? null;
	if(!check_value($orderToken)) return 'failed';
	$local = $vipShop->getOrderByToken($orderToken);
	if(!is_array($local) || ($local['gateway'] ?? '') !== 'paypal') return 'failed';

	// capture with idempotency key: PayPal-Request-Id guarantees that a retry
	// of the same capture cannot charge the buyer twice.
	$captureReqId = 'cap-'.substr($paypalOrderId, 0, 40);
	list($cCode, $capture) = $request('POST', $apiBase.'/v2/checkout/orders/'.urlencode($paypalOrderId).'/capture', $accessToken, '{}', $captureReqId);

	// network-level failure (curl error / 5xx): retry once with the SAME
	// idempotency key — safe by design.
	if(!is_array($capture) && ((int)$cCode === 0 || (int)$cCode >= 500)) {
		sleep(1);
		list($cCode, $capture) = $request('POST', $apiBase.'/v2/checkout/orders/'.urlencode($paypalOrderId).'/capture', $accessToken, '{}', $captureReqId);
	}

	// helper: applies all COMPLETED captures and reports the delivery outcome
	$applyCaptures = function($orderData, $fallbackToken) use ($vipShop) {
		$deliveredAny = false;
		$capturedAny = false;
		foreach($orderData['purchase_units'] ?? array() as $unit) {
			$unitToken = $unit['custom_id'] ?? $fallbackToken;
			foreach($unit['payments']['captures'] ?? array() as $cap) {
				if(strtoupper((string)($cap['status'] ?? '')) != 'COMPLETED') continue;
				$capturedAny = true;
				$capId = $cap['id'] ?? '';
				$value = $cap['amount']['value'] ?? 0;
				$currency = $cap['amount']['currency_code'] ?? '';
				try {
					if(check_value($capId) && self::applyCapture($vipShop, $unitToken, $capId, $value, $currency)) $deliveredAny = true;
				} catch(\Throwable $error) {
					// Browser return shows the existing pending-delivery notice; webhooks retry.
					@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL DELIVERY RETRY] ['.$fallbackToken."]\n", FILE_APPEND | LOCK_EX);
				}
			}
		}
		if(!$capturedAny) return 'failed';
		return $deliveredAny ? 'delivered' : 'captured';
	};

	// ORDER_ALREADY_CAPTURED (PayPal returns HTTP 422): read existing captures
	// from the order so the delivery still happens (idempotent path).
	$alreadyCaptured = (int)$cCode === 422 && in_array('ORDER_ALREADY_CAPTURED', array_column($capture['details'] ?? [], 'issue'), true);
	if($alreadyCaptured) {
		list($gCode, $paypalOrder) = $request('GET', $apiBase.'/v2/checkout/orders/'.urlencode($paypalOrderId), $accessToken);
		if(!is_array($paypalOrder)) return 'failed';
		return $applyCaptures($paypalOrder, $orderToken);
	}

	if(!is_array($capture) || (int)$cCode < 200 || (int)$cCode >= 300) {
		@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL CAPTURE FAIL] ['.$orderToken.'] order:'.$paypalOrderId.' http:'.$cCode."\n", FILE_APPEND);
		return 'failed';
	}

	$status = $capture['status'] ?? $capture['state'] ?? '';
	if(strtoupper((string)$status) != 'COMPLETED') {
		@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL CAPTURE NOT COMPLETED] ['.$orderToken.'] status:'.$status."\n", FILE_APPEND);
		return 'failed';
	}

	return $applyCaptures($capture, $orderToken);
}

/** Verify a refund resource and its original capture before reversing the pinned reward. */
public static function refundCapture($vipShop, $apiBase, $accessToken, $refundId, ?callable $request = null): string {
	if(!is_string($refundId) || !preg_match('/\A[A-Za-z0-9]{1,100}\z/D', $refundId)) throw new \RuntimeException('Invalid PayPal refund reference.');
	self::assertApiUrl($apiBase.'/v2/payments/refunds/'.$refundId);
	$request = $request ?? [self::class, 'http'];
	list($code, $refund) = $request('GET', $apiBase.'/v2/payments/refunds/'.$refundId, $accessToken);
	if((int)$code !== 200 || !is_array($refund) || ($refund['id'] ?? '') !== $refundId || ($refund['status'] ?? '') !== 'COMPLETED') throw new \RuntimeException('PayPal refund lookup requires retry.');

	// PAYMENT.CAPTURE.REFUNDED contains a refund, whose authenticated "up" link identifies the capture.
	// https://developer.paypal.com/api/payments/v2/refunds-get
	$captureId = null;
	foreach($refund['links'] ?? array() as $link) {
		if(!is_array($link) || ($link['rel'] ?? '') !== 'up' || ($link['method'] ?? 'GET') !== 'GET' || !is_string($link['href'] ?? null)) continue;
		$parts = parse_url($link['href']);
		if(!$parts || ($parts['scheme'] ?? '') !== 'https' || !in_array($parts['host'] ?? '', array('api-m.paypal.com', 'api-m.sandbox.paypal.com'), true)
			|| isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment'])
			|| !preg_match('/\A\/v2\/payments\/captures\/([A-Za-z0-9]{1,100})\z/D', $parts['path'] ?? '', $match)) continue;
		if($captureId !== null && $captureId !== $match[1]) throw new \RuntimeException('PayPal refund has conflicting capture references.');
		$captureId = $match[1];
	}
	if($captureId === null) throw new \RuntimeException('PayPal refund has no verified capture reference.');
	list($code, $capture) = $request('GET', $apiBase.'/v2/payments/captures/'.$captureId, $accessToken);
	if((int)$code !== 200 || !is_array($capture) || ($capture['id'] ?? '') !== $captureId) throw new \RuntimeException('PayPal refunded capture lookup failed.');
	$paypalOrderId = $capture['supplementary_data']['related_ids']['order_id'] ?? null;
	if(!is_string($paypalOrderId) || !preg_match('/\A[A-Za-z0-9]{1,100}\z/D', $paypalOrderId)) throw new \RuntimeException('PayPal refunded capture has no order reference.');
	list($code, $paypalOrder) = $request('GET', $apiBase.'/v2/checkout/orders/'.$paypalOrderId, $accessToken);
	if((int)$code !== 200 || !is_array($paypalOrder) || ($paypalOrder['id'] ?? '') !== $paypalOrderId) throw new \RuntimeException('PayPal refunded order lookup failed.');
	$orderToken = null;
	foreach($paypalOrder['purchase_units'] ?? array() as $unit) {
		foreach($unit['payments']['captures'] ?? array() as $entry) {
			if(($entry['id'] ?? '') !== $captureId) continue;
			if($orderToken !== null && $orderToken !== ($unit['custom_id'] ?? null)) throw new \RuntimeException('PayPal refunded order has conflicting purchase references.');
			$orderToken = $unit['custom_id'] ?? null;
		}
	}
	if(!is_string($orderToken) || !preg_match('/\A[a-f0-9]{64}\z/Di', $orderToken)) return 'unrelated';
	$order = $vipShop->getOrderByToken($orderToken);
	if(!is_array($order)) return 'unrelated';
	if(($order['gateway'] ?? '') !== 'paypal' || ($order['gateway_txn_id'] ?? '') !== $captureId) throw new \RuntimeException('PayPal refund does not match the recorded purchase payment.');
	$currency = strtoupper((string)($capture['amount']['currency_code'] ?? ''));
	$capturedAmount = $capture['amount']['value'] ?? null;
	$refundAmount = $refund['amount']['value'] ?? null;
	if($currency !== strtoupper((string)$order['currency']) || $currency !== strtoupper((string)($refund['amount']['currency_code'] ?? ''))
		|| !is_numeric($capturedAmount) || !is_numeric($refundAmount) || !is_finite((float)$capturedAmount) || !is_finite((float)$refundAmount)
		|| (float)$capturedAmount <= 0 || (float)$refundAmount <= 0 || (float)$refundAmount > (float)$capturedAmount + 0.009
		|| abs((float)$capturedAmount - (float)$order['price']) >= 0.01) throw new \RuntimeException('PayPal refunded amount or currency mismatch.');
	$status = $capture['status'] ?? '';
	if($status === 'PARTIALLY_REFUNDED') {
		@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL PARTIAL REFUND REVIEW] ['.$orderToken.'] capture:'.$captureId.' refund:'.$refundId."\n", FILE_APPEND | LOCK_EX);
		return 'review';
	}
	if($status !== 'REFUNDED') throw new \RuntimeException('PayPal capture is not fully refunded; retry or review required.');
	return $vipShop->refundOrder($orderToken) === 'review' ? 'review' : 'refunded';
}

private static function assertApiUrl($url): void {
	$parts = is_string($url) ? parse_url($url) : false;
	if(!$parts || ($parts['scheme'] ?? '') !== 'https' || !in_array($parts['host'] ?? '', ['api-m.paypal.com','api-m.sandbox.paypal.com'], true)
		|| isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) throw new \InvalidArgumentException('Invalid PayPal API URL.');
}
}
