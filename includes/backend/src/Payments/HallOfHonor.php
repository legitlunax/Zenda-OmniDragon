<?php
declare(strict_types=1);
namespace WebEngine\Backend\Payments;

/** Read-only, public character projection of confirmed real-money purchases. */
final class HallOfHonor
{
    /** A handle or a factory; the connection is opened only when a read needs it. */
    private $orders;
    private $accounts;
    private array $config;
    private ?string $cache;
    public function __construct($orders, $accounts, array $config, ?string $cache = null)
    {
        $this->orders=$orders;$this->accounts=$accounts;$this->config=$config;$this->cache=$cache;
    }
    private function orders(): \dB
    {
        if(is_callable($this->orders))$this->orders=($this->orders)();
        if(!$this->orders instanceof \dB)throw new \RuntimeException('Hall of Honor orders connection is unavailable.');
        return $this->orders;
    }
    private function accounts(): \dB
    {
        if(is_callable($this->accounts))$this->accounts=($this->accounts)();
        if(!$this->accounts instanceof \dB)throw new \RuntimeException('Hall of Honor accounts connection is unavailable.');
        return $this->accounts;
    }
    public function enabled(): bool {return !empty($this->config['active']);}
    public function pageSize(): int {return max(1,min(100,(int)($this->config['page_size']??24)));}
    private function identifier(string $name): string
    {
        if(!defined($name)||!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',(string)constant($name)))throw new \RuntimeException('Invalid Hall of Honor schema mapping.');
        $value = (string)constant($name);
        $driver = $this->orders()->db instanceof \PDO ? $this->orders()->db->getAttribute(\PDO::ATTR_DRIVER_NAME) : '';
        if($driver !== 'sqlite' && preg_match('/(?:ZendaWeb|WEBENGINE)_/i', $value) && function_exists('webengineConfigs')) {
            $config = webengineConfigs();
            $use3 = !empty($config['SQL_USE_3_DB']) || !empty($config['SQL_USE_WEB_DB']);
            $db3 = (string)($config['SQL_DB_3_NAME'] ?? $config['SQL_DB_WEB_NAME'] ?? '');
            $database = $use3 && $db3 !== '' ? $db3 : (!empty($config['SQL_USE_2_DB']) ? (string)($config['SQL_DB_2_NAME'] ?? '') : (string)($config['SQL_DB_NAME'] ?? ''));
            if($database !== '') {
                return '['.str_replace(']', ']]', $database).'].dbo.['.$value.']';
            }
        }
        return '['.$value.']';
    }
    /** This method returns no account names, identifiers, totals or payment details. */
    public function entries(): array
    {
        if(!$this->enabled())return [];
        $fingerprint=hash('sha256',json_encode($this->config,JSON_THROW_ON_ERROR));
        $ttl=max(0,min(3600,(int)($this->config['cache_seconds']??60)));
        if($ttl>0&&$this->cache&&is_file($this->cache)){
            $cached=json_decode(file_get_contents($this->cache),true);
            if(is_array($cached)&&($cached['version']??null)===1&&($cached['fingerprint']??null)===$fingerprint&&is_int($cached['generated_at']??null)&&$cached['generated_at']<=time()&&time()-$cached['generated_at']<$ttl&&is_array($cached['entries']??null))return $this->publicProjection($cached['entries']);
        }
        $result=$this->buildEntries();
        if($ttl>0&&$this->cache){
            $temporary=tempnam(dirname($this->cache),'.honor-');
            if($temporary===false)throw new \RuntimeException('Cannot create Hall of Honor cache.');
            try {
                $json=json_encode(['version'=>1,'generated_at'=>time(),'fingerprint'=>$fingerprint,'entries'=>$result],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
                if(file_put_contents($temporary,$json,LOCK_EX)!==strlen($json)||!rename($temporary,$this->cache))throw new \RuntimeException('Cannot update Hall of Honor cache.');
            }finally{if(is_file($temporary))unlink($temporary);}
        }
        return $result;
    }
    private function buildEntries(): array
    {
        // Transaction IDs are set by completeVerifiedOrder after provider verification.
        // Partitioning also prevents old duplicate transaction records inflating totals.
        $sql='WITH verified AS (SELECT user_id,price,currency,paid_at,ROW_NUMBER() OVER (PARTITION BY gateway,gateway_txn_id ORDER BY order_id) AS payment_row FROM '.$this->identifier('ZendaWeb_VIPSHOP_ORDERS')." WHERE status='paid' AND delivered=1 AND paid_at IS NOT NULL AND gateway IN ('paypal','mercadopago','tebex','paymentwall','xsolla','stripe') AND (gateway<>'paymentwall' OR gateway_txn_id NOT LIKE 't%') AND (gateway<>'xsolla' OR gateway_txn_id LIKE 'live:%') AND (gateway<>'stripe' OR gateway_txn_id LIKE 'live:cs_live_%') AND NULLIF(LTRIM(RTRIM(gateway_txn_id)),'') IS NOT NULL AND price>0) SELECT user_id,currency,SUM(price) AS total,MIN(paid_at) AS first_paid FROM verified WHERE payment_row=1 GROUP BY user_id,currency";
        $totals=$this->orders()->fetchAllOrFail($sql);
        $rates=$this->config['currency_rates']??[];
        $base=strtoupper((string)($this->config['base_currency']??'USD'));
        if(!is_array($rates)||!isset($rates[$base])||(float)$rates[$base]!==1.0)throw new \RuntimeException('Hall of Honor base currency must have rate 1.');
        $buyers=[];
        foreach($totals as $row){
            $currency=strtoupper(trim((string)$row['currency']));$rate=$rates[$currency]??null;
            if(!is_numeric($rate)||!is_finite((float)$rate)||(float)$rate<=0)throw new \RuntimeException('Hall of Honor currency conversion is not configured.');
            $id=(int)$row['user_id'];if($id<1)continue;
            $minor=(int)round((float)$row['total']*(float)$rate*100);
            if(!isset($buyers[$id]))$buyers[$id]=['id'=>$id,'total'=>0,'first_paid'=>(string)$row['first_paid'],'characters'=>[]];
            $buyers[$id]['total']+=$minor;
            $buyers[$id]['first_paid']=min($buyers[$id]['first_paid'],(string)$row['first_paid']);
        }
        $accountNames=[];$characterAccounts=[];
        foreach(array_chunk(array_keys($buyers),500) as $ids){
            $rows=$this->accounts()->fetchAllOrFail('SELECT '.$this->identifier('_CLMN_MEMBID_').' AS buyer_id,'.$this->identifier('_CLMN_USERNM_').' AS account_name FROM '.$this->identifier('_TBL_MI_').' WHERE '.$this->identifier('_CLMN_MEMBID_').' IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids);
            foreach($rows as $row){$name=(string)$row['account_name'];$accountNames[strtolower($name)]=(int)$row['buyer_id'];$characterAccounts[]=$name;}
        }
        foreach(array_chunk($characterAccounts,500) as $names){
            $rows=$this->orders()->fetchAllOrFail('SELECT '.$this->identifier('_CLMN_CHR_ACCID_').' AS account_name,'.$this->identifier('_CLMN_CHR_NAME_').' AS name,'.$this->identifier('_CLMN_CHR_CLASS_').' AS class FROM '.$this->identifier('_TBL_CHR_').' WHERE '.$this->identifier('_CLMN_CHR_ACCID_').' IN ('.implode(',',array_fill(0,count($names),'?')).') ORDER BY '.$this->identifier('_CLMN_CHR_NAME_').' ASC',$names);
            foreach($rows as $row){
                $id=$accountNames[strtolower((string)$row['account_name'])]??null;
                if($id!==null&&isset($buyers[$id]))$buyers[$id]['characters'][]=['name'=>(string)$row['name'],'class'=>(int)$row['class']];
            }
        }
        $buyers=array_values($buyers);
        usort($buyers,static function(array $a,array $b):int{return ($b['total']<=>$a['total'])?:strcmp($a['first_paid'],$b['first_paid'])?:($a['id']<=>$b['id']);});
        $public=[];
        foreach($buyers as $index=>$buyer)$public[]=['position'=>$index+1,'characters'=>$buyer['characters']];
        return $this->publicProjection($public);
    }
    private function publicProjection(array $entries): array
    {
        $result=[];
        foreach($entries as $entry){
            if(!is_array($entry)||!is_array($entry['characters']??null))throw new \RuntimeException('Invalid Hall of Honor snapshot.');
            $characters=[];
            foreach($entry['characters'] as $character){
                if(!is_array($character)||!is_string($character['name']??null))throw new \RuntimeException('Invalid Hall of Honor character.');
                $characters[]=['name'=>$character['name'],'class'=>(int)($character['class']??0)];
            }
            $result[]=['position'=>count($result)+1,'characters'=>$characters];
        }
        return $result;
    }
}
