<?php
declare(strict_types=1);
namespace WebEngine\Backend\Localization;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Security\RateLimiter;

/** Small country-only cache. Lookups are optional, bounded HTTPS requests, never page prerequisites. */
final class CountryLookup
{
    private string $directory;private $transport;private $clock;
    public function __construct(string $directory,?callable $transport=null,?callable $clock=null)
    {$this->directory=$directory;$this->transport=$transport??[self::class,'fetch'];$this->clock=$clock??static function():int{return time();};}
    public function lookup(string $ip):?string
    {
        if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))return null;
        $key=hash('sha256',(string)inet_pton($ip));$now=(int)($this->clock)();
        try{
            if(!is_dir($this->directory)&&!@mkdir($this->directory,0700,true)&&!is_dir($this->directory))return null;
            $store=new Repository($this->directory);$cache=$store->json('visitor-language',[]);$entry=$cache[$key]??null;
            if(is_array($entry)&&is_int($entry['expires']??null)&&$entry['expires']>$now)return self::country($entry['country']??null);
            (new RateLimiter($this->directory.'/language-rate'))->consume('country-lookups',900,86400);
            $data=($this->transport)($ip);$country=is_array($data)&&($data['success']??false)===true?self::country($data['country_code']??null):null;
            $store->update('visitor-language',static function(array $rows)use($now,$key,$country):array{
                foreach($rows as $id=>$row)if(!is_array($row)||!is_int($row['expires']??null)||$row['expires']<=$now)unset($rows[$id]);
                while(count($rows)>=2000)array_shift($rows);
                $rows[$key]=['country'=>$country,'expires'=>$now+($country===null?3600:604800)];return $rows;
            },[]);
            return $country;
        }catch(\Throwable $error){return null;}
    }
    public static function country($value):?string{return is_string($value)&&preg_match('/\A[A-Z]{2}\z/D',$value)&&$value!=='XX'?$value:null;}
    private static function fetch(string $ip):?array
    {
        if(!function_exists('curl_init'))return null;$handle=curl_init('https://ipwho.is/'.rawurlencode($ip).'?fields=success,country_code');$body='';
        curl_setopt_array($handle,[CURLOPT_RETURNTRANSFER=>false,CURLOPT_CONNECTTIMEOUT_MS=>350,CURLOPT_TIMEOUT_MS=>900,CURLOPT_NOSIGNAL=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$body):int{if(strlen($body)+strlen($chunk)>4096)return 0;$body.=$chunk;return strlen($chunk);}]);
        $ok=curl_exec($handle);$status=curl_getinfo($handle,CURLINFO_HTTP_CODE);curl_close($handle);
        if($ok===false||$status!==200)return null;$data=json_decode($body,true);return is_array($data)?$data:null;
    }
}
