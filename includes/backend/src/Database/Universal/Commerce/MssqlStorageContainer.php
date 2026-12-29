<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\StorageContainerInterface;
final class MssqlStorageContainer implements StorageContainerInterface
{
    private AbstractMssqlAdapter $adapter;
    private string $kind;
    private array $map;
    public function __construct(AbstractMssqlAdapter $adapter,string $kind)
    {
        $this->adapter=$adapter;$this->kind=$kind;$this->map=$adapter->mapping()['mappings'][$kind==='inventory'?'character':$kind];
    }
    public function layout():array
    {
        return ['item_bytes'=>$this->adapter->mapping()['item_bytes'],'slots'=>$this->map['slots'],'width'=>$this->map['width'],'height'=>$this->map['height'],'offset'=>$this->map['offset']];
    }
    /**
     * The contract has to describe the container the deployment really has.
     *
     * The commerce contract and the SDK read the same column. When the
     * contract claims a different number of cells than the deployment measures,
     * the two would read one blob two different ways, and the bytes of an item
     * could end up in a cell the other one never sees. So the container
     * refuses to open while the two disagree, and it says what has to change.
     *
     * A deployment the authority never measured has no measurement to compare
     * against, and behaves exactly as it did before.
     */
    private function assertPublishedGeometry():void
    {
        $published=$this->adapter->publishedGeometry($this->kind);
        if($published===null)return;
        $layout=$this->layout();
        foreach (['item_bytes','slots','width','height','offset'] as $field) {
            if ((int)$layout[$field]===(int)$published[$field]) continue;
            throw new CommerceNotConfiguredException('The commerce contract describes the '.$this->kind.' as '.$layout['slots'].' cells of '.$layout['item_bytes'].' bytes ('.$layout['width'].'x'.$layout['height'].' at offset '.$layout['offset'].'), but the deployment measures '.$published['slots'].' cells of '.$published['item_bytes'].' bytes ('.$published['width'].'x'.$published['height'].' at offset '.$published['offset'].'). One table set has one geometry: re-import the commerce contract into the universal draft so it carries the measured geometry, then activate the draft.');
        }
    }
    private function identity(string $account,?string $character,int $number):array
    {
        SqlIdentifier::account($account);if($number<0||$number>1000)throw new \DomainException('Invalid commerce warehouse number.');
        if($this->kind==='inventory'){
            if($character===null)throw new \DomainException('A character is required for inventory storage.');SqlIdentifier::character($character);
            if($number!==0)throw new \DomainException('Inventory does not accept a warehouse number.');
            return [SqlIdentifier::quote($this->map['owner']).'=? AND '.SqlIdentifier::quote($this->map['key']).'=?',[$account,$character]];
        }
        if($character!==null)throw new \DomainException('A character is not part of this warehouse identity.');
        if($this->kind==='warehouse'&&empty($this->map['number'])&&$number!==0)throw new \DomainException('The primary warehouse does not accept a warehouse number.');
        $where=SqlIdentifier::quote($this->map['key']).'=?';$params=[$account];
        if($this->kind==='ext_warehouse'||($this->kind==='warehouse'&&!empty($this->map['number']))){$where.=' AND '.SqlIdentifier::quote($this->map['number']).'=?';$params[]=$number;}
        return [$where,$params];
    }
    public function read(string $account,?string $character=null,int $number=0,bool $lock=false):array
    {
        if($lock)$this->adapter->requireTransaction();
        $this->assertPublishedGeometry();
        [$where,$params]=$this->identity($account,$character,$number);$binary=SqlIdentifier::quote($this->map['binary']);
        $password=$this->map['password']??null;
        $sql='SELECT TOP 2 CONVERT(varchar(max),'.$binary.',2) AS binary_hex,DATALENGTH('.$binary.') AS binary_length,'.SqlIdentifier::quote($this->map['money']).' AS money,'.($password===null?'0':SqlIdentifier::quote($password)).' AS vault_password';
        if($this->kind==='inventory')$sql.=','.($this->map['blocked']===null?'0':SqlIdentifier::quote($this->map['blocked'])).' AS character_blocked';
        $rows=$this->adapter->connection()->fetchAll($sql.' FROM '.$this->adapter->table($this->map).($lock?' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)':'').' WHERE '.$where,$params);
        if(count($rows)!==1)throw new \DomainException('The commerce storage owner is missing or ambiguous.');
        $row=$rows[0];$bytes=$this->layout()['slots']*$this->layout()['item_bytes'];$hex=$row['binary_hex']??null;
        if(!is_string($hex)||strlen($hex)!==$bytes*2||!ctype_xdigit($hex)||(int)($row['binary_length']??0)!==$bytes)throw new \DomainException('The native storage blob does not match its verified layout.');
        $locked=!in_array($row['vault_password']??null,[null,'',0,'0',false],true);
        if($this->kind==='inventory'&&!in_array($row['character_blocked']??null,[0,'0',false],true))$locked=true;
        return ['binary'=>hex2bin($hex),'account'=>$account,'character'=>$character,'number'=>$number,
            'money'=>SqlIdentifier::integer($row['money']??0,2000000000),'locked'=>$locked,'kind'=>$this->kind];
    }
    public function compareAndSwap(string $account,string $expected,string $replacement,?string $character=null,int $number=0):void
    {
        // The deployment state is reported before the session state: a contract
        // that contradicts the measurement is the operator's problem, and it
        // must not be reported as a missing transaction.
        $this->assertPublishedGeometry();
        $this->adapter->requireTransaction();$this->adapter->assertWritable();
        $bytes=$this->layout()['slots']*$this->layout()['item_bytes'];
        if(strlen($expected)!==$bytes||strlen($replacement)!==$bytes)throw new \DomainException('Commerce storage binary length is invalid.');
        $this->adapter->online()->assertOffline($account,true);
        $current=$this->read($account,$character,$number,true);
        if($current['locked'])throw new \DomainException('Unlock the native storage before using commerce.');
        if(!hash_equals($expected,$current['binary']))throw new \DomainException('The storage changed; no commerce change was saved.');
        [$where,$params]=$this->identity($account,$character,$number);$binary=SqlIdentifier::quote($this->map['binary']);
        $sql='DECLARE @changed TABLE (changed bit NOT NULL); UPDATE '.$this->adapter->table($this->map).' WITH (ROWLOCK) SET '.$binary.'=CONVERT(varbinary(max),?,2) OUTPUT CAST(1 AS bit) INTO @changed WHERE '.$where.' AND '.$binary.'=CONVERT(varbinary(max),?,2); SELECT COUNT(*) AS changed FROM @changed;';
        $changed=$this->adapter->connection()->fetchOne($sql,array_merge([bin2hex($replacement)],$params,[bin2hex($expected)]));
        if((int)($changed['changed']??0)!==1)throw new \RuntimeException('Commerce storage compare-and-swap failed.');
        $confirmed=$this->read($account,$character,$number,true);
        if(!hash_equals($replacement,$confirmed['binary']))throw new \RuntimeException('Commerce storage change was not persisted.');
        $this->adapter->online()->assertOffline($account,true);$this->adapter->requireTransaction();
    }
}
