<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 *
 * VIPShop
 * Temporal VIP ranks + cash coins shop with real money payments.
 *
 * @version 1.0.0
 * @author WebEngine
 */

require_once __DIR__.'/tebex/Gateway.php';
require_once __DIR__.'/paymentwall/Gateway.php';
require_once dirname(__DIR__).'/backend/autoload.php';

if(!function_exists('check_value')) {
	function check_value($value) {
		if(is_array($value) || $value instanceof \Countable) return count($value) > 0;
		if(is_object($value)) return true;
		return ($value !== null && $value !== '') || $value === '0' || $value === 0;
	}
}

class VIPShop {

	private $_config = array();
	private $_dbMuOnline;
	private $_origin;
	private $_currencies;

	function __construct($database = null, ?array $configuration = null, string $origin = 'MuOnline') {
		if(!in_array($origin, array('MuOnline', 'Me_MuOnline'), true)) throw new InvalidArgumentException('Invalid store database origin.');
		$this->_dbMuOnline = $database ?? Connection::Database($origin);
		$this->_origin = $origin;
		$cfg = $configuration ?? loadConfig('vipshop');
		if(!is_array($cfg)) throw new Exception('VIPShop configuration could not be loaded (includes/config/vipshop.json).');
		$this->_config = array_replace($cfg, \WebEngine\Backend\Commerce\VipConfiguration::resolve($cfg));
	}

	private function currencies() {
		if($this->_currencies === null) $this->_currencies = new \WebEngine\Backend\Commerce\CreditCurrencies($this->_dbMuOnline, null, $this->_origin);
		return $this->_currencies;
	}

	/** Central currency IDs remain attached to a purchase after store settings change. */
	public function creditReference($type): string {
		if(!is_string($type)) throw new DomainException('Select a configured currency.');
		$reference = preg_match('/\Acredit:[1-9][0-9]*\z/D', $type)
			? $type : $this->currencies()->legacyReference((string)$type, $this->_config);
		$config = $this->currencies()->resolve($reference);
		if(($config['config_user_col_id'] ?? '') === 'character') throw new DomainException('VIP Store currencies must identify an account, not a character.');
		return $reference;
	}

	public function accountCurrencyLabels(): array {
		return $this->currencies()->choices(true);
	}

	public function currencyTitle($type): string {
		$config = $this->currencies()->resolve($this->creditReference($type));
		return (string)$config['config_title'];
	}

	# ============================================================
	# CONFIG HELPERS
	# ============================================================

	public function isActive() {
		return (bool)($this->_config['active'] ?? false);
	}

	public function shopTitle() {
		return $this->_config['shop_title'] ?? 'VIP Store';
	}

	public function shopCurrency() {
		return strtoupper($this->_config['currency'] ?? 'USD');
	}

	/**
	 * display symbol for the shop currency (defaults to $)
	 */
	public function currencySymbol() {
		$map = array('USD' => '$', 'EUR' => '€', 'GBP' => '£', 'ARS' => '$', 'ARS$' => '$');
		$cur = $this->shopCurrency();
		if(array_key_exists($cur, $map)) return $map[$cur];
		// "XXX$" style entries like "USD$" fall back to $
		if(strlen($cur) > 3 && substr($cur, -1) === '$') return '$';
		return '$';
	}

	/**
	 * max amount multiplier buyers can apply to coin packs
	 */
	public function coinMaxMultiplier() {
		return \WebEngine\Backend\Commerce\ShopOptions::coinMaxMultiplier($this->_config);
	}

	/**
	 * selectable VIP durations (days)
	 */
	public function vipDurations() {
		return \WebEngine\Backend\Commerce\ShopOptions::vipDurations($this->_config);
	}

	/** Shared display metadata by game VIP level, including tiers disabled for sale. */
	public function vipPresentation(int $level): array {
		foreach($this->_config['vips'] ?? array() as $vip) {
			if(is_array($vip) && (int)($vip['level'] ?? 0) === $level) return \WebEngine\Backend\Commerce\VipPerks::presentation($vip);
		}
		return array('description' => '', 'perks' => array());
	}

	/**
	 * current VIP status of an account from the VIP table (levels: 0=off,1,2,3)
	 * returns null when the account does not exist, otherwise:
	 *   array('level' => int, 'expire' => int|null, 'active' => bool)
	 */
	public function currentVipStatus($username) {
		if(!check_value($username)) return null;

		$table = $this->vipTable();
		$idCol = $this->_config['vip_id_col'] ?? 'memb___id';
		$levelCol = $this->_config['vip_level_col'] ?? 'AccountLevel';
		$expireCol = $this->_config['vip_expire_col'] ?? 'AccountExpireDate';
		\WebEngine\Backend\Commerce\VipConfiguration::tableParts($this->_config['vip_table']);
		\WebEngine\Backend\Commerce\VipConfiguration::identifier($idCol);
		\WebEngine\Backend\Commerce\VipConfiguration::identifier($levelCol);
		\WebEngine\Backend\Commerce\VipConfiguration::identifier($expireCol);
		$owner = $this->vipOwner((string)$username);

		try {
			$account = $this->_dbMuOnline->fetchOneOrFail("SELECT TOP 1 [".$idCol."], [".$levelCol."], [".$expireCol."] FROM ".$table." WHERE [".$idCol."] = :id", array('id' => $owner));
		} catch (\Throwable $e) {
			// Fail safe if native VIP columns do not exist in this database (e.g. 97d Classic)
			return array('level' => 0, 'expire' => null, 'active' => false, 'supported' => false);
		}
		if(!is_array($account)) return null;

		$level = (int)($account[$levelCol] ?? 0);
		$expireTimestamp = null;
		if(check_value($account[$expireCol] ?? null)) {
			$t = strtotime((string)$account[$expireCol]);
			if($t !== false) $expireTimestamp = $t;
		}

		$active = ($level > 0 && $expireTimestamp !== null && $expireTimestamp > time());
		return array('level' => $level, 'expire' => $expireTimestamp, 'active' => $active, 'supported' => true);
	}

	/**
	 * true when the account owns an UNEXPIRED vip of a HIGHER level than $targetLevel
	 * (buying lower would downgrade the account)
	 */
	public function canBuyVipLevel($username, $targetLevel) {
		$status = $this->currentVipStatus($username);
		if(!is_array($status) || !$status['active']) return true;
		return ((int)$targetLevel >= (int)$status['level']);
	}

	/**
	 * price per day of a VIP tier (base price / base days), used to convert
	 * leftover days when upgrading to a higher tier. 0 when not found.
	 */
	public function vipDailyPrice($level) {
		foreach($this->vipProducts() as $p) {
			if((int)$p['level'] === (int)$level) {
				return (float)$p['price'] / max(1, (int)$p['days']);
			}
		}
		return 0;
	}

	/**
	 * Account balances and titles share the AdminCP Credits Configurations catalog.
	 */
	public function accountBalances($username) {
		if(!check_value($username)) return array();

		$balances = array();
		foreach($this->accountCurrencyLabels() as $reference => $title) {
			try { $balances[$reference] = $this->currencies()->balance($reference, (string)$username); }
			catch(Throwable $error) {
				$balances[$reference] = null;
				error_log('VIP Shop wallet: '.$reference.' is unavailable.');
			}
		}
		return $balances;
	}

