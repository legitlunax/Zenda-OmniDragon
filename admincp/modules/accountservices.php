<?php
/** Compatibility entry: preserve POSTs and account-only selection, never redirect. */
if(!defined('access')||access!=='admincp'
    ||!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),'accountservices',$_SERVER['REQUEST_METHOD']??'GET')){
    http_response_code(403);message('error','Access denied.');return;
}
$moduleSettingsGroup='account';
require __DIR__.'/modules_manager.php';
