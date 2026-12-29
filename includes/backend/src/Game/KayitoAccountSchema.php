<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/** Website-owned account objects in the native database; native tables are never altered. */
final class KayitoAccountSchema
{
    private const OWNER='webengine-kayito-v1';
    private const SETTINGS='ZendaWeb_KAYITO_SETTINGS';
    private const IDS='ZendaWeb_KAYITO_ACCOUNT_IDS';
    private const ENSURE='ZendaWeb_KAYITO_ENSURE_ACCOUNT';
    private const ACCOUNTS='ZendaWeb_KAYITO_ACCOUNTS';
    private const TYPES=['bigint','binary','bit','char','date','datetime','datetime2','decimal','float','image','int','money','nchar','ntext','numeric','nvarchar','real','smalldatetime','smallint','smallmoney','text','time','tinyint','uniqueidentifier','varbinary','varchar'];
    private static function name(string $value):string
    {
        if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value))throw new \DomainException('Use a simple SQL identifier of up to 128 characters.');
        return $value;
    }
    private static function id(string $value):string{return '['.self::name($value).']';}
    private static function literal(string $value):string{return "N'".str_replace("'","''",$value)."'";}
    private static function fail(string $message):string{return 'THROW 51097,'.self::literal($message).",1;";}
    private static function defaultExpression(?string $expression):?string
    {
        if($expression===null||$expression==='')return null;
        if(strlen($expression)>512)throw new \DomainException('Native account default is too long.');
        $value=trim($expression);
        while(strlen($value)>1&&$value[0]==='('&&substr($value,-1)===')')$value=trim(substr($value,1,-1));
        if(!preg_match('/^(?:[-+]?[0-9]+(?:\.[0-9]+)?|getdate\(\)|N?\'(?:[^\']|\'\')*\'|0x[0-9a-f]+)$/iD',$value))throw new \DomainException('Native account default requires a separately reviewed expression.');
        return $expression;
    }
    private static function catalog(array $snapshot,string $source):array
    {
        if(($snapshot['format']??null)!==1||($snapshot['database']??null)!==$source||!is_array($snapshot['columns']??null)||!$snapshot['columns']||count($snapshot['columns'])>4096)throw new \DomainException('Invalid native schema snapshot.');
        $tables=[];$seen=[];
        foreach($snapshot['columns'] as $column){
            if(!is_array($column)||($column['schema_name']??null)!=='dbo')throw new \DomainException('Only reviewed dbo native tables are supported.');
            $table=self::name((string)($column['table_name']??''));$name=self::name((string)($column['column_name']??''));
            if(stripos($table,'WEBENGINE_')===0||stripos($table,'ZendaWeb_')===0)continue;
            $key=strtolower($table.'.'.$name);
            if(isset($seen[$key]))throw new \DomainException('Ambiguous native table or column names.');
            foreach($tables as $existing=>$unused)if(strcasecmp($existing,$table)===0&&$existing!==$table)throw new \DomainException('Ambiguous native table names.');
            $seen[$key]=true;
            if(!in_array($column['sql_type']??null,self::TYPES,true)||!is_int($column['max_length']??null)||$column['max_length'] < -1||$column['max_length']>8000)throw new \DomainException('Invalid native column type or length.');
            foreach(['is_nullable','is_identity','is_computed'] as $flag)if(!is_bool($column[$flag]??null))throw new \DomainException('Invalid native column flag.');
            if($table==='MEMB_INFO'){
                if($column['is_identity']||$column['is_computed']||strtolower($name)==='memb_guid')throw new \DomainException('Unexpected native account identity or computed column.');
                if(!array_key_exists('default_definition',$column)||($column['default_definition']!==null&&!is_string($column['default_definition'])))throw new \DomainException('Native account default metadata is required.');
                $column['default_definition']=self::defaultExpression($column['default_definition']);
            }
            $tables[$table][$name]=$column;
        }
        if(!isset($tables['MEMB_INFO']['memb___id']))throw new \DomainException('Native account mapping is missing.');
        $account=$tables['MEMB_INFO']['memb___id'];
        if($account['sql_type']!=='varchar'||$account['max_length']!==10||$account['is_nullable'])throw new \DomainException('Native usernames must be non-null varchar(10).');
        foreach(['memb__pwd','memb_name','mail_addr','sno__numb','AccountLevel','AccountExpireDate','bloc_code','Bloc_Expire'] as $name)if(!isset($tables['MEMB_INFO'][$name]))throw new \DomainException('Native account column metadata is incomplete.');
        $collation=self::name((string)($account['collation_name']??''));
        uksort($tables,'strcasecmp');
        return [$tables,$collation];
    }
    private static function marker(string $source):string
    {
        return "IF OBJECT_ID(N'dbo.".self::SETTINGS."',N'U') IS NULL ".self::fail('Website database is not owned by this Kayito setup.')."\n".
            'IF (SELECT COUNT(*) FROM dbo.'.self::id(self::SETTINGS).')<>1 OR NOT EXISTS (SELECT 1 FROM dbo.'.self::id(self::SETTINGS).' WHERE [id]=1 AND [OwnerTag]='.self::literal(self::OWNER).' AND [Format]=1 AND [source_database]='.self::literal($source).') '.self::fail('Website database ownership or native source does not match.');
    }
    private static function batch(string $id,string $database,string $sql):array{return ['id'=>$id,'database'=>$database,'sql'=>$sql];}
    private static function addonBatch(string $id,string $source,string $sql):array
    {return self::batch($id,$source,'USE '.self::id($source).";\n".self::marker($source)."\nSET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;\n".$sql);}
    private static function module(string $sql):string{return 'EXEC('.self::literal($sql).');';}
    private static function objectGuard(string $name,string $type):string
    {return 'IF OBJECT_ID('.self::literal('dbo.'.$name).') IS NOT NULL AND OBJECT_ID('.self::literal('dbo.'.$name).','.self::literal($type).') IS NULL '.self::fail('An unexpected website object occupies a planned name.')."\n";}
    public static function plan(array $snapshot,?string $source=null):array
    {
        $source=self::name($source??(string)($snapshot['database']??''));
        if(in_array(strtolower($source),['master','model','msdb','tempdb'],true))throw new \DomainException('Use the selected non-system native game database.');
        [$tables,$collation]=self::catalog($snapshot,$source);
        $hash=hash('sha256',json_encode([$source,$tables,$collation],JSON_THROW_ON_ERROR));$native=self::id($source).'.[dbo].';
        $settings='CREATE TABLE dbo.'.self::id(self::SETTINGS).' ([id] tinyint NOT NULL CONSTRAINT [PK_ZendaWeb_KAYITO_SETTINGS] PRIMARY KEY CHECK ([id]=1),[OwnerTag] varchar(32) NOT NULL,[Format] int NOT NULL,[source_database] nvarchar(128) NOT NULL,[SchemaHash] char(64) NOT NULL);' ."\n".
            'INSERT INTO dbo.'.self::id(self::SETTINGS).' ([id],[OwnerTag],[Format],[source_database],[SchemaHash]) VALUES (1,'.self::literal(self::OWNER).',1,'.self::literal($source).','.self::literal($hash).');';
        $guard=self::schemaGuard($tables,$source);
        $sql='USE '.self::id($source).";\nSET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;\n".$guard."\n".self::objectGuard(self::SETTINGS,'U').
            "IF OBJECT_ID(N'dbo.".self::SETTINGS."',N'U') IS NULL\nBEGIN\n".$settings."\nEND;\n".self::marker($source);
        $batches=[self::batch('webengine-addon-ownership',$source,$sql)];
        $identity=self::objectGuard(self::IDS,'U')."IF OBJECT_ID(N'dbo.".self::IDS."',N'U') IS NULL\nCREATE TABLE dbo.".self::id(self::IDS).' ([MemberID] int IDENTITY(1,1) NOT NULL CONSTRAINT [PK_ZendaWeb_KAYITO_ACCOUNT_IDS] PRIMARY KEY,[AccountID] varchar(10) COLLATE '.$collation.' NOT NULL CONSTRAINT [UQ_ZendaWeb_KAYITO_ACCOUNT_IDS] UNIQUE);' ."\n".
            "DECLARE @IdentityObject int=OBJECT_ID(N'dbo.".self::IDS."',N'U');\n".
            "IF (SELECT COUNT(*) FROM sys.columns WHERE object_id=@IdentityObject)<>2 OR NOT EXISTS(SELECT 1 FROM sys.columns c JOIN sys.types t ON t.user_type_id=c.user_type_id WHERE c.object_id=@IdentityObject AND c.name=N'MemberID' AND t.name=N'int' AND c.is_identity=1 AND c.is_nullable=0 AND c.is_computed=0) OR NOT EXISTS(SELECT 1 FROM sys.columns c JOIN sys.types t ON t.user_type_id=c.user_type_id WHERE c.object_id=@IdentityObject AND c.name=N'AccountID' AND t.name=N'varchar' AND c.max_length=10 AND c.is_nullable=0 AND c.is_identity=0 AND c.is_computed=0 AND c.collation_name=".self::literal($collation).') '.self::fail('Website identity storage differs from the reviewed layout.')."\n".
            "IF NOT EXISTS(SELECT 1 FROM sys.indexes i JOIN sys.index_columns k ON k.object_id=i.object_id AND k.index_id=i.index_id AND k.key_ordinal=1 JOIN sys.columns c ON c.object_id=k.object_id AND c.column_id=k.column_id WHERE i.object_id=@IdentityObject AND i.is_primary_key=1 AND i.is_disabled=0 AND c.name=N'MemberID' AND (SELECT COUNT(*) FROM sys.index_columns x WHERE x.object_id=i.object_id AND x.index_id=i.index_id AND x.key_ordinal>0)=1) OR NOT EXISTS(SELECT 1 FROM sys.indexes i JOIN sys.index_columns k ON k.object_id=i.object_id AND k.index_id=i.index_id AND k.key_ordinal=1 JOIN sys.columns c ON c.object_id=k.object_id AND c.column_id=k.column_id WHERE i.object_id=@IdentityObject AND i.is_unique=1 AND i.is_disabled=0 AND i.ignore_dup_key=0 AND i.filter_definition IS NULL AND c.name=N'AccountID' AND (SELECT COUNT(*) FROM sys.index_columns x WHERE x.object_id=i.object_id AND x.index_id=i.index_id AND x.key_ordinal>0)=1) ".self::fail('Website identity keys differ from the reviewed layout.');
        $batches[]=self::addonBatch('website-account-identities',$source,$identity);
        $projection=[];foreach($tables['MEMB_INFO'] as $name=>$column)$projection[]='n.'.self::id($name);
        $projection[]='w.[MemberID] AS [memb_guid]';
        $from=$native.'[MEMB_INFO] n LEFT JOIN dbo.'.self::id(self::IDS).' w ON w.[AccountID]=n.[memb___id]';
        $view='CREATE OR ALTER VIEW dbo.'.self::id(self::ACCOUNTS).' AS SELECT '.implode(',',$projection).' FROM '.$from.';';
        $batches[]=self::addonBatch('webengine-account-view',$source,self::objectGuard(self::ACCOUNTS,'V').self::module($view));
        $ensure=self::ensureProcedure($native);
        $batches[]=self::addonBatch('ensure-account-identity',$source,self::objectGuard(self::ENSURE,'P').self::module($ensure));
        foreach(self::accountTriggers($tables['MEMB_INFO'],$native) as $event=>$trigger)$batches[]=self::addonBatch('account-'.$event.'-trigger',$source,self::objectGuard('ZendaWeb_KAYITO_ACCOUNTS_'.strtoupper($event),'TR').self::module($trigger));
        $batches[]=self::addonBatch('complete-schema-marker',$source,'UPDATE dbo.'.self::id(self::SETTINGS).' SET [SchemaHash]='.self::literal($hash).' WHERE [id]=1;');
        return ['format'=>1,'source_database'=>$source,'database'=>$source,'account_view'=>self::ACCOUNTS,'source_collation'=>$collation,'schema_hash'=>$hash,'batches'=>$batches];
    }
    private static function schemaGuard(array $tables,string $source):string
    {
        $rows=[];foreach($tables as $table=>$columns)foreach($columns as $name=>$column)$rows[]='('.implode(',',[self::literal($table),self::literal($name),self::literal($column['sql_type']),(string)$column['max_length'],$column['is_nullable']?'1':'0',$column['is_identity']?'1':'0',$column['is_computed']?'1':'0']).')';
        $prefix=self::id($source).'.sys.';
        $defaults=[];foreach($tables['MEMB_INFO'] as $name=>$column)$defaults[]='('.self::literal($name).','.self::literal($column['default_definition']??'').','.self::literal((string)($column['collation_name']??'')).')';
        return 'IF DB_ID('.self::literal($source).') IS NULL '.self::fail('Native game database is unavailable.')."\n".
            'DECLARE @Expected TABLE (TableName nvarchar(128),ColumnName nvarchar(128),TypeName nvarchar(128),MaxLength int,Nullable bit,IdentityColumn bit,Computed bit);' ."\n".
            'INSERT INTO @Expected VALUES '.implode(",\n",$rows).";\n".
            'IF EXISTS (SELECT 1 FROM @Expected e LEFT JOIN '.$prefix.'schemas s ON s.name=N\'dbo\' LEFT JOIN '.$prefix.'tables t ON t.schema_id=s.schema_id AND t.name=e.TableName LEFT JOIN '.$prefix.'columns c ON c.object_id=t.object_id AND c.name=e.ColumnName LEFT JOIN '.$prefix.'types ty ON ty.user_type_id=c.user_type_id WHERE c.object_id IS NULL OR ty.name<>e.TypeName OR c.max_length<>e.MaxLength OR c.is_nullable<>e.Nullable OR c.is_identity<>e.IdentityColumn OR c.is_computed<>e.Computed) '.self::fail('Native schema changed; regenerate and review the website plan.')."\n".
            'IF EXISTS (SELECT 1 FROM '.$prefix.'tables t JOIN '.$prefix.'schemas s ON s.schema_id=t.schema_id JOIN '.$prefix.'columns c ON c.object_id=t.object_id WHERE s.name=N\'dbo\' AND t.name NOT LIKE N\'WEBENGINE[_]%\' AND t.name NOT LIKE N\'ZendaWeb[_]%\' AND NOT EXISTS (SELECT 1 FROM @Expected e WHERE e.TableName=t.name AND e.ColumnName=c.name)) '.self::fail('Native schema has unreviewed columns or tables.')."\n".
            'DECLARE @AccountDefaults TABLE (ColumnName nvarchar(128),DefaultDefinition nvarchar(512),CollationName nvarchar(128)); INSERT INTO @AccountDefaults VALUES '.implode(',',$defaults).";\n".
            'IF EXISTS (SELECT 1 FROM @AccountDefaults e JOIN '.$prefix.'schemas s ON s.name=N\'dbo\' JOIN '.$prefix.'tables t ON t.schema_id=s.schema_id AND t.name=N\'MEMB_INFO\' JOIN '.$prefix.'columns c ON c.object_id=t.object_id AND c.name=e.ColumnName LEFT JOIN '.$prefix.'default_constraints d ON d.object_id=c.default_object_id WHERE ISNULL(d.definition,N\'\')<>e.DefaultDefinition OR ISNULL(c.collation_name,N\'\')<>e.CollationName) '.self::fail('Native account defaults or collation changed; regenerate the plan.');
    }
    private static function ensureProcedure(string $native):string
    {
        return 'CREATE OR ALTER PROCEDURE dbo.'.self::id(self::ENSURE)." @AccountID varchar(10)\nAS\nBEGIN\nSET NOCOUNT ON;\nDECLARE @OwnTransaction bit=0,@Canonical varchar(10),@MemberID int;\nIF @@TRANCOUNT=0 BEGIN BEGIN TRANSACTION; SET @OwnTransaction=1; END;\nBEGIN TRY\n".
            "DECLARE @Accounts TABLE (AccountID varchar(10));\nINSERT INTO @Accounts SELECT TOP 2 [memb___id] FROM ".$native."[MEMB_INFO] WITH (UPDLOCK,HOLDLOCK) WHERE [memb___id]=@AccountID;\n".
            'IF (SELECT COUNT(*) FROM @Accounts)<>1 '.self::fail('Native account is missing or ambiguous.')."\nSELECT @Canonical=AccountID FROM @Accounts;\n".
            'IF NOT EXISTS (SELECT 1 FROM dbo.'.self::id(self::IDS).' WITH (UPDLOCK,HOLDLOCK) WHERE [AccountID]=@Canonical) INSERT INTO dbo.'.self::id(self::IDS)." ([AccountID]) VALUES (@Canonical);\n".
            'SELECT @MemberID=[MemberID] FROM dbo.'.self::id(self::IDS)." WHERE [AccountID]=@Canonical;\nIF @OwnTransaction=1 COMMIT TRANSACTION;\nSELECT @MemberID AS [memb_guid];\nEND TRY\nBEGIN CATCH\nIF @OwnTransaction=1 AND XACT_STATE()<>0 ROLLBACK TRANSACTION;\nTHROW;\nEND CATCH;\nEND;";
    }
    private static function accountTriggers(array $columns,string $native):array
    {
        $table=$native.'[MEMB_INFO]';$fields=[];$values=[];$updates=[];
        foreach($columns as $name=>$column){
            $field=self::id($name);$fields[]=$field;
            $default=$column['default_definition'];
            $values[]=(!$column['is_nullable']&&$default!==null)?'COALESCE(i.'.$field.','.$default.')':'i.'.$field;
            if($name!=='memb___id')$updates[]='IF UPDATE('.$field.') UPDATE n SET '.$field.'=i.'.$field.' FROM '.$table.' n JOIN inserted i ON i.[memb___id]=n.[memb___id];';
        }
        $head=static function(string $event):string{return 'CREATE OR ALTER TRIGGER dbo.'.self::id('ZendaWeb_KAYITO_ACCOUNTS_'.strtoupper($event)).' ON dbo.'.self::id(self::ACCOUNTS).' INSTEAD OF '.strtoupper($event)." AS\nBEGIN\nSET NOCOUNT ON;\nIF NOT EXISTS(SELECT 1 FROM ".($event==='delete'?'deleted':'inserted').") RETURN;\n";};
        $duplicate='IF EXISTS (SELECT [memb___id] FROM inserted GROUP BY [memb___id] HAVING COUNT(*)<>1) '.self::fail('Duplicate account names are not accepted.')."\n";
        $insert=$head('insert').$duplicate.'IF EXISTS(SELECT 1 FROM inserted WHERE [memb_guid] IS NOT NULL) '.self::fail('Website account identity cannot be supplied.')."\n".
            'IF EXISTS(SELECT 1 FROM inserted i JOIN '.$table.' n WITH (UPDLOCK,HOLDLOCK) ON n.[memb___id]=i.[memb___id]) '.self::fail('Native account already exists.')."\n".
            'INSERT INTO '.$table.' ('.implode(',',$fields).') SELECT '.implode(',',$values)." FROM inserted i;\n".
            'INSERT INTO dbo.'.self::id(self::IDS).' ([AccountID]) SELECT n.[memb___id] FROM '.$table.' n WITH (UPDLOCK,HOLDLOCK) JOIN inserted i ON i.[memb___id]=n.[memb___id] WHERE NOT EXISTS(SELECT 1 FROM dbo.'.self::id(self::IDS)." w WITH (UPDLOCK,HOLDLOCK) WHERE w.[AccountID]=n.[memb___id]);\nEND;";
        $update=$head('update').'IF UPDATE([memb___id]) OR UPDATE([memb_guid]) '.self::fail('Account username and website identity are immutable.')."\n".$duplicate.
            'IF EXISTS(SELECT 1 FROM inserted i WHERE (SELECT COUNT(*) FROM '.$table.' n WITH (UPDLOCK,HOLDLOCK) WHERE n.[memb___id]=i.[memb___id])<>1) '.self::fail('Native account is missing or ambiguous.')."\n".
            implode("\n",$updates)."\nEND;";
        $delete=$head('delete').'IF EXISTS(SELECT 1 FROM deleted d WHERE (SELECT COUNT(*) FROM '.$table.' n WITH (UPDLOCK,HOLDLOCK) WHERE n.[memb___id]=d.[memb___id])<>1) '.self::fail('Native account is missing or ambiguous.')."\n".
            'DELETE n FROM '.$table." n JOIN deleted d ON d.[memb___id]=n.[memb___id];\n".
            'DELETE w FROM dbo.'.self::id(self::IDS)." w JOIN deleted d ON d.[memb___id]=w.[AccountID];\nEND;";
        return ['insert'=>$insert,'update'=>$update,'delete'=>$delete];
    }
}
