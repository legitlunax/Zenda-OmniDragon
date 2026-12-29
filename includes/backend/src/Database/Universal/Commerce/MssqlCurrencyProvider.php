<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\CurrencyProviderInterface;
final class MssqlCurrencyProvider implements CurrencyProviderInterface
{
    private AbstractMssqlAdapter $adapter;
    public function __construct(AbstractMssqlAdapter $adapter){$this->adapter=$adapter;}
    public function definitions():array{return $this->adapter->mapping()['currencies'];}
    private function definition(string $code):array
    {
        $map=$this->definitions()[$code]??null;
        if(!$map||!$map['active'])throw new \DomainException('This commerce currency is unavailable.');
        if(!empty($map['credit_config'])&&class_exists('\\WebEngine\\Backend\\Commerce\\CreditCurrencies')){
            try{
                $cc=new \WebEngine\Backend\Commerce\CreditCurrencies(null,$this->adapter->mapping()['legacy']??null);
                $bRow=$cc->resolve($map['credit_config']);
                if(is_array($bRow)){
                    $dbLogical=strcasecmp((string)$bRow['config_database'],'Me_MuOnline')===0?'account':'game';
                    $tbl=(string)$bRow['config_table'];
                    $schema='dbo';
                    if(strpos($tbl,'.')!==false)[$schema,$tbl]=explode('.',$tbl,2);
                    $map['database']=$dbLogical;
                    $map['schema']=$schema;
                    $map['table']=$tbl;
                    $map['key']=(string)$bRow['config_user_col'];
                    $map['column']=(string)$bRow['config_credits_col'];
                    $map['owner']=strtolower((string)($bRow['config_user_col_id']??'username'))==='character'?'character':'account';
                    $map['user_col_id']=strtolower((string)($bRow['config_user_col_id']??'username'));
                }
            }catch(\Throwable $e){}
        }
        return $map;
    }
    private function owner(array $map,string $account,?string $character,bool $lock):string
    {
        $this->adapter->accounts()->assertUsable($account,$lock);
        if($map['owner']==='account'){
            if(($map['user_col_id']??'username')==='userid'){
                $accRow=$this->adapter->accounts()->find($account,$lock);
                if(isset($accRow['id']))return (string)$accRow['id'];
            }
            return $account;
        }
        if($character===null)throw new \DomainException('A character is required for this commerce currency.');
        $row=$this->adapter->characters()->find($account,$character,$lock);
        if($row===null||!in_array($row['blocked']??null,[0,'0',false],true))throw new \DomainException('The currency character is unavailable or not owned by the account.');
        return $character;
    }
    public function balance(string $code,string $account,?string $character=null,bool $lock=false):int
    {
        if($lock)$this->adapter->requireTransaction();
        if($code==='ZEN'){
            return $this->zenBalance($account,$character,$lock);
        }
        if($code==='CHAR_ZEN'&&$character===null){
            return $this->charZenAccountBalance($account,$lock);
        }
        $map=$this->definition($code);$owner=$this->owner($map,$account,$character,$lock);
        $rows=$this->adapter->connection()->fetchAll('SELECT TOP 2 '.SqlIdentifier::quote($map['column']).' AS balance FROM '.$this->adapter->table($map).($lock?' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)':'').' WHERE '.SqlIdentifier::quote($map['key']).'=?',[$owner]);
        if(count($rows)!==1)throw new \DomainException('The commerce currency owner is missing or ambiguous.');
        return SqlIdentifier::integer($rows[0]['balance']??0,$map['maximum']);
    }

