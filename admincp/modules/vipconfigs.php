<?php
require_once dirname(__DIR__).'/inc/module-config.php';

if(!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),'vipconfigs',(string)($_SERVER['REQUEST_METHOD']??'GET'))){message('error','Your role cannot configure VIP mappings.');return;}
try{$vipSettings=backend()->omniversalSdk()->vipSettings();$vipSnapshot=$vipSettings->snapshot();$vipMapping=$vipSnapshot['mapping'];}catch(Throwable $error){message('error','VIP configuration is unavailable. Please try again.');return;}
$vipCatalog=admincp_database_catalog();
if(isset($_POST['save_vip'])) {
    try {
        admincp_require_post();
        $candidate=[];
        foreach($vipMapping as $key=>$value) {
            $raw=$_POST[$key]??null;
            if($raw==='__custom__')$raw=$_POST[$key.'_custom']??null;
            if(!is_string($raw))throw new DomainException('Complete every VIP mapping field.');
            $candidate[$key]=trim($raw);
        }
        $expected=$_POST['vip_version']??null;
        if(!is_string($expected))throw new DomainException('VIP settings changed. Reload before saving.');
        $savedSnapshot=$vipSettings->replace($candidate,$expected);
        backend()->logger()->audit('vip.mapping',$_SESSION['username'],'vip');
        $vipSnapshot=$savedSnapshot;$vipMapping=$vipSnapshot['mapping'];
        message('success','VIP configuration saved. VIP purchases, rewards and player edits now use this mapping.');
    } catch(Throwable $error) { message('error',admincp_e($error->getMessage())); }
}
$vipTables=array_combine(array_keys($vipCatalog[$vipMapping['vip_database']]??[]),array_keys($vipCatalog[$vipMapping['vip_database']]??[]));
$vipColumns=$vipCatalog[$vipMapping['vip_database']][$vipMapping['vip_table']]??[];
?>
<section class="admin-currencies">
<header class="currency-heading"><div><span class="currency-eyebrow">ACCOUNT SETTINGS</span><h1>VIP configuration</h1><p>Connect VIP memberships to your server database.</p></div><i class="fas fa-crown" aria-hidden="true"></i></header>
<div class="currency-layout">
<section class="currency-panel currency-editor">
<header class="currency-panel-heading"><div><span class="currency-eyebrow">SHARED VIP STORAGE</span><h2>Membership mapping</h2><p>One mapping for purchases, rewards and player management.</p></div></header>
<form method="post" data-vip-config data-catalog="<?php echo admincp_e(json_encode($vipCatalog,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)); ?>">
<?php echo csrf_field(); ?>
<input type="hidden" name="vip_version" value="<?php echo admincp_e($vipSnapshot['revision']); ?>">
<div class="currency-form-section"><h3><span>01</span> Database and table</h3>
<?php
echo admincfg_field('vip_database','Database','The database connection holding VIP memberships.',admincfg_select('vip_database',['MuOnline'=>'Game database (MuOnline)','Me_MuOnline'=>'Account / website database (Me_MuOnline)'],$vipMapping['vip_database'],false));
echo admincfg_field('vip_table','VIP table','An existing account table or a separate membership table.',admincfg_select('vip_table',$vipTables+['__custom__'=>'Advanced: custom table'],$vipMapping['vip_table'],true));
?>
</div><div class="currency-form-section"><h3><span>02</span> Membership columns</h3>
<?php
foreach(['vip_id_col'=>['Account column','Identifies the account that owns the membership.'],'vip_level_col'=>['VIP level column','An integer rank. Zero means no VIP.'],'vip_expire_col'=>['Expiration column','The date and time when VIP expires.']] as $key=>$field)
    echo admincfg_field($key,$field[0],$field[1],admincfg_select($key,$vipColumns+['__custom__'=>'Advanced: custom column'],$vipMapping[$key],true));
echo admincfg_field('vip_user_id','Account identifier','Match the values stored in the account column.',admincfg_select('vip_user_id',['username'=>'Account name','userid'=>'Numeric account ID'],$vipMapping['vip_user_id'],false));
?>
<details class="currency-advanced"><summary>Advanced identifiers</summary><p>Select an Advanced option above to enter an existing table or column.</p>
<?php foreach(['vip_table'=>'Custom table (schema.table)','vip_id_col'=>'Custom account column','vip_level_col'=>'Custom level column','vip_expire_col'=>'Custom expiration column'] as $key=>$label)
    echo admincfg_field($key.'_custom',$label,'',admincfg_input($key.'_custom',$vipMapping[$key],'text',['maxlength'=>$key==='vip_table'?257:128])); ?>
</details></div>
<footer class="currency-editor-actions"><button class="btn btn-primary" type="submit" name="save_vip" value="1">Save VIP configuration</button></footer>
</form></section>
<section class="currency-library"><div class="currency-panel"><header class="currency-panel-heading"><div><h2>Used everywhere VIP changes</h2><p>VIP Store delivery and refunds, Community Rewards, legacy vote rewards, player membership edits and account status share these settings.</p></div></header><div class="currency-form-section"><h3>Current mapping</h3><p><?php echo admincp_e($vipMapping['vip_database'].' / '.$vipMapping['vip_table']); ?></p><p>Account: <code><?php echo admincp_e($vipMapping['vip_id_col']); ?></code><br>Level: <code><?php echo admincp_e($vipMapping['vip_level_col']); ?></code><br>Expires: <code><?php echo admincp_e($vipMapping['vip_expire_col']); ?></code></p><p>Changing the mapping does not move existing memberships. Separate membership tables must accept new rows with the account, level and expiration columns.</p><p>VIP removal sets the rank to zero and clears its active duration.</p></div></div></section>
</div></section>
