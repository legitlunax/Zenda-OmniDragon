<?php
declare(strict_types=1);
/** Installer account contracts on owned synthetic native records; no PDO, installed settings or SQL. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (count($argv)!==1) throw new RuntimeException('This fixture takes no arguments.');
$root=dirname(__DIR__,2);
require_once $root.'/install/lib/SetupAccounts.php';

$checks=0;
function kayitoSetupAccountCheck(bool $ok,string $label):void { global $checks; if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; }
function kayitoSetupAccountReject(callable $work,string $label,?string $message=null,string $type=DomainException::class):void {
    try { $work(); } catch (Throwable $error) {
        kayitoSetupAccountCheck($error instanceof $type && ($message===null || strpos($error->getMessage(),$message)!==false),$label);
        return;
    }
    throw new RuntimeException('FAIL: '.$label);
}

final class KayitoSetupAccountDb
{
    public object $state;
    public array $catalog,$queries=array(),$owners=array(),$removedColumns=array();
    public bool $viewReady=false,$inside=false,$failWrite=false,$ignoreWrite=false,$failCommit=false;
    public ?array $ensureResult=null;
    public int $commits=0,$rollbacks=0;
    public function __construct(array $catalog,?object $state=null) {
        $this->catalog=$catalog;
        $this->state=$state??(object)array(
            'accounts'=>array(array('setup_id'=>null,'setup_username'=>'OwnerOne','setup_blocked'=>0)),
            'online'=>array(array('setup_online'=>0)), 'password'=>'OldSecret', 'email'=>'owner@example.test',
            'vip_level'=>2, 'vip_expiry'=>'2030-01-01', 'balance'=>1234, 'native_flags'=>array('sno'=>'123456789012345678','bloc_expiry'=>'2030-01-01'),
            'identity_writes'=>array(), 'password_writes'=>array()
        );
    }
    private function metadata(string $table):array {
        if ($table==='ZendaWeb_KAYITO_ACCOUNTS' && !$this->viewReady) return array();
        $native=$table==='ZendaWeb_KAYITO_ACCOUNTS'?'MEMB_INFO':$table;
        $rows=array();
        foreach ($this->catalog['columns'] as $column) {
            if ($column['table_name']!==$native || in_array($table.'.'.$column['column_name'],$this->removedColumns,true)) continue;
            $type=strtolower($column['sql_type']);
            $length=in_array($type,array('char','varchar','binary','varbinary'),true)?$column['max_length']:(in_array($type,array('nchar','nvarchar'),true)?($column['max_length']===-1?-1:(int)($column['max_length']/2)):null);
            $rows[]=array('TABLE_NAME'=>$table,'COLUMN_NAME'=>$column['column_name'],'DATA_TYPE'=>$type,'CHARACTER_MAXIMUM_LENGTH'=>$length);
        }
        if ($table==='ZendaWeb_KAYITO_ACCOUNTS' && !in_array($table.'.memb_guid',$this->removedColumns,true)) $rows[]=array('TABLE_NAME'=>$table,'COLUMN_NAME'=>'memb_guid','DATA_TYPE'=>'int','CHARACTER_MAXIMUM_LENGTH'=>null);
        return $rows;
    }
    public function fetchOneTypedOrFail(string $sql,array $params):?array {
        $this->queries[]=array($sql,$params);
        if (strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false) {
            foreach ($this->metadata($params[1]) as $column) if ($column['COLUMN_NAME']===$params[2]) return $column;
            return null;
        }
        if (strpos($sql,'EXEC dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT')===0) {
            if (!$this->viewReady) throw new RuntimeException('Synthetic addon missing.');
            kayitoSetupAccountCheck(count($params)===1 && is_string($params[0]) && strlen($params[0])>=4,'Website ID allocation binds the canonical native account name.');
            $this->state->identity_writes[]=array('object'=>'ZendaWeb_KAYITO_ACCOUNT_IDS','account'=>$params[0],'owner'=>$this->inside);
            $result=$this->ensureResult??array('memb_guid'=>7);
            if (isset($result['memb_guid']) && (is_int($result['memb_guid']) || is_string($result['memb_guid'])) && preg_match('/^[1-9][0-9]*$/D',(string)$result['memb_guid']) && (float)$result['memb_guid']<=2147483647) {
                foreach ($this->state->accounts as &$acc) {
                    if (strcasecmp($acc['setup_username'], $params[0]) === 0) {
                        $acc['setup_id'] = $result['memb_guid'];
                        break;
                    }
                }
                unset($acc);
            }
            return $result;
        }
        if (strpos($sql,'has_wzmd5')!==false) return array('has_wzmd5'=>0);
        throw new RuntimeException('Unexpected account metadata/identity query.');
    }
    public function fetchAllTypedOrFail(string $sql,array $params):array {
        $this->queries[]=array($sql,$params);
        if (strpos($sql,'INFORMATION_SCHEMA.COLUMNS')!==false) return array_merge($this->metadata($params[1]),$this->metadata($params[2]));
        if (!$this->viewReady && strpos($sql,'[ZendaWeb_KAYITO_ACCOUNTS]')!==false) throw new RuntimeException('Synthetic account view missing.');
        if (strpos($sql,'AS setup_online')!==false) return $this->state->online;
        if (strpos($sql,'AS setup_username')!==false) return array_values(array_filter($this->state->accounts,static function(array $row)use($params):bool { return strcasecmp($row['setup_username'],$params[0])===0; }));
        if (strpos($sql,'AS setup_id')!==false) {
            $rows=array();
            foreach ($this->state->accounts as $row) {
                $passwordMatches=strpos($sql,'CONVERT(varbinary(max)')!==false?hash_equals($this->state->password,(string)$params[2]):strcasecmp(rtrim($this->state->password),rtrim((string)$params[2]))===0;
                if ((string)$row['setup_id']===(string)$params[0] && $row['setup_username']===$params[1] && $passwordMatches) $rows[]=array('setup_id'=>$row['setup_id']);
            }
            return $rows;
        }
        throw new RuntimeException('Unexpected synthetic account read.');
    }
    public function executeTypedOrFail(string $sql,array $params):int {
        $isUpdate = strpos($sql,'UPDATE [dbo].[ZendaWeb_KAYITO_ACCOUNTS] SET [memb__pwd]')===0;
        $isInsert = strpos($sql,'INSERT INTO [dbo].[ZendaWeb_KAYITO_ACCOUNTS]')===0;
        if (!$this->inside || (!$isUpdate && !$isInsert)) throw new RuntimeException('Only a transactional mapped password update or account insert is permitted.');
        if ($this->failWrite) throw new RuntimeException('Synthetic write failure.');
        if ($isUpdate) {
            $this->state->password_writes[]=array($sql,$params);
            if (!$this->ignoreWrite) $this->state->password=$params[0];
        } else {
            $this->state->identity_writes[]=array('object'=>'INSERT','account'=>$params[0],'owner'=>$this->inside);
            if (!$this->ignoreWrite) $this->state->password=$params[1];
            $this->state->accounts[]=array('setup_id'=>null,'setup_username'=>$params[0],'setup_blocked'=>0);
        }
        return -1;
    }
    public function transaction(callable $work):array {
        $before=clone $this->state;
        $owner=new self($this->catalog,$this->state);
        foreach (array('viewReady','failWrite','ignoreWrite','ensureResult','removedColumns') as $property) $owner->$property=$this->$property;
        $owner->inside=true; $this->owners[]=$owner;
        try { $result=$work($owner); if ($this->failCommit) throw new RuntimeException('Synthetic commit failure.'); ++$this->commits; return $result; }
        catch (Throwable $error) { foreach (get_object_vars($before) as $key=>$value) $this->state->$key=$value; ++$this->rollbacks; throw $error; }
        finally { $owner->inside=false; }
    }
}

$catalog=json_decode(file_get_contents($root.'/dev/fixtures/kayito97k-live-schema.json'),true,512,JSON_THROW_ON_ERROR);
$settings=array('server_files'=>'kayito97k','username_min_len'=>4,'username_max_len'=>10,'password_min_len'=>4,'password_max_len'=>10,'SQL_PASSWORD_ENCRYPTION'=>'none');
$registered=array('kayito97k'=>array('file'=>'kayito97k.tables.php'));
$mapping=SetupAccounts::mappings($root,$settings,$registered);
kayitoSetupAccountCheck($mapping['_TBL_MI_']==='ZendaWeb_KAYITO_ACCOUNTS' && $mapping['_CLMN_MEMBID_']==='memb_guid','Installer reads trusted Kayito account view mappings.');
kayitoSetupAccountCheck(!defined('_TBL_MI_') && !defined('WEBENGINE_GAME_CAPABILITIES') && !function_exists('webengine_define_game_mapping'),'Mapping inspection executes no profile code and defines no global capabilities.');
kayitoSetupAccountCheck(SetupAccounts::isKayito($settings) && !SetupAccounts::isKayito(array('server_files'=>'igcn')),'Installer resolves selected Kayito explicitly without global state.');
$custom=$settings; $custom['server_files']='custom-kayito';
$custom['server_modes']['profiles']['custom-kayito']=array('base'=>'kayito97k','activated'=>true,'overrides'=>array(),'draft'=>array('_TBL_MI_'=>'PendingWrongAccount'));
kayitoSetupAccountCheck(SetupAccounts::isKayito($custom) && SetupAccounts::mappings($root,$custom,$registered)===$mapping,'Activated custom Kayito profiles use their committed base and ignore draft mappings.');
$db=new KayitoSetupAccountDb($catalog); $accounts=new SetupAccounts($db,$mapping,$settings);
$accounts->assertStorage(true);
kayitoSetupAccountCheck(!$db->state->identity_writes && !$db->state->password_writes && !$db->commits,'Connection validation accepts native-only Kayito metadata without allocating IDs or writing.');
kayitoSetupAccountCheck($db->queries[0][1]===array('dbo','MEMB_INFO','MEMB_STAT'),'Pending-identity checks inspect native MEMB_INFO and native online status.');
kayitoSetupAccountReject(static function()use($accounts):void { $accounts->assertStorage(); },'Final account validation requires installed website identity projection.','dbo.ZendaWeb_KAYITO_ACCOUNTS.memb_guid');
foreach (array('MEMB_INFO.memb___id','MEMB_INFO.memb__pwd','MEMB_INFO.bloc_code','MEMB_STAT.ConnectStat','MEMB_STAT.memb___id') as $missing) {
    $broken=new KayitoSetupAccountDb($catalog); $broken->removedColumns=array($missing);
    kayitoSetupAccountReject(static function()use($broken,$mapping,$settings):void { (new SetupAccounts($broken,$mapping,$settings))->assertStorage(true); },'Missing native account/status column is named exactly: '.$missing,'dbo.'.$missing);
    kayitoSetupAccountCheck(!$broken->state->identity_writes && !$broken->state->password_writes,'Invalid native metadata causes no account writes: '.$missing);
}
foreach (array('username_max_len','password_max_len') as $limit) {
    $tooLong=$settings; $tooLong[$limit]=11;
    kayitoSetupAccountReject(static function()use($db,$mapping,$tooLong):void { (new SetupAccounts($db,$mapping,$tooLong))->assertStorage(true); },'Native varchar(10) rejects an incompatible configured limit: '.$limit);
}
foreach (array('wzmd5','phpmd5','sha256') as $mode) {
    $encrypted=$settings; $encrypted['SQL_PASSWORD_ENCRYPTION']=$mode; $encrypted['SQL_SHA256_SALT']='fixture-salt';
    kayitoSetupAccountReject(static function()use($db,$mapping,$encrypted):void { (new SetupAccounts($db,$mapping,$encrypted))->assertStorage(true); },'Native plaintext storage rejects incompatible password mode: '.$mode);
}
$db->viewReady=true; $accounts->assertStorage();
kayitoSetupAccountCheck(!$db->state->identity_writes,'Prepared website view passes metadata checks without importing or assigning account IDs.');
$nativeBefore=clone $db->state;
$found=$accounts->find('ownerone');
kayitoSetupAccountCheck($found===array('id'=>7,'username'=>'OwnerOne','blocked'=>false,'online'=>false),'Fresh native administrator receives a stable website ID with canonical spelling.');
kayitoSetupAccountCheck(count($db->state->identity_writes)===1 && $db->state->password===$nativeBefore->password && $db->state->email===$nativeBefore->email && $db->state->balance===$nativeBefore->balance && $db->state->vip_level===$nativeBefore->vip_level && $db->state->native_flags===$nativeBefore->native_flags,'Config-only owner recovery writes only the website identity mapping.');
kayitoSetupAccountCheck($accounts->find('OWNERONE')===$found && count($db->state->identity_writes)===1,'An existing website ID is reused through read-only owner lookup.');
kayitoSetupAccountCheck($accounts->verify('ownerone','OldSecret')===$found,'Correct native password verifies without loading global capability state.');
foreach (array('oldsecret','OLDSECRET','OldSecret ') as $password) kayitoSetupAccountReject(static function()use($accounts,$password):void { $accounts->verify('ownerone',$password); },'Native case/trailing-byte password mismatch is rejected.','password could not be verified');
$db->state->password='PassWord ';
kayitoSetupAccountCheck($accounts->verify('ownerone','PassWord ')===$found,'The exact stored trailing byte remains a valid native password.');
kayitoSetupAccountReject(static function()use($accounts):void { $accounts->verify('ownerone','PassWord'); },'Removing a stored trailing byte does not verify.','password could not be verified');
$unchanged=array($db->state->email,$db->state->vip_level,$db->state->vip_expiry,$db->state->balance,$db->state->native_flags);
$result=$accounts->resetPassword('ownerone','NewSecret','NewSecret'); $owner=end($db->owners); $write=$db->state->password_writes[0];
kayitoSetupAccountCheck($result===$found && $db->state->password==='NewSecret' && $db->commits===1,'Explicit reset verifies and commits despite ODBC rowCount -1.');
kayitoSetupAccountCheck($owner!==$db && !$owner->inside && strpos($write[0],'CAST(? AS varchar(8000))')!==false && strpos($write[0],'CAST(CAST(? AS varchar(20)) AS int)')!==false && strpos($write[0],'CAST(? AS varchar(10))')!==false,'Password and identity predicates are typed explicitly on the callback owner.');
kayitoSetupAccountCheck(array_slice($write[1],-2)===array(7,'OwnerOne') && strpos($write[0],'NewSecret')===false,'Reset binds canonical identity and keeps credential bytes outside SQL text.');
kayitoSetupAccountCheck(array($db->state->email,$db->state->vip_level,$db->state->vip_expiry,$db->state->balance,$db->state->native_flags)===$unchanged,'Password reset retains unrelated native fields, VIP and balances.');
kayitoSetupAccountCheck(strpos($owner->queries[0][0],'UPDLOCK,HOLDLOCK')!==false && strpos($owner->queries[1][0],'UPDLOCK,HOLDLOCK')!==false,'Reset locks account and online state in the owning transaction.');
$db->state->online=array(array('setup_online'=>1));
kayitoSetupAccountReject(static function()use($accounts):void { $accounts->resetPassword('ownerone','NextSecret','NextSecret'); },'Online account reset is refused.','Disconnect this account');
kayitoSetupAccountCheck($db->state->password==='NewSecret' && $db->rollbacks===1 && count($db->state->password_writes)===1,'Online refusal rolls back without changing the credential.');
$db->state->online=array(array('setup_online'=>null)); kayitoSetupAccountCheck($accounts->find('ownerone')['online'],'Unknown online status fails closed.');
$db->state->online=array(array('setup_online'=>0));
foreach (array('write','verify','commit') as $failure) {
    $db->failWrite=$failure==='write'; $db->ignoreWrite=$failure==='verify'; $db->failCommit=$failure==='commit';
    kayitoSetupAccountReject(static function()use($accounts):void { $accounts->resetPassword('ownerone','NextSecret','NextSecret'); },'Failed reset restores the prior password: '.$failure,null,$failure==='verify'?DomainException::class:RuntimeException::class);
    kayitoSetupAccountCheck($db->state->password==='NewSecret' && count($db->state->password_writes)===1,'Rollback retains prior native and website records: '.$failure);
}
$db->failWrite=$db->ignoreWrite=$db->failCommit=false;
$transactions=count($db->owners);
kayitoSetupAccountReject(static function()use($accounts):void { $accounts->resetPassword('ownerone','NextSecret','Mismatch'); },'Confirmation mismatch rejects before transaction.');
kayitoSetupAccountCheck(count($db->owners)===$transactions,'Pure password validation starts no transaction.');
foreach (array('blocked','duplicate','missing') as $case) {
    $guarded=new KayitoSetupAccountDb($catalog); $guarded->viewReady=true;
    if ($case==='blocked') $guarded->state->accounts[0]['setup_blocked']=1;
    elseif ($case==='duplicate') $guarded->state->accounts[]=$guarded->state->accounts[0];
    else $guarded->state->accounts=array();
    kayitoSetupAccountReject(static function()use($guarded,$mapping,$settings):void { (new SetupAccounts($guarded,$mapping,$settings))->find('ownerone'); },'Unsafe native owner identity cannot receive a website ID: '.$case);
    kayitoSetupAccountCheck(!$guarded->state->identity_writes && !$guarded->state->password_writes,'Identity guard rejects before mutation: '.$case);
}
foreach (array(array(),array('memb_guid'=>null),array('memb_guid'=>0),array('memb_guid'=>-1),array('memb_guid'=>'invalid'),array('memb_guid'=>'2147483648'),array('memb_guid'=>array(7))) as $identity) {
    $invalid=new KayitoSetupAccountDb($catalog); $invalid->viewReady=true; $invalid->ensureResult=$identity;
    kayitoSetupAccountReject(static function()use($invalid,$mapping,$settings):void { (new SetupAccounts($invalid,$mapping,$settings))->find('ownerone'); },'Missing, malformed and out-of-range website identity results fail closed.');
    kayitoSetupAccountCheck(!$invalid->state->password_writes && $invalid->state->password==='OldSecret','Invalid website IDs never trigger a native password write.');
}
$incomplete=new KayitoSetupAccountDb($catalog); $incomplete->viewReady=true; $incomplete->removedColumns=array('ZendaWeb_KAYITO_ACCOUNTS.memb_guid');
kayitoSetupAccountReject(static function()use($incomplete,$mapping,$settings):void { (new SetupAccounts($incomplete,$mapping,$settings))->assertStorage(); },'Final storage validation identifies an incomplete website view.','dbo.ZendaWeb_KAYITO_ACCOUNTS.memb_guid');
$overridden=$mapping; $overridden['_TBL_MI_']='CustomAccounts';
kayitoSetupAccountReject(static function()use($db,$overridden,$settings):void { (new SetupAccounts($db,$overridden,$settings))->assertStorage(true); },'A committed custom account destination cannot bypass schema validation through native fallback.','dbo.CustomAccounts.memb_guid');
$fresh=new KayitoSetupAccountDb($catalog); $fresh->viewReady=true;
$freshAccounts=new SetupAccounts($fresh,$mapping,$settings);
kayitoSetupAccountCheck($freshAccounts->exists('ownerone') && !$freshAccounts->exists('newkayito'),'Kayito account existence checks recognize present and absent accounts.');
$freshCreated=$freshAccounts->create('NewKayito','KayitoPass','KayitoPass','kayito@example.test');
kayitoSetupAccountCheck($freshCreated===array('id'=>7,'username'=>'NewKayito','blocked'=>false,'online'=>false) && $freshAccounts->exists('newkayito'),'Kayito server profile creates an account and ensures website identity.');
kayitoSetupAccountCheck(!defined('WEBENGINE_GAME_CAPABILITIES') && !defined('_TBL_MI_'),'Installer validation and recovery retain global capability and mapping isolation.');
echo 'PASS: '.$checks.' Kayito setup account checks. Synthetic owned native metadata/accounts only; no SQL connection.'.PHP_EOL;
