<?php
declare(strict_types=1);
/** Test-only atomic persistence/mail adapters. No production SQL Server compatibility is claimed. */
final class NativeRecoveryFixtureRepository implements WebEngine\Backend\Account\AtomicRecoveryRepository
{
    private PDO $pdo;
    private WebEngine\Backend\Game\PasswordCodec $codec;
    public function __construct(PDO $pdo, WebEngine\Backend\Game\PasswordCodec $codec) { $this->pdo=$pdo; $this->codec=$codec; }
    private function account(string $where,$value): ?array
    {
        $query=$this->pdo->prepare('SELECT Identity,Login,Email FROM Accounts WHERE '.$where.'=? LIMIT 2'); $query->execute([$value]);
        $rows=$query->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) return null;
        return ['id'=>$rows[0]['Identity'],'username'=>$rows[0]['Login'],'email'=>$rows[0]['Email']];
    }
    public function accountByEmail($email): ?array { return $this->account('Email',$email); }
    public function accountById($id): ?array { return $this->account('Identity',$id); }
    public function saveRequest($id,string $token,int $date): bool
    {
        return $this->pdo->prepare('INSERT OR REPLACE INTO Requests (user_id,new_password,auth_code,request_date) VALUES (?,?,?,?)')->execute([$id,'',$token,$date]);
    }
    public function pendingRequest($id): ?array
    {
        $query=$this->pdo->prepare('SELECT * FROM Requests WHERE user_id=?'); $query->execute([$id]); return $query->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public function removeMatchingRequest($id,string $token): bool { return $this->pdo->prepare('DELETE FROM Requests WHERE user_id=? AND auth_code=?')->execute([$id,$token]); }
    public function removeRequest($id): bool { throw new LogicException('Atomic cleanup must match the token.'); }
    public function changePassword($id,string $username,$password): bool { throw new LogicException('Native completion must use its transaction.'); }
    public function completeRecovery($id,string $username,string $token,$password,int $earliest): bool
    {
        $this->pdo->beginTransaction();
        try {
            $take=$this->pdo->prepare("DELETE FROM Requests WHERE user_id=? AND auth_code=? AND request_date>=? AND new_password=''");
            $take->execute([$id,$token,$earliest]);
            if ($take->rowCount()!==1) { $this->pdo->rollBack(); return false; }
            $encoded=$this->codec->sqlValue((string)$password,$username);
            $write=$this->pdo->prepare('UPDATE Accounts SET Password='.$encoded['sql'].' WHERE Identity=? AND Login=?');
            $write->execute(array_merge($encoded['params'],[$id,$username]));
            if ($write->rowCount()!==1) throw new RuntimeException('Owned account changed.');
            $this->pdo->commit(); return true;
        } catch (Throwable $error) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $error; }
    }
}
final class NativeRecoveryFixtureMailer implements WebEngine\Backend\Account\WorkflowMailer
{
    private string $path;
    public function __construct(string $path) { $this->path=$path; }
    public function send($template,array $variables,$address): void
    {
        $values=[]; foreach ($variables as $key=>$value) $values[$key]=$value instanceof Closure ? $value() : $value;
        $outbox=is_file($this->path) ? json_decode(file_get_contents($this->path),true) : [];
        $outbox[]=['template'=>$template,'variables'=>$values,'address'=>$address instanceof Closure ? $address() : $address];
        file_put_contents($this->path,json_encode($outbox,JSON_THROW_ON_ERROR),LOCK_EX);
    }
}
