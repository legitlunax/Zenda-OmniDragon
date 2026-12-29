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

echo '<h2>Forgot Password Settings</h2>';

function saveChanges() {
	global $_POST;
	admincp_require_post();
	$xmlPath = __PATH_MODULE_CONFIGS__.'forgotpassword.xml';
	$xml = simplexml_load_file($xmlPath);
	if(!$xml)throw new Exception('Could not load module configuration.');
	$_POST=admincp_validate_module_post('forgotpassword',$_POST,(array)$xml);
	
	$xml->active = $_POST['setting_1'];
	$xml->recovery_request_timeout = $_POST['setting_2'];
	$xml->legacy_recovery_code = $_POST['setting_3'];
	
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

loadModuleConfigs('forgotpassword');
?>
<form action="<?php echo admincp_e(admincp_base('modules_manager&config=forgotpassword')); ?>" method="post">
<?php echo csrf_field(); ?>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>Status<br/><span>Enable/disable the forgot password module.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_1',mconfig('active'),'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Recovery Link Time Limit<br/><span>How long a recovery link stays valid before it expires.</span></th>
			<td>
				<input class="input-small" type="number" min="0" max="2100000000" step="1" name="setting_2" value="<?php echo admincp_e(mconfig('recovery_request_timeout')); ?>"/> hour(s)
			</td>
		</tr>
		<tr>
			<th>Legacy Recovery Code<br/><span>Accepts the old recovery code, which is derived from the account and the current day and can therefore be reproduced by anyone who knows them. Only enable it while the old links are still in use.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_3',mconfig('legacy_recovery_code'),'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<td colspan="2"><input type="submit" name="submit_changes" value="Save Changes" class="btn btn-success"/></td>
		</tr>
	</table>
</form>


