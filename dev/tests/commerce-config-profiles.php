<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/includes/backend/autoload.php';
require dirname(__DIR__,2).'/admincp/inc/configuration.php';
define('access','admincp');
use ZendaMod\CommerceCore\Config\GameplayProfiles;
use ZendaMod\CommerceCore\Config\WebshopSettings;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Persistence\RecipeRepository;
use ZendaMod\CommerceCore\Admin\Workspace;
$checks=0;
function profileCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException($label);++$checks;}
function profileReject(callable $fn,string $label):void{try{$fn();}catch(DomainException $error){profileCheck(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
$modern=Presets::defaults('muemu')['capabilities'];
$classic=Presets::defaults('kayito97k')['capabilities'];
$input=['profile_level'=>'11','profile_exc'=>'2','profile_additional'=>'16','profile_sockets'=>'0','profile_skill'=>'1','profile_luck'=>'1'];
foreach(GameplayProfiles::ERAS as $era=>$meta){
    foreach([$classic,$modern] as $caps){
        $shop=GameplayProfiles::webshop($era,$input,$caps);
        profileCheck($shop['maker_max_exc']==='2'&&$shop['maker_max_level']==='11','Chosen webshop limits');
        profileCheck(!array_diff(array_keys($shop),array_keys(WebshopSettings::DEFAULTS)),'Only webshop vocabulary');
        foreach(['active','usercp_active','shop_title','delivery_vault_mode','require_offline','disconnect_grace_seconds'] as $key)profileCheck(!isset($shop[$key]),'Preserved webshop '.$key);
        foreach(GameplayProfiles::COMPLEXITIES as $complexity=>$style){
            if($caps===$classic&&$meta['tier']>=2){profileReject(static fn()=>GameplayProfiles::workshop($era,$complexity,$caps),'Later seasons require extended item indexes');continue;}
            $recipes=GameplayProfiles::workshop($era,$complexity,$caps);
            profileCheck(count($recipes)>20&&count($recipes)<200,'Bounded complete pack');
            $codes=[];
            foreach($recipes as $recipe){
                try{$valid=RecipeRepository::validate($recipe,$caps);}catch(Throwable $error){throw new RuntimeException($era.'/'.$complexity.'/'.$recipe['code'].': '.$error->getMessage(),0,$error);}
                profileCheck(strpos($valid['code'],'cfgp_')===0,'Managed namespace');
                profileCheck(!isset($codes[$valid['code']]),'Unique recipe codes');$codes[$valid['code']]=true;
            }
        }
    }
}
foreach([11,13,15] as $level)foreach([0,2,6] as $exc){$shop=GameplayProfiles::webshop('s6',array_replace($input,['profile_level'=>$level,'profile_exc'=>$exc]),$modern);profileCheck($shop['maker_max_level']===(string)$level&&$shop['maker_max_exc']===(string)$exc,'Selectable limits');}
profileReject(static fn()=>GameplayProfiles::webshop('97d',array_replace($input,['profile_level'=>'15']),$classic),'Classic cap');
foreach(['profile_exc'=>'7','profile_additional'=>'17','profile_level'=>'16','profile_sockets'=>'6','profile_harmony'=>['1']] as $key=>$value)profileReject(static fn()=>GameplayProfiles::webshop('s6',array_replace($input,[$key=>$value]),$modern),'Reject invalid '.$key);
foreach([0,9,12,14] as $level)profileCheck(GameplayProfiles::webshop('s6',array_replace($input,['profile_level'=>(string)$level]),$modern)['maker_max_level']===(string)$level,'Custom level ceilings within the adapter capability are supported.');
profileReject(static fn()=>GameplayProfiles::era('s99'),'Unknown era');
profileReject(static fn()=>GameplayProfiles::workshop('s6','extreme',$modern),'Unknown complexity');
profileCheck(Workspace::tab('profiles')==='profiles','Registered navigation tab');
$owned=sys_get_temp_dir().'/commerce-profiles-'.bin2hex(random_bytes(6));
mkdir($owned.'/includes/config/modules',0700,true);
try{
    $core=new class($owned,$modern){
        public string $directory;public array $caps;public array $writes=[];public bool $catalogReady=true;
        public function __construct(string $directory,array $caps){$this->directory=$directory;$this->caps=$caps;}
        public function root():string{return $this->directory;}
        public function adapter(){return new class($this->caps){private array $caps;public function __construct(array $caps){$this->caps=$caps;}public function capabilities():array{return $this->caps;}};}
        public function settings():array{return ['currencies'=>['ZEN'=>['active'=>true]]];}
        public function catalog(){return new class($this){private $core;public function __construct($core){$this->core=$core;}public function active(){return $this->core->catalogReady?['id'=>1]:null;}public function item($group,$index){return ['name'=>'Synthetic item'];}};}
        public function recipes(){return new class($this){private $core;public function __construct($core){$this->core=$core;}public function loadProfile($recipes,$actor,$ip):int{$this->core->writes[]=$recipes;return count($recipes);}};}
    };
    $path=WebshopSettings::path($owned);
    WebshopSettings::write($path,array_replace(WebshopSettings::defaults(),['active'=>'0','shop_title'=>'Keep branding','delivery_vault_mode'=>'active_only']));
    $loader=new \ZendaMod\CommerceCore\Admin\ConfigProfilesWorkspace($core);
    profileReject(static fn()=>$loader->dispatch(['commerce_action'=>'load_webshop_profile','config_profile'=>'97d']+$input,'Owner','127.0.0.1'),'Confirmation required');
    $notice=$loader->dispatch(['commerce_action'=>'load_webshop_profile','config_profile'=>'s6','confirm'=>'1']+$input,'Owner','127.0.0.1');
    $saved=WebshopSettings::read($path);
    profileCheck($saved['active']==='0'&&$saved['shop_title']==='Keep branding'&&$saved['delivery_vault_mode']==='active_only','Preserved protected webshop settings');
    profileCheck($saved['maker_max_exc']==='2'&&$core->writes===[],'Webshop load never calls workshop persistence');
    profileCheck(strpos($notice['message'],'saved and verified')!==false&&strpos($notice['message'],'maximum +11')!==false,'Success reports verified saved limits');
    $priced=['commerce_action'=>'load_webshop_profile','config_profile'=>'s6','confirm'=>'1','profile_base_price'=>'750','profile_currency'=>'ZEN']+$input;
    $loader->dispatch($priced,'Owner','127.0.0.1');
    $saved=WebshopSettings::read($path);
    profileCheck($saved['maker_base_price']==='750'&&$saved['maker_currency_code']==='ZEN','Profile pricing is persisted and read back');
    foreach(['DISABLED','UNKNOWN',['ZEN']] as $currency){
        $beforeRejected=file_get_contents($path);
        profileReject(static fn()=>$loader->dispatch(array_replace($priced,['profile_currency'=>$currency]),'Owner','127.0.0.1'),'Inactive or malformed currency rejected');
        profileCheck(file_get_contents($path)===$beforeRejected,'Rejected currency leaves saved settings unchanged');
    }
    foreach(['0','-1','1.5','2000000001'] as $price)profileReject(static fn()=>GameplayProfiles::webshop('s6',array_replace($input,['profile_base_price'=>$price]),$modern),'Invalid base price rejected');
    $commerceActor='Owner';
    $commerceData=['profile_currencies'=>['ZEN'=>'Zen (ZEN)'],'webshop_profile_settings'=>array_replace($saved,['maker_max_level'=>'13','maker_max_exc'=>'4','maker_max_additional'=>'24','maker_max_sockets'=>'3','maker_allow_ancient'=>'1','maker_allow_luck'=>'0'])];
    $commerceStart=static function(string $action,string $tab):void{echo '<form method="post"><input type="hidden" name="commerce_action" value="'.admincfg_escape($action).'">';};
    ob_start();
    try{require dirname(__DIR__,2).'/admincp/modules/commerce_core/profiles.php';$html=(string)ob_get_contents();}finally{ob_end_clean();}
    $dom=new DOMDocument();$previous=libxml_use_internal_errors(true);$dom->loadHTML($html);libxml_clear_errors();libxml_use_internal_errors($previous);$xpath=new DOMXPath($dom);
    foreach(['profile_level'=>'13','profile_exc'=>'4','profile_additional'=>'24','profile_sockets'=>'3'] as $name=>$value)profileCheck($xpath->query('//select[@name="'.$name.'"]/option[@selected and @value="'.$value.'"]')->length===1,'Form reflects persisted '.$name);
    profileCheck($xpath->query('//input[@name="profile_ancient" and @checked]')->length===1&&$xpath->query('//input[@name="profile_luck" and @checked]')->length===0,'Form reflects persisted option switches');
    profileCheck($xpath->query('//form')->length===2,'Profile forms stay independent');
    profileCheck($xpath->query('//select[@name="profile_catalog_source"]/option[@value="equipment"]')->length===1,'Active imported equipment can be selected without a hard-coded seed list');
    profileCheck($xpath->query('//select[@name="profile_catalog_mode"]/option[@value="fixed"]')->length===1,'Fixed option variants can be selected');
    foreach(['profile_variant_levels','profile_variant_exc'] as $name)profileCheck($xpath->query('//input[@name="'.$name.'"]')->length===1,'Explicit variant combination field rendered');
    profileCheck($xpath->query('//input[@name="profile_base_price" and @value="750"]')->length===1,'Form reflects saved base price');
    profileCheck($xpath->query('//select[@name="profile_currency"]/option[@selected and @value="ZEN"]')->length===1,'Form reflects saved enabled currency');
    $commerceData['profile_capabilities']=$classic;
    ob_start();try{require dirname(__DIR__,2).'/admincp/modules/commerce_core/profiles.php';$classicHtml=(string)ob_get_contents();}finally{ob_end_clean();}
    $dom=new DOMDocument();$previous=libxml_use_internal_errors(true);$dom->loadHTML($classicHtml);libxml_clear_errors();libxml_use_internal_errors($previous);$classicXpath=new DOMXPath($dom);
    profileCheck($classicXpath->query('//select[@name="profile_level"]/option[@value="13" or @value="15"]')->length===0,'Classic UI omits unsupported upgrade levels');
    profileCheck($classicXpath->query('//input[@name="profile_ancient" and @disabled and not(@checked)]')->length===1,'Classic UI disables unsupported advanced options even when saved settings came from a modern adapter');
    $defaults=\ZendaMod\CommerceCore\Admin\GlobalCatalogWorkspace::productDefaults($saved,$modern);
    profileCheck($defaults['max_level']===11&&$defaults['max_exc_options']===2,'Global product defaults read loaded profile limits');
    profileCheck($defaults['max_additional']===4&&$defaults['max_sockets']===0,'Additional units convert to catalog steps and sockets remain off');
    profileCheck($defaults['allow_skill']&&$defaults['allow_luck']&&!$defaults['allow_ancient']&&!$defaults['allow_harmony']&&!$defaults['allow_option380'],'Global product switches read loaded profile');
    $restricted=\ZendaMod\CommerceCore\Admin\GlobalCatalogWorkspace::productDefaults($saved,['max_item_level'=>9,'supported_options'=>[]]);
    profileCheck($restricted['max_level']===9&&$restricted['max_additional']===0&&$restricted['max_exc_options']===0&&!$restricted['allow_skill'],'Product defaults respect deployed capabilities');
    $before=file_get_contents($path);
    $loader->dispatch(['commerce_action'=>'load_workshop_profile','config_profile'=>'s6','profile_complexity'=>'high','confirm'=>'1'],'Owner','127.0.0.1');
    profileCheck(count($core->writes)===1&&file_get_contents($path)===$before,'Workshop load never writes webshop settings');
    $core->catalogReady=false;
    profileReject(static fn()=>$loader->dispatch(['commerce_action'=>'load_workshop_profile','config_profile'=>'s6','profile_complexity'=>'normal','confirm'=>'1'],'Owner','127.0.0.1'),'Active catalog required');
    profileCheck(count($core->writes)===1,'Failed validation has no recipe writes');
}finally{
    if(isset($path)&&is_file($path))unlink($path);
    rmdir($owned.'/includes/config/modules');rmdir($owned.'/includes/config');rmdir($owned.'/includes');rmdir($owned);
}
echo "PASS: $checks MU profile and loader isolation checks. Synthetic services and owned temporary files only; no installed configuration, SQL or HTTP.\n";