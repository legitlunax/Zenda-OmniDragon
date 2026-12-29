<?php
declare(strict_types=1);
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\RequestContext;
define('access', 'api');
ini_set('display_errors', '0'); ob_start();
$requestId = bin2hex(random_bytes(8));
try {
    require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';
    RequestContext::start('api', 'request', $requestId);
    $bootstrapDiagnosticContext = RequestContext::scope('api', 'bootstrap');
    try {
        $kernel = require dirname(__DIR__) . '/bootstrap.php';
    } finally {
        RequestContext::restore($bootstrapDiagnosticContext);
    }
    $request = Request::capture($kernel->settings()['api']['max_body_bytes']);
    $response = $kernel->handle($request, $requestId);
    $requestId = $response->headers['X-Request-ID'];
} catch(Exception $e) {
    $response = new Response(['error' => ['status' => $e->status, 'message' => $e->getMessage(), 'request_id' => $requestId]], $e->status, $e->headers);
} catch(Throwable $e) {
    if(class_exists(ErrorHandler::class)) $requestId = ErrorHandler::report($e, 'api', 'bootstrap');
    $response = new Response(['error' => ['status' => 500, 'message' => 'An internal error occurred.', 'request_id' => $requestId]], 500);
}
ob_end_clean();
$response->send($requestId, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD');
