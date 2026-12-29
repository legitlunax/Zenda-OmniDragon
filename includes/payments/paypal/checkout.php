<?php
/* ============================================================
   BUYER REDIRECT
   ============================================================ */
if(!check_value($_POST) && (check_value($_GET['token'] ?? null) || check_value($_GET['paypalreturn'] ?? null))) {

	/* --- return from PayPal: capture approved REST order --- */
	if(check_value($_GET['paypalreturn'] ?? null) && check_value($_GET['token'] ?? null)) {
		$paypalOrderId = $_GET['token'];
		if(!preg_match('/^[A-Z0-9-]{10,60}$/i', $paypalOrderId)) die('Invalid PayPal order.');
		if(!$restEnabled) die('PayPal REST is not configured.');
		$at = \WebEngine\Backend\Payments\PayPal\Gateway::token($apiBase, $clientId, $clientSecret);
		if(!check_value($at)) die('Could not authenticate with PayPal.');
		$captureResult = \WebEngine\Backend\Payments\PayPal\Gateway::captureOrder($vipShop, $apiBase, $at, $paypalOrderId);
		header('Location: '.__BASE_URL__.'usercp/vipshop?pp='.$captureResult);
		die();
	}

	/* --- our order token: start a payment --- */
	$token = $_GET['token'];
	if(!preg_match('/^[a-f0-9]{64}$/i', $token)) die('Invalid order.');
	$order = $vipShop->getOrderByToken($token);
	if(!is_array($order)) die('Order not found.');
	if((int)$order['delivered'] === 1) {
		header('Location: '.__BASE_URL__.'usercp/vipshop');
		die();
	}
	if($order['gateway'] != 'paypal') die('Invalid gateway for this order.');

	if($restEnabled) {
		/* ------------- REST mode ------------- */
		$at = \WebEngine\Backend\Payments\PayPal\Gateway::token($apiBase, $clientId, $clientSecret);
		if(!check_value($at)) die('Could not authenticate with PayPal.');

		$baseRequest = array(
			'intent' => 'CAPTURE',
			'purchase_units' => array(
				array(
					'custom_id' => $token,
					'description' => $order['product_name'].' - '.$order['username'],
					'amount' => array(
						'currency_code' => strtoupper($order['currency']),
						'value' => number_format((float)$order['price'], 2, '.', ''),
					),
				),
			),
		);

		/* Best-effort GUEST/CARD checkout: payment_method_preference=UNRESTRICTED
		 * is the schema-safe v2 way to allow PayPal Wallet (and the card/guest
		 * option). Note: landing_page=GUEST_CHECKOUT was rejected by PayPal
		 * (400 INVALID_PARAMETER_VALUE), so it is intentionally not used.
		 * Final availability of guest checkout is still decided by PayPal
		 * (merchant account settings, buyer region/risk).
		 * If the first variant is rejected, fall back to the plain layout. */
		$attempts = array(
			array(
				'application_context' => array(
					'brand_name' => $vipShop->shopTitle(),
					'payment_method_preference' => 'UNRESTRICTED',
					'user_action' => 'PAY_NOW',
					'shipping_preference' => 'NO_SHIPPING',
					'return_url' => $vipShop->paypalReturnUrl(),
					'cancel_url' => $vipShop->paypalCancelUrl($token),
				),
			),
			array(
				'application_context' => array(
					'brand_name' => $vipShop->shopTitle(),
					'user_action' => 'PAY_NOW',
					'shipping_preference' => 'NO_SHIPPING',
					'return_url' => $vipShop->paypalReturnUrl(),
					'cancel_url' => $vipShop->paypalCancelUrl($token),
				),
			),
		);

		$approveUrl = null;
		$lastError = '';
		$attemptNo = 0;
		foreach($attempts as $attempt) {
			$attemptNo++;
			$request = array_merge($baseRequest, $attempt);
			// each layout variant is a distinct logical request -> own idempotency key
			$reqId = 'ord-'.$attemptNo.'-'.substr($token, 0, 24);
			list($code, $created) = \WebEngine\Backend\Payments\PayPal\Gateway::http('POST', $apiBase.'/v2/checkout/orders', $at, json_encode($request), $reqId);
			if(is_array($created)) {
				foreach($created['links'] ?? array() as $link) {
					if(($link['rel'] ?? '') == 'approve') $approveUrl = $link['href'];
				}
				if(!check_value($approveUrl) && is_array($created)) {
					$lastError = (isset($created['message']) ? $created['message'] : '');
				}
			} else {
				$lastError = 'http '.$code;
			}
			if(check_value($approveUrl)) break;
		}
		if(!check_value($approveUrl)) {
			@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [PAYPAL CREATE ORDER FAIL] ['.$token.'] '.$lastError."\n", FILE_APPEND);
			die('Could not create a PayPal payment session, please try again.');
		}
		header('Location: '.$approveUrl);
		die();
	}

	/* ------------- legacy mode (email only) ------------- */
	if(!check_value($sellerEmail)) die('PayPal is not configured.');

	header('Content-Type: text/html; charset=utf-8');
	echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Redirecting to PayPal...</title><link rel="stylesheet" href="'.htmlspecialchars($vipShop->siteBaseUrl().'templates/'.config('website_template',true).'/css/components/payment-checkout.css',ENT_QUOTES,'UTF-8').'"></head><body class="mu-payment-checkout-style-003" >';
		echo '<h3 class="mu-payment-checkout-style-002" >Redirecting to PayPal...</h3>';
		echo '<p>If you are not redirected automatically please click the button below.</p>';
		echo '<form action="'.$webscrUrl.'" method="post" id="paypalForm">';
			echo '<input type="hidden" name="cmd" value="_xclick"/>';
			echo '<input type="hidden" name="business" value="'.htmlspecialchars($sellerEmail, ENT_QUOTES).'"/>';
			echo '<input type="hidden" name="item_name" value="'.htmlspecialchars($order['product_name'].' - '.$order['username'], ENT_QUOTES).'"/>';
			echo '<input type="hidden" name="item_number" value="'.htmlspecialchars($order['order_token'], ENT_QUOTES).'"/>';
			echo '<input type="hidden" name="custom" value="'.htmlspecialchars($order['order_token'], ENT_QUOTES).'"/>';
			echo '<input type="hidden" name="amount" value="'.number_format((float)$order['price'], 2, '.', '').'"/>';
			echo '<input type="hidden" name="currency_code" value="'.htmlspecialchars($order['currency'], ENT_QUOTES).'"/>';
			echo '<input type="hidden" name="no_shipping" value="1"/>';
			echo '<input type="hidden" name="no_note" value="1"/>';
			echo '<input type="hidden" name="return" value="'.$vipShop->siteBaseUrl().'usercp/vipshop"/>';
			echo '<input type="hidden" name="cancel_return" value="'.$vipShop->paypalCancelUrl($order['order_token']).'">';
			echo '<input type="hidden" name="rm" value="2"/>';
			echo '<input type="hidden" name="notify_url" value="'.$vipShop->paypalWebhookUrl().'"/>';
			echo '<input class="mu-payment-checkout-style-001" type="submit" value="Continue to PayPal" />';
		echo '</form>';
		echo '<script>document.getElementById("paypalForm").submit();</script>';
	echo '</body></html>';
	die();
}

