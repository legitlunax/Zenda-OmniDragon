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
<h1 class="page-header">Email Settings</h1>
<?php
function saveChanges() {
	global $_POST;
	admincp_require_post();
	$xmlPath = __PATH_CONFIGS__.'email.xml';
	$xml = simplexml_load_file($xmlPath);
	if(!$xml)throw new Exception('Could not load module configuration.');
	$validated = admincp_validate_module_post('email',$_POST,(array)$xml);

	$revision = (string)($_POST['email_settings_revision'] ?? '');
	$clearPass = !empty($_POST['setting_8_clear']);
	$newPass = (string)($validated['setting_8'] ?? '');

	if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
		try {
			// The command gateway answers through the API router, and the router
			// only knows the module routes once the API is booted. The API also
			// protects a mutating command with the CSRF token of the session the
			// form was signed with.
			backend()->bootApi();
			backend()->omniversalSdk()->commands()->dispatch(new \WebEngine\Backend\Http\Request('PUT', '/admin/email-settings', [
				'active' => ($validated['setting_1'] === '1'),
				'send_from' => (string)$validated['setting_2'],
				'send_name' => (string)$validated['setting_3'],
				'smtp_active' => ($validated['setting_4'] === '1'),
				'smtp_host' => (string)$validated['setting_5'],
				'mtp_port' => (int)$validated['setting_6'],
				'smtp_user' => (string)$validated['setting_7'],
				'smtp_pass' => $newPass,
				'clear_pass' => $clearPass,
				'revision' => $revision,
			], admincfg_csrf_headers(), [], admincfg_client_ip()));
			message('success', 'Settings successfully saved.');
			return;
		} catch (\WebEngine\Backend\Http\Exception $e) {
			throw new DomainException($e->getMessage(), $e->getCode(), $e);
		}
	}

	$xml->active = $validated['setting_1'];
	$xml->send_from = $validated['setting_2'];
	$xml->send_name = $validated['setting_3'];
	$xml->smtp_active = $validated['setting_4'];
	$xml->smtp_host = $validated['setting_5'];
	$xml->smtp_port = $validated['setting_6'];
	$xml->smtp_user = $validated['setting_7'];
	if ($clearPass) {
		$xml->smtp_pass = '';
	} elseif ($newPass !== '') {
		$xml->smtp_pass = $newPass;
	}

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

$emailSnapshot = null;
if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
	try {
		$emailSnapshot = backend()->omniversalSdk()->emailSettings()->snapshot();
	} catch (\Throwable $e) {}
}

// Load SMTP Configs
$emailConfigs = gconfig('email',true);
?>
<form action="" method="post">
<?php echo csrf_field(); if ($emailSnapshot !== null) echo '<input type="hidden" name="email_settings_revision" value="'.admincp_e($emailSnapshot['revision']).'">'; ?>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>Email System<br/><span>Enable/disable the email system.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_1',$emailConfigs['active'],'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Send Email From<br/><span></span></th>
			<td>
				<input type="email" name="setting_2" value="<?php echo admincp_e($emailConfigs['send_from']); ?>"/>
			</td>
		</tr>
		<tr>
			<th>Send Email From Name<br/><span></span></th>
			<td>
				<input type="text" maxlength="255" name="setting_3" value="<?php echo admincp_e($emailConfigs['send_name']); ?>"/>
			</td>
		</tr>
		<tr>
			<th>SMTP Status<br/><span>Enable/disable the SMTP system.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_4',$emailConfigs['smtp_active'],'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>SMTP Host<br/><span></span></th>
			<td>
				<input type="text" maxlength="255" name="setting_5" value="<?php echo admincp_e($emailConfigs['smtp_host']); ?>" placeholder="smtp.example.com"/>
			</td>
		</tr>
		<tr>
			<th>SMTP Port<br/><span></span></th>
			<td>
				<input type="number" min="1" max="65535" step="1" class="input-mini" name="setting_6" value="<?php echo (int)$emailConfigs['smtp_port']; ?>"/>
			</td>
		</tr>
		<tr>
			<th>SMTP User<br/><span></span></th>
			<td>
				<input type="text" name="setting_7" maxlength="255" value="<?php echo admincp_e($emailConfigs['smtp_user']); ?>" autocomplete="off"/>
			</td>
		</tr>
		<tr>
			<th>SMTP Password<br/><span></span></th>
			<td>
				<input type="password" name="setting_8" value="" autocomplete="new-password" placeholder="<?php echo ($emailSnapshot !== null ? $emailSnapshot['smtp_pass_configured'] : !empty($emailConfigs['smtp_pass'])) ? 'Password saved' : 'Not configured'; ?>"/>
				<p class="help-block">Leave blank to keep the saved password. Enter a new password to replace it.</p><label><input type="checkbox" name="setting_8_clear" value="1"> Clear saved SMTP password</label>
			</td>
		</tr>
		<tr>
			<td colspan="2"><input type="submit" name="submit_changes" value="Save Changes" class="btn btn-success"/></td>
		</tr>
	</table>
</form>
