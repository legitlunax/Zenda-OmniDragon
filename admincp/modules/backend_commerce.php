<?php
/** Backend API commerce workspace; reuse the guarded transactional implementation. */
if(!defined('access') || access !== 'admincp') { http_response_code(404); exit; }
// commerce_core.php checks owner and POST/CSRF before resolving any service.
$backendCommercePrevious=$GLOBALS['admin_module_workspace_rendering']??false;
$GLOBALS['admin_module_workspace_rendering']=true;
try {
    require __DIR__.'/commerce_core.php';
} finally {
    $GLOBALS['admin_module_workspace_rendering']=$backendCommercePrevious;
}