<?php
/* ============================================================
   WEBHOOK CALLBACK
   ============================================================ */
header('Content-Type: application/json; charset=utf-8');
if(($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    die('{"status":"method_not_allowed"}');
}
require_once __PATH_CLASSES__.'class.mercadopagowebhook.php';
$mpLog = function($event, $detail) {
    $detail = str_replace(array("\r", "\n"), ' ', $detail);
    @file_put_contents(__PATH_LOGS__.'vipshop.log', '['.date('Y-m-d H:i:s').'] [MP '.strtoupper($event).'] '.$detail."\n", FILE_APPEND | LOCK_EX);
};
$handler = new MercadoPagoWebhook($vipShop, array($mpClient, 'request'), $mpLog);
$payload = json_decode(\WebEngine\Backend\Payments\Endpoint::body(), true, 512, JSON_BIGINT_AS_STRING);
list($httpStatus, $result) = $handler->handle($payload);
http_response_code($httpStatus);
die(json_encode(array('status' => $result)));
