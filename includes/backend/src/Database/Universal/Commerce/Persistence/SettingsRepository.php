<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** Persistence only: configuration validation and activation remain with the caller. */
final class SettingsRepository
{
    private SqlConnectionInterface $db;
    private string $schema;
    public function __construct(SqlConnectionInterface $db, string $schema = 'dbo')
    {
        Sql::identifier($schema);
        $this->db = $db;
        $this->schema = $schema;
    }
    public function available(): bool
    {
        $row = $this->db->fetchOne("SELECT OBJECT_ID(:name,'U') AS object_id", ['name'=>$this->schema.'.ZendaWeb_core_config']);
        return !empty($row['object_id']);
    }
    public function read(string $key): ?array
    {
        if (!$this->available()) return null;
        $row = $this->db->fetchOne('SELECT config_value = CAST(config_value AS VARCHAR(MAX)) FROM '.Sql::table($this->schema,'ZendaWeb_core_config').' WHERE config_key=:key', ['key'=>$key]);
        return $row ? Sql::decode($row['config_value']) : null;
    }
    /** Participates in the existing session; never starts or commits a transaction. */
    public function saveInTransaction(string $key, array $value, string $actor, string $ip): void
    {
        if (!$this->db->inTransaction()) throw new \LogicException('Settings persistence requires the owning transaction.');
        Sql::text($key,100,'configuration key');
        $table = Sql::table($this->schema,'ZendaWeb_core_config');
        $old = $this->db->fetchOne('SELECT config_value = CAST(config_value AS VARCHAR(MAX)) FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE config_key=:key', ['key'=>$key]);
        $before = $old ? Sql::decode($old['config_value']) : [];
        if ($old) $this->db->execute('UPDATE '.$table.' SET config_value=:value,updated_by=:actor,updated_at=SYSUTCDATETIME() WHERE config_key=:key', ['value'=>Sql::json($value),'actor'=>$actor,'key'=>$key]);
        else $this->db->execute('INSERT INTO '.$table.' (config_key,config_value,updated_by,updated_at) VALUES (:key,:value,:actor,SYSUTCDATETIME())', ['key'=>$key,'value'=>Sql::json($value),'actor'=>$actor]);
        Audit::record($this->db,$this->schema,$actor,$ip,'CONFIG_SAVE',$key,$before,$value);
    }
}