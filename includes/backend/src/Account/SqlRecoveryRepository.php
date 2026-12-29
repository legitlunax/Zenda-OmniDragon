<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Game\PasswordCodec;

/** Explicit SQL Server adapter. One physical session must own both qualified tables. */
final class SqlRecoveryRepository implements AtomicRecoveryRepository
{
    private SqlConnectionInterface $database;
    private PasswordCodec $codec;
    private array $mapping;
    private $guard;

    public function __construct(SqlConnectionInterface $database, PasswordCodec $codec, array $mapping, ?callable $guard=null)
    {
        $required=['account_table','account_id','username','password','email','request_table'];
        if (array_diff($required,array_keys($mapping)) || array_diff(array_keys($mapping),$required)) {
            throw new \InvalidArgumentException('Explicit recovery account and request mappings are required.');
        }
        $this->mapping=[];
        foreach ($mapping as $key=>$value) {
            if (!is_string($value)) throw new \InvalidArgumentException('Invalid recovery identifier.');
            $parts=explode('.',$value);
            $table=substr($key,-6)==='_table';
            if (($table && (count($parts)<2 || count($parts)>3)) || (!$table && count($parts)!==1)) {
                throw new \InvalidArgumentException('Recovery tables require explicit schema qualification.');
            }
            foreach ($parts as $part) if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$part)) {
                throw new \InvalidArgumentException('Invalid recovery identifier.');
            }
            $this->mapping[$key]='['.implode('].[',$parts).']';
        }
        if (count(array_unique(array_intersect_key($mapping,array_flip(['account_id','username','password','email']))))!==4) {
            throw new \InvalidArgumentException('Recovery account columns must have distinct responsibilities.');
        }
        $this->database=$database; $this->codec=$codec;
        $this->guard=$guard;
    }

    private function assertCurrent(): void { if ($this->guard!==null) ($this->guard)(); }

    private function id($id): void
    {
        if ((!is_int($id) && !is_string($id)) || !preg_match('/^[0-9]{1,20}$/D',(string)$id)) {
            throw new \InvalidArgumentException('Invalid recovery identity.');
        }
    }
    private function token(string $token): void
    {
        if (!preg_match('/^R[a-f0-9]{32}$/D',$token)) throw new \InvalidArgumentException('Invalid recovery token.');
    }
    private function account(string $column,$value,bool $lock=false): ?array
    {
        $this->assertCurrent();
        $m=$this->mapping;
        $rows=$this->database->fetchAll('SELECT TOP 2 '.$m['account_id'].' AS [id], '.$m['username'].' AS [username], '.$m['email'].' AS [email] FROM '.$m['account_table']
            .($lock?' WITH (UPDLOCK, HOLDLOCK)':'').' WHERE '.$m[$column].' = ?',[$value]);
        if (count($rows)!==1) return null;
        $row=$rows[0];
        if (!isset($row['id'],$row['username'],$row['email']) || !is_string($row['username']) || !is_string($row['email'])) {
            throw new \DomainException('Recovery identity projection is incomplete.');
        }
        $this->id($row['id']);
        return $row;
    }
    private function pending($id,bool $lock=false): ?array
    {
        $this->assertCurrent();
        $rows=$this->database->fetchAll('SELECT TOP 2 [auth_code], [request_date], [new_password] FROM '.$this->mapping['request_table']
            .($lock?' WITH (UPDLOCK, HOLDLOCK)':'').' WHERE [user_id] = ?',[$id]);
        if (count($rows)>1) throw new \DomainException('Recovery requires one pending credential request per account.');
        return $rows[0] ?? null;
    }
    private function own(callable $operation)
    {
        $this->assertCurrent();
        if ($this->database->inTransaction()) throw new \LogicException('Recovery requires an unowned database session.');
        return $this->database->transaction(function () use ($operation) {
            if (!$this->database->inTransaction()) throw new \LogicException('Recovery transaction is not active.');
            $result=$operation();
            $this->assertCurrent();
            return $result;
        });
    }
    private function delete($id): void
    {
        if ($this->database->execute('DELETE FROM '.$this->mapping['request_table'].' WHERE [user_id] = ?',[$id])!==1) {
            throw new \RuntimeException('Recovery token consumption failed.');
        }
    }
    public function accountByEmail($email): ?array
    {
        if (!is_string($email) || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL)) return null;
        return $this->account('email',$email);
    }
    public function accountById($id): ?array { $this->id($id); return $this->account('account_id',$id); }
    public function pendingRequest($id): ?array { $this->id($id); return $this->pending($id); }
    public function saveRequest($id,string $token,int $date): bool
    {
        $this->id($id); $this->token($token);
        if ($date<1) throw new \InvalidArgumentException('Invalid recovery issue time.');
        return $this->own(function () use ($id,$token,$date): bool {
            if ($this->account('account_id',$id,true)===null) return false;
            if ($this->pending($id,true)!==null) $this->delete($id);
            if ($this->database->execute('INSERT INTO '.$this->mapping['request_table'].' ([user_id], [new_password], [auth_code], [request_date]) VALUES (?, ?, ?, ?)',[$id,'',$token,$date])!==1) {
                throw new \RuntimeException('Recovery request persistence failed.');
            }
            return true;
        });
    }
    public function removeMatchingRequest($id,string $token): bool
    {
        $this->id($id); $this->token($token);
        return $this->own(function () use ($id,$token): bool {
            if ($this->account('account_id',$id,true)===null) return false;
            $row=$this->pending($id,true);
            if (!is_array($row) || ($row['new_password'] ?? null)!=='' || !is_string($row['auth_code'] ?? null) || !hash_equals($row['auth_code'],$token)) return false;
            $this->delete($id);
            return true;
        });
    }
    public function completeRecovery($id,string $username,string $token,$password,int $earliest): bool
    {
        $this->id($id); $this->token($token);
        if (!is_string($password) || $password==='' || $username==='' || $earliest<1) throw new \InvalidArgumentException('Invalid recovery completion.');
        return $this->own(function () use ($id,$username,$token,$password,$earliest): bool {
            $account=$this->account('account_id',$id,true);
            if ($account===null || !hash_equals($account['username'],$username)) return false;
            $row=$this->pending($id,true);
            if (!is_array($row) || ($row['new_password'] ?? null)!=='' || !is_string($row['auth_code'] ?? null)
                || !hash_equals($row['auth_code'],$token) || !isset($row['request_date'])
                || !preg_match('/^[0-9]+$/D',(string)$row['request_date']) || (float)$row['request_date']<$earliest
                || (float)$row['request_date']>time()) return false;
            $value=$this->codec->sqlValue($password,$account['username']);
            $this->delete($id);
            $m=$this->mapping;
            if ($this->database->execute('UPDATE '.$m['account_table'].' SET '.$m['password'].' = '.$value['sql'].' WHERE '.$m['account_id'].' = ? AND '.$m['username'].' = ?',array_merge($value['params'],[$id,$account['username']]))!==1) {
                throw new \RuntimeException('Recovery password update failed.');
            }
            return true;
        });
    }
    public function removeRequest($id): bool { throw new \LogicException('Native recovery cleanup requires the exact token.'); }
    public function changePassword($id,string $username,$password): bool { throw new \LogicException('Native recovery requires atomic completion.'); }
}