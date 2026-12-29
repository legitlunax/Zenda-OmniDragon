<?php
declare(strict_types=1);
/** Actual editor/Guilds code on sparse native facts in SQLite memory; no MSSQL, installed config or HTTP. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(count($argv)!==1)throw new RuntimeException('This offline fixture takes no arguments.');
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';require $root.'/includes/config/kayito97k.tables.php';
require $root.'/includes/classes/class.guilds.php';
use WebEngine\Backend\Admin\PlayerEditor;
use WebEngine\Backend\Commerce\CreditCurrencies;
$checks=0;
function kayitoAdminCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function kayitoAdminDenied(callable $call,string $label):void{try{$call();}catch(DomainException $expected){kayitoAdminCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
function admincp_e($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture">';}
function admin_players_url($account,$name,$tab){return 'https://fixture.invalid/admincp/?'.http_build_query(['account'=>$account,'name'=>$name,'tab'=>$tab]);}
function admin_players_allowed($module){return false;}
define('__BASE_URL__','https://fixture.invalid/');
define('__PATH_CLASSES__',$root.'/includes/classes/');
final class KayitoAdminPdo {
    public PDO $memory;public array $schema=[],$queries=[],$writes=[];public int $rollbacks=0;
    public function __construct(array $snapshot){
        $this->memory=new PDO('sqlite::memory:');$this->memory->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $this->memory->sqliteCreateCollation('DATABASE_DEFAULT',static function($a,$b){return strcasecmp((string)$a,(string)$b);});
        $this->memory->sqliteCreateFunction('utf16hex',static function($text){return bin2hex(mb_convert_encoding((string)$text,'UTF-16LE','UTF-8'));},1);
        $this->memory->sqliteCreateFunction('hexblob',static function($hex){return hex2bin((string)$hex);},1);
        $this->memory->sqliteCreateFunction('fixtureNow',static function(){return '2026-10-14 15:00:00';},0);
        foreach($snapshot['columns'] as $column)$this->schema[$column['table_name']][$column['column_name']]=['COLUMN_NAME'=>$column['column_name'],'DATA_TYPE'=>$column['sql_type'],'CHARACTER_MAXIMUM_LENGTH'=>$column['max_length'],'IS_NULLABLE'=>$column['is_nullable']?'YES':'NO','identity'=>$column['is_identity']];
        // Numeric account identities belong to the website projection; the frozen native schema has none.
        $this->schema['ZendaWeb_KAYITO_ACCOUNTS']=$this->schema['MEMB_INFO'];
        $this->schema['ZendaWeb_KAYITO_ACCOUNTS']['memb_guid']=['COLUMN_NAME'=>'memb_guid','DATA_TYPE'=>'int','CHARACTER_MAXIMUM_LENGTH'=>4,'IS_NULLABLE'=>'NO'];
        foreach([
            'ZendaWeb_GUILD_SETTINGS'=>['GuildId'=>'int','GuildName'=>'varchar','MasterName'=>'varchar','Admission'=>'varchar','Description'=>'nvarchar','Bulletin'=>'nvarchar'],
            'ZendaWeb_GUILD_REQUESTS'=>['Id'=>'int','GuildId'=>'int','GuildName'=>'varchar','MasterName'=>'varchar','CharacterName'=>'varchar','AccountId'=>'varchar','Kind'=>'varchar','State'=>'varchar','Note'=>'nvarchar','ExpiresAt'=>'datetime','ResolvedAt'=>'datetime'],
            'ZendaWeb_GUILD_CHAT'=>['Id'=>'int','GuildId'=>'int','CharacterName'=>'varchar','AccountId'=>'varchar','Body'=>'nvarchar','CreatedAt'=>'datetime','DeletedAt'=>'datetime'],
            'ZendaWeb_GUILD_AUDIT'=>['Id'=>'int','GuildId'=>'int','Actor'=>'varchar','Action'=>'varchar','Target'=>'varchar','CreatedAt'=>'datetime'],
            'ZendaWeb_CREDITS_CONFIG'=>['config_id'=>'int'],
        ] as $table=>$columns)foreach($columns as $column=>$type)$this->schema[$table][$column]=['COLUMN_NAME'=>$column,'DATA_TYPE'=>$type,'CHARACTER_MAXIMUM_LENGTH'=>1000,'IS_NULLABLE'=>'YES'];
        foreach($this->schema as $table=>$columns){
            if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$table))throw new RuntimeException('Unsafe fixture table.');$parts=[];
            foreach($columns as $column=>$meta){
                if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$column))throw new RuntimeException('Unsafe fixture column.');
                $identity=($meta['identity']??false)||($column==='Id'&&(strpos($table,'WEBENGINE_GUILD_')===0||strpos($table,'ZendaWeb_GUILD_')===0));
                $type=$identity?'INTEGER PRIMARY KEY':(in_array($meta['DATA_TYPE'],['int','bigint','smallint','tinyint','bit'],true)?'INTEGER':(in_array($meta['DATA_TYPE'],['varbinary','binary'],true)?'BLOB':'TEXT'));
                $parts[]='['.$column.'] '.$type.($column==='CreatedAt'?" DEFAULT '2026-10-14 15:00:00'":'');
            }
            $this->memory->exec('CREATE TABLE ['.$table.'] ('.implode(',',$parts).')');
        }
    }
    public function seed(string $table,array $row):void{$sql='INSERT INTO ['.$table.']('.implode(',',array_map(static function($key){return '['.$key.']';},array_keys($row))).') VALUES ('.implode(',',array_fill(0,count($row),'?')).')';$this->memory->prepare($sql)->execute(array_values($row));}
    public function setAttribute($key,$value){return true;}
    public function prepare($sql){return new KayitoAdminStatement($this,$sql);}
    public function beginTransaction(){return $this->memory->beginTransaction();}
    public function inTransaction(){return $this->memory->inTransaction();}
    public function commit(){return $this->memory->commit();}
    public function rollBack(){++$this->rollbacks;return $this->memory->rollBack();}
    public function execute(string $sql,array $args):array{
        $kinds=[];
        $sql=preg_replace_callback('/CONVERT\(nvarchar\(4000\),CONVERT\(varbinary\(8000\),CAST\(\? AS varchar\(1000\)\),2\)\)|CAST\(CAST\(\? AS varchar\(32\)\) AS bigint\)/',static function($match)use(&$kinds){$kinds[]=strpos($match[0],'nvarchar')!==false?'text':'int';return '?';},$sql);
        if($kinds){if(count($kinds)!==count($args))throw new RuntimeException('Unreviewed chunked fixture binding.');foreach($kinds as $index=>$kind)$args[$index]=$kind==='int'?(int)$args[$index]:mb_convert_encoding(hex2bin($args[$index]),'UTF-8','UTF-16LE');}
        $this->queries[]=$sql;
        if(strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false){$table=end($args);return array_values($this->schema[$table]??[]);}
        if(strpos($sql,'SELECT OBJECT_ID(')===0)return [['Installed'=>1,'NativeSchema'=>4]];
        if(strpos($sql,'SELECT COLUMNPROPERTY(OBJECT_ID(')===0){$table=substr($args[0],4);return [['IsIdentity'=>!empty($this->schema[$table][$args[1]]['identity'])?1:0]];}
        if(strpos($sql,'.sys.columns c JOIN ')!==false)return [['IsIdentity'=>!empty($this->schema[$args[1]][$args[2]]['identity'])?1:0]];
        if(strpos($sql,'sys.foreign_key_columns')!==false)return []; // Reviewed native Kayito catalog has no foreign keys.
        if(strpos($sql,'DECLARE @r int; EXEC @r=sys.sp_getapplock')===0)return [];
        if(strpos($sql,"UPDATE r SET State='expired'")===0)return []; // Housekeeping is a website-only memory no-op; no pending fixtures.
        $sql=preg_replace('/\[[^\]]+\]\.\[?dbo\]?\./','',$sql);$sql=str_replace(['dbo.','[dbo].'],'',$sql);
        $sql=preg_replace('/ WITH \((?:UPDLOCK,)?HOLDLOCK\)/','',$sql);
        $sql=preg_replace('/^SELECT TOP [0-9]+ /','SELECT ',$sql);
        $sql=str_replace(['COLLATE Latin1_General_CI_AS','SYSUTCDATETIME()',"N'"],['COLLATE NOCASE','fixtureNow()',"'"],$sql);
        $sql=preg_replace('/CONVERT\(varchar\(8000\),CONVERT\(varbinary\(4000\),(.*?)\),2\)/','utf16hex($1)',$sql);
        $sql=preg_replace('/CONVERT\(varbinary\(32\),CONVERT\(varchar\(64\),\?\),2\)/','CAST(hexblob(?) AS BLOB)',$sql);
        $sql=preg_replace('/CONVERT\(varchar\((?:64|8000)\),\s*([A-Za-z0-9_.\[\]]+),\s*2\)/','hex($1)',$sql);
        $sql=str_replace('DATALENGTH(','length(',$sql);
        if(preg_match('/^(?:INSERT|UPDATE|DELETE) /',$sql))$this->writes[]=$sql;
        $statement=$this->memory->prepare($sql);foreach(array_values($args) as $index=>$value)$statement->bindValue($index+1,$value,$value===null?PDO::PARAM_NULL:(is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR));
        $statement->execute();$rows=$statement->fetchAll(PDO::FETCH_ASSOC);$statement->closeCursor();return $rows;
    }
}
final class KayitoAdminStatement {
    private KayitoAdminPdo $pdo;private string $sql;private array $bound=[],$rows=[];
    public function __construct($pdo,$sql){$this->pdo=$pdo;$this->sql=$sql;}
    public function bindValue($position,$value,$type){$this->bound[$position-1]=$value;return true;}
    public function execute($args=null){$this->rows=$this->pdo->execute($this->sql,$args??$this->bound);return true;}
    public function fetchAll($mode){return $this->rows;}
    public function closeCursor(){return true;}
    public function rowCount(){return 1;}
}
final class KayitoAdminCurrencyDatabase {
    public KayitoAdminPdo $db;public function __construct($db){$this->db=$db;}
    public function fetchAllOrFail($sql,$args=[]){return $this->db->execute($sql,$args);}
}
$previous=set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
try{
    $snapshot=json_decode(file_get_contents($root.'/dev/fixtures/kayito97k-live-schema.json'),true,64,JSON_THROW_ON_ERROR);
    $nativeAccounts=array_filter($snapshot['columns'],static function($column){return $column['table_name']==='MEMB_INFO'&&$column['column_name']==='memb_guid';});
    kayitoAdminCheck(!$nativeAccounts,'The numeric website identity fixture does not pretend the game has a native member ID.');
    $pdo=new KayitoAdminPdo($snapshot);$nextIdentity=100;
    foreach(['Owner'=>'MasterOne','Candidate'=>'JoinHero','Creator'=>'CreateHero','Other'=>'OtherHero'] as $account=>$name){
        $native=['memb___id'=>$account,'memb__pwd'=>'fixture','memb_name'=>$account,'mail_addr'=>$account.'@fixture.invalid','sno__numb'=>'1111111111111','bloc_code'=>'0','AccountLevel'=>0,'AccountExpireDate'=>'1900-01-01 00:00:00'];
        $pdo->seed('MEMB_INFO',$native);$pdo->seed('ZendaWeb_KAYITO_ACCOUNTS',$native+['memb_guid'=>++$nextIdentity]);
        $pdo->seed('MEMB_STAT',['memb___id'=>$account,'ConnectStat'=>0]);
        $pdo->seed('AccountCharacter',['Id'=>$account,'GameID1'=>$name,'GameIDC'=>$name]);
        $pdo->seed('Character',['AccountID'=>$account,'Name'=>$name,'Class'=>0,'cLevel'=>400,'Experience'=>0,'ResetCount'=>7,'GrandResetCount'=>2,'LevelUpPoint'=>20,'Strength'=>100,'Dexterity'=>200,'Vitality'=>300,'Energy'=>400,'Money'=>100000,'MapNumber'=>0,'MapPosX'=>125,'MapPosY'=>125,'PkCount'=>0,'PkLevel'=>3,'PkTime'=>0,'CtlCode'=>0,'Inventory'=>str_repeat(chr(255),760),'MagicList'=>null,'Quest'=>null]);
    }
    $pdo->seed('Guild',['Number'=>1,'G_Name'=>'Alpha','G_Master'=>'MasterOne','G_Mark'=>str_repeat(chr(170),32),'G_Score'=>500,'G_Notice'=>'Native notice']);
    $pdo->seed('GuildMember',['Name'=>'MasterOne','G_Name'=>'Alpha','G_Status'=>128]);
    foreach(['OptionData','ResetInfo','RankingBloodCastle','RankingDevilSquare'] as $table)$pdo->seed($table,['Name'=>'MasterOne']);
    $web=['server_files'=>'kayito97k','SQL_DB_NAME'=>'MuOnline97k','SQL_USE_2_DB'=>false];
    $configuration=[];require $root.'/includes/config/compatibility.php';$adapter=$webengine['file_compatibility']['kayito97k'];
    $wallet=new CreditCurrencies(new KayitoAdminCurrencyDatabase($pdo),$web);
    $editor=new PlayerEditor($pdo,$web,[],[],$custom['character_class'],$wallet,$adapter);
    kayitoAdminCheck((int)$editor->account('Owner')['memb_guid']===101&&!isset($pdo->schema['MEMB_INFO']['memb_guid']),'Admin account reads accept a website identity projection without adding a native account column.');
    kayitoAdminCheck(count($editor->characters('Owner'))===1&&$editor->characterOwner('MasterOne')==='Owner','Admin character reads retain native ownership.');
    $before=count($pdo->queries);kayitoAdminCheck($editor->fields('master')===[]&&$editor->group('master','Owner','MasterOne')['row']===null&&count($pdo->queries)===$before,'Unavailable master progression is hidden without querying a phantom table.');
    kayitoAdminCheck(!isset($editor->fields('stats')['command'])&&!isset($editor->fields('access')['account_control'])&&$editor->fields('coins')===[],'Admin fields reflect native four stats, access flag and absent cash shop.');
    $progression=$editor->fields('progression');
    kayitoAdminCheck($progression['grand_resets']['column']==='GrandResetCount'&&$progression['zen']['max']==='2147483647','Admin progression maps native grand resets and signed int Zen limit.');
    $state=$editor->group('progression','Owner','MasterOne');$values=[];foreach($state['fields'] as $key=>$field)$values[$key]=(string)$state['row'][$field['column']];$values['zen']='2147483648';
    kayitoAdminDenied(static function()use($editor,$state,$values){$editor->save('Owner','MasterOne','progression',$values,$state['version']);},'Admin rejects Zen beyond native int storage and rolls back.');
    foreach([str_repeat(chr(255),759),str_repeat(chr(255),761),str_repeat(chr(255),120).str_repeat(chr(0),10).str_repeat(chr(255),630)] as $inventory){
        $pdo->memory->prepare('UPDATE Character SET Inventory=? WHERE Name=?')->execute([$inventory,'MasterOne']);$state=$editor->group('identity','Owner','MasterOne');
        kayitoAdminDenied(static function()use($editor,$state){$editor->save('Owner','MasterOne','identity',['class'=>'16','reset_class_progress'=>'1'],$state['version']);},'Admin class change rejects malformed or occupied complete native inventory.');
    }
    $pdo->memory->prepare('UPDATE Character SET Inventory=? WHERE Name=?')->execute([str_repeat(chr(255),760),'MasterOne']);$state=$editor->group('identity','Owner','MasterOne');
    $editor->save('Owner','MasterOne','identity',['class'=>'16','reset_class_progress'=>'1'],$state['version']);
    kayitoAdminCheck((int)$pdo->memory->query("SELECT Class FROM Character WHERE Name='MasterOne'")->fetchColumn()===16,'Admin class change accepts an exactly empty native 760-byte inventory.');
    $state=$editor->group('identity','Owner','MasterOne');$editor->save('Owner','MasterOne','identity',['class'=>'16','new_name'=>'RenamedOne'],$state['version']);
    foreach(['OptionData','ResetInfo','RankingBloodCastle','RankingDevilSquare','GuildMember'] as $table)kayitoAdminCheck($pdo->memory->query('SELECT Name FROM ['.$table.']')->fetchColumn()==='RenamedOne','Admin rename preserves native reference: '.$table);
    kayitoAdminCheck($pdo->memory->query("SELECT GameID1 FROM AccountCharacter WHERE Id='Owner'")->fetchColumn()==='RenamedOne'&&$pdo->memory->query("SELECT G_Master FROM Guild WHERE Number=1")->fetchColumn()==='RenamedOne','Admin rename updates native account slot and guild master references.');
    kayitoAdminCheck((int)$editor->account('Owner')['memb_guid']===101&&$editor->characterOwner('RenamedOne')==='Owner','Native rename preserves website account identity and game ownership.');
    kayitoAdminCheck(!is_file($root.'/admincp/inc/omnidragon-editor-forms.php'),'Alternate player forms remain removed.');
    $settings=['active'=>true,'creation_enabled'=>true,'native_writes_enabled'=>true,'recruitment_enabled'=>true,'min_create_level'=>200,'min_join_level'=>50,'max_members'=>80,'max_battle_masters'=>2,'request_days'=>7,'chat_cooldown_seconds'=>5];
    $guilds=new Guilds($pdo,$settings,$web);
    kayitoAdminCheck($guilds->config('max_members')===40&&(new Guilds($pdo,array_replace($settings,['max_members'=>20]),$web))->config('max_members')===20,'Guild member capacity respects native forty-member maximum while preserving lower configured limits.');
    kayitoAdminCheck(count($guilds->characters('Owner'))===1&&$guilds->characters("Owner' OR 1=1 --")===[],'Guild character selection remains account scoped and bound.');
    $home=$guilds->home('Owner','RenamedOne');
    kayitoAdminCheck($home['master']&&$home['relations']===[]&&$home['guild']['G_Union']===0&&$home['guild']['GuildPoint']===0,'Guild home retains native guild/member data and neutral absent relationships.');
    kayitoAdminDenied(static function()use($guilds){$guilds->home('Candidate','RenamedOne');},'Foreign account cannot read private guild home.');
    kayitoAdminCheck(count($guilds->directory('',1))===1&&$guilds->inbox('Candidate','JoinHero')===[],'Guild directory/inbox operate on native sparse views and website ledgers.');
    $guilds->act('Candidate','JoinHero','join',['guild'=>1]);
    kayitoAdminCheck($guilds->home('Candidate','JoinHero')['guild']['G_Name']==='Alpha','Guild join persists native membership without nonexistent level/counter columns.');
    foreach(['32','64'] as $rank){$before=count($pdo->queries);kayitoAdminDenied(static function()use($guilds,$rank){$guilds->act('Owner','RenamedOne','rank',['guild'=>1,'target'=>'JoinHero','rank'=>$rank]);},'Native classic guild rejects unavailable advanced ranks.');kayitoAdminCheck(count($pdo->queries)===$before,'Unavailable guild rank rejects before a transaction or query.');}
    $guilds->act('Owner','RenamedOne','rank',['guild'=>1,'target'=>'JoinHero','rank'=>'0']);
    kayitoAdminCheck((int)$pdo->memory->query("SELECT G_Status FROM GuildMember WHERE Name='JoinHero'")->fetchColumn()===0,'Native guild member status remains supported.');
    $home=$guilds->home('Owner','RenamedOne');$gid=1;$recruitmentEnabled=true;$modes=['open'=>'Open','approval'=>'Approval','invite'=>'Invite'];$actionLabels=[];
    $ge=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};$moduleTabs=static function($group,$items){};$form=static function($action,$guild,$extra=[]){echo '<form><input name="action" value="'.$action.'">';};
    ob_start();require $root.'/modules/usercp/guilds/manage.php';$manage=ob_get_clean();
    kayitoAdminCheck(strpos($manage,'<option value="32"')===false&&strpos($manage,'<option value="64"')===false&&strpos($manage,'Assistant Master')===false&&strpos($manage,'<option value="0"')!==false,'Actual guild management view exposes only native member roles.');
    $pdo->memory->exec("UPDATE MEMB_STAT SET ConnectStat=1 WHERE memb___id='Candidate'");
    kayitoAdminDenied(static function()use($guilds){$guilds->act('Candidate','JoinHero','leave',['guild'=>1]);},'Native guild writes preserve offline confirmation.');
    $pdo->memory->exec("UPDATE MEMB_STAT SET ConnectStat=0 WHERE memb___id='Candidate'");$guilds->act('Candidate','JoinHero','leave',['guild'=>1]);
    kayitoAdminCheck($guilds->home('Candidate','JoinHero')===null,'Guild leave removes only native membership.');
    $guilds->act('Creator','CreateHero','create',['guild_name'=>'Gamma','admission'=>'open','emblem'=>'blue']);
    $created=$guilds->home('Creator','CreateHero');
    kayitoAdminCheck($created['master']&&$created['guild']['G_Name']==='Gamma'&&(int)$created['members'][0]['G_Status']===128,'Guild creation forwards sparse native identity/mark/member fields through the companion layout.');
    $nativeWrites=array_filter($pdo->writes,static function($sql){return preg_match('/^(?:INSERT INTO|UPDATE|DELETE FROM) \[?(?:Guild|GuildMember)\]?\b/',$sql)===1;});
    foreach($nativeWrites as $sql)kayitoAdminCheck(!preg_match('/\b(?:G_Union|G_Rival|G_Level|G_Count|MemberCount|GuildPoint)\b/',$sql),'A native guild mutation never writes a nonexistent optional field.');
    kayitoAdminCheck(!$pdo->inTransaction()&&$pdo->rollbacks>=5,'Denied sparse operations leave no open transaction and restore state.');
    echo 'PASS: '.$checks.' Kayito Admin/Guilds checks. Native sparse SQLite facts and website-only identity/ledgers.'.PHP_EOL;
}finally{restore_error_handler();}
