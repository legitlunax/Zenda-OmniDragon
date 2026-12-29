<?php
/** Typed validation for the legacy module configuration forms. */
if(!defined('access'))exit;
require_once __DIR__.'/actions.php';
require_once __DIR__.'/configuration.php';

function admincp_module_schema(string $module): array
{
    $fields=[
        'addstats'=>['active','zen_cost','credit_config','credit_cost','required_level','required_master_level','max_stats','minimum_limit'],
        'buyzen'=>['active','max_zen','exchange_ratio','credit_config','increment_rate'],
        'clearpk'=>['active','zen_cost','credit_config','credit_cost'],
        'clearskilltree'=>['active','zen_cost','credit_config','credit_cost','required_level','required_master_level'],
        'contact'=>['active','subject','sendto'],
        'downloads'=>['active','show_client_downloads','show_patch_downloads','show_tool_downloads','show_apk_downloads'],
        'email'=>['active','send_from','send_name','smtp_active','smtp_host','smtp_port','smtp_user','smtp_pass'],
        'forgotpassword'=>['active','recovery_request_timeout','legacy_recovery_code'],
        'login'=>['active','enable_session_timeout','session_timeout','max_login_attempts','failed_login_timeout'],
        'myaccount'=>['active','show_vip','show_vip_expiry','show_credits',null,null,null,null,'show_last_connection','show_online_status','show_account_status'],
        'myemail'=>['active','require_verification'],
        'mypassword'=>['active','change_password_email_verification','change_password_request_timeout'],
        'newrankings'=>['active','default_ranking'],
        'news'=>['active','news_expanded','news_list_limit',null,null,'news_short','news_short_char_limit'],
        'profiles'=>['active','stats','online','inventario'],
        'register'=>['active','register_enable_recaptcha','register_recaptcha_site_key','register_recaptcha_secret_key','verify_email','send_welcome_email','verification_timelimit','automatic_login'],
        'reset'=>['active','zen_cost','credit_config','credit_cost','required_level','maximum_resets','keep_stats','points_reward','multiply_points_by_resets','clear_inventory','revert_class_evolution','credit_reward','credit_reward_config'],
        'resetstats'=>['active','zen_cost','credit_config','credit_cost'],
        'unstick'=>['active','zen_cost','credit_config','credit_cost'],
        'vote'=>['active','vote_save_logs','credit_config'],
        'marketchar'=>['active','comission','comission_porc','moneda','precio_min','tabla_moneda','precio_level','precio_reset','precio_mreset','moneda_v'],
        'castlesiege'=>['active','hide_idle','live_data','show_castle_owner','show_castle_owner_alliance','show_battle_countdown','show_castle_information','show_current_stage','show_next_stage','show_battle_duration','show_registered_guilds','show_schedule','schedule_date_format','show_widget']
    ];
    if(!isset($fields[$module]))throw new DomainException('Unknown module configuration.');
    $booleans=['active','smtp_active','register_enable_recaptcha','verify_email','send_welcome_email','automatic_login','enable_session_timeout','show_client_downloads','show_patch_downloads','show_tool_downloads','require_verification','change_password_email_verification','legacy_recovery_code','news_short','stats','online','inventario','keep_stats','multiply_points_by_resets','clear_inventory','revert_class_evolution','vote_save_logs','comission'];
    $texts=['subject','send_name','smtp_host','smtp_user','register_recaptcha_site_key','default_ranking','schedule_date_format','moneda_v'];
    $schema=[];
    foreach($fields[$module] as $index=>$field){
        if($field===null)continue;$type=in_array($field,$booleans,true)||strpos($field,'show_')===0||in_array($field,['hide_idle','live_data'],true)?'bool':(in_array($field,$texts,true)?'text':'int');
        if(in_array($field,['send_from','sendto'],true))$type='email';
        if(in_array($field,['smtp_pass','register_recaptcha_secret_key'],true))$type='secret';
        if(in_array($field,['moneda','tabla_moneda'],true))$type='identifier';
        if(in_array($field,['credit_config','credit_reward_config'],true))$type='credit';
        $schema['setting_'.($index+1)]=['key'=>$field,'type'=>$type];
    }
    if($module==='login')$schema['persistent_session_days']=['key'=>'persistent_session_days','type'=>'int'];
    return $schema;
}

