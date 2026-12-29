<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';require $root.'/includes/config/kayito97k.tables.php';
$checks=0;
$check=static function(bool $value,string $message)use(&$checks):void{if(!$value)throw new RuntimeException('FAIL: '.$message);++$checks;};
$config=['username_min_len'=>4,'username_max_len'=>10,'password_min_len'=>4,'password_max_len'=>10,'SQL_PASSWORD_ENCRYPTION'=>'none'];
function config($key,$return=false){global $config;return $config[$key]??null;}
final class Connection{public static function Database($name){return $GLOBALS['identityDb'];}}
final class IdentityFixtureDb
{
    public array $accounts=['KayitoOne'=>['memb___id'=>'KayitoOne','memb__pwd'=>'Fixture1','mail_addr'=>'owned@example.invalid','memb_guid'=>null]],$identities=[],$executions=[],$writes=[];
    public int $next=1;
    public array $reads=[];
    public function query_fetch(string $sql,array $args=[]){return isset($this->accounts[$args[0]])?[$this->accounts[$args[0]]]:[];}
    public function query_fetch_single(string $sql,array $args=[]){
        $this->reads[]=$sql;
        if(strpos($sql,'WHERE mail_addr')!==false){foreach($this->accounts as $row)if($row['mail_addr']===$args[0])return $row;return null;}
        $row=$this->accounts[$args[0]]??null;
        if(strpos($sql,'WHERE memb_guid')!==false){$row=null;foreach($this->accounts as $account)if((string)$account['memb_guid']===(string)$args[0]){$row=$account;break;}}
        if(!$row)return null;
        if((strpos($sql,'AND memb__pwd')!==false||strpos($sql,'AND CONVERT(varbinary(max),memb__pwd)')!==false)&&$row['memb__pwd']!==$args[1])return null;
        return $row;
    }
    public function fetchOneOrFail(string $sql,array $args=[]){
        if($sql==='SELECT TOP 1 memb_guid FROM ZendaWeb_KAYITO_ACCOUNTS WITH (UPDLOCK,HOLDLOCK) WHERE memb___id = ?')return $this->query_fetch_single($sql,$args);
        if($sql!=='EXEC dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT @AccountID=?')throw new RuntimeException('Unexpected identity SQL.');
        $this->executions[]=$args[0];if(!isset($this->accounts[$args[0]]))throw new DomainException('Native account missing.');
        if(!isset($this->identities[$args[0]]))$this->identities[$args[0]]=$this->next++;
        $this->accounts[$args[0]]['memb_guid']=$this->identities[$args[0]];
        return ['memb_guid'=>$this->identities[$args[0]]];
    }
    public function transaction(callable $operation){return $operation($this);}
    public function query(string $sql,array $args=[]):bool{$this->writes[]=[$sql,$args];return true;}
}
$identityDb=new IdentityFixtureDb();require $root.'/includes/classes/class.validator.php';require $root.'/includes/classes/class.common.php';
$common=new common();
$predicate=WebEngine\Backend\Game\PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'none'])->sqlComparison('memb__pwd','Fixture1','KayitoOne');
$check($predicate['sql']==='CONVERT(varbinary(max),memb__pwd) = CONVERT(varbinary(max),CAST(? AS varchar(8000)))'&&$predicate['params']===['Fixture1'],'Native byte comparison binds the complete password without case or space folding');
$check($common->userExists('KayitoOne')===true,'Native account remains visible without a website ID');
$check($common->validateUser('KayitoOne','BadPass')===false&&$identityDb->identities===[],'Failed password creates no website identity');
$check($common->validateUser('KayitoOne','fixture1')===false&&$identityDb->identities===[],'Wrong password case cannot allocate a website identity');
$check($common->validateUser('KayitoOne','Fixture1 ')===false&&$identityDb->identities===[],'Trailing bytes cannot authenticate as the native password');
$check($common->validateUser('KayitoOne','Fixture1')===true&&$identityDb->identities['KayitoOne']===1,'Verified existing game account receives website identity');
$check((bool)array_filter($identityDb->reads,static function($sql){return strpos($sql,'WHERE memb___id = CAST(? AS varchar(10)) AND CONVERT(varbinary(max),memb__pwd)')!==false;}),'Native login casts the account marker when the ODBC driver infers text parameters');
$check($common->retrieveUserID('KayitoOne')===1,'Normal account session uses stable website ID');
$check($common->validateUser('KayitoOne','Fixture1')===true&&count($identityDb->executions)===1,'Repeat login keeps identity without allocating again');
$check((bool)array_filter($identityDb->reads,static function($sql){return strpos($sql,'WHERE memb_guid = CAST(CAST(? AS varchar(20)) AS int) AND CONVERT(varbinary(max),memb__pwd)')!==false;}),'Existing website identity converts ODBC text through bounded text before numeric comparison');
$check($common->validateUser('KayitoOne','fixture1')===false&&count($identityDb->executions)===1,'Existing website ID still requires native case-sensitive password');
$check($common->validateUser('NoAccount','Fixture1')===false&&count($identityDb->identities)===1,'Missing native account never gains identity');
$identityDb->accounts['KayitoTwo']=['memb___id'=>'KayitoTwo','memb__pwd'=>'Fixture2','mail_addr'=>'second@example.invalid','memb_guid'=>null];
$check($common->retrieveUserIDbyEmail('second@example.invalid')===2,'Recovery lookup binds its own canonical account identity');
$check($common->retrieveUserID('KayitoTwo')===2&&count($identityDb->identities)===2,'Identity is stable and unique per native account');
$check($common->changePassword(1,'KayitoOne','NativePass')===true&&strpos($identityDb->writes[0][0],'SET memb__pwd = CAST(? AS varchar(8000)) WHERE memb_guid = CAST(CAST(? AS varchar(20)) AS int) AND memb___id = CAST(? AS varchar(10))')!==false&&$identityDb->writes[0][1]===['NativePass',1,'KayitoOne'],'Native password updates type every ODBC marker without truncating the password value');
$identityDb->writes=[];
$repository=new WebEngine\Backend\Account\LegacyWorkflowRepository($common,$identityDb,WebEngine\Backend\Game\PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'none']));
$repository->createCredentials(['username'=>'KayitoNew','password'=>'Fixture3','name'=>'NewPlayer','serial'=>'123456789012345678','email'=>'new@example.invalid']);
$check(count($identityDb->writes)===1&&strpos($identityDb->writes[0][0],'ctl1_code')===false&&strpos($identityDb->writes[0][0],'memb_guid')===false,'Registration sends native fields only through website view');
$check(strpos($identityDb->writes[0][0],'INSERT INTO ZendaWeb_KAYITO_ACCOUNTS')===0&&$identityDb->writes[0][1]===['KayitoNew','Fixture3','NewPlayer','123456789012345678','new@example.invalid'],'Registration preserves password bindings through a WebEngine-only account view');
echo 'PASS: '.$checks.' Kayito website-owned account identity checks. Fake facade only; no SQL.'.PHP_EOL;
