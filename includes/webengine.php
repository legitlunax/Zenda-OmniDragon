<?php
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.5
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2023 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */

if(!defined('access')) throw new RuntimeException('Access forbidden.');
require_once __DIR__ . '/backend/bootstrap.php';
$_SERVER = backend()->normalizeProxy($_SERVER);

//session_name('WebEngine125'); # session name (change to your server name and uncomment)
//session_set_cookie_params(0, '/', 'muonline.com'); # same session with and without www protocol (edit with your domain and uncomment)
if(access != 'cron') {
	@ob_start();

	\WebEngine\Backend\Security\Session::start($_SERVER,backend()->root(),backend()->config()->xml('login')??[]);
}

# Version
define('__WEBENGINE_VERSION__', '1.2.5');

# Set Encoding
@ini_set('default_charset', 'utf-8');

# Forwarding headers are normalized before session creation using trusted proxies.

# Global Paths
define('HTTP_HOST', isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'CLI');
define('SERVER_PROTOCOL', (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) == 'on' ) ? 'https://' : 'http://');
define('__ROOT_DIR__', str_replace('\\','/',dirname(dirname(__FILE__))).'/'); // /home/user/public_html/
$webengineUrl = \WebEngine\Backend\Http\Url::fromServer($_SERVER + ['HTTP_HOST'=>HTTP_HOST], __ROOT_DIR__);
define('__RELATIVE_ROOT__', parse_url($webengineUrl->base(), PHP_URL_PATH));
define('__BASE_URL__', $webengineUrl->base());
unset($webengineUrl);

# Private Paths
define('__PATH_INCLUDES__', __ROOT_DIR__.'includes/');
define('__PATH_TEMPLATES__', __ROOT_DIR__.'templates/');
define('__PATH_LANGUAGES__', __PATH_INCLUDES__ . 'languages/');
define('__PATH_CLASSES__', __PATH_INCLUDES__.'classes/');
define('__PATH_FUNCTIONS__', __PATH_INCLUDES__.'functions/');
define('__PATH_MODULES__', __ROOT_DIR__.'modules/');
define('__PATH_MODULES_USERCP__', __PATH_MODULES__.'usercp/');
define('__PATH_EMAILS__', __PATH_INCLUDES__.'emails/');
define('__PATH_CACHE__', __PATH_INCLUDES__.'cache/');
define('__PATH_ADMINCP__', __ROOT_DIR__.'admincp/');
define('__PATH_ADMINCP_INC__', __ROOT_DIR__.'admincp/inc/');
define('__PATH_ADMINCP_MODULES__', __ROOT_DIR__.'admincp/modules/');
define('__PATH_NEWS_CACHE__', __PATH_CACHE__.'news/');
define('__PATH_NEWS_TRANSLATIONS_CACHE__', __PATH_NEWS_CACHE__.'translations/');
define('__PATH_PLUGINS__', __PATH_INCLUDES__.'plugins/');
define('__PATH_CONFIGS__', __PATH_INCLUDES__.'config/');
define('__PATH_MODULE_CONFIGS__', __PATH_CONFIGS__.'modules/');
define('__PATH_CRON__', __PATH_INCLUDES__.'cron/');
define('__PATH_LOGS__', __PATH_INCLUDES__.'logs/');
define('__PATH_GUILD_PROFILES_CACHE__', __PATH_CACHE__.'profiles/guilds/');
define('__PATH_PLAYER_PROFILES_CACHE__', __PATH_CACHE__.'profiles/players/');
# Public Paths
define('__PATH_ADMINCP_HOME__', __BASE_URL__.'admincp/');
define('__PATH_API__', __BASE_URL__.'api/');

# Other Paths
define('WEBENGINE_DATABASE_ERRORLOG', __PATH_LOGS__.'database_errors.log');
define('WEBENGINE_WRITABLE_PATHS', __PATH_CONFIGS__.'writable.paths.json');
define('WEBENGINE_PHP_ERRORLOG', __PATH_LOGS__.'php_errors.log');

# PHP failures are observed centrally; raw PHP messages can contain private data.
// Preserve the destination of explicit legacy error_log() calls without native raw error logging.
ini_set('error_log', WEBENGINE_PHP_ERRORLOG);
\WebEngine\Backend\Support\ErrorHandler::configure(backend()->settings()['diagnostics']['mode'] === 'development');

# WebEngine CMS Tables
if(!@include_once(__PATH_CONFIGS__ . 'webengine.tables.php')) throw new Exception('Could not load WebEngine CMS table definitions.');

# Timezone
if(!@include_once(__PATH_CONFIGS__ . 'timezone.php')) throw new Exception('Could not load timezone.');

# Legacy classes are loaded lazily by the backend autoloader.
if(!@include_once(__PATH_CLASSES__ . 'phpmailer/autoload.php')) throw new Exception('Could not load class (phpmailer).');

# Load Functions
if(!@include_once(__PATH_INCLUDES__ . 'functions.php')) throw new Exception('Could not load functions.');

# WebEngine Configurations
$config = webengineConfigs();

# Installation Status
if($config['webengine_cms_installed'] == false) {
	header('Location: '.__BASE_URL__.'install/');
	die();
}

if(array_key_exists('blacklisted', $config)) {
	throw new Exception('Could not load WebEngine CMS.');
}

