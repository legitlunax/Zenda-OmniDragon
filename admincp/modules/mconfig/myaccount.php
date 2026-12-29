<?php
require_once dirname(__DIR__,2).'/inc/module-config.php';
/**
 * WebEngine
 * http://muengine.net/
 * 
 * @version 1.0.9
 * @author Lautaro Angelico <http://lautaroangelico.com/>
 * @copyright (c) 2013-2017 Lautaro Angelico, All Rights Reserved
 * 
 * Licensed under the MIT license
 * http://opensource.org/licenses/MIT
 */
?>
<h2>My Account Settings</h2>
<?php
function saveChanges() {
	global $_POST;
	admincp_require_post();
	$xmlPath = __PATH_MODULE_CONFIGS__.'usercp.myaccount.xml';
	$xml = simplexml_load_file($xmlPath);
	if(!$xml)throw new Exception('Could not load module configuration.');
	$_POST=admincp_validate_module_post('myaccount',$_POST,(array)$xml);
	
	$xml->active = $_POST['setting_1'];
	$xml->show_vip = $_POST['setting_2'];
	$xml->show_vip_expiry = $_POST['setting_3'];
	$xml->show_credits = $_POST['setting_4'];
	$xml->show_last_connection = $_POST['setting_9'];
	$xml->show_online_status = $_POST['setting_10'];
	$xml->show_account_status = $_POST['setting_11'];
	
	$save = $xml->asXML($xmlPath);
	if($save) {
		message('success','Settings successfully saved.');
	} else {
		message('error','There has been an error while saving changes.');
	}
}

if(isset($_POST['submit_changes'])) {
	try{saveChanges();}catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
}

loadModuleConfigs('usercp.myaccount');
?>
<form action="<?php echo admincp_e(admincp_base('modules_manager&config=myaccount')); ?>" method="post">
<?php echo csrf_field(); ?>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>Status<br/><span>Enable/disable my account's module.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_1',mconfig('active'),'Enabled','Disabled'); ?>
			</td>
		</tr>
	</table>

	<h3>Account Dashboard Options</h3>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>VIP Membership<br/><span>Show/hide VIP membership info.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_2',mconfig('show_vip'),'Show','Hide'); ?>
			</td>
		</tr>
		<tr>
			<th>VIP Expiry<br/><span>Show/hide VIP expiry date.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_3',mconfig('show_vip_expiry'),'Show','Hide'); ?>
			</td>
		</tr>
		<tr>
			<th>Configured Credits<br/><span>Show only account currencies with display enabled in <a href="?module=creditsconfigs">Credits Configurations</a>.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_4',mconfig('show_credits'),'Show','Hide'); ?>
			</td>
		</tr>
	</table>

	<h3>More Account Options</h3>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>Last Connection<br/><span>Show/hide last connection date.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_9',mconfig('show_last_connection'),'Show','Hide'); ?>
			</td>
		</tr>
		<tr>
			<th>Online Status<br/><span>Show/hide online/offline status.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_10',mconfig('show_online_status'),'Show','Hide'); ?>
			</td>
		</tr>
		<tr>
			<th>Account Status<br/><span>Show/hide blocked/active status.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_11',mconfig('show_account_status'),'Show','Hide'); ?>
			</td>
	</tr>
	</table>

	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<td colspan="2"><input type="submit" name="submit_changes" value="Save Changes" class="btn btn-success"/></td>
		</tr>
	</table>
</form>
