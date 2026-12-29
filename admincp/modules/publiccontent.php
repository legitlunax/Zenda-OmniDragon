<?php
if(!defined('access')||access!=='admincp')return;
require_once dirname(__DIR__).'/inc/configuration.php';
if(!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins',true),(string)($_SESSION['username']??''))){message('error','Access denied.');return;}
if(empty($GLOBALS['admin_module_workspace_rendering'])){
    require_once dirname(__DIR__).'/inc/module-workspace.php';
    adminmodules_render('publiccontent');
    return;
}
require dirname(__DIR__).'/inc/public-site-settings.php';
