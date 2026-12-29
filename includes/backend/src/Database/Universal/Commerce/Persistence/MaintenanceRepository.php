<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** Maintenance snapshots and audit on the operation's existing website session. */
final class MaintenanceRepository
{
    private SqlConnectionInterface $db;
    private string $schema;
    public function __construct(SqlConnectionInterface $db,string $schema='dbo')
    {
        Sql::identifier($schema);$this->db=$db;$this->schema=$schema;
    }
    public function assertReady(string $actor,string $ip):void
    {
        Sql::text($actor,50,'actor');
        if($ip!==''&&!filter_var($ip,FILTER_VALIDATE_IP))throw new \DomainException('Invalid audit address.');
        $audit=$this->db->fetchOne("SELECT OBJECT_ID(:name,'U') AS object_id",['name'=>$this->schema.'.ZendaWeb_audit_logs']);
        if(empty($audit['object_id']))throw new \DomainException('Complete Commerce Core setup before bulk maintenance.');
    }
    public function activeMarketListings():array
    {
        return $this->db->fetchAll('SELECT id, seller_account FROM '.Sql::table($this->schema,'ZendaWeb_market_listings')." WHERE status = 'ACTIVE' ORDER BY id");
    }
    public function definitionIds(string $kind):array
    {
        if(!in_array($kind,['products','packages'],true))throw new \DomainException('Choose products or packages for maintenance.');
        $table=$kind==='products'?GlobalCatalogSchema::TABLE_PRODUCTS:GlobalCatalogSchema::TABLE_PACKAGES;
        return $this->db->fetchAll('SELECT id FROM '.Sql::table($this->schema,$table).' ORDER BY id');
    }
    /** Caller owns the transaction; this never opens a second session or commits. */
    public function record(string $actor,string $ip,string $kind,array $counts):void
    {
        Audit::record($this->db,$this->schema,$actor,$ip,'BULK_MAINTENANCE',$kind,[],$counts);
    }
}