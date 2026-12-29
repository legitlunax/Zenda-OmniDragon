<?php
/** MercadoPago notifications: always verify resources using the authenticated API. */
class MercadoPagoWebhook {
	private $shop;
	private $http;
	private $log;

	public function __construct($shop, callable $http, callable $log) {
		$this->shop = $shop;
		$this->http = $http;
		$this->log = $log;
	}

	private function get($path) {
		list($code, $data) = call_user_func($this->http, 'GET', 'https://api.mercadopago.com'.$path);
		if($code !== 200 || !is_array($data)) throw new RuntimeException('MercadoPago resource lookup failed (HTTP '.(int)$code.').');
		return $data;
	}

	private function matchesAmount($expected, $actual) {
		return is_numeric($expected) && is_numeric($actual) && (float)$expected > 0 && abs((float)$expected - (float)$actual) < 0.01;
	}

	private function localOrder($reference) {
		if(!is_string($reference) || !preg_match('/^[a-f0-9]{64}$/i', $reference)) return null;
		$order = $this->shop->getOrderByToken($reference);
		return is_array($order) && $order['gateway'] === 'mercadopago' ? $order : null;
	}

	/** Conversion is accepted only after checking MP's original preference and merchant order. */
	private function verifyConvertedPayment($order, $payment) {
		$id = (string)($payment['order']['id'] ?? '');
		if(!preg_match('/^[0-9]+$/', $id)) throw new RuntimeException('Converted payment has no merchant order.');
		$merchant = $this->get('/merchant_orders/'.$id);
		if((string)($merchant['id'] ?? '') !== $id || ($merchant['external_reference'] ?? '') !== $order['order_token']) throw new RuntimeException('Merchant order reference mismatch.');
		if((string)($merchant['collector']['id'] ?? '') !== (string)($payment['collector_id'] ?? '')) throw new RuntimeException('Merchant order collector mismatch.');
		$matched = false;
		foreach(($merchant['payments'] ?? array()) as $entry) {
			if((string)($entry['id'] ?? '') === (string)$payment['id'] && ($entry['status'] ?? '') === 'approved' && $this->matchesAmount($entry['transaction_amount'] ?? null, $payment['transaction_amount'] ?? null)) $matched = true;
		}
		if(!$matched || !$this->matchesAmount($merchant['total_amount'] ?? null, $payment['transaction_amount'] ?? null) || (float)($merchant['paid_amount'] ?? 0) + 0.009 < (float)$merchant['total_amount']) throw new RuntimeException('Converted payment does not cover the merchant order.');
		$preferenceId = (string)($merchant['preference_id'] ?? '');
		if(!preg_match('/^[a-zA-Z0-9-]+$/', $preferenceId)) throw new RuntimeException('Missing checkout preference.');
		$preference = $this->get('/checkout/preferences/'.$preferenceId);
		if(($preference['external_reference'] ?? '') !== $order['order_token'] || (string)($preference['collector_id'] ?? '') !== (string)($payment['collector_id'] ?? '')) throw new RuntimeException('Checkout preference does not match the purchase.');
		$total = 0;
		$items = $preference['items'] ?? array();
		if(!is_array($items) || !$items) throw new RuntimeException('Checkout has no items.');
		foreach($items as $item) {
			if(strtoupper((string)($item['currency_id'] ?? '')) !== strtoupper($order['currency']) || !is_numeric($item['unit_price'] ?? null) || !is_numeric($item['quantity'] ?? null) || (float)$item['quantity'] <= 0 || (float)$item['unit_price'] <= 0) throw new RuntimeException('Checkout item currency or amount mismatch.');
			$total += (float)$item['unit_price'] * (float)$item['quantity'];
		}
		if(!$this->matchesAmount($order['price'], $total)) throw new RuntimeException('Original checkout price does not match the purchase.');
		call_user_func($this->log, 'conversion_verified', $order['order_token'].' payment='.$payment['id'].' original='.$total.' '.$order['currency'].' paid='.$payment['transaction_amount'].' '.$payment['currency_id']);
	}

	private function deliver($order, $txn) {
		$this->shop->completeVerifiedOrder($order['order_token'], (string)$txn, 'mercadopago');
		call_user_func($this->log, 'payment_verified', $order['order_token'].' transaction='.$txn);
		return array(200, 'ok');
	}

