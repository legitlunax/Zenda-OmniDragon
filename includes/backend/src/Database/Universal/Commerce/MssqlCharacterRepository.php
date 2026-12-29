<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\CharacterRepositoryInterface;
final class MssqlCharacterRepository implements CharacterRepositoryInterface
{
    private AbstractMssqlAdapter $adapter;
    public function __construct(AbstractMssqlAdapter $adapter){$this->adapter=$adapter;}
    private function fields(array $map):string
    {
        $fields=[];
        foreach(['key'=>'name','owner'=>'account','class'=>'class','level'=>'level','reset'=>'reset','grand_reset'=>'grand_reset','blocked'=>'blocked'] as $key=>$alias)
            $fields[]=($map[$key]===null?'0':SqlIdentifier::quote($map[$key])).' AS '.SqlIdentifier::quote($alias);
        return implode(',',$fields);
    }
    public function find(string $account,string $character,bool $lock=false):?array
    {
        SqlIdentifier::account($account);SqlIdentifier::character($character);if($lock)$this->adapter->requireTransaction();
        $map=$this->adapter->mapping()['mappings']['character'];
        $rows=$this->adapter->connection()->fetchAll('SELECT TOP 2 '.$this->fields($map).' FROM '.$this->adapter->table($map).($lock?' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)':'').' WHERE '.SqlIdentifier::quote($map['owner']).'=? AND '.SqlIdentifier::quote($map['key']).'=?',[$account,$character]);
        if(count($rows)>1)throw new \DomainException('The commerce character identity is ambiguous.');
        return $rows[0]??null;
    }
    public function listForAccount(string $account):array
    {
        SqlIdentifier::account($account);$map=$this->adapter->mapping()['mappings']['character'];
        return $this->adapter->connection()->fetchAll('SELECT TOP 100 '.$this->fields($map).' FROM '.$this->adapter->table($map).' WHERE '.SqlIdentifier::quote($map['owner']).'=? ORDER BY '.SqlIdentifier::quote($map['key']),[$account]);
    }
}
