<?php
require_once dirname(__DIR__).'/inc/actions.php';
/**
 * WebEngine CMS
 * https://webenginecms.org/
 * 
 * @version 1.2.1
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2020 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */
?>
<h1 class="page-header">Plugin Manager</h1>
<?php
if(!config('plugins_system_enable',true)) {
	message('warning', '<strong>WARNING</strong><br />The plugin system is not currently enabled. To enable it please change your <a href="'.admincp_base('website_settings').'">website settings</a>.');
}

if(!defined('PLUGIN_ALLOW_UNINSTALL'))define('PLUGIN_ALLOW_UNINSTALL',true);
$Plugins = new Plugins();

if(isset($_POST['action'])) {
	try{
		admincp_require_post(($_POST['action']??'')==='uninstall');
		$id=filter_var($_POST['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
		if($id===false)throw new Exception('Invalid plugin.');
		switch($_POST['action']){
			case 'enable':$Plugins->updatePluginStatus($id,1);break;
			case 'disable':$Plugins->updatePluginStatus($id,0);break;
			case 'uninstall':
				if(!PLUGIN_ALLOW_UNINSTALL)throw new Exception('Plugin uninstall is disabled.');
				if(!$Plugins->uninstallPlugin($id))throw new Exception('Could not uninstall plugin.');
				if(!$Plugins->rebuildPluginsCache())throw new Exception('Could not update the plugins cache.');
				message('success','Plugin successfully uninstalled.');break;
			default:throw new Exception('Invalid plugin action.');
		}
	}catch(Exception $error){message('error',$error->getMessage());}
}

$plugins = $Plugins->retrieveInstalledPlugins();
if(is_array($plugins)) {
	echo '<table class="table">';
		echo '<thead>';
			echo '<tr>';
			echo '<th>Name</th>';
			echo '<th>Author</th>';
			echo '<th>Version</th>';
			echo '<th>Compatibility</th>';
			echo '<th>Install Date</th>';
			echo '<th>Status</th>';
			echo '<th>Actions</th>';
			echo '</tr>';
		echo '</thead>';
		echo '<tbody>';
		foreach($plugins as $thisPlugin) {
		
			if($thisPlugin['status'] == 1) {
				$status = '<span class="label label-success">enabled</span>';
				$ed = admincp_action_form('plugins',['action'=>'disable','id'=>(int)$thisPlugin['id']],'Disable','btn btn-default btn-xs');
			} else {
				$status = '<span class="label label-default">disabled</span>';
				$ed = admincp_action_form('plugins',['action'=>'enable','id'=>(int)$thisPlugin['id']],'Enable','btn btn-success btn-xs');
			}
			
			$uninstall = '';
			if(PLUGIN_ALLOW_UNINSTALL) {
				$uninstall = admincp_action_form('plugins',['action'=>'uninstall','id'=>(int)$thisPlugin['id']],'Uninstall','btn btn-danger btn-xs','Uninstall this plugin');
			}
			
			echo '<tr>';
			echo '<td>'.admincp_e($thisPlugin['name']).'</td>';
			echo '<td>'.admincp_e($thisPlugin['author']).'</td>';
			echo '<td>'.admincp_e($thisPlugin['version']).'</td>';
			echo '<td>'.admincp_e(implode(", ",explode("|",$thisPlugin['compatibility']))).'</td>';
			echo '<td>'.date("m/d/Y",$thisPlugin['install_date']).'</td>';
			echo '<td>'.$status.'</td>';
			echo '<td>'.$ed.'  '.$uninstall.'</td>';
			echo '</tr>';
		}
		echo '</tbody>';
	echo '</table>';
} else {
	message('warning','You have not installed any plugin yet.');
}
?>
