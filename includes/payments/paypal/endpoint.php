<?php
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if(!in_array($method, ['GET','POST'], true)) { header('Allow: GET, POST'); http_response_code(405); exit; }
if($method === 'GET' && empty($_GET['token']) && empty($_GET['paypalreturn'])) { http_response_code(400); exit('Order reference required.'); }
\WebEngine\Backend\Payments\Runtime::boot($method === 'GET');
$vipShop = backend()->services()->get('payments.shop');
$cfg = loadConfig('vipshop');

$sandbox = (bool)($cfg['paypal_enable_sandbox'] ?? false);
$clientId = $cfg['paypal_client_id'] ?? '';
$clientSecret = $cfg['paypal_client_secret'] ?? '';
$sellerEmail = $cfg['paypal_email'] ?? '';
$webhookId = $cfg['paypal_webhook_id'] ?? '';
$restEnabled = (check_value($clientId) && check_value($clientSecret));

$apiBase = $sandbox ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
$webscrUrl = $sandbox ? 'https://www.sandbox.paypal.com/cgi-bin/webscr' : 'https://www.paypal.com/cgi-bin/webscr';


require __DIR__. ($method === 'GET' ? '/checkout.php' : '/webhook.php');
