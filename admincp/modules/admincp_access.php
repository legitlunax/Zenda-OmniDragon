<?php
use WebEngine\Backend\Security\AdminPin;

require_once dirname(__DIR__).'/inc/configuration.php';
echo '<h1 class="page-header">Administrator access</h1><p>Moderator (1) handles content, support and searches. Administrator (50) also manages approved game and reward settings. Owner (100) manages all settings and access. Existing custom numeric levels are preserved; the highest configured level is treated as owner.</p>';
try {
    $current=backend()->config()->legacy();$admins=$current['admins']??[];
    if(!is_array($admins)||!$admins)throw new DomainException('The administrator list is empty.');
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        try{
            if(!csrf_validate())throw new DomainException('Invalid CSRF token. Refresh and try again.');
            $removePinUser=isset($_POST['remove_staff_pin'])?(string)$_POST['remove_staff_pin']:'';
            if($removePinUser!==''){
                if($removePinUser===(string)($_SESSION['username']??''))throw new DomainException('Use the Security PIN page to change or remove your own PIN.');
                backend()->config()->update('webengine',static function(array $stored)use($removePinUser):array{
                    return AdminPin::removeForUser($stored,$removePinUser,null,true);
                });
                $current=backend()->config()->legacy();
                backend()->logger()->audit('admin.pin.reset',(string)($_SESSION['username']??''),'admincp_access');
                message('success','Security PIN removed for '.admincfg_escape($removePinUser).'.');
            }else{
                if(!is_array($_POST['levels']??null))throw new DomainException('Submit the administrator access form.');
                backend()->config()->update('webengine',static function(array $stored):array{
                    $stored['admins']=admincfg_admin_accounts($_POST['levels'],$stored['admins']??[],(string)($_SESSION['username']??''),$_POST['new_admin']??'',$_POST['new_access']??'1');
                    return $stored;
                });
                $current=backend()->config()->legacy();$admins=$current['admins'];message('success','Administrator access saved.');
            }
        }catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}
    }
    echo '<section class="card admin-config-card"><div class="card-body"><form method="post" action="?module=admincp_access">'.csrf_field().'<div class="admin-config-grid">';
    foreach($admins as $username=>$level){
        $choices=['0'=>'Remove administrator','1'=>'Moderator — level 1','50'=>'Administrator — level 50','100'=>'Owner — level 100'];
        $name='levels['.$username.']';$description=$username===($_SESSION['username']??'')?'Your account must retain owner access.':'Choose Remove administrator to revoke access. Game account data is preserved.';
        echo admincfg_field($name,(string)$username.' — '.\WebEngine\Backend\Security\AdminPolicy::role($admins,(string)$username),$description,admincfg_select($name,$choices,$level));
    }
    echo admincfg_field('new_admin','Add game account','Use an existing MU Online account name. Leave blank to keep the list unchanged.',admincfg_input('new_admin','','text',['maxlength'=>10,'autocomplete'=>'off']));
    echo admincfg_field('new_access','New account role','Assign the least access this administrator needs.',admincfg_select('new_access',['1'=>'Moderator — level 1','50'=>'Administrator — level 50','100'=>'Owner — level 100'],'1',false));
    echo '</div><button class="btn btn-primary" type="submit" name="settings_submit" value="1">Save administrator access</button></form></div></section>';

    echo '<section class="card admin-config-card"><div class="card-body">';
    echo '<h2>Security PIN status</h2><p>Each administrator can set an optional custom PIN (letters, numbers, or symbols) required on AdminCP unlock. <a class="btn btn-sm btn-primary" href="'.admincp_e(admincp_base('admin_pin')).'">Manage my Security PIN</a></p>';
    echo '<table class="table"><thead><tr><th>Account</th><th>Role</th><th>Security PIN</th><th>Action</th></tr></thead><tbody>';
    foreach($admins as $username=>$level){
        $uname=(string)$username;
        $hasPin=AdminPin::isEnabled($current,$uname);
        echo '<tr><td>'.admincfg_escape($uname).'</td><td>'.admincfg_escape(\WebEngine\Backend\Security\AdminPolicy::role($admins,$uname)).'</td><td>'.($hasPin?'<span class="badge badge-success">Enabled</span>':'<span class="badge badge-secondary">Not set</span>').'</td><td>';
        if($uname===($_SESSION['username']??'')){
            echo '<a class="btn btn-sm btn-outline-primary" href="'.admincp_e(admincp_base('admin_pin')).'">Manage</a>';
        }elseif($hasPin){
            echo '<form method="post" action="?module=admincp_access" style="display:inline">'.csrf_field().'<button class="btn btn-sm btn-danger" type="submit" name="remove_staff_pin" value="'.admincfg_escape($uname).'">Remove PIN</button></form>';
        }else{
            echo '—';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div></section>';
}catch(Throwable $error){message('error',admincfg_escape($error->getMessage()));}