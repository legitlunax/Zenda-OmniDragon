<?php
declare(strict_types=1);
/** Test-only composition, copied into an owned package; never use installed configuration. */
$state=getenv('OMNIDRAGON_NATIVE_TEST_STATE');
if (!is_string($state) || !is_file($state.'/.owned-native-fixture')) throw new RuntimeException('Owned fixture state is required.');
if (PHP_SAPI==='cli' && ($argv[1] ?? '')==='--init') {
    mkdir($state.'/config/modules',0700,true);
    mkdir($state.'/runtime',0700);
    require __DIR__.'/native/bootstrap.php';
    $fixture=require __DIR__.'/native-login-draft.php';
    file_put_contents($state.'/config/webengine.json',json_encode($fixture()));
    file_put_contents($state.'/config/modules/login.xml','<settings><active>1</active><enable_session_timeout>1</enable_session_timeout><session_timeout>3600</session_timeout><persistent_session_days>1</persistent_session_days><max_login_attempts>5</max_login_attempts><failed_login_timeout>15</failed_login_timeout></settings>');
    file_put_contents($state.'/config/modules/forgotpassword.xml','<settings><active>1</active><recovery_request_timeout>1</recovery_request_timeout></settings>');
    $pdo=new PDO('sqlite:'.$state.'/accounts.sqlite');
    $pdo->exec('CREATE TABLE Accounts (Identity INT, Login TEXT COLLATE NOCASE, Password TEXT, Email TEXT)');
    $pdo->exec('CREATE TABLE Attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, ip_address TEXT, unlock_timestamp INT, failed_attempts INT, timestamp INT)');
    $pdo->exec('CREATE TABLE Requests (user_id INT PRIMARY KEY, new_password TEXT, auth_code TEXT, request_date INT)');
    foreach ([[7,'Owner'],[8,'Viewer'],[9,'Staff']] as $user) $pdo->prepare('INSERT INTO Accounts VALUES (?,?,?,?)')->execute([$user[0],$user[1],'Synthetic9',strtolower($user[1]).'@example.test']);
    exit;
}
final class NativeEntryFixtureDatabase implements WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface
{
    private PDO $pdo;
    public function __construct(string $state) { $this->pdo=new PDO('sqlite:'.$state.'/accounts.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
    public function fetchAll(string $sql,array $args=[]): array {
        $statement=$this->pdo->prepare(preg_replace('/^SELECT TOP 2 /','SELECT ',$sql));
        try { $statement->execute($args); return $statement->fetchAll(PDO::FETCH_ASSOC); }
        finally { $statement->closeCursor(); }
    }
    public function fetchOne(string $sql,array $args=[]): ?array {
        $rows=$this->fetchAll($sql,$args);
        if (count($rows)>1) throw new RuntimeException('Ambiguous owned fixture result.');
        return $rows[0] ?? null;
    }
    public function driver(): string { return 'owned_sqlite_fixture'; }
    public function inTransaction(): bool { return false; }
    public function transaction(callable $operation) { throw new LogicException('No economic transaction in native fixture.'); }
    public function execute(string $sql,array $args=[]): int {
        $statement=$this->pdo->prepare($sql);
        try { $statement->execute($args); return $statement->rowCount(); } finally { $statement->closeCursor(); }
    }
}
$database=null;
$config=new WebEngine\Backend\Config\Repository($state.'/config');
$logger=new WebEngine\Backend\Support\Logger($state.'/audit.log');
$transports=static function (string $logical,array $snapshot) use ($state,&$database): WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface {
    if (!in_array($logical,['Me_MuOnline','ZendaWeb'],true)) throw new LogicException('Unexpected fixture connection.');
    return $database ?? ($database=new NativeEntryFixtureDatabase($state));
};
require __DIR__.'/native-recovery.php';
$recovery=static function () use ($state,$config): WebEngine\Backend\Account\RecoveryFlow {
    $pdo=new PDO('sqlite:'.$state.'/accounts.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $settings=$config->legacy();
    $codec=WebEngine\Backend\Game\PasswordCodec::fromDraft($settings['game_autodraft']['active'],$settings);
    return new WebEngine\Backend\Account\RecoveryFlow(new NativeRecoveryFixtureRepository($pdo,$codec),new NativeRecoveryFixtureMailer($state.'/outbox.json'),
        static function ($id,$token): string { return getenv('OMNIDRAGON_NATIVE_TEST_ORIGIN').'/#recover='.rawurlencode((string)$id).'&token='.rawurlencode($token); },
        static function ($email): bool { return filter_var($email,FILTER_VALIDATE_EMAIL)!==false; },
        static function ($password) use ($settings): bool { return is_string($password) && strlen($password)>=$settings['game_autodraft']['active']['limits']['password_min_len'] && strlen($password)<=$settings['game_autodraft']['active']['limits']['password_max_len']; },
        static function (): int { return 3600; });
};
return WebEngine\Backend\Native\Application::fromActiveDraft($config,$transports,'ZendaWeb','Attempts',$state.'/runtime',$logger,
    static function () use ($state,$config,$logger) { return new WebEngine\Backend\Omniversal\DownloadSettings($config,$logger,$state.'/config/modules/downloads.xml'); },$recovery);
