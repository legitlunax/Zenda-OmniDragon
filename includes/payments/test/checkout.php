<?php
/**
 * WebEngine CMS - VIPShop gateway
 *
 * TEST (FREE) payment method:
 *   admin-only sandbox method to verify that VIP/coin delivery works.
 *
 *   GET ?token=<order_token> -> completes the order at zero cost and delivers
 *                               the goods through completeVerifiedOrder()
 *                               pipeline (same code path as real payments).
 *
 * Security:
 *   - the gateway must be enabled in AdminCP (gateways.test = true)
 *   - only users with AdminCP access can use it
 *   - the order must belong to the logged-in admin and be a 'test' order
 *   - price is forced to zero server-side (createOrder, gateway 'test')
 */

\WebEngine\Backend\Payments\Runtime::boot(true);

$vipShop = backend()->services()->get('payments.shop');
$cfg = loadConfig('vipshop');

$testEnabled = (bool)($cfg['gateways']['test'] ?? false);

/* ---- only for logged-in administrators ---- */
if(!isLoggedIn()) die('Login required.');
if(!canAccessAdminCP($_SESSION['username'])) die('AdminCP access required. The TEST method is restricted to administrators.');
if(!$testEnabled) die('The TEST method is disabled.');

/* ---- validate the order token ---- */
$token = $_GET['token'] ?? '';
if(!preg_match('/^[a-f0-9]{64}$/i', $token)) die('Invalid order.');

$order = $vipShop->getOrderByTokenAndUser($token, $_SESSION['userid']);
if(!is_array($order)) die('Order not found.');
if($order['gateway'] != 'test') die('Invalid gateway for this order.');
if((int)$order['delivered'] === 1) {
	header('Location: '.__BASE_URL__.'usercp/vipshop');
	die();
}

/* ---- deliver for free through the SAME pipeline as real payments ---- */
$done = $vipShop->completeVerifiedOrder($token, 'testfree-'.substr($token, 0, 12), 'test');

if($done) {
	header('Location: '.__BASE_URL__.'usercp/vipshop');
} else {
	die('The test order could not be completed. Check includes/logs/vipshop.log.');
}
