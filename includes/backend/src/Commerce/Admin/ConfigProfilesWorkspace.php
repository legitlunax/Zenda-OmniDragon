<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Admin;

use WebEngine\Backend\Commerce\Config\GameplayProfiles;
use WebEngine\Backend\Commerce\Recipes\RecipeRepository;

/** Independent section loaders; no core settings, balances or item mutations. */
final class ConfigProfilesWorkspace
{
    use \WebEngine\Backend\Commerce\Maintenance\ConfirmsIrreversibleActions;
    private $core;
    public function __construct($core) { $this->core=$core; }
    public function dispatch(array $input,string $actor,string $ip):array
    {
        $this->requireConfirmation($input,'Confirm replacing the selected section configuration.');
        $action=$input['commerce_action']??null;
        $era=$input['config_profile']??null;
        GameplayProfiles::era($era);
        $caps=$this->core->adapter()->capabilities();
        if($action==='load_webshop_profile'){
            $settings=GameplayProfiles::webshop($era,$input,$caps);
            if(array_key_exists('profile_currency',$input)){
                $currency=$input['profile_currency'];
                $registry=new \WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog($this->core->settings()['currencies']??[]);
                if(!is_string($currency)||!isset($registry->choices()[$currency]))throw new \DomainException('Choose an enabled Commerce Core currency for the Webshop profile.');
                $settings['maker_currency_code']=$currency;
            }
            $workspace=new WebshopWorkspace($this->core);
            $seed=WebshopWorkspace::boolean($input['profile_create_catalog']??'0','Create profile catalog');
            $counts=null;
            if($seed){
                $merged=array_replace($workspace->settings(),$settings);
                $currency=$merged['maker_currency_code'];
                $registry=new \WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog($this->core->settings()['currencies']??[]);
                if(!isset($registry->choices()[$currency]))throw new \DomainException('Choose an enabled payment currency before creating profile products and listings.');
                $plan=\WebEngine\Backend\Commerce\Domain\Webshop\ProfileCatalog::plan($era,$merged,$caps,$this->core->catalog(),$input);
                $db=$this->core->connection();$schema=$this->core->schema();
                $catalog=new \WebEngine\Backend\Commerce\Domain\Catalog\GlobalItemCatalog($db,$schema,$this->core->catalog());
                if(!$catalog->installed())throw new \DomainException('Install the global catalog on the Setup tab before loading profile products.');
                $previous=$workspace->settings();$settingsWritten=false;
                try{
                    $counts=$db->transaction(function()use($db,$schema,$catalog,$plan,$currency,$merged,$actor,$ip,$workspace,$settings,&$settingsWritten):array{
                        $counts=\WebEngine\Backend\Commerce\Domain\Webshop\ProfileCatalog::apply($db,$schema,$catalog,$plan,$currency,(int)$merged['maker_base_price'],$actor,$ip);
                        $settingsWritten=true;
                        $workspace->saveSettings($settings);
                        $saved=$workspace->settings();
                        foreach($settings as $key=>$value)if(($saved[$key]??null)!==$value)throw new \DomainException('The Webshop profile settings could not be verified.');
                        return $counts;
                    });
                }catch(\Throwable $error){
                    if($settingsWritten)$workspace->saveSettings($previous);
                    if($error instanceof \WebEngine\Backend\Database\Universal\Commerce\Persistence\DatabaseOperationException)throw new \DomainException('Webshop profile catalog could not be saved.'.$error->diagnostic().' '.$error->guidance(),0,$error);
                    throw $error;
                }
            }else{
                $workspace->saveSettings($settings);
            }
            $saved=$workspace->settings();
            foreach($settings as $key=>$value){
                if(($saved[$key]??null)!==$value)throw new \DomainException('The saved Webshop profile could not be verified. Reload Config Profiles and check the saved limits before retrying.');
            }
            $catalogMessage=$counts===null?' Catalog creation was not selected.': ' Created '.$counts['products'].' global products, '.$counts['packages'].' packages and '.$counts['listings'].' enabled Webshop listings; skipped '.$counts['skipped'].' incompatible entries or variants. Existing definitions and listings were not republished or overwritten.';
            return ['message'=>'Webshop profile saved and verified: maximum +'.$saved['maker_max_level'].', '.$saved['maker_max_exc'].' Excellent options, +'.$saved['maker_max_additional'].' additional, '.$saved['maker_max_sockets'].' sockets; maker base price '.$saved['maker_base_price'].' '.($saved['maker_currency_code']!==''?$saved['maker_currency_code']:'(Core default currency)').'.'.$catalogMessage.' Existing products, packages, listing prices, stock and subsystem activation were preserved.'];
        }
        if($action!=='load_workshop_profile')throw new \DomainException('Choose a Config Profiles action.');
        $recipes=GameplayProfiles::workshop($era,$input['profile_complexity']??null,$caps);
        $catalog=$this->core->catalog();
        if(!$catalog->active())throw new \DomainException('Import and activate your deployed Item.txt catalog before loading a Workshop profile.');
        $settings=$this->core->settings();
        $hasZen=false;
        foreach($settings['currencies']??[] as $code=>$currency)if($code==='ZEN'&&!empty($currency['active']))$hasZen=true;
        if(!$hasZen)throw new \DomainException('Configure an active ZEN currency before loading these Workshop recipes.');
        foreach($recipes as $recipe){
            RecipeRepository::validate($recipe,$caps);
            foreach($recipe['components'] as $component){
                $rules=$component['rules'];
                if($component['role']==='INGREDIENT'){
                    $group=$rules['group'];
                    $min=$rules['index']??$rules['min_index'];$max=$rules['index']??$rules['max_index'];
                    $found=false;
                    for($index=$min;$index<=$max;++$index)if($catalog->item($group,$index)){$found=true;break;}
                    if(!$found)throw new \DomainException('Profile ingredient missing from active catalog: group '.$group.', indexes '.$min.'–'.$max.'.');
                }
                if($component['role']==='REWARD'&&isset($rules['item'])){
                    $item=$rules['item'];
                    if(!$catalog->item($item['group'],$item['index']))throw new \DomainException('Profile reward missing from active catalog: '.$item['group'].':'.$item['index'].'.');
                }
            }
        }
        try{
            $count=$this->core->recipes()->loadProfile($recipes,$actor,$ip);
        }catch(\WebEngine\Backend\Database\Universal\Commerce\Persistence\DatabaseOperationException $error){
            throw new \DomainException('Workshop profile could not be saved.'.$error->diagnostic().' '.$error->guidance().' No success was reported; check the Recipes tab before retrying.',$error->getCode(),$error);
        }
        if($count!==count($recipes))throw new \DomainException('The Workshop profile load returned an unexpected recipe count. Review the Recipes tab before retrying.');
        return ['message'=>$count.' Workshop profile recipes saved and verified atomically. Review them in the Recipes tab. Webshop and manually created recipes were preserved. Subsystem activation is unchanged.'];
    }
}