# Compatibility
if (!backend()->autoDraft()->enabled()) {
    if(!@include_once(__PATH_CONFIGS__ . 'compatibility.php')) throw new Exception('Could not load file compatibility.');
    $webengine['file_compatibility'] = backend()->profiles($webengine['file_compatibility']);
    if(!array_key_exists(strtolower($config['server_files']), $webengine['file_compatibility'])) throw new Exception('The server files configuration is not valid.');
}

# Configurations Check
$checkConfigs = true;
if($checkConfigs) {
	
	# template check
	if(!is_string($config['website_template']) || !preg_match('/^[a-zA-Z0-9_-]+$/D', $config['website_template'])) throw new RuntimeException('Invalid template identifier.');
	if(!file_exists(__PATH_TEMPLATES__ . $config['website_template'])) throw new Exception('The chosen template doesn\'t exist.');
	
	# required configs
	if(!check_value($config['SQL_DB_HOST'])) throw new Exception('The database host configuration is required to connect to your database.');
	if(!check_value($config['SQL_DB_NAME'])) throw new Exception('The database name configuration is required to connect to your database.');
	if(!check_value($config['SQL_DB_USER'])) throw new Exception('The database user configuration is required to connect to your database.');
	if(!check_value($config['SQL_DB_PASS'])) throw new Exception('The database password configuration is required to connect to your database.');
	if(!check_value($config['SQL_DB_PORT'])) throw new Exception('The database port configuration is required to connect to your database.');
	if($config['SQL_USE_2_DB']) if(!check_value($config['SQL_DB_2_NAME'])) throw new Exception('The additional database name configuration is required to connect to your database.');
	if(!empty($config['SQL_USE_3_DB']) || !empty($config['SQL_USE_WEB_DB'])) if(!check_value($config['SQL_DB_3_NAME'] ?? $config['SQL_DB_WEB_NAME'] ?? null)) throw new Exception('The ZendaWeb database name configuration is required to connect to your database.');
	if(!check_value($config['SQL_PDO_DRIVER'])) throw new Exception('The PDO driver configuration is required to connect to your database.');
}

# Load Table Definitions
$custom = backend()->loadGameConfiguration();

# CMS Status
if(!$config['system_active'] && access != 'cron') {
	if(!array_key_exists($_SESSION['username'], $config['admins'])) {
		header('Location: ' . $config['maintenance_page']);
		die();
	}
	
	# show website status to the admin
	echo '<div class="mu-shared-style-001" >';
		echo 'OFFLINE MODE';
	echo '</div>';
}

# Diagnostic verbosity is configured separately from browser responses.
\WebEngine\Backend\Support\ErrorHandler::configure(backend()->settings()['diagnostics']['mode'] === 'development');

# IP Blocking System
if($config['ip_block_system_enable']) {
	if(checkBlockedIp()) throw new Exception('Your IP address has been blocked.');
}

# Load Plugins
if($config['plugins_system_enable']) {
	$pluginsCache = loadCache('plugins.cache');
	if(is_array($pluginsCache)) {
		foreach($pluginsCache as $pluginData) {
			if(!is_array($pluginData['files'])) continue;
			foreach($pluginData['files'] as $pluginFile) {
				$pluginPath=\WebEngine\Backend\Security\PluginManifest::file(__PATH_PLUGINS__,(string)$pluginData['folder'],$pluginFile);
				if($pluginPath===null||!include_once($pluginPath)) throw new RuntimeException('A deployed plugin file could not be loaded.');
			}
		}
	}
}

# Template Paths
define('__PATH_TEMPLATE_ROOT__', __PATH_TEMPLATES__ . $config['website_template'] . '/');
define('__PATH_TEMPLATE__', __BASE_URL__ . 'templates/' . $config['website_template'] . '/');
define('__PATH_TEMPLATE_IMG__', __PATH_TEMPLATE__ . 'img/');
// Shared profile/ranking assets belong to the selected template.
define('__PATH_IMG__', __PATH_TEMPLATE_IMG__);
define('__PATH_COUNTRY_FLAGS__', __PATH_IMG__.'flags/');
define('__PATH_ONLINE_STATUS__', __PATH_IMG__.'online.png');
define('__PATH_OFFLINE_STATUS__', __PATH_IMG__.'offline.png');
define('__PATH_TEMPLATE_CSS__', __PATH_TEMPLATE__ . 'css/');
define('__PATH_TEMPLATE_JS__', __PATH_TEMPLATE__ . 'js/');
define('__PATH_TEMPLATE_FONTS__', __PATH_TEMPLATE__ . 'fonts/');

# Handler Instance
// Refresh maintenance tasks after normal page processing; cache readers refresh their own producers.
if(PHP_SAPI!=='cli'&&in_array(access,['index','admincp'],true)) {
	register_shutdown_function(static function():void {
		$fatal=error_get_last();
		if(http_response_code()>=400||($fatal&&in_array($fatal['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR],true)))return;
		if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
		if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
		else { while(ob_get_level()>0){if(!@ob_end_flush())break;}flush(); }
		try { backend()->services()->get('tasks')->runDue(); } catch(\Throwable $ignored) { }
	});
}
$handler = new Handler();
$handler->loadPage();
