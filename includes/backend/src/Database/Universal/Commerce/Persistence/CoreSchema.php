<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Persistence;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Migrations\Migrator;

/** Fresh invariants on the operation session: a saved migration badge is insufficient. */
final class CoreSchema
{
    public static function assertReady(SqlConnectionInterface $db,string $schema='dbo'):void
    {
        Sql::identifier($schema);
        foreach((new Migrator($db,$schema))->status() as $migration)if($migration['status']!=='APPLIED')throw new \DomainException('Apply the matching Commerce Core migrations before making changes.');
        $required=[
            'ZendaWeb_core_migrations'=>['version'=>'varchar','checksum'=>'char'],
            'ZendaWeb_core_config'=>['config_key'=>'varchar','config_value'=>'nvarchar'],
            'ZendaWeb_item_catalog_versions'=>['id'=>'int','is_active'=>'bit'],
            'ZendaWeb_item_catalog'=>['id'=>'int','version_id'=>'int','width'=>'tinyint','height'=>'tinyint','item_group'=>'tinyint','item_index'=>'smallint'],
            'ZendaWeb_item_locks'=>['id'=>'bigint','account_id'=>'varchar','source_type'=>'varchar','container_key'=>'varchar','slot_index'=>'smallint','item_serial'=>'decimal','item_binary'=>'varbinary'],
            'ZendaWeb_currencies'=>['code'=>'varchar'],
            'ZendaWeb_transactions'=>['id'=>'bigint','idempotency_key'=>'varchar','request_hash'=>'char','account_id'=>'varchar','status'=>'varchar','payload'=>'nvarchar'],
            'ZendaWeb_delivery_queue'=>['id'=>'bigint','transaction_id'=>'bigint','delivery_key'=>'varchar','status'=>'varchar','item_binary'=>'varbinary','payload'=>'nvarchar'],
            'ZendaWeb_recipes'=>['id'=>'int','code'=>'varchar'],
            'ZendaWeb_recipe_components'=>['id'=>'int','recipe_id'=>'int'],
            'ZendaWeb_audit_logs'=>['id'=>'bigint','actor_id'=>'varchar'],
        ];
        $rows=$db->fetchAll('SELECT t.name AS table_name,c.name AS column_name,ty.name AS type_name,c.max_length,c.precision,c.scale FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.columns c ON c.object_id=t.object_id JOIN sys.types ty ON ty.user_type_id=c.user_type_id WHERE s.name=:schema',['schema'=>$schema]);
        $columns=[];foreach($rows as $row)$columns[$row['table_name']][$row['column_name']]=$row;
        foreach($required as $table=>$fields)foreach($fields as $column=>$type){
            $actual=$columns[$table][$column]??null;
            if(!$actual||strtolower($actual['type_name'])!==$type)throw new \DomainException('The Commerce Core schema differs from its reviewed migration.');
            if($type==='varbinary'&&(int)$actual['max_length']!==64)throw new \DomainException('The Core item binary column is incompatible.');
            if($table==='ZendaWeb_item_locks'&&$column==='item_serial'&&((int)$actual['precision']!==20||(int)$actual['scale']!==0))throw new \DomainException('The Core escrow serial column is incompatible.');
        }
        $rows=$db->fetchAll('SELECT t.name AS table_name,i.index_id,i.is_disabled,i.is_hypothetical,i.has_filter,c.name AS column_name,ic.key_ordinal FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.indexes i ON i.object_id=t.object_id JOIN sys.index_columns ic ON ic.object_id=i.object_id AND ic.index_id=i.index_id JOIN sys.columns c ON c.object_id=ic.object_id AND c.column_id=ic.column_id WHERE s.name=:schema AND i.is_unique=1 AND ic.is_included_column=0 ORDER BY t.name,i.index_id,ic.key_ordinal',['schema'=>$schema]);
        $indexes=[];foreach($rows as $row)if(!(int)$row['is_disabled']&&!(int)$row['is_hypothetical']&&!(int)$row['has_filter'])$indexes[$row['table_name']][(int)$row['index_id']][(int)$row['key_ordinal']]=$row['column_name'];
        $keys=['ZendaWeb_core_migrations'=>[['version']],'ZendaWeb_core_config'=>[['config_key']],'ZendaWeb_item_catalog_versions'=>[['id']],
            'ZendaWeb_item_catalog'=>[['id'],['version_id','item_group','item_index']],
            'ZendaWeb_item_locks'=>[['id'],['account_id','source_type','container_key','slot_index'],['item_serial']],
            'ZendaWeb_currencies'=>[['code']],'ZendaWeb_transactions'=>[['id'],['idempotency_key']],
            'ZendaWeb_delivery_queue'=>[['id'],['delivery_key']],'ZendaWeb_recipes'=>[['id'],['code']],
            'ZendaWeb_recipe_components'=>[['id']],'ZendaWeb_audit_logs'=>[['id']]];
        foreach($keys as $table=>$sets)foreach($sets as $key){
            $found=false;foreach($indexes[$table]??[] as $columns){ksort($columns);if(array_values($columns)===$key)$found=true;}
            if(!$found)throw new \DomainException('A required Commerce Core uniqueness constraint is missing.');
        }
    }
}
