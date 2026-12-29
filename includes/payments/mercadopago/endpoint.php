<?php
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if(!in_array($method, ['GET','POST'], true)) { header('Allow: GET, POST'); http_response_code(405); exit; }
if($method === 'GET' && empty($_GET['token'])) { http_response_code(400); exit('Order reference required.'); }
\WebEngine\Backend\Payments\Runtime::boot($method === 'GET');
$vipShop = backend()->services()->get('payments.shop');
$cfg = loadConfig('vipshop');
$accessToken = $cfg['mercadopago_access_token'] ?? '';
$sandbox = (bool)($cfg['mercadopago_sandbox'] ?? false);
$currencyCode = strtoupper($cfg['currency'] ?? 'USD');

$mpClient = new \WebEngine\Backend\Payments\MercadoPago\Client((string)$accessToken);
require __DIR__. ($method === 'GET' ? '/checkout.php' : '/webhook.php');
