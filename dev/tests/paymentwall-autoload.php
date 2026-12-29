<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
if(class_exists('VIPShopPaymentwall',false)||class_exists('VIPShop',false))throw new RuntimeException('Regression test must begin before either payment class is loaded.');
$cfg=['gateways'=>['paymentwall'=>true],'paymentwall_project_key'=>'fixture-key','paymentwall_secret_key'=>'fixture-secret','paymentwall_widget'=>'p1_1'];
if(!VIPShopPaymentwall::ready($cfg))throw new RuntimeException('Admin credential validation cannot load Paymentwall directly.');
if(class_exists('VIPShop',false))throw new RuntimeException('Paymentwall validation must not depend on loading the shop first.');
if(!class_exists('VIPShop'))throw new RuntimeException('Loading the shop after Paymentwall must also succeed.');
echo "PASS: Paymentwall autoloads before the shop, matching the first AdminCP save request. No configuration or database writes.\n";
