<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** SQL-only escrow operations on the caller's physical session. No gameplay decisions. */
final class EscrowRepository
{
    private SqlConnectionInterface $db;
    private string $schema;
    private string $table;
    public function __construct(SqlConnectionInterface $db, string $schema = 'dbo')
    {
        $this->db = $db;
        $this->schema = $schema;
        $this->table = Sql::table($schema,'ZendaWeb_item_locks');
    }
    private function assertTransaction(): void
    {
        if (!$this->db->inTransaction()) throw new \LogicException('Escrow persistence requires the owning transaction.');
    }
    public function lockAccount(string $account): void
    {
        Sql::account($account);
        $this->assertTransaction();
        $lock = $this->db->fetchOne("DECLARE @r INT; EXEC @r=sys.sp_getapplock @Resource=:resource,@LockMode='Exclusive',@LockOwner='Transaction',@LockTimeout=5000; SELECT @r AS lock_result", ['resource'=>'commerce:account:'.hash('sha256',strtoupper($account))]);
        if (!$lock || !isset($lock['lock_result']) || (int)$lock['lock_result']<0) throw new \DomainException('The account is busy.');
    }
    public function reserve(string $account, ?string $character, string $source, string $container, int $number, int $slot, string $serial, string $binary, string $module, int $ttl): int
    {
        $this->assertTransaction();
        $saved = $this->db->fetchOne('INSERT INTO '.$this->table.' (account_id,character_name,source_type,container_key,vault_number,slot_index,item_serial,item_binary,locked_by_module,expires_at) OUTPUT INSERTED.id VALUES (:account,:character,:source,:container,:number,:slot,:serial,CONVERT(varbinary(64),:binary,2),:module,DATEADD(SECOND,:ttl,SYSUTCDATETIME()))', [
            'account'=>$account,'character'=>$character,'source'=>$source,'container'=>$container,'number'=>$number,'slot'=>$slot,'serial'=>$serial,'binary'=>bin2hex($binary),'module'=>$module,'ttl'=>$ttl]);
        if (!$saved || (int)($saved['id']??0)<1) throw new \RuntimeException('Could not reserve the item.');
        return (int)$saved['id'];
    }
    public function findOwnedForUpdate(int $id, string $account, string $module): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT id,source_type,character_name,vault_number,CONVERT(varchar(128),item_binary,2) AS binary_hex FROM '.$this->table.' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id AND account_id=:account AND locked_by_module=:module', ['id'=>$id,'account'=>$account,'module'=>$module]);
    }
    public function deleteOwned(int $id, string $account, string $module): void
    {
        $this->assertTransaction();
        if ($this->db->execute('DELETE FROM '.$this->table.' WHERE id=:id AND account_id=:account AND locked_by_module=:module', ['id'=>$id,'account'=>$account,'module'=>$module])!==1) throw new \RuntimeException('The item reservation changed.');
    }
    public function hasQueuedWarehouseItemsForUpdate(string $account): bool
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT TOP (1) id FROM '.Sql::table($this->schema,'ZendaWeb_delivery_queue').' WITH (UPDLOCK,HOLDLOCK) WHERE account_id=:account AND delivery_type=\'ITEM\' AND target_container IN (\'WAREHOUSE\',\'EXT_WAREHOUSE\') AND status IN (\'PENDING\',\'DEAD_LETTER\')', ['account'=>$account])!==null;
    }
}