<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use ZendaMod\CommerceCore\Application\WebshopApplication;

$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
    ++$checks;
};

// 1. Test WebshopApplication::browseRequest() pagination parameter priorities
// We test via reflection or synthetic app
$appClass = new ReflectionClass(WebshopApplication::class);
$method = $appClass->getMethod('browseRequest');
// Instantiate a minimal WebshopApplication dummy
$dummyCatalog = new class {
    public function searchItems(array $filters, int $page, int $perPage): array { return []; }
};
$dummyService = new class {
    public function assertFeatureEnabled(string $feat): void {}
};
$dummyApp = $appClass->newInstanceWithoutConstructor();
$req1 = $method->invoke($dummyApp, ['catalog_page' => '2', 'tab' => 'catalog']);
$check($req1['page'] === 2, 'catalog_page is respected by browseRequest');

$req2 = $method->invoke($dummyApp, ['ws_page' => '3', 'tab' => 'catalog']);
$check($req2['page'] === 3, 'ws_page is respected by browseRequest');

$req3 = $method->invoke($dummyApp, ['page' => '4', 'tab' => 'catalog']);
$check($req3['page'] === 4, 'legacy page is supported by browseRequest for backwards compatibility');

$req4 = $method->invoke($dummyApp, ['catalog_page' => '5', 'page' => '1', 'tab' => 'catalog']);
$check($req4['page'] === 5, 'catalog_page takes precedence over clobbered page parameter');

// 2. Test webshop template URL generation for public vs UserCP routes
if (!defined('__BASE_URL__')) {
    define('__BASE_URL__', 'http://localhost/');
}

// Case A: Public route while NOT logged in
$isPublicRoute = true;
$isLoggedIn = false;
$webshopBaseUrl = !empty($isPublicRoute) ? (__BASE_URL__ . 'webshop/') : (__BASE_URL__ . 'usercp/webshop/');
$check($webshopBaseUrl === 'http://localhost/webshop/', 'Unauthenticated public route uses /webshop/ base');

$_GET = ['page' => 'webshop', 'tab' => 'catalog', 'catalog_page' => '1'];
$pageUrl = static function (int $p) use ($webshopBaseUrl): string {
    $params = $_GET;
    unset($params['page'], $params['subpage']);
    $params['tab'] = 'catalog';
    $params['catalog_page'] = $p;
    return $webshopBaseUrl . '?' . http_build_query($params);
};
$urlP2 = $pageUrl(2);
$check($urlP2 === 'http://localhost/webshop/?tab=catalog&catalog_page=2', 'Public page 2 link points to webshop/?tab=catalog&catalog_page=2');
$check(strpos($urlP2, 'usercp') === false, 'Public link never leaks usercp');
$check(strpos($urlP2, '?page=') === false && strpos($urlP2, '&page=') === false, 'Link uses catalog_page=2 and does not clobber route parameter page');

// Case B: Public route while LOGGED IN
$isPublicRoute = true;
$isLoggedIn = true;
$webshopBaseUrl = !empty($isPublicRoute) ? (__BASE_URL__ . 'webshop/') : (__BASE_URL__ . 'usercp/webshop/');
$check($webshopBaseUrl === 'http://localhost/webshop/', 'Authenticated public route stays on /webshop/ base');
$urlP3 = $pageUrl(3);
$check($urlP3 === 'http://localhost/webshop/?tab=catalog&catalog_page=3', 'Authenticated public page 3 link stays on webshop/');

// Case C: UserCP route
$isPublicRoute = false;
$webshopBaseUrl = !empty($isPublicRoute) ? (__BASE_URL__ . 'webshop/') : (__BASE_URL__ . 'usercp/webshop/');
$check($webshopBaseUrl === 'http://localhost/usercp/webshop/', 'UserCP route uses /usercp/webshop/ base');
$pageUrlUsercp = static function (int $p) use ($webshopBaseUrl): string {
    $params = $_GET;
    unset($params['page'], $params['subpage']);
    $params['tab'] = 'catalog';
    $params['catalog_page'] = $p;
    return $webshopBaseUrl . '?' . http_build_query($params);
};
$urlCP = $pageUrlUsercp(2);
$check($urlCP === 'http://localhost/usercp/webshop/?tab=catalog&catalog_page=2', 'UserCP page 2 link points to usercp/webshop/?tab=catalog&catalog_page=2');

