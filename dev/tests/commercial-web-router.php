<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$root=realpath((string)getenv('ZENDAMU_COMMERCIAL_FIXTURE_WEBROOT'));
$parent=realpath(dirname(__DIR__,3).'/workspaces');
if(!$root||!$parent||strpos(str_replace('\\','/',$root),str_replace('\\','/',$parent).'/test-')!==0){http_response_code(403);exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
$aliases=['/tebex/webhook/'=>'/api/payments/tebex-webhook.php','/tebex/vipshop/webhook/'=>'/api/payments/tebex-webhook.php','/tebex/vipshop/webhook/index.php'=>'/api/payments/tebex-webhook.php'];
$path=$aliases[$path]??$path;
$allowed=['/probe-http.php','/index.php','/admincp/index.php','/api/guildmark.php','/api/online.php','/api/version.php','/api/v1/index.php','/api/payments/paypal.php','/api/payments/xsolla-webhook.php','/api/payments/tebex-webhook.php','/install/index.php','/install/install.php'];
if(!in_array($path,$allowed,true)){http_response_code(404);exit;}
$_SERVER['SCRIPT_FILENAME']=$root.$path;$_SERVER['SCRIPT_NAME']=$path;
require $root.$path;
