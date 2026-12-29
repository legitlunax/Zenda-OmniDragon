<?php
declare(strict_types=1);

use WebEngine\Backend\Account\SqlRecoveryRepository;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Game\PasswordCodec;

return static function (callable $check,callable $throws): void {
    // SQL shape is captured before translation. SQLite proves local rollback, not SQL Server locking.
    $db=new class implements SqlConnectionInterface {
        public PDO $pdo;
        public array $calls=[];
        public ?string $fail=null;
        public ?int $updateCount=null;
        public bool $inactive=false;
        public function __construct() {
            $this->pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $this->pdo->exec('CREATE TABLE Accounts (Identity INTEGER, Login TEXT, Secret TEXT, Mail TEXT); CREATE TABLE Requests (user_id INTEGER, new_password TEXT, auth_code TEXT, request_date INTEGER)');
            $this->pdo->exec("INSERT INTO Accounts VALUES (7,'Owner','Original9','owner@example.test')");
        }
        public function driver(): string { return 'owned_sqlite_translation'; }
        public function inTransaction(): bool { return !$this->inactive && $this->pdo->inTransaction(); }
        private function statement(string $sql,array $params): PDOStatement {
            $this->calls[]=[$sql,$params,$this->inTransaction()];
            if ($this->fail!==null && strpos($sql,$this->fail)===0) throw new RuntimeException('Owned statement failure.');
            $sql=str_replace(['TOP 2 ',' WITH (UPDLOCK, HOLDLOCK)','[dbo].[Accounts]','[Website].[dbo].[Requests]'],['','','[Accounts]','[Requests]'],$sql);
            $statement=$this->pdo->prepare($sql); $statement->execute($params); return $statement;
        }
        public function fetchAll(string $sql,array $params=[]): array {
            $statement=$this->statement($sql,$params);
            try { return $statement->fetchAll(PDO::FETCH_ASSOC); } finally { $statement->closeCursor(); }
        }
        public function fetchOne(string $sql,array $params=[]): ?array { return $this->fetchAll($sql,$params)[0] ?? null; }
        public function execute(string $sql,array $params=[]): int {
            $statement=$this->statement($sql,$params);
            try { return strpos($sql,'UPDATE ')===0 && $this->updateCount!==null ? $this->updateCount : $statement->rowCount(); }
            finally { $statement->closeCursor(); }
        }
        public function transaction(callable $operation) {
            if ($this->pdo->inTransaction()) throw new LogicException('Nested fixture transaction.');
            $this->pdo->beginTransaction();
            try { $result=$operation($this); $this->pdo->commit(); return $result; }
            catch (Throwable $error) { $this->pdo->rollBack(); throw $error; }
        }
    };
    $mapping=['account_table'=>'dbo.Accounts','account_id'=>'Identity','username'=>'Login','password'=>'Secret','email'=>'Mail','request_table'=>'Website.dbo.Requests'];
    $codec=PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'none'],true);
    $repo=new SqlRecoveryRepository($db,$codec,$mapping);
    $check($db->calls===[],'Recovery construction does not query the database.');
    foreach ([array_diff_key($mapping,['email'=>true]),array_merge($mapping,['extra'=>'x']),array_merge($mapping,['account_table'=>'Accounts']),array_merge($mapping,['request_table'=>'server.Website.dbo.Requests']),array_merge($mapping,['email'=>'Mail;DELETE']),array_merge($mapping,['password'=>'Login'])] as $invalid) {
        $throws(static function () use ($db,$codec,$invalid): void { new SqlRecoveryRepository($db,$codec,$invalid); },'Invalid or incomplete recovery mapping fails closed.',InvalidArgumentException::class);
    }
    $check($repo->accountByEmail('owner@example.test')===['id'=>7,'username'=>'Owner','email'=>'owner@example.test'],'Canonical account identity comes from explicitly mapped columns.');
    $check($repo->accountByEmail('missing@example.test')===null && $repo->accountByEmail('invalid')===null,'Missing or invalid email produces no identity.');
    $db->pdo->exec("INSERT INTO Accounts VALUES (8,'Other','Other9','owner@example.test')");
    $check($repo->accountByEmail('owner@example.test')===null,'Ambiguous email is not a recovery identity.');
    $db->pdo->exec('DELETE FROM Accounts WHERE Identity=8');
    $token='R'.str_repeat('a',32); $new='R'.str_repeat('b',32); $now=time();
    $check($repo->saveRequest(7,$token,$now),'New request persists.');
    $check($repo->saveRequest(7,$new,$now),'A new request atomically replaces the prior credential operation.');
    $check(!$repo->removeMatchingRequest(7,$token) && $repo->pendingRequest(7)['auth_code']===$new,'Old delivery cleanup cannot delete the new request.');
    $check(!$repo->completeRecovery(7,'Owner',$token,'Changed9',$now-3600),'Old token is refused.');
    $check(!$repo->completeRecovery(7,'owner',$new,'Changed9',$now-3600),'Canonical username comparison is byte-exact before writing.');
    $db->pdo->exec("UPDATE Requests SET new_password='pending-change'");
    $check(!$repo->completeRecovery(7,'Owner',$new,'Changed9',$now-3600) && !$repo->removeMatchingRequest(7,$new),'Recovery cannot consume a pending password-change credential.');
    $db->pdo->exec("UPDATE Requests SET new_password='', request_date=".($now-7200));
    $check(!$repo->completeRecovery(7,'Owner',$new,'Changed9',$now-3600),'Expiry is checked again within the owning transaction.');
    $db->pdo->exec('UPDATE Requests SET request_date='.($now+7200));
    $check(!$repo->completeRecovery(7,'Owner',$new,'Changed9',$now-3600),'Future request timestamps cannot authorize completion.');
    $db->pdo->exec('UPDATE Requests SET request_date='.$now);
    foreach (['DELETE','UPDATE'] as $failure) {
        $db->fail=$failure;
        $throws(static function () use ($repo,$new,$now): void { $repo->completeRecovery(7,'Owner',$new,'Changed9',$now-3600); },'Statement failure rolls back recovery.',RuntimeException::class);
        $db->fail=null;
        $check($repo->pendingRequest(7)['auth_code']===$new && $db->pdo->query('SELECT Secret FROM Accounts')->fetchColumn()==='Original9','Token and original credentials survive a failed completion.');
    }
    foreach ([0,2] as $count) {
        $db->updateCount=$count;
        $throws(static function () use ($repo,$new,$now): void { $repo->completeRecovery(7,'Owner',$new,'Changed9',$now-3600); },'Unexpected update count refuses commit.',RuntimeException::class);
        $check($repo->pendingRequest(7)['auth_code']===$new && $db->pdo->query('SELECT Secret FROM Accounts')->fetchColumn()==='Original9','Unexpected update count rolls back token and password.');
    }
    $db->updateCount=null;
    $check($repo->completeRecovery(7,'Owner',$new,'Changed9',$now-3600),'Valid exact recovery completes.');
    $check($repo->pendingRequest(7)===null && $db->pdo->query('SELECT Secret FROM Accounts')->fetchColumn()==='Changed9','Completion consumes the token and updates credentials together.');
    $check(!$repo->completeRecovery(7,'Owner',$new,'Replay9',$now-3600),'A consumed token cannot replay.');
    $repo->saveRequest(7,$token,$now);
    $db->fail='INSERT';
    $throws(static function () use ($repo,$new,$now): void { $repo->saveRequest(7,$new,$now); },'Failed replacement does not lose the previous request.',RuntimeException::class);
    $db->fail=null;
    $check($repo->pendingRequest(7)['auth_code']===$token,'Replacement rollback restores the previous request.');
    $db->pdo->exec("INSERT INTO Requests VALUES (7,'','".$new."',".$now.")");
    $throws(static function () use ($repo): void { $repo->pendingRequest(7); },'Duplicate requests fail closed.',DomainException::class);
    $db->pdo->exec("DELETE FROM Requests WHERE auth_code='".$new."'");
    $db->pdo->beginTransaction();
    $throws(static function () use ($repo,$token): void { $repo->removeMatchingRequest(7,$token); },'Ambient transactions are not committed or adopted.',LogicException::class);
    $check($db->pdo->inTransaction(),'Refusal leaves caller-owned transaction intact.');
    $db->pdo->rollBack();
    $db->inactive=true;
    $throws(static function () use ($repo,$token): void { $repo->removeMatchingRequest(7,$token); },'Missing active transaction is refused.',LogicException::class);
    $db->inactive=false;
    $check($repo->removeMatchingRequest(7,$token),'Exact cleanup removes the matching token.');
    $before=count($db->calls);
    $throws(static function () use ($repo): void { $repo->saveRequest('7 OR 1=1','R'.str_repeat('c',32),time()); },'Invalid identity is refused before SQL.',InvalidArgumentException::class);
    $throws(static function () use ($repo): void { $repo->saveRequest(7,'invalid',time()); },'Invalid token is refused before SQL.',InvalidArgumentException::class);
    $check(count($db->calls)===$before,'Invalid inputs do not resolve SQL operations.');
    $throws(static function () use ($repo): void { $repo->removeRequest(7); },'Unqualified cleanup is forbidden.',LogicException::class);
    $throws(static function () use ($repo): void { $repo->changePassword(7,'Owner','Unsafe9'); },'Sequential password mutation is forbidden.',LogicException::class);
    foreach ($db->calls as [$sql,$params,$active]) {
        if (strpos($sql,'WITH (UPDLOCK, HOLDLOCK)')!==false || preg_match('/^(INSERT|DELETE|UPDATE) /',$sql)) {
            $check($active,'Every lock and mutation executes inside the owning transaction.');
        }
    }
    $repo=new SqlRecoveryRepository($db,PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>'phpmd5'],true),$mapping);
    $repo->saveRequest(7,$token,$now);
    $check($repo->completeRecovery(7,'Owner',$token,'Encoded9',$now-3600) && $db->pdo->query('SELECT Secret FROM Accounts')->fetchColumn()===md5('Encoded9'),'Password writes use the existing selected codec.');
    $locked=array_filter($db->calls,static function (array $call): bool { return strpos($call[0],'WITH (UPDLOCK, HOLDLOCK)')!==false; });
    $check(count($locked)>0 && strpos(reset($locked)[0],'[dbo].[Accounts] WITH (UPDLOCK, HOLDLOCK)')!==false,'Owning account row is locked before pending-request mutation.');
    $check(count(array_filter($locked,static function (array $call): bool { return strpos($call[0],'[Website].[dbo].[Requests] WITH (UPDLOCK, HOLDLOCK)')!==false; }))>0,'Request selection uses the same physical session and explicit qualified table under locks.');
};