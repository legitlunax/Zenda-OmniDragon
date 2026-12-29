<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Commerce\VipConfiguration;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;

/** SDK-owned composition. Mapping resolution stays in UniversalDataAccess.
 * Gateway construction performs no config reads, connection resolution or probes.
 */
final class MappedOverviewReads implements OverviewCountsInterface, OverviewDirectoryInterface
{
    private ConnectionProvider $connections;
    private Repository $config;
    private $dataFactory;

    public function __construct(ConnectionProvider $connections, Repository $config, callable $dataFactory)
    {
        $this->connections=$connections;
        $this->config=$config;
        $this->dataFactory=$dataFactory;
    }

    private function data(): UniversalDataAccess
    {
        $data=($this->dataFactory)();
        if(!$data instanceof UniversalDataAccess)throw new \LogicException('Invalid Overview mapping authority.');
        return $data;
    }

    private function account(UniversalDataAccess $data, bool $directory=false): array
    {
        return $data->readDescriptor('account','_TBL_MI_','MEMB_INFO','Me_MuOnline',
            $directory?['username'=>['_CLMN_USERNM_','memb___id'],'email'=>['_CLMN_EMAIL_','mail_addr'],
                'block_code'=>['_CLMN_BLOCCODE_','bloc_code']]:[],
            $directory?['member_guid'=>['_CLMN_MEMBID_','memb_guid']]:[]);
    }

    private function status(UniversalDataAccess $data, bool $directory=false): array
    {
        return $data->readDescriptor('online_status','_TBL_MS_','MEMB_STAT','Me_MuOnline',
            $directory?['account_id'=>['_CLMN_MS_MEMBID_','memb___id']]:['connect_stat'=>['_CLMN_CONNSTAT_','ConnectStat']]);
    }

    /** Optional VIP uses the existing configured mapping, never a guessed semantic VIP domain. */
    private function vip($account, array $ownerColumns=[]): ?array
    {
        try{
            $mapping=VipConfiguration::resolve($this->config->xml('vipshop')??[],$this->config->json('vip',[]));
            [$schema,$table]=VipConfiguration::tableParts($mapping['vip_table']);
            $vip=['table'=>$this->connections->qualifiedTable($mapping['vip_database'],$table,$schema),
                'owner'=>VipConfiguration::identifier($mapping['vip_id_col']),
                'level'=>VipConfiguration::identifier($mapping['vip_level_col']),
                'expires'=>VipConfiguration::identifier($mapping['vip_expire_col']),
                'username_owner'=>$mapping['vip_user_id']==='username'];
            if($ownerColumns){
                $owner=$ownerColumns[$vip['username_owner']?'username':'member_guid']??null;
                if($owner===null)return null;
                $vip['account_owner']=$owner;
            }
            return $this->probe($account,'SELECT TOP 0 '.$vip['owner'].','.$vip['level'].','.$vip['expires'].' FROM '.$vip['table'])?$vip:null;
        }catch(\Throwable $error){return null;}
    }

    private function probe($connection, string $sql): bool
    {
        try{
            $statement=$connection->query($sql);
            if($statement===false)return false;
            if(is_object($statement)&&method_exists($statement,'closeCursor'))$statement->closeCursor();
            return true;
        }catch(\Throwable $error){return false;}
    }

    public function counts(): array
    {
        $results=[];
        foreach(['accounts','characters','guilds','online','vip','banned','tasks'] as $id){
            $results[$id]=['state'=>'unavailable','value'=>null];
            try{
                $data=$this->data();
                $where='';
                if($id==='accounts'||$id==='vip')$descriptor=$this->account($data);
                elseif($id==='banned'){
                    $descriptor=$data->readDescriptor('account','_TBL_MI_','MEMB_INFO','Me_MuOnline',['block_code'=>['_CLMN_BLOCCODE_','bloc_code']]);
                    $where=' WHERE '.$descriptor['columns']['block_code'].' = 1';
                }elseif($id==='online'){
                    $descriptor=$this->status($data);
                    $where=' WHERE '.$descriptor['columns']['connect_stat'].' = 1';
                }elseif($id==='characters')$descriptor=$data->readDescriptor('character','_TBL_CHR_','Character','MuOnline',[]);
                elseif($id==='guilds')$descriptor=$data->readDescriptor('guild','_TBL_GUILD_','Guild','MuOnline',[]);
                else{
                    // Website tasks have no semantic domain yet. Reuse their existing mapping key.
                    $table=$data->mapping()['constants']['ZendaWeb_CRON']??(defined('ZendaWeb_CRON')?constant('ZendaWeb_CRON'):null);
                    if($table===null){$results[$id]['state']='unsupported';continue;}
                    $descriptor=['connection'=>'ZendaWeb','table'=>$this->connections->qualifiedTable('ZendaWeb',$table)];
                }
                $connection=$this->connections->get($descriptor['connection']);
                if($id==='vip'){
                    $vip=$this->vip($connection);
                    if($vip===null)continue; // Failed probe is not proof of missing schema.
                    $descriptor['table']=$vip['table'];
                    $where=' WHERE '.$vip['level'].' > 0 AND '.$vip['expires'].' > GETDATE()';
                }
                $row=$connection->query_fetch_single('SELECT COUNT(*) as result FROM '.$descriptor['table'].$where);
                $value=is_array($row)?($row['result']??null):null;
                if(!is_int($value)&&!(is_string($value)&&preg_match('/\A\d+\z/D',$value)))continue;
                $value=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
                if($value!==false)$results[$id]=['state'=>'available','value'=>$value];
            }catch(\Throwable $error){ /* Per-metric failure; no SQL or driver text. */ }
        }
        return $results;
    }

