<?php
declare(strict_types=1);
use WebEngine\Backend\Account\LoginCredentials;
use WebEngine\Backend\Account\LoginSqlGateway;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Native\DraftLoginProvider;

return static function (callable $check, callable $throws): void {
    $fixture=require dirname(__DIR__,3).'/dev/fixtures/native-login-draft.php';
    $state=sys_get_temp_dir().'/omni-draft-login-'.bin2hex(random_bytes(8));
    mkdir($state.'/modules',0700,true);
    $login='<settings><active>1</active><max_login_attempts>3</max_login_attempts><failed_login_timeout>15</failed_login_timeout></settings>';
    file_put_contents($state.'/modules/login.xml',$login);
    $config=new Repository($state);
    $transport=new class implements SqlConnectionInterface {
        public PDO $pdo;
        public array $calls=[];
        public bool $fail=false;
        public int $allocations=0;
        public function __construct() {
            $this->pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $this->pdo->exec('CREATE TABLE Accounts (Identity INT, Login TEXT COLLATE NOCASE, Password TEXT)');
            $this->pdo->exec('CREATE TABLE Attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, ip_address TEXT, unlock_timestamp INT, failed_attempts INT, timestamp INT)');
        }
        public function driver(): string { return 'owned_sqlite_fixture'; }
        public function inTransaction(): bool { return false; }
        public function transaction(callable $operation) { throw new LogicException('No economic transaction in login.'); }
        public function fetchAll(string $sql,array $args=[]): array {
            $this->calls[]=[$sql,$args]; if ($this->fail) throw new RuntimeException('Synthetic transport failure.');
            $statement=$this->pdo->prepare(preg_replace('/^SELECT TOP 2 /','SELECT ',$sql));
            try { $statement->execute($args); return $statement->fetchAll(PDO::FETCH_ASSOC); }
            finally { $statement->closeCursor(); }
        }
        public function fetchOne(string $sql,array $args=[]): ?array {
            if ($sql==='EXEC dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT @AccountID=?') {
                ++$this->allocations; $this->pdo->prepare('UPDATE Accounts SET Identity=77 WHERE Login=?')->execute($args);
                return ['memb_guid'=>77];
            }
            $rows=$this->fetchAll($sql,$args);
            if (count($rows)>1) throw new RuntimeException('Ambiguous strict result.');
            return $rows[0] ?? null;
        }
        public function execute(string $sql,array $args=[]): int {
            $this->calls[]=[$sql,$args]; if ($this->fail) throw new RuntimeException('Synthetic transport failure.');
            $statement=$this->pdo->prepare($sql);
            try { $statement->execute($args); return $statement->rowCount(); }
            finally { $statement->closeCursor(); }
        }
    };
    $requested=[];
    $factory=static function (string $logical,array $snapshot) use (&$requested,$transport) {
        $requested[]=[$logical,$snapshot['SQL_DB_NAME'],$snapshot['SQL_DB_USER']]; return $transport;
    };
    $save=static function (array $settings) use ($config): void { $config->save('webengine',$settings); };
    try {
        foreach (['none','phpmd5'] as $mode) {
            $settings=$fixture($mode); $save($settings); $requested=[];
            $transport->pdo->exec('DELETE FROM Accounts'); $transport->pdo->exec('DELETE FROM Attempts');
            $transport->pdo->prepare('INSERT INTO Accounts VALUES (?,?,?)')->execute([7,'Owner',$mode==='phpmd5'?md5('Synthetic9'):'Synthetic9']);
            $provider=new DraftLoginProvider($config,$factory);
            $attempts=$provider->attempts('ZendaWeb','Attempts');
            $check($requested===[],'Draft composition validates before any transport acquisition.');
            $credentials=new LoginCredentials($provider);
            $check($credentials->verify('owner','Synthetic9')===['id'=>7,'username'=>'Owner'],'Draft '.$mode.' credentials use the reviewed table, codec and canonical identity.');
            $check(count($requested)===1 && $requested[0]===['Me_MuOnline','GameFixture','synthetic-user'],'Account acquisition uses only the catalog logical owner and captured settings.');
            $check($credentials->verify('Owner','Wrong9')===null,'Draft '.$mode.' credentials reject wrong passwords.');
            $check($attempts->recordFailure('Owner','127.0.0.1') && $attempts->count('127.0.0.1')===1,'Draft composition shares the real lockout SQL owner.');
            $check(count($requested)===2 && $requested[1][0]==='ZendaWeb','The website handle is explicit and pinned separately.');
            $attempts->clear('127.0.0.1');
            $check(count($requested)===2,'Repeated account and lockout operations reuse their handles.');
        }
        $settings=$fixture(); $contract=$settings['game_autodraft']['active'];
        $projection=AutoDraftRuntime::loginProjection($contract);
        $check($projection['version']===1 && $projection['scope']==='credential_login' && count($projection['mapping'])===4,'Login projection exposes only its versioned credential scope.');
        $check($projection['contract_revision']===Repository::revisionOf($contract) && strpos(json_encode($projection),'synthetic-db-password')===false,'Projection binds the complete contract and carries no deployment credentials.');
        $settings=$fixture(); $settings['game_autodraft']['active']['catalog']['_TBL_MI_']['connection']='MuOnline';
        $save($settings); $requested=[]; (new DraftLoginProvider($config,$factory))->userExists('Owner');
        $check($requested[0][0]==='MuOnline','Changing the reviewed account owner changes the requested role, without a familiar-role fallback.');
        $bad=[];
        $missing=$contract; unset($missing['codec']); $bad[]=$missing;
        $missing=$contract; unset($missing['capabilities']['website_account_identity'],$missing['adapter']['capabilities']['website_account_identity']); $bad[]=$missing;
        $missing=$contract; unset($missing['limits']['username_min_len']); $bad[]=$missing;
        $missing=$contract; $missing['limits']['password_max_len']=2048; $bad[]=$missing;
        $missing=$contract; $missing['limits']['username_min_len']=11; $bad[]=$missing;
        $missing=$contract; $missing['catalog']['_TBL_MI_']['schema']='private'; $bad[]=$missing;
        $missing=$contract; $column=$missing['catalog']['_TBL_MI_']['columns']['_CLMN_PASSWD_'];
        unset($missing['catalog']['_TBL_MI_']['columns']['_CLMN_PASSWD_']);
        $missing['catalog']['_TBL_MS_']['columns']['_CLMN_PASSWD_']=$column; $bad[]=$missing;
        $missing=$contract; $missing['capabilities']['case_sensitive_password']=true; $missing['adapter']['capabilities']=$missing['capabilities']; $bad[]=$missing;
        foreach ($bad as $candidate) {
            $settings=$fixture(); $settings['game_autodraft']['active']=$candidate; $save($settings); $requested=[];
            $throws(static function () use ($config,$factory): void { new DraftLoginProvider($config,$factory); },'Missing/contradicting login declarations refuse native composition.',DomainException::class);
            $check($requested===[],'Invalid declarations refuse before transport acquisition.');
        }
        foreach (['none','staged','target','codec','website'] as $invalid) {
            $settings=$fixture();
            if ($invalid==='none') unset($settings['game_autodraft']);
            if ($invalid==='staged') { $settings['game_autodraft']['draft']=$settings['game_autodraft']['active']; unset($settings['game_autodraft']['active']); }
            if ($invalid==='target') $settings['SQL_DB_HOST']='changed.fixture.invalid';
            if ($invalid==='codec') { $settings['SQL_PASSWORD_ENCRYPTION']='phpmd5'; $settings['game_autodraft']['active']['target']=AutoDraftRuntime::target($settings); }
            if ($invalid==='website') { $settings['game_autodraft']['active']['capabilities']['website_account_identity']=true; $settings['game_autodraft']['active']['adapter']['capabilities']['website_account_identity']=true; }
            $save($settings); $requested=[];
            $throws(static function () use ($config,$factory): void { new DraftLoginProvider($config,$factory); },'Inactive, stale, codec-mismatched or split website-identity configuration refuses.',DomainException::class);
            $check($requested===[],'No fallback/acquisition on unusable active configuration.');
        }
        foreach (['contract','credentials','login_policy'] as $change) {
            $settings=$fixture(); $save($settings); file_put_contents($state.'/modules/login.xml',$login);
            $provider=new DraftLoginProvider($config,$factory); $attempts=$provider->attempts('ZendaWeb','Attempts');
            $provider->userExists('Owner'); $before=count($transport->calls);
            if ($change==='contract') { $settings['game_autodraft']['active']['content']=['new'=>'revision']; $save($settings); }
            if ($change==='credentials') { $settings['SQL_DB_PASS']='changed-synthetic-password'; $save($settings); }
            if ($change==='login_policy') file_put_contents($state.'/modules/login.xml',str_replace('>3<','>4<',$login));
            $throws(static function () use ($provider): void { $provider->validateUser('Owner','Synthetic9'); },'An acquired repository rejects changed contract/configuration before the next query.',DomainException::class);
            $throws(static function () use ($attempts): void { $attempts->count('127.0.0.1'); },'Lockout reads reject changed configuration too.',DomainException::class);
            $check(count($transport->calls)===$before,'Stale configuration issues no more SQL.');
        }
        file_put_contents($state.'/modules/login.xml',$login); $save($fixture());
        $before=count($transport->calls);
        $provider=new DraftLoginProvider($config,static function () use ($save,$fixture,$transport) {
            $changed=$fixture(); $changed['SQL_DB_PASS']='changed-during-acquisition'; $save($changed); return $transport;
        });
        $throws(static function () use ($provider): void { $provider->userExists('Owner'); },'Configuration drift during acquisition fails before using the returned handle.',DomainException::class);
        $check(count($transport->calls)===$before,'Acquisition drift does not run a credential query.');
        $save($fixture()); $provider=new DraftLoginProvider($config,static function () { return new stdClass(); });
        $throws(static function () use ($provider): void { $provider->userExists('Owner'); },'Factories must return the existing strict transport contract.',LogicException::class);
        $provider=new DraftLoginProvider($config,$factory);
        foreach ([['unknown','Attempts'],['ZendaWeb','Attempts;DROP']] as [$role,$table]) {
            $throws(static function () use ($provider,$role,$table): void { $provider->attempts($role,$table); },'Invalid website storage refuses before SQL.',InvalidArgumentException::class);
        }
        file_put_contents($state.'/modules/login.xml','<settings><active>1</active><max_login_attempts>nope</max_login_attempts></settings>');
        $provider=new DraftLoginProvider($config,$factory);
        $throws(static function () use ($provider): void { $provider->attempts('ZendaWeb','Attempts'); },'Native lockout policy is required, never supplied by a default.',DomainException::class);
        file_put_contents($state.'/modules/login.xml',$login);
        $save($fixture('none',false,true)); $transport->pdo->exec('DELETE FROM Accounts');
        $transport->pdo->prepare('INSERT INTO Accounts VALUES (?,?,?)')->execute([null,'Owner','Synthetic9']);
        $provider=new DraftLoginProvider($config,$factory);
        $check($provider->validateUser('Owner','Wrong9')===false && $transport->allocations===0,'Website-only identities are never allocated after a wrong password.');
        $check((new LoginCredentials($provider))->verify('Owner','Synthetic9')===['id'=>77,'username'=>'Owner'] && $transport->allocations===1,'Website-only IDs retain the strict existing allocation operation after verification.');
        // Adapter conventions: ordered history remains first-row; zero-row writes are successful.
        $gateway=new LoginSqlGateway(static function () use ($transport) { return $transport; },static function (): void {});
        $transport->pdo->prepare('INSERT INTO Accounts VALUES (?,?,?)')->execute([78,'Other','Synthetic9']);
        $check($gateway->query_fetch_single('SELECT * FROM Accounts ORDER BY Identity')['Identity']===77,'Legacy first-row semantics survive strict-transport adaptation.');
        $check($gateway->query('DELETE FROM Accounts WHERE Identity=?',[999]),'Zero affected rows do not become a failed statement.');
        $throws(static function () use ($gateway): void { $gateway->fetchOneOrFail('SELECT * FROM Accounts'); },'Procedure/strict reads keep ambiguity rejection.',RuntimeException::class);
        $transport->fail=true; $save($fixture()); $requested=[]; $provider=new DraftLoginProvider($config,$factory);
        $throws(static function () use ($provider): void { $provider->userExists('Owner'); },'Transport errors remain failures.',RuntimeException::class);
        $check(count($requested)===1,'Transport failure triggers no second role or fallback handle.');
        $transport->fail=false;
        $requested=[];
        $provider=new DraftLoginProvider($config,static function (string $logical,array &$snapshot) use (&$requested,$transport) {
            $requested[]=$snapshot['SQL_DB_USER']; $snapshot['SQL_DB_USER']='mutated-local-copy'; return $transport;
        });
        $provider->userExists('Owner'); $provider->attempts('ZendaWeb','Attempts')->count('127.0.0.1');
        $check($requested===['synthetic-user','synthetic-user'],'An operator callback cannot mutate the provider snapshot by reference.');
        // SQL Server-only formats and byte expressions are recording plans, never SQLite execution evidence.
        $recording=new class implements SqlConnectionInterface {
            public array $calls=[];
            public function driver(): string { return 'recording_only'; }
            public function inTransaction(): bool { return false; }
            public function transaction(callable $operation) { throw new LogicException('Unexpected transaction.'); }
            public function fetchAll(string $sql,array $args=[]): array { $this->calls[]=[$sql,$args]; return [['Identity'=>7,'Login'=>'Owner','PrivateField'=>'not-public']]; }
            public function fetchOne(string $sql,array $args=[]): ?array { return $this->fetchAll($sql,$args)[0]; }
            public function execute(string $sql,array $args=[]): int { return -1; }
        };
        foreach (['none','phpmd5','wzmd5','sha256'] as $mode) foreach ([false,true] as $bytes) {
            $save($fixture($mode,$bytes)); $recording->calls=[];
            $provider=new DraftLoginProvider($config,static function () use ($recording) { return $recording; });
            $check((new LoginCredentials($provider))->verify('owner','Synthetic9')===['id'=>7,'username'=>'Owner'],'Draft '.$mode.' recording plan resolves only bounded canonical identity.');
            [$sql,$args]=$recording->calls[2];
            $check((strpos($sql,'CONVERT(varbinary(max),[Password])')!==false)===$bytes,'Draft '.$mode.' comparison follows the explicit codec byte policy.');
            if ($mode==='wzmd5') $check(strpos($sql,'[dbo].[fn_md5](?, ?)')!==false && $args===[7,'Synthetic9','Owner'],'Draft Webzen plan binds canonical username to the existing codec.');
            if ($mode==='sha256') $check(count($args)===3 && strlen($args[1])===32 && strlen($args[2])===32,'Draft SHA256 plan retains the existing bound chunk encoding.');
            $check(strpos(json_encode(AutoDraftRuntime::loginProjection($fixture($mode,$bytes)['game_autodraft']['active'])),'synthetic-salt')===false,'Login metadata never exports deployment salt.');
        }
        $unknownRows=new LoginSqlGateway(static function () use ($recording) { return $recording; },static function (): void {});
        $check($unknownRows->query('UPDATE RecordingOnly'),'Unknown affected-row counts also retain statement-success semantics.');
    } finally {
        $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($state,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
        rmdir($state);
    }
};
