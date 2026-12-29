<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments;
use WebEngine\Backend\Support\ErrorHandler;
use WebEngine\Backend\Support\RequestContext;

/** Browser checkout uses the CMS session; server callbacks bypass frontend boot. */
final class Runtime
{
    public static function boot(bool $browser): void
    {
        global $config, $webengine, $custom, $lang;
        $runtimeDiagnosticContext = RequestContext::scope('payments', $browser ? 'browser.bootstrap' : 'callback.bootstrap');
        try {
            if (!defined('access')) define('access', 'api');
            ErrorHandler::configure((backend()->settings()['diagnostics']['mode'] ?? 'production') === 'development');
            if ($browser) {
                require_once dirname(__DIR__, 3).'/webengine.php';
                return;
            }
            $root = backend()->root();
            foreach ([
                '__ROOT_DIR__' => $root.'/', '__PATH_CONFIGS__' => $root.'/includes/config/',
                '__PATH_LOGS__' => $root.'/includes/logs/', '__PATH_CLASSES__' => $root.'/includes/classes/',
                '__PATH_CACHE__' => $root.'/includes/cache/', '__PATH_MODULE_CONFIGS__' => $root.'/includes/config/modules/',
                'WEBENGINE_DATABASE_ERRORLOG' => $root.'/includes/logs/database_errors.log',
            ] as $name => $value) if (!defined($name)) define($name, $value);
            // Explicit legacy operational calls keep their existing private destination.
            ini_set('error_log', __PATH_LOGS__.'php_errors.log');
            require_once $root.'/includes/functions.php';
            require_once __PATH_CONFIGS__.'timezone.php';
            require_once __PATH_CONFIGS__.'webengine.tables.php';
            $config = backend()->config()->legacy();
            $custom = backend()->loadGameConfiguration();
        } finally {
            RequestContext::restore($runtimeDiagnosticContext);
        }
    }
}
