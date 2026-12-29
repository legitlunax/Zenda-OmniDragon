<?php
declare(strict_types=1);
// Must run before Kernel/configuration creation, even with missing database credentials.
require_once dirname(__DIR__).'/setup-maintenance.php';
\SetupMaintenance::enforce(dirname(__DIR__, 2));
require_once __DIR__ . '/autoload.php';
if (PHP_SAPI !== 'cli') {
    \WebEngine\Backend\Support\ErrorHandler::install(dirname(__DIR__, 2));
}
if (!function_exists('backend')) {
    function backend(): \WebEngine\Backend\Kernel
    {
        return \WebEngine\Backend\Kernel::instance(dirname(__DIR__, 2));
    }
}
if (!function_exists('omniversalSdk')) {
    /**
     * The typed Omniversal SDK entry point.
     *
     * The SDK is reached through the kernel, so this helper never resolves a
     * second authority: it hands back the one SDK the kernel published.
     */
    function omniversalSdk(): \WebEngine\Backend\Omniversal\OmniversalSdkInterface
    {
        return backend()->omniversalSdk();
    }
}
$kernel = backend();
if (PHP_SAPI !== 'cli') {
    \WebEngine\Backend\Support\ErrorHandler::configure($kernel->settings()['diagnostics']['mode'] === 'development');
}
return $kernel;
