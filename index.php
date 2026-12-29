<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.0
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2019 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\RequestContext;

# Define CMS access
define('access', 'index');

// Shared HTML responses contain session state and must never enter public caches.
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

try {
	require_once __DIR__ . '/includes/backend/autoload.php';
	RequestContext::start('website', 'request');
	$bootstrapDiagnosticContext = RequestContext::scope('website', 'bootstrap');
	try {
		# Load WebEngine
		if(!include_once(__DIR__ . '/includes/webengine.php')) throw new Exception('Could not load WebEngine CMS.');
	} finally {
		RequestContext::restore($bootstrapDiagnosticContext);
	}
	
} catch (Throwable $ex) {
	if(ob_get_level()) ob_clean();
	$reference = class_exists(ErrorHandler::class) ? ErrorHandler::report($ex, 'website', 'bootstrap') : bin2hex(random_bytes(8));
	http_response_code(503);
	$errorPage = file_get_contents(__DIR__ . '/includes/error.html');
	$errorTheme = $config['website_template'] ?? 'default';
	if(!is_string($errorTheme)||!preg_match('/^[a-zA-Z0-9_-]+$/D',$errorTheme)) $errorTheme='default';
	if(!file_exists(__DIR__ . '/templates/'.$errorTheme.'/css/components/error.css')) $errorTheme='default';
	$errorBase = dirname($_SERVER['SCRIPT_NAME']??'/index.php');
	$errorCssUrl = rtrim($errorBase,'/').'/templates/'.$errorTheme.'/css/components/error.css';
	$errorPage = str_replace('{TEMPLATE_ERROR_CSS}',htmlspecialchars($errorCssUrl,ENT_QUOTES,'UTF-8'),$errorPage);
	echo str_replace("{ERROR_MESSAGE}", 'The website is temporarily unavailable. Reference: '.$reference, $errorPage);
	
}
