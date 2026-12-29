<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** One audited alias writer on the supplied website connection. Files stay immutable. */
final class MediaRepository
{
    private SqlConnectionInterface $connection;
    private string $schema;
    public function __construct(SqlConnectionInterface $connection,string $schema='dbo')
    {
        Sql::identifier($schema);$this->connection=$connection;$this->schema=$schema;
    }
    public function assertIdentity(string $actor,string $ip):void
    {
        Sql::text($actor,50,'actor');
        if($ip!==''&&!filter_var($ip,FILTER_VALIDATE_IP))throw new \DomainException('Invalid audit address.');
    }
    public function find(int $group,int $index):?array
    {
        $key=$this->key($group,$index);
        $row=$this->connection->fetchOne('SELECT config_value = CAST(config_value AS VARCHAR(MAX)) FROM '.Sql::table($this->schema,'ZendaWeb_core_config').' WHERE config_key=:key',['key'=>$key]);
        if(!$row)return null;
        $metadata=Sql::decode($row['config_value']);
        if(!is_array($metadata)||!is_string($metadata['filename']??null)||!preg_match('/^'.$group.'_'.$index.'-[a-f0-9]{64}\.(?:png|webp|gif)$/D',$metadata['filename']))throw new \RuntimeException('Stored item media is invalid.');
        return $metadata;
    }
    public function save(int $group,int $index,array $metadata,string $actor,string $ip):void
    {
        $key=$this->key($group,$index);$this->assertIdentity($actor,$ip);
        $this->connection->transaction(function()use($key,$metadata,$actor,$ip):void{
            $table=Sql::table($this->schema,'ZendaWeb_core_config');
            $old=$this->connection->fetchOne('SELECT config_value = CAST(config_value AS VARCHAR(MAX)) FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE config_key=:key',['key'=>$key]);
            $before=$old?Sql::decode($old['config_value']):null;$json=Sql::json($metadata);
            if($old)$this->connection->execute('UPDATE '.$table.' SET config_value=:value,updated_by=:actor,updated_at=SYSUTCDATETIME() WHERE config_key=:key',['value'=>$json,'actor'=>$actor,'key'=>$key]);
            else $this->connection->execute('INSERT INTO '.$table.' (config_key,config_value,updated_by,updated_at) VALUES (:key,:value,:actor,SYSUTCDATETIME())',['key'=>$key,'value'=>$json,'actor'=>$actor]);
            Audit::record($this->connection,$this->schema,$actor,$ip,'catalog.image',$key,is_array($before)?$before:[],$metadata);
        });
    }
    private function key(int $group,int $index):string
    {
        if($group<0||$group>255||$index<0||$index>65535)throw new \DomainException('Choose a valid item image address.');
        return 'media.'.$group.'.'.$index;
    }
}