	private function payment($id) {
		if(!preg_match('/^[0-9]+$/', $id)) return array(400, 'invalid_payment_id');
		$payment = $this->get('/v1/payments/'.$id);
		if((string)($payment['id'] ?? '') !== $id) throw new RuntimeException('Payment ID mismatch.');
		$order = $this->localOrder($payment['external_reference'] ?? null);
		if(!$order) return array(200, 'unrelated_payment');
		$status = $payment['status'] ?? '';
		if($status === 'refunded' || $status === 'charged_back') {
			if((string)($order['gateway_txn_id'] ?? '') !== $id || (int)$order['delivered'] !== 1) return array(200, 'ignored');
			$result = $this->shop->refundOrder($order['order_token']);
			if($result === 'review') {
				call_user_func($this->log, 'refund_review', $order['order_token'].' transaction='.$id.' VIP retained for staff review');
				return array(200, 'refund_review');
			}
			return array(200, 'refunded');
		}
		if($status !== 'approved') return array(200, 'pending_or_unapproved');
		if((float)($payment['transaction_amount_refunded'] ?? 0) > 0) throw new RuntimeException('Refunded amount requires manual review.');
		if(strtoupper((string)($payment['currency_id'] ?? '')) === strtoupper($order['currency'])) {
			if(!$this->matchesAmount($order['price'], $payment['transaction_amount'] ?? null)) throw new RuntimeException('Payment amount mismatch.');
		} else {
			$this->verifyConvertedPayment($order, $payment);
		}
		return $this->deliver($order, $id);
	}

	private function order($id) {
		if(!preg_match('/^[a-zA-Z0-9]+$/', $id)) return array(400, 'invalid_order_id');
		$remote = $this->get('/v1/orders/'.$id);
		if((string)($remote['id'] ?? '') !== $id) throw new RuntimeException('Order ID mismatch.');
		$order = $this->localOrder($remote['external_reference'] ?? null);
		if(!$order) return array(200, 'unrelated_order');
		if(($remote['status'] ?? '') !== 'processed' || ($remote['status_detail'] ?? '') !== 'accredited') return array(200, 'pending_or_unapproved');
		if(strtoupper((string)($remote['currency_id'] ?? '')) !== strtoupper($order['currency']) || !$this->matchesAmount($order['price'], $remote['total_amount'] ?? null) || !$this->matchesAmount($order['price'], $remote['total_paid_amount'] ?? null)) throw new RuntimeException('Orders API currency or amount mismatch.');
		$payments = $remote['transactions']['payments'] ?? array();
		if(!is_array($payments) || !$payments) throw new RuntimeException('Order has no accredited transactions.');
		$total = 0;
		foreach($payments as $payment) {
			if(($payment['status'] ?? '') !== 'processed' || ($payment['status_detail'] ?? '') !== 'accredited') throw new RuntimeException('Order transaction is not accredited.');
			$total += (float)($payment['paid_amount'] ?? 0);
		}
		if(!$this->matchesAmount($order['price'], $total)) throw new RuntimeException('Order transactions do not cover the purchase.');
		return $this->deliver($order, $id);
	}

	public function handle($payload) {
		if(!is_array($payload)) return array(400, 'invalid_json');
		$type = $payload['type'] ?? '';
		$action = $payload['action'] ?? '';
		$id = $payload['data']['id'] ?? $payload['resource']['id'] ?? null;
		if(!is_string($id) && !is_int($id)) return array(400, 'missing_resource_id');
		try {
			if($type === 'payment' || (is_string($action) && strpos($action, 'payment.') === 0) || $action === 'payment') {
				$result = $this->payment((string)$id);
			} elseif($type === 'order' || (is_string($action) && strpos($action, 'order.') === 0)) {
				$result = $this->order((string)$id);
			} else {
				$result = array(200, 'ignored');
			}
			call_user_func($this->log, 'webhook_result', 'resource='.$id.' result='.$result[1]);
			return $result;
		} catch(Throwable $ex) {
			$reference = null;
			try {
				// Legacy direct includes may have no backend autoloader or observer installed.
				if(class_exists(\WebEngine\Backend\Support\ErrorHandler::class)) {
					$reference = \WebEngine\Backend\Support\ErrorHandler::report($ex,'payments.mercadopago','webhook','PAYMENT_CONFIRMATION_FAILED');
				}
			} catch(Throwable $ignored) { }
			// Keep the injected callback's event/argument contract without forwarding provider or SQL text.
			call_user_func($this->log, 'webhook_failed', 'PAYMENT_CONFIRMATION_FAILED'.($reference !== null ? ' reference='.$reference : ''));
			return array(503, 'retry');
		}
	}
}