    public function adjust(string $code,string $account,int $delta,?string $character=null):int
    {
        $this->adapter->requireTransaction();$this->adapter->assertWritable();
        if($delta===0)throw new \DomainException('A commerce currency change must be nonzero.');
        if($code==='ZEN'||$code==='CHAR_ZEN'){
            return $this->zenAdjust($account,$delta,$character);
        }
        $map=$this->definition($code);
        if($delta<-$map['maximum']||$delta>$map['maximum'])throw new \DomainException('The commerce amount exceeds its currency limit.');
        $this->adapter->online()->assertOffline($account,true);$owner=$this->owner($map,$account,$character,true);
        $current=$this->balance($code,$account,$character,true);
        if(($delta<0&&$current<-$delta)||($delta>0&&$current>$map['maximum']-$delta))throw new \DomainException('Insufficient commerce balance or currency limit exceeded.');
        $column=SqlIdentifier::quote($map['column']);$key=SqlIdentifier::quote($map['key']);
        // OUTPUT INTO also works when a native table has enabled DML triggers.
        $sql='DECLARE @changed TABLE (balance bigint NOT NULL); UPDATE '.$this->adapter->table($map).' WITH (ROWLOCK) SET '.$column.'='.$column.'+? OUTPUT INSERTED.'.$column.' INTO @changed WHERE '.$key.'=? AND '.$column.'>=? AND '.$column.'<=?; SELECT balance FROM @changed;';
        $row=$this->adapter->connection()->fetchOne($sql,[$delta,$owner,$delta<0?-$delta:0,$delta>0?$map['maximum']-$delta:$map['maximum']]);
        if($row===null||SqlIdentifier::integer($row['balance']??null,$map['maximum'])!==$current+$delta)throw new \RuntimeException('The conditional commerce currency change failed.');
        $confirmed=$this->balance($code,$account,$character,true);
        if($confirmed!==$current+$delta)throw new \RuntimeException('The commerce currency change was not persisted.');
        $this->adapter->online()->assertOffline($account,true);$this->adapter->requireTransaction();return $confirmed;
    }

    private function charZenAccountBalance(string $account,bool $lock):int
    {
        $this->adapter->accounts()->assertUsable($account,$lock);
        $charMap=$this->adapter->mapping()['mappings']['character']??null;
        if(!$charMap)return 0;
        try{
            $charTable=$this->adapter->table($charMap);
            $charCol=SqlIdentifier::quote($charMap['money']??'Money');
            $charOwner=SqlIdentifier::quote($charMap['owner']??'AccountID');
            $charBlocked=!empty($charMap['blocked'])?SqlIdentifier::quote($charMap['blocked']):null;
            $whereBlocked=$charBlocked?' AND ('.$charBlocked.'=0 OR '.$charBlocked.' IS NULL)':'';
            $rows=$this->adapter->connection()->fetchAll('SELECT '.$charCol.' AS balance FROM '.$charTable.($lock?' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)':'').' WHERE '.$charOwner.'=?'.$whereBlocked,[$account]);
            $sum=0;
            foreach($rows as $r){
                $b=(int)($r['balance']??0);
                if($b>0)$sum+=$b;
            }
            return min(2000000000,$sum);
        }catch(\Throwable $e){
            return 0;
        }
    }

    /**
     * The warehouse row that carries the account's composite Zen balance.
     *
     * A numbered vault table stores one row per vault. The composite Zen
     * ledger addresses the primary vault row, exactly like the storage
     * container does, so the row that is read and the row that is written are
     * always the same row. Reading one row while writing every row of the
     * account would create or destroy money.
     */
    private function warehouseMoneyWhere(array $map,string $account):array
    {
        $where=SqlIdentifier::quote($map['key']??'AccountID').'=?';$params=[$account];
        if(!empty($map['number'])){
            $where.=' AND '.SqlIdentifier::quote($map['number']).'=?';$params[]=0;
        }
        return [$where,$params];
    }

    /**
     * The character row that carries a Zen balance.
     *
     * The money column belongs to a character the account owns, so the write
     * binds the owner column together with the character name, the same
     * identity the adapter verifies for every character read and write.
     * Addressing it by name alone would let a Zen change reach another
     * account's character on a schema where names are unique per account
     * only, and a character that is blocked must stay out of the ledger.
     */
    private function characterMoneyWhere(array $map,string $account,string $character):array
    {
        $where=SqlIdentifier::quote($map['owner']??'AccountID').'=? AND '.SqlIdentifier::quote($map['key']??'Name').'=?';
        $params=[$account,$character];
        $blocked=$map['blocked']??null;
        if(!empty($blocked))$where.=' AND ('.SqlIdentifier::quote($blocked).'=0 OR '.SqlIdentifier::quote($blocked).' IS NULL)';
        return [$where,$params];
    }

