<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Omniversal\Items\ItemFields;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Market\MarketService;
use WebEngine\Backend\Commerce\Contracts\ItemVocabularyInterface;
use WebEngine\Backend\Commerce\Domain\Market\ItemVocabulary;

/** Read-only item cards. Requirements describe constraints; receipts describe frozen results. */
final class WorkshopPresenter
{
    private $definition;
    private ItemVocabularyInterface $vocabulary;
    private const FIELDS = ['group'=>'Item group','index'=>'Item index','level'=>'Level','durability'=>'Durability',
        'skill'=>'Skill','luck'=>'Luck','additional'=>'Additional option','excellent'=>'Excellent options mask',
        'ancient'=>'Ancient option','harmony'=>'Harmony option','option380'=>'380 option','sockets'=>'Sockets'];
    private const TYPES = ['upgrade'=>'Item upgrade','exchange'=>'Item exchange','crafting'=>'Item crafting',
        'recycling'=>'Item recycling','fusion'=>'Item fusion','evolution'=>'Item evolution'];

    public function __construct(?callable $definition=null,?ItemVocabularyInterface $vocabulary=null){
        $this->definition=$definition;
        // The item names come from the vocabulary the presenter was given, so
        // a card never names the market service to read a label.
        $this->vocabulary=$vocabulary??new ItemVocabulary();
    }
    private function definition(int $group,int $index):?array
    {
        return $this->definition===null?null:($this->definition)($group,$index);
    }
    private static function line(string $label,$value,string $tone='normal'):array
    {
        if(is_bool($value))$value=$value?'Yes':'No';
        elseif(is_array($value))$value=implode(', ',$value);
        return ['label'=>$label,'value'=>(string)$value,'tone'=>$tone];
    }
    private function categoryName(int $group):string
    {
        return $this->vocabulary->groups()[$group] ?? ('Group ' . $group);
    }
    private function image(int $group,?int $index):string
    {
        if($index!==null)return MarketService::resolveItemImage($group,$index);
        return ItemImageResolver::deploymentDefault()->resolveCategory($group);
    }
    public function item(array $item,array $extra=[]):array
    {
        unset($item['raw']);$item=ItemFields::normalize($item,511,15,8);
        $details=MarketService::formatItemDetails($item,$this->definition($item['group'],$item['index']));
        $details['serial_hex']=$item['serial']==='0'?'N/A':strtoupper(bin2hex(ItemFields::decimalToBytes($item['serial'],8)));
        $lines=[];
        if(isset($item['durability']))$lines[]=self::line('Durability','['.(int)$item['durability'].' / 255]','normal');
        $lines[]=self::line('Level','+'.$item['level'],'normal');
        if(!empty($item['skill']))$lines[]=self::line('Skill','Weapon skill (Mana: 8)','normal');
        if(!empty($item['luck']))$lines[]=self::line('Luck','Critical damage rate +5%','normal');
        if(!empty($item['additional']))$lines[]=self::line('Additional option','+'.((int)$item['additional']*4),'normal');
        if(!empty($item['ancient']))$lines[]=self::line('Ancient option','5 (Tier '.(int)$item['ancient'].')','normal');
        if(!empty($item['harmony'])){
            $hDesc = !empty($details['harmony_data']['text']) ? ' · '.$details['harmony_data']['text'] : '';
            $lines[]=self::line('Harmony option',(string)$item['harmony'].$hDesc,'option');
        }
        if(!empty($item['option380'])){
            $desc380 = !empty($details['option380_data']) ? implode(', ',$details['option380_data']) : 'PvP Option';
            $lines[]=self::line('380 option',$desc380,'option');
        }
        $sockets = $item['sockets'] ?: array_fill(0,5,255);
        $lines[]=self::line('Sockets',implode(', ',$sockets),'muted');
        foreach($details['options'] as $option)$lines[]=self::line('',$option,'option');
        foreach($details['exc_options'] as $option)$lines[]=self::line('',$option,'excellent');
        $lines[]=self::line('Serial',$item['serial'],'muted');
        if(isset($extra['status']))$lines[]=self::line('Delivery',$this->status((string)$extra['status']),'muted');
        unset($extra['raw'],$extra['raw_item'],$extra['binary'],$extra['binary_hex'],$extra['item']);
        return array_merge($details,$item,$extra,['tooltip'=>$lines]);
    }
    private function ingredient(array $rule,array $recipe):array
    {
        $group=(int)$rule['group'];$index=isset($rule['index'])?(int)$rule['index']:null;
        $definition=$index===null?null:$this->definition($group,$index);
        $name=$definition['name']??($index===null?'Group '.$group.' items '.$rule['min_index'].'–'.$rule['max_index']:'Item '.$group.':'.$index);
        $minLevel=(int)($rule['min_level']??0);$maxLevel=(int)($rule['max_level']??15);$minAdd=(int)($rule['min_additional']??0);
        $failure=$this->failure($rule,$recipe);

        if($index!==null){
            $repItem=[
                'group'=>$group,'index'=>$index,'level'=>$minLevel,'durability'=>255,'serial'=>'0',
                'skill'=>!empty($rule['skill']),'luck'=>!empty($rule['luck']),'additional'=>$minAdd,
                'excellent'=>$rule['excellent']??0,'ancient'=>0,'option380'=>false,'harmony'=>0,
                'sockets'=>array_fill(0,5,255)
            ];
            $card=MarketService::formatItemDetails($repItem,$definition);
        } else {
            $card=['name'=>$name,'full_name'=>$name,'options'=>[],'exc_options'=>[],'harmony_data'=>[],'socket_data'=>[],'option380_data'=>[]];
        }

        $card['image']=$this->image($group,$index);
        $card['image_asset']=ItemImageResolver::deploymentDefault()->asset($group,$index??-1);
        if($index===null)$card['image_asset']=array_replace($card['image_asset'],['url'=>$card['image'],'category_url'=>$card['image'],'source'=>'category']);
        $card['quantity']=$rule['quantity']??1;
        $card['subtitle']='Required ingredient';
        $card['ingredient_id']=$rule['id']??'';
        $card['failure_text']=$failure;
        $card['rule']=$rule;
        $card['quality']=!empty($rule['excellent'])||!empty($rule['excellent_mask'])?'excellent':'normal';

        $lines=[self::line('Category',$this->categoryName($group),'muted')];
        if($index!==null){
            $lines[]=self::line('Item ID',(string)$index,'muted');
        } else {
            $lines[]=self::line('Accepted indices',$rule['min_index'].' to '.$rule['max_index'],'muted');
        }
        if($minLevel>0||$maxLevel<15)$lines[]=self::line('Level restriction','+'.$minLevel.($maxLevel<15?' to +'.$maxLevel:' or higher'),'option');
        if(isset($rule['skill']))$lines[]=self::line('Skill',$rule['skill']?'Required':'Must not have skill','option');
        if(isset($rule['luck']))$lines[]=self::line('Luck',$rule['luck']?'Required':'Must not have luck','option');
        if($minAdd>0)$lines[]=self::line('Additional option','+'.$minAdd.' or higher','option');
        if(isset($rule['excellent']))$lines[]=self::line('Excellent',$rule['excellent']>0?'Configured mask '.$rule['excellent']:'No excellent options allowed','option');
        if(isset($rule['excellent_mask']))$lines[]=self::line('Excellent mask','Includes '.$rule['excellent_mask'],'option');
        if(!empty($rule['bonus_bps']))$lines[]=self::line('Success bonus','+'.($rule['bonus_bps']/100).'%','option');
        $lines[]=self::line('On failure',$failure,'muted');

        $reqs=[];
        if($minLevel>0||$maxLevel<15){
            $reqs[]=['text'=>'Required Level: +'.$minLevel.($maxLevel<15?' to +'.$maxLevel:' or higher'),'type'=>'requirement'];
        }
        if(!empty($rule['skill'])){
            $reqs[]=['text'=>'Skill required','type'=>'requirement'];
        }
        if(!empty($rule['luck'])){
            $reqs[]=['text'=>'Luck required','type'=>'requirement'];
        }
        if($minAdd>0){
            $reqs[]=['text'=>'Required Option: +'.($minAdd*4).' or higher','type'=>'requirement'];
        }
        if(!empty($rule['excellent'])||!empty($rule['excellent_mask'])){
            $reqs[]=['text'=>'Excellent item required','type'=>'requirement'];
        }
        if(!empty($rule['bonus_bps'])){
            $reqs[]=['text'=>'Success Bonus: +'.number_format($rule['bonus_bps']/100,2).'%','type'=>'bonus'];
        }
        $reqs[]=['text'=>'On Failure: '.$failure,'type'=>'failure'];
        $card['requirements']=$reqs;
        $card['tooltip']=$lines;

        return $card;
    }
    private function failure(array $rule,array $recipe):string
    {
        $behavior=$rule['failure_behavior']??$recipe['failure_behavior'];
        if($behavior==='DOWNGRADE_STEP'||($behavior==='DOWNGRADE_RANDOM'&&isset($recipe['restrictions']['downgrade_levels'])))return 'Returned with level reduced by '.($rule['downgrade_levels']??$recipe['restrictions']['downgrade_levels']??1);
        return ['BURN'=>'Consumed','KEEP'=>'Returned unchanged','DOWNGRADE_ZERO'=>'Returned at +0','DOWNGRADE_RANDOM'=>'Returned with a lower level'][$behavior]??'Recipe failure rule';
    }
    private function reward(array $rules,array $ingredients,int $weight,int $total):array
    {
        $extra=['quantity'=>$rules['quantity']??1,'pool'=>$rules['pool']??'default','weight'=>$weight,
            'subtitle'=>'Possible reward','chance'=>$total>0?$weight/$total*100:0.0];
        if(isset($rules['currency'])){
            $amount=$rules['currency']['amount']*$extra['quantity'];$code=$rules['currency']['code'];
            $extra['quantity']=1;
            $card=['name'=>$code,'full_name'=>number_format($amount).' '.$code,'image'=>'','quality'=>'currency','quantity'=>1,
                'tooltip'=>[self::line('Currency',$code),self::line('Amount',$amount)]];
        }elseif(isset($rules['item'])){
            $card=$this->item($rules['item']);
            // Generated properties are ranges, not the fixed defaults on the item template.
            foreach($rules['generation']??[] as $field=>$range){
                foreach($card['tooltip'] as &$line)if($line['label']===(self::FIELDS[$field]??$field))$line['value']=$range['min'].'–'.$range['max'].' (random)';unset($line);
            }
            $card['tooltip']=array_values(array_filter($card['tooltip'],static function(array $line)use($rules):bool{
                if(isset($rules['generation']['excellent'])&&$line['label']===''&&$line['tone']==='excellent')return false;
                if(isset($rules['generation']['additional'])&&$line['label']===''&&strpos($line['value'],'Additional ')===0)return false;
                return true;
            }));
            foreach($card['tooltip'] as &$line)if($line['label']==='Serial')$line['value']='Allocated on crafting';unset($line);
            if(isset($rules['generation']['level'])){
                $card['full_name']=$card['name'].' +'.$rules['generation']['level']['min'].'–'.$rules['generation']['level']['max'];
            }
            if(isset($rules['generation']['excellent'])&&$rules['generation']['excellent']['min']===0){
                $card['full_name']=$card['name'];
                if(isset($rules['generation']['level']))$card['full_name'].=' +'.$rules['generation']['level']['min'].'–'.$rules['generation']['level']['max'];
                elseif(($rules['item']['level']??0)>0)$card['full_name'].=' +'.$rules['item']['level'];
                $card['quality']=!empty($rules['item']['ancient'])?'ancient':'normal';
            }
        }else{
            $source=$ingredients[$rules['source']]??[];$set=$rules['set']??[];
            $group=$set['group']??$source['group']??0;$index=$set['index']??$source['index']??null;
            $definition=$index===null?null:$this->definition($group,$index);
            $name=$definition['name']??'Item from '.$rules['source'];
            $card=['name'=>$name,'full_name'=>$name,'image'=>$this->image($group,$index),'quality'=>'source',
                'tooltip'=>[self::line('Source',$rules['source']),self::line('Stats','Inherited from the selected source item; only the configured changes below apply.','muted')]];
            $card['image_asset']=ItemImageResolver::deploymentDefault()->asset($group,$index??-1);
            if($index===null)$card['image_asset']=array_replace($card['image_asset'],['url'=>$card['image'],'category_url'=>$card['image'],'source'=>'category']);
            foreach($set as $field=>$value)$card['tooltip'][]=self::line('Set '.(self::FIELDS[$field]??$field),$value);
            foreach($rules['increment']??[] as $field=>$value)$card['tooltip'][]=self::line('Increase '.(self::FIELDS[$field]??$field),'+'.$value);
            foreach($rules['add_options']??[] as $field=>$value)$card['tooltip'][]=self::line('Add '.(self::FIELDS[$field]??$field),(is_bool($value)?($value?'Yes':'No'):(string)$value).' (existing options preserved)','option');
            if(isset($rules['merge'])){
                $card['tooltip'][]=self::line('Fusion donors',implode(', ',$rules['merge']['sources']));
                $card['tooltip'][]=self::line('Donor identity',($rules['merge']['same_item']??true)?'Same item type required':'Configured different item types allowed');
                foreach($rules['merge']['fields'] as $field=>$policy)$card['tooltip'][]=self::line('Merge '.(self::FIELDS[$field]??$field),['max'=>'Keep highest value','or'=>'Combine options','compatible'=>'Combine compatible values; conflicting options reject the mix'][$policy]);
            }
        }
        $card=array_merge($card,$extra);
        $card['tooltip'][]=self::line('Reward pool',$extra['pool'],'muted');
        $card['tooltip'][]=self::line('Chance within pool',number_format($extra['chance'],2).'%','muted');
        return $card;
    }
    public function recipe(array $recipe):array
    {
        $ingredients=[];$costs=[];$totals=[];$ingredientCards=[];$rewardCards=[];$info=[];
        foreach($recipe['components'] as $component){$rule=$component['rules'];
            if($component['role']==='INGREDIENT'){
                if(isset($rule['id']))$ingredients[$rule['id']]=$rule;
                $ingredientCards[]=$this->ingredient($rule,$recipe);
            }elseif($component['role']==='CURRENCY')$costs[$rule['code']]=($costs[$rule['code']]??0)+$rule['amount'];
            else $totals[$rule['pool']??'default']=($totals[$rule['pool']??'default']??0)+($component['weight']??1);
        }
        foreach($recipe['components'] as $component)if($component['role']==='REWARD')$rewardCards[]=$this->reward($component['rules'],$ingredients,$component['weight']??1,$totals[$component['rules']['pool']??'default']);
        $restrictions=$recipe['restrictions']??[];
        if(!empty($restrictions['luck_bonus']))$info[]=self::line('Luck bonus','+'.number_format($restrictions['luck_bonus']/100,2).' percentage points when a matched ingredient has luck');
        if(!empty($restrictions['talisman_bonus']))$info[]=self::line('Recipe bonus','+'.number_format($restrictions['talisman_bonus']/100,2).' percentage points');
        if(isset($restrictions['min_level'])||isset($restrictions['max_level']))$info[]=self::line('Character level',($restrictions['min_level']??0).'–'.($restrictions['max_level']??'Any'));
        if(isset($restrictions['classes']))$info[]=self::line('Allowed class IDs',implode(', ',$restrictions['classes']));
        foreach(['account_limit'=>'Account use limit','character_limit'=>'Character use limit'] as $key=>$label)if(!empty($restrictions[$key]))$info[]=self::line($label,$restrictions[$key]);
        return ['id'=>$recipe['id'],'name'=>$recipe['name']??$recipe['code'],'code'=>$recipe['code']??'',
            'type_label'=>self::TYPES[$recipe['restrictions']['workshop_type']??'']??'Workshop recipe',
            'base_rate'=>$recipe['base_success_rate'],'max_rate'=>$recipe['max_success_rate'],
            'costs'=>$costs,'ingredient_cards'=>$ingredientCards,'reward_cards'=>$rewardCards,'info_lines'=>$info];
    }
    private function status(string $status):string
    {
        return ['COMPLETED'=>'Delivery complete','DELIVERED'=>'Delivered to warehouse','DEBITED'=>'Queued for warehouse delivery',
            'PENDING'=>'Queued for warehouse delivery','DEAD_LETTER'=>'Delivery requires administrator review','REFUNDED'=>'Refunded'][$status]??$status;
    }
    public function receipt(array $state):array
    {
        $cards=[];$returns=[];$requiresReview=false;$canRetry=false;
        foreach($state['items']??[] as $row){
            $kind=$row['kind']??'item';$return=$kind==='return';$status=$row['status']??'PENDING';
            $requiresReview=$requiresReview||$status==='DEAD_LETTER';$canRetry=$canRetry||$status==='PENDING';
            $card=$this->item($row['item'],['status'=>$status,'kind'=>$kind,
                'subtitle'=>($return?'Returned ingredient · ':($kind==='reward'?'Crafted item · ':'Item result · ')).$this->status($status)]);
            $cards[]=$card;if($return)$returns[]=$card;
        }
        foreach($state['currencies']??[] as $row){
            $status=$row['status']??'PENDING';$label=$status==='DELIVERED'?'Credited to your configured currency balance':'Queued for currency credit';
            $requiresReview=$requiresReview||$status==='DEAD_LETTER';$canRetry=$canRetry||$status==='PENDING';
            if($status==='DEAD_LETTER')$label='Delivery requires administrator review';
            $cards[]=['name'=>$row['code'],'full_name'=>number_format($row['amount']).' '.$row['code'],'quality'=>'currency','image'=>'',
                'quantity'=>1,'subtitle'=>$label,'tooltip'=>[self::line('Currency',$row['code']),self::line('Amount',$row['amount']),self::line('Delivery',$label,'muted')]];
        }
        return ['result_cards'=>$cards,'failure_cards'=>$returns,'status_label'=>$requiresReview?'Delivery requires administrator review':$this->status($state['status']??'DEBITED'),
            'requires_review'=>$requiresReview,'can_retry'=>$canRetry&&($state['status']??'DEBITED')==='DEBITED',
            'success'=>isset($state['outcome']['success'])?(bool)$state['outcome']['success']:null];
    }
}
