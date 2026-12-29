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
<h2>Contact Us Settings</h2>
<?php

function saveChanges() {
	global $_POST;
	admincp_require_post();
	$xmlPath = __PATH_MODULE_CONFIGS__.'contact.xml';
	$xml = simplexml_load_file($xmlPath);
	if(!$xml)throw new Exception('Could not load module configuration.');
	$_POST=admincp_validate_module_post('contact',$_POST,(array)$xml);
	
	$xml->active = $_POST['setting_1'];
	$xml->subject = $_POST['setting_2'];
	$xml->sendto = $_POST['setting_3'];
	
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

loadModuleConfigs('contact');
?>
<form action="<?php echo admincp_e(admincp_base('modules_manager&config=contact')); ?>" method="post">
<?php echo csrf_field(); ?>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>Status<br/><span>Enable/disable the contact module.</span></th>
			<td>
				<? enabledisableCheckboxes('setting_1',mconfig('active'),'Enabled','Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Email Subject<br/><span></span></th>
			<td>
				<input type="text" name="setting_2" value="<?php echo admincp_e(mconfig('subject')); ?>"/>
			</td>
		</tr>
		<tr>
			<th>Send Emails To<br/><span></span></th>
			<td>
				<input type="text" name="setting_3" value="<?php echo admincp_e(mconfig('sendto')); ?>"/>
			</td>
		</tr>
		<tr>
			<td colspan="2"><input type="submit" name="submit_changes" value="Save Changes" class="btn btn-success"/></td>
		</tr>
	</table>
</form>


