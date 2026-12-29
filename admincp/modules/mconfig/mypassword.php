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
<h2>Change Password Settings</h2>
<?php
function saveChanges() {
	global $_POST;
	admincp_require_post();
	$xmlPath = __PATH_MODULE_CONFIGS__.'usercp.mypassword.xml';
	$xml = simplexml_load_file($xmlPath);
	if(!$xml)throw new Exception('Could not load module configuration.');
	$_POST=admincp_validate_module_post('mypassword',$_POST,(array)$xml);
	
	$xml->active = $_POST['setting_1'];
	$xml->change_password_email_verification = $_POST['setting_2'];
	$xml->change_password_request_timeout = $_POST['setting_3'];
	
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

loadModuleConfigs('usercp.mypassword');
?>
<form action="<?php echo admincp_e(admincp_base('modules_manager&config=mypassword')); ?>" method="post">
<?php echo csrf_field(); ?>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>Status<br/><span>Enable/disable the change password module.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_1',mconfig('active'),'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Email Verification<br/><span>If enabled, the account's password will not be changed until the user clicks the verification link sent via email.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_2',mconfig('change_password_email_verification'),'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Change Password Time Limit<br/><span>If email verification is enabled, set the time that the verification link will stay valid.</span></th>
			<td>
				<input class="input-small" type="number" min="0" max="2100000000" step="1" name="setting_3" value="<?php echo admincp_e(mconfig('change_password_request_timeout')); ?>"/> hour(s)
			</td>
		</tr>
		<tr>
			<td colspan="2"><input type="submit" name="submit_changes" value="Save Changes" class="btn btn-success"/></td>
		</tr>
	</table>
</form>
