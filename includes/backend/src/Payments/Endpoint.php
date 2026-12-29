<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments;
use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\RequestContext;

final class Endpoint
{
    public static function body(?callable $onRejected = null): string
    {
        $body = file_get_contents('php://input', false, null, 0, 1048577);
        if ($body === false || strlen($body) > 1048576) {
            if ($onRejected !== null) { try { $onRejected(); } catch (\Throwable $ignored) {} }
            http_response_code(413);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Invalid payload size']); exit;
        }
        return $body;
    }
    public static function dispatch(string $provider, bool $webhook = false): void
    {
        $files = [
            'paypal' => 'paypal/endpoint.php', 'mercadopago' => 'mercadopago/endpoint.php',
            'tebex' => $webhook ? 'tebex/webhook.php' : 'tebex/checkout.php', 'test' => 'test/checkout.php',
            'paymentwall' => $webhook ? 'paymentwall/webhook.php' : 'paymentwall/checkout.php',
            'xsolla' => $webhook ? 'xsolla/webhook.php' : 'xsolla/checkout.php',
            'stripe' => $webhook ? 'stripe/webhook.php' : 'stripe/checkout.php',
        ];
        if (!isset($files[$provider]) || ($webhook && !in_array($provider,['tebex','paymentwall','xsolla','stripe'],true))) {
            http_response_code(404); return;
        }
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        $dispatchDiagnosticOperation = 'dispatch.'.$provider;
        $dispatchDiagnosticContext = RequestContext::scope('payments', $dispatchDiagnosticOperation);
        try {
            require backend()->root().'/includes/payments/'.$files[$provider];
        } catch (\Throwable $error) {
            $reference = ErrorHandler::report($error, 'payments', $dispatchDiagnosticOperation);
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Payment processing is temporarily unavailable.', 'reference' => $reference]);
        } finally {
            RequestContext::restore($dispatchDiagnosticContext);
        }
    }
}
