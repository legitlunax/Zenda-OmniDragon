<?php
/** One menu administration workspace; configuration destinations stay distinct. */
require_once __DIR__.'/configuration.php';

function admincfg_menu_workspace(?string $forcedMenu=null): void
{
    $menu=$forcedMenu ?? ($_GET['menu']??'navbar');
    $menus=['navbar'=>'Public navigation','usercp'=>'Account Panel'];
    if(!is_string($menu)||!isset($menus[$menu])) {
        http_response_code(400);message('error','Choose a valid menu.');return;
    }
    $admins=(array)config('admins',true);$actor=(string)($_SESSION['username']??'');
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    // The canonical landing grants no access to another configuration authority.
    if(!\WebEngine\Backend\Security\AdminPolicy::allows($admins,$actor,'navbar',$method)
        ||!\WebEngine\Backend\Security\AdminPolicy::allows($admins,$actor,$menu,$method)) {
        http_response_code(403);message('error','Access denied.');return;
    }
    echo '<nav class="admin-backend-tabs" aria-label="Menu configuration">';
    foreach($menus as $key=>$label) {
        if(!\WebEngine\Backend\Security\AdminPolicy::allows($admins,$actor,$key,'GET'))continue;
        echo '<a href="'.admincfg_escape(admincp_base('navbar&menu='.$key)).'"'.($menu===$key?' aria-current="page"':'').'>'.admincfg_escape($label).'</a>';
    }
    echo '</nav>';
    admincfg_menu_page($menu,$menus[$menu]);
}