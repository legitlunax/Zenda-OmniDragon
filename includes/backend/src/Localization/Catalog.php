<?php
declare(strict_types=1);
namespace WebEngine\Backend\Localization;

/** Bundled phrases plus data-only, locally edited overrides. No database or network access. */
final class Catalog
{
    private string $directory;
    private array $cache=[];
    private static array $instances=[];
    public function __construct(string $directory){$this->directory=rtrim($directory,'/\\');}
    public static function runtime():self
    {
        $directory=defined('__PATH_LANGUAGES__')?__PATH_LANGUAGES__:dirname(__DIR__,3).'/languages';
        return self::$instances[$directory]??(self::$instances[$directory]=new self($directory));
    }
    public static function locales():array
    {
        return [
            'en'=>['English','English','en','en_US'], 'es'=>['Spanish','Español','es','es_ES'],
            'ru'=>['Russian','Русский','ru','ru_RU'], 'cn'=>['Simplified Chinese','简体中文','zh-Hans','zh_CN'],
            'ja'=>['Japanese','日本語','ja','ja_JP'], 'vi'=>['Vietnamese','Tiếng Việt','vi','vi_VN'],
            'pt'=>['Portuguese','Português','pt','pt_BR'], 'hi'=>['Hindi','हिन्दी','hi','hi_IN'],
            'ro'=>['Romanian','Română','ro','ro_RO'],'ph'=>['Filipino','Filipino','fil','fil_PH'],'lt'=>['Lithuanian','Lietuvių','lt','lt_LT'],
        ];
    }
    public function directory():string{return $this->directory;}
    public function localePath(string $locale):string
    {
        $cacheKey='path:'.$locale;
        if(isset($this->cache[$cacheKey]))return $this->cache[$cacheKey];
        if(!preg_match('/\A[a-z]{2}\z/D',$locale)||!is_file($this->directory.'/'.$locale.'/language.php'))throw new \DomainException('Select an installed language.');
        $root=realpath($this->directory);$path=realpath($this->directory.'/'.$locale);
        if($root===false||$path===false||dirname($path)!==$root||is_link($this->directory.'/'.$locale))throw new \DomainException('Invalid language directory.');
        return $this->cache[$cacheKey]=$path;
    }
    /** Whether a language is installed. A missing language is not an error here. */
    public function localeExists(string $locale):bool
    {
        return is_string($locale)&&preg_match('/\A[a-z]{2}\z/D',$locale)===1&&is_file($this->directory.'/'.$locale.'/language.php');
    }
    private function json(string $path):array
    {
        $cacheKey='json:'.$path;
        if(isset($this->cache[$cacheKey]))return $this->cache[$cacheKey];
        if(!is_file($path))return $this->cache[$cacheKey]=[];
        if(is_link($path)||filesize($path)>4194304)throw new \RuntimeException('The language catalog cannot be read.');
        $raw=file_get_contents($path);if($raw===false)throw new \RuntimeException('The language catalog cannot be read.');
        $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($data))throw new \RuntimeException('The language catalog must be an object.');
        return $this->cache[$cacheKey]=$data;
    }
    public function installed(string $locale):array
    {
        if(isset($this->cache['installed:'.$locale]))return $this->cache['installed:'.$locale];
        $path=$this->localePath($locale);$result=[];
        foreach(['legacy'=>'language','guilds'=>'guilds','characterpanel'=>'characterpanel','public'=>'public'] as $group=>$file){
            if(!is_file($path.'/'.$file.'.php'))continue;
            $result[$group]=(static function(string $source,bool $legacy):array{$lang=[];$data=require $source;return $legacy?$lang:(is_array($data)?$data:[]);})($path.'/'.$file.'.php',$group==='legacy');
        }
        $extra=$this->json($path.'/interface.json');unset($extra['_meta']);
        return $this->cache['installed:'.$locale]=array_replace_recursive($result,$extra);
    }
    public function overrides(string $locale):array{return $this->json($this->localePath($locale).'/overrides.json');}
    /** One installed group of a language. The other groups are not read. */
    private function groupInstalled(string $group,string $locale):array
    {
        $key='group-installed:'.$group.':'.$locale;
        if(isset($this->cache[$key]))return $this->cache[$key];
        if(isset($this->cache['installed:'.$locale])){
            $cached=$this->cache['installed:'.$locale][$group]??[];
            return $this->cache[$key]=is_array($cached)?$cached:[];
        }
        $files=['legacy'=>'language','guilds'=>'guilds','characterpanel'=>'characterpanel','public'=>'public'];
        $file=$files[$group]??null;
        $result=[];
        if($file!==null){
            $path=$this->localePath($locale).'/'.$file.'.php';
            if(is_file($path)){$result=(static function(string $source,bool $legacy):array{$lang=[];$data=require $source;return $legacy?$lang:(is_array($data)?$data:[]);})($path,$group==='legacy');}
        }
        $extra=$this->json($this->localePath($locale).'/interface.json');
        if(isset($extra[$group])&&is_array($extra[$group]))$result=array_replace_recursive($result,$extra[$group]);
        return $this->cache[$key]=$result;
    }
    /** The local overrides of one group. */
    private function groupOverrides(string $group,string $locale):array
    {
        $key='group-overrides:'.$group.':'.$locale;
        if(isset($this->cache[$key]))return $this->cache[$key];
        $overrides=$this->overrides($locale);
        return $this->cache[$key]=(isset($overrides[$group])&&is_array($overrides[$group]))?$overrides[$group]:[];
    }
    /**
     * One group of a language with the English fallback and the local
     * overrides applied. Reading a single group keeps the other language
     * files of a language out of the request.
     */
    private function groupBundle(string $group,string $locale):array
    {
        $key='group-bundle:'.$group.':'.$locale;
        if(isset($this->cache[$key]))return $this->cache[$key];
        if(!$this->localeExists($locale))$locale='en';
        try{$this->localePath($locale);}catch(\DomainException $error){$locale='en';}
        if(isset($this->cache['bundle:'.$locale])){
            $cached=$this->cache['bundle:'.$locale][$group]??[];
            return $this->cache[$key]=[$group=>is_array($cached)?$cached:[]];
        }
        $enInstalled=$this->groupInstalled($group,'en');
        $enOverrides=$this->groupOverrides($group,'en');
        $english=$enOverrides!==[]?array_replace_recursive($enInstalled,$enOverrides):$enInstalled;
        if($locale==='en'){
            $bundle=$english;
        }else{
            $locInstalled=$this->groupInstalled($group,$locale);
            $locOverrides=$this->groupOverrides($group,$locale);
            $bundle=$locOverrides!==[]?array_replace_recursive($english,$locInstalled,$locOverrides):array_replace_recursive($english,$locInstalled);
        }
        return $this->cache[$key]=[$group=>$bundle];
    }
    public function bundle(string $locale):array
    {
        if(isset($this->cache['bundle:'.$locale]))return $this->cache['bundle:'.$locale];
        // A language that is not installed falls back to English. The check
        // keeps the fallback off the exception path, which the public content
        // defaults ask for once per listed language.
        if(!$this->localeExists($locale))$locale='en';
        try{$this->localePath($locale);}catch(\DomainException $error){$locale='en';}
        $enInstalled=$this->installed('en');
        $enOverrides=$this->overrides('en');
        $english=$enOverrides!==[]?array_replace_recursive($enInstalled,$enOverrides):$enInstalled;
        if($locale==='en')return $this->cache['bundle:'.$locale]=$english;
        $locInstalled=$this->installed($locale);
        $locOverrides=$this->overrides($locale);
        return $this->cache['bundle:'.$locale]=$locOverrides!==[]?array_replace_recursive($english,$locInstalled,$locOverrides):array_replace_recursive($english,$locInstalled);
    }
    public function rawGroup(string $group,string $locale):array
    {
        $data=$this->groupBundle($group,$locale)[$group]??[];
        return is_array($data)?$data:[];
    }
    public function group(string $group,?string $locale=null):array
    {
        $locale=$locale??(string)($_SESSION['language_display']??'en');
        $cacheKey='group-rendered:'.$group.':'.$locale;
        if(isset($this->cache[$cacheKey])){
            $entry=$this->cache[$cacheKey];
            if(!$entry['has_brand'])return $entry['data'];
            if(!class_exists('SiteBranding',false))require_once dirname(__DIR__,3).'/classes/class.sitebranding.php';
            if(\SiteBranding::name()===$entry['brand'])return $entry['data'];
        }
        $data=$this->rawGroup($group,$locale);
        if($data===[])return [];
        $hasBrand=false;$brand=null;
        array_walk_recursive($data,static function(&$value)use(&$hasBrand,&$brand):void{
            if(is_string($value)&&strpos($value,'%server%')!==false){
                $hasBrand=true;
                if($brand===null){
                    if(!class_exists('SiteBranding',false))require_once dirname(__DIR__,3).'/classes/class.sitebranding.php';
                    $brand=\SiteBranding::name();
                }
                $value=str_replace('%server%',$brand,$value);
            }
        });
        $this->cache[$cacheKey]=['has_brand'=>$hasBrand,'brand'=>$brand,'data'=>$data];
        return $data;
    }
    public function revision(string $locale):string
    {
        return hash('sha256',json_encode([$this->installed('en'),$this->installed($locale),$this->overrides('en'),$this->overrides($locale)],JSON_THROW_ON_ERROR));
    }
    public function forget():void{$this->cache=[];foreach(self::$instances as $instance)$instance->cache=[];}
    public static function flatten(array $data,array $path=[]):array
    {
        $rows=[];foreach($data as $key=>$value){$next=array_merge($path,[$key]);if(is_array($value))$rows+=self::flatten($value,$next);
            elseif(is_string($value)){$id=hash('sha256',json_encode($next,JSON_THROW_ON_ERROR));$rows[$id]=['path'=>$next,'source'=>$value];}}
        return $rows;
    }
    public static function value(array $data,array $path):?string
    {
        foreach($path as $key){if(!is_array($data)||!array_key_exists($key,$data))return null;$data=$data[$key];}return is_string($data)?$data:null;
    }
    public static function compatible(string $source,string $translation):void
    {
        if(strlen($translation)>16384||!preg_match('//u',$translation)||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$translation)||($source!==''&&trim($translation)===''))throw new \DomainException('Enter valid UTF-8 translation text (up to 16,384 bytes).');
        $markers=static function(string $text):array{
            preg_match_all('/%[A-Za-z_][A-Za-z0-9_]*%|\{[A-Za-z_][A-Za-z0-9_]*\}|%%|%(?:[1-9][0-9]*\$)?[-+ 0#]*(?:[0-9]+)?(?:\.[0-9]+)?[bcdeEfFgGosuxX]/',$text,$matches);
            $named=[];$format=[];foreach($matches[0] as $token){if($token[0]==='{'||preg_match('/\A%[A-Za-z_][A-Za-z0-9_]*%\z/D',$token))$named[]=$token;else $format[]=$token;}sort($named);return [$named,$format];
        };
        if($markers($source)!==$markers($translation))throw new \DomainException('Keep every placeholder and printf format in its original order.');
        preg_match_all('/<[^>]*>/s',$source,$sourceTags);preg_match_all('/<[^>]*>/s',$translation,$translatedTags);
        if($sourceTags[0]!==$translatedTags[0]||strpos(str_replace($translatedTags[0],'',$translation),'<')!==false)throw new \DomainException('Keep the original HTML tags and attributes unchanged.');
    }
}
