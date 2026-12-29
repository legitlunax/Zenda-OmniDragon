<?php
declare(strict_types=1);
if(!defined('access') || access !== 'api') { http_response_code(404); exit; }
$backendRoot = dirname(__DIR__);
require_once $backendRoot . '/includes/backend/bootstrap.php';
$_SERVER = backend()->normalizeProxy($_SERVER);
if(!defined('__PATH_CONFIGS__')) define('__PATH_CONFIGS__', $backendRoot . '/includes/config/');
// The API answers outside the web shell, so it publishes the installation's own
// public base URL here. The same resolver owns it for the shell, so an
// installation inside a subfolder keeps its own base path in API responses
// instead of assuming the host root.
if(!defined('__BASE_URL__')){
    try{
        $apiUrl = \WebEngine\Backend\Http\Url::fromServer($_SERVER, $backendRoot . '/');
        define('__BASE_URL__', $apiUrl->base());
        define('__RELATIVE_ROOT__', (string)parse_url($apiUrl->base(), PHP_URL_PATH));
        unset($apiUrl);
    }catch(\Throwable $error){
        // A request without a usable host keeps the previous behaviour: callers
        // that require a declared base continue to refuse to publish one.
    }
}
if(!defined('WEBENGINE_DATABASE_ERRORLOG')) define('WEBENGINE_DATABASE_ERRORLOG', $backendRoot . '/includes/logs/database_errors.log');
$backendConfig = backend()->config()->legacy();
$custom = backend()->loadGameConfiguration();
\WebEngine\Backend\Security\Session::start($_SERVER,backend()->root(),backend()->config()->xml('login')??[]);
return backend();
