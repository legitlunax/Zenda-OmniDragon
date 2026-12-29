<?php
declare(strict_types=1);
namespace WebEngine\Backend\Lottery;

use WebEngine\Backend\Commerce\CreditCurrencies;

final class SqlRepository implements Repository
{
    private $db;
    private CreditCurrencies $wallet;
    private array $tables=[];
    private ?bool $ready=null;
    public function __construct($db,CreditCurrencies $wallet,array $tables=[])
    {
        $this->db=$db;$this->wallet=$wallet;
        foreach(['lotteries'=>'ZendaWeb_LOTTERIES','entries'=>'ZendaWeb_LOTTERY_ENTRIES','awards'=>'ZendaWeb_LOTTERY_AWARDS','audit'=>'ZendaWeb_LOTTERY_AUDIT'] as $key=>$name){
            // Explicit connection-local table overrides are a test seam, never request input.
            if(isset($tables[$key])){
                if(!is_string($tables[$key])||!preg_match('/^#[A-Za-z][A-Za-z0-9_]{0,100}$/D',$tables[$key]))throw new \InvalidArgumentException('Invalid temporary lottery table.');
                $this->tables[$key]=$tables[$key];
            }else $this->tables[$key]=$wallet->qualifiedTable('ZendaWeb',$name);
        }
    }
    public function installed():bool
    {
        if($this->ready!==null)return $this->ready;
        foreach($this->tables as $table){$name=$table[0]==='#'?'tempdb..'.$table:$table;
            $row=$this->db->fetchOneOrFail('SELECT OBJECT_ID(?,?) AS object_id',[$name,'U']);if(empty($row['object_id']))return $this->ready=false;}
        return $this->ready=true;
    }
    public function transaction(callable $operation)
    {
        return $this->db->transaction(function()use($operation){$result=$operation();$this->wallet->assertTransactionActive();return $result;});
    }
    public function now():int
    {
        $row=$this->db->fetchOneOrFail("SELECT DATEDIFF(second,'19700101',SYSUTCDATETIME()) AS lottery_now");
        if(!$row||!is_numeric($row['lottery_now']??null))throw new \RuntimeException('Database time is unavailable.');return (int)$row['lottery_now'];
    }
    private static function hydrate(array $row,bool $award=false):array
    {
        foreach($award?['rewards']:['vip_levels','prizes'] as $column){$row[$column]=json_decode((string)$row[$column],true,64,JSON_THROW_ON_ERROR);if(!is_array($row[$column]))throw new \RuntimeException('Lottery data is invalid.');}
        foreach(['title','description','admin_message','prize_label','lottery_title'] as $column)if(isset($row[$column])){
            $row[$column]=json_decode((string)$row[$column],true,64,JSON_THROW_ON_ERROR);if(!is_string($row[$column]))throw new \RuntimeException('Lottery text is invalid.');
        }
        foreach(['id','lottery_id','place','enabled','min_level','min_resets','min_grand_resets','max_participants','duration_seconds','claim_seconds','created_at','ends_at','ended_at','deleted_at','expires_at','claimed_at','participant_count'] as $key)
            if(array_key_exists($key,$row)&&$row[$key]!==null)$row[$key]=(int)$row[$key];
        return $row;
    }
    // ASCII JSON preserves Unicode through escapes and avoids legacy ODBC wide long-data corruption.
    private static function json(array $value):string{return json_encode($value,JSON_THROW_ON_ERROR);}
    private static function text(string $value):string{return json_encode($value,JSON_THROW_ON_ERROR);}
    public function find(int $id,bool $lock=false):?array
    {
        $row=$this->db->fetchOneOrFail('SELECT * FROM '.$this->tables['lotteries'].($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE id=?',[$id]);return $row?self::hydrate($row):null;
    }
    public function save(?int $id,array $data):int
    {
        $columns=['title','description','admin_message','vip_levels','min_level','min_resets','min_grand_resets','max_participants','end_mode','duration_seconds','ends_at','claim_seconds','prizes','state','enabled','created_at','created_by','deleted_at','ended_at'];$values=[];
        foreach($columns as $column)$values[]=in_array($column,['vip_levels','prizes'],true)?self::json($data[$column]):(in_array($column,['title','description','admin_message'],true)?self::text($data[$column]):$data[$column]);
        if($id===null){
            // A unique correlation key avoids driver-dependent multiple result sets / identity scopes.
            $key=bin2hex(random_bytes(24));$values[]=$key;
            $this->db->executeOrFail('INSERT INTO '.$this->tables['lotteries'].' ('.implode(',',$columns).',creation_key) VALUES ('.implode(',',array_fill(0,count($values),'?')).')',$values);
            $row=$this->db->fetchOneOrFail('SELECT id FROM '.$this->tables['lotteries'].' WHERE creation_key=?',[$key]);
            if(!$row)throw new \RuntimeException('Lottery creation was not saved.');$id=(int)$row['id'];
        }else{
            $values[]=$id;$this->db->executeOrFail('UPDATE '.$this->tables['lotteries'].' SET '.implode(',',array_map(static function($column){return $column.'=?';},$columns)).' WHERE id=?',$values);
        }
        $saved=$this->find($id);if(!$saved)throw new \RuntimeException('Lottery update was not saved.');
        foreach($columns as $column)if($saved[$column]!==$data[$column])throw new \RuntimeException('Lottery data did not persist.');return $id;
    }
    public function available():array
    {return array_map([self::class,'hydrate'],$this->db->fetchAllOrFail("SELECT * FROM ".$this->tables['lotteries']." WHERE state='open' AND enabled=1 AND deleted_at IS NULL ORDER BY id DESC"));}
    public function due(int $limit):array
    {
        return array_column($this->db->fetchAllOrFail('SELECT TOP '.max(1,min(100,$limit)).' id FROM '.$this->tables['lotteries']." WHERE state='open' AND deleted_at IS NULL AND end_mode='automatic' AND ends_at<=? ORDER BY ends_at,id",[$this->now()]),'id');
    }
    public function entries(int $id):array
    {return $this->db->fetchAllOrFail('SELECT account_id,character_name,joined_at FROM '.$this->tables['entries'].' WHERE lottery_id=? ORDER BY account_id',[$id]);}
    public function participation(int $id,string $account):array
    {
        $row=$this->db->fetchOneOrFail('SELECT COUNT(*) AS total FROM '.$this->tables['entries'].' WHERE lottery_id=?',[$id]);
        $joined=$this->db->fetchOneOrFail('SELECT account_id FROM '.$this->tables['entries'].' WHERE lottery_id=? AND account_id=?',[$id,$account]);
        if(!$row)throw new \RuntimeException('Participation data is unavailable.');return ['total'=>(int)$row['total'],'joined'=>$joined!==null];
    }
    public function enter(int $id,string $account,?string $character):void
    {
        $this->db->executeOrFail('INSERT INTO '.$this->tables['entries'].' (lottery_id,account_id,character_name,joined_at) VALUES (?,?,?,?)',[$id,$account,$character,$this->now()]);
        if(!$this->participation($id,$account)['joined'])throw new \RuntimeException('Participation was not saved.');
    }
    public function awards(string $account):array
    {
        // All pending awards remain visible even when the latest history page is large.
        return array_map(static function($row){return self::hydrate($row,true);},$this->db->fetchAllOrFail('SELECT a.*,l.title AS lottery_title FROM '.$this->tables['awards'].' a JOIN '.$this->tables['lotteries'].' l ON l.id=a.lottery_id WHERE a.account_id=? ORDER BY a.id DESC',[$account]));
    }
    public function award(int $id,string $account,bool $lock=false):?array
    {
        $row=$this->db->fetchOneOrFail('SELECT * FROM '.$this->tables['awards'].($lock?' WITH (UPDLOCK,HOLDLOCK)':'').' WHERE id=? AND account_id=?',[$id,$account]);return $row?self::hydrate($row,true):null;
    }
    public function addAward(array $data):void
    {
        $this->db->executeOrFail('INSERT INTO '.$this->tables['awards'].' (lottery_id,account_id,place,prize_label,rewards,admin_message,created_at,expires_at) VALUES (?,?,?,?,?,?,?,?)',[$data['lottery_id'],$data['account_id'],$data['place'],self::text($data['prize_label']),self::json($data['rewards']),self::text($data['admin_message']),$data['created_at'],$data['expires_at']]);
        if(!$this->db->fetchOneOrFail('SELECT id FROM '.$this->tables['awards'].' WHERE lottery_id=? AND account_id=?',[$data['lottery_id'],$data['account_id']]))throw new \RuntimeException('Winner was not saved.');
    }
    public function claim(int $id,?string $character,int $now):void
    {
        $this->db->executeOrFail('UPDATE '.$this->tables['awards'].' SET claimed_at=?,character_name=? WHERE id=? AND claimed_at IS NULL',[$now,$character,$id]);
        $row=$this->db->fetchOneOrFail('SELECT claimed_at,character_name FROM '.$this->tables['awards'].' WHERE id=?',[$id]);
        if(!$row||(int)$row['claimed_at']!==$now||$row['character_name']!==$character)throw new \RuntimeException('Reward claim was not saved.');
    }
    public function audit(int $id,string $actor,string $event,array $details=[]):void
    {$this->db->executeOrFail('INSERT INTO '.$this->tables['audit'].' (lottery_id,actor,event,details,created_at) VALUES (?,?,?,?,?)',[$id,$actor,$event,self::json($details),$this->now()]);}
    public function catalog(int $page):array
    {
        $offset=(min(100000,max(1,$page))-1)*25;
        $rows=$this->db->fetchAllOrFail('SELECT l.*,(SELECT COUNT(*) FROM '.$this->tables['entries'].' e WHERE e.lottery_id=l.id) AS participant_count FROM '.$this->tables['lotteries'].' l ORDER BY l.id DESC OFFSET '.$offset.' ROWS FETCH NEXT 25 ROWS ONLY');
        $count=$this->db->fetchOneOrFail('SELECT COUNT(*) AS total FROM '.$this->tables['lotteries']);return ['rows'=>array_map([self::class,'hydrate'],$rows),'total'=>(int)$count['total']];
    }
    public function history(int $id,int $page):array
    {
        $offset=(min(100000,max(1,$page))-1)*100;$tail=' ORDER BY created_at DESC,id DESC OFFSET '.$offset.' ROWS FETCH NEXT 100 ROWS ONLY';
        $entries=$this->db->fetchAllOrFail('SELECT account_id,character_name,joined_at FROM '.$this->tables['entries'].' WHERE lottery_id=? ORDER BY joined_at DESC,account_id OFFSET '.$offset.' ROWS FETCH NEXT 100 ROWS ONLY',[$id]);
        $awards=$this->db->fetchAllOrFail('SELECT * FROM '.$this->tables['awards'].' WHERE lottery_id=?'.$tail,[$id]);
        $audit=$this->db->fetchAllOrFail('SELECT * FROM '.$this->tables['audit'].' WHERE lottery_id=?'.$tail,[$id]);
        return ['entries'=>$entries,'awards'=>array_map(static function($row){return self::hydrate($row,true);},$awards),'audit'=>$audit];
    }
    public function message(int $id,string $message):void
    {
        $this->db->executeOrFail('UPDATE '.$this->tables['awards'].' SET admin_message=? WHERE id=?',[self::text($message),$id]);
        $check=$this->db->fetchOneOrFail('SELECT admin_message FROM '.$this->tables['awards'].' WHERE id=?',[$id]);
        if(!$check||json_decode($check['admin_message'],true,64,JSON_THROW_ON_ERROR)!==$message)throw new \RuntimeException('Winner message was not saved.');
    }
}
