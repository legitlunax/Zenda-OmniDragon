<?php
require_once dirname(__DIR__,2).'/backend/src/Payments/CallbackUrls.php';
/** Tebex Headless checkout and signed payment validation. No browser-supplied rewards. */
class VIPShopTebex {
	public static function parseMappings(array $cfg, array $rows, bool $validateOffering = true) {
		$products = array();
		foreach(array_merge($cfg['vips'] ?? array(), $cfg['coins'] ?? array()) as $p) $products[$p['code']] = $p;
		$map = $used = array();
		foreach($rows as $row) {
			if(!is_array($row)) throw new Exception('Invalid Tebex package mapping.');
			$code = $row['code'] ?? '';
			$variant = trim((string)($row['variant'] ?? ''));
			$id = trim((string)($row['package'] ?? ''));
			if($id === '' && $variant === '') continue;
			if(!is_string($code) || !isset($products[$code]) || !preg_match('/^[1-9][0-9]*$/D', $variant) || !preg_match('/^[1-9][0-9]{0,14}$/D', $id)) throw new Exception('Each Tebex row needs a product, positive duration/multiplier and numeric package ID.');
			$p = $products[$code];
			$isVip = isset($p['level']);
			if($validateOffering && (($isVip && !in_array((int)$variant, $cfg['vip_durations'] ?? array(7,15,30,60,90,365), true)) || (!$isVip && (int)$variant > (int)($cfg['coins_max_multiplier'] ?? 100)))) throw new Exception('Tebex duration or coin multiplier is not offered by the shop.');
			if(isset($map[$code][$variant]) || isset($used[$id])) throw new Exception('Duplicate Tebex mapping: use a different package for each exact benefit.');
			$map[$code][$variant] = $id;
			$used[$id] = true;
		}
		return $map;
	}

	public static function ready(array $cfg) {
		return !empty($cfg['gateways']['tebex']) && !empty($cfg['tebex_public_token'])
			&& !empty($cfg['tebex_webhook_secret']) && !empty($cfg['tebex_packages']);
	}

	/** One pre-created, one-time Tebex package per exact shop benefit. */
	public static function packageFor(array $cfg, $code, $variant) {
		$id = $cfg['tebex_packages'][$code][(string)$variant] ?? '';
		if(!is_scalar($id) || !preg_match('/^[1-9][0-9]{0,14}$/D', (string)$id)) {
			throw new Exception('This VIP duration or coin quantity has no Tebex package configured. Please choose another option or payment method.');
		}
		return (string)$id;
	}

	public static function verifySignature($raw, $signature, $secret) {
		return is_string($signature) && is_string($secret) && $secret !== ''
			&& preg_match('/^[a-f0-9]{64}$/Di', $signature)
			&& hash_equals(hash_hmac('sha256', hash('sha256', $raw), $secret), strtolower($signature));
	}

	public static function binding(array $order) {
		$b = json_decode($order['tebex_binding'] ?? '', true);
		if(!is_array($b) || !preg_match('/^[1-9][0-9]{0,14}$/D', (string)($b['package_id'] ?? ''))
			|| !preg_match('/^[a-f0-9]{64}$/D', (string)($b['key'] ?? ''))) throw new Exception('Missing Tebex order binding.');
		return $b;
	}