    /**
     * Apply one native money change and require that it reached exactly one row.
     *
     * The composite Zen ledger decides in PHP which row carries the money, so
     * the write is guarded by the balance that was read. A write that reached
     * no row means the row moved under the ledger: the balance was spent, the
     * character was renamed or the identity no longer matches. The operation
     * has to fail then, because a ledger that believes it moved money that
     * never moved creates money out of nothing.
     */
    private function applyMoney(string $sql,array $params,string $message):int
    {
        $affected=$this->adapter->connection()->execute($sql,$params);
        if($affected!==1)throw new \RuntimeException($message);
        return $affected;
    }

    /**
     * The Zen this deployment registered.
     *
     * A deployment may publish the account Zen as "ZEN" or as the character
     * Zen it keeps in the character money. Both name the same money, so the
     * account Zen answers with either of them.
     */
    private function zenDefinition():array
    {
        foreach(['ZEN','CHAR_ZEN'] as $code){
            try{return $this->definition($code);}catch(\Throwable $error){continue;}
        }
        throw new \DomainException('This commerce currency is unavailable.');
    }

    private function zenBalance(string $account,?string $character,bool $lock):int
    {
        $this->adapter->accounts()->assertUsable($account,$lock);
        $map=$this->zenDefinition();
        $maximum=$map['maximum']??2000000000;

        $whZen=0;
        $whMap=$this->adapter->mapping()['mappings']['warehouse']??null;
        if($whMap){
            try{
                [$whWhere,$whParams]=$this->warehouseMoneyWhere($whMap,$account);
                $whRows=$this->adapter->connection()->fetchAll('SELECT TOP 2 '.SqlIdentifier::quote($whMap['money']??'Money').' AS balance FROM '.$this->adapter->table($whMap).($lock?' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)':'').' WHERE '.$whWhere,$whParams);
                if(count($whRows)>1)throw new \DomainException('The commerce warehouse money owner is ambiguous.');
                if(!empty($whRows)){
                    $whZen=max(0,(int)($whRows[0]['balance']??0));
                }
            }catch(\DomainException $error){throw $error;}catch(\Throwable $e){}
        }

        $charZenSum=0;
        $charMap=$this->adapter->mapping()['mappings']['character']??null;
        if($charMap){
            try{
                $charTable=$this->adapter->table($charMap);
                $charCol=SqlIdentifier::quote($charMap['money']??'Money');
                $charOwner=SqlIdentifier::quote($charMap['owner']??'AccountID');
                $charKey=SqlIdentifier::quote($charMap['key']??'Name');
                $charBlocked=!empty($charMap['blocked'])?SqlIdentifier::quote($charMap['blocked']):null;
                $whereBlocked=$charBlocked?' AND ('.$charBlocked.'=0 OR '.$charBlocked.' IS NULL)':'';
                $charRows=$this->adapter->connection()->fetchAll('SELECT '.$charKey.' AS name, '.$charCol.' AS balance FROM '.$charTable.($lock?' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)':'').' WHERE '.$charOwner.'=?'.$whereBlocked.' ORDER BY '.$charKey.' ASC',[$account]);
                foreach($charRows as $cRow){
                    $b=(int)($cRow['balance']??0);
                    if($b>0)$charZenSum+=$b;
                }
            }catch(\Throwable $e){}
        }

        $total=$whZen+$charZenSum;
        return min($maximum,$total);
    }