	/**
	 * discount steps (sorted desc) for the given shopping cart type
	 * $type: 'vip' | 'coins'
	 */
	public function discountSteps($type) {
		$key = ($type == 'vip') ? 'vip_discounts' : 'coins_discounts';
		$raw = is_array($this->_config[$key] ?? null) ? $this->_config[$key] : array();

		$steps = array();
		foreach($raw as $step) {
			if(!is_array($step)) continue;
			$from = (int)(($type == 'vip') ? ($step['days_from'] ?? 0) : ($step['multiplier_from'] ?? 0));
			$pct = (float)($step['discount'] ?? 0);
			if($from <= 0) continue;
			if($pct <= 0) continue;
			if($pct > 30) $pct = 30; // hard cap: max 30% as requested
			$steps[] = array('from' => $from, 'percent' => $pct);
		}

		// biggest threshold first, so the first match is the best discount
		usort($steps, function($a, $b) { return $b['from'] <=> $a['from']; });
		return $steps;
	}

	/**
	 * discount percent that applies to this vip day count (0 if none)
	 */
	public function vipDiscountPercent($days) {
		$days = (int)$days;
		foreach($this->discountSteps('vip') as $step) {
			if($days >= $step['from']) return (float)$step['percent'];
		}
		return 0;
	}

	/**
	 * discount percent that applies to this coin multiplier (0 if none)
	 */
	public function coinsDiscountPercent($multiplier) {
		$multiplier = (int)$multiplier;
		foreach($this->discountSteps('coins') as $step) {
			if($multiplier >= $step['from']) return (float)$step['percent'];
		}
		return 0;
	}

	/**
	 * list of active vip products
	 */
	public function vipProducts() {
		$list = array();
		if(!is_array($this->_config['vips'] ?? null)) return $list;
		foreach($this->_config['vips'] as $vip) {
			if(!($vip['active'] ?? false)) continue;
			$list[] = $vip;
		}
		usort($list, function($a, $b) { return (int)$a['order'] <=> (int)$b['order']; });
		return $list;
	}

	/**
	 * list of active coin products
	 */
	public function coinProducts() {
		$list = array();
		if(!is_array($this->_config['coins'] ?? null)) return $list;
		foreach($this->_config['coins'] as $coin) {
			if(!($coin['active'] ?? false)) continue;
			$coin['credit_type'] = $this->creditReference($coin['credit_type'] ?? '');
			$coin['currency_title'] = $this->currencyTitle($coin['credit_type']);
			$list[] = $coin;
		}
		usort($list, function($a, $b) { return (int)$a['order'] <=> (int)$b['order']; });
		return $list;
	}

	/**
	 * find a product by code across both categories
	 */
	public function findProduct($code) {
		if(!check_value($code)) return null;
		foreach($this->vipProducts() as $p) {
			if($p['code'] === $code) {
				$p['product_type'] = 'vip';
				return $p;
			}
		}
		foreach($this->coinProducts() as $p) {
			if($p['code'] === $code) {
				$p['product_type'] = 'coins';
				return $p;
			}
		}
		return null;
	}

	/**
	 * format a price in the shop currency
	 */
	public function formatPrice($price, $currency = null) {
		$currency = $currency ? $currency : $this->shopCurrency();
		return number_format((float)$price, 2, '.', ',') . ' ' . $currency;
	}

	/**
	 * public base URL used for payment callbacks (defaults to the detected site URL)
	 */
	public function siteBaseUrl() {
		$base = trim((string)($this->_config['site_base_url'] ?? ''));
		if(\WebEngine\Backend\Payments\CallbackUrls::example($base)) $base = '';
		if(!check_value($base)) $base = defined('__BASE_URL__') ? __BASE_URL__ : '';
		return rtrim($base, '/') . '/';
	}

	/**
	 * PayPal webhook URL (PayPal will POST checkout events here)
	 */
	public function paypalWebhookUrl() {
		$url = trim((string)($this->_config['paypal_webhook_url'] ?? ''));
		return \WebEngine\Backend\Payments\CallbackUrls::resolve($url,$this->siteBaseUrl().'api/vipshop/paypal.php');
	}

	/**
	 * PayPal return URL (buyer comes back here after approving)
	 */
	public function paypalReturnUrl() {
		$url = trim((string)($this->_config['paypal_return_url'] ?? ''));
		return \WebEngine\Backend\Payments\CallbackUrls::resolve($url,$this->paypalWebhookUrl().'?paypalreturn=1');
	}

	/**
	 * PayPal cancel URL (buyer cancelled the payment)
	 */
	public function paypalCancelUrl($orderToken = '') {
		$url = trim((string)($this->_config['paypal_cancel_url'] ?? ''));
		$url = \WebEngine\Backend\Payments\CallbackUrls::resolve($url,$this->siteBaseUrl().'usercp/vipshop');
		if(check_value($orderToken) && strpos($url, '{order_token}') !== false) {
			$url = str_replace('{order_token}', $orderToken, $url);
		}
		return $url;
	}

	/**
	 * MercadoPago webhook URL (MP will POST payment/order events here)
	 */
	public function mercadopagoWebhookUrl() {
		$url = trim((string)($this->_config['mercadopago_webhook_url'] ?? ''));
		return \WebEngine\Backend\Payments\CallbackUrls::resolve($url,$this->siteBaseUrl().'api/vipshop/mercadopago.php');
	}

	public function mercadopagoReturnUrl(string $state, string $token=''): string {
		$fields=['success'=>'return','pending'=>'pending','failure'=>'cancel'];
		if(!isset($fields[$state]))throw new InvalidArgumentException('Invalid payment return state.');
		$path=$state==='failure'?'usercp/vipshop/pay/'.$token.'/?mp=failure':'usercp/vipshop?mp='.$state;
		$configured=$this->_config['mercadopago_'.$fields[$state].'_url']??'';
		if($state==='failure'&&is_string($configured))$configured=str_replace('{order_token}',rawurlencode($token),$configured);
		return \WebEngine\Backend\Payments\CallbackUrls::resolve($configured, $this->siteBaseUrl().$path);
	}

	public function tebexWebhookUrl(): string {
		return \WebEngine\Backend\Payments\CallbackUrls::resolve($this->_config['tebex_webhook_url']??'', $this->siteBaseUrl().'api/payments/tebex-webhook.php');
	}

	/**
	 * payment methods that are usable right now
	 */
	public function availableGateways() {
		$list = array();
		try {
			$xsolla = \WebEngine\Backend\Payments\Xsolla\Settings::load(backend()->root());
			if($xsolla->ready() && (!$xsolla->sandbox() || (isset($_SESSION['username']) && function_exists('canAccessAdminCP') && canAccessAdminCP($_SESSION['username'])))) $list['xsolla'] = 'Xsolla';
		} catch(Throwable $error) {
			// An unavailable independent provider must not disable existing methods.
		}
		if(VIPShopTebex::ready($this->_config)) $list['tebex'] = 'Tebex';
		if(\WebEngine\Backend\Payments\Stripe\Gateway::ready($this->_config)
			&& (empty($this->_config['stripe_test_mode']) || (isset($_SESSION['username']) && function_exists('canAccessAdminCP') && canAccessAdminCP($_SESSION['username'])))) $list['stripe'] = 'Stripe';
		if(VIPShopPaymentwall::ready($this->_config) && (empty($this->_config['paymentwall_test_mode']) || (isset($_SESSION['username']) && canAccessAdminCP($_SESSION['username'])))) $list['paymentwall'] = 'Paymentwall';
		$gw = is_array($this->_config['gateways'] ?? null) ? $this->_config['gateways'] : array();

		// admin on/off toggles per payment method
		$enabled = function($code) use ($gw) {
			if(!array_key_exists($code, $gw)) return false; // methods require explicit enablement
			return (bool)$gw[$code];
		};

		// PayPal: REST mode needs client id + secret; legacy mode only needs the seller email
		if(
			((check_value($this->_config['paypal_client_id']) && check_value($this->_config['paypal_client_secret']))
				|| check_value($this->_config['paypal_email']))
			&& $enabled('paypal')
		) {
			$list['paypal'] = 'PayPal';
		}
		if(check_value($this->_config['mercadopago_access_token']) && $enabled('mercadopago')) {
			$list['mercadopago'] = 'MercadoPago';
		}
		// Test (Free): admin-only sandbox method to validate VIP/coin delivery
		if($enabled('test')) {
			$isSessionAdmin = (isset($_SESSION['username']) && function_exists('canAccessAdminCP') && canAccessAdminCP($_SESSION['username']));
			if($isSessionAdmin) $list['test'] = 'TEST FREE';
		}
		return $list;
	}

