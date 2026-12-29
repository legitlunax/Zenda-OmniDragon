<?php
use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\RequestContext;
// access
define('access', 'admincp');
require_once dirname(__DIR__).'/includes/backend/autoload.php';
RequestContext::start('admin', 'request');
$GLOBALS['admincp_nonce']=base64_encode(random_bytes(24));
foreach(\WebEngine\Backend\Security\AdminRequest::headers($GLOBALS['admincp_nonce']) as $name=>$value)header($name.': '.$value);

try {
	$bootstrapDiagnosticContext = RequestContext::scope('admin', 'bootstrap');
	try {
	// Load WebENGINE
	if(!include_once(dirname(__DIR__) . '/includes/webengine.php')) throw new Exception('Could not load WebEngine.');
	ini_set('display_errors','0');

	// Check if user is logged in
	if(!isLoggedIn()) { redirect(); }

	// Check if user has access
	if(!canAccessAdminCP($_SESSION['username'])) { redirect(); }

	# -------------------------------------------------------------------
	# ENTERPRISE SECURITY (AdminCP hardening)
	# -------------------------------------------------------------------

	# 2. Session hijack protection: bind the admin session to the IP that
	#    opened it. If the IP changes, require re-authentication without
	#    destroying the player's account session.
	$currentIp = check_value($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
	if(!isset($_SESSION['admincp_bound_ip'])) {
		$_SESSION['admincp_bound_ip'] = $currentIp;
	} elseif(!\WebEngine\Backend\Security\AdminRequest::ipMatches($_SESSION['admincp_bound_ip'], $currentIp, $_SERVER)) {
		// IP changed across networks: clear admin elevation without logging the user out of the site
		\WebEngine\Backend\Security\AdminElevation::clear();
		$_SESSION['admincp_bound_ip'] = $currentIp;
	} else {
		$_SESSION['admincp_bound_ip'] = $currentIp;
	}

	# 3. Rotate the session id once after entering the AdminCP, so a
	#    previously leaked id becomes useless.
	if(empty($_SESSION['admincp_rotated'])) {
		if(function_exists('session_regenerate_id') && !headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
			@session_regenerate_id(false);
		}
		\WebEngine\Backend\Security\Session::renew(null,true);
		$_SESSION['admincp_rotated'] = true;
		$_SESSION['admincp_bound_ip'] = $currentIp;
	}

	// Load AdminCP Tools
	if(!@include_once(__PATH_ADMINCP_INC__ . 'functions.php')) throw new Exception('Could not load AdminCP functions.');
	require __PATH_ADMINCP_INC__.'security.php';
	
	// Check Configurations
	if(!@include_once(__PATH_ADMINCP_INC__ . 'check.php')) throw new Exception('Could not load AdminCP configuration check.');
	} finally {
		RequestContext::restore($bootstrapDiagnosticContext);
	}
	
} catch (Throwable $ex) {
	$reference = ErrorHandler::report($ex, 'admin', 'bootstrap');
	if(ob_get_level()) ob_clean();
	$isRequestError=$ex instanceof \WebEngine\Backend\Http\Exception;
	http_response_code($isRequestError?$ex->status:503);
	if($isRequestError)foreach($ex->headers as $name=>$value)header($name.': '.$value);
	$errorPage = file_get_contents(dirname(__DIR__) . '/includes/error.html');
	$errorBase = dirname(dirname($_SERVER['SCRIPT_NAME']??'/admincp/index.php'));
	$errorCssUrl = rtrim($errorBase,'/').'/admincp/css/components/error.css';
	$errorPage = str_replace('{TEMPLATE_ERROR_CSS}',htmlspecialchars($errorCssUrl,ENT_QUOTES,'UTF-8'),$errorPage);
	$errorMessage=$isRequestError?$ex->getMessage():'Administration is temporarily unavailable. Reference: '.$reference;
	echo str_replace("{ERROR_MESSAGE}",htmlspecialchars($errorMessage,ENT_QUOTES,'UTF-8'),$errorPage);
	die();
}

if (isset($_GET['gallery_api']) || isset($_GET['gallery_thumb'])) {
	while (ob_get_level()) {
		ob_end_clean();
	}
	if (!empty($admincpUnlocked)) {
		$GLOBALS['admin_module_workspace_rendering'] = true;
		require __DIR__ . '/modules/commerce_core.php';
		exit;
	}
	http_response_code(403);
	if (isset($_GET['gallery_api'])) {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['error' => 'Admin elevation required. Please unlock AdminCP.', 'items' => [], 'total' => 0], JSON_UNESCAPED_SLASHES);
	} else {
		header('Content-Type: text/plain; charset=utf-8');
		echo 'Admin elevation required.';
	}
	exit;
}

