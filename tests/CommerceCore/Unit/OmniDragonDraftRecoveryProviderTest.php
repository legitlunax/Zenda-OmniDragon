<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Native\DraftRecoveryProvider;

return static function (callable $check,callable $throws): void {
    $fixture=require dirname(__DIR__,3).'/dev/fixtures/native-login-draft.php';
    $state=sys_get_temp_dir().'/omni-draft-recovery-'.bin2hex(random_bytes(8));
    mkdir($state.'/modules',0700,true);
    $config=new Repository($state);
    $xml='<settings><active>1</active><recovery_request_timeout>1</recovery_request_timeout></settings>';
    file_put_contents($state.'/modules/forgotpassword.xml',$xml);
    $settings=$fixture();
    $settings['game_autodraft']['active']['mappings']['_CLMN_EMAIL_']='Contact';
    $settings['game_autodraft']['active']['catalog']['_TBL_MI_']['columns']['_CLMN_EMAIL_']=['label'=>'Email'];
    $transport=new class implements SqlConnectionInterface {
        public array $calls=[];
        public bool $active=false;
        public int $commits=0;
        public int $rollbacks=0;
        public $onWrite=null;
        public function driver(): string { return 'recording_only'; }
        public function inTransaction(): bool { return $this->active; }
        public function fetchAll(string $sql,array $params=[]): array {
            $this->calls[]=[$sql,$params];
            return strpos($sql,'FROM [dbo].[Accounts]')!==false ? [['id'=>7,'username'=>'Owner','email'=>'owner@example.test']] : [];
        }
        public function fetchOne(string $sql,array $params=[]): ?array { return $this->fetchAll($sql,$params)[0] ?? null; }
        public function execute(string $sql,array $params=[]): int {
            $this->calls[]=[$sql,$params]; if ($this->onWrite!==null) ($this->onWrite)(); return 1;
        }
        public function transaction(callable $operation) {
            $this->active=true;
            try { $result=$operation($this); ++$this->commits; return $result; }
            catch (Throwable $error) { ++$this->rollbacks; throw $error; }
            finally { $this->active=false; }
        }
    };
    $requests=[];
    $factory=static function (string $logical,array $snapshot) use (&$requests,$transport) {
        $requests[]=[$logical,$snapshot]; return $transport;
    };
    $save=static function (array $value) use ($config): void { $config->save('webengine',$value); };
    try {
        $save($settings);
        $projection=AutoDraftRuntime::recoveryProjection($settings['game_autodraft']['active']);
        $check($projection['scope']==='credential_recovery' && $projection['mapping']['_CLMN_EMAIL_']==='Contact','Recovery extends the existing credential projection with its owned reviewed email.');
        $repo=DraftRecoveryProvider::repository($config,$factory,'Website.dbo.Requests');
        $check(count($requests)===1 && $requests[0][0]==='Me_MuOnline' && $transport->calls===[],'One owning account-role transport is selected without account queries.');
        $check($repo->accountByEmail('owner@example.test')['id']===7,'Draft-composed repository reads canonical account identity.');
        $check(strpos($transport->calls[0][0],'[Contact] AS [email]')!==false,'Email comes from the reviewed mapping, not a legacy fallback.');
        foreach (['missing_email','foreign_email','disabled','website_identity','codec','missing_active'] as $kind) {
            $candidate=$settings;
            if ($kind==='missing_email') {
                unset($candidate['game_autodraft']['active']['mappings']['_CLMN_EMAIL_'],$candidate['game_autodraft']['active']['catalog']['_TBL_MI_']['columns']['_CLMN_EMAIL_']);
            } elseif ($kind==='foreign_email') {
                unset($candidate['game_autodraft']['active']['catalog']['_TBL_MI_']['columns']['_CLMN_EMAIL_']);
                $candidate['game_autodraft']['active']['catalog']['_TBL_CHR_']['columns']['_CLMN_EMAIL_']=['label'=>'Not an account email'];
            } elseif ($kind==='disabled') {
                file_put_contents($state.'/modules/forgotpassword.xml','<settings><active>0</active></settings>');
            } elseif ($kind==='website_identity') {
                $candidate['game_autodraft']['active']['capabilities']['website_account_identity']=true;
                $candidate['game_autodraft']['active']['adapter']['capabilities']['website_account_identity']=true;
            } elseif ($kind==='codec') {
                $candidate['game_autodraft']['active']['codec']['password']['mode']='phpmd5';
            } else unset($candidate['game_autodraft']['active']);
            $save($candidate); $requests=[];
            $throws(static function () use ($config,$factory): void { DraftRecoveryProvider::repository($config,$factory,'Website.dbo.Requests'); },'Missing/contradictory '.$kind.' evidence refuses recovery composition.',DomainException::class);
            $check($requests===[],'Invalid '.$kind.' evidence does not request a transport.');
            file_put_contents($state.'/modules/forgotpassword.xml',$xml);
        }
        $save($settings); $requests=[];
        $throws(static function () use ($config,$factory): void { DraftRecoveryProvider::repository($config,$factory,'Requests'); },'Unqualified website storage is refused.',InvalidArgumentException::class);
        $check($requests===[],'Invalid website storage never requests a transport.');
        $throws(static function () use ($config): void { DraftRecoveryProvider::repository($config,static function () { return new stdClass(); },'Website.dbo.Requests'); },'Transport must satisfy the shared strict interface.',LogicException::class);
        $repo=DraftRecoveryProvider::repository($config,$factory,'Website.dbo.Requests');
        $before=count($transport->calls);
        $changed=$settings; $changed['game_autodraft']['active']['mappings']['_CLMN_EMAIL_']='NewContact'; $save($changed);
        $throws(static function () use ($repo): void { $repo->accountById(7); },'Changed mapping invalidates a retained repository.',DomainException::class);
        $check(count($transport->calls)===$before,'Changed snapshot is refused before SQL.');
        $save($settings);
        $repo=DraftRecoveryProvider::repository($config,$factory,'Website.dbo.Requests');
        file_put_contents($state.'/modules/forgotpassword.xml','<settings><active>0</active></settings>');
        $throws(static function () use ($repo): void { $repo->pendingRequest(7); },'Disabling recovery invalidates a retained repository.',DomainException::class);
        file_put_contents($state.'/modules/forgotpassword.xml',$xml);
        $save($settings);
        $throws(static function () use ($config,$settings,$transport): void {
            DraftRecoveryProvider::repository($config,static function () use ($config,$settings,$transport) {
                $changed=$settings; $changed['SQL_DB_USER']='changed-during-transport'; $config->save('webengine',$changed); return $transport;
            },'Website.dbo.Requests');
        },'Configuration change during transport resolution is refused.',DomainException::class);
        $save($settings);
        $repo=DraftRecoveryProvider::repository($config,$factory,'Website.dbo.Requests');
        $transport->onWrite=static function () use ($state): void { file_put_contents($state.'/modules/forgotpassword.xml','<settings><active>0</active></settings>'); };
        $before=$transport->rollbacks;
        $throws(static function () use ($repo): void { $repo->saveRequest(7,'R'.str_repeat('a',32),time()); },'Configuration drift before commit aborts the recovery transaction.',DomainException::class);
        $check($transport->rollbacks===$before+1 && !$transport->active,'Post-operation guard failure reaches the existing transaction rollback owner.');
        $transport->onWrite=null;
    } finally {
        $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($state,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); }
        rmdir($state);
    }
};