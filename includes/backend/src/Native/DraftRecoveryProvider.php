<?php
declare(strict_types=1);
namespace WebEngine\Backend\Native;

use WebEngine\Backend\Account\SqlRecoveryRepository;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PasswordCodec;

/** Explicit opt-in composition, never a profile or second compatibility registry. */
final class DraftRecoveryProvider
{
    public static function repository(Repository $config, callable $transports, string $requestTable): SqlRecoveryRepository
    {
        // Website-owned storage is operator configuration, never a game mapping or inferred alias.
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}(\.[A-Za-z_][A-Za-z0-9_]{0,127}){1,2}$/D',$requestTable)) {
            throw new \InvalidArgumentException('Recovery requires an explicitly qualified website request table.');
        }
        $runtime=new AutoDraftRuntime($config);
        $snapshot=static function () use ($runtime,$config): array {
            $state=$runtime->loginSnapshot();
            $config->forget('forgotpassword');
            $state['recovery']=$config->xml('forgotpassword');
            return $state;
        };
        $state=$snapshot();
        if (empty($state['recovery']['active'])) throw new \DomainException('Native recovery is disabled.');
        $projection=AutoDraftRuntime::recoveryProjection($state['contract']);
        // This slice cannot invent/allocate website identities during a password reset.
        if ($projection['behavior']['website_account_identity']) throw new \DomainException('Native recovery requires a reviewed persistent account identity.');
        $m=$projection['mapping'];
        $mapping=['account_table'=>'dbo.'.$m['_TBL_MI_'],'account_id'=>$m['_CLMN_MEMBID_'],
            'username'=>$m['_CLMN_USERNM_'],'password'=>$m['_CLMN_PASSWD_'],'email'=>$m['_CLMN_EMAIL_'],'request_table'=>$requestTable];
        if (count(array_unique([$mapping['account_id'],$mapping['username'],$mapping['password'],$mapping['email']]))!==4) {
            throw new \DomainException('Recovery account columns must be distinct.');
        }
        $codec=PasswordCodec::fromDraft($state['contract'],$state['settings']);
        $revision=Repository::revisionOf($state);
        $guard=static function () use ($snapshot,$revision): void {
            if (!hash_equals($revision,Repository::revisionOf($snapshot()))) {
                throw new \DomainException('Native recovery configuration changed. Rebuild its composition.');
            }
        };
        $settings=$state['settings'];
        $connection=$transports($projection['connection'],$settings);
        if (!$connection instanceof SqlConnectionInterface) throw new \LogicException('Native recovery requires a strict SQL transport.');
        $guard();
        return new SqlRecoveryRepository($connection,$codec,$mapping,$guard);
    }
}