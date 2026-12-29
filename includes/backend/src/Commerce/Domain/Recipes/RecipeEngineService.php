<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Recipes;
use WebEngine\Backend\Omniversal\Items\ItemFields;
use WebEngine\Backend\Commerce\Domain\Items\ItemValidator;

/** A pure outcome plan. Reservations, serial allocation, debits and delivery belong to the coordinator. */
final class RecipeEngineService
{
    private $random;
    private $validateOutput;
    private $beforeRoll;
    public function __construct(?callable $random=null,?callable $validateOutput=null,?callable $beforeRoll=null){$this->random=$random??static function(int $min,int $max):int{return random_int($min,$max);};$this->validateOutput=$validateOutput;$this->beforeRoll=$beforeRoll;}
    private function draw(int $minimum,int $maximum):int
    {
        $value=($this->random)($minimum,$maximum);if(!is_int($value)||$value<$minimum||$value>$maximum)throw new \DomainException('The random source returned an invalid outcome.');return $value;
    }
    private static function number($value,int $min,int $max):int
    {
        if(is_string($value)&&preg_match('/^(0|[1-9][0-9]{0,9})$/D',$value))$value=(int)$value;
        if(!is_int($value)||$value<$min||$value>$max)throw new \DomainException('A recipe value exceeds its permitted bounds.');return $value;
    }
    private static function rules($value):array
    {
        if(is_string($value)){
            if(strlen($value)>65536)throw new \DomainException('A recipe rule is too large.');
            try{$value=json_decode($value,true,32,JSON_THROW_ON_ERROR);}catch(\Throwable $error){throw new \DomainException('A recipe rule is invalid JSON.');}
        }
        if(!is_array($value))throw new \DomainException('A recipe rule must be an object.');return $value;
    }
    private static function behavior($value):string
    {
        if(!is_string($value)||!in_array($value,['BURN','DOWNGRADE_ZERO','DOWNGRADE_RANDOM','DOWNGRADE_STEP','KEEP'],true))throw new \DomainException('Unknown recipe failure behavior.');return $value;
    }
    private static function timestamp($value):?int
    {
        if($value===null||$value==='')return null;
        if(!is_string($value)||!preg_match('/^\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d(?:\.\d{1,7})?Z?$/D',$value))throw new \DomainException('Use an absolute UTC recipe timestamp.');
        try{$date=new \DateTimeImmutable($value,new \DateTimeZone('UTC'));}catch(\Throwable $error){throw new \DomainException('Invalid recipe timestamp.');}
        $errors=\DateTimeImmutable::getLastErrors();if(is_array($errors)&&($errors['warning_count']||$errors['error_count']))throw new \DomainException('Invalid recipe timestamp.');return $date->getTimestamp();
    }
    public function validate(array $recipe,array $capabilities=[]):array
    {
        $recipe['base_success_rate']=self::number($recipe['base_success_rate']??null,0,10000);
        $recipe['max_success_rate']=self::number($recipe['max_success_rate']??10000,0,10000);
        if($recipe['base_success_rate']>$recipe['max_success_rate'])throw new \DomainException('A recipe base chance exceeds its maximum.');
        $recipe['failure_behavior']=self::behavior($recipe['failure_behavior']??'BURN');
        if(!in_array($recipe['is_enabled']??false,[true,false,0,1,'0','1'],true))throw new \DomainException('Invalid recipe enabled flag.');
        $recipe['is_enabled']=in_array($recipe['is_enabled']??false,[true,1,'1'],true);
        $start=self::timestamp($recipe['active_from']??null);$end=self::timestamp($recipe['active_until']??null);
        if($start!==null&&$end!==null&&$start>=$end)throw new \DomainException('The recipe active window is invalid.');
        $restrictions=self::rules($recipe['restrictions']??[]);
        $allowed=['classes','account_limit','character_limit','min_level','max_level','luck_bonus','talisman_bonus','allow_extra_ingredients','downgrade_levels','failure_behavior','workshop_type','category','description','is_official'];
        foreach($restrictions as $key=>$value)if(!in_array($key,$allowed,true))throw new \DomainException('Unsupported recipe restriction.');
        foreach(['account_limit','character_limit','min_level','max_level','luck_bonus','talisman_bonus'] as $key)if(isset($restrictions[$key]))$restrictions[$key]=self::number($restrictions[$key],0,in_array($key,['luck_bonus','talisman_bonus'],true)?10000:2000000000);
        if(isset($restrictions['downgrade_levels']))$restrictions['downgrade_levels']=self::number($restrictions['downgrade_levels'],1,15);
        if(isset($restrictions['classes'])){
            if(!is_array($restrictions['classes'])||count($restrictions['classes'])>64)throw new \DomainException('Invalid recipe class restrictions.');
            foreach($restrictions['classes'] as &$class)$class=self::number($class,0,255);unset($class);
        }
        if(isset($restrictions['allow_extra_ingredients'])&&!is_bool($restrictions['allow_extra_ingredients']))throw new \DomainException('Invalid extra ingredient policy.');
        if(isset($restrictions['workshop_type'])&&!in_array($restrictions['workshop_type'],['upgrade','exchange','crafting','recycling','fusion','evolution'],true))throw new \DomainException('Unknown Workshop category.');
        if(isset($restrictions['category'])){if(!is_string($restrictions['category'])||strlen($restrictions['category'])>64)throw new \DomainException('Invalid recipe category.');}
        if(isset($restrictions['description'])){if(!is_string($restrictions['description'])||strlen($restrictions['description'])>2000)throw new \DomainException('Invalid recipe description.');}
        if(isset($restrictions['is_official']))$restrictions['is_official']=(bool)$restrictions['is_official'];
        $recipe['restrictions']=$restrictions;
        $components=$recipe['components']??[];
        if(!is_array($components)||count($components)>128||$components===[])throw new \DomainException('A bounded recipe component list is required.');
        $normalized=[];$ingredientCount=0;$rewardCount=0;$requiredQuantity=0;$poolMaximum=[];$currencyMaximum=[];
        foreach($components as $component){
            if(!is_array($component)||!in_array($component['role']??null,['INGREDIENT','CURRENCY','REWARD'],true))throw new \DomainException('Invalid recipe component role.');
            $role=$component['role'];$rules=self::rules($component['rules']??$component['rules_json']??[]);
            if($role==='INGREDIENT'){
                $allowed=['id','group','index','min_index','max_index','quantity','min_level','max_level','skill','luck','min_additional','max_additional','excellent','excellent_mask','bonus_bps','failure_behavior','downgrade_levels'];
                foreach($rules as $key=>$value)if(!in_array($key,$allowed,true))throw new \DomainException('Unsupported ingredient rule.');
                if(array_key_exists('id',$rules))$rules['id']=RecipeRewardRules::identifier($rules['id']);
                $rules['group']=self::number($rules['group']??null,0,15);
                if(array_key_exists('index',$rules)){
                    if(array_key_exists('min_index',$rules)||array_key_exists('max_index',$rules))throw new \DomainException('Choose an exact ingredient or an explicit item index range.');
                    $rules['index']=self::number($rules['index'],0,(int)($capabilities['max_item_index']??511));
                }else{
                    $rules['min_index']=self::number($rules['min_index']??null,0,(int)($capabilities['max_item_index']??511));
                    $rules['max_index']=self::number($rules['max_index']??null,0,(int)($capabilities['max_item_index']??511));
                    if($rules['min_index']>$rules['max_index'])throw new \DomainException('Invalid recyclable item index range.');
                }
                $rules['quantity']=self::number($rules['quantity']??1,1,240);$rules['min_level']=self::number($rules['min_level']??0,0,(int)($capabilities['max_item_level']??15));
                $rules['max_level']=self::number($rules['max_level']??($capabilities['max_item_level']??15),0,(int)($capabilities['max_item_level']??15));
                if($rules['min_level']>$rules['max_level'])throw new \DomainException('Invalid ingredient level range.');
                foreach(['skill','luck'] as $flag)if(isset($rules[$flag])&&!is_bool($rules[$flag]))throw new \DomainException('Ingredient flags must be booleans.');
                foreach(['min_additional'=>7,'max_additional'=>7,'excellent'=>63,'excellent_mask'=>63,'bonus_bps'=>10000] as $field=>$max)if(isset($rules[$field]))$rules[$field]=self::number($rules[$field],0,$max);
                foreach(['max_additional'=>7,'excellent'=>63] as $field=>$max)if(array_key_exists($field,$rules))$rules[$field]=self::number($rules[$field],0,$max);
                if(($rules['min_additional']??0)>($rules['max_additional']??7))throw new \DomainException('Invalid ingredient additional option range.');
                if(isset($rules['excellent'])&&($rules['excellent']&($rules['excellent_mask']??0))!==($rules['excellent_mask']??0))throw new \DomainException('Conflicting exact and required excellent options.');
                if(isset($rules['downgrade_levels']))$rules['downgrade_levels']=self::number($rules['downgrade_levels'],1,15);
                if(isset($rules['failure_behavior']))$rules['failure_behavior']=self::behavior($rules['failure_behavior']);$ingredientCount++;
                $requiredQuantity+=$rules['quantity'];if($requiredQuantity>240)throw new \DomainException('The recipe requires too many physical ingredients.');
            }elseif($role==='CURRENCY'){
                if(array_diff(array_keys($rules),['code','amount'])!==[]||!is_string($rules['code']??null)||!preg_match('/^[A-Z][A-Z0-9_]{0,19}$/D',$rules['code']))throw new \DomainException('Invalid recipe currency mapping.');
                $rules['amount']=self::number($rules['amount']??null,1,2000000000);
            }else{
                $rules=RecipeRewardRules::validate($rules,$capabilities);
                $poolMaximum[$rules['pool']]=max($poolMaximum[$rules['pool']]??0,isset($rules['currency'])?1:$rules['quantity']);
                if(isset($rules['currency'])){
                    $code=$rules['currency']['code'];$amount=$rules['currency']['amount']*$rules['quantity'];
                    $currencyMaximum[$code][$rules['pool']]=max($currencyMaximum[$code][$rules['pool']]??0,$amount);
                }
                $rewardCount++;
            }
            $normalized[]=['role'=>$role,'rules'=>$rules,'weight'=>self::number($component['weight']??1,1,1000000)];
        }
        if($ingredientCount===0||$rewardCount===0)throw new \DomainException('A recipe requires ingredients and at least one reward.');
        RecipeRewardRules::validateReferences($normalized);
        if(array_sum($poolMaximum)>100)throw new \DomainException('The recipe could generate more than 100 item deliveries.');
        foreach($currencyMaximum as $pools)if(array_sum($pools)>2000000000)throw new \DomainException('Combined currency reward pools exceed their safety cap.');
        $recipe['components']=$normalized;$recipe['restrictions']=$restrictions;return $recipe;
    }
    private static function matches(array $item,array $rules):bool
    {
        if($item['group']!==$rules['group']||$item['index']<($rules['index']??$rules['min_index'])||$item['index']>($rules['index']??$rules['max_index'])||$item['level']<$rules['min_level']||$item['level']>$rules['max_level'])return false;
        foreach(['skill','luck'] as $flag)if(isset($rules[$flag])&&$item[$flag]!==$rules[$flag])return false;
        if(isset($rules['excellent'])&&$item['excellent']!==$rules['excellent'])return false;
        return $item['additional']>=($rules['min_additional']??0)&&$item['additional']<=($rules['max_additional']??7)&&($item['excellent']&($rules['excellent_mask']??0))===($rules['excellent_mask']??0);
    }
    public function evaluate(array $recipe,array $ingredients,array $currencies,array $context=[]):array
    {
        $caps=$context['capabilities']??[];if(!is_array($caps))throw new \DomainException('Invalid emulator capabilities.');$recipe=$this->validate($recipe,$caps);
        if(!$recipe['is_enabled'])throw new \DomainException('The recipe is disabled.');
        $now=$context['now']??time();if(!is_int($now))throw new \DomainException('Invalid recipe evaluation time.');
        $start=self::timestamp($recipe['active_from']??null);$end=self::timestamp($recipe['active_until']??null);
        if(($start!==null&&$now<$start)||($end!==null&&$now>=$end))throw new \DomainException('The recipe is outside its active window.');
        $restrictions=$recipe['restrictions'];
        if(isset($restrictions['classes'])&&!in_array($context['class']??null,$restrictions['classes'],true))throw new \DomainException('The character class cannot use this recipe.');
        foreach(['account','character'] as $scope)if(($restrictions[$scope.'_limit']??0)>0){
            $uses=$context[$scope.'_uses']??null;if(!is_int($uses)||$uses<0||$uses>=$restrictions[$scope.'_limit'])throw new \DomainException('The recipe usage limit was reached or could not be verified.');
        }
        if(isset($restrictions['min_level'])||isset($restrictions['max_level'])){
            $level=$context['character_level']??null;if(!is_int($level)||$level<($restrictions['min_level']??0)||$level>($restrictions['max_level']??2000000000))throw new \DomainException('The character level cannot use this recipe.');
        }
        if(count($ingredients)>240)throw new \DomainException('Too many recipe ingredients.');$normalized=[];$serials=[];
        foreach(array_values($ingredients) as $index=>$ingredient){
            if(!is_array($ingredient))throw new \DomainException('Invalid recipe ingredient.');$item=ItemValidator::validate($ingredient,$caps);
            if($item['serial']!=='0'&&isset($serials[$item['serial']]))throw new \DomainException('The same item serial cannot be consumed twice.');$serials[$item['serial']]=true;$normalized[$index]=$item;
        }
        $rules=[];$costs=[];$pools=[];
        foreach($recipe['components'] as $component){
            if($component['role']==='INGREDIENT')$rules[]=$component['rules'];
            elseif($component['role']==='CURRENCY'){$rule=$component['rules'];$sum=($costs[$rule['code']]??0)+$rule['amount'];if($sum>2000000000)throw new \DomainException('A recipe currency total exceeds its safety cap.');$costs[$rule['code']]=$sum;}
            else $pools[$component['rules']['pool']][]=$component;
        }
        foreach($costs as $code=>$amount){$balance=$currencies[$code]??null;if(!is_int($balance)||$balance<$amount)throw new \DomainException('Insufficient verified recipe currency.');}
        // Match restrictive components first; a generic rule must not consume a required special item.
        usort($rules,static function(array $a,array $b):int{
            $score=static function(array $rule):int{return count($rule)+($rule['max_level']-$rule['min_level']===0?8:0);};return $score($b)<=>$score($a);
        });
        $tickets=[];foreach($rules as $rule)for($i=0;$i<$rule['quantity'];$i++)$tickets[]=$rule;
        $bindings=$context['ingredient_bindings']??[];
        if(!is_array($bindings))throw new \DomainException('Invalid ingredient selections.');
        $identified=[];foreach($rules as $rule)if(isset($rule['id']))$identified[$rule['id']]=$rule;
        $boundIndexes=[];
        foreach($bindings as $id=>$index){
            if(!is_string($id)||!isset($identified[$id])||$identified[$id]['quantity']!==1||!is_int($index)||!isset($normalized[$index])||isset($boundIndexes[$index])||!self::matches($normalized[$index],$identified[$id]))throw new \DomainException('An explicitly selected ingredient does not satisfy its recipe role.');
            $boundIndexes[$index]=$id;
        }
        $assignments=[];
        // A maximum bipartite match also handles intersecting level/option ranges. Greedy
        // consumption alone can wrongly reject a complete valid set of ingredients.
        $assign=function(int $ticket,array &$seen)use(&$assign,&$assignments,$tickets,$normalized,$bindings,$boundIndexes):bool{
            $indices=array_keys($normalized);
            // Keep the first matching main item stable; move earlier matches only when necessary.
            usort($indices,static function(int $a,int $b)use(&$assignments):int{return ((int)isset($assignments[$a])<=>(int)isset($assignments[$b]))?:($a<=>$b);});
            foreach($indices as $index){$item=$normalized[$index];$id=$tickets[$ticket]['id']??null;
                if(($id!==null&&isset($bindings[$id])&&$bindings[$id]!==$index)||(isset($boundIndexes[$index])&&$boundIndexes[$index]!==$id))continue;
                if(isset($seen[$index])||!self::matches($item,$tickets[$ticket]))continue;$seen[$index]=true;
                if(!isset($assignments[$index])||$assign($assignments[$index],$seen)){$assignments[$index]=$ticket;return true;}
            }
            return false;
        };
        foreach($tickets as $ticket=>$rule){$seen=[];if(!$assign($ticket,$seen))throw new \DomainException('The recipe ingredients do not satisfy every rule.');}
        $matched=[];$bonuses=0;$hasLuck=false;$sources=[];
        ksort($assignments);foreach($assignments as $index=>$ticket){$rule=$tickets[$ticket];$item=$normalized[$index];
            if(isset($rule['id']))$sources[$rule['id']]=$item;
            $matched[$index]=['item'=>$item,'behavior'=>$rule['failure_behavior']??$recipe['failure_behavior'],'downgrade_levels'=>$rule['downgrade_levels']??$restrictions['downgrade_levels']??1];$bonuses+=$rule['bonus_bps']??0;$hasLuck=$hasLuck||$item['luck'];
        }
        if(!($restrictions['allow_extra_ingredients']??false)&&count($matched)!==count($normalized))throw new \DomainException('The recipe contains unmatched ingredients.');
        // Reject impossible transformations and conflicting fusion options before any chance roll.
        foreach($pools as &$options)foreach($options as &$option)if(!isset($option['rules']['currency'])){
            $option['planned_item']=RecipeRewardRules::item($option['rules'],$sources,$caps);
            if($this->validateOutput!==null){
                $maximum=$option['planned_item'];foreach($option['rules']['generation']??[] as $field=>$range)$maximum[$field]=$range['max'];
                ($this->validateOutput)($maximum);
            }
        }
        unset($option,$options);
        if($this->beforeRoll!==null)($this->beforeRoll)(['pools'=>$pools,'matched'=>$matched,'ingredients'=>$normalized]);
        $rate=min($recipe['max_success_rate'],$recipe['base_success_rate']+$bonuses+($hasLuck?($restrictions['luck_bonus']??0):0)+($restrictions['talisman_bonus']??0));
        $roll=$this->draw(1,10000);$success=$roll<=$rate;$rewards=[];$failures=[];
        if($success){foreach($pools as $pool=>$options){
            $total=0;foreach($options as $option)$total+=$option['weight'];$selected=$this->draw(1,$total);$chosen=null;
            foreach($options as $option){$selected-=$option['weight'];if($selected<=0){$chosen=$option;break;}}
            if(isset($chosen['rules']['currency'])){
                $currency=$chosen['rules']['currency'];$currency['amount']*=$chosen['rules']['quantity'];$rewards[]=['currency'=>$currency,'pool'=>$pool];
            }else for($i=0;$i<$chosen['rules']['quantity'];$i++){$item=$chosen['planned_item'];foreach($chosen['rules']['generation']??[] as $field=>$range)$item[$field]=$this->draw($range['min'],$range['max']);$item=ItemValidator::validate($item,$caps);$rewards[]=['item'=>$item,'pool'=>$pool,'needs_serial'=>true];}
        }}else foreach($matched as $index=>$entry){$item=$entry['item'];$behavior=$entry['behavior'];
            if($behavior==='BURN')$item=null;
            elseif($behavior==='DOWNGRADE_ZERO'){$item['level']=0;unset($item['raw']);}
            elseif($behavior==='DOWNGRADE_STEP'||($behavior==='DOWNGRADE_RANDOM'&&isset($restrictions['downgrade_levels']))){
                $drop=max(1,(int)($entry['downgrade_levels']??$restrictions['downgrade_levels']??1));
                $item['level']=max(0,$item['level']-$drop);
                unset($item['raw']);
            }
            elseif($behavior==='DOWNGRADE_RANDOM'){$item['level']=$item['level']===0?0:$this->draw(0,$item['level']-1);unset($item['raw']);}
            $failures[]=['ingredient_index'=>$index,'behavior'=>$behavior,'item'=>$item];
        }
        return ['success'=>$success,'effective_rate'=>$rate,'roll'=>$roll,'costs'=>$costs,'consumed'=>array_keys($matched),'rewards'=>$rewards,'failures'=>$failures];
    }
}
