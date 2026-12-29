<?php
declare(strict_types=1);
/** Generated setup addon contracts on catalog/DDL facades; never connects to SQL or reads installed settings. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (count($argv)!==1) throw new RuntimeException('This fixture takes no arguments.');
$root=dirname(__DIR__,2);
require_once $root.'/install/lib/SetupSchema.php';
require_once $root.'/install/lib/SetupKayitoSchema.php';
require_once $root.'/install/lib/SetupAccounts.php';
require_once $root.'/includes/backend/src/Integrity/CanonicalContent.php';

$checks=0;
function kayitoSetupSchemaCheck(bool $ok,string $label):void { global $checks; if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; }
function kayitoSetupSchemaReject(callable $work,string $label):void {
    try { $work(); } catch (SetupSchemaException $error) { kayitoSetupSchemaCheck(true,$label); return; }
    throw new RuntimeException('FAIL: '.$label);
}

final class KayitoSetupCatalogStatement
{
    private KayitoSetupCatalog $owner;
    private array $rows;
    public function __construct(KayitoSetupCatalog $owner,array $rows) { $this->owner=$owner; $this->rows=$rows; }
    public function execute():bool { return true; }
    public function fetchAll($mode):array { return $this->rows; }
    public function closeCursor():bool { ++$this->owner->closes; return true; }
}
final class KayitoSetupCatalog
{
    public array $snapshot,$queries=array();
    public string $database;
    public int $closes=0;
    public bool $active=false;
    public function __construct(array $snapshot) { $this->snapshot=$snapshot; $this->database=$snapshot['database']; }
    public function inTransaction():bool { return $this->active; }
    public function prepare(string $sql):KayitoSetupCatalogStatement {
        if (!$this->active) throw new RuntimeException('Catalog revalidation must use the owning transaction.');
        if (strpos($sql,'SELECT DB_NAME()')===0) $rows=array(array('database_name'=>$this->database,'collation_name'=>$this->snapshot['collation']));
        elseif (strpos($sql,'FROM sys.tables')!==false && strpos($sql,'LEFT JOIN sys.default_constraints')!==false) $rows=$this->snapshot['columns'];
        else throw new RuntimeException('An unreviewed catalog query was requested.');
        $this->queries[]=$sql;
        return new KayitoSetupCatalogStatement($this,$rows);
    }
}
final class KayitoSetupMemoryDb
{
    public object $state;
    public KayitoSetupCatalog $db;
    public array $owners=array(),$reads=array();
    public int $commits=0,$rollbacks=0;
    public ?string $failOn=null;
    public bool $missingViewColumn=false;
    public function __construct(array $snapshot,?object $state=null) {
        $this->db=new KayitoSetupCatalog($snapshot);
        $this->state=$state??(object)array('objects'=>array('MEMB_INFO'=>'U'),'columns'=>array(),'writes'=>array());
        if ($state===null) foreach ($snapshot['columns'] as $column) $this->state->columns[$column['table_name']][]=$column['column_name'];
    }
    public function fetchOneTypedOrFail(string $sql,array $params):array {
        $this->reads[]=array($sql,$params); $name=preg_replace('/^dbo\./','',(string)($params[0]??''));
        if (strpos($sql,'OBJECT_ID')!==false) {
            $type=$params[1]??'U';
            if (strpos($sql,"'U'")!==false) $type='U';
            return array('object_id'=>($this->state->objects[$name]??null)===$type?1:null);
        }
        if (strpos($sql,'COL_LENGTH')!==false) return array('column_length'=>in_array($params[1],$this->state->columns[$name]??array(),true)?4:null);
        throw new RuntimeException('Unexpected metadata query.');
    }
    public function executeTypedOrFail(string $sql,array $params=array()):int {
        if (!$this->db->active) throw new RuntimeException('DDL requires the callback transaction owner.');
        if ($this->failOn!==null && strpos($sql,$this->failOn)!==false) throw new RuntimeException('Synthetic private driver detail.');
        if (preg_match('/^\s*USE\b/im',$sql)) throw new RuntimeException('Setup cannot switch databases.');
        $this->state->writes[]=$sql;
        preg_match_all('/\bCREATE(?:\s+OR\s+ALTER)?\s+(TABLE|VIEW|PROCEDURE|TRIGGER)\s+dbo\.\[([A-Za-z_][A-Za-z0-9_]*)\]/i',$sql,$created,PREG_SET_ORDER);
        foreach ($created as $object) {
            if (strpos($object[2],'WEBENGINE_')!==0 && strpos($object[2],'ZendaWeb_')!==0) throw new RuntimeException('Native DDL attempted.');
            $type=array('TABLE'=>'U','VIEW'=>'V','PROCEDURE'=>'P','TRIGGER'=>'TR')[strtoupper($object[1])];
            $this->state->objects[$object[2]]=$type;
            $this->state->columns[$object[2]]=array(
                'ZendaWeb_KAYITO_SETTINGS'=>array('id','OwnerTag','Format','source_database','SchemaHash'),
                'ZendaWeb_KAYITO_ACCOUNT_IDS'=>array('MemberID','AccountID'),
                'ZendaWeb_KAYITO_ACCOUNTS'=>array('memb___id','memb__pwd','memb_guid','mail_addr','bloc_code','AccountLevel','AccountExpireDate')
            )[$object[2]]??array();
            if ($this->missingViewColumn && $object[2]==='ZendaWeb_KAYITO_ACCOUNTS') array_pop($this->state->columns[$object[2]]);
        }
        return -1;
    }
    public function transaction(callable $work) {
        $before=clone $this->state;
        $owner=new self($this->db->snapshot,$this->state); $owner->db->database=$this->db->database;
        $owner->db->active=true; $owner->failOn=$this->failOn; $owner->missingViewColumn=$this->missingViewColumn;
        $this->owners[]=$owner;
        try { $result=$work($owner); ++$this->commits; return $result; }
        catch (Throwable $error) { foreach (get_object_vars($before) as $key=>$value) $this->state->$key=$value; ++$this->rollbacks; throw $error; }
        finally { $owner->db->active=false; }
    }
}

$snapshot=json_decode(file_get_contents($root.'/dev/fixtures/kayito97k-live-schema.json'),true,512,JSON_THROW_ON_ERROR);
$stockPlan=\WebEngine\Backend\Game\KayitoAccountSchema::plan($snapshot);
$initialCatalog=new KayitoSetupCatalog($snapshot); $initialCatalog->active=true;
$snapshot=\WebEngine\Backend\Game\KayitoInstallerPlan::inspect($initialCatalog,$snapshot['database']);
$mapping=SetupAccounts::mappings($root,array('server_files'=>'kayito97k'),array('kayito97k'=>array('file'=>'kayito97k.tables.php')));
$setup=new SetupSchema($root,$mapping,$snapshot); $manifest=$setup->manifest();
kayitoSetupSchemaCheck(count($manifest)===19 && array_key_first($manifest)==='kayito-accounts','Native addon is first and appears only for a Kayito catalog.');
kayitoSetupSchemaCheck(!isset((new SetupSchema($root))->manifest()['kayito-accounts']),'Other profiles retain the existing schema catalog.');
kayitoSetupSchemaCheck($setup->selectedIds(array('gifts-market'))===array('kayito-accounts','core','gifts-market'),'Website feature dependencies install account identity first.');
kayitoSetupSchemaCheck($setup->selectedIds(array())===array(),'Empty recovery selection still executes nothing.');
$batches=$setup->batches('kayito-accounts');
kayitoSetupSchemaCheck(count($batches)===8,'All canonical account batches are available in normal setup.');
$reference=file_get_contents($root.'/install/sql/ZendaWeb_ACCOUNTS.sql');
kayitoSetupSchemaCheck(is_string($reference) && count(SetupSchema::splitBatches($reference))===8,'Customer install folder carries all eight stock reference SQL batches.');
kayitoSetupSchemaCheck(strpos($reference,'For a different database name, collation or schema')!==false,'Reference SQL explains how to generate the selected database plan.');
$stockSql=\WebEngine\Backend\Game\KayitoInstallerPlan::sql($stockPlan);
// The bundled reference and the generated stock SQL are compared as canonical
// content: a checkout's line endings must not decide whether they agree.
$referenceCanonical=\WebEngine\Backend\Integrity\CanonicalContent::canonicalize($reference);
$stockSqlCanonical=\WebEngine\Backend\Integrity\CanonicalContent::canonicalize($stockSql);
kayitoSetupSchemaCheck(substr($referenceCanonical,-strlen($stockSqlCanonical))===$stockSqlCanonical,'Bundled stock reference stays synchronized with the reviewed addon generator.');
foreach ($manifest as $id=>$entry) {
    $sql=implode("\n",$setup->batches($id));
    preg_match_all('/\b(?:CREATE(?:\s+OR\s+ALTER)?|ALTER|DROP)\s+(?:TABLE|VIEW|PROCEDURE|TRIGGER)\s+(?:\[?dbo\]?\.)?\[?([A-Za-z_][A-Za-z0-9_]*)\]?/i',$sql,$objects);
    $owned=true; foreach ($objects[1] as $name) if (strpos($name,'WEBENGINE_')!==0 && strpos($name,'TR_WEBENGINE_')!==0 && strpos($name,'zm_')!==0 && strpos($name,'ZendaWeb_')!==0 && strpos($name,'TR_ZendaWeb_')!==0) $owned=false;
    kayitoSetupSchemaCheck($owned,'Default schema DDL targets website objects only: '.$id);
}
foreach ($batches as $sql) {
    kayitoSetupSchemaCheck(!preg_match('/^\s*USE\b|\b(?:CREATE|DROP)\s+DATABASE\b/im',$sql),'Generated USE is removed and no database is created.');
    kayitoSetupSchemaCheck(!preg_match('/\b(?:CREATE|ALTER|DROP)\s+TABLE\s+(?:\[?dbo\]?\.)?\[?MEMB_INFO\]?/i',$sql),'Native account table definitions never change.');
}
$injected=$snapshot; $injected['batches']=array(array('sql'=>'DROP TABLE dbo.MEMB_INFO'));
kayitoSetupSchemaCheck((new SetupSchema($root,array(),$injected))->batches('kayito-accounts')===$batches,'Session SQL is ignored; trusted catalog facts regenerate the plan.');
$bad=$snapshot; $bad['database']='master';
kayitoSetupSchemaReject(static function()use($root,$bad):void { new SetupSchema($root,array(),$bad); },'System database catalogs cannot define setup addons.');
$bad=$snapshot; $bad['columns']=array();
kayitoSetupSchemaReject(static function()use($root,$bad):void { new SetupSchema($root,array(),$bad); },'Incomplete native catalog is rejected without a connection.');
$mapped=new SetupSchema($root,array('ZendaWeb_KAYITO_ACCOUNTS'=>'MEMB_INFO'),$snapshot);
kayitoSetupSchemaCheck($mapped->manifest()['kayito-accounts']['tables']===$manifest['kayito-accounts']['tables'],'Legacy mappings cannot move addon objects onto native tables.');
$db=new KayitoSetupMemoryDb($snapshot); $game=new KayitoSetupMemoryDb($snapshot);
$connections=array('Me_MuOnline'=>$db,'MuOnline'=>$game);
$before=$setup->inspect($connections,array('kayito-accounts'));
kayitoSetupSchemaCheck(!$before['kayito-accounts']['ready'] && !$db->state->writes,'Presence inspection reads metadata without creating addons.');
kayitoSetupSchemaCheck($before['kayito-accounts']['native_tables']['MEMB_INFO']['mapped']==='MEMB_INFO','The native prerequisite stays MEMB_INFO even when account queries map to the website view.');
$applied=$setup->apply($connections,array('kayito-accounts'));
kayitoSetupSchemaCheck($applied['kayito-accounts']['success'] && $db->commits===1 && !$db->rollbacks,'Fresh addon creation commits one complete owning transaction: '.$applied['kayito-accounts']['message']);
kayitoSetupSchemaCheck(count($db->state->writes)===9 && !$game->state->writes,'Eight batches and driver settings use only the account connection.');
kayitoSetupSchemaCheck(count($db->owners[0]->db->queries)===2 && $db->owners[0]->db->closes===2,'The transaction owner rechecks and closes both catalog reads.');
$after=$setup->inspect($connections,array('kayito-accounts'));
kayitoSetupSchemaCheck($after['kayito-accounts']['ready'] && count($after['kayito-accounts']['modules'])===4,'Readiness verifies the view, tables, ensure procedure and three view triggers.');
$again=$setup->apply($connections,array('kayito-accounts'));
kayitoSetupSchemaCheck($again['kayito-accounts']['success'] && $db->commits===2,'Reviewed addon batches remain repeatable.');
$db->state->objects['ZendaWeb_KAYITO_ACCOUNTS']='U';
kayitoSetupSchemaCheck(!$setup->inspect($connections,array('kayito-accounts'))['kayito-accounts']['ready'],'A table cannot masquerade as the account view.');
$db->state->objects['ZendaWeb_KAYITO_ACCOUNTS']='V'; unset($db->state->objects['ZendaWeb_KAYITO_ENSURE_ACCOUNT']);
kayitoSetupSchemaCheck(!$setup->inspect($connections,array('kayito-accounts'))['kayito-accounts']['ready'],'An incomplete addon cannot pass without its identity procedure.');

foreach (array('wrong-database','native-view','drift','ddl-failure','incomplete-view','foreign-transaction') as $case) {
    $failed=new KayitoSetupMemoryDb($snapshot);
    if ($case==='wrong-database') $failed->db->database='DifferentNative';
    elseif ($case==='native-view') $failed->state->objects['MEMB_INFO']='V';
    elseif ($case==='drift') $failed->db->snapshot['columns'][0]['is_nullable']=!$failed->db->snapshot['columns'][0]['is_nullable'];
    elseif ($case==='ddl-failure') $failed->failOn='CREATE OR ALTER VIEW';
    elseif ($case==='incomplete-view') $failed->missingViewColumn=true;
    else $failed->db->active=true;
    $failure=$setup->apply(array('Me_MuOnline'=>$failed,'MuOnline'=>$game),array('core'));
    kayitoSetupSchemaCheck(!$failure['kayito-accounts']['success'] && $failure['core']['status']==='blocked','Addon failure blocks dependent website schemas: '.$case);
    kayitoSetupSchemaCheck(!$failed->state->writes && $failed->state->objects===array('MEMB_INFO'=>$case==='native-view'?'V':'U'),'Failure leaves all website additions absent: '.$case);
    kayitoSetupSchemaCheck(strpos($failure['kayito-accounts']['message'],'private driver detail')===false,'Driver exception details are not exposed: '.$case);
}
echo 'PASS: '.$checks.' Kayito setup schema checks. Catalog and DDL facades only; no SQL connection.'.PHP_EOL;
