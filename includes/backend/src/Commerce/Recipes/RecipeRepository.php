<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Recipes;

use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

/** SDK recipe validation and template import; persistence shares the owning SDK transaction. */
final class RecipeRepository extends \WebEngine\Backend\Database\Universal\Commerce\Persistence\RecipeRepository
{
    public function __construct(SqlConnectionInterface $db,string $schema='dbo',array $capabilities=[])
    {
        parent::__construct($db,$schema,$capabilities,[self::class,'validate']);
    }
    public function importTemplate(array $template,string $actor,string $ip,?\WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService $catalog=null):array
    {
        $validation=\WebEngine\Backend\Commerce\Domain\Recipes\Templates\Season6Templates::validateTemplate($template,$catalog);
        if(!$validation['valid']){
            throw new \DomainException('Recipe references items not present in Item.txt: '.implode(', ',$validation['missing_items']));
        }
        $existing=$this->findByCode((string)$template['code']);
        if($existing){
            $template['id']=(int)$existing['id'];
        }
        return $this->save($template,$actor,$ip);
    }
    public static function validate(array $recipe,array $capabilities=[]):array
    {
        $recipe=(new \WebEngine\Backend\Commerce\Domain\Recipes\RecipeEngineService())->validate($recipe,$capabilities);
        if(isset($recipe['id'])&&(!is_int($recipe['id'])||$recipe['id']<1))throw new \DomainException('Invalid recipe ID.');
        Sql::text((string)($recipe['code']??''),50,'recipe code');Sql::text((string)($recipe['name']??''),300,'recipe name');
        if(!preg_match('/\A[A-Za-z0-9_-]+\z/D',$recipe['code']))throw new \DomainException('Invalid recipe code.');
        foreach(['base_success_rate','max_success_rate'] as $key)if(!is_int($recipe[$key]??null)||$recipe[$key]<0||$recipe[$key]>10000)throw new \DomainException('Recipe rates use 0–10000 basis points.');
        if($recipe['max_success_rate']<$recipe['base_success_rate'])throw new \DomainException('The maximum recipe rate is below its base rate.');
        if(!in_array($recipe['failure_behavior']??null,['BURN','DOWNGRADE_ZERO','DOWNGRADE_RANDOM','DOWNGRADE_STEP','KEEP'],true)||!is_bool($recipe['is_enabled']??null))throw new \DomainException('Invalid recipe behavior.');
        $recipe['restrictions']=$recipe['restrictions']??[];
        if(!is_array($recipe['restrictions'])||!is_array($recipe['components']??null)||!$recipe['components']||count($recipe['components'])>100)throw new \DomainException('Define recipe components and restrictions.');
        foreach(['active_from','active_until'] as $key){
            $value=$recipe[$key]??null;
            if($value!==null&&$value!==''){$date=new \DateTimeImmutable((string)$value,new \DateTimeZone('UTC'));$value=$date->format('Y-m-d H:i:s');}else $value=null;
            $recipe[$key]=$value;
        }
        if($recipe['active_from']!==null&&$recipe['active_until']!==null&&$recipe['active_until']<=$recipe['active_from'])throw new \DomainException('Invalid recipe availability window.');
        $counts=['INGREDIENT'=>0,'CURRENCY'=>0,'REWARD'=>0];
        foreach($recipe['components'] as &$component){
            if(!is_array($component)||!isset($counts[$component['role']??''])||!is_array($component['rules']??null))throw new \DomainException('Invalid recipe component.');
            $component['weight']=$component['weight']??1;if(!is_int($component['weight'])||$component['weight']<1||$component['weight']>1000000)throw new \DomainException('Invalid component weight.');
            ++$counts[$component['role']];
            $rules=$component['rules'];
            if(isset($rules['max_level'])&&(!is_int($rules['max_level'])||$rules['max_level']<0||$rules['max_level']>($capabilities['max_level']??15)))throw new \DomainException('Recipe item level exceeds the adapter capability.');
            if(isset($rules['item']['level'])&&(!is_int($rules['item']['level'])||$rules['item']['level']<0||$rules['item']['level']>($capabilities['max_level']??15)))throw new \DomainException('Recipe reward level exceeds the adapter capability.');
        }unset($component);
        if(!$counts['INGREDIENT']||!$counts['REWARD'])throw new \DomainException('Recipes require ingredients and rewards.');
        return $recipe;
    }
}
