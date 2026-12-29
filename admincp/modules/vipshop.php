<?php
require_once dirname(__DIR__).'/inc/module-config.php';
require_once dirname(__DIR__).'/inc/vipshop-products.php';
/**
 * WebEngine AdminCP - VIP Store manager
 * - Configure the store (prices, API keys, configured currencies)
 * - View latest orders
 */

# ---------------- save configuration ----------------
function vipshopSaveXsollaChanges(): void {
	admincp_require_post();
	$username = $_SESSION['username'] ?? '';
	if(!is_string($username) || !\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins', true), $username)) {
		throw new DomainException('Only the website owner can change Xsolla settings.');
	}
	\WebEngine\Backend\Payments\Xsolla\AdminSettings::save(backend()->root(), $_POST);
}
if(isset($_POST['submit_xsolla_changes'])) {
	try {
		vipshopSaveXsollaChanges();
		message('success', 'Xsolla settings saved.');
	} catch(DomainException $ex) {
		message('error', admincp_e($ex->getMessage()));
	} catch(Throwable $ex) {
		// Filesystem paths, credentials and internal diagnostics must stay private.
		message('error', 'Could not save Xsolla settings. Reload the page and try again.');
	}
}
if(!isset($_POST['submit_xsolla_changes']) && (isset($_POST['vipshop_resend']) || isset($_POST['vipshop_refund']))) {
	try {
		if(!csrf_validate()) throw new Exception('Invalid request token. Reload the page and try again.');
		if(!isset($_SESSION['vipshop_resend_nonce']) || !is_string($_POST['resend_nonce'] ?? null) || !hash_equals($_SESSION['vipshop_resend_nonce'], $_POST['resend_nonce'])) throw new Exception('This delivery request has already been used or expired. Reload the page.');
		unset($_SESSION['vipshop_resend_nonce']);
		$manualShop = backend()->services()->get('payments.shop');
		if(isset($_POST['vipshop_refund'])) {
			$manualShop->refundOrder($_POST['order_token'] ?? '', (string)($_POST['order_updated_at'] ?? ''));
			message('success', 'Delivered goods reversed and the order marked as refunded. Payment provider refunds are handled separately.');
		} else {
			$manualShop->adminResendOrder($_POST['order_token'] ?? '', (string)($_POST['order_updated_at'] ?? ''));
			message('success', 'Purchased goods delivered and the order marked as paid.');
		}
	} catch(Throwable $ex) {
		message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8'));
	}
}
if(!isset($_SESSION['vipshop_resend_nonce'])) $_SESSION['vipshop_resend_nonce'] = bin2hex(random_bytes(24));