	# ============================================================
	# ORDERS
	# ============================================================

	/**
	 * creates a pending order for a product
	 * returns the order token
	 */
	public function createOrder($userid, $username, $productCode, $gateway, $quantity = 1, $vipDays = null) {
		if(!Validator::UnsignedNumber($userid)) throw new Exception('Invalid account.');
		if(!check_value($username)) throw new Exception('Invalid account.');
		if(!in_array($gateway, array('paypal', 'mercadopago', 'test', 'tebex', 'paymentwall', 'xsolla', 'stripe'), true)) throw new Exception('Invalid payment method.');
		if(!$this->isActive()) throw new Exception('The shop is currently unavailable.');

		$product = $this->findProduct($productCode);
		if(!is_array($product)) throw new Exception('The selected product does not exist.');
		if(!is_string($product['code'] ?? null) || strlen($product['code']) > 50 || !is_string($product['name'] ?? null) || strlen($product['name']) > 100) throw new Exception('The selected product has an invalid code or name. Contact an administrator.');

		if(!in_array($gateway, array_keys($this->availableGateways()), true)) throw new Exception('The selected payment method is not available.');
		if($gateway === 'xsolla' && $this->currencies()->usernameForId((int)$userid) !== $username) throw new Exception('Account ownership could not be verified.');

		$token = bin2hex(random_bytes(32));

		if($product['product_type'] == 'coins') {
			$creditMetadata = $this->currencies()->inspect($product['credit_type']);
			// coin packs: quantity = amount multiplier (1 .. coinMaxMultiplier)
			$quantity = (int)$quantity;
			if($quantity < 1) $quantity = 1;
			if($quantity > $this->coinMaxMultiplier()) $quantity = $this->coinMaxMultiplier();
			$creditsAmount = (int)$product['amount'] * $quantity;
			if($creditsAmount < 1 || $creditsAmount > 2100000000) throw new Exception('The selected currency amount exceeds the supported limit.');
			if($creditsAmount > $creditMetadata['maximum']) throw new Exception('The selected currency amount exceeds its configured balance column limit.');
			$finalPrice = (float)$product['price'] * $quantity;
			$vipLevel = null;
			$vipDaysFinal = null;
		} else {
			// vip: selected duration must be one of the configured ones
			$vipDaysFinal = (int)($vipDays !== null ? $vipDays : (int)$product['days']);
			if(!in_array($vipDaysFinal, $this->vipDurations(), true)) {
				throw new Exception('The selected VIP duration is invalid.');
			}
			$baseDays = max(1, (int)$product['days']);
			$finalPrice = (float)$product['price'] * ($vipDaysFinal / $baseDays);
			$creditsAmount = null;
			$vipLevel = (int)$product['level'];

			// anti-downgrade: never replace an active higher VIP with a lower one
			// (test gateway bypasses it so admins can validate anything)
			if($gateway != 'test' && !$this->canBuyVipLevel($username, $vipLevel)) {
				throw new Exception('You already have a higher VIP active. You can only buy this rank once it expires.');
			}

			// progressive discount: bigger durations get a bigger percentage off
			$discountPct = $this->vipDiscountPercent($vipDaysFinal);
			$finalPrice = $finalPrice * (1 - ($discountPct / 100));
		}

		// coins: progressive discount by multiplier (applied before rounding)
		if($product['product_type'] == 'coins') {
			$discountPct = $this->coinsDiscountPercent($quantity);
			$finalPrice = $finalPrice * (1 - ($discountPct / 100));
		}

		// Test (Free) gateway: price is zero, always, server-side
		if($gateway == 'test') $finalPrice = 0.00;

		$finalPrice = round($finalPrice, 2);

		$data = array(
			'token' => $token,
			'userid' => (int)$userid,
			'username' => $username,
			'code' => $product['code'],
			'type' => $product['product_type'],
			'name' => $product['name'],
			'creditstype' => ($product['product_type'] == 'coins' ? $product['credit_type'] : null),
			'creditsamount' => $creditsAmount,
			'viplevel' => $vipLevel,
			'vipdays' => $vipDaysFinal,
			'price' => $finalPrice,
			'currency' => $this->shopCurrency(),
			'gateway' => $gateway,
			'status' => 'pending',
			'delivered' => 0,
			'ip' => (check_value($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : null),
		);

		$query = "INSERT INTO ".$this->ordersTable()." "
			. "(order_token, user_id, username, product_code, product_type, product_name, credits_type, credits_amount, vip_level, vip_days, price, currency, gateway, status, delivered, ip) "
			. "VALUES "
			. "(:token, :userid, :username, :code, :type, :name, :creditstype, :creditsamount, :viplevel, :vipdays, :price, :currency, :gateway, :status, :delivered, :ip)";

		if($gateway === 'tebex') {
			$package = VIPShopTebex::packageFor($this->_config, $product['code'], $product['product_type'] === 'vip' ? $vipDaysFinal : $quantity);
			$data['binding'] = json_encode(array('package_id' => $package, 'key' => bin2hex(random_bytes(32)), 'identity_mode' => 'username'), JSON_THROW_ON_ERROR);
			$query = str_replace('delivered, ip)', 'delivered, ip, tebex_binding)', $query);
			$query = str_replace(':delivered, :ip)', ':delivered, :ip, :binding)', $query);
		}
		if($gateway === 'xsolla') {
			$variant = $product['product_type'] === 'vip' ? $vipDaysFinal : $quantity;
			$this->_dbMuOnline->transaction(function() use($query, $data, $token, $variant) {
				if(!$this->_dbMuOnline->query($query, $data)) throw new Exception('The order could not be created, please try again.');
				$this->xsolla()->bind($token, (int)$variant);
				$this->currencies()->assertTransactionActive();
			});
		} else {
			$result = $this->_dbMuOnline->query($query, $data);
			if(!$result) throw new Exception('The order could not be created, please try again.');
		}

		return $token;
	}

	/** Independent Xsolla order lifecycle on the store's reward transaction connection. */
	public function xsolla(): \WebEngine\Backend\Payments\Xsolla\Service {
		$settings = \WebEngine\Backend\Payments\Xsolla\Settings::load(backend()->root());
		return new \WebEngine\Backend\Payments\Xsolla\Service($this->_dbMuOnline, $this, $settings, new \WebEngine\Backend\Payments\Xsolla\Client($settings));
	}

	/**
	 * returns one order by token (or null)
	 */
	public function getOrderByToken($token) {
		if(!is_string($token) || trim($token) === '') return null;
		return $this->_dbMuOnline->fetchOneOrFail("SELECT * FROM ".$this->ordersTable()." WHERE order_token = ?", array($token));
	}

	public function paymentwallWebhookUrl(): string {
		return \WebEngine\Backend\Payments\CallbackUrls::resolve($this->_config['paymentwall_webhook_url']??'', $this->siteBaseUrl().'api/payments/paymentwall-webhook.php');
	}

	public function stripeWebhookUrl(): string {
		return \WebEngine\Backend\Payments\CallbackUrls::resolve('', $this->siteBaseUrl().'api/payments/stripe-webhook.php');
	}

	/** Persist the provider session before exposing its URL. Retries reuse that session. */
	public function stripeCheckout(string $token, int $userid, ?\WebEngine\Backend\Payments\Stripe\Gateway $client = null): string {
		if(!$this->isActive() || !isset($this->availableGateways()['stripe'])) throw new DomainException('Stripe checkout is unavailable.');
		if(!preg_match('/\A[a-f0-9]{64}\z/D',$token)) throw new DomainException('Invalid Stripe purchase.');
		$order=$this->getOrderByTokenAndUser($token,$userid);
		if(!is_array($order)||$order['gateway']!=='stripe'||$order['status']!=='pending'||(int)$order['delivered']!==0) throw new DomainException('This Stripe purchase cannot be opened.');
		$client=$client??new \WebEngine\Backend\Payments\Stripe\Gateway($this->_config);
		$binding=(string)($order['gateway_txn_id']??'');
		if($binding!=='') {
			if(!preg_match('/\A(?:live|test):(cs_(?:test|live)_[A-Za-z0-9]+)\z/D',$binding,$match)) throw new DomainException('Invalid saved Stripe checkout.');
			$session=$client->request('GET','/v1/checkout/sessions/'.$match[1]);
		} else {
			$session=$client->create($order,$this->siteBaseUrl());
		}
		$verified=\WebEngine\Backend\Payments\Stripe\Gateway::validateSession($session,$order,!empty($this->_config['stripe_test_mode']),false);
		if(($binding!==''&&$binding!==$verified)||($session['status']??null)!=='open') throw new DomainException('Stripe checkout has completed or expired. Check purchase history or create a new order.');
		$url=\WebEngine\Backend\Payments\Stripe\Gateway::checkoutUrl($session['url']??null);
		$pdo=$this->_dbMuOnline->db;
		if(!$pdo->beginTransaction()) throw new RuntimeException('Could not bind Stripe checkout.');
		try {
			$locked=$this->_dbMuOnline->fetchOneOrFail('SELECT * FROM '.$this->ordersTable().' WITH (UPDLOCK,HOLDLOCK) WHERE order_token = ?',[$token]);
			if(!is_array($locked)||(int)$locked['user_id']!==$userid||$locked['gateway']!=='stripe'||$locked['status']!=='pending'||(int)$locked['delivered']!==0
				|| \WebEngine\Backend\Payments\Stripe\Gateway::validateSession($session,$locked,!empty($this->_config['stripe_test_mode']),false)!==$verified
				|| (!empty($locked['gateway_txn_id'])&&$locked['gateway_txn_id']!==$verified)) throw new DomainException('Stripe purchase changed. Reload purchase history.');
			if(!$this->_dbMuOnline->query('UPDATE '.$this->ordersTable().' SET gateway_txn_id = ?, updated_at = GETDATE() WHERE order_token = ?',[$verified,$token])) throw new RuntimeException('Could not save Stripe checkout.');
			$confirmed=$this->_dbMuOnline->fetchOneOrFail('SELECT gateway_txn_id FROM '.$this->ordersTable().' WHERE order_token = ?',[$token]);
			if(!is_array($confirmed)||$confirmed['gateway_txn_id']!==$verified) throw new RuntimeException('Stripe binding was rolled back.');
			$this->currencies()->assertTransactionActive();
			if(!$pdo->commit()) throw new RuntimeException('Could not commit Stripe checkout.');
		} catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack(); throw $error; }
		return $url;
	}