    private function zenAdjust(string $account,int $delta,?string $character):int
    {
        $this->adapter->requireTransaction();$this->adapter->assertWritable();
        if($delta===0)throw new \DomainException('A commerce currency change must be nonzero.');
        // The native Zen path moves a currency like any other, so a currency
        // the deployment deactivated cannot be moved. The rule is stated here
        // instead of depending on the balance read below noticing the same
        // thing by accident.
        $maximum=2000000000;$defined=false;
        try{$candidate=$this->zenDefinition();$maximum=(int)($candidate['maximum']??2000000000);$defined=true;}
        catch(\Throwable $error){$defined=false;}
        if(!$defined)throw new \DomainException('This commerce currency is unavailable.');
        if($delta<-$maximum||$delta>$maximum)throw new \DomainException('The commerce amount exceeds its currency limit.');
        $this->adapter->online()->assertOffline($account,true);
        $current=$this->zenBalance($account,$character,true);
        if($delta<0&&$current<-$delta)throw new \DomainException('Insufficient commerce balance or currency limit exceeded.');

        $whMap=$this->adapter->mapping()['mappings']['warehouse']??null;
        $whTable=$whMap?$this->adapter->table($whMap):null;
        $whCol='';$whWhere='';$whParams=[];
        if($whMap){
            $whCol=SqlIdentifier::quote($whMap['money']??'Money');
            [$whWhere,$whParams]=$this->warehouseMoneyWhere($whMap,$account);
        }

        $charMap=$this->adapter->mapping()['mappings']['character']??null;
        $charTable=$charMap?$this->adapter->table($charMap):null;
        $charCol=SqlIdentifier::quote($charMap['money']??'Money');
        $charOwner=SqlIdentifier::quote($charMap['owner']??'AccountID');
        $charKey=SqlIdentifier::quote($charMap['key']??'Name');
        $charBlocked=!empty($charMap['blocked'])?SqlIdentifier::quote($charMap['blocked']):null;
        $whereBlocked=$charBlocked?' AND ('.$charBlocked.'=0 OR '.$charBlocked.' IS NULL)':'';

        $whBalance=0;
        $hasWhRow=false;
        if($whTable){
            try{
                $whRows=$this->adapter->connection()->fetchAll('SELECT TOP 2 '.$whCol.' AS balance FROM '.$whTable.' WITH (UPDLOCK,HOLDLOCK,ROWLOCK) WHERE '.$whWhere,$whParams);
                if(count($whRows)>1)throw new \DomainException('The commerce warehouse money owner is ambiguous.');
                if(!empty($whRows)){
                    $hasWhRow=true;
                    $whBalance=max(0,(int)($whRows[0]['balance']??0));
                }
            }catch(\DomainException $error){throw $error;}catch(\Throwable $e){}
        }

        $characters=[];
        if($charTable){
            try{
                $charRows=$this->adapter->connection()->fetchAll('SELECT '.$charKey.' AS name, '.$charCol.' AS balance FROM '.$charTable.' WITH (UPDLOCK,HOLDLOCK,ROWLOCK) WHERE '.$charOwner.'=?'.$whereBlocked.' ORDER BY '.$charKey.' ASC',[$account]);
                foreach($charRows as $cr){
                    $cName=(string)($cr['name']??'');
                    if($cName!=='')$characters[$cName]=max(0,(int)($cr['balance']??0));
                }
            }catch(\Throwable $e){}
        }

        if($delta<0){
            $needed=-$delta;
            // 1. If target character specified and has Zen, deduct from it first
            if($character!==null&&isset($characters[$character])&&$characters[$character]>0&&$charTable){
                $take=min($characters[$character],$needed);
                [$cWhere,$cParams]=$this->characterMoneyWhere($charMap,$account,$character);
                $this->applyMoney('UPDATE '.$charTable.' WITH (ROWLOCK) SET '.$charCol.'='.$charCol.'-? WHERE '.$cWhere.' AND '.$charCol.'>=?',array_merge([$take],$cParams,[$take]),'The commerce Zen debit did not reach the expected native character row.');
                $characters[$character]-=$take;
                $needed-=$take;
            }
            // 2. Deduct from warehouse
            if($needed>0&&$hasWhRow&&$whBalance>0&&$whTable){
                $take=min($whBalance,$needed);
                $this->applyMoney('UPDATE '.$whTable.' WITH (ROWLOCK) SET '.$whCol.'='.$whCol.'-? WHERE '.$whWhere.' AND '.$whCol.'>=?',array_merge([$take],$whParams,[$take]),'The commerce Zen debit did not reach the expected native vault row.');
                $whBalance-=$take;
                $needed-=$take;
            }
            // 3. Deduct from remaining characters
            if($needed>0&&$charTable){
                foreach($characters as $cName=>$cBal){
                    if($cBal<=0)continue;
                    $take=min($cBal,$needed);
                    [$cWhere,$cParams]=$this->characterMoneyWhere($charMap,$account,$cName);
                    $this->applyMoney('UPDATE '.$charTable.' WITH (ROWLOCK) SET '.$charCol.'='.$charCol.'-? WHERE '.$cWhere.' AND '.$charCol.'>=?',array_merge([$take],$cParams,[$take]),'The commerce Zen debit did not reach the expected native character row.');
                    $characters[$cName]-=$take;
                    $needed-=$take;
                    if($needed===0)break;
                }
            }
            if($needed>0)throw new \DomainException('Insufficient commerce balance or currency limit exceeded.');
        }else{
            $toAdd=$delta;
            $maxPerSlot=2000000000;
            // 1. If target character specified, add to it first up to 2B
            if($character!==null&&isset($characters[$character])&&$charTable){
                $room=max(0,$maxPerSlot-$characters[$character]);
                $put=min($room,$toAdd);
                if($put>0){
                    [$cWhere,$cParams]=$this->characterMoneyWhere($charMap,$account,$character);
                    $this->applyMoney('UPDATE '.$charTable.' WITH (ROWLOCK) SET '.$charCol.'='.$charCol.'+? WHERE '.$cWhere.' AND '.$charCol.'<=?',array_merge([$put],$cParams,[$maxPerSlot-$put]),'The commerce Zen credit did not reach the expected native character row.');
                    $characters[$character]+=$put;
                    $toAdd-=$put;
                }
            }
            // 2. Add to warehouse up to 2B
            if($toAdd>0&&$hasWhRow&&$whTable){
                $room=max(0,$maxPerSlot-$whBalance);
                $put=min($room,$toAdd);
                if($put>0){
                    $this->applyMoney('UPDATE '.$whTable.' WITH (ROWLOCK) SET '.$whCol.'='.$whCol.'+? WHERE '.$whWhere.' AND '.$whCol.'<=?',array_merge([$put],$whParams,[$maxPerSlot-$put]),'The commerce Zen credit did not reach the expected native vault row.');
                    $whBalance+=$put;
                    $toAdd-=$put;
                }
            }
            // 3. Add to remaining characters up to 2B
            if($toAdd>0&&$charTable){
                foreach($characters as $cName=>$cBal){
                    $room=max(0,$maxPerSlot-$cBal);
                    $put=min($room,$toAdd);
                    if($put>0){
                        [$cWhere,$cParams]=$this->characterMoneyWhere($charMap,$account,$cName);
                        $this->applyMoney('UPDATE '.$charTable.' WITH (ROWLOCK) SET '.$charCol.'='.$charCol.'+? WHERE '.$cWhere.' AND '.$charCol.'<=?',array_merge([$put],$cParams,[$maxPerSlot-$put]),'The commerce Zen credit did not reach the expected native character row.');
                        $characters[$cName]+=$put;
                        $toAdd-=$put;
                        if($toAdd===0)break;
                    }
                }
            }
            // 4. If warehouse row was missing but warehouse exists and characters had no room, try warehouse
            if($toAdd>0&&!$hasWhRow&&$whTable){
                $put=min($maxPerSlot,$toAdd);
                $updated=$this->adapter->connection()->execute('UPDATE '.$whTable.' WITH (ROWLOCK) SET '.$whCol.'='.$whCol.'+? WHERE '.$whWhere.' AND '.$whCol.'<=?',array_merge([$put],$whParams,[$maxPerSlot-$put]));
                if($updated>0)$toAdd-=$put;
            }
            if($toAdd>0)throw new \DomainException('The commerce Zen credit could not be placed on the account balance.');
        }

        $this->adapter->online()->assertOffline($account,true);
        $this->adapter->requireTransaction();
        return $this->zenBalance($account,$character,true);
    }
}