function vipshopSaveChanges() {
	admincp_require_post();
	vipshopSubmittedProducts($_POST);
	$cfg = loadConfig('vipshop');
	if(!is_array($cfg)) $cfg = array();

	// booleans
	$cfg['active'] = admincfg_bool($_POST['setting_active']??'0','Store status');
	$cfg['paypal_enable_sandbox'] = admincfg_bool($_POST['setting_paypal_sandbox']??'0','PayPal sandbox');
	$cfg['mercadopago_sandbox'] = admincfg_bool($_POST['setting_mp_sandbox']??'0','MercadoPago sandbox');

	// core
	$cfg['shop_title'] = admincfg_text($_POST['setting_title']??null,'Store title',120);
	$currency=strtoupper(admincfg_text($_POST['setting_currency']??null,'Currency',3));
	$cfg['currency']=admincfg_choice($currency,'Currency',array_merge(['USD','ARS','EUR','BRL','MXN','CLP','COP','PEN','UYU','GBP','CAD','AUD'],[strtoupper($cfg['currency']??'USD')]));
	$cfg['coins_max_multiplier'] = admincfg_integer($_POST['setting_coins_mult']??100,'Maximum coin multiplier',1,10000);

	// webhook / callback URLs
	$baseUrl=admincfg_url($_POST['setting_site_base_url']??'','Site base URL');
	$cfg['site_base_url']=$baseUrl!==''?rtrim($baseUrl,'/').'/':'';
	foreach(['paypal_webhook_url','paypal_return_url','paypal_cancel_url','mercadopago_webhook_url','paymentwall_return_url','paymentwall_cancel_url','paymentwall_webhook_url','tebex_return_url','tebex_cancel_url','tebex_webhook_url','mercadopago_return_url','mercadopago_pending_url','mercadopago_cancel_url'] as $key){
		$field=$key==='mercadopago_webhook_url'?'setting_mp_webhook_url':'setting_'.$key;
		$raw=admincfg_text($_POST[$field]??$cfg[$key]??'','Payment callback URL',2048,false);
		admincfg_url(str_replace('{order_token}',str_repeat('a',64),$raw),'Payment callback URL');$cfg[$key]=$raw;
	}

	// selectable VIP durations (comma separated days, e.g. "7,15,30,60,90,365")
	$cfg['vip_durations']=admincp_config_durations($_POST['setting_vip_durations']??'',$cfg['vip_durations']??[7,15,30,60,90,365]);

	// progressive discounts. format: "threshold=percent" comma separated.
	// vip example: "60=10,90=20,365=30" (days from -> % off)
	// coins example: "10=5,50=15,100=30" (multiplier from -> % off)
	$parseDiscountSteps = function($raw) {
		$steps = array();
		$raw = admincfg_text($raw,'Discount steps',2000,false);
		if(!check_value($raw)) return $steps;
		foreach(explode(',', $raw) as $pair) {
			$pair = trim($pair);
			if(strpos($pair, '=') === false) throw new DomainException('Enter discounts as threshold=percent.');
			list($from, $pct) = explode('=', $pair, 2);
			$from = admincfg_integer(trim($from),'Discount threshold',1,2100000000);
			$pct = admincp_config_number(trim($pct),'Discount percentage',0,30);
			$steps[] = array('from' => $from, 'percent' => $pct);
		}
		return $steps;
	};

	$vipDiscRaw = $_POST['setting_vip_discounts'] ?? '';
	if(array_key_exists('setting_vip_discounts',$_POST)) {
		$vipSteps = $parseDiscountSteps($vipDiscRaw);
		$cfg['vip_discounts'] = array();
		foreach($vipSteps as $st) $cfg['vip_discounts'][] = array('days_from' => $st['from'], 'discount' => $st['percent']);
	}

	$coinDiscRaw = $_POST['setting_coins_discounts'] ?? '';
	if(array_key_exists('setting_coins_discounts',$_POST)) {
		$coinSteps = $parseDiscountSteps($coinDiscRaw);
		$cfg['coins_discounts'] = array();
		foreach($coinSteps as $st) $cfg['coins_discounts'][] = array('multiplier_from' => $st['from'], 'discount' => $st['percent']);
	}

	// payment API keys
	$cfg['paypal_email'] = admincfg_text($_POST['setting_paypal_email']??'','PayPal email',254,false);
	if($cfg['paypal_email']!==''&&!filter_var($cfg['paypal_email'],FILTER_VALIDATE_EMAIL))throw new DomainException('Enter a valid PayPal seller email.');
	$cfg['paypal_client_id'] = admincfg_text($_POST['setting_paypal_client_id']??'','PayPal client ID',1024,false);
	$cfg['paypal_webhook_id'] = admincfg_text($_POST['setting_paypal_webhook_id']??'','PayPal webhook ID',255,false);
	$cfg['mercadopago_public_key'] = admincfg_text($_POST['setting_mp_public_key']??'','MercadoPago public key',1024,false);
	admincp_config_secret($cfg,'paypal_client_secret','setting_paypal_secret');
	admincp_config_secret($cfg,'mercadopago_access_token','setting_mp_access_token');
	// payment method on/off toggles
	$cfg['gateways'] = is_array($cfg['gateways'] ?? null) ? $cfg['gateways'] : array();
	foreach(array('paypal', 'mercadopago', 'test', 'tebex') as $gwCode) {
		$cfg['gateways'][$gwCode] = admincfg_bool($_POST['setting_gw_'.$gwCode]??'0','Payment method status');
	}
	$cfg['gateways']['paymentwall']=admincfg_bool($_POST['setting_gw_paymentwall']??'0','Paymentwall status');
	$cfg['gateways']['stripe']=admincfg_bool($_POST['setting_gw_stripe']??'0','Stripe status');
	$cfg['stripe_test_mode']=admincfg_bool($_POST['setting_stripe_test_mode']??(!empty($cfg['stripe_test_mode'])?'1':'0'),'Stripe test mode');
	admincp_config_secret($cfg,'stripe_secret_key','setting_stripe_secret_key');
	admincp_config_secret($cfg,'stripe_webhook_secret','setting_stripe_webhook_secret');
	if(!empty($cfg['gateways']['stripe'])) {
		if(!\WebEngine\Backend\Payments\Stripe\Gateway::ready($cfg)) throw new DomainException('To enable Stripe, save the matching test/live secret API key and webhook signing secret.');
		\WebEngine\Backend\Payments\Stripe\Gateway::minor('1.00',$cfg['currency']);
		if(parse_url($cfg['site_base_url'],PHP_URL_SCHEME)!=='https') throw new DomainException('Stripe requires an HTTPS Site Base URL in General settings.');
	}
	$cfg['paymentwall_project_key']=admincfg_text($_POST['setting_paymentwall_project_key']??$cfg['paymentwall_project_key']??'','Paymentwall project key',255,false);
	$cfg['paymentwall_widget']=admincfg_text($_POST['setting_paymentwall_widget']??$cfg['paymentwall_widget']??'p1_1','Paymentwall widget',50,false);
	if($cfg['paymentwall_widget']!==''&&!preg_match('/\A[a-zA-Z0-9_-]{1,50}\z/D',$cfg['paymentwall_widget']))throw new DomainException('Use a valid Paymentwall widget code.');
	$cfg['paymentwall_test_mode']=admincfg_bool($_POST['setting_paymentwall_test_mode']??(!empty($cfg['paymentwall_test_mode'])?'1':'0'),'Paymentwall test mode');
	admincp_config_secret($cfg,'paymentwall_secret_key','setting_paymentwall_secret_key');
	if(!empty($cfg['gateways']['paymentwall'])&&!VIPShopPaymentwall::ready($cfg))throw new DomainException('To enable Paymentwall, enter the project key, secret key and widget code.');

	$catalog = vipshopValidateProducts($cfg, $_POST, new VIPShop(null, $cfg));
	$cfg['vips'] = $catalog['vips'];
	$cfg['coins'] = $catalog['coins'];

	$cfg['tebex_public_token'] = admincfg_text($_POST['setting_tebex_public_token']??'','Tebex public token',1024,false);
	$cfg['tebex_project_id'] = admincfg_text($_POST['setting_tebex_project_id']??'','Tebex project ID',255,false);
	admincp_config_secret($cfg,'tebex_private_key','setting_tebex_private_key');
	if(admincfg_bool($_POST['setting_tebex_clear_auth']??'0','Clear Tebex authentication')) {
		$cfg['tebex_project_id'] = '';
		$cfg['tebex_private_key'] = '';
	}
	if(!empty($cfg['gateways']['tebex']) && !empty($cfg['tebex_private_key']) && empty($cfg['tebex_public_token'])) throw new Exception('Enter the Tebex Public Token for Headless API authentication.');
	if(strpos($cfg['tebex_project_id'], ':') !== false || preg_match('/[\r\n]/', $cfg['tebex_project_id'])) throw new Exception('Invalid Tebex Project ID.');
	admincp_config_secret($cfg,'tebex_webhook_secret','setting_tebex_webhook_secret');
	$tebexRows = is_array($_POST['tebex_rows'] ?? null) ? $_POST['tebex_rows'] : array();
	if(isset($_POST['tebex_mapping_json'])) {
		$tebexRows = json_decode($_POST['tebex_mapping_json'], true, 512, JSON_THROW_ON_ERROR);
		if(!is_array($tebexRows)) throw new Exception('Invalid Tebex mapping data.');
	}
	// Removing a catalog product also removes its future checkout mappings.
	$tebexRows = array_filter($tebexRows, static function($row) use ($catalog) {
		return !is_array($row) || !in_array($row['code'] ?? '', $catalog['removed'], true);
	});
	$cfg['tebex_packages'] = VIPShopTebex::parseMappings($cfg, $tebexRows, !empty($cfg['gateways']['tebex']));
	if(!empty($cfg['gateways']['tebex']) && !VIPShopTebex::ready($cfg)) throw new Exception('To enable Tebex, enter the public token, webhook secret and at least one package mapping.');
	// Update the request's configuration cache as well as the file. The panel
	// immediately reloads this configuration after a successful save.
	backend()->config()->save('vipshop', $cfg);
	message('success', 'VIP Store settings saved.');
}

if(isset($_POST['submit_changes']) && !isset($_POST['submit_xsolla_changes'])) {
	try { vipshopSaveChanges(); }
	catch(Throwable $ex) { message('error', htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8')); }
}

$cfg = loadConfig('vipshop');
if(!is_array($cfg)) {
	message('error', 'vipshop.json could not be loaded (includes/config/vipshop.json).');
	return;
}
?>
<?php
/**
 * small checkbox helper for the tables above
 */
function vipshopCheckbox($name, $checked) {
	return '<label class="mu-admin-inline-style-043" ><input type="radio" name="'.$name.'" value="1" '.($checked ? 'checked' : '').'/> Active</label> '
		. '<label class="mu-admin-inline-style-043" ><input type="radio" name="'.$name.'" value="0" '.($checked ? '' : 'checked').'/> Inactive</label>';
}
?>

<?php require __PATH_ADMINCP_INC__.'vipshop-workspace.php'; ?>
