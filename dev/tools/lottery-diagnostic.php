<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Metadata/configuration only. Does not read players, draw lotteries or issue rewards. */
$root=dirname(__DIR__,2);$kernel=require $root.'/includes/backend/bootstrap.php';require $root.'/includes/config/webengine.tables.php';
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Commerce\VipConfiguration;
use WebEngine\Backend\Character\ServiceRepository;
try{
    $config=$kernel->config()->legacy();$kernel->serverModes()->load(strtolower($config['server_files']));
    $service=$kernel->services()->get('account.lottery');if(!$service->installed())throw new RuntimeException('Lottery schema missing.');
    $db=$kernel->connections()->get('MuOnline');$wallet=new CreditCurrencies($db,$config);$mapping=new ServiceRepository($db,$wallet);
    foreach(['ZendaWeb_LOTTERIES'=>['id','creation_key','title','description','admin_message','vip_levels','min_level','min_resets','min_grand_resets','max_participants','end_mode','duration_seconds','ends_at','claim_seconds','prizes','state','enabled','created_at','created_by','ended_at','deleted_at'],
        'ZendaWeb_LOTTERY_ENTRIES'=>['lottery_id','account_id','character_name','joined_at'],
        'ZendaWeb_LOTTERY_AWARDS'=>['id','lottery_id','account_id','place','prize_label','rewards','admin_message','created_at','expires_at','claimed_at','character_name'],
        'ZendaWeb_LOTTERY_AUDIT'=>['id','lottery_id','actor','event','details','created_at']] as $table=>$columns)$db->fetchAllOrFail('SELECT TOP 0 '.implode(',',$columns).' FROM '.$wallet->qualifiedTable('MuOnline',$table));
    echo "Lottery schema and backend service: ready.\n";
    $fields=[];foreach([['_CLMN_CHR_NAME_','Name'],['_CLMN_CHR_ACCID_','AccountID'],['_CLMN_CHR_LVL_','cLevel'],['_CLMN_CHR_RSTS_','ResetCount'],['_CLMN_CHR_GRSTS_','MasterResetCount'],['_CLMN_CHR_BLOCK_','CtlCode']] as $field)$fields[]=ServiceRepository::id(ServiceRepository::mapping($field[0],$field[1]));
    $db->fetchAllOrFail('SELECT TOP 0 '.implode(',',$fields).' FROM '.$mapping->table(ServiceRepository::mapping('_TBL_CHR_','Character')));
    $db->fetchAllOrFail('SELECT TOP 0 '.ServiceRepository::id(ServiceRepository::mapping('_CLMN_MEMBID_','memb_guid')).','.ServiceRepository::id(ServiceRepository::mapping('_CLMN_USERNM_','memb___id')).','.ServiceRepository::id(ServiceRepository::mapping('_CLMN_BLOCCODE_','bloc_code')).' FROM '.$mapping->table(ServiceRepository::mapping('_TBL_MI_','MEMB_INFO'),true));
    $db->fetchAllOrFail('SELECT TOP 0 '.ServiceRepository::id(ServiceRepository::mapping('_CLMN_CONNSTAT_','ConnectStat')).','.ServiceRepository::id(ServiceRepository::mapping('_CLMN_MS_MEMBID_','memb___id')).' FROM '.$mapping->table(ServiceRepository::mapping('_TBL_MS_','MEMB_STAT'),true));
    echo "Account, status and character eligibility mappings: ready.\n";
    $vip=VipConfiguration::resolve($kernel->config()->json('vipshop',[]),$kernel->config()->json('vip',[]));
    $db->fetchAllOrFail('SELECT TOP 0 '.implode(',',array_map([VipConfiguration::class,'identifier'],[$vip['vip_id_col'],$vip['vip_level_col'],$vip['vip_expire_col']])).' FROM '.$wallet->qualifiedTable($vip['vip_database'],$vip['vip_table']));echo "VIP reward mapping: ready.\n";
    foreach($service->choices() as $reference=>$title){$wallet->inspect($reference);echo 'Configured lottery currency: '.preg_replace('/[\x00-\x1f\x7f]/','',(string)$title).' ('.$reference.").\n";}
    $tasks=$kernel->connections()->get('Me_MuOnline');$task=$tasks->fetchOneOrFail('SELECT cron_status,cron_run_time FROM '.ZendaWeb_CRON.' WHERE CAST(cron_file_run AS VARCHAR(260))=?',['lottery.php']);
    if(!$task||(int)$task['cron_status']!==1)throw new RuntimeException('Lottery automatic task is not enabled.');echo 'Automatic task: enabled, interval '.(int)$task['cron_run_time']." seconds.\n";
}catch(Throwable $error){fwrite(STDERR,"Lottery diagnostic failed. Check installed mappings, schema, currency definitions and backend diagnostic reference.\n");exit(1);}
