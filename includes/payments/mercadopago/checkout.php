<?php
/* ============================================================
   BUYER REDIRECT (creates the checkout)
   ============================================================ */
if(($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && check_value($_GET['token'] ?? null)) {
	$token = $_GET['token'];
	if(!preg_match('/^[a-f0-9]{64}$/i', $token)) die('Invalid order.');
	$order = $vipShop->getOrderByToken($token);
	if(!is_array($order)) die('Order not found.');
	if((int)$order['delivered'] === 1) {
		header('Location: '.__BASE_URL__.'usercp/vipshop');
		die();
	}
	if($order['gateway'] != 'mercadopago') die('Invalid gateway for this order.');
	if(!check_value($accessToken)) die('MercadoPago is not configured.');

	$itemTitle = $order['product_name'].' - '.$order['username'];
	$itemPrice = number_format((float)$order['price'], 2, '.', '');
	$successUrl = $vipShop->mercadopagoReturnUrl('success');
	$pendingUrl = $vipShop->mercadopagoReturnUrl('pending');
	$failureUrl = $vipShop->mercadopagoReturnUrl('failure',$token);

	$checkoutUrl = null;
	$idemKey = strtoupper(bin2hex(random_bytes(16)));

	$payerEmail = '';
	try {
		$common = new common();
		$userid = $common->retrieveUserID($order['username']);
		if((int)$userid > 0) {
			$accountInfo = $common->accountInformation($userid);
			if(is_array($accountInfo) && check_value($accountInfo[_CLMN_EMAIL_] ?? null)) {
				$payerEmail = (string)$accountInfo[_CLMN_EMAIL_];
			}
		}
	} catch(Exception $ex) { $payerEmail = ''; }

	/* ------------- STRATEGY 1: Orders API ------------- */
	$ordersBody = array(
		'type' => 'online',
		'external_reference' => $token,
		'total_amount' => $itemPrice,
		'items' => array(
			array(
				'title' => $itemTitle,
				'description' => 'Order ref: '.$token,
				'quantity' => 1,
				'unit_price' => $itemPrice,
			),
		),
		'transactions' => array(
			'payments' => array(
				array(
					'amount' => $itemPrice,
					'payment_method' => array(
						'id' => 'account_money',
						'type' => 'account_money',
					),
				),
			),
		),
	);

	if(check_value($payerEmail)) $ordersBody['payer'] = array('email' => $payerEmail);

	list($oCode, $ordersResp) = $mpClient->request('POST', 'https://api.mercadopago.com/v1/orders', json_encode($ordersBody), array('X-Idempotency-Key: '.$idemKey));

	if(is_array($ordersResp)) {
		$checkoutUrl = $ordersResp['checkout_url'] ?? null;
	}

	if(!check_value($checkoutUrl)) {
		/* ------------- STRATEGY 2: Checkout Pro ------------- */
		$preference = array(
			'items' => array(
				array(
					'title' => $itemTitle,
					'description' => 'Order ref: '.$token,
					'category_id' => 'gaming',
					'quantity' => 1,
					'unit_price' => (float)$itemPrice,
					'currency_id' => $currencyCode,
				),
			),
			'external_reference' => $token,
			'back_urls' => array(
				'success' => $successUrl,
				'pending' => $pendingUrl,
				'failure' => $failureUrl,
			),
			'notification_url' => $vipShop->mercadopagoWebhookUrl(),
		);

		list($pCode, $pref) = $mpClient->request('POST', 'https://api.mercadopago.com/checkout/preferences', json_encode($preference));
		if(is_array($pref)) {
			$checkoutUrl = $sandbox ? ($pref['sandbox_init_point'] ?? null) : null;
			if(!check_value($checkoutUrl)) $checkoutUrl = $pref['init_point'] ?? null;
		}
		if(!check_value($checkoutUrl)) {
			@file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [MP CREATE CHECKOUT FAIL] ['.$token.'] orders_http:'.$oCode.' pref_http:'.$pCode."\n", FILE_APPEND);
			die('Could not create a MercadoPago payment session, please try again.');
		}
	}

	header('Location: '.$checkoutUrl);
	die();
}