	public function stripeEvent(array $event, ?\WebEngine\Backend\Payments\Stripe\Gateway $client = null): string {
		return (new \WebEngine\Backend\Payments\Stripe\Service($this,$this->_config,$client??new \WebEngine\Backend\Payments\Stripe\Gateway($this->_config)))->handle($event);
	}

	/** Refunds/disputes are monotonic: block late delivery and retain goods for staff review. */
	public function stripeReview(string $token, array $session): void {
		$pdo=$this->_dbMuOnline->db;
		if(!$pdo->beginTransaction()) throw new RuntimeException('Could not start Stripe review.');
		try {
			$order=$this->_dbMuOnline->fetchOneOrFail('SELECT * FROM '.$this->ordersTable().' WITH (UPDLOCK,HOLDLOCK) WHERE order_token = ?',[$token]);
			if(!is_array($order)||\WebEngine\Backend\Payments\Stripe\Gateway::validateSession($session,$order,!empty($this->_config['stripe_test_mode']))!==($order['gateway_txn_id']??'')) throw new DomainException('Stripe reversal does not match purchase.');
			if($order['status']!=='refunded') {
				if(!$this->_dbMuOnline->query("UPDATE ".$this->ordersTable()." SET status = 'refund_review', updated_at = GETDATE() WHERE order_token = ?",[$token])) throw new RuntimeException('Could not save Stripe review.');
				$confirmed=$this->_dbMuOnline->fetchOneOrFail('SELECT status FROM '.$this->ordersTable().' WHERE order_token = ?',[$token]);
				if(!is_array($confirmed)||$confirmed['status']!=='refund_review') throw new RuntimeException('Stripe review was rolled back.');
			}
			$this->currencies()->assertTransactionActive();
			if(!$pdo->commit()) throw new RuntimeException('Could not commit Stripe review.');
		} catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack(); throw $error; }
	}

	/** Authorize the email step and checkout using the same owned, pending order. */
	public function paymentwallCheckoutOrder($token,$userid): array {
		if(!$this->isActive() || !isset($this->availableGateways()['paymentwall'])) throw new Exception('Paymentwall checkout is unavailable.');
		$order=$this->getOrderByTokenAndUser($token,$userid);
		if(!is_array($order)) throw new Exception('Order not found.');
		if($order['gateway']!=='paymentwall'||$order['status']!=='pending'||(int)$order['delivered']!==0) throw new Exception('This order is not available for Paymentwall checkout.');
		return $order;
	}

	/** Receipt email is supplied for this payment, independent of the game account. */
	public function paymentwallCheckout($token,$userid,array $profile=array()): string {
		$order=$this->paymentwallCheckoutOrder($token,$userid);
		return VIPShopPaymentwall::checkout($this->_config,$order,$this->siteBaseUrl(),$profile);
	}

	/** Browser returns never fulfill purchases; only signed provider pingbacks do. */
	public function paymentwallPingback(array $params): void {
		if(!VIPShopPaymentwall::verify($params,$this->_config)) throw new Exception('Invalid Paymentwall signature.');
		$token=$params['goodsid']??'';
		if(!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/D',$token)) throw new Exception('Invalid Paymentwall order.');
		$order=$this->getOrderByToken($token);
		if(!is_array($order)) throw new Exception('Paymentwall order not found.');
		$transaction=VIPShopPaymentwall::validate($params,$order,$this->_config);
		if(in_array($params['type'],array('0','201'),true)) {
			$this->completeVerifiedOrder($token,$transaction,'paymentwall',$params);
		} elseif(in_array($params['type'],array('2','202','203','220'),true)) {
			$this->refundOrder($token,null,$params);
		}
		// Type 200 is under risk review. Keep the order pending without delivering goods.
	}

	/** Serialize checkout creation; repeat clicks reuse the same Tebex basket. */
	public function tebexCheckout($token, $userid, $ip) {
		if(!$this->isActive()) throw new Exception('The store is currently unavailable.');
		$pdo = $this->_dbMuOnline->db;
		if(!$pdo->beginTransaction()) throw new Exception('Could not start checkout.');
		try {
			$order = $this->_dbMuOnline->fetchOneOrFail('SELECT * FROM '.$this->ordersTable().' WITH (UPDLOCK, HOLDLOCK) WHERE order_token = ? AND user_id = ?', array($token, $userid));
			if(!is_array($order) || $order['gateway'] !== 'tebex' || $order['status'] !== 'pending' || (int)$order['delivered'] !== 0) throw new Exception('This order is not available for Tebex checkout.');
			if(!VIPShopTebex::ready($this->_config)) throw new Exception('Tebex is currently unavailable.');
			$url = $order['tebex_checkout_url'] ?? '';
			if(!VIPShopTebex::validCheckoutUrl($url)) {
				$checkout = VIPShopTebex::checkout($this->_config, $order, $this->siteBaseUrl(), $ip);
				$url = $checkout['url'];
				if(!$this->_dbMuOnline->query('UPDATE '.$this->ordersTable().' SET tebex_basket = ?, tebex_checkout_url = ?, updated_at = GETDATE() WHERE order_token = ?', array($checkout['basket'], $url, $token))) throw new Exception('Could not save Tebex checkout.');
			}
			if(!$pdo->commit()) throw new Exception('Could not commit Tebex checkout.');
			return $url;
		} catch(Throwable $ex) {
			if($pdo->inTransaction()) $pdo->rollBack();
			throw $ex;
		}
	}

	/**
	 * returns one order by token, scoped to a user
	 */
	public function getOrderByTokenAndUser($token, $userid) {
		if(!check_value($token)) return null;
		if(!Validator::UnsignedNumber($userid)) return null;
		return $this->_dbMuOnline->fetchOneOrFail("SELECT * FROM ".$this->ordersTable()." WHERE order_token = ? AND user_id = ?", array($token, (int)$userid));
	}

	/**
	 * list of orders belonging to a user
	 */
	public function getUserOrders($userid, $limit = 25) {
		if(!Validator::UnsignedNumber($userid)) return array();
		$limit = Validator::UnsignedNumber($limit) ? (int)$limit : 25;
		$result = $this->_dbMuOnline->fetchAllOrFail("SELECT TOP ".$limit." * FROM ".$this->ordersTable()." WHERE user_id = ? ORDER BY order_id DESC", array((int)$userid));
		return is_array($result) ? $result : array();
	}

	/**
	 * all orders (admin panel)
	 */
	public function getAllOrders($limit = 250) {
		$limit = Validator::UnsignedNumber($limit) ? (int)$limit : 250;
		$result = $this->_dbMuOnline->fetchAllOrFail("SELECT TOP ".$limit." * FROM ".$this->ordersTable()." ORDER BY order_id DESC");
		return is_array($result) ? $result : array();
	}

	/** Admin-only manual delivery, including an intentional resend of paid orders. */
	public function adminResendOrder($token, $expectedUpdatedAt) {
		if(!isset($_SESSION['username']) || !canAccessAdminCP($_SESSION['username'])) throw new Exception('Admin access required.');
		if(!is_string($token) || !check_value($token)) throw new Exception('Invalid order.');
		$pdo = $this->_dbMuOnline->db;
		if(!$pdo->beginTransaction()) throw new Exception('Could not start delivery transaction.');
		try {
			$order = $this->_dbMuOnline->fetchOneOrFail("SELECT * FROM ".$this->ordersTable()." WITH (UPDLOCK, HOLDLOCK) WHERE order_token = ?", array($token));
			if(!is_array($order)) throw new Exception('Order not found.');
			if($order['gateway'] === 'xsolla') throw new Exception('Xsolla purchases can only be fulfilled by their authenticated payment lifecycle.');
			if((string)$order['updated_at'] !== $expectedUpdatedAt) throw new Exception('Order changed. Reload the page before trying again.');
			if($order['status'] === 'processing') throw new Exception('This order is currently being processed. Try again after processing finishes.');
			if($order['status'] === 'refund_review') throw new Exception('This purchase has a refund awaiting staff review. Resolve its reversal before resending goods.');
			if($order['product_type'] === 'vip') {
				if((int)$order['vip_level'] < 1 || (int)$order['vip_level'] > 3 || (int)$order['vip_days'] < 1) throw new Exception('Invalid purchased VIP.');
				if(!$this->canBuyVipLevel($order['username'], (int)$order['vip_level'])) throw new Exception('Delivery would downgrade the account\'s active VIP.');
				$this->deliverVip($order['username'], (int)$order['vip_level'], (int)$order['vip_days']);
			} elseif($order['product_type'] === 'coins') {
				if((int)$order['credits_amount'] < 1) throw new Exception('Invalid purchased coin amount.');
				$this->deliverCoins($order['username'], $order['credits_type'], (int)$order['credits_amount'], 'vipshop-admin-resend');
			} else {
				throw new Exception('Unsupported purchase type.');
			}
			if(!$this->_dbMuOnline->query("UPDATE ".$this->ordersTable()." SET status = 'paid', delivered = 1, paid_at = COALESCE(paid_at, GETDATE()), updated_at = GETDATE() WHERE order_token = ?", array($token))) throw new Exception('Could not mark the order as paid.');
			$confirmed = $this->_dbMuOnline->fetchOneOrFail('SELECT status, delivered FROM '.$this->ordersTable().' WHERE order_token = ?', array($token));
			if(!is_array($confirmed) || $confirmed['status'] !== 'paid' || (int)$confirmed['delivered'] !== 1) throw new Exception('The delivery transaction was rolled back.');
			$this->currencies()->assertTransactionActive();
			if(!$pdo->commit()) throw new Exception('Could not commit delivery.');
		} catch(Throwable $ex) {
			if($pdo->inTransaction()) $pdo->rollBack();
			throw $ex;
		}
		$this->_log('admin_resend', $token, $_SESSION['username'].' delivered to '.$order['username'].' ('.$order['product_name'].'), previously '.$order['status'].' / delivered='.(int)$order['delivered']);
		return true;
	}

	# ============================================================
	# PAYMENT COMPLETION + DELIVERY
	# ============================================================

	/** Atomic, idempotent delivery after a gateway has verified an approved payment. */
	public function completeVerifiedOrder($token, $gatewayTxnId, $gateway, $tebexEvent = null, $verificationOnly = false) {
		if($gateway === 'xsolla') throw new Exception('Xsolla purchases require the independent payment lifecycle.');
		$gatewayTxnId = trim((string)$gatewayTxnId);
		if($gatewayTxnId === '') throw new Exception('Verified payment has no transaction ID.');
		$pdo = $this->_dbMuOnline->db;
		if(!$pdo->beginTransaction()) throw new Exception('Could not start delivery transaction.');
		try {
			$order = $this->_dbMuOnline->fetchOneOrFail("SELECT * FROM ".$this->ordersTable()." WITH (UPDLOCK, HOLDLOCK) WHERE order_token = ?", array($token));
			if(!is_array($order) || $order['gateway'] !== $gateway) throw new Exception('Purchase or payment gateway mismatch.');
			if($verificationOnly && ($order['status'] !== 'paid' || (int)$order['delivered'] !== 1)) throw new Exception('Evidence-only reconciliation requires an already paid, delivered purchase.');
			if($gateway === 'tebex') {
				if(!is_array($tebexEvent) || VIPShopTebex::validatePayment($tebexEvent, $order) !== $gatewayTxnId) throw new Exception('Tebex payment validation failed.');
			}
			if($gateway === 'paymentwall') {
				if(!is_array($tebexEvent) || !in_array($tebexEvent['type']??'',array('0','201'),true) || VIPShopPaymentwall::validate($tebexEvent,$order,$this->_config)!==$gatewayTxnId) throw new Exception('Paymentwall payment validation failed.');
			}
			if($gateway === 'stripe') {
				if(!is_array($tebexEvent) || \WebEngine\Backend\Payments\Stripe\Gateway::validateSession($tebexEvent,$order,!empty($this->_config['stripe_test_mode']))!==$gatewayTxnId
					|| ($order['gateway_txn_id']??'')!==$gatewayTxnId) throw new Exception('Stripe payment validation failed.');
			}
			$previousTransaction = trim((string)($order['gateway_txn_id'] ?? ''));
			if($previousTransaction !== '' && $previousTransaction !== $gatewayTxnId) throw new Exception('Another payment already belongs to this purchase; manual review required.');
			$duplicate = $this->_dbMuOnline->fetchOneOrFail("SELECT TOP 1 order_id FROM ".$this->ordersTable()." WITH (UPDLOCK, HOLDLOCK) WHERE gateway = ? AND gateway_txn_id = ? AND order_token <> ?", array($gateway, $gatewayTxnId, $token));
			if(is_array($duplicate)) throw new Exception('Payment already belongs to another purchase.');
			$alreadyDelivered = (int)$order['delivered'] === 1;
			if($alreadyDelivered) {
				if($order['status'] !== 'paid') throw new Exception('Delivered purchase requires manual review.');
				if($previousTransaction === $gatewayTxnId && !empty($order['paid_at'])) {
					if(!$pdo->commit()) throw new Exception('Could not commit verification.');
					return true;
				}
				// A historical/manual delivery may lack payment evidence. Record the
				// freshly verified provider transaction without delivering goods again.
			} else {
				if(!in_array($order['status'], array('pending', 'error', 'failed'), true)) throw new Exception('Purchase is processing or requires manual review.');
				if($order['product_type'] === 'vip') {
					if((int)$order['vip_level'] < 1 || (int)$order['vip_level'] > 3 || (int)$order['vip_days'] < 1) throw new Exception('Invalid purchased VIP.');
					if($gateway !== 'test' && !$this->canBuyVipLevel($order['username'], (int)$order['vip_level'])) throw new Exception('Delivery would downgrade active VIP.');
					$this->deliverVip($order['username'], (int)$order['vip_level'], (int)$order['vip_days'], $gateway === 'test');
				} elseif($order['product_type'] === 'coins' && (int)$order['credits_amount'] > 0) {
					$this->deliverCoins($order['username'], $order['credits_type'], (int)$order['credits_amount'], 'vipshop-'.$gateway);
				} else {
					throw new Exception('Invalid purchased product.');
				}
			}
			if(!$this->_dbMuOnline->query("UPDATE ".$this->ordersTable()." SET status = 'paid', delivered = 1, paid_at = COALESCE(paid_at, GETDATE()), updated_at = GETDATE(), gateway_txn_id = ? WHERE order_token = ?", array($gatewayTxnId, $token))) throw new Exception('Could not mark purchase paid.');
			// Legacy SQL Server ODBC may report execute/commit success after a trigger
			// rolls back the transaction. Verify persisted state before acknowledging payment.
			$confirmed = $this->_dbMuOnline->fetchOneOrFail("SELECT status, delivered, gateway_txn_id FROM ".$this->ordersTable()." WHERE order_token = ?", array($token));
			if(!is_array($confirmed) || $confirmed['status'] !== 'paid' || (int)$confirmed['delivered'] !== 1 || $confirmed['gateway_txn_id'] !== $gatewayTxnId) throw new Exception('Delivery transaction was rolled back; payment must be retried.');
			$this->currencies()->assertTransactionActive();
			if(!$pdo->commit()) throw new Exception('Could not commit delivery.');
		} catch(Throwable $ex) {
			if($pdo->inTransaction()) $pdo->rollBack();
			throw $ex;
		}
		$this->_log($alreadyDelivered ? 'verification_recorded' : 'delivered', $token, $order['username'].' ('.$order['product_name'].') transaction='.$gatewayTxnId);
		return true;
	}


	/**
	 * changes the payment method of a still-unpaid, undelivered order.
	 * Used by the checkout "Switch to ..." buttons. Only allowed for the
	 * order owner (validated by the caller via getOrderByTokenAndUser) and
	 * only while status=pending / delivered=0.
	 */
	public function switchOrderGateway($token, $gateway, $userid = null) {
		if(!is_string($token) || trim($token) === '') return false;
		if(!in_array($gateway, array('paypal', 'mercadopago', 'test'), true)) return false;
		if(!in_array($gateway, array_keys($this->availableGateways()), true)) return false;

		$order = ($userid !== null) ? $this->getOrderByTokenAndUser($token, $userid) : $this->getOrderByToken($token);
		if(!is_array($order)) return false;

		// A Tebex order has immutable package/recipient bindings. Start a new order to change methods.
		if(in_array($order['gateway'],array('tebex','paymentwall','xsolla','stripe'),true) || in_array($gateway,array('tebex','paymentwall','xsolla','stripe'),true)) return false;
		if($order['status'] !== 'pending') return false;
		if((int)$order['delivered'] !== 0) return false;

		$this->_dbMuOnline->query(
			"UPDATE ".$this->ordersTable()." SET gateway = :gw, updated_at = GETDATE() WHERE order_token = :t AND status = 'pending' AND delivered = 0",
			array('t' => $token, 'gw' => $gateway)
		);
		return true;
	}


	/**
	 * cancel / fail an order
	 */
	public function failOrder($token) {
		if(!is_string($token) || trim($token) === '') return;
		$this->_dbMuOnline->query(
			"UPDATE ".$this->ordersTable()." SET status = 'failed', updated_at = GETDATE() WHERE order_token = :t AND gateway <> 'xsolla' AND status IN ('pending', 'processing')",
			array('t' => $token)
		);
	}

	/**
	 * refund / reversal of an already delivered order (PayPal etc.)
	 */
	public function refundOrder($token, $expectedUpdatedAt = null, $paymentwallEvent = null) {
		if(!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/Di', $token)) throw new Exception('Invalid order.');
		if($expectedUpdatedAt !== null && (!isset($_SESSION['username']) || !canAccessAdminCP($_SESSION['username']))) throw new Exception('Administrator access is required.');
		$pdo = $this->_dbMuOnline->db;
		if(!$pdo->beginTransaction()) throw new Exception('Could not start refund transaction.');
		try {
			$order = $this->_dbMuOnline->fetchOneOrFail('SELECT * FROM '.$this->ordersTable().' WITH (UPDLOCK, HOLDLOCK) WHERE order_token = ?', array($token));
			if(!is_array($order)) throw new Exception('Order not found.');
			if($order['gateway'] === 'xsolla') throw new Exception('Xsolla reversals must use their authenticated payment lifecycle and review policy.');
			if($paymentwallEvent!==null) {
				if(!is_array($paymentwallEvent) || !in_array($paymentwallEvent['type']??'',array('2','202','203','220'),true)) throw new Exception('Invalid Paymentwall reversal event.');
				$transaction=VIPShopPaymentwall::validate($paymentwallEvent,$order,$this->_config);
				$duplicate=$this->_dbMuOnline->fetchOneOrFail('SELECT TOP 1 order_id FROM '.$this->ordersTable().' WITH (UPDLOCK, HOLDLOCK) WHERE gateway = ? AND gateway_txn_id = ? AND order_token <> ?',array('paymentwall',$transaction,$token));
				if(is_array($duplicate)) throw new Exception('Payment already belongs to another purchase.');
				if((int)$order['delivered']!==1) {
					// A reversal may arrive first. Persist it so a later positive event cannot deliver.
					if(!$this->_dbMuOnline->query("UPDATE ".$this->ordersTable()." SET status = 'refunded', gateway_txn_id = ?, updated_at = GETDATE() WHERE order_token = ?",array($transaction,$token))) throw new Exception('Could not record Paymentwall reversal.');
					$confirmed=$this->_dbMuOnline->fetchOneOrFail('SELECT status, delivered, gateway_txn_id FROM '.$this->ordersTable().' WHERE order_token = ?',array($token));
					if(!is_array($confirmed)||$confirmed['status']!=='refunded'||(int)$confirmed['delivered']!==0||$confirmed['gateway_txn_id']!==$transaction) throw new Exception('Paymentwall reversal was rolled back.');
					$this->currencies()->assertTransactionActive();
					if(!$pdo->commit()) throw new Exception('Could not commit Paymentwall reversal.');
					return 'refunded';
				}
				if(empty($order['gateway_txn_id'])||$order['gateway_txn_id']!==$transaction) throw new Exception('Paymentwall reversal has no matching delivered payment.');
				if($paymentwallEvent['type']==='220'||($paymentwallEvent['reason']??'')==='10') {
					if(!$this->_dbMuOnline->query("UPDATE ".$this->ordersTable()." SET status = 'refund_review', updated_at = GETDATE() WHERE order_token = ?",array($token))) throw new Exception('Could not record partial refund review.');
					$confirmed=$this->_dbMuOnline->fetchOneOrFail('SELECT status, delivered FROM '.$this->ordersTable().' WHERE order_token = ?',array($token));
					if(!is_array($confirmed)||$confirmed['status']!=='refund_review'||(int)$confirmed['delivered']!==1) throw new Exception('Partial refund review was rolled back.');
					$this->currencies()->assertTransactionActive();
					if(!$pdo->commit()) throw new Exception('Could not commit partial refund review.');
					$this->_log('refund_review',$token,'Paymentwall partial refund; goods retained for staff review.');
					return 'review';
				}
			}
			if($expectedUpdatedAt !== null && (string)$order['updated_at'] !== (string)$expectedUpdatedAt) throw new Exception('This order has changed. Reload the page before reversing it.');
			if((int)$order['delivered'] !== 1) {
				if(!$pdo->commit()) throw new Exception('Could not commit refund.');
				return $order['status'] === 'refunded' ? 'refunded' : 'ignored';
			}
			if($expectedUpdatedAt === null && $order['product_type'] === 'vip' && $order['status'] === 'refund_review') {
				$this->currencies()->assertTransactionActive();
				if(!$pdo->commit()) throw new Exception('Could not commit refund review.');
				return 'review';
			}
			if(!in_array($order['status'], $expectedUpdatedAt === null ? array('paid') : array('paid', 'refund_review'), true)) throw new Exception('Only a paid or reviewed delivered purchase can be reversed.');
			if($order['product_type'] === 'vip' && $expectedUpdatedAt === null) {
				if(!$this->_dbMuOnline->query("UPDATE ".$this->ordersTable()." SET status = 'refund_review', updated_at = GETDATE() WHERE order_token = ?", array($token))) throw new Exception('Could not record VIP refund review.');
				$confirmed = $this->_dbMuOnline->fetchOneOrFail('SELECT status, delivered FROM '.$this->ordersTable().' WHERE order_token = ?', array($token));
				if(!is_array($confirmed) || $confirmed['status'] !== 'refund_review' || (int)$confirmed['delivered'] !== 1) throw new Exception('The VIP refund review transaction was rolled back.');
				$this->currencies()->assertTransactionActive();
				if(!$pdo->commit()) throw new Exception('Could not commit VIP refund review.');
				$this->_log('refund_review', $token, $order['username'].' VIP retained; review later upgrades and renewals before reversal.');
				return 'review';
			}
			if($order['product_type'] == 'vip') {
				$this->deliverVip($order['username'], 0, 0);
			} elseif($order['product_type'] == 'coins') {
				$this->deliverCoins($order['username'], $order['credits_type'], -(int)$order['credits_amount'], 'vipshop-refund');
			} else {
				throw new Exception('Invalid order product type.');
			}
			if(!$this->_dbMuOnline->query(
				"UPDATE ".$this->ordersTable()." SET status = 'refunded', delivered = 0, updated_at = GETDATE() WHERE order_token = ?",
				array($token)
			)) throw new Exception('Could not record refund.');
			$confirmed = $this->_dbMuOnline->fetchOneOrFail('SELECT status, delivered FROM '.$this->ordersTable().' WHERE order_token = ?', array($token));
			if(!is_array($confirmed) || $confirmed['status'] !== 'refunded' || (int)$confirmed['delivered'] !== 0) throw new Exception('The refund transaction was rolled back.');
			$this->currencies()->assertTransactionActive();
			if(!$pdo->commit()) throw new Exception('Could not commit refund.');
		} catch(Throwable $ex) {
			if($pdo->inTransaction()) $pdo->rollBack();
			$this->_log('refund_failed', $token, $ex->getMessage());
			throw $ex;
		}
		$this->_log('refunded', $token, $order['username']);
		return 'refunded';
	}

	# ============================================================
	# GOODS DELIVERY
	# ============================================================

	/**
	 * Apply the pinned central currency configuration on this delivery transaction.
	 */
	public function deliverCoins($username, $creditType, $amount, string $source = 'vipshop') {
		if(!check_value($username)) throw new Exception('Invalid account.');
		if((!is_int($amount) && (!is_string($amount) || !preg_match('/\A-?[0-9]+\z/D', $amount))) || abs((int)$amount) > 2100000000) throw new Exception('Invalid amount.');
		if((int)$amount === 0) return;
		return $this->currencies()->adjust($this->creditReference($creditType), (string)$username, (int)$amount, $source);
	}

	/**
	 * grants VIP days to an account.
	 * level: 0 removes VIP, 1 bronze, 2 silver, 3 gold
	 */
	public function deliverVip($username, $level, $days, bool $allowDowngrade = false) {
		if(!check_value($username)) throw new Exception('Invalid account.');
		if(!Validator::UnsignedNumber($level)) throw new Exception('Invalid VIP level.');
		if(!Validator::UnsignedNumber($days)) throw new Exception('Invalid VIP duration.');
		if(!$this->_dbMuOnline->db->inTransaction()) {
			return $this->_dbMuOnline->transaction(function() use($username,$level,$days,$allowDowngrade) { return $this->deliverVip($username,$level,$days,$allowDowngrade); });
		}

		$table = $this->vipTable();
		$idCol = $this->_config['vip_id_col'] ?? 'memb___id';
		$levelCol = $this->_config['vip_level_col'] ?? 'AccountLevel';
		$expireCol = $this->_config['vip_expire_col'] ?? 'AccountExpireDate';
		\WebEngine\Backend\Commerce\VipConfiguration::tableParts($this->_config['vip_table']);
		\WebEngine\Backend\Commerce\VipConfiguration::identifier($idCol);
		\WebEngine\Backend\Commerce\VipConfiguration::identifier($levelCol);
		\WebEngine\Backend\Commerce\VipConfiguration::identifier($expireCol);
		$owner = $this->vipOwner((string)$username);

		/* UPDLOCK+HOLDLOCK serialize VIP updates of the same account:
		   two concurrent webhooks (two different orders, same tier) cannot
		   both read the same base expiry and overwrite each other. */
		try {
			$account = $this->_dbMuOnline->fetchOneOrFail("SELECT TOP 1 [".$idCol."], [".$levelCol."], [".$expireCol."] FROM ".$table." WITH (UPDLOCK, HOLDLOCK) WHERE [".$idCol."] = :id", array('id' => $owner));
		} catch (\Throwable $e) {
			throw new DomainException('VIP delivery is unavailable because native VIP is not configured or supported on this server.');
		}
		if(!is_array($account)) {
			$this->vipOwner((string)$username, true);
			if(!$this->_dbMuOnline->query('INSERT INTO '.$table.' (['.$idCol.'],['.$levelCol.'],['.$expireCol.']) VALUES (?,?,?)',[$owner,0,'1900-01-01 00:00:00']))throw new Exception('Could not create VIP record.');
			$account=[$levelCol=>0,$expireCol=>'1900-01-01 00:00:00'];
		}

		$level = (int)$level;
		$days = (int)$days;

		if($level < 1 || $days < 1) {
			// removal. Note: on 97d schemas AccountExpireDate is NOT NULL,
			// so we use a safe past date instead of NULL (treated as expired).
			$result = $this->_dbMuOnline->query(
				"UPDATE ".$table." SET [".$levelCol."] = 0, [".$expireCol."] = :past WHERE [".$idCol."] = :id",
				array('id' => $owner, 'past' => '1900-01-01 00:00:00')
			);
		} else {
			$base = null;
			$extraDays = 0;
			$currentLevel = (int)($account[$levelCol] ?? 0);
			$currentExpiry = check_value($account[$expireCol] ?? null) ? strtotime((string)$account[$expireCol]) : false;
			if(!$allowDowngrade && $currentLevel > $level && $currentExpiry !== false && $currentExpiry > time()) throw new Exception('Delivery would downgrade the account\'s active VIP.');

			// UPGRADE CONVERSION: when buying a HIGHER tier with an active lower
			// tier, the lower tier's remaining days are converted by the price
			// ratio (old daily price / new daily price) and added as extra days
			// of the new tier. Example: Bronze at $1/30d left 15 days ->
			// Silver at $1.25/30d converts to floor(15 * 1/1.25) = 12 Silver days.
			if($level > $currentLevel && $currentLevel > 0 && check_value($account[$expireCol])) {
				$existing = strtotime((string)$account[$expireCol]);
				if($existing !== false && $existing > time()) {
					$remainingDays = ($existing - time()) / 86400;
					$oldPerDay = $this->vipDailyPrice($currentLevel);
					$newPerDay = $this->vipDailyPrice($level);
					if($oldPerDay > 0 && $newPerDay > 0) {
						$extraDays = (int)floor($remainingDays * ($oldPerDay / $newPerDay));
					}
				}
			}

			// Stacking rule:
			//  - SAME tier renewal -> keep remaining time and add the new days.
			//  - HIGHER tier purchase -> timer starts ANEW plus the converted
			//    leftover days from the lower tier (no free full-day transfer).
			if(check_value($account[$expireCol])) {
				$existing = strtotime((string)$account[$expireCol]);
				if($existing !== false && $existing > time() && (int)$account[$levelCol] === $level) {
					$base = $existing;
				}
			}
			$base = $base ? $base : time();
			$expire = date('Y-m-d H:i:s', $base + (($days + $extraDays) * 86400));

			$result = $this->_dbMuOnline->query(
				"UPDATE ".$table." SET [".$levelCol."] = :lvl, [".$expireCol."] = :exp WHERE [".$idCol."] = :id",
				array('id' => $owner, 'lvl' => $level, 'exp' => $expire)
			);
		}
		if(!$result) throw new Exception('VIP update failed.');
	}

	# ============================================================
	# WEBHOOK VALIDATION HELPERS
	# ============================================================


	# ============================================================
	# PRIVATE
	# ============================================================

	private function vipOwner(string $username, bool $verify = false) {
		if(!preg_match('/\A[A-Za-z0-9_]{1,10}\z/D',$username))throw new DomainException('Invalid account.');
		if($this->_config['vip_user_id']==='username'&&!$verify)return $username;
		$column=\WebEngine\Backend\Commerce\VipConfiguration::identifier(\WebEngine\Backend\Commerce\VipConfiguration::accountColumn($this->_config));
		$name=\WebEngine\Backend\Commerce\VipConfiguration::identifier(defined('_CLMN_USERNM_')?_CLMN_USERNM_:'memb___id');
		$table=$this->currencies()->qualifiedTable('Me_MuOnline',defined('_TBL_MI_')?_TBL_MI_:'MEMB_INFO');
		try {
			$row=$this->_dbMuOnline->fetchOneOrFail('SELECT '.$column.' AS vip_owner FROM '.$table.' WHERE '.$name.'=?',[$username]);
		} catch (\Throwable $e) {
			if($this->_config['vip_user_id']==='userid') {
				// Fall back to username if numeric guid column is missing on this database (e.g. Kayito97k)
				$row=$this->_dbMuOnline->fetchOneOrFail('SELECT '.$name.' AS vip_owner FROM '.$table.' WHERE '.$name.'=?',[$username]);
			} else {
				throw $e;
			}
		}
		if(!is_array($row)||!isset($row['vip_owner']))throw new DomainException('Account not found.');
		return $row['vip_owner'];
	}

	/** Legacy vote grants share the mapping without shortening an active membership. */
	public function grantVoteVip(string $username, int $level, string $expiry): void {
		if($level<1||strtotime($expiry)===false||strtotime($expiry)<=time())throw new DomainException('Invalid VIP reward.');
		$this->_dbMuOnline->transaction(function() use($username,$level,$expiry) {
			$owner=$this->vipOwner($username,true);
			$table=$this->vipTable();
			$id=\WebEngine\Backend\Commerce\VipConfiguration::identifier($this->_config['vip_id_col']);
			$rank=\WebEngine\Backend\Commerce\VipConfiguration::identifier($this->_config['vip_level_col']);
			$date=\WebEngine\Backend\Commerce\VipConfiguration::identifier($this->_config['vip_expire_col']);
			$row=$this->_dbMuOnline->fetchOneOrFail('SELECT '.$rank.' AS vip_level,'.$date.' AS vip_expiry FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE '.$id.'=?',[$owner]);
			if($row && strtotime((string)$row['vip_expiry'])>time()) {
				if((int)$row['vip_level']>$level)return;
				if((int)$row['vip_level']===$level && strtotime((string)$row['vip_expiry'])>=strtotime($expiry))return;
			}
			$sql=$row?'UPDATE '.$table.' SET '.$rank.'=?,'.$date.'=? WHERE '.$id.'=?':'INSERT INTO '.$table.' ('.$rank.','.$date.','.$id.') VALUES (?,?,?)';
			if(!$this->_dbMuOnline->query($sql,[$level,$expiry,$owner]))throw new RuntimeException('VIP reward failed.');
		});
	}

	private function vipTable(): string {
		return $this->currencies()->qualifiedTable($this->_config['vip_database'], $this->_config['vip_table']);
	}

	private function ordersTable(): string {
		$table = defined('ZendaWeb_VIPSHOP_ORDERS') ? ZendaWeb_VIPSHOP_ORDERS : 'ZendaWeb_VIPSHOP_ORDERS';
		$driver = $this->_dbMuOnline->db instanceof \PDO ? $this->_dbMuOnline->db->getAttribute(\PDO::ATTR_DRIVER_NAME) : '';
		if($driver !== 'sqlite' && preg_match('/(?:ZendaWeb|WEBENGINE)_VIPSHOP_ORDERS/i', $table)) {
			return $this->currencies()->qualifiedTable('ZendaWeb', $table);
		}
		return $table;
	}

	private function _assertIdentifiers($table, $col) {
		// identifiers come from the local config file and follow a strict pattern
		$pattern = '/^[A-Za-z_][A-Za-z0-9_]{0,60}$/';
		if(!preg_match($pattern, (string)$table) || !preg_match($pattern, (string)$col)) {
			throw new Exception('VIPShop: invalid table/column identifiers in vipshop.json.');
		}
	}

	private function _log($type, $order, $message) {
		$line = '['.date('Y-m-d H:i:s').'] ['.strtoupper($type).'] ['.$order.'] '.$message."\n";
		@file_put_contents(__PATH_LOGS__.'vipshop.log', $line, FILE_APPEND);
	}
}
