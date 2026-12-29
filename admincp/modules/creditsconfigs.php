<?php
require_once dirname(__DIR__).'/inc/module-config.php';
if(!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)($_SESSION['username']??''),'creditsconfigs',(string)($_SERVER['REQUEST_METHOD']??'GET'))){message('error','Your role cannot configure currencies.');return;}
echo '<section class="admin-currencies"><header class="currency-heading"><div><span class="currency-eyebrow">ECONOMY SETTINGS</span><h1>Currencies</h1><p>Connect your server balances to the website and player accounts.</p></div><a class="btn btn-primary" href="'.admincp_e(admincp_base('creditsconfigs')).'#currency-editor"><i class="fas fa-plus" aria-hidden="true"></i> Add currency</a></header>';
$creditCatalog=admincp_database_catalog();
try{$creditDirectory=backend()->omniversalSdk()->playerCurrencyDirectory();$creditRows=$creditDirectory->configurations();}catch(Throwable $error){message('error','Currency directory is unavailable. Please try again.');return;}
$creditExisting=[];foreach($creditRows as $row)$creditExisting[(int)$row['config_id']]=$row;
if(isset($_POST['delete_credit'])){
    try{
        admincp_require_post(true);
        $target=admincfg_integer($_POST['delete_credit'],'Credit configuration ID',1,2100000000);
        if(!isset($creditExisting[$target]))throw new DomainException('Credit configuration not found.');
        backend()->omniversalSdk()->currencyDefinitions()->delete($target);message('success','Credit configuration deleted.');
    }catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
}
if(isset($_POST['new_submit'])||isset($_POST['edit_submit'])){
    try{
        admincp_require_post();$prefix=isset($_POST['edit_submit'])?'edit':'new';
        $target=$prefix==='edit'?admincfg_integer($_POST['edit_id']??null,'Credit configuration ID',1,2100000000):0;
        $existing=$target?($creditExisting[$target]??null):null;
        if($target&&!is_array($existing))throw new DomainException('Credit configuration not found.');
        $database=admincfg_choice($_POST[$prefix.'_database']??null,'Database',['MuOnline','Me_MuOnline']);
        $tableValue=$_POST[$prefix.'_table']??null;
        $table=admincp_sql_identifier($tableValue==='__custom__'?($_POST[$prefix.'_table_custom']??null):$tableValue,'Credit table',true);
        if($tableValue!=='__custom__'&&!isset($creditCatalog[$database][$table])&&$table!==($existing['config_table']??null))throw new DomainException('Choose an available table or use Advanced identifiers.');
        $columns=[];
        foreach(['credits_column'=>'config_credits_col','user_column'=>'config_user_col'] as $field=>$stored){
            $raw=$_POST[$prefix.'_'.$field]??null;
            $column=admincp_sql_identifier($raw==='__custom__'?($_POST[$prefix.'_'.$field.'_custom']??null):$raw,'Credit column');
            if($raw!=='__custom__'&&!isset($creditCatalog[$database][$table][$column])&&$column!==($existing[$stored]??null))throw new DomainException('Choose a column from the selected table.');
            $columns[$field]=$column;
        }
        $definition=['config_title'=>admincfg_text($_POST[$prefix.'_title']??null,'Configuration title',50),
            'config_database'=>$database,'config_table'=>$table,'config_credits_col'=>$columns['credits_column'],'config_user_col'=>$columns['user_column'],
            'config_user_col_id'=>admincfg_choice($_POST[$prefix.'_user_column_id']??null,'Account identifier',['userid','username','email','character']),
            'config_checkonline'=>admincfg_bool($_POST[$prefix.'_checkonline']??null,'Online protection'),
            'config_display'=>admincfg_bool($_POST[$prefix.'_display']??null,'Account display')];
        $writer=backend()->omniversalSdk()->currencyDefinitions();
        if($target)$writer->update($target,$definition);else $writer->create($definition);
        message('success','Credit configuration saved.');
    }catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
}
try{$creditRows=$creditDirectory->configurations();}catch(Throwable $error){message('error','Currency directory is unavailable. Please try again.');return;}
$editing=filter_var($_GET['edit']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])?:0;
$creditUsage=[];
try {
    if($creditRows){
        $currencyRegistry=backend()->omniversalSdk()->commerce();
        foreach($creditRows as $currency)$creditUsage[(int)$currency['config_id']]=$currencyRegistry->usage('credit:'.(int)$currency['config_id']);
    }
} catch(Throwable $error) {
    message('error','Currency usage is unavailable. Mapping changes remain protected when purchases or rewards depend on them.');
}
$selected=null;foreach($creditRows as $row)if((int)$row['config_id']===$editing)$selected=$row;
if($editing&&!$selected)message('error','Credit configuration not found.');
$prefix=$selected?'edit':'new';$database=$selected['config_database']??'MuOnline';$table=$selected['config_table']??'CashShopData';
$tableChoices=[];foreach($creditCatalog[$database]??[] as $name=>$columns)$tableChoices[$name]=$name;
$tableChoices['__custom__']='Advanced: custom table';
$columnChoices=$creditCatalog[$database][$table]??[];$columnChoices['__custom__']='Advanced: custom column';
?>
<?php
$visibleCurrencies=count(array_filter($creditRows,static function($row){return !empty($row['config_display']);}));
$protectedCurrencies=count(array_filter($creditRows,static function($row){return !empty($row['config_checkonline']);}));
?>
<div class="currency-stats"><div><span>Configured currencies</span><strong><?php echo count($creditRows); ?></strong><i class="fas fa-money-bill-alt" aria-hidden="true"></i></div><div><span>Shown on MyAccount</span><strong><?php echo $visibleCurrencies; ?></strong><i class="fas fa-eye" aria-hidden="true"></i></div><div><span>Offline protection</span><strong><?php echo $protectedCurrencies; ?></strong><i class="fas fa-shield-alt" aria-hidden="true"></i></div></div>
<div id="credit-config-catalog" hidden data-catalog="<?php echo admincp_e(json_encode($creditCatalog,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR)); ?>"></div>
<div class="currency-layout">
<section class="currency-panel currency-editor" id="currency-editor" aria-labelledby="currency-editor-title">
<header class="currency-panel-heading"><div><span class="currency-eyebrow"><?php echo $selected?'EDIT CURRENCY #'.(int)$selected['config_id']:'NEW CURRENCY'; ?></span><h2 id="currency-editor-title"><?php echo $selected?'Edit currency':'Add a currency'; ?></h2><p><?php echo $selected?'Update the mapping and account options.':'Choose where the balance is stored.'; ?></p></div><i class="fas fa-sliders-h" aria-hidden="true"></i></header>
<form method="post" action="<?php echo admincp_e($selected?admincp_base('creditsconfigs&edit='.(int)$selected['config_id']):admincp_base('creditsconfigs')); ?>" data-credit-config data-credit-prefix="<?php echo $prefix; ?>">
<?php echo csrf_field();if($selected)echo '<input type="hidden" name="edit_id" value="'.(int)$selected['config_id'].'">'; ?>
<div class="currency-form-section">
<h3><span>01</span> Currency details</h3>
<?php
echo admincfg_field($prefix.'_title','Currency name','The label used in currency selectors.',admincfg_input($prefix.'_title',$selected['config_title']??'','text',['maxlength'=>50,'required'=>true]));
echo admincfg_field($prefix.'_database','Database','Choose the game or account database connection.',admincfg_select($prefix.'_database',['MuOnline'=>'Game database (MuOnline)','Me_MuOnline'=>'Account / website database (Me_MuOnline)'],$database,false));
?>
</div>
<div class="currency-form-section"><h3><span>02</span> Balance mapping</h3>
<?php
echo admincfg_field($prefix.'_table','Currency table','The table that stores this currency.',admincfg_select($prefix.'_table',$tableChoices,$table,true));
echo admincfg_field($prefix.'_credits_column','Balance column','The numeric column containing the balance.',admincfg_select($prefix.'_credits_column',$columnChoices,$selected['config_credits_col']??'WCoinC',true));
echo admincfg_field($prefix.'_user_column','Owner column','The column that identifies the balance owner.',admincfg_select($prefix.'_user_column',$columnChoices,$selected['config_user_col']??'AccountID',true));
echo admincfg_field($prefix.'_user_column_id','Owner identifier','Match the value stored in the owner column.',admincfg_select($prefix.'_user_column_id',['username'=>'Account name','userid'=>'Numeric account ID','email'=>'Account email','character'=>'Character name'],$selected['config_user_col_id']??'username',false));
?>
<details class="currency-advanced"><summary>Advanced identifiers</summary><p>Select an Advanced option above to enter an existing database table or column name.</p>
<?php
echo admincfg_field($prefix.'_table_custom','Custom table','A table name, optionally preceded by its schema.',admincfg_input($prefix.'_table_custom',$table,'text',['maxlength'=>255]));
echo admincfg_field($prefix.'_credits_column_custom','Custom balance column','A database column name.',admincfg_input($prefix.'_credits_column_custom',$selected['config_credits_col']??'','text',['maxlength'=>128]));
echo admincfg_field($prefix.'_user_column_custom','Custom owner column','A database column name.',admincfg_input($prefix.'_user_column_custom',$selected['config_user_col']??'','text',['maxlength'=>128]));
?>
</details></div>
<div class="currency-form-section"><h3><span>03</span> Account options</h3>
<?php
echo admincfg_field($prefix.'_checkonline','Offline protection','Require the player to disconnect before changing balances.',admincfg_select($prefix.'_checkonline',['1'=>'Require offline account','0'=>'Allow online changes'],$selected['config_checkonline']??'1',false));
echo admincfg_field($prefix.'_display','MyAccount display','Choose whether players can see this balance.',admincfg_select($prefix.'_display',['1'=>'Show balance','0'=>'Hide balance'],$selected['config_display']??'1',false));
?>
</div>
<footer class="currency-editor-actions"><button class="btn btn-primary" type="submit" name="<?php echo $prefix; ?>_submit" value="1"><i class="fas fa-check" aria-hidden="true"></i> <?php echo $selected?'Save changes':'Add currency'; ?></button><?php if($selected): ?><a href="<?php echo admincp_e(admincp_base('creditsconfigs')); ?>">Cancel editing</a><?php endif; ?></footer>
</form>
</section>
<section class="currency-library" aria-labelledby="currency-library-title">
<header class="currency-library-heading"><div><h2 id="currency-library-title">Configured currencies <span><?php echo count($creditRows); ?></span></h2><p>Your current balance mappings and account settings.</p></div></header>
<?php if($creditRows): ?><div class="currency-library-tools"><label class="currency-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" data-currency-search placeholder="Find a currency or table" aria-label="Search currencies" autocomplete="off"></label><select data-currency-filter aria-label="Filter currencies by account display"><option value="all">All currencies</option><option value="shown">Shown balances</option><option value="hidden">Hidden balances</option></select></div><?php endif; ?>
<?php foreach($creditRows as $row): ?>
<article class="currency-card<?php echo $selected && (int)$selected['config_id']===(int)$row['config_id']?' is-editing':''; ?>" data-currency-card data-currency-display="<?php echo $row['config_display']?'shown':'hidden'; ?>">
<header class="currency-card-heading"><span class="currency-card-icon"><i class="fas fa-money-bill-alt" aria-hidden="true"></i></span><div><span class="currency-card-id">CURRENCY #<?php echo (int)$row['config_id']; ?><?php if($selected && (int)$selected['config_id']===(int)$row['config_id']): ?> · Editing<?php endif; ?></span><h3><?php echo admincp_e($row['config_title']); ?></h3></div><a class="btn currency-edit-button" href="<?php echo admincp_e(admincp_base('creditsconfigs&edit='.(int)$row['config_id']).'#currency-editor'); ?>" aria-label="<?php echo admincp_e('Edit currency '.$row['config_title']); ?>"><i class="far fa-edit" aria-hidden="true"></i> Edit</a></header>
<dl class="currency-mapping"><div><dt>Database / table</dt><dd><?php echo admincp_e($row['config_database']); ?><code><?php echo admincp_e($row['config_table']); ?></code></dd></div><div><dt>Balance column</dt><dd><code><?php echo admincp_e($row['config_credits_col']); ?></code></dd></div><div><dt>Owner mapping</dt><dd><code><?php echo admincp_e($row['config_user_col']); ?></code><small><?php echo admincp_e(['userid'=>'Numeric account ID','username'=>'Account name','email'=>'Account email','character'=>'Character name'][$row['config_user_col_id']]??$row['config_user_col_id']); ?></small></dd></div></dl>
<?php if(!empty($creditUsage[(int)$row['config_id']])): ?><p class="currency-note"><strong>Connected:</strong> <?php echo admincp_e(implode(', ',$creditUsage[(int)$row['config_id']])); ?>. Its name and account options can be edited; the balance destination is protected.</p><?php endif; ?>
<footer class="currency-card-footer"><div class="currency-badges"><span class="currency-badge<?php echo $row['config_checkonline']?' currency-badge-green':' currency-badge-blue'; ?>"><i class="fas <?php echo $row['config_checkonline']?'fa-shield-alt':'fa-wifi'; ?>" aria-hidden="true"></i> <?php echo $row['config_checkonline']?'Offline required':'Online changes allowed'; ?></span><span class="currency-badge"><i class="fas <?php echo $row['config_display']?'fa-eye':'fa-eye-slash'; ?>" aria-hidden="true"></i> <?php echo $row['config_display']?'Shown on MyAccount':'Hidden on MyAccount'; ?></span></div><details class="currency-delete"><summary>Delete</summary><?php echo admincp_action_form('creditsconfigs',['delete_credit'=>(int)$row['config_id']],'Delete currency','btn btn-danger btn-xs','Delete this credit configuration'); ?></details></footer>
</article>
<?php endforeach; ?>
<?php if(!$creditRows): ?><div class="currency-empty"><i class="fas fa-money-bill-alt" aria-hidden="true"></i><h3>Add your first currency</h3><p>Connect a balance column using the form to get started.</p></div><?php endif; ?>
<p class="currency-empty" data-currency-empty role="status" hidden>No currencies match your filters.</p>
<aside class="currency-note"><i class="far fa-lightbulb" aria-hidden="true"></i><p><strong>Use your existing server balances.</strong> Table and column choices come from the connected database. Saved custom mappings remain available.</p></aside>
</section>
</div>
</section>
