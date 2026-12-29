<?php
/**
 * WebEngine CMS - Live Online Count API
 * https://webenginecms.org/
 * 
 * Returns the current online player count as JSON.
 */

use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\RequestContext;

define('access', 'api');

ini_set('display_errors', '0');
ob_start();
$requestId = bin2hex(random_bytes(8));
try {
    require_once dirname(__DIR__) . '/includes/backend/autoload.php';
    RequestContext::start('online', 'request', $requestId);
    $bootstrapDiagnosticContext = RequestContext::scope('online', 'bootstrap');
    try {
        $kernel = require __DIR__ . '/bootstrap.php';
    } finally {
        RequestContext::restore($bootstrapDiagnosticContext);
    }
    // Use the exact same policies/read service as /api/v1/status, while preserving
    // this endpoint's original {"online": n} shape for the existing template.
    $response = $kernel->handle(new \WebEngine\Backend\Http\Request($_SERVER['REQUEST_METHOD'] ?? 'GET', '/status', [], [], [], $_SERVER['REMOTE_ADDR'] ?? 'unknown'), $requestId);
    if($response->status === 200) $response->payload = $response->payload['data'];
    $requestId = $response->headers['X-Request-ID'];
} catch(Throwable $e) {
    if(class_exists(ErrorHandler::class)) $requestId = ErrorHandler::report($e, 'online', 'bootstrap');
    $response = new \WebEngine\Backend\Http\Response(['error' => ['status' => 503, 'message' => 'Online count is unavailable.', 'request_id' => $requestId]], 503);
}
ob_end_clean();
$response->send($requestId, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD');
