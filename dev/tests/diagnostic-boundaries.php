<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments {
    // Controllers are real includes; bootstrap and request-body dependencies are memory-only.
    final class Runtime {
        public static function boot(bool $browser): void { $GLOBALS['diagnosticBoundaryBoots'][] = $browser; }
    }
    final class Endpoint {
        public static function body(): string { return $GLOBALS['diagnosticBoundaryBody']; }
    }
}
namespace WebEngine\Backend\Payments\Xsolla {
    // Never load the installed/private Xsolla settings file.
    final class Settings {
        public static function load(string $root): self { return new self(); }
        public function ready(): bool { return $GLOBALS['diagnosticBoundaryScenario'] !== 'xsolla.unavailable'; }
        public function secret(): string { return 'fixture-only-secret'; }
        public function projectId(): int { return 1; }
    }
}
namespace {
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\Logger;
use WebEngine\Backend\Support\RequestContext;

final class DiagnosticBoundaryConfiguration {
    public function json(string $name): array {
        if ($name === 'voteshop') return ['active' => true];
        if ($name === 'vipshop') return ['paymentwall_secret_key' => 'fixture-only-secret', 'tebex_webhook_secret' => 'fixture-only-secret'];
        throw new RuntimeException('Unexpected fixture configuration name.');
    }
}
final class DiagnosticBoundaryShop {
    public array $requestIds = [];
    private function fail(): void { throw new RuntimeException('private-fixture-secret SQL SELECT password provider payload'); }
    public function paymentwallCheckoutOrder(string $token, int $user): array { $this->fail(); }
    public function paymentwallPingback(array $params): void {
        if ($GLOBALS['diagnosticBoundaryScenario'] === 'paymentwall.failure') $this->fail();
    }
    public function tebexCheckout(string $token, int $user, string $ip): string { $this->fail(); }
    public function getOrderByToken(string $token): array { $this->fail(); }
    public function xsolla(): self { return $this; }
    public function checkout(string $token, int $user, string $requestId): string { $this->requestIds[] = $requestId; $this->fail(); }
    public function handleRaw(string $raw, string $authorization, string $requestId): void {
        $this->requestIds[] = $requestId;
        if ($GLOBALS['diagnosticBoundaryScenario'] === 'xsolla.failure') $this->fail();
    }
}
final class DiagnosticBoundaryFlow {
    public int $calls = 0;
    public function complete(int $user, string $username, array $parameters): array {
        ++$this->calls;
        if ($GLOBALS['diagnosticBoundaryScenario'] === 'discord.domain') throw new DomainException('Authorization expired. Please begin again.');
        if ($GLOBALS['diagnosticBoundaryScenario'] === 'discord.failure') throw new RuntimeException('private-fixture-secret oauth token SQL payload');
        return ['awarded' => 0];
    }
}
final class DiagnosticBoundaryLimiter { public function consume(...$arguments): void {} }
final class DiagnosticBoundaryServices {
    public DiagnosticBoundaryShop $shop;
    public DiagnosticBoundaryFlow $flow;
    public function __construct() { $this->shop = new DiagnosticBoundaryShop(); $this->flow = new DiagnosticBoundaryFlow(); }
    public function get(string $name) {
        if ($name === 'payments.shop') return $this->shop;
        if ($name === 'discord.flow') return $this->flow;
        if ($name === 'rate_limiter') return new DiagnosticBoundaryLimiter();
        throw new RuntimeException('Unexpected fixture service.');
    }
}
final class DiagnosticBoundaryBackend {
    private string $root;
    private Logger $logger;
    private DiagnosticBoundaryServices $services;
    public function __construct(string $root, string $fixtureRoot) {
        $this->root = $root;
        $this->logger = new Logger($fixtureRoot.'/includes/logs/backend.jsonl');
        $this->services = new DiagnosticBoundaryServices();
    }
    public function root(): string { return $this->root; }
    public function logger(): Logger { return $this->logger; }
    public function config(): DiagnosticBoundaryConfiguration { return new DiagnosticBoundaryConfiguration(); }
    public function services(): DiagnosticBoundaryServices { return $this->services; }
}
function backend(): DiagnosticBoundaryBackend { return $GLOBALS['diagnosticBoundaryBackend']; }
function isLoggedIn(): bool { return true; }
function csrf_validate(): bool { return true; }
function canAccessAdminCP(string $username): bool { return false; }

if (($argv[1] ?? '') === '--worker' && ($argv[2] ?? '') === 'mercadopago.standalone') {
    // This compatibility mode deliberately does not register the backend autoloader or observer.
    require $root.'/includes/payments/mercadopago/Handler.php';
    $events = [];
    $handler = new MercadoPagoWebhook(new stdClass(), static function (): array {
        throw new RuntimeException('private-fixture-secret');
    }, static function ($event, $detail) use (&$events): void { $events[] = [$event, $detail]; });
    $result = $handler->handle(['type' => 'payment', 'data' => ['id' => '42']]);
    echo json_encode(['result' => $result, 'events' => $events, 'observer_loaded' => class_exists(ErrorHandler::class, false)], JSON_THROW_ON_ERROR);
    exit;
}
require $root.'/includes/backend/autoload.php';

if (($argv[1] ?? '') === '--worker') {
    $scenario = $argv[2] ?? '';
    $fixtureRoot = $argv[3] ?? '';
    $ownedPrefix = str_replace('\\', '/', sys_get_temp_dir()).'/webengine-diagnostic-boundaries-';
    if (!is_string($fixtureRoot) || !preg_match('~^'.preg_quote($ownedPrefix, '~').'[a-f0-9]{16}/'.preg_quote($scenario, '~').'$~D', str_replace('\\', '/', $fixtureRoot))
        || !is_dir($fixtureRoot.'/includes/logs')) throw new RuntimeException('Invalid owned fixture directory.');
    $controllers = [
        'paymentwall.checkout' => 'includes/payments/paymentwall/checkout.php',
        'paymentwall.failure' => 'includes/payments/paymentwall/webhook.php',
        'paymentwall.success' => 'includes/payments/paymentwall/webhook.php',
        'tebex.checkout' => 'includes/payments/tebex/checkout.php',
        'tebex.failure' => 'includes/payments/tebex/webhook.php',
        'xsolla.checkout' => 'includes/payments/xsolla/checkout.php',
        'xsolla.failure' => 'includes/payments/xsolla/webhook.php',
        'xsolla.success' => 'includes/payments/xsolla/webhook.php',
        'xsolla.rejected' => 'includes/payments/xsolla/webhook.php',
        'xsolla.unavailable' => 'includes/payments/xsolla/checkout.php',
        'discord.failure' => 'includes/discord/callback.php',
        'discord.domain' => 'includes/discord/callback.php',
        'discord.success' => 'includes/discord/callback.php',
    ];
    if (!isset($controllers[$scenario]) && $scenario !== 'mercadopago.failure') throw new RuntimeException('Unsupported boundary fixture.');
    $GLOBALS['diagnosticBoundaryScenario'] = $scenario;
    $GLOBALS['diagnosticBoundaryBoots'] = [];
    $GLOBALS['diagnosticBoundaryBody'] = '';
    $GLOBALS['diagnosticBoundaryEvents'] = [];
    $GLOBALS['diagnosticBoundaryBackend'] = new DiagnosticBoundaryBackend($root, $fixtureRoot);
    define('access', 'api');
    define('__BASE_URL__', 'https://fixture.invalid/');
    define('__PATH_TEMPLATE_ROOT__', $fixtureRoot.'/templates/');
    $_SESSION = ['valid' => true, 'userid' => 42, 'username' => 'FixtureOwner'];
    $_GET = ['token' => str_repeat('a', 64)];
    $_POST = [];
    $_SERVER = ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '192.0.2.1'];
    RequestContext::start('fixture', 'boundary', '0123456789abcdef');
    ErrorHandler::install($fixtureRoot);
    if ($scenario === 'xsolla.checkout') $_SERVER['REQUEST_METHOD'] = 'POST';
    if (strpos($scenario, 'paymentwall.') === 0 && $scenario !== 'paymentwall.checkout') {
        require_once $root.'/includes/payments/paymentwall/Gateway.php';
        $params = ['sign_version' => '3', 'goodsid' => str_repeat('a', 64), 'ref' => 'fixture-only-payment'];
        $params['sig'] = VIPShopPaymentwall::signature($params, 'fixture-only-secret');
        $_SERVER['QUERY_STRING'] = http_build_query($params);
    }
    if ($scenario === 'tebex.failure') {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['diagnosticBoundaryBody'] = json_encode(['id' => 'fixture-only-event', 'type' => 'payment.completed',
            'subject' => ['custom' => ['vipshop_order' => str_repeat('a', 64)]]], JSON_THROW_ON_ERROR);
        $_SERVER['HTTP_X_SIGNATURE'] = hash_hmac('sha256', hash('sha256', $GLOBALS['diagnosticBoundaryBody']), 'fixture-only-secret');
    }
    if (in_array($scenario, ['xsolla.failure', 'xsolla.success', 'xsolla.rejected'], true)) {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $GLOBALS['diagnosticBoundaryBody'] = '{"notification_type":"user_validation","private":"private-fixture-payload"}';
        $_SERVER['HTTP_AUTHORIZATION'] = 'Signature '.sha1($GLOBALS['diagnosticBoundaryBody'].'fixture-only-secret');
        if ($scenario === 'xsolla.rejected') $_SERVER['HTTP_AUTHORIZATION'] = 'Signature '.str_repeat('0', 40);
    }
    ob_start();
    register_shutdown_function(static function () use ($fixtureRoot): void {
        $body = ob_get_clean();
        $log = $fixtureRoot.'/includes/logs/backend.jsonl';
        $logs = [];
        if (is_file($log)) foreach (file($log, FILE_SKIP_EMPTY_LINES | FILE_IGNORE_NEW_LINES) as $line) $logs[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $context = RequestContext::current();
        echo json_encode(['status' => http_response_code() ?: 200, 'body' => $body,
            'notices' => array_intersect_key($_SESSION, array_fill_keys(['vipshop_paymentwall_error', 'vipshop_tebex_error', 'vipshop_xsolla_error', 'discord_link_notice'], true)),
            'request_id' => $context !== null ? $context->id() : null, 'module' => $context !== null ? $context->module() : null,
            'operation' => $context !== null ? $context->operation() : null, 'logs' => $logs,
            'boots' => $GLOBALS['diagnosticBoundaryBoots'], 'events' => $GLOBALS['diagnosticBoundaryEvents'],
            'service_ids' => backend()->services()->shop->requestIds, 'flow_calls' => backend()->services()->flow->calls], JSON_THROW_ON_ERROR);
    });
    if ($scenario === 'mercadopago.failure') {
        require $root.'/includes/payments/mercadopago/Handler.php';
        $handler = new MercadoPagoWebhook(new stdClass(), static function (): array { throw new RuntimeException('private-fixture-secret SQL payload'); },
            static function ($event, $detail): void { $GLOBALS['diagnosticBoundaryEvents'][] = [$event, $detail]; });
        [$status, $result] = $handler->handle(['type' => 'payment', 'data' => ['id' => '42']]);
        http_response_code($status);
        echo json_encode(['status' => $result], JSON_THROW_ON_ERROR);
        exit;
    }
    require $root.'/'.$controllers[$scenario];
    exit;
}

$checks = 0;
function diagnosticBoundaryCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function diagnosticBoundaryWorker(string $scenario, string $fixtureRoot): array {
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', $scenario, $fixtureRoot],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
    if (!is_resource($process)) throw new RuntimeException('Could not start boundary fixture worker.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 0 || $error !== '') throw new RuntimeException('Boundary fixture worker failed: '.$scenario);
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}
$temporaryRoot = str_replace('\\', '/', sys_get_temp_dir()).'/webengine-diagnostic-boundaries-'.bin2hex(random_bytes(8));
if (!mkdir($temporaryRoot, 0700)) throw new RuntimeException('Could not create boundary fixture root.');
$cases = ['paymentwall.checkout', 'paymentwall.failure', 'paymentwall.success', 'tebex.checkout', 'tebex.failure',
    'xsolla.checkout', 'xsolla.failure', 'xsolla.success', 'xsolla.rejected', 'xsolla.unavailable',
    'discord.failure', 'discord.domain', 'discord.success', 'mercadopago.failure'];
$results = [];
try {
    foreach ($cases as $case) {
        $caseRoot = $temporaryRoot.'/'.$case;
        if (!mkdir($caseRoot.'/includes/logs', 0700, true)) throw new RuntimeException('Could not create owned boundary case.');
        $results[$case] = diagnosticBoundaryWorker($case, $caseRoot);
        $serialized = json_encode($results[$case], JSON_THROW_ON_ERROR);
        diagnosticBoundaryCheck(strpos($serialized, 'private-fixture') === false, 'Response/diagnostic privacy: '.$case);
        diagnosticBoundaryCheck(strpos($serialized, 'fixture-only-secret') === false && strpos($serialized, str_repeat('a', 64)) === false, 'Provider secrets/order tokens are absent: '.$case);
    }
    foreach (['paymentwall.checkout' => 'Paymentwall checkout could not be opened. Please try again or contact support.',
        'tebex.checkout' => 'Tebex checkout could not be opened. Please verify your selection or contact support if this continues.'] as $case => $notice) {
        $provider = strstr($case, '.', true);
        diagnosticBoundaryCheck($results[$case]['status'] === 303 && $results[$case]['body'] === '' && $results[$case]['notices']['vipshop_'.$provider.'_error'] === $notice, 'Checkout keeps its existing redirect status/session notice: '.$provider);
    }
    diagnosticBoundaryCheck($results['paymentwall.failure']['status'] === 503 && $results['paymentwall.failure']['body'] === 'Payment could not be processed; retry required', 'Paymentwall failure keeps exact retry response');
    diagnosticBoundaryCheck($results['paymentwall.success']['status'] === 200 && $results['paymentwall.success']['body'] === 'OK' && $results['paymentwall.success']['logs'] === [], 'Paymentwall success keeps exact acknowledgment without an error diagnostic');
    diagnosticBoundaryCheck($results['tebex.failure']['status'] === 503 && $results['tebex.failure']['body'] === '{"error":"Payment could not be delivered; retry required"}', 'Tebex failure keeps exact retry status/body');
    foreach (['paymentwall.checkout', 'paymentwall.failure', 'tebex.checkout', 'tebex.failure', 'mercadopago.failure', 'discord.failure'] as $case) {
        [$provider, $action] = explode('.', $case);
        $expectedModule = $provider === 'discord' ? 'discord' : 'payments.'.$provider;
        $expectedId = $provider === 'discord' ? 'DISCORD_LINK_FAILED' : ($action === 'checkout' ? 'PAYMENT_CHECKOUT_FAILED' : 'PAYMENT_CONFIRMATION_FAILED');
        $logs = $results[$case]['logs'];
        diagnosticBoundaryCheck(count($logs) === 1 && $logs[0]['request_id'] === '0123456789abcdef' && $logs[0]['module'] === $expectedModule && $logs[0]['error_id'] === $expectedId, 'Caught error is structured and correlated: '.$case);
    }
    foreach (['xsolla.checkout', 'xsolla.failure', 'xsolla.success', 'xsolla.rejected', 'xsolla.unavailable'] as $case) {
        $result = $results[$case];
        diagnosticBoundaryCheck((bool) preg_match('/^[a-f0-9]{32}$/D', $result['request_id']) && $result['module'] === 'payments.xsolla', 'Xsolla preserves its existing 32-hex request context: '.$case);
        if ($result['logs'] !== []) {
            $loggedId = $result['logs'][0]['request_id'] ?? $result['logs'][0]['context']['request_id'] ?? null;
            diagnosticBoundaryCheck($loggedId === $result['request_id'], 'Xsolla diagnostic/audit shares controller correlation: '.$case);
        }
    }
    $checkout = $results['xsolla.checkout'];
    diagnosticBoundaryCheck($checkout['status'] === 303 && $checkout['notices']['vipshop_xsolla_error'] === 'Xsolla checkout could not be opened. Reference: '.$checkout['request_id'] && $checkout['service_ids'] === [$checkout['request_id']], 'Xsolla checkout service and existing safe session response share the same ID');
    $failure = $results['xsolla.failure']; $body = json_decode($failure['body'], true, 512, JSON_THROW_ON_ERROR);
    diagnosticBoundaryCheck($failure['status'] === 503 && $body === ['error' => ['code' => 'INTERNAL_SERVER_ERROR', 'message' => 'Payment processing temporarily unavailable; retry required'], 'request_id' => $failure['request_id']] && $failure['service_ids'] === [$failure['request_id']], 'Xsolla unexpected failure preserves exact retry envelope and service correlation');
    $success = $results['xsolla.success'];
    $successActions=array_column($success['logs'],'action');
    diagnosticBoundaryCheck($success['status'] === 204 && $success['body'] === '' && in_array('xsolla_webhook_processed',$successActions,true) && $success['service_ids'] === [$success['request_id']], 'Xsolla success keeps its empty 204 acknowledgment and records processing');
    $rejected = $results['xsolla.rejected']; $body = json_decode($rejected['body'], true, 512, JSON_THROW_ON_ERROR);
    diagnosticBoundaryCheck($rejected['status'] === 400 && $body === ['error' => ['code' => 'INVALID_SIGNATURE', 'message' => 'Invalid signature'], 'request_id' => $rejected['request_id']] && $rejected['service_ids'] === [] && $rejected['boots'] === [], 'Xsolla domain rejection keeps its existing envelope without startup/delivery');
    $unavailable = $results['xsolla.unavailable']; $body = json_decode($unavailable['body'], true, 512, JSON_THROW_ON_ERROR);
    diagnosticBoundaryCheck($unavailable['status'] === 503 && $body === ['error' => 'Xsolla checkout is unavailable.', 'request_id' => $unavailable['request_id']] && $unavailable['boots'] === [], 'Xsolla disabled checkout retains its response without runtime startup');
    diagnosticBoundaryCheck($results['discord.failure']['status'] === 303 && $results['discord.failure']['notices']['discord_link_notice'] === ['type' => 'error', 'message' => 'Discord linking could not complete. Please try again.'], 'Discord unexpected failure retains the existing redirect notice');
    diagnosticBoundaryCheck($results['discord.domain']['status'] === 303 && $results['discord.domain']['notices']['discord_link_notice'] === ['type' => 'error', 'message' => 'Authorization expired. Please begin again.'] && $results['discord.domain']['logs'] === [], 'Discord expected domain notice remains unchanged');
    diagnosticBoundaryCheck($results['discord.success']['status'] === 303 && $results['discord.success']['notices']['discord_link_notice'] === ['type' => 'success', 'message' => 'Discord linked permanently.'] && $results['discord.success']['logs'][0]['action'] === 'discord.link', 'Discord success notice/audit remain compatible');
    $mp = $results['mercadopago.failure'];
    diagnosticBoundaryCheck($mp['status'] === 503 && $mp['body'] === '{"status":"retry"}' && $mp['events'] === [['webhook_failed', 'PAYMENT_CONFIRMATION_FAILED reference=0123456789abcdef']], 'MercadoPago keeps retry response and injected callback event/signature while sanitizing detail');
    $standalone = diagnosticBoundaryWorker('mercadopago.standalone', $temporaryRoot);
    diagnosticBoundaryCheck($standalone === ['result' => [503, 'retry'], 'events' => [['webhook_failed', 'PAYMENT_CONFIRMATION_FAILED']], 'observer_loaded' => false], 'Direct MercadoPago include works without a backend autoloader or observer');
    echo "PASS: $checks diagnostic boundary contracts. Actual controller includes with synthetic runtime/services and owned logs; CLI does not inspect native headers.\n";
} finally {
    foreach ($cases as $case) {
        $caseRoot = $temporaryRoot.'/'.$case;
        $log = $caseRoot.'/includes/logs/backend.jsonl';
        if (is_file($log)) unlink($log);
        foreach (['/includes/logs', '/includes', ''] as $suffix) if (is_dir($caseRoot.$suffix)) rmdir($caseRoot.$suffix);
    }
    rmdir($temporaryRoot);
}
}
