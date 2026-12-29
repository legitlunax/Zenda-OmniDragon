<?php
require_once dirname(__DIR__,2).'/inc/module-config.php';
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
<h2>News Settings</h2>
<?php
function saveChanges() {
	global $_POST;
	admincp_require_post();
	$admins = (array)config('admins', true);
	$actor = (string)($_SESSION['username'] ?? '');
	if (!\WebEngine\Backend\Security\AdminPolicy::isOwner($admins, $actor)) {
		throw new DomainException('Only the website owner can change news publishing settings.');
	}
	$revision = (string)($_POST['news_settings_revision'] ?? '');
	$active = (($_POST['setting_1'] ?? '0') === '1');
	$newsExpanded = (int)($_POST['setting_2'] ?? 0);
	$newsListLimit = (int)($_POST['setting_3'] ?? 20);
	$newsShort = (($_POST['setting_6'] ?? '0') === '1');
	$newsShortCharLimit = (int)($_POST['setting_7'] ?? 100);

	if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
		// The command gateway answers through the API router, and the router
		// only knows the module routes once the API is booted. The API also
		// protects a mutating command with the CSRF token of the session the
		// form was signed with.
		backend()->bootApi();
		backend()->omniversalSdk()->commands()->dispatch(new \WebEngine\Backend\Http\Request('PUT', '/admin/news-settings', [
			'active' => $active,
			'news_expanded' => $newsExpanded,
			'news_list_limit' => $newsListLimit,
			'news_short' => $newsShort,
			'news_short_char_limit' => $newsShortCharLimit,
			'revision' => $revision,
		], admincfg_csrf_headers(), [], admincfg_client_ip()));
	} else {
		$xmlPath = __PATH_MODULE_CONFIGS__.'news.xml';
		$settings = new \WebEngine\Backend\Omniversal\NewsSettings(backend()->config(), backend()->logger(), $xmlPath);
		$settings->replace($active, $newsExpanded, $newsListLimit, $newsShort, $newsShortCharLimit, $revision, $actor);
	}
	message('success', 'Settings successfully saved.');
}

if(isset($_POST['submit_changes'])) {
	try { saveChanges(); }
	catch(Throwable $error) { message('error', admincp_e($error->getMessage())); }
}

$newsSnapshot = (function_exists('backend') && method_exists(backend(), 'omniversalSdk'))
	? backend()->omniversalSdk()->newsSettings()->snapshot()
	: (new \WebEngine\Backend\Omniversal\NewsSettings(backend()->config(), backend()->logger(), __PATH_MODULE_CONFIGS__.'news.xml'))->snapshot();

loadModuleConfigs('news');
?>
<form action="" method="post">
<?php echo csrf_field(); ?>
<input type="hidden" name="news_settings_revision" value="<?php echo admincp_e($newsSnapshot['revision']); ?>"/>
	<table class="table table-striped table-bordered table-hover module_config_tables">
		<tr>
			<th>Status<br/><span>Enable/disable the news module.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_1', $newsSnapshot['active'] ? '1' : '0', 'Enabled', 'Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Expanded News<br/><span>Amount of news you want to display expanded. If less than the display news limit configuration, then the rest of the news will not display expanded.</span></th>
			<td>
				<input class="form-control" type="number" min="0" max="100" step="1" name="setting_2" value="<?php echo admincp_e($newsSnapshot['news_expanded']); ?>"/>
			</td>
		</tr>
		<tr>
			<th>Shown News Limit<br/><span>Amount of news to display in the news page.</span></th>
			<td>
				<input class="form-control" type="number" min="1" max="100" step="1" name="setting_3" value="<?php echo admincp_e($newsSnapshot['news_list_limit']); ?>"/>
			</td>
		</tr>
		<tr>
			<th>Short News<br/><span>Enable/disable the short news feature.</span></th>
			<td>
				<?php enabledisableCheckboxes('setting_6', $newsSnapshot['news_short'] ? '1' : '0', 'Enabled', 'Disabled'); ?>
			</td>
		</tr>
		<tr>
			<th>Short News Character Limit<br/><span>Amount of characters to show in the short version of news.</span></th>
			<td>
				<input class="form-control" type="number" min="10" max="2000" step="1" name="setting_7" value="<?php echo admincp_e($newsSnapshot['news_short_char_limit']); ?>"/>
			</td>
		</tr>
		<tr>
			<td colspan="2"><input type="submit" name="submit_changes" value="Save Changes" class="btn btn-success"/></td>
		</tr>
	</table>
</form>
