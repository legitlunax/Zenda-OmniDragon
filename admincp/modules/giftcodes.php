<?php
if(!defined('access')||access!=='admincp')exit;
require_once dirname(__DIR__).'/inc/module-config.php';
$giftAdmin=backend()->services()->get('account.gift_codes');
$giftActive=$giftAdmin->enabled();
$giftVipOffline=$giftAdmin->vipRequiresOffline();
if(empty($GLOBALS['admin_module_workspace_rendering']))echo '<div class="admin-config-heading"><h1>Gift Codes</h1><p>Create codes with currencies, Zen and VIP rewards. Codes are shown once; redemption is limited to once per account.</p></div>';
try{
    if(!$giftAdmin->installed()){message('warning','Install dev/sql/13 - WEBENGINE GIFTS AND CHARACTER MARKET.sql on MuOnline before creating gift codes.');return;}
    $vipChoices=[];
    foreach((array)(loadConfig('vipshop')['vips']??[]) as $tier){
        $level=(int)($tier['level']??0);
        if($level>=1&&$level<=255)$vipChoices[$level]=(string)($tier['name']??('VIP '.$level));
    }
    if(!$vipChoices)$vipChoices=[''=>'Configure VIP tiers in VIP Store'];
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        if(!csrf_validate())throw new DomainException('Invalid request token. Reload this page and submit the form again.');
        admincp_require_post();
        if(!\WebEngine\Backend\Security\AdminPolicy::allows((array)config('admins',true),(string)$_SESSION['username'],'giftcodes','POST'))throw new DomainException('Your role cannot manage gift codes.');
        if(isset($_POST['create_gift'])){
            $rewards=[];$currency=$_POST['currency']??'';
            if(!is_string($currency))throw new DomainException('Select a currency.');
            if($currency!=='')$rewards[]=['type'=>'currency','reference'=>$currency,'amount'=>$_POST['currency_amount']??null];
            if(($_POST['zen']??'0')!=='0'&&($_POST['zen']??'')!=='')$rewards[]=['type'=>'zen','amount'=>$_POST['zen']];
            if(($_POST['vip_days']??'0')!=='0'&&($_POST['vip_days']??'')!=='')$rewards[]=['type'=>'vip','level'=>$_POST['vip_level']??null,'days'=>$_POST['vip_days']];
            $code=$giftAdmin->create((string)$_SESSION['username'],$_POST,$rewards);
            message('success','Gift code created. Copy it now: <strong>'.admincp_e($code).'</strong>');
        }elseif(isset($_POST['toggle_gift'])){
            $id=admincfg_integer($_POST['code_id']??null,'Gift ID',1,2147483647);$enabled=admincfg_bool($_POST['enabled']??null,'Gift status');
            $giftAdmin->setEnabled($id,$enabled);message('success','Gift status updated.');
        }elseif(isset($_POST['delete_gift'])){
            if(($_POST['confirm_delete']??'')!=='1')throw new DomainException('Confirm the gift code deletion.');
            $id=admincfg_integer($_POST['code_id']??null,'Gift ID',1,2147483647);
            $giftAdmin->delete($id);message('success','Gift code and its redemption history deleted. Delivered rewards are unchanged.');
        }elseif(isset($_POST['save_gift_status'])){
            $active=admincfg_bool($_POST['active']??null,'Gift module');
            $vipOffline=admincfg_bool($_POST['vip_require_offline']??'1','VIP online policy');
            backend()->config()->save('giftcode',['active'=>$active,'vip_require_offline'=>$vipOffline]);$giftActive=$active;$giftVipOffline=$vipOffline;message('success','Gift redemption settings saved.');
        }
    }
    $gifts=$giftAdmin->catalog();$choices=[''=>'No currency reward']+$giftAdmin->choices();
    echo '<form method="post" class="card admin-config-card"><div class="card-body">'.csrf_field().'<h2>Redemption availability</h2>'.admincfg_field('active','Gift redemption','',admincfg_select('active',['1'=>'Enabled','0'=>'Disabled'],$giftActive?'1':'0',false)).admincfg_field('vip_require_offline','VIP rewards while online','Zen and character currency rewards always require disconnection. Account currencies follow Credits Configurations.',admincfg_select('vip_require_offline',['1'=>'Require disconnection','0'=>'Allow while online'],$giftVipOffline?'1':'0',false)).'<button class="btn btn-primary" name="save_gift_status" value="1">Save</button></div></form>';
    echo '<form method="post" class="card admin-config-card"><div class="card-body">'.csrf_field().'<h2>Create a gift code</h2><div class="admin-config-grid">';
    foreach([
      ['title','Gift title','text',['maxlength'=>80,'required'=>true],''],['code','Custom code (leave blank to generate)','text',['minlength'=>8,'maxlength'=>64,'autocomplete'=>'off'],''],
      ['max_uses','Maximum total redemptions','number',['min'=>1,'max'=>1000000,'required'=>true],1],['starts_at','Available from (UTC)','datetime-local',[],''],['expires_at','Expires (UTC)','datetime-local',[], ''],
      ['currency_amount','Currency amount','number',['min'=>0,'max'=>2000000000],0],['zen','Zen reward','number',['min'=>0,'max'=>2000000000],0],
      ['vip_level','VIP tier','select',$vipChoices,array_key_first($vipChoices)],['vip_days','VIP days (0 to omit)','number',['min'=>0,'max'=>3650],0]
    ] as $field)echo admincfg_field($field[0],$field[1],$field[0]==='currency_amount'?'Only used when a currency reward is selected.': '',$field[2]==='select'?admincfg_select($field[0],$field[3],$field[4],false):admincfg_input($field[0],$field[4],$field[2],$field[3]));
    echo admincfg_field('currency','Currency reward','Uses Credits Configurations.',admincfg_select('currency',$choices,'',false));
    echo '</div><p>VIP extends the same active tier. A different active tier must expire first. Rewards cannot be edited after creation.</p><button class="btn btn-primary" name="create_gift" value="1">Create code</button></div></form>';
    echo '<section class="card admin-config-card"><div class="card-body"><h2>Latest codes</h2><div class="table-responsive"><table class="table"><thead><tr><th>Gift</th><th>Rewards</th><th>Redemptions</th><th>Dates (UTC)</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
    foreach($gifts as $gift){
        $descriptions=[];foreach(json_decode($gift['rewards'],true,64,JSON_THROW_ON_ERROR) as $reward)$descriptions[]=$reward['type']==='vip'?'VIP '.$reward['level'].' · '.$reward['days'].' days':number_format($reward['amount']).' '.($reward['title']??'Zen');
        echo '<tr><td>'.admincp_e($gift['title']).'<small> #'.(int)$gift['id'].'</small></td><td>'.admincp_e(implode(' + ',$descriptions)).'</td><td>'.(int)$gift['used_count'].' / '.(int)$gift['max_uses'].'</td><td>'.admincp_e($gift['starts_at']??'Immediately').'<br>'.admincp_e($gift['expires_at']??'No expiry').'</td><td>'.((int)$gift['enabled']?'Enabled':'Disabled').'</td><td><form method="post">'.csrf_field().'<input type="hidden" name="code_id" value="'.(int)$gift['id'].'"><input type="hidden" name="enabled" value="'.((int)$gift['enabled']?'0':'1').'"><button class="btn btn-sm btn-outline-secondary" name="toggle_gift" value="1">'.((int)$gift['enabled']?'Disable':'Enable').'</button></form><a href="'.admincp_e(admincp_base('giftcodes').'&history='.(int)$gift['id']).'">Redemption history</a>';
        echo '<details class="mt-2"><summary class="text-danger">Delete code</summary><form method="post">'.csrf_field().'<input type="hidden" name="code_id" value="'.(int)$gift['id'].'"><input type="hidden" name="confirm_delete" value="1"><p>Delete this code and its redemption history permanently? Delivered rewards will remain.</p><button class="btn btn-sm btn-danger" name="delete_gift" value="1">Confirm deletion</button></form></details></td></tr>';
    }
    echo '</tbody></table></div></div></section>';
    if(isset($_GET['history'])){
        $id=admincfg_integer($_GET['history'],'Gift ID',1,2147483647);$history=$giftAdmin->codeHistory($id);
        echo '<section class="card admin-config-card"><div class="card-body"><h2>Redemptions for code #'.$id.'</h2><div class="table-responsive"><table class="table"><thead><tr><th>Account</th><th>Character</th><th>Redeemed (UTC)</th></tr></thead><tbody>';
        foreach($history as $entry)echo '<tr><td>'.admincp_e($entry['account_id']).'</td><td>'.admincp_e($entry['character_name']??'Account only').'</td><td>'.admincp_e($entry['redeemed_at']).'</td></tr>';
        echo '</tbody></table></div></div></section>';
    }
}catch(Throwable $error){message('error',admincp_e($error instanceof DomainException?$error->getMessage():'Gift code management is unavailable.'));}
