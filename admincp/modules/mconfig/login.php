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
<h2>Login Settings</h2>
<?php
function saveChanges() {
	global $_POST;
	admincp_require_post();
	$xmlPath = __PATH_MODULE_CONFIGS__.'login.xml';
	$xml = simplexml_load_file($xmlPath);
	if(!$xml)throw new Exception('Could not load module configuration.');
	$_POST=admincp_validate_module_post('login',$_POST,(array)$xml);
	
	$xml->active = $_POST['setting_1'];
	$xml->enable_session_timeout = $_POST['setting_2'];
	$xml->session_timeout = max(3600,(int)$_POST['setting_3']);
	$xml->persistent_session_days = max(0,min(365,(int)($_POST['persistent_session_days']??365)));
	$xml->max_login_attempts = $_POST['setting_4'];
	$xml->failed_login_timeout = $_POST['setting_5'];
	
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

loadModuleConfigs('login');
?>
<form action="<?php echo admincp_e(admincp_base('modules_manager&config=login')); ?>" method="post">
<?php echo csrf_field(); ?>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>Status<br/><span>Enable/disable the login module.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_1',mconfig('active'),'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Inactivity Logout<br/><span>Disabled keeps players signed in without an inactivity limit.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_2',mconfig('enable_session_timeout'),'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Session Timeout Limit<br/><span>If session timeout is enabled, define the time (in seconds) after which the inactive session should be logged out automatically.</span></th>
			<td>
				<input class="input-mini" type="number" min="3600" name="setting_3" value="<?php echo admincp_e(mconfig('session_timeout')); ?>"/> seconds (minimum one hour)
			</td>
		</tr>
		<tr>
			<th>Persistent Login<br/><span>Protected browser cookie and private session cache. Renewed on visits; manual logout removes the session. Zero uses a browser-session cookie.</span></th>
			<td><input class="input-mini" type="number" min="0" max="365" name="persistent_session_days" value="<?php echo (int)(mconfig('persistent_session_days')??365); ?>"/> days</td>
		</tr>
		<tr>
			<th>Maximum Failed Login Attempts<br/><span>Define the maximum failed login attempts before the client's IP address should be temporarily blocked.</span></th>
			<td>
				<input class="input-mini" type="number" min="0" max="2100000000" step="1" name="setting_4" value="<?php echo admincp_e(mconfig('max_login_attempts')); ?>"/>
			</td>
		</tr>
		<tr>
			<th>Failed Login Attempts IP Block Duration<br/><span>Time in minutes of failed login attempts IP block duration.</span></th>
			<td>
				<input class="input-mini" type="number" min="0" max="2100000000" step="1" name="setting_5" value="<?php echo admincp_e(mconfig('failed_login_timeout')); ?>"/> minutes
			</td>
		</tr>
		<tr>
			<td colspan="2"><input type="submit" name="submit_changes" value="Save Changes" class="btn btn-success"/></td>
		</tr>
	</table>
</form>
