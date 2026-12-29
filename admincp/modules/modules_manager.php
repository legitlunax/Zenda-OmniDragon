<?php
require_once dirname(__DIR__).'/inc/configuration.php';
require_once dirname(__DIR__).'/inc/module-workspace.php';
if(!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),'modules_manager',$_SERVER['REQUEST_METHOD']??'GET')){
    http_response_code(403);message('error','Access denied.');return;
}
// Directory access never grants access to a module's owner-only configuration.
if(!\WebEngine\Backend\Security\AdminPolicy::isOwner((array)config('admins',true),(string)($_SESSION['username']??''))){
    $requestedConfig=$_GET['config']??'';
    if(!is_string($requestedConfig)||($requestedConfig!==''&&!isset(adminmodules_available()[$requestedConfig]))){message('error','Access denied.');return;}
}
if(($_GET['config']??null)==='vipshop'){
    if(function_exists('admincp_allowed')&&!admincp_allowed('vipshop')){message('error','Access denied.');return;}
    require __DIR__.'/vipshop.php';
    return;
}
if(($_GET['config']??null)==='email'){
    require __DIR__.'/emaildelivery.php';
    return;
}
if(($_GET['config']??null)==='news'){
    require __DIR__.'/newssettings.php';
    return;
}
if(($_GET['config']??null)==='newrankings')$_GET['config']='rankings';
try{
    $available=adminmodules_available();
    // Legacy Account Services is a bounded view of the shared directory, not another renderer.
    if(($moduleSettingsGroup??'')==='account')$available=array_intersect_key($available,array_flip(admincfg_account_services()));
    $selected='';
    try{
        if(isset($_GET['config'])&&$_GET['config']!=='')$selected=admincfg_choice($_GET['config'],'installed module',array_keys($available));
    }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
    if($selected!=='')adminmodules_render($selected,$available);
    else adminmodules_directory($available);
}catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
