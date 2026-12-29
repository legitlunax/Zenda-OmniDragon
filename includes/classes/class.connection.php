<?php
/** WebEngine CMS (MIT). Compatibility entry point to the backend provider. */
class Connection {
    public static function Database($database = '') {
        if ($database === '') return null;
        if (!function_exists('backend')) require_once dirname(__DIR__) . '/backend/bootstrap.php';
        return backend()->connections()->get($database);
    }
    public static function reset() { if (function_exists('backend')) backend()->connections()->reset(); }
}
