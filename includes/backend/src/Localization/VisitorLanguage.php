<?php
declare(strict_types=1);
namespace WebEngine\Backend\Localization;

/** Country is a first-visit hint. Explicit visitor preferences always take precedence. */
final class VisitorLanguage
{
    public const COOKIE='we_language';
    private Catalog $catalog;private CountryLookup $countries;private array $proxies;private $cookie;private $clock;
    public function __construct(Catalog $catalog,CountryLookup $countries,array $proxies=[],?callable $cookie=null,?callable $clock=null)
    {$this->catalog=$catalog;$this->countries=$countries;$this->proxies=$proxies;$this->cookie=$cookie??static function(string $name,string $value,array $options):void{if(!headers_sent())setcookie($name,$value,$options);};$this->clock=$clock??static function():int{return time();};}
    private function installed($value):?string
    {if(!is_string($value))return null;try{$this->catalog->localePath($value);return $value;}catch(\DomainException $error){return null;}}
    public static function forCountry(?string $country):string
    {
        $map=['es'=>['ES','MX','AR','BO','CL','CO','CR','CU','DO','EC','SV','GQ','GT','HN','NI','PA','PY','PE','PR','UY','VE'],
            'pt'=>['BR','PT','AO','MZ','CV','GW','ST','TL'],'ru'=>['RU','BY'],'cn'=>['CN','HK','MO','TW'],'ja'=>['JP'],'vi'=>['VN'],'hi'=>['IN'],
            'ro'=>['RO','MD'],'lt'=>['LT'],'ph'=>['PH']];
        foreach($map as $locale=>$countries)if(in_array($country,$countries,true))return $locale;return 'en';
    }
    public function select(array &$session,array $cookies,array $server,bool $automatic=true,string $default='en',bool $switching=true,string $base='/'):string
    {
        if(!$switching){$session['language_display']=$this->installed($default)??'en';$session['language_auto']=true;$session['language_detection_mode']='configured';return $session['language_display'];}
        $saved=$this->installed($cookies[self::COOKIE]??null);
        if($saved!==null){$session['language_display']=$saved;$session['language_auto']=false;return $saved;}
        $existing=$this->installed($session['language_display']??null);
        if($existing!==null){
            if(empty($session['language_auto'])){if(!array_key_exists('language_auto',$session))$this->choose($existing,$session,$server,$base);return $existing;}
            if(($session['language_detection_mode']??'country')===($automatic?'country':'configured'))return $existing;
        }
        $country=null;
        if($automatic){
            $peer=$server['REMOTE_ADDR']??'';if(!is_string($peer))$peer='';
            if(in_array($peer,$this->proxies,true)){
                $country=CountryLookup::country($server['HTTP_CF_IPCOUNTRY']??null);
                $peer=is_string($server['HTTP_CF_CONNECTING_IP']??null)?$server['HTTP_CF_CONNECTING_IP']:'';
            }
            if($country===null)$country=$this->countries->lookup($peer);
        }
        $locale=$automatic?self::forCountry($country):$default;$session['language_display']=$this->installed($locale)??'en';$session['language_auto']=true;$session['language_detection_mode']=$automatic?'country':'configured';
        return $session['language_display'];
    }
    public function choose(string $locale,array &$session,array $server,string $base):bool
    {
        if($this->installed($locale)===null)return false;$session['language_display']=$locale;$session['language_auto']=false;
        $path=parse_url($base,PHP_URL_PATH);$path=is_string($path)?'/'.trim($path,'/'):'';$path=rtrim($path,'/').'/';
        ($this->cookie)(self::COOKIE,$locale,['expires'=>(int)($this->clock)()+31536000,'path'=>$path,'secure'=>in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true),'httponly'=>true,'samesite'=>'Lax']);
        return true;
    }
}
