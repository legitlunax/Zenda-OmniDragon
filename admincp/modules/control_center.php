<?php
/** Compatibility entry for callers using the legacy module loader. */
if(!defined('access') || access !== 'admincp') { http_response_code(404); exit; }
backend()->controlCenter()->dispatch('control_center', $_SERVER, $_POST, __BASE_URL__, __PATH_ADMINCP_HOME__, static function(string $module): void {
    throw new LogicException('The Control Center landing must not use a legacy page handler.');
}, $_GET);