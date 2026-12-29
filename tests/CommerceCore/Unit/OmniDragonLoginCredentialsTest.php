<?php
declare(strict_types=1);
use WebEngine\Backend\Account\LoginCredentials;
use WebEngine\Backend\Account\LoginException;
use WebEngine\Backend\Account\LoginRepository;

return static function (callable $check, callable $throws): void {
    $path=dirname(__DIR__,3).'/dev/tests/login-authentication.php';
    $process=proc_open([PHP_BINARY,$path],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated login fixture.');
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]); fclose($pipes[2]); $status=proc_close($process);
    $check($status===0 && $err==='', 'Real credential/common/login/session pipeline passes: '.$out.$err);
    $check(strpos($out,'38 login checks across two credential modes')!==false,'Both supported SQLite credential modes executed.');
    $repository=new class implements LoginRepository {
        public array $calls=[];
        public $id=null;
        public $row=null;
        public function usernameColumn(): string { return 'memb___id'; }
        public function userExists($username) { $this->calls[]='exists'; return true; }
        public function validateUser($username,$password) { $this->calls[]='verify'; return true; }
        public function retrieveUserID($username) { $this->calls[]='id'; return $this->id; }
        public function accountInformation($id) { $this->calls[]='row'; return $this->row; }
    };
    $credentials=new LoginCredentials($repository);
    $throws(static function () use ($credentials): void { $credentials->verify([], 'input'); },'Malformed input rejects before repository use.',LoginException::class);
    $check($repository->calls===[],'Input refusal never queries an account.');
    $throws(static function () use ($credentials): void { $credentials->verify('Player','input'); },'Missing verified account ID rejects.',LoginException::class);
    $check($repository->calls===['exists','verify','id'],'An unavailable ID cannot reach account row resolution.');
    $repository->calls=[]; $repository->id=7;
    $throws(static function () use ($credentials): void { $credentials->verify('Player','input'); },'Missing verified account row rejects.',LoginException::class);
    $check($repository->calls===['exists','verify','id','row'],'Verified identity resolution follows the existing order.');
};
