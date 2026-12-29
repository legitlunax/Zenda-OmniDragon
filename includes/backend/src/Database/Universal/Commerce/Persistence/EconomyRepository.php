<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** Fixed ledger/outbox persistence. The caller owns authorization, policy and transaction. */
final class EconomyRepository
{
    private SqlConnectionInterface $db;
    private string $schema;
    public function __construct(SqlConnectionInterface $db, string $schema = 'dbo')
    {
        Sql::identifier($schema);
        $this->db = $db;
        $this->schema = $schema;
    }
    private function table(string $name): string { return Sql::table($this->schema,$name); }
    private function assertTransaction(): void
    {
        if (!$this->db->inTransaction()) throw new \LogicException('Economy persistence requires the owning transaction.');
    }
    public function findReplay(string $key): ?array
    {
        return $this->db->fetchOne('SELECT id,account_id,module,status,request_hash,payload = CAST(payload AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_transactions').' WHERE idempotency_key=:key',['key'=>$key]);
    }
    public function insertTransaction(string $key, string $hash, string $account, string $module, string $payload): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('INSERT INTO '.$this->table('ZendaWeb_transactions').' (idempotency_key,request_hash,account_id,module,status,payload) OUTPUT INSERTED.id VALUES (:key,:hash,:account,:module,\'INITIATED\',:payload)',['key'=>$key,'hash'=>$hash,'account'=>$account,'module'=>$module,'payload'=>$payload]);
    }
    public function markDebited(int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('UPDATE '.$this->table('ZendaWeb_transactions').' SET status=\'DEBITED\',updated_at=SYSUTCDATETIME() WHERE id=:id',['id'=>$id]);
    }
    public function findReplayForUpdate(string $key): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT id,account_id,module,status,request_hash,payload = CAST(payload AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_transactions').' WITH (UPDLOCK,HOLDLOCK) WHERE idempotency_key=:key',['key'=>$key]);
    }
    public function enqueue(int $transaction, string $key, string $account, string $target, string $container, ?string $character, int $number, string $type, ?string $binary, ?string $code, ?int $amount, string $payload): int
    {
        $this->assertTransaction();
        return $this->db->execute('INSERT INTO '.$this->table('ZendaWeb_delivery_queue').' (transaction_id,delivery_key,account_id,target_container,container_key,target_character,vault_number,delivery_type,item_binary,currency_code,amount,payload) VALUES (:transaction,:key,:account,:target,:container,:character,:number,:type,CONVERT(varbinary(64),:binary,2),:code,:amount,:payload)',['transaction'=>$transaction,'key'=>$key,'account'=>$account,'target'=>$target,'container'=>$container,'character'=>$character,'number'=>$number,'type'=>$type,'binary'=>$binary,'code'=>$code,'amount'=>$amount,'payload'=>$payload]);
    }
    public function pendingDeliveries(int $id): array
    {
        return $this->db->fetchAll('SELECT id FROM '.$this->table('ZendaWeb_delivery_queue').' WHERE transaction_id=:id AND status=\'PENDING\' AND next_retry_at<=SYSUTCDATETIME() ORDER BY id',['id'=>$id]);
    }
    public function findRecipeForUpdate(int $id): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT id FROM '.$this->table('ZendaWeb_recipes').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$id]);
    }
    public function findIngredientForUpdate(int $id, string $account, string $module): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT id,source_type,character_name,vault_number,slot_index,CONVERT(varchar(128),item_binary,2) AS binary_hex FROM '.$this->table('ZendaWeb_item_locks').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id AND account_id=:account AND locked_by_module=:module AND expires_at>SYSUTCDATETIME()',['id'=>$id,'account'=>$account,'module'=>$module]);
    }
    public function recipeUsageForUpdate(?string $character, string $account, string $module): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT COUNT_BIG(*) AS account_uses,COALESCE(SUM(CASE WHEN JSON_VALUE(payload,\'$.character\')=:character THEN 1 ELSE 0 END),0) AS character_uses FROM '.$this->table('ZendaWeb_transactions').' WITH (UPDLOCK,HOLDLOCK) WHERE account_id=:account AND module=:module AND status IN (\'DEBITED\',\'COMPLETED\')',['character'=>$character,'account'=>$account,'module'=>$module]);
    }
    public function deleteIngredient(int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('DELETE FROM '.$this->table('ZendaWeb_item_locks').' WHERE id=:id',['id'=>$id]);
    }
    public function setRecipeStatus(string $status, int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('UPDATE '.$this->table('ZendaWeb_transactions').' SET status=:status,updated_at=SYSUTCDATETIME() WHERE id=:id',['status'=>$status,'id'=>$id]);
    }
    public function deliverySeed(int $id): ?array
    {
        return $this->db->fetchOne('SELECT account_id,transaction_id FROM '.$this->table('ZendaWeb_delivery_queue').' WHERE id=:id',['id'=>$id]);
    }
    public function deliveryLedgerForUpdate(int $id): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT id,status,payload = CAST(payload AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_transactions').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$id]);
    }
    public function deliveryForUpdate(int $id): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT id,status,account_id,target_container,target_character,vault_number,delivery_type,currency_code,amount,payload = CAST(payload AS VARCHAR(MAX)),CONVERT(varchar(128),item_binary,2) AS binary_hex FROM '.$this->table('ZendaWeb_delivery_queue').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$id]);
    }
    public function markDelivered(int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('UPDATE '.$this->table('ZendaWeb_delivery_queue').' SET status=\'DELIVERED\',delivered_at=SYSUTCDATETIME(),last_error=NULL WHERE id=:id',['id'=>$id]);
    }
    public function remainingDeliveries(int $transaction): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT COUNT_BIG(*) AS remaining FROM '.$this->table('ZendaWeb_delivery_queue').' WHERE transaction_id=:transaction AND status<>\'DELIVERED\'',['transaction'=>$transaction]);
    }
    public function markCompleted(int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('UPDATE '.$this->table('ZendaWeb_transactions').' SET status=\'COMPLETED\',updated_at=SYSUTCDATETIME() WHERE id=:id',['id'=>$id]);
    }
    public function failureForUpdate(int $id): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT attempts,status FROM '.$this->table('ZendaWeb_delivery_queue').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$id]);
    }
    public function deferDelivery(int $attempts, string $status, int $delay, int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('UPDATE '.$this->table('ZendaWeb_delivery_queue').' SET attempts=:attempts,status=:status,next_retry_at=DATEADD(SECOND,:delay,SYSUTCDATETIME()),last_error=\'DELIVERY_DEFERRED\' WHERE id=:id',['attempts'=>$attempts,'status'=>$status,'delay'=>$delay,'id'=>$id]);
    }
    public function tableMetadata(string $name): ?array
    {
        if (!in_array($name,['ZendaWeb_delivery_queue','ZendaWeb_transactions'],true)) throw new \DomainException('Unknown economy table.');
        return $this->db->fetchOne("SELECT OBJECT_ID(:name,'U') AS object_id",['name'=>$this->schema.'.'.$name]);
    }
    public function queue(): array
    {
        return $this->db->fetchAll('SELECT TOP (100) id,transaction_id,account_id,target_container,delivery_type,status,attempts,next_retry_at,last_error FROM '.$this->table('ZendaWeb_delivery_queue').' ORDER BY id DESC');
    }
    public function history(): array
    {
        return $this->db->fetchAll('SELECT TOP (100) id,account_id,module,status,created_at,updated_at FROM '.$this->table('ZendaWeb_transactions').' ORDER BY id DESC');
    }
    public function retryLedgerForUpdate(int $id): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT status FROM '.$this->table('ZendaWeb_transactions').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$id]);
    }
    public function retryDeliveryForUpdate(int $id): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT status,transaction_id FROM '.$this->table('ZendaWeb_delivery_queue').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$id]);
    }
    public function resetDelivery(int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('UPDATE '.$this->table('ZendaWeb_delivery_queue').' SET status=\'PENDING\',attempts=0,next_retry_at=SYSUTCDATETIME(),last_error=NULL WHERE id=:id',['id'=>$id]);
    }
    public function refundSeed(int $id): ?array
    {
        return $this->db->fetchOne('SELECT account_id FROM '.$this->table('ZendaWeb_transactions').' WHERE id=:id',['id'=>$id]);
    }
    public function refundLedgerForUpdate(int $id): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT id,account_id,module,status,payload = CAST(payload AS VARCHAR(MAX)) FROM '.$this->table('ZendaWeb_transactions').' WITH (UPDLOCK,HOLDLOCK) WHERE id=:id',['id'=>$id]);
    }
    public function deliveredCountForUpdate(int $id): ?array
    {
        $this->assertTransaction();
        return $this->db->fetchOne('SELECT COUNT_BIG(*) AS delivered FROM '.$this->table('ZendaWeb_delivery_queue').' WITH (UPDLOCK,HOLDLOCK) WHERE transaction_id=:id AND status=\'DELIVERED\'',['id'=>$id]);
    }
    public function compensateDeliveries(int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('UPDATE '.$this->table('ZendaWeb_delivery_queue').' SET status=\'DEAD_LETTER\',last_error=\'COMPENSATED\' WHERE transaction_id=:id AND status<>\'DELIVERED\'',['id'=>$id]);
    }
    public function markCompensated(int $id): int
    {
        $this->assertTransaction();
        return $this->db->execute('UPDATE '.$this->table('ZendaWeb_transactions').' SET status=\'COMPENSATED\',updated_at=SYSUTCDATETIME() WHERE id=:id',['id'=>$id]);
    }
}
