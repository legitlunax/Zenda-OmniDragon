<?php
require_once dirname(__DIR__,2).'/inc/module-config.php';
$vote=new Vote();
?>
<h2>Vote and reward settings</h2>
<?php
function saveChanges(){
    global $_POST;admincp_require_post();
    $path=__PATH_MODULE_CONFIGS__.'usercp.vote.xml';$xml=simplexml_load_file($path);
    if(!$xml)throw new DomainException('Could not load vote settings.');
    $values=admincp_validate_module_post('vote',$_POST,(array)$xml);
    foreach(admincp_module_schema('vote') as $field=>$rule)$xml->{$rule['key']}=$values[$field];
    if(!$xml->asXML($path))throw new DomainException('Could not save vote settings.');message('success','Vote settings saved.');
}
try{
    if(isset($_POST['submit_changes']))saveChanges();
    if(isset($_POST['votesite_add_submit'])){
        admincp_require_post();
        $saved=$vote->addVotesite(admincfg_text($_POST['votesite_add_title']??null,'Vote site title',120),admincfg_url($_POST['votesite_add_link']??null,'Vote site URL',true),admincfg_integer($_POST['votesite_add_reward']??null,'Vote reward',1,2100000000),admincfg_integer($_POST['votesite_add_time']??null,'Vote interval',1,8760));
        if(!$saved)throw new DomainException('The vote site could not be added.');message('success','Vote site added.');
    }
    if(isset($_POST['deletesite'])){admincp_require_post(true);if(!$vote->deleteVotesite(admincfg_integer($_POST['deletesite'],'Vote site ID',1,2100000000)))throw new DomainException('The vote site could not be deleted.');message('success','Vote site deleted.');}
}catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
loadModuleConfigs('usercp.vote');
?>
<form method="post" action="<?php echo admincp_e(admincp_base('modules_manager&config=vote')); ?>">
<?php echo csrf_field(); ?>
<table class="table table-striped table-bordered module_config_tables">
<tr><th>Status</th><td><?php echo admincfg_select('setting_1',['1'=>'Enabled','0'=>'Disabled'],mconfig('active'),false); ?></td></tr>
<tr><th>Save vote history<br><span>Keep a permanent record of rewards.</span></th><td><?php echo admincfg_select('setting_2',['1'=>'Keep history','0'=>'Do not save history'],mconfig('vote_save_logs'),false); ?></td></tr>
<tr><th>Reward currency<br><span>Select the credit configuration used by this voting module.</span></th><td><?php echo admincp_credit_select('setting_3',mconfig('credit_config')); ?></td></tr>
</table><button class="btn btn-success" type="submit" name="submit_changes" value="1">Save settings</button></form>
<h3>Voting sites</h3>
<?php $sites=$vote->retrieveVotesites();$sites=is_array($sites)?$sites:[]; ?>
<table class="table table-striped table-bordered"><thead><tr><th>Site</th><th>URL</th><th>Reward</th><th>Cooldown</th><th>Action</th></tr></thead><tbody>
<?php foreach($sites as $site): ?><tr><td><?php echo admincp_e($site['votesite_title']); ?></td><td><?php echo admincp_e($site['votesite_link']); ?></td><td><?php echo (int)$site['votesite_reward']; ?> credits</td><td><?php echo (int)$site['votesite_time']; ?> hours</td><td><?php echo admincp_action_form('modules_manager&config=vote',['deletesite'=>(int)$site['votesite_id']],'Delete','btn btn-danger','Delete this voting site'); ?></td></tr><?php endforeach; ?>
</tbody></table>
<div class="card"><div class="card-body"><h3>Add voting site</h3>
<form method="post" action="<?php echo admincp_e(admincp_base('modules_manager&config=vote')); ?>">
<?php echo csrf_field();
echo admincfg_field('votesite_add_title','Site name','A friendly name for players.',admincfg_input('votesite_add_title','','text',['maxlength'=>120,'required'=>true]));
echo admincfg_field('votesite_add_link','Voting URL','A complete HTTP or HTTPS link.',admincfg_input('votesite_add_link','','url',['maxlength'=>2048,'required'=>true]));
echo admincfg_field('votesite_add_reward','Reward credits','Credits awarded when the player follows the voting link.',admincfg_input('votesite_add_reward','1','number',['min'=>1,'max'=>2100000000,'step'=>'1','required'=>true]));
echo admincfg_field('votesite_add_time','Cooldown (hours)','Minimum time before the same account can claim again.',admincfg_input('votesite_add_time','24','number',['min'=>1,'max'=>8760,'step'=>'1','required'=>true]));
?>
<button class="btn btn-success" type="submit" name="votesite_add_submit" value="1">Add voting site</button></form></div></div>
