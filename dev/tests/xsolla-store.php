<?php
/** CLI-only checks for Xsolla isolation from legacy store mutation paths. */
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/classes/class.vipshop.php';
define('ZendaWeb_VIPSHOP_ORDERS', 'fixture_orders');
define('__PATH_LOGS__', sys_get_temp_dir().DIRECTORY_SEPARATOR);
define('__BASE_URL__', 'https://fixture.invalid/');
define('access', 'fixture');
// The availability fallback must reject before reading installed private settings.
define('XSOLLA_STORE_FIXTURE_ROOT', sys_get_temp_dir().DIRECTORY_SEPARATOR.'webengine-xsolla-store-'.bin2hex(random_bytes(8)));
function check_value($value) { return $value !== null && $value !== ''; }
function canAccessAdminCP($username) { return $username === 'Admin'; }
class Validator { public static function UnsignedNumber($value) { return is_numeric($value) && $value > 0; } }
function backend() {
    return new class {
        public function root() { return XSOLLA_STORE_FIXTURE_ROOT; }
        public function config() { return new class { public function legacy() { return ['SQL_DB_NAME' => 'Fixture']; } }; }
    };
}
class XsollaStoreTransaction {
    public bool $active = false;
    public function beginTransaction() { return $this->active = true; }
    public function inTransaction() { return $this->active; }
    public function commit() { $this->active = false; return true; }
    public function rollBack() { $this->active = false; return true; }
}
class XsollaStoreDatabase {
    public $db;
    public array $row;
    public int $writes = 0;
    public string $lastSql = '';
    public function __construct(array $row) { $this->row = $row; $this->db = new XsollaStoreTransaction(); }
    public function fetchOneOrFail($sql, $params = []) { return $this->row; }
    public function query($sql, $params = []) {
        $this->lastSql = $sql;
        if(strpos($sql, "gateway <> 'xsolla'") !== false && $this->row['gateway'] === 'xsolla') return true;
        ++$this->writes;
        return true;
    }
}
$checks = 0;
function xsStoreCheck(bool $ok, string $label): void {
    global $checks;
    if(!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function xsStoreReject(callable $operation, string $label, string $message = 'Xsolla'): void {
    try { $operation(); } catch(Throwable $error) {
        xsStoreCheck(strpos($error->getMessage(), $message) !== false, $label);
        return;
    }
    throw new RuntimeException('Expected rejection: '.$label);
}
$row = ['order_token' => str_repeat('a', 64), 'order_id' => 1, 'user_id' => 42, 'username' => 'Player',
    'product_code' => 'coins', 'product_name' => 'Coin package', 'product_type' => 'coins',
    'credits_type' => 'credit:1', 'credits_amount' => 100, 'gateway' => 'xsolla', 'price' => '1.00',
    'currency' => 'USD', 'status' => 'paid', 'delivered' => 1, 'updated_at' => '2026-10-08 12:00:00',
    'created_at' => '2026-10-08 12:00:00', 'paid_at' => '2026-10-08 12:00:00', 'gateway_txn_id' => '123'];
$cfg = ['active' => true, 'currency' => 'USD', 'gateways' => ['paypal' => true, 'mercadopago' => false, 'test' => false],
    'paypal_client_id' => 'fixture', 'paypal_client_secret' => 'fixture', 'paypal_email' => '', 'mercadopago_access_token' => ''];
$_SESSION = ['userid' => 42, 'username' => 'Admin', 'language_display' => 'en'];
$database = new XsollaStoreDatabase($row);
$shop = new VIPShop($database, $cfg);
xsStoreCheck(isset($shop->availableGateways()['paypal']), 'Independent Xsolla availability preserves configured legacy providers.');
xsStoreReject(static function() use($shop, $row) { $shop->adminResendOrder($row['order_token'], $row['updated_at']); }, 'Manual resend cannot recredit an Xsolla payment.');
xsStoreCheck(!$database->db->inTransaction() && $database->writes === 0, 'Rejected manual delivery releases its transaction without writes.');
xsStoreReject(static function() use($shop, $row) { $shop->refundOrder($row['order_token'], $row['updated_at']); }, 'Legacy refund cannot bypass Xsolla reversal policy.');
xsStoreCheck(!$database->db->inTransaction() && $database->writes === 0, 'Rejected legacy reversal releases its transaction without writes.');
xsStoreReject(static function() use($shop, $row) { $shop->completeVerifiedOrder($row['order_token'], '123', 'xsolla'); }, 'Legacy fulfillment rejects Xsolla provider invocation.');
xsStoreReject(static function() use($shop, $row) { $shop->completeVerifiedOrder($row['order_token'], '123', 'paypal'); }, 'Legacy fulfillment rejects an Xsolla order disguised as PayPal.', 'gateway mismatch');
xsStoreCheck(!$database->db->inTransaction() && $database->writes === 0, 'Disguised provider invocation cannot grant rewards or retain a transaction.');
xsStoreCheck(!$shop->switchOrderGateway($row['order_token'], 'paypal', 42), 'Existing Xsolla order cannot switch to another provider.');
xsStoreCheck(!$shop->switchOrderGateway($row['order_token'], 'xsolla', 42), 'Legacy order cannot switch into Xsolla.');
$shop->failOrder($row['order_token']);
xsStoreCheck($database->writes === 0 && strpos($database->lastSql, "gateway <> 'xsolla'") !== false, 'Legacy cancellation excludes Xsolla in its database write.');

$vipShop = $shop;
$shopMode = 'store';
$gateways = ['xsolla' => 'Xsolla', 'paypal' => 'PayPal'];
$orders = [array_replace($row, ['status' => 'sandbox_paid', 'delivered' => 1])];
require dirname(__DIR__, 2).'/templates/default/inc/commerce/helpers.php';
xsStoreCheck(isset($gatewayIcons['xsolla']), 'Xsolla uses the established provider icon presentation.');
ob_start();
require dirname(__DIR__, 2).'/templates/default/inc/commerce/history.php';
$history = ob_get_clean();
xsStoreCheck(strpos($history, 'Sandbox rewarded') !== false && strpos($history, 'commerce-badge-sandbox_paid') !== false, 'Rewarded sandbox purchase has a distinct order history state.');
xsStoreCheck(strpos($history, 'commerce-resume') === false, 'Rewarded sandbox order cannot resume checkout from history.');
$order = $row;
$discountShown = 0;
// Omit reward detail for this rendering check, avoiding physical currency inspection.
$order['credits_amount'] = null;
ob_start();
require dirname(__DIR__, 2).'/templates/default/inc/commerce/checkout.php';
$checkout = ob_get_clean();
xsStoreCheck(strpos($checkout, 'api/payments/xsolla.php?token=') !== false, 'Xsolla checkout uses its independent public endpoint.');
xsStoreCheck(strpos($checkout, '?switch=') === false, 'Xsolla checkout does not offer provider switching.');
xsStoreCheck(strpos($commerceCopy['sandboxPaidHint'], 'game rewards were granted') !== false, 'Sandbox status explains that its game rewards were granted.');

foreach (['es' => 'se otorgaron sus recompensas', 'pt' => 'recompensas do jogo foram concedidas'] as $language => $rewardText) {
    $_SESSION['language_display'] = $language;
    require dirname(__DIR__, 2).'/templates/default/inc/commerce/helpers.php';
    ob_start();
    require dirname(__DIR__, 2).'/templates/default/inc/commerce/history.php';
    $localizedHistory = ob_get_clean();
    xsStoreCheck(strpos($localizedHistory, 'Sandbox recompensado') !== false && strpos($localizedHistory, 'commerce-resume') === false, 'Rewarded sandbox history remains distinct and final in '.$language.'.');
    xsStoreCheck(strpos($commerceCopy['sandboxPaidHint'], $rewardText) !== false, 'Localized sandbox receipt confirms granted game rewards in '.$language.'.');
}

function csrf_field() { return '<input type="hidden" name="csrf" value="fixture">'; }
$token = $row['order_token'];
foreach ([true, false] as $sandbox) {
    $settings = new class($sandbox) {
        private bool $sandbox;
        public function __construct(bool $sandbox) { $this->sandbox = $sandbox; }
        public function sandbox(): bool { return $this->sandbox; }
    };
    ob_start();
    require dirname(__DIR__, 2).'/templates/default/inc/commerce/xsolla-checkout.php';
    $providerCheckout = ob_get_clean();
    xsStoreCheck((strpos($providerCheckout, 'this test purchase will add the selected coins or VIP') !== false) === $sandbox, 'Only sandbox confirmation explains its test reward delivery.');
    xsStoreCheck(strpos($providerCheckout, 'will not add') === false && strpos($providerCheckout, 'api/payments/xsolla.php?token=') !== false, 'Provider confirmation preserves checkout routing without stale sandbox delivery copy.');
}
echo 'PASS: '.$checks.' Xsolla store isolation and presentation checks. No charges or database writes.'.PHP_EOL;
