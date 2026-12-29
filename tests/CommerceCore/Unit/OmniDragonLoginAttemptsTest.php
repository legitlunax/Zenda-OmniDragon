<?php
declare(strict_types=1);
use WebEngine\Backend\Account\SqlLoginAttempts;

return static function (callable $check, callable $throws): void {
    $db=new class {
        public PDO $pdo;
        public int $queries=0;
        public bool $failWrites=false;
        public function __construct() { $this->pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]); }
        public function query_fetch_single($sql,$args=[]) {
            ++$this->queries; $statement=$this->pdo->prepare($sql); $statement->execute($args);
            return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        public function query($sql,$args=[]) {
            ++$this->queries; if ($this->failWrites) return false;
            $statement=$this->pdo->prepare($sql); return $statement->execute($args);
        }
    };
    $db->pdo->exec('CREATE TABLE Attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, ip_address TEXT, unlock_timestamp INT, failed_attempts INT, timestamp INT)');
    $attempts=new SqlLoginAttempts($db,'Attempts',3,15);
    $check($attempts->count('127.0.0.1')===null && $attempts->allowed('127.0.0.1')===true,'Missing lockout state permits the IP.');
    $before=$db->queries;
    $check($attempts->allowed('unknown')===null && $attempts->count('unknown')===null && !$attempts->recordFailure('Player','unknown') && !$attempts->clear('unknown'),'Invalid client addresses cannot access lockout persistence.');
    $check($db->queries===$before,'Invalid IP performs no SQL.');
    for ($i=1;$i<=3;$i++) {
        $check($attempts->recordFailure('Player','127.0.0.1') && $attempts->count('127.0.0.1')===$i,'Failed passwords persist the shared IP counter.');
        $check($attempts->allowed('127.0.0.1')===($i<3?true:null),'Lockout starts at the configured existing threshold.');
    }
    $row=$db->pdo->query('SELECT * FROM Attempts')->fetch(PDO::FETCH_ASSOC);
    $check($row['unlock_timestamp']>=time()+898 && $row['unlock_timestamp']<=time()+901,'The original lockout timeout is measured in minutes.');
    $other=new SqlLoginAttempts($db,'Attempts',3,15);
    $check($other->allowed('127.0.0.1')===null,'A fresh adapter observes persistent lockout state.');
    $check($other->allowed('::1')===true && $other->recordFailure('Other','::1'),'A separate IPv6 client retains its own budget.');
    $check($other->count('::1')===1 && $other->count('127.0.0.1')===3,'IPv4 and IPv6 counters do not overlap.');
    $db->pdo->prepare('UPDATE Attempts SET unlock_timestamp=? WHERE ip_address=?')->execute([time()-1,'127.0.0.1']);
    $db->failWrites=true;
    $throws(static function () use ($other): void { $other->allowed('127.0.0.1'); },'Expired lockout cannot silently pass a failed reset.',RuntimeException::class);
    $check($other->count('127.0.0.1')===3,'A failed reset leaves the persisted counter intact.');
    $db->failWrites=false;
    $check($other->allowed('127.0.0.1')===true && $other->count('127.0.0.1')===null,'Expired lockout clears before permitting another attempt.');
    $check($other->count('::1')===1 && $other->clear('::1') && $other->count('::1')===null,'Success/reset clears only the selected client.');
    // Preserve this historical quirk explicitly; changing threshold-one policy needs its own migration.
    $one=new SqlLoginAttempts($db,'Attempts',1,15);
    $one->recordFailure('Player','127.0.0.1');
    $check($one->allowed('127.0.0.1')===true && $one->count('127.0.0.1')===null,'The old first-insert unlock timestamp is retained when the maximum is one.');
    $before=$db->queries;
    foreach ([['Attempts; DELETE',3,15],['Attempts',0,15],['Attempts',3,0]] as [$table,$max,$minutes]) {
        $throws(static function () use ($db,$table,$max,$minutes): void { new SqlLoginAttempts($db,$table,$max,$minutes); },'Invalid storage identifier or policy rejects construction.',InvalidArgumentException::class);
    }
    $check($db->queries===$before,'Invalid lockout configuration never queries a database.');
};