function admincp_validate_module_post(string $module,array $input,array $current=[]): array
{
    $schema=admincp_module_schema($module);
    foreach($schema as $name=>$field){
        $key=$field['key'];$label=ucwords(str_replace('_',' ',$key));$value=$input[$name]??null;
        if($name==='persistent_session_days'&&$value===null)$value=$current[$key]??365;
        switch($field['type']){
            case 'bool':$input[$name]=admincfg_bool($value,$label)?'1':'0';break;
            case 'secret':
                $clear=admincfg_choice($input[$name.'_clear']??'0','Clear saved '.$label,['0','1']);
                $input[$name]=$clear==='1'?'':admincfg_secret($value??'',$current[$key]??'',$label);
                break;
            case 'email':
                $input[$name]=admincfg_text($value,$label,254,false);
                if($input[$name]!==''&&!filter_var($input[$name],FILTER_VALIDATE_EMAIL))throw new DomainException('Enter a valid email address for '.$label.'.');
                break;
            case 'identifier':$input[$name]=admincp_sql_identifier($value,$label,$key==='tabla_moneda');break;
            case 'text':
                $input[$name]=admincfg_text($value,$label,500,!in_array($key,['smtp_host','smtp_user','register_recaptcha_site_key','default_ranking'],true));
                if($key==='default_ranking'&&$input[$name]!==''&&!preg_match('/\A[a-zA-Z0-9_-]+\z/',$input[$name]))throw new DomainException('Select a valid default ranking.');
                break;
            default:
                $min=in_array($key,['max_stats','minimum_limit','max_login_attempts','change_password_request_timeout','recovery_request_timeout','verification_timelimit','exchange_ratio','increment_rate'],true)?1:0;$max=2100000000;
                if($key==='smtp_port'){$min=1;$max=65535;}
                if($key==='session_timeout'){$min=3600;$max=31536000;}
                if($key==='persistent_session_days')$max=365;
                if($key==='dayend'){$min=0;$max=6;}
                if(strpos($key,'bonus')!==false)$max=10000;
                if($key==='comission_porc')$max=100;
                $input[$name]=(string)admincfg_integer($value,$label,$min,$max);
                if($field['type']==='credit'&&$input[$name]!=='0'){
                    $choices=backend()->omniversalSdk()->playerCurrencyDirectory()->configurations();$valid=false;
                    foreach($choices as $choice)if((string)$choice['config_id']===$input[$name])$valid=true;
                    if(!$valid&&(string)($current[$key]??'')!==$input[$name])throw new DomainException('Select an existing credit configuration.');
                }
        }
    }
    if($module==='castlesiege'){
        foreach(['setting_stage_startday','setting_stage_endday'] as $name){
            if(!is_array($input[$name]??null))throw new DomainException('Complete the Castle Siege schedule.');
            foreach($input[$name] as &$value)$value=admincfg_choice($value,'Schedule weekday',['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday']);unset($value);
        }
        foreach(['setting_stage_starttime','setting_stage_endtime'] as $name){
            if(!is_array($input[$name]??null))throw new DomainException('Complete the Castle Siege schedule.');
            foreach($input[$name] as &$value)if(!is_string($value)||!preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/',$value))throw new DomainException('Enter schedule times as HH:MM.');unset($value);
        }
    }
    return $input;
}

function admincp_sql_identifier($value,string $label,bool $qualified=false): string
{
    $text=admincfg_text($value,$label,255);
    $part='(?:[A-Za-z_][A-Za-z0-9_]{0,127}|\[[A-Za-z_][A-Za-z0-9_]{0,127}\])';
    if(!preg_match('/\A'.$part.($qualified?'(?:\.'.$part.')?':'').'\z/',$text))throw new DomainException($label.' must be a database identifier, without SQL commands.');
    return $text;
}

function admincp_credit_select(string $name,$current): string
{
    $choices=['0'=>'None — no credit charge or reward'];$rows=backend()->omniversalSdk()->playerCurrencyDirectory()->configurations();
    foreach($rows as $row)$choices[(string)$row['config_id']]=(string)$row['config_title'].' (ID '.(int)$row['config_id'].')';
    return admincfg_select($name,$choices,$current,true);
}

function admincp_config_number($value,string $label,float $min=0,float $max=2100000000): float
{
    $values=admincfg_validate(['value'=>['type'=>'number','label'=>$label,'min'=>$min,'max'=>$max]],['value'=>$value]);
    return (float)$values['value'];
}

function admincp_config_durations($value,array $existing): array
{
    $text=admincfg_text($value,'VIP durations',1000,false);if($text==='')return $existing;
    $days=[];foreach(explode(',',$text) as $day)$days[]=admincfg_integer(trim($day),'VIP duration',1,36500);
    return array_values(array_unique($days));
}

function admincp_config_secret(array &$configuration,string $key,string $field): void
{
    $clear=admincfg_choice($_POST[$field.'_clear']??'0','Clear saved credential',['0','1']);
    $replacement=$_POST[$field]??'';
    if(!is_string($replacement)||preg_match('/[\r\n\x00]/',$replacement))throw new DomainException('Payment credentials must be a single line.');
    $configuration[$key]=$clear==='1'?'':admincfg_secret($replacement,$configuration[$key]??'','Payment credential',4096);
}

function admincp_database_catalog(): array
{
    $result=[];
    foreach(['MuOnline','Me_MuOnline'] as $alias){
        $tables=[];
        try{
            $tables=backend()->omniversalSdk()->schemaCatalog()->tables($alias);
        }catch(Throwable $error){/* Saved mappings and explicit advanced identifiers remain available. */}
        // Administration hints only: these choices are not discovered schema or readiness proof.
        if(!$tables)$tables=['CashShopData'=>['AccountID'=>'Account ID','WCoinC'=>'WCoinC','WCoinP'=>'HuntPoints','GoblinPoint'=>'Goblin Points'],'GameShop_Data'=>['AccountID'=>'Account ID','WCoinC'=>'WCoinC','WCoinP'=>'HuntPoints','GoblinPoint'=>'Goblin Points'],'Character'=>['Name'=>'Character name','AccountID'=>'Account ID','Money'=>'Zen','Ruud'=>'Ruud'],'MEMB_INFO'=>['memb___id'=>'Account name','memb_guid'=>'Account ID','mail_addr'=>'Email','MemberPoints'=>'Member points']];
        $result[$alias]=$tables;
    }
    return $result;
}