$admincpSidebar = array(
	array("News", array(
		"managenews" => "News",
	), "fas fa-file-alt"),
	array("Players", array(
		"players" => "Zenda Editor",
	), "fa fa-users"),
	array("Website", array(
		"website_settings" => "Website settings",
		"navbar" => "Navigation",
		"usercp" => "Account Panel",
	), "fas fa-cogs"),
	array("Modules", array(
				"modules_manager" => "OmniDragon Family",
		"accountservices" => "Account Services",
		"character" => "Character Services",
		"guilds" => "Guilds",
		"marketchar" => "Market",
		"events" => "Events",
		"voteshop" => "Community Rewards",
		"socialshares" => "Sharing",
		"discordlink" => "Discord",
		"vipshop" => "VIP Store",
	), "fas fa-cubes"),
	array("Platform", array(
		"backend" => "Omniversal SDK",
		"backend_commerce" => "Commerce",
		"admincp_access" => "Staff",
		"connection_settings" => "Database",
		"cachemanager" => "Cache",
		"cronmanager" => "Tasks",
		"phrases" => "Language",
		"creditsconfigs" => "Currencies",
		"vipconfigs" => "VIP",
		"emaildelivery" => "Email Delivery",
	), "fas fa-server"),
  array("Support Tickets", array(
		"supporttickets" => "Tickets",
	), "fas fa-headset"),
);
?>
<!DOCTYPE html>
<html dir="ltr" lang="en">

<head>
  <meta charset="utf-8" />
  <meta http-equiv="X-UA-Compatible" content="IE=edge" />
  <!-- Tell the browser to be responsive to screen width -->
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <meta name="description" content="OmniDragon Administration">
  <meta name="author" content="Lautaro Angelico">
  <meta name="robots" content="noindex,nofollow" />
  <title>OmniDragon Administration</title>
  <?php require __PATH_ADMINCP_INC__.'stylesheets.php'; ?>
</head>

<body class="admincp-compact od-admin">
  <div id="main-wrapper" data-layout="horizontal">
    <?php require __PATH_ADMINCP_INC__.'navigation.php'; ?>
    <div class="page-wrapper">
      <!-- ============================================================== -->
      <!-- Container fluid  -->
      <!-- ============================================================== -->
      <div class="container-fluid" id="main-content" tabindex="-1">
        <div class="row">
          <div class="col-12">
            <?php
              if($admincpUnlocked) {
                require_once __PATH_ADMINCP_INC__.'data-access-disclosure.php';
                $adminDataAccessJson = @file_get_contents(__DIR__.'/data/data-access-inventory.json');
                $adminDataAccessInventory = is_string($adminDataAccessJson) ? json_decode($adminDataAccessJson, true) : [];
                echo admincp_data_access_render($admincpModule, $_GET, is_array($adminDataAccessInventory) ? $adminDataAccessInventory : [], static function(string $module): bool { return admincp_allowed($module); });
                if(!in_array($admincpModule,['architecture_audit','home','addnews','managenews','editnews','addnewstranslation','editnewstranslation','newssettings','navbar','usercp','creditsconfigs','vipconfigs','vipshop','website_settings','publiccontent','commerce_core','commerceconfig','webshop','playermarket','workshop','battlepass','character','accountservices','emaildelivery','modules_manager','guilds','marketchar','events','voteshop','socialshares','discordlink','supporttickets'],true)&&!($admincpModule==='modules_manager'&&in_array($_GET['config']??null,['vipshop','news','login','register','myemail','mypassword','contact','email','myaccount','forgotpassword'],true))) echo '<div class="admin-config-toolbar"><input id="admin-config-filter" type="search" class="form-control" placeholder="Find a setting…" aria-label="Find a setting" autocomplete="off"><button type="button" class="admin-help-toggle" id="admin-help-toggle" aria-pressed="false">Show help</button></div>';
                try {
                    backend()->controlCenter()->dispatch($admincpModule, $_SERVER, $_POST, __BASE_URL__, __PATH_ADMINCP_HOME__, static function(string $module) use ($handler): void {
                        $handler->loadAdminCPModule($module);
                    }, $_GET);
                } catch(Throwable $error) {
                    $reference = ErrorHandler::report($error, 'control_center', 'page.'.$admincpModule);
                    $status = $error instanceof \WebEngine\Backend\Http\Exception ? $error->status : 500;
                    http_response_code($status);
                    message('error', 'The administration page could not be loaded. Refresh the page or unlock your session again. Reference: '.htmlspecialchars($reference, ENT_QUOTES, 'UTF-8'));
                }
              } else require __PATH_ADMINCP_INC__.'unlock.php';
            ?>
          </div>
        </div>
      </div>
      <!-- ============================================================== -->
      <!-- End Container fluid  -->
      <!-- ============================================================== -->
      <!-- ============================================================== -->
      <!-- footer -->
      <!-- ============================================================== -->
      <footer class="footer text-center">
      </footer>
      <!-- ============================================================== -->
      <!-- End footer -->
      <!-- ============================================================== -->
    </div>
    <!-- ============================================================== -->
    <!-- End Page wrapper  -->
    <!-- ============================================================== -->
  </div>
  <!-- ============================================================== -->
  <!-- End Wrapper -->
  <!-- ============================================================== -->
  <!-- ============================================================== -->
  <?php require __PATH_ADMINCP_INC__.'scripts.php'; ?>
</body>

</html>
