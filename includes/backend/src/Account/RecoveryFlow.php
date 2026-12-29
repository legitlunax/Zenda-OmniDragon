<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

/** Shared recovery operation. No globals, account SQL, password algorithm or HTTP behavior. */
final class RecoveryFlow
{
    private RecoveryRepository $repository;
    private WorkflowMailer $mailer;
    private $link;
    private $emailValid;
    private $passwordValid;
    private $timeout;
    private $legacy;
    public function __construct(RecoveryRepository $repository, WorkflowMailer $mailer, callable $link,
        callable $emailValid, callable $passwordValid, callable $timeout, ?callable $legacy=null)
    {
        $this->repository=$repository; $this->mailer=$mailer; $this->link=$link;
        $this->emailValid=$emailValid; $this->passwordValid=$passwordValid; $this->timeout=$timeout; $this->legacy=$legacy;
    }
    public static function isToken($token): bool { return is_string($token) && strncmp($token,'R',1)===0; }
    public function nativeReady(): bool
    {
        if (!$this->repository instanceof AtomicRecoveryRepository || $this->legacy!==null) return false;
        $this->lifetime();
        return true;
    }
    private function supplied($value): bool { return is_scalar($value) && $value!=='' && $value!==false; }
    private function lifetime(): int
    {
        $seconds=($this->timeout)();
        if (!is_int($seconds) || $seconds<1) throw new \LogicException('Explicit recovery lifetime is required.');
        return $seconds;
    }
    private function remove($id, string $token): void
    {
        if ($this->repository instanceof AtomicRecoveryRepository) $this->repository->removeMatchingRequest($id,$token);
        else $this->repository->removeRequest($id);
    }
    public function request($email, $ip): string
    {
        if (!$this->supplied($email) || !$this->supplied($ip) || !($this->emailValid)($email)
            || !filter_var($ip,FILTER_VALIDATE_IP)) throw new RecoveryException('error_30');
        $account=$this->repository->accountByEmail($email);
        if ($account===null) return 'success_6';
        try { $token='R'.bin2hex(random_bytes(16)); }
        catch (\Exception $error) { throw new RecoveryException('error_23',0,$error); }
        if (!$this->repository->saveRequest($account['id'],$token,time())) throw new RecoveryException('error_23');
        $link=($this->link)($account['id'],$token);
        try {
            $this->mailer->send('PASSWORD_RECOVERY_REQUEST',[
                '{USERNAME}'=>static function () use ($account) { return $account['username']; },
                '{DATE}'=>static function () { return date('Y-m-d @ h:i a'); },
                '{IP_ADDRESS}'=>$ip,'{LINK}'=>$link],
                static function () use ($account) { return $account['email']; });
        } catch (\Exception $error) {
            $this->remove($account['id'],$token);
            throw new RecoveryException('error_23',0,$error);
        }
        return 'success_6';
    }
    public function verify($id, $token, $legacyEmail=null): array
    {
        if (!$this->supplied($id) || !preg_match('/^\+?[0-9]+$/D',(string)$id) || !$this->supplied($token)) throw new RecoveryException('error_31');
        $account=$this->repository->accountById($id);
        if ($account===null) throw new RecoveryException('error_31');
        $pending=$this->repository->pendingRequest($id);
        $stored=is_array($pending) ? (string)($pending['auth_code'] ?? '') : '';
        if (self::isToken($stored) && hash_equals($stored,(string)$token)) {
            $issued=(int)($pending['request_date'] ?? 0);
            if ($issued>0 && $issued+$this->lifetime()>=time()) return ['user_id'=>$id,'username'=>$account['username'],'legacy'=>false];
            $this->remove($id,$stored);
        }
        if ($this->legacy!==null && ($this->legacy)($id,$account['username'],$legacyEmail,$token)) {
            return ['user_id'=>$id,'username'=>$account['username'],'legacy'=>true];
        }
        throw new RecoveryException('error_31');
    }
    public function complete($id, $token, $password, $confirmation, $legacyEmail=null): string
    {
        if (!$this->supplied($password) || !$this->supplied($confirmation)) throw new RecoveryException('error_31');
        if (!($this->passwordValid)($password)) throw new RecoveryException('error_7');
        if ($password!=$confirmation) throw new RecoveryException('error_8');
        $account=$this->verify($id,$token,$legacyEmail);
        if (!$account['legacy'] && $this->repository instanceof AtomicRecoveryRepository) {
            if (!$this->repository->completeRecovery($id,$account['username'],(string)$token,$password,time()-$this->lifetime())) throw new RecoveryException('error_31');
        } else {
            // Preserve the existing legacy sequence; it is explicitly not the native atomic contract.
            if (!$this->repository->changePassword($id,$account['username'],$password)) throw new RecoveryException('error_23');
            if (!$account['legacy']) $this->repository->removeRequest($id);
        }
        return 'success_5';
    }
}
