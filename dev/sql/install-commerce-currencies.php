<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/bootstrap.php';

use WebEngine\Backend\Commerce\CreditCurrencies;

try {
    $repository=backend()->config();
    $settings=$repository->legacy();
    $shop=$repository->json('vipshop');
    $community=$repository->json('voteshop');
    $db=backend()->connections()->get('Me_MuOnline');
    $currencies=new CreditCurrencies($db,$settings,'Me_MuOnline');
    // Configuration backups contain credentials and stay outside the webroot.
    $backup=dirname($root).'/webengine-config-backups/commerce-currencies-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3));
    if(!mkdir($backup,0700,true))throw new RuntimeException('Could not create the configuration backup.');
    foreach(['vipshop','voteshop'] as $name)if(!copy($root.'/includes/config/'.$name.'.json',$backup.'/'.$name.'.json'))throw new RuntimeException('Could not back up the store configuration.');

    $references=$db->transaction(function($db)use($currencies,$settings,$shop,$community):array {
        $history=file_get_contents(__DIR__.'/10 - WEBENGINE COMMUNITY CURRENCIES.sql');
        if($history===false)throw new RuntimeException('Community currency history schema is unavailable.');
        $db->executeOrFail($history);
        $logSchema=file_get_contents(__DIR__.'/11 - WEBENGINE COMMERCE CURRENCIES.sql');
        if($logSchema===false)throw new RuntimeException('Currency log schema is unavailable.');
        $db->executeOrFail($logSchema);
        $catalog=$currencies->catalog(false);
        $configTable=$currencies->qualifiedTable('Me_MuOnline','ZendaWeb_CREDITS_CONFIG');
        $normalize=static function(string $value):string{return strtolower(str_replace(['[',']'],'',$value));};
        $ensure=function(string $title,string $database,string $table,string $column,string $owner,string $type)use($db,$currencies,$configTable,&$catalog,$normalize):string{
            $matches=[];
            foreach($catalog as $id=>$row){
                $existingTable=$normalize($row['config_table']);if(strpos($existingTable,'.')===false)$existingTable='dbo.'.$existingTable;
                $desiredTable=$normalize($table);if(strpos($desiredTable,'.')===false)$desiredTable='dbo.'.$desiredTable;
                if($row['config_database']===$database&&$existingTable===$desiredTable&&$normalize($row['config_credits_col'])===$normalize($column)&&$normalize($row['config_user_col'])===$normalize($owner)&&$row['config_user_col_id']===$type)$matches[]=(int)$id;
            }
            if(count($matches)>1)throw new RuntimeException('Multiple currency definitions match an existing balance. Choose a unique mapping before installing.');
            if($matches)return CreditCurrencies::reference($matches[0]);
            // Validate the existing destination before registering it; no player rows change.
            foreach([$column,$owner] as $identifier)if(!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D',$identifier))throw new RuntimeException('An existing currency identifier is invalid.');
            $db->fetchAllOrFail('SELECT TOP 0 ['.$column.'],['.$owner.'] FROM '.$currencies->qualifiedTable($database,$table));
            $db->executeOrFail('INSERT INTO '.$configTable.' (config_title,config_database,config_table,config_credits_col,config_user_col,config_user_col_id,config_checkonline,config_display) VALUES (?,?,?,?,?,?,0,0)',[$title,$database,$table,$column,$owner,$type]);
            $row=$db->fetchOneOrFail('SELECT TOP 1 * FROM '.$configTable.' WHERE config_database=? AND config_table=? AND config_credits_col=? AND config_user_col=? AND config_user_col_id=? ORDER BY config_id DESC',[$database,$table,$column,$owner,$type]);
            if($row===null)throw new RuntimeException('Could not confirm the registered currency.');
            $catalog[(int)$row['config_id']]=$row;
            return CreditCurrencies::reference((int)$row['config_id']);
        };
        $needed=[];
        foreach(array_merge($shop['coins']??[],$community['coin_rewards']??[]) as $pack){
            $type=$pack['credit_type']??'';
            if(in_array($type,['wcoinc','wcoinp','goblinpoint','ruud'],true))$needed[$type]=true;
        }
        $orders=$currencies->qualifiedTable('MuOnline','ZendaWeb_VIPSHOP_ORDERS');
        $redemptions=$currencies->qualifiedTable('Me_MuOnline','ZendaWeb_VOTESHOP_REDEMPTIONS');
        foreach([$orders,$redemptions] as $table){
            foreach($db->fetchAllOrFail('SELECT DISTINCT credits_type FROM '.$table.' WHERE credits_type IS NOT NULL') as $row){
                if(in_array($row['credits_type'],['wcoinc','wcoinp','goblinpoint','ruud'],true))$needed[$row['credits_type']]=true;
            }
        }
        $columns=['wcoinc'=>'WCoinC','wcoinp'=>'WCoinP','goblinpoint'=>'GoblinPoint','ruud'=>'Ruud'];
        $names=['wcoinc'=>'WCoinC','wcoinp'=>'HuntPoints','goblinpoint'=>'GoblinPoint','ruud'=>'Ruud'];
        $references=[];
        foreach(array_keys($needed) as $type){
            $references[$type]=$ensure($names[$type],'MuOnline',(string)($shop['cashshop_table']??'CashShopData'),(string)($shop['cashshop_coin_col_'.$type]??$columns[$type]),(string)($shop['cashshop_id_col']??'AccountID'),'username');
        }
        $references['points']=$ensure((string)($community['points_name']??'Vote Points'),'Me_MuOnline','ZendaWeb_VOTESHOP_POINTS','points','user_id','userid');
        foreach(['ZendaWeb_VOTESHOP_VOTE_LOG','ZendaWeb_VOTESHOP_REDEMPTIONS','ZendaWeb_SOCIAL_SHARES','ZendaWeb_DISCORD_LINKS'] as $table){
            $db->executeOrFail('UPDATE '.$currencies->qualifiedTable('Me_MuOnline',$table).' SET credit_reference=? WHERE credit_reference IS NULL',[$references['points']]);
        }
        // Preserve destinations for existing purchases before legacy shop mappings can change.
        // Amounts, delivery status, payment evidence and balances remain untouched.
        foreach($references as $type=>$reference){
            if($type==='points')continue;
            foreach([$orders,$redemptions] as $table)$db->executeOrFail('UPDATE '.$table.' SET credits_type=? WHERE credits_type=?',[$reference,$type]);
        }
        return $references;
    });
    $rewrite=static function(array $packs)use($references):array{
        foreach($packs as &$pack)if(is_array($pack)&&isset($references[$pack['credit_type']??'']))$pack['credit_type']=$references[$pack['credit_type']];
        unset($pack);return $packs;
    };
    $repository->update('vipshop',static function(array $cfg)use($rewrite):array{
        $cfg['coins']=$rewrite($cfg['coins']??[]);
        $cfg['credit_currencies_version']=1;
        return $cfg;
    });
    $repository->update('voteshop',static function(array $cfg)use($rewrite,$references):array{
        $cfg['coin_rewards']=$rewrite($cfg['coin_rewards']??[]);
        if(empty($cfg['credit_currencies_version'])&&empty($cfg['points_credit_config']))$cfg['points_credit_config']=$references['points'];
        $cfg['credit_currencies_version']=1;
        return $cfg;
    });
    echo 'Store and Community Rewards connected to Credits Configurations.'.PHP_EOL;
    echo 'Existing Zenda Points and game balances were preserved; saved purchases retain their original destinations.'.PHP_EOL;
    echo 'Configuration backup: '.$backup.PHP_EOL;
    foreach($references as $type=>$reference)echo $type.': '.$reference.PHP_EOL;
}catch(Throwable $error){
    fwrite(STDERR,'Currency installation failed: '.$error->getMessage().PHP_EOL);
    exit(1);
}