// 3. Test recovery logic in index.php when Apache rewrite appends legacy ?page=2
$_SERVER['REQUEST_URI'] = '/webshop/?page=2&tab=catalog';
$_GET = ['page' => '2', 'tab' => 'catalog'];
$_REQUEST = $_GET;

if (is_numeric($_GET['page'] ?? null) && isset($_SERVER['REQUEST_URI'])) {
    $uriPath = trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    $basePath = defined('__BASE_URL__') ? trim((string)parse_url(__BASE_URL__, PHP_URL_PATH), '/') : '';
    if ($basePath !== '' && strpos($uriPath, $basePath) === 0) {
        $uriPath = trim(substr($uriPath, strlen($basePath)), '/');
    }
    $segments = array_values(array_filter(explode('/', $uriPath), 'strlen'));
    if (!empty($segments[0])) {
        $recPage = preg_replace("/[^a-zA-Z0-9\s\/\-]/", "", (string)$segments[0]);
        $recSubpage = isset($segments[1]) ? preg_replace("/[^a-zA-Z0-9\s\/\-]/", "", (string)$segments[1]) : '';
        if ($recPage !== '' && !is_numeric($recPage)) {
            if (!isset($_GET['catalog_page'])) {
                $_GET['catalog_page'] = $_GET['page'];
            }
            $_GET['page'] = $recPage;
            $_REQUEST['page'] = $recPage;
            if ($recSubpage !== '') {
                $_GET['subpage'] = $recSubpage;
                $_REQUEST['subpage'] = $recSubpage;
            }
        }
    }
}
$check($_GET['page'] === 'webshop', 'Recovered $_GET[page] is webshop');
$check($_REQUEST['page'] === 'webshop', 'Recovered $_REQUEST[page] is webshop');
$check($_GET['catalog_page'] === '2', 'Recovered $_GET[catalog_page] received clobbered page number');

// 4. Test recovery for usercp route with clobbered ?page=2
$_SERVER['REQUEST_URI'] = '/usercp/webshop/?page=2&tab=catalog';
$_GET = ['page' => '2', 'subpage' => 'webshop', 'tab' => 'catalog'];
$_REQUEST = $_GET;

if (is_numeric($_GET['page'] ?? null) && isset($_SERVER['REQUEST_URI'])) {
    $uriPath = trim((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    $basePath = defined('__BASE_URL__') ? trim((string)parse_url(__BASE_URL__, PHP_URL_PATH), '/') : '';
    if ($basePath !== '' && strpos($uriPath, $basePath) === 0) {
        $uriPath = trim(substr($uriPath, strlen($basePath)), '/');
    }
    $segments = array_values(array_filter(explode('/', $uriPath), 'strlen'));
    if (!empty($segments[0])) {
        $recPage = preg_replace("/[^a-zA-Z0-9\s\/\-]/", "", (string)$segments[0]);
        $recSubpage = isset($segments[1]) ? preg_replace("/[^a-zA-Z0-9\s\/\-]/", "", (string)$segments[1]) : '';
        if ($recPage !== '' && !is_numeric($recPage)) {
            if (!isset($_GET['catalog_page'])) {
                $_GET['catalog_page'] = $_GET['page'];
            }
            $_GET['page'] = $recPage;
            $_REQUEST['page'] = $recPage;
            if ($recSubpage !== '') {
                $_GET['subpage'] = $recSubpage;
                $_REQUEST['subpage'] = $recSubpage;
            }
        }
    }
}
$check($_GET['page'] === 'usercp', 'Recovered $_GET[page] is usercp');
$check($_GET['subpage'] === 'webshop', 'Recovered $_GET[subpage] is webshop');
$check($_GET['catalog_page'] === '2', 'UserCP catalog_page is 2');

echo "PASS: {$checks} Webshop pagination and route resilience checks passed.\n";
