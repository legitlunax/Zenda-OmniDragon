<?php
declare(strict_types=1);
namespace WebEngine\Backend\Account;

use WebEngine\Backend\Character\ServiceRepository;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Commerce\VipConfiguration;

/** Atomic codes, reward delivery and one redemption per account on one connection. */
final class GiftCodes
{
    private $db;
    private CreditCurrencies $wallet;
    private ServiceRepository $characters;
    private array $config,$vip;
    private $clock;
    public function __construct($db,CreditCurrencies $wallet,array $config,array $vip=[],?callable $clock=null)
    {
        $this->db=$db;$this->wallet=$wallet;$this->config=$config;$this->vip=$vip;
        $this->clock=$clock??static function():\DateTimeImmutable{return new \DateTimeImmutable('now');};
        $this->characters=new ServiceRepository($db,$wallet);
    }
    public function enabled():bool{return !empty($this->config['active']);}
    public function disableAll():int
    {
        $this->ready();
        return $this->db->executeOrFail('UPDATE '.$this->codes().' SET enabled=0 WHERE enabled=1');
    }
    public function vipRequiresOffline():bool{return (bool)($this->config['vip_require_offline']??true);}
    private function codes():string{return $this->characters->table('ZendaWeb_GIFT_CODES_V2');}
    private function redemptions():string{return $this->characters->table('ZendaWeb_GIFT_REDEMPTIONS_V2');}
    public function installed():bool
    {
        foreach(['ZendaWeb_GIFT_CODES_V2','ZendaWeb_GIFT_REDEMPTIONS_V2'] as $table){$row=$this->db->fetchOneOrFail('SELECT OBJECT_ID(?,?) AS object_id',[$this->characters->table($table),'U']);if(empty($row['object_id']))return false;}
        return true;
    }
    private function ready():void{if(!$this->installed())throw new \DomainException('Gift codes are not installed yet. Contact the administrator.');}
    public function choices():array{return $this->wallet->choices(false);}
    public function characters(string $account):array{return $this->characters->characters($account);}
    public static function normalize($code):string
    {
        if(!is_string($code))throw new \DomainException('Enter a valid gift code.');
        $code=strtoupper(trim($code));
        if(!preg_match('/^[A-Z0-9][A-Z0-9-]{7,63}$/D',$code))throw new \DomainException('Use 8–64 letters, numbers or hyphens for the code.');
        return $code;
    }
    private static function number($value,int $max=2000000000,int $min=1):int
    {
        if(!is_scalar($value)||!preg_match('/^[0-9]+$/D',(string)$value)||(float)$value>$max||(float)$value<$min)throw new \DomainException('Enter a valid reward amount.');
        return (int)$value;
    }
    public function validateRewards(array $rewards):array
    {
        if(!$rewards||count($rewards)>10)throw new \DomainException('Configure between one and ten rewards.');
        $result=[];
        foreach($rewards as $reward){
            if(!is_array($reward))throw new \DomainException('Invalid gift reward.');
            switch($reward['type']??''){
                case 'currency':
                    $reference=$reward['reference']??'';$definition=$this->wallet->inspect($reference);
                    $result[]=['type'=>'currency','reference'=>$definition['reference'],'title'=>$definition['title'],'amount'=>self::number($reward['amount']??null,min(2000000000,$definition['maximum']))];break;
                case 'zen':$result[]=['type'=>'zen','amount'=>self::number($reward['amount']??null)];break;
                case 'vip':
                    VipConfiguration::resolve([],$this->vip);
                    $result[]=['type'=>'vip','level'=>self::number($reward['level']??null,255),'days'=>self::number($reward['days']??null,3650)];break;
                default:throw new \DomainException('Choose a currency, Zen or VIP reward.');
            }
        }
        if(count(array_filter($result,static function($reward){return $reward['type']==='vip';}))>1)throw new \DomainException('Configure one VIP reward per code.');
        return $result;
    }
    private static function date($value):?string
    {
        if($value===null||$value==='')return null;
        if(!is_string($value))throw new \DomainException('Enter a valid UTC date.');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new \DateTimeZone('UTC'));
        if(!$date||$date->format('Y-m-d\TH:i')!==$value)throw new \DomainException('Enter a valid UTC date.');
        return $date->format('Y-m-d H:i:s');
    }
    public function create(string $staff,array $input,array $rewards):string
    {
        $this->ready();
        $raw=$input['code']??'';$code=$raw===''?strtoupper(bin2hex(random_bytes(16))):self::normalize($raw);
        $title=$input['title']??'';
        if(!is_string($title)||trim($title)===''||strlen($title)>240||preg_match('/[\x00-\x1f\x7f]/',$title)||preg_match('//u',$title)!==1||count(preg_split('//u',$title,-1,PREG_SPLIT_NO_EMPTY))>80)throw new \DomainException('Enter a title of up to 80 characters.');
        $limit=self::number($input['max_uses']??null,1000000);$starts=self::date($input['starts_at']??null);$expires=self::date($input['expires_at']??null);
        if($starts!==null&&$expires!==null&&$expires<=$starts)throw new \DomainException('Expiration must follow the start date.');
        $rewards=$this->validateRewards($rewards);$hash=hash('sha256',$code);
        $this->characters->transaction(function()use($staff,$title,$limit,$starts,$expires,$rewards,$hash){
            if($this->db->fetchOneOrFail('SELECT id FROM '.$this->codes().' WITH (UPDLOCK,HOLDLOCK) WHERE code_hash=?',[$hash]))throw new \DomainException('This gift code already exists.');
            $this->db->executeOrFail('INSERT INTO '.$this->codes().' (code_hash,title,rewards,max_uses,starts_at,expires_at,created_by) VALUES (?,?,?,?,?,?,?)',[$hash,trim($title),json_encode($rewards,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$limit,$starts,$expires,$staff]);
            if(!$this->db->fetchOneOrFail('SELECT id FROM '.$this->codes().' WHERE code_hash=?',[$hash]))throw new \RuntimeException('Gift code was not saved.');
        });
        return $code;
    }
    public function setEnabled(int $id,bool $enabled):void
    {
        $this->ready();$this->db->executeOrFail('UPDATE '.$this->codes().' SET enabled=? WHERE id=?',[$enabled?1:0,$id]);
        $row=$this->db->fetchOneOrFail('SELECT enabled FROM '.$this->codes().' WHERE id=?',[$id]);
        if(!$row||(int)$row['enabled']!==($enabled?1:0))throw new \RuntimeException('Gift code status was not saved.');
    }
    public function catalog():array
    {
        $this->ready();return $this->db->fetchAllOrFail('SELECT TOP 100 id,title,rewards,max_uses,used_count,enabled,starts_at,expires_at,created_at FROM '.$this->codes().' ORDER BY id DESC');
    }
    public function delete(int $id):void
    {
        $this->ready();
        if($id<1)throw new \DomainException('Select a valid gift code.');
        $this->characters->transaction(function()use($id){
            $gift=$this->db->fetchOneOrFail('SELECT id FROM '.$this->codes().' WITH (UPDLOCK,HOLDLOCK) WHERE id=?',[$id]);
            if(!$gift)throw new \DomainException('This gift code no longer exists.');
            $this->db->executeOrFail('DELETE FROM '.$this->redemptions().' WHERE code_id=?',[$id]);
            $this->db->executeOrFail('DELETE FROM '.$this->codes().' WHERE id=?',[$id]);
            if($this->db->fetchOneOrFail('SELECT id FROM '.$this->codes().' WHERE id=?',[$id])||$this->db->fetchOneOrFail('SELECT code_id FROM '.$this->redemptions().' WHERE code_id=?',[$id]))throw new \RuntimeException('Gift code deletion was not saved.');
        });
    }
    public function history(string $account):array
    {
        $this->ready();return $this->db->fetchAllOrFail('SELECT TOP 10 c.title,r.character_name,r.rewards,r.redeemed_at FROM '.$this->redemptions().' r JOIN '.$this->codes().' c ON c.id=r.code_id WHERE r.account_id=? ORDER BY r.redeemed_at DESC',[$account]);
    }
    public function codeHistory(int $id):array
    {
        $this->ready();return $this->db->fetchAllOrFail('SELECT TOP 100 account_id,character_name,rewards,redeemed_at FROM '.$this->redemptions().' WHERE code_id=? ORDER BY redeemed_at DESC',[$id]);
    }
    public function redeem(string $account,$rawCode,?string $character,string $request):string
    {
        if(!$this->enabled())throw new \DomainException('Gift code redemption is disabled.');
        $this->ready();$code=self::normalize($rawCode);
        if(!preg_match('/^[a-f0-9]{48}$/D',$request))throw new \DomainException('Invalid request. Reload the page.');
        return $this->characters->transaction(function()use($account,$code,$character,$request):string{
            $this->characters->availableAccount($account);
            $gift=$this->db->fetchOneOrFail('SELECT *,CASE WHEN (starts_at IS NULL OR starts_at<=SYSUTCDATETIME()) AND (expires_at IS NULL OR expires_at>SYSUTCDATETIME()) THEN 1 ELSE 0 END AS available FROM '.$this->codes().' WITH (UPDLOCK,HOLDLOCK) WHERE code_hash=?',[hash('sha256',$code)]);
            if(!$gift||!(int)$gift['enabled']||!(int)$gift['available']||(int)$gift['used_count']>=(int)$gift['max_uses'])throw new \DomainException('This gift code is invalid, expired or fully redeemed.');
            if($this->db->fetchOneOrFail('SELECT request_id FROM '.$this->redemptions().' WITH (UPDLOCK,HOLDLOCK) WHERE (code_id=? AND account_id=?) OR request_id=?',[$gift['id'],$account,$request]))throw new \DomainException('You have already redeemed this code.');
            $rewards=json_decode($gift['rewards'],true,64,JSON_THROW_ON_ERROR);
            if(!is_array($rewards)||!$rewards)throw new \RuntimeException('Gift reward configuration is unavailable.');
            $needsCharacter=false;$needsOffline=false;
            foreach($rewards as $reward){
                if($reward['type']==='zen'){$needsCharacter=true;$needsOffline=true;}
                elseif($reward['type']==='vip')$needsOffline=$needsOffline||$this->vipRequiresOffline();
                elseif($reward['type']==='currency'){
                    $currency=$this->wallet->resolve($reward['reference']);
                    $characterCurrency=$currency['config_user_col_id']==='character';
                    $needsCharacter=$needsCharacter||$characterCurrency;
                    $needsOffline=$needsOffline||$characterCurrency||!empty($currency['config_checkonline']);
                }
            }
            if($needsCharacter&&($character===null||$character===''))throw new GiftCharacterRequiredException();
            // Game-owned character balances can be overwritten by a later game save.
            // Account currencies and VIP honor their individual online policies.
            if($needsOffline)$this->characters->offline($account);
            $selected=null;
            if($character!==null&&$character!==''){
                $selected=$this->characters->character($character,$account);
                $control=ServiceRepository::mapping('_CLMN_CHR_BLOCK_','CtlCode');
                if(isset($selected[$control])&&(int)$selected[$control]!==0)throw new \DomainException('Select an available character that is not blocked or listed for sale.');
            }
            foreach($rewards as $reward){
                switch($reward['type']){
                    case 'currency':$this->wallet->adjust($reward['reference'],$account,self::number($reward['amount']),'gift-code',$character);break;
                    case 'zen':
                        if(!$selected)throw new \DomainException('Select a character to receive this reward.');
                        $column=ServiceRepository::mapping('_CLMN_CHR_ZEN_','Money');$amount=self::number($reward['amount']);
                        $money=(int)$selected[$column];if($money<0||$money>2000000000-$amount)throw new \DomainException('The Zen balance limit would be exceeded.');
                        $money+=$amount;$this->characters->updateCharacter($character,$account,[$column=>$money]);
                        $check=$this->characters->character($character,$account);
                        if((int)$check[$column]!==$money)throw new \RuntimeException('Zen reward was not saved.');$selected=$check;break;
                    case 'vip':$this->deliverVip($account,self::number($reward['level'],255),self::number($reward['days'],3650));break;
                    default:throw new \RuntimeException('Gift reward type is unavailable.');
                }
            }
            $this->db->executeOrFail('INSERT INTO '.$this->redemptions().' (request_id,code_id,account_id,character_name,rewards) VALUES (?,?,?,?,?)',[$request,$gift['id'],$account,$character?:null,$gift['rewards']]);
            $this->db->executeOrFail('UPDATE '.$this->codes().' SET used_count=used_count+1 WHERE id=?',[$gift['id']]);
            $saved=$this->db->fetchOneOrFail('SELECT request_id FROM '.$this->redemptions().' WHERE request_id=?',[$request]);
            $count=$this->db->fetchOneOrFail('SELECT used_count FROM '.$this->codes().' WHERE id=?',[$gift['id']]);
            if(!$saved||!$count||(int)$count['used_count']!==(int)$gift['used_count']+1)throw new \RuntimeException('Gift redemption was not saved.');
            return (string)$gift['title'];
        });
    }
    private function deliverVip(string $account,int $level,int $days):void
    {
        $mapping=VipConfiguration::resolve([],$this->vip);$identity=$this->wallet->lockAccount($account);
        $owner=$mapping['vip_user_id']==='userid'?(empty($identity['user_id'])?$identity['username']:$identity['user_id']):$identity['username'];
        $table=$this->wallet->qualifiedTable($mapping['vip_database'],$mapping['vip_table']);$id=VipConfiguration::identifier($mapping['vip_id_col']);$type=VipConfiguration::identifier($mapping['vip_level_col']);$expires=VipConfiguration::identifier($mapping['vip_expire_col']);
        try {
            $rows=$this->db->fetchAllOrFail('SELECT TOP 2 '.$type.' AS level,'.$expires.' AS expires FROM '.$table.' WITH (UPDLOCK,HOLDLOCK) WHERE '.$id.'=?',[$owner]);
        } catch (\Throwable $e) {
            throw new \DomainException('VIP rewards are not supported on this server.');
        }
        if(count($rows)>1)throw new \DomainException('VIP account data is ambiguous.');
        $row=$rows[0]??null;$now=($this->clock)();
        $end=$row&&!empty($row['expires'])?new \DateTimeImmutable((string)$row['expires']):$now;
        if($end>$now&&(int)$row['level']!==$level)throw new \DomainException('Your active VIP tier differs from this gift. Redeem it after your current membership expires.');
        $end=($end>$now?$end:$now)->modify('+'.$days.' days')->format('Y-m-d H:i:s');
        if($row)$this->db->executeOrFail('UPDATE '.$table.' SET '.$type.'=?,'.$expires.'=? WHERE '.$id.'=?',[$level,$end,$owner]);
        else $this->db->executeOrFail('INSERT INTO '.$table.' ('.$id.','.$type.','.$expires.') VALUES (?,?,?)',[$owner,$level,$end]);
        // Compare using the destination's SQL type: smalldatetime rounds to minutes.
        // A varchar cast also keeps legacy ODBC text parameters comparable.
        $check=$this->db->fetchOneOrFail('SELECT '.$type.' AS level,'.$expires.' AS expires FROM '.$table.' WHERE '.$id.'=? AND '.$expires.'=CAST(? AS varchar(19))',[$owner,$end]);
        if(!$check||(int)$check['level']!==$level)throw new \RuntimeException('VIP reward was not saved.');
    }
}