	/** Called only for an authenticated, locked order. HTTP adapter is injectable for tests. */
	public static function checkout(array $cfg, array $order, $baseUrl, $ip, $request = null) {
		if(!self::ready($cfg)) throw new Exception('Tebex is not configured or is disabled.');
		$b = self::binding($order);
		$request = $request ?: function($method, $path, $body) use ($cfg) {
			return self::request($method, $path, $body, $cfg);
		};
		$accountPath = '/accounts/'.rawurlencode($cfg['tebex_public_token']);
		$package = call_user_func($request, 'GET', $accountPath.'/packages/'.$b['package_id'], null);
		if((string)($package['id'] ?? '') !== $b['package_id'] || ($package['type'] ?? '') !== 'single') {
			throw new Exception('The configured Tebex package must be an existing one-time package.');
		}
		if(!filter_var($ip, FILTER_VALIDATE_IP)) throw new Exception('Invalid checkout IP address.');
		$return = rtrim($baseUrl, '/').'/usercp/vipshop/';
		$custom = array('vipshop_order' => $order['order_token'], 'vipshop_key' => $b['key'], 'vipshop_account' => $order['username']);
		$payload = array('complete_url' => \WebEngine\Backend\Payments\CallbackUrls::resolve($cfg['tebex_return_url']??'', $return.'?tb=return'), 'cancel_url' => \WebEngine\Backend\Payments\CallbackUrls::resolve($cfg['tebex_cancel_url']??'', $return.'?tb=cancel'),
			'complete_auto_redirect' => true, 'ip_address' => $ip, 'custom' => $custom);
		if(($b['identity_mode'] ?? 'username') === 'username') $payload['username'] = $order['username'];
		$basket = call_user_func($request, 'POST', $accountPath.'/baskets', $payload);
		$ident = $basket['ident'] ?? '';
		if(!is_string($ident) || !preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $ident)) throw new Exception('Tebex did not return a valid basket.');
		if(($b['identity_mode'] ?? 'username') === 'username' && strcasecmp((string)($basket['username'] ?? ''), $order['username']) !== 0) {
			throw new Exception('Tebex did not accept the account username. Check the store identity mode in AdminCP.');
		}
		$add = array('package_id' => $b['package_id'], 'quantity' => 1);
		if(!empty($b['username_variable'])) $add['variable_data'] = array($b['username_variable'] => $order['username']);
		$basket = call_user_func($request, 'POST', '/baskets/'.rawurlencode($ident).'/packages', $add);
		$packages = $basket['packages'] ?? array();
		if(count($packages) !== 1 || (string)($packages[0]['id'] ?? '') !== $b['package_id'] || (int)($packages[0]['in_basket']['quantity'] ?? 0) !== 1) {
			throw new Exception('Tebex did not confirm the selected package.');
		}
		$url = $basket['links']['checkout'] ?? '';
		if(!self::validCheckoutUrl($url)) throw new Exception('Tebex returned an invalid checkout link.');
		return array('basket' => $ident, 'url' => $url);
	}

	public static function validCheckoutUrl($url) {
		if(!is_string($url)) return false;
		$p = parse_url($url);
		return $p && ($p['scheme'] ?? '') === 'https' && in_array(strtolower($p['host'] ?? ''), array('checkout.tebex.io', 'pay.tebex.io'), true)
			&& !isset($p['user']) && !isset($p['pass']) && !isset($p['port']) && strlen($url) <= 1000;
	}

	public static function request($method, $path, $body, array $cfg = array()) {
		$ch = curl_init('https://headless.tebex.io/api'.$path);
		curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => array('Accept: application/json', 'Content-Type: application/json'),
			CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2));
		// Some Headless stores require creator authentication for basket creation.
		// Credentials are sent only to the fixed Tebex API host; redirects stay disabled.
		if(!empty($cfg['tebex_public_token']) && !empty($cfg['tebex_private_key'])) {
			curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
			curl_setopt($ch, CURLOPT_USERPWD, $cfg['tebex_public_token'].':'.$cfg['tebex_private_key']);
		}
		if($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
		$raw = curl_exec($ch);
		$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		if($raw === false || $status < 200 || $status >= 300) {
			$error = json_decode((string)$raw, true);
			if(in_array(($error['detail'] ?? ''), array('Basic auth credentials are required', 'Invalid auth credentials provided'), true) || $status === 401) {
				throw new VIPShopTebexAuthException('Tebex requires valid Public Token and Private Key credentials. Configure them in AdminCP > VIP Store > Tebex.');
			}
			throw new Exception('Tebex checkout is unavailable (HTTP '.(int)$status.'). Check the public token, package and store settings, then retry.');
		}
		$data = json_decode($raw, true);
		if(!is_array($data)) throw new Exception('Invalid response from Tebex.');
		return $data['data'] ?? $data;
	}

	/** Verify exact purchased package and immutable recipient before the delivery transaction. */
	public static function validatePayment(array $event, array $order) {
		$b = self::binding($order);
		$s = $event['subject'] ?? array();
		$c = $s['custom'] ?? array();
		if(($event['type'] ?? '') !== 'payment.completed' || (int)($s['status']['id'] ?? 0) !== 1
			|| ($s['payment_sequence'] ?? '') !== 'oneoff' || !empty($s['recurring_payment_reference'])) throw new Exception('Payment is not a completed one-time purchase.');
		if($order['gateway'] !== 'tebex' || !is_array($c) || ($c['vipshop_order'] ?? '') !== $order['order_token']
			|| ($c['vipshop_account'] ?? '') !== $order['username'] || !is_string($c['vipshop_key'] ?? null)
			|| !hash_equals($b['key'], $c['vipshop_key'])) throw new Exception('Tebex order binding mismatch.');
		$products = $s['products'] ?? array();
		if(!is_array($products) || count($products) !== 1) throw new Exception('Unexpected Tebex package count.');
		$p = reset($products);
		if((string)($p['id'] ?? '') !== $b['package_id'] || (string)($p['quantity'] ?? '') !== '1'
			|| !empty($p['expires_at'])) throw new Exception('Tebex package or quantity mismatch.');
		if(($b['identity_mode'] ?? 'username') === 'username') {
			$name = $p['username']['username'] ?? $s['customer']['username']['username'] ?? '';
			if(!is_string($name) || strcasecmp($name, $order['username']) !== 0) throw new Exception('Tebex player username mismatch.');
		}
		$txn = $s['transaction_id'] ?? '';
		if(!is_string($txn) || !preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', $txn)) throw new Exception('Invalid Tebex transaction.');
		if((int)$order['delivered'] === 1 && !empty($order['gateway_txn_id']) && $order['gateway_txn_id'] !== $txn) throw new Exception('Another payment was received for an already delivered order; manual review required.');
		return $txn;
	}
}

class VIPShopTebexAuthException extends RuntimeException {}