    /** SDK-owned directory statement. No transitional reader or second authority remains. */
    private function directorySql(array $tables, array $columns, bool $hasGuid, bool $hasConnection, ?array $vip): string
    {
        $guid=$hasGuid?'m.'.$columns['guid'].' AS memb_guid':'NULL AS memb_guid';
        $order=$hasGuid?'m.'.$columns['guid'].' DESC':'m.'.$columns['username'].' ASC';
        $lastConnection=$hasConnection?'s.[ConnectTM]':'NULL';
        $vipSelect=$vip===null?'NULL AS AccountLevel, NULL AS AccountExpireDate':
            'v.'.$vip['level'].' AS AccountLevel, v.'.$vip['expires'].' AS AccountExpireDate';
        $vipJoin='';
        if($vip!==null){
            $collation=$vip['username_owner']?' COLLATE DATABASE_DEFAULT':'';
            $vipJoin=' LEFT JOIN '.$vip['table'].' v ON v.'.$vip['owner'].$collation.' = m.'.$vip['account_owner'].$collation;
        }
        return 'SELECT TOP 12 '.$guid.', m.'.$columns['username'].' AS memb___id, m.'.$columns['email'].' AS mail_addr, m.'.$columns['blocked'].' AS bloc_code, '.$lastConnection.' AS LastConnection, '.$vipSelect.
            ' FROM '.$tables['accounts'].' m LEFT JOIN '.$tables['status'].' s ON s.'.$columns['status_username'].' COLLATE DATABASE_DEFAULT = m.'.$columns['username'].' COLLATE DATABASE_DEFAULT'.$vipJoin.' ORDER BY '.$order;
    }

    /** Bounded seven-field projection. Malformed driver rows fail closed without partial rows. */
    private function projectRows(array $rows): ?array
    {
        $projection=[];
        foreach(array_slice($rows,0,12) as $row){
            if(!is_array($row))return null;
            $record=[];
            foreach(['memb_guid','memb___id','mail_addr','bloc_code','LastConnection','AccountLevel','AccountExpireDate'] as $field){
                $value=$row[$field]??null;
                if($value!==null&&!is_scalar($value))return null;
                if($field==='memb_guid'&&$value!==null&&!is_int($value)&&!is_string($value))return null;
                $record[$field]=$value;
            }
            $projection[]=$record;
        }
        return $projection;
    }

    public function directory(): array
    {
        $failure=['state'=>'unavailable','order'=>'name_asc','vip'=>'unverified','connection'=>'unverified','rows'=>[]];
        try{
            $data=$this->data();$account=$this->account($data,true);$status=$this->status($data,true);
            $connection=$this->connections->get($account['connection']);
            $columns=['guid'=>$account['columns']['member_guid']??'[memb_guid]',
                'username'=>$account['columns']['username'],'email'=>$account['columns']['email'],
                'blocked'=>$account['columns']['block_code'],'status_username'=>$status['columns']['account_id']];
            $guid=isset($account['columns']['member_guid'])&&$data->capabilities()->has('account_guid',true)
                &&$this->probe($connection,'SELECT TOP 0 '.$columns['guid'].' FROM '.$account['table']);
            $hasConnection=$this->probe($connection,'SELECT TOP 0 [ConnectTM] FROM '.$status['table']);
            $vip=$this->vip($connection,$account['columns']);
            $result=['state'=>'unavailable','order'=>$guid?'guid_desc':'name_asc',
                'vip'=>$vip===null?'unverified':'available','connection'=>$hasConnection?'available':'unverified','rows'=>[]];
            try{
                $rows=$connection->query_fetch($this->directorySql(
                    ['accounts'=>$account['table'],'status'=>$status['table']],
                    $columns,$guid,$hasConnection,$vip));
                if(!is_array($rows))return $result;
                $projection=$this->projectRows($rows);
                if($projection===null)return $result;
                $result['state']='available';
                $result['rows']=$projection;
            }catch(\Throwable $error){
                // No driver text, SQL, credentials or partial private rows escape failures.
            }
            return $result;
        }catch(\Throwable $error){return $failure;}
    }
}