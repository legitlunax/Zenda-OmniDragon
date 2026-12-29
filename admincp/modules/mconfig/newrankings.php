<?php
require_once dirname(__DIR__,2).'/inc/ranking-settings.php';
$NewRankings = backend()->services()->get('rankings.reader');
$xmlPath = __PATH_MODULE_CONFIGS__.'newrankings.xml';
$castleSettings = loadConfig('castlesiege');
$castleEnabled = is_array($castleSettings) && in_array($castleSettings['active']??false,[true,1,'1'],true) && backend()->legacyEnabled('castlesiege');
$rankingChoices = [''=>'Overview (ranking cards)'];
try{
    $rankingChoices = admincp_ranking_choices($NewRankings,$castleEnabled);
}catch(Throwable $error){
    message('warning','Ranking pages could not be loaded. You can still select Overview. Reload to retry the other pages.');
}
if(isset($_POST['submit_changes'])){
    try{
        admincp_require_post();
        admincp_save_ranking_settings($xmlPath,$_POST,$rankingChoices);
        backend()->config()->forget('newrankings');
        message('success','Rankings Settings saved.');
    }catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
}
loadModuleConfigs('newrankings');
$rankingSnapshot = null;
if (function_exists('backend') && method_exists(backend(), 'omniversalSdk')) {
    try {
        $rankingSnapshot = backend()->omniversalSdk()->rankingSettings()->snapshot();
    } catch (\Throwable $e) {}
}
$storedDefault = $rankingSnapshot !== null ? $rankingSnapshot['default_ranking'] : mconfig('default_ranking');
// Empty XML elements can be decoded as arrays by the legacy repository.
$defaultRanking = is_string($storedDefault)?trim($storedDefault):'';
$defaultUnavailable = !array_key_exists($defaultRanking,$rankingChoices);
$selectedRanking = $defaultUnavailable?'':$defaultRanking;
$revision = $rankingSnapshot !== null ? $rankingSnapshot['revision'] : hash_file('sha256',$xmlPath);
$isActive = $rankingSnapshot !== null ? $rankingSnapshot['active'] : in_array(mconfig('active'),[true,1,'1'],true);
?>
<h2>Rankings Settings</h2>
<?php if($defaultUnavailable): ?>
<p class="alert alert-warning" role="status">The saved default page (<?php echo admincp_e($defaultRanking); ?>) is disabled, hidden, renamed, or deleted. Visitors use Overview instead. Choose an available page below, or save Overview to clear the old selection.</p>
<?php endif; ?>
<form action="" method="post">
<?php echo csrf_field(); ?>
<input type="hidden" name="settings_revision" value="<?php echo admincp_e($revision); ?>">
    <table class="table table-striped table-bordered table-hover module_config_tables">
        <tr>
            <th><label for="rankings-active">Status</label><br><span>Enable or disable the Rankings module without clearing its default page.</span></th>
            <td><select class="form-control" name="setting_1" id="rankings-active">
                <option value="1"<?php echo $isActive?' selected':''; ?>>Enabled</option>
                <option value="0"<?php echo !$isActive?' selected':''; ?>>Disabled</option>
            </select></td>
        </tr>
        <tr>
            <th><label for="rankings-default">Default rankings page</label><br><span>The page visitors see when opening /rankings/.</span></th>
            <td>
                <select class="form-control" name="setting_2" id="rankings-default" aria-describedby="rankings-default-help">
                <?php foreach($rankingChoices as $slug=>$title): ?>
                    <option value="<?php echo admincp_e($slug); ?>"<?php echo (string)$slug===$selectedRanking?' selected':''; ?>><?php echo admincp_e($title); ?></option>
                <?php endforeach; ?>
                </select>
                <p id="rankings-default-help">Only enabled pages visible in Rankings are listed. Overview is always available. If your default becomes unavailable, visitors see Overview until it is available again or you save a replacement.</p>
            </td>
        </tr>
        <tr><td colspan="2">
            <button type="submit" name="submit_changes" value="1" class="btn btn-success">Save Changes</button>
            <a href="<?php echo admincp_e(__BASE_URL__.'admincp/?module=rankings_manager'); ?>" class="btn btn-primary">Manage Rankings</a>
        </td></tr>
    </table>
</form>
