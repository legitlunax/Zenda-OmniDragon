<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/** Read-only catalog inspection for the customer CLI; SQL application belongs to the operator. */
final class KayitoInstallerPlan
{
    public static function usage(): string
    {
        return "Usage: php install/kayito.php --plan --source MuOnline97k\n".
            "Prints a reviewable WEBENGINE addon SQL plan without applying it. Reads only native catalog metadata.\n".
            "Connection: installed SQL settings or KAYITO_SQL_HOST, KAYITO_SQL_PORT, KAYITO_SQL_USER, KAYITO_SQL_PASSWORD.\n".
            "Commercial packages require WEBSITE_LICENSE_HOST set to the licensed hostname.\n";
    }
    private static function identifier(string $value): string
    {
        if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value))throw new \DomainException('Database names must be simple SQL identifiers of up to 128 characters.');
        return $value;
    }
    public static function arguments(array $arguments): ?array
    {
        if(!$arguments||$arguments===['--help'])return null;
        $options=['source'=>'MuOnline97k'];$seen=[];
        for($index=0;$index<count($arguments);++$index){
            $flag=$arguments[$index];
            if(!is_string($flag)||!in_array($flag,['--plan','--source'],true)||isset($seen[$flag]))throw new \DomainException('Only --plan and --source are supported; each option may appear once.');
            $seen[$flag]=true;
            if($flag==='--plan')continue;
            $value=$arguments[++$index]??null;
            if(!is_string($value)||$value===''||strpos($value,'--')===0)throw new \DomainException('Each database option requires a database name.');
            $options[substr($flag,2)]=self::identifier($value);
        }
        if(!isset($seen['--plan']))throw new \DomainException('Use --plan to inspect catalog metadata and print SQL.');
        return self::targets($options);
    }
    private static function targets(array $options): array
    {
        if(array_keys($options)!==['source']||!is_string($options['source']))throw new \DomainException('Only the native database target is supported.');
        self::identifier($options['source']);
        if(in_array(strtolower($options['source']),['master','model','msdb','tempdb'],true))throw new \DomainException('Use a non-system native game database.');
        return $options;
    }
    private static function integer($value,int $minimum,int $maximum): int
    {
        if(!is_int($value)&&!(is_string($value)&&preg_match('/^-?[0-9]{1,10}$/D',$value)))throw new \DomainException('Invalid native catalog integer metadata.');
        $value=(int)$value;
        if($value<$minimum||$value>$maximum)throw new \DomainException('Native catalog integer metadata exceeds its expected range.');
        return $value;
    }
    private static function flag($value): bool
    {
        if(is_bool($value))return $value;
        return self::integer($value,0,1)===1;
    }
    private static function rows($pdo,string $sql): array
    {
        $statement=$pdo->prepare($sql);
        if(!$statement)throw new \RuntimeException('Native catalog read failed.');
        try{if(!$statement->execute())throw new \RuntimeException('Native catalog read failed.');$rows=$statement->fetchAll(\PDO::FETCH_ASSOC);if(!is_array($rows))throw new \RuntimeException('Native catalog read failed.');return $rows;}
        finally{$statement->closeCursor();}
    }
    /** Two fixed catalog-only SELECTs; no native account/character rows, transactions or writes. */
    public static function inspect($pdo,string $source): array
    {
        self::identifier($source);
        $database=self::rows($pdo,"SELECT DB_NAME() AS database_name,CAST(DATABASEPROPERTYEX(DB_NAME(),'Collation') AS nvarchar(128)) AS collation_name");
        if(count($database)!==1||!is_string($database[0]['database_name']??null)||strcasecmp($database[0]['database_name'],$source)!==0)throw new \DomainException('The metadata connection is not using the requested native database.');
        $collation=self::identifier((string)($database[0]['collation_name']??''));
        $rows=self::rows($pdo,"SELECT s.name AS schema_name,t.name AS table_name,c.name AS column_name,ty.name AS sql_type,c.max_length AS max_length,c.precision AS precision,c.scale AS scale,c.is_nullable AS is_nullable,c.is_identity AS is_identity,c.is_computed AS is_computed,c.collation_name AS collation_name,d.definition AS default_definition FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.columns c ON c.object_id=t.object_id JOIN sys.types ty ON ty.user_type_id=c.user_type_id LEFT JOIN sys.default_constraints d ON d.object_id=c.default_object_id WHERE s.name=N'dbo' ORDER BY t.name,c.column_id");
        if(!$rows||count($rows)>4096)throw new \DomainException('The native catalog is empty or exceeds the supported profile size.');
        $columns=[];
        foreach($rows as $row){
            if(!is_array($row))throw new \DomainException('Invalid native catalog row.');
            foreach(['schema_name','table_name','column_name','sql_type'] as $key){if(!is_string($row[$key]??null))throw new \DomainException('Invalid native catalog identifier metadata.');self::identifier($row[$key]);}
            $column=[];foreach(['schema_name','table_name','column_name','sql_type'] as $key)$column[$key]=$row[$key];
            $column['max_length']=self::integer($row['max_length']??null,-1,8000);
            $column['precision']=self::integer($row['precision']??null,0,255);$column['scale']=self::integer($row['scale']??null,0,255);
            foreach(['is_nullable','is_identity','is_computed'] as $key)$column[$key]=self::flag($row[$key]??null);
            foreach(['collation_name','default_definition'] as $key){
                if(!array_key_exists($key,$row)||($row[$key]!==null&&!is_string($row[$key])))throw new \DomainException('Native defaults and collation metadata are required.');
                $column[$key]=$row[$key];
            }
            $columns[]=$column;
        }
        return ['format'=>1,'database'=>$source,'collation'=>$collation,'scope'=>'sys catalog metadata only; no native account/player rows or writes','columns'=>$columns];
    }
    public static function build(array $options,array $installed=[],?callable $factory=null,?callable $environment=null): array
    {
        $options=self::targets($options);$environment=$environment??static function(string $name){return getenv($name);};
        $settings=[];
        foreach(['HOST'=>'SQL_DB_HOST','PORT'=>'SQL_DB_PORT','USER'=>'SQL_DB_USER','PASSWORD'=>'SQL_DB_PASS'] as $suffix=>$key){
            $value=$environment('KAYITO_SQL_'.$suffix);$settings[$suffix]=$value!==false?$value:($installed[$key]??($suffix==='PORT'?'1433':''));
            if(!is_string($settings[$suffix])&&!($suffix==='PORT'&&is_int($settings[$suffix])))throw new \DomainException('SQL connection settings are invalid.');
        }
        $host=$settings['HOST'];
        if(!preg_match('/^(?:\.|[A-Za-z0-9][A-Za-z0-9_.-]{0,252})(?:\\\\[A-Za-z0-9_-]{1,64})?$/D',$host))throw new \DomainException('Use a SQL hostname or named instance; provide the port separately.');
        $port=self::integer($settings['PORT'],1,65535);
        if($settings['USER']===''||strlen($settings['USER'])>128||preg_match('/[\x00-\x1f\x7f]/',$settings['USER'])||$settings['PASSWORD']===''||strlen($settings['PASSWORD'])>1024||strpos($settings['PASSWORD'],"\0")!==false)throw new \DomainException('Set SQL login credentials in installed settings or KAYITO_SQL_USER and KAYITO_SQL_PASSWORD.');
        $dsn='odbc:Driver={SQL Server};Server='.$host.','.$port.';Database='.$options['source'].';';
        $factory=$factory??static function(string $dsn,string $user,string $password){return new \PDO($dsn,$user,$password,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);};
        $pdo=$factory($dsn,$settings['USER'],$settings['PASSWORD']);
        if(!is_object($pdo)||!method_exists($pdo,'prepare'))throw new \RuntimeException('Native SQL metadata connection is unavailable.');
        $snapshot=self::inspect($pdo,$options['source']);
        return KayitoAccountSchema::plan($snapshot,$options['source']);
    }
    public static function sql(array $plan): string
    {
        $source=self::identifier((string)($plan['database']??($plan['source_database']??'')));
        if(($plan['format']??null)!==1||!is_array($plan['batches']??null))throw new \DomainException('Invalid website SQL plan.');
        $sql='-- Kayito WEBENGINE addon plan'."\n".'-- Database: '.$source.'; native table definitions remain unchanged.'."\n"."-- Review before applying. This command did not execute this SQL.\n";
        foreach($plan['batches'] as $batch){
            if(!is_array($batch)||!is_string($batch['id']??null)||!preg_match('/^[a-z0-9_-]+$/D',$batch['id'])||!is_string($batch['sql']??null))throw new \DomainException('Invalid website SQL batch.');
            $sql.="\n-- ".$batch['id']."\n".$batch['sql']."\nGO\n";
        }
        return $sql;
    }
}
