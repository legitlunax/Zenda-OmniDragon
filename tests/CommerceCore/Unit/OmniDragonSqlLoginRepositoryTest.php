<?php
declare(strict_types=1);
use WebEngine\Backend\Account\SqlLoginRepository;
use WebEngine\Backend\Account\LoginCredentials;
use WebEngine\Backend\Game\PasswordCodec;

return static function (callable $check,callable $throws): void {
    $map=['_TBL_MI_'=>'ReviewedAccounts','_CLMN_USERNM_'=>'Login','_CLMN_MEMBID_'=>'Identity','_CLMN_PASSWD_'=>'Secret'];
    $policy=['case_sensitive_password'=>false,'website_account_identity'=>false];
    $db=new class {
        public PDO $pdo;
        public array $queries=[];
        public int $allocations=0;
        public function __construct() { $this->pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
        public function query_fetch($sql,$params=[]) {
            $this->queries[]=[$sql,$params];
            $statement=$this->pdo->prepare(preg_replace('/^SELECT TOP 2 /','SELECT ',$sql));
            $statement->execute($params); return $statement->fetchAll(PDO::FETCH_ASSOC) ?: null;
        }
        public function query_fetch_single($sql,$params=[]) { return $this->query_fetch($sql,$params)[0] ?? null; }
        public function fetchOneOrFail($sql,$params=[]) {
            if ($sql!=='EXEC dbo.ZendaWeb_KAYITO_ENSURE_ACCOUNT @AccountID=?') throw new RuntimeException('Unexpected allocation SQL.');
            ++$this->allocations;
            $this->pdo->prepare('UPDATE ReviewedAccounts SET Identity=77 WHERE Login=?')->execute($params);
            return ['memb_guid'=>77];
        }
    };
    $db->pdo->exec('CREATE TABLE ReviewedAccounts (Identity INT, Login TEXT COLLATE NOCASE, Secret TEXT, PrivateField TEXT)');
    foreach (['none','phpmd5'] as $mode) {
        $db->pdo->exec('DELETE FROM ReviewedAccounts'); $db->queries=[];
        $stored=$mode==='phpmd5'?md5('Password9'):'Password9';
        $db->pdo->prepare('INSERT INTO ReviewedAccounts VALUES (?,?,?,?)')->execute([7,'Player',$stored,'private']);
        $repository=new SqlLoginRepository($db,PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>$mode],false),$map,$policy);
        $credentials=new LoginCredentials($repository);
        $check($credentials->verify('player','Password9')===['id'=>7,'username'=>'Player'],'Native '.$mode.' credentials use canonical identity and existing codec.');
        $check($credentials->verify('Player','Wrong9')===null,'Native '.$mode.' comparison rejects wrong passwords.');
        $check($repository->userExists('Missing')===null && $repository->accountInformation(999)===null,'Absent native rows retain unavailable outcomes.');
        $before=count($db->queries);
        $check($repository->userExists('bad_name')===null && $repository->validateUser('Player',[])===null && $repository->accountInformation('1;DROP')===null,'Invalid native input is rejected.');
        $check(count($db->queries)===$before,'Invalid native input requests no SQL.');
        $db->pdo->prepare('INSERT INTO ReviewedAccounts VALUES (?,?,?,?)')->execute([8,'Player',$stored,'other']);
        $check($credentials->verify('Player','Password9')===null,'Ambiguous native usernames cannot authenticate.');
        foreach ($db->queries as [$sql,$params]) $check(strpos($sql,'Password9')===false && strpos($sql,'Wrong9')===false && strpos($sql,md5('Password9'))===false,'Credentials remain bound parameters, never SQL text.');
    }
    $resolved=0;
    $factory=static function () use (&$resolved,$db) { ++$resolved; return $db; };
    $incomplete=$map; unset($incomplete['_CLMN_PASSWD_']);
    $throws(static function () use ($factory,$incomplete,$policy): void { new SqlLoginRepository($factory,PasswordCodec::fromConfig([]),$incomplete,$policy); },'Missing reviewed credential mappings refuse construction.',DomainException::class);
    $check($resolved===0,'Incomplete mappings refuse before connection acquisition.');
    $lazy=new SqlLoginRepository($factory,PasswordCodec::fromConfig([],false),$map,$policy);
    $lazy->userExists('Player'); $lazy->userExists('Player');
    $check($resolved===1,'Native credential reads pin one lazily resolved connection.');
    $throws(static function () use ($db,$map): void { new SqlLoginRepository($db,PasswordCodec::fromConfig([]),$map,[]); },'Native credential behavior must be explicit.',InvalidArgumentException::class);
    $throws(static function () use ($db,$map,$policy): void { new SqlLoginRepository($db,PasswordCodec::fromConfig([],true),$map,$policy); },'Contradicting codec and comparison policy fails closed.',DomainException::class);
    $throws(static function () use ($db,$map,$policy): void { new SqlLoginRepository($db,PasswordCodec::fromConfig([]),$map,$policy,['username_min_len'=>10,'username_max_len'=>1]); },'Invalid native limits fail closed.',InvalidArgumentException::class);

    // Website IDs are allocated only after a successful existing-account password check.
    $db->pdo->exec('DELETE FROM ReviewedAccounts');
    $db->pdo->prepare('INSERT INTO ReviewedAccounts VALUES (?,?,?,?)')->execute([null,'Player','Password9','private']);
    $websitePolicy=$policy; $websitePolicy['website_account_identity']=true;
    $website=new SqlLoginRepository($db,PasswordCodec::fromConfig([],false),$map,$websitePolicy);
    $check($website->validateUser('Player','Wrong9')===false && $db->allocations===0,'Wrong password cannot allocate a website identity.');
    $check($website->validateUser('Player','Password9')===true && $db->allocations===1,'Successful native credential verification retains website-only ID allocation.');
    $check($website->retrieveUserID('Player')===77,'Allocated identity is read from the existing account destination.');

    // Validate SQL Server-only expressions without pretending SQLite certifies their execution.
    $recording=new class {
        public array $queries=[];
        public function query_fetch($sql,$params=[]) { $this->queries[]=[$sql,$params]; return [['Identity'=>7,'Login'=>'Player']]; }
        public function query_fetch_single($sql,$params=[]) { $this->queries[]=[$sql,$params]; return ['Identity'=>7]; }
    };
    foreach (['none','phpmd5','wzmd5','sha256'] as $mode) {
        $recording->queries=[];
        $codec=PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION'=>$mode,'SQL_SHA256_SALT'=>'synthetic-salt'],true);
        $native=new SqlLoginRepository($recording,$codec,$map,['case_sensitive_password'=>true,'website_account_identity'=>false]);
        $check($native->validateUser('player','Password9')===true,'Recording adapter traverses the '.$mode.' native comparison plan.');
        [$sql,$params]=end($recording->queries);
        $check(strpos($sql,'CAST(CAST(? AS varchar(20)) AS int)')!==false && strpos($sql,'CONVERT(varbinary(max),[Secret])')!==false,'Native ID casts and byte comparison are explicit for '.$mode.'.');
        if ($mode==='wzmd5') $check(strpos($sql,'[dbo].[fn_md5](?, ?)')!==false && $params===[7,'Password9','Player'],'Webzen SQL binds the verified canonical username.');
        if ($mode==='sha256') $check(count($params)===3 && strlen($params[1])===32 && strlen($params[2])===32,'Salted SHA256 retains two 32-character bound chunks.');
    }
};
