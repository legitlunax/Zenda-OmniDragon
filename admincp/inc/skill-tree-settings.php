<?php
/** Shared settings for the existing master skill tree module. */
if(!defined('access') || access !== 'admincp') exit;
require_once __DIR__.'/module-config.php';

function admin_skill_tree_values(array $post): array
{
    $settings=backend()->config()->xml('usercp.clearskilltree');
    if(!is_array($settings))throw new RuntimeException('Clear Master Skill Tree configuration is unavailable.');
    $values=admincp_validate_module_post('clearskilltree',$post,$settings);
    if((int)$values['setting_5']>400)throw new DomainException('Required level cannot exceed 400.');
    if((int)$values['setting_4']>0 && (int)$values['setting_3']===0)throw new DomainException('Select the currency used for the credit cost.');
    return $values;
}
function admin_skill_tree_save(array $values, ?callable $savePanel=null): void
{
    $module='usercp.clearskilltree';
                $path=(defined('__PATH_MODULE_CONFIGS__')?__PATH_MODULE_CONFIGS__:__PATH_CONFIGS__.'modules/').$module.'.xml';
                $lock=fopen($path.'.lock','c');
                if(!$lock || !flock($lock,LOCK_EX))throw new RuntimeException('Could not lock skill tree configuration.');
                $temporary=null;
                try {
                    $xml=simplexml_load_file($path,'SimpleXMLElement',LIBXML_NONET);
                    if(!$xml)throw new RuntimeException('Could not load skill tree configuration.');
                    foreach(admincp_module_schema('clearskilltree') as $name=>$rule)$xml->{$rule['key']}=$values[$name];
                    $content=$xml->asXML();
                    $temporary=tempnam(dirname($path),'.skill-tree-');
                    if($content===false || $temporary===false || file_put_contents($temporary,$content,LOCK_EX)!==strlen($content))throw new RuntimeException('Could not write skill tree configuration.');
                    if(is_file($path))@chmod($temporary,fileperms($path)&0777);
                    if($savePanel!==null)$savePanel();
                    if(!rename($temporary,$path))throw new RuntimeException('Could not save skill tree configuration.');
                    $temporary=null;
                } finally {
                    if(is_string($temporary)&&is_file($temporary))unlink($temporary);
                    flock($lock,LOCK_UN);fclose($lock);
                }
                backend()->config()->forget($module);
}

function admin_skill_tree_settings(string $action, bool $standalone=false, bool $integrated=false): void
{
    $module='usercp.clearskilltree';
    try {
        $settings=backend()->config()->xml($module);
        if(!is_array($settings))throw new RuntimeException('Clear Master Skill Tree configuration is unavailable.');
        $submitted=!$integrated && (isset($_POST['save_skill_tree']) || ($standalone && isset($_POST['submit_changes'])));
        if($submitted) {
            try {
                admincp_require_post();
                if(!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),'character','POST'))throw new DomainException('Your role cannot change character settings.');
                $values=admin_skill_tree_values($_POST);
                admin_skill_tree_save($values);
                $settings=backend()->config()->xml($module);
                message('success','Clear Master Skill Tree settings saved.');
            } catch(Throwable $error) {
                message('error',admincfg_escape($error->getMessage()));
                foreach(admincp_module_schema('clearskilltree') as $name=>$rule)if(is_string($_POST[$name]??null))$settings[$rule['key']]=$_POST[$name];
            }
        }
        echo '<details class="admin-config-card admin-config-service character-services-panel" id="clear-master-skill-tree"'.($submitted||$standalone||($integrated&&isset($_POST['save_character']))?' open':'').'><summary><i class="fa fa-sitemap" aria-hidden="true"></i><div><strong>Clear Master Skill Tree</strong><p>Set the cost and requirements for resetting master skills.</p></div><span class="character-service-status'.(!empty($settings['active'])?' is-enabled':'').'">'.(!empty($settings['active'])?'Enabled':'Disabled').'</span></summary>'.($integrated?'':'<form method="post" action="'.admincfg_escape($action).'">'.csrf_field()).'<div class="admin-config-grid character-services-fields">';
        echo admincfg_field('setting_1','Service status','',admincfg_select('setting_1',['1'=>'Enabled','0'=>'Disabled'],(string)$settings['active'],false));
        echo admincfg_field('setting_2','Zen cost','Use 0 for no Zen charge.',admincfg_input('setting_2',$settings['zen_cost'],'number',['min'=>0,'max'=>2100000000,'step'=>1,'required'=>true]));
        echo admincfg_field('setting_3','Currency for cost','',admincp_credit_select('setting_3',$settings['credit_config']));
        echo admincfg_field('setting_4','Credit cost','Use 0 for no currency charge.',admincfg_input('setting_4',$settings['credit_cost'],'number',['min'=>0,'max'=>2100000000,'step'=>1,'required'=>true]));
        echo admincfg_field('setting_5','Required level','Maximum character level requirement: 400.',admincfg_input('setting_5',$settings['required_level'],'number',['min'=>0,'max'=>400,'step'=>1,'required'=>true]));
        echo admincfg_field('setting_6','Required master level','',admincfg_input('setting_6',$settings['required_master_level'],'number',['min'=>0,'max'=>2100000000,'step'=>1,'required'=>true]));
        echo '</div>'.($integrated?'':'<div class="admin-config-actions"><button type="submit" class="btn btn-primary" name="save_skill_tree" value="1">Save skill tree settings</button></div></form>').'</details>';
    } catch(Throwable $error) {
        message('error',admincfg_escape($error->getMessage()));
    }
}
