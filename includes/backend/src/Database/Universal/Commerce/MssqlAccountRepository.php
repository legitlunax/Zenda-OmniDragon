<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\AccountRepositoryInterface;
final class MssqlAccountRepository implements AccountRepositoryInterface
{
    private AbstractMssqlAdapter $adapter;
    public function __construct(AbstractMssqlAdapter $adapter){$this->adapter=$adapter;}
    public function find(string $account,bool $lock=false):?array
    {
        SqlIdentifier::account($account);if($lock)$this->adapter->requireTransaction();
        $map=$this->adapter->mapping()['mappings']['account'];$id=[SqlIdentifier::class,'quote'];
        $fields=$id($map['key']).' AS account';
        foreach(['blocked','personal_id'] as $key)$fields.=','.($map[$key]===null?'NULL':$id($map[$key])).' AS '.$id($key);
        $rows=$this->adapter->connection()->fetchAll('SELECT TOP 2 '.$fields.' FROM '.$this->adapter->table($map).($lock?' WITH (UPDLOCK,HOLDLOCK,ROWLOCK)':'').' WHERE '.$id($map['key']).'=?',[$account]);
        if(count($rows)>1)throw new \DomainException('The commerce account identity is ambiguous.');
        if(!$rows)return null;
        $row=$rows[0];
        return ['account'=>(string)$row['account'],'blocked'=>$map['blocked']===null?false:!in_array($row['blocked']??null,[0,'0',false],true),
            'personal_id_valid'=>$map['personal_id']===null?true:(is_scalar($row['personal_id']??null)&&preg_match('/^[0-9]{1,13}$/D',trim((string)$row['personal_id']))===1)];
    }
    public function assertUsable(string $account,bool $lock=false):array
    {
        $row=$this->find($account,$lock);
        if($row===null||$row['blocked']||!$row['personal_id_valid'])throw new \DomainException('The account is unavailable for commerce.');
        return $row;
    }
}
