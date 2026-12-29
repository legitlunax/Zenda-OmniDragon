<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Domain\Items\ItemFields;
use ZendaMod\CommerceCore\Domain\Recipes\RecipeEngineService;

// Pure recipe definitions and canonical synthetic items; no bootstrap, storage or transport.
return static function(callable $check,callable $throws):void{
    $caps=['max_item_level'=>15,'max_item_index'=>511,'serial_bytes'=>4,
        'supported_options'=>['skill','luck','additional','excellent','ancient','harmony','option380','sockets']];
    $context=['capabilities'=>$caps,'now'=>1792022400];
    $engine=new RecipeEngineService(static function(int $min,int $max):int{return $min;});
    $ingredient=static function(string $id,int $group,int $index,array $extra=[]):array{
        return ['role'=>'INGREDIENT','rules'=>array_replace(['id'=>$id,'group'=>$group,'index'=>$index],$extra)];
    };
    $recipe=static function(string $type,array $components):array{
        return ['code'=>'synthetic_workshop','base_success_rate'=>10000,'max_success_rate'=>10000,
            'failure_behavior'=>'BURN','is_enabled'=>true,'restrictions'=>['workshop_type'=>$type],'components'=>$components];
    };
    $source=ItemFields::normalize(['group'=>0,'index'=>2,'level'=>8,'durability'=>70,'serial'=>'101',
        'skill'=>true,'luck'=>false,'additional'=>3,'excellent'=>2,'ancient'=>5,'harmony'=>8,
        'option380'=>true,'sockets'=>[1,255,2,255,255],'raw'=>'synthetic-original-bytes']);
    $material=ItemFields::normalize(['group'=>14,'index'=>13,'serial'=>'102']);
    $fresh=$source;$fresh['serial']='0';unset($fresh['raw']);

    $upgrade=$recipe('upgrade',[
        $ingredient('equipment',0,2),$ingredient('material',14,13),
        ['role'=>'CURRENCY','rules'=>['code'=>'COINS','amount'=>25]],
        ['role'=>'REWARD','rules'=>['source'=>'equipment','set'=>['luck'=>true,'excellent'=>3],
            'increment'=>['level'=>1,'additional'=>1]]]
    ]);
    $result=$engine->evaluate($upgrade,[$source,$material],['COINS'=>25],$context);
    $expected=array_replace($fresh,['luck'=>true,'excellent'=>3,'level'=>9,'additional'=>4]);
    $check($result['success']&&$result['costs']===['COINS'=>25]&&$result['consumed']===[0,1],
        'An upgrade can require configured coins and materials');
    $check($result['rewards'][0]['item']===$expected&&$result['rewards'][0]['needs_serial']===true,
        'An upgrade changes configured options while preserving every other canonical source stat');
    $check($source['serial']==='101'&&isset($source['raw'])&&$source['level']===8,
        'Source transformation does not mutate caller item data');
    $additive=$upgrade;$additive['components'][3]['rules']['set']=['luck'=>true];$additive['components'][3]['rules']['add_options']=['excellent'=>4];
    $check($engine->evaluate($additive,[$source,$material],['COINS'=>25],$context)['rewards'][0]['item']['excellent']===6,
        'An upgrade can add excellent bits while preserving existing excellent options');

    $replacement=ItemFields::normalize(['group'=>12,'index'=>7,'level'=>4,'durability'=>30,'serial'=>'0']);
    $exchange=$recipe('exchange',[$ingredient('trade',0,2),['role'=>'REWARD','rules'=>['item'=>$replacement]]]);
    $result=$engine->evaluate($exchange,[$source],[],$context);
    $check($result['rewards'][0]['item']===$replacement&&$result['consumed']===[0],
        'An exchange consumes an input and returns its configured replacement');

    $craft=$recipe('crafting',[$ingredient('equipment',0,2),$ingredient('jewel',14,13),
        ['role'=>'CURRENCY','rules'=>['code'=>'ZEN','amount'=>500]],
        ['role'=>'REWARD','rules'=>['item'=>$replacement,'generation'=>['level'=>['min'=>5,'max'=>7]]]]]);
    $result=$engine->evaluate($craft,[$source,$material],['ZEN'=>500],$context);
    $check($result['rewards'][0]['item']['level']===5&&$result['costs']===['ZEN'=>500]&&count($result['consumed'])===2,
        'Chaos-style crafting combines ingredients, currency and an explicitly generated item');

    $recycling=$recipe('recycling',[
        ['role'=>'INGREDIENT','rules'=>['id'=>'scrap','group'=>0,'min_index'=>3,'max_index'=>8,
            'min_level'=>0,'max_level'=>4,'min_additional'=>1,'max_additional'=>2,'excellent_mask'=>2]],
        ['role'=>'REWARD','rules'=>['currency'=>['code'=>'COINS','amount'=>7],'quantity'=>3,'pool'=>'salvage']]
    ]);
    foreach([3,8] as $index){
        $scrap=ItemFields::normalize(['group'=>0,'index'=>$index,'level'=>4,'additional'=>2,'excellent'=>3,'serial'=>'103']);
        $result=$engine->evaluate($recycling,[$scrap],[],$context);
        $check($result['rewards']===[['currency'=>['code'=>'COINS','amount'=>21],'pool'=>'salvage']],
            'Recycling accepts inclusive item ranges and aggregates configured currency quantities');
    }
    foreach([['index'=>2],['index'=>9],['group'=>1],['level'=>5],['additional'=>0],['additional'=>3],['excellent'=>1]] as $change){
        $scrap=ItemFields::normalize(array_replace(['group'=>0,'index'=>5,'level'=>4,'additional'=>2,'excellent'=>3,'serial'=>'103'],$change));
        $throws(static function()use($engine,$recycling,$scrap,$context):void{$engine->evaluate($recycling,[$scrap],[],$context);},
            'Recycling rejects an item outside its configured identity, level or option range');
    }
    $ordinary=$recycling;$ordinary['components'][0]['rules']['excellent']=0;unset($ordinary['components'][0]['rules']['excellent_mask']);
    $valuable=ItemFields::normalize(['group'=>0,'index'=>5,'level'=>4,'additional'=>2,'excellent'=>1,'serial'=>'104']);
    $throws(static function()use($engine,$ordinary,$valuable,$context):void{$engine->evaluate($ordinary,[$valuable],[],$context);},'Recycling can explicitly exclude every excellent item');
    $valuable['excellent']=0;
    $check($engine->evaluate($ordinary,[$valuable],[],$context)['success'],'Exact zero excellent mask accepts ordinary recyclable items');

    $base=ItemFields::normalize(['group'=>0,'index'=>2,'level'=>4,'durability'=>90,'serial'=>'201','additional'=>2,
        'luck'=>true,'excellent'=>2,'ancient'=>0,'harmony'=>5,'raw'=>'synthetic-base']);
    $donor=ItemFields::normalize(['group'=>0,'index'=>2,'level'=>6,'durability'=>80,'serial'=>'202','additional'=>4,
        'skill'=>true,'excellent'=>4,'ancient'=>3,'harmony'=>5,'option380'=>true,'sockets'=>[1,255,4,255,255]]);
    $merge=['sources'=>['donor'],'fields'=>['level'=>'max','durability'=>'max','additional'=>'max','skill'=>'or',
        'luck'=>'or','excellent'=>'or','option380'=>'or','ancient'=>'compatible','harmony'=>'compatible','sockets'=>'compatible']];
    $fusion=$recipe('fusion',[$ingredient('base',0,2,['luck'=>true]),$ingredient('donor',0,2,['luck'=>false]),
        ['role'=>'REWARD','rules'=>['source'=>'base','merge'=>$merge]]]);
    $result=$engine->evaluate($fusion,[$base,$donor],[],$context);
    $fused=array_replace($base,['level'=>6,'additional'=>4,'skill'=>true,'excellent'=>6,'ancient'=>3,'option380'=>true,
        'sockets'=>[1,255,4,255,255],'serial'=>'0']);unset($fused['raw']);
    $check($result['rewards'][0]['item']===$fused&&$result['consumed']===[0,1],
        'Fusion preserves the compatible union of all explicitly configured canonical stats');
    $partial=$fusion;$partial['components'][2]['rules']['merge']['fields']=['excellent'=>'or'];
    $result=$engine->evaluate($partial,[$base,$donor],[],$context);
    $preserved=$base;$preserved['serial']='0';$preserved['excellent']=6;unset($preserved['raw']);
    $check($result['rewards'][0]['item']===$preserved,'Fusion keeps base values for every unconfigured merge field');
    $different=$fusion;$different['components'][1]['rules']['index']=3;
    $different['components'][2]['rules']['merge']['same_item']=false;$other=array_replace($donor,['index'=>3]);
    $check($engine->evaluate($different,[$base,$other],[],$context)['rewards'][0]['item']===$fused,
        'A recipe may explicitly allow a different item as the fusion donor');

    $evolution=$recipe('evolution',[$ingredient('tier',0,2),
        ['role'=>'REWARD','rules'=>['source'=>'tier','set'=>['group'=>1,'index'=>42]]]]);
    $result=$engine->evaluate($evolution,[$source],[],$context);
    $check($result['rewards'][0]['item']===array_replace($fresh,['group'=>1,'index'=>42]),
        'Evolution changes configured item identity and preserves all canonical source options');
    foreach(['upgrade','exchange','crafting','recycling','fusion','evolution'] as $type){
        $label=$recipe($type,[$ingredient('base',0,2),['role'=>'REWARD','rules'=>['source'=>'base']]]);
        $check($engine->evaluate($label,[$source],[],$context)['rewards'][0]['item']===$fresh,
            'Workshop type is descriptive metadata and does not hardcode reward behavior');
    }

    $simple=$recipe('upgrade',[$ingredient('base',0,2),['role'=>'REWARD','rules'=>['source'=>'base']]]);
    $badIngredients=[['id'=>'1base'],['id'=>'base.with.dot'],['id'=>str_repeat('a',31)],['id'=>1],['id'=>null],['excellent'=>null],['max_additional'=>null],['min_index'=>null],
        ['min_index'=>1,'max_index'=>4],['index'=>null],['group'=>16],['max_additional'=>8],
        ['min_additional'=>3,'max_additional'=>2]];
    foreach($badIngredients as $change){
        $bad=$simple;$bad['components'][0]['rules']=array_replace($bad['components'][0]['rules'],$change);
        $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'Invalid workshop ingredient rules fail closed');
    }
    foreach([['min_index'=>1],['max_index'=>4],['min_index'=>5,'max_index'=>4],['min_index'=>1,'max_index'=>512]] as $range){
        $bad=$simple;unset($bad['components'][0]['rules']['index']);$bad['components'][0]['rules']=array_replace($bad['components'][0]['rules'],$range);
        $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'Workshop index ranges require both ordered in-capability endpoints');
    }
    $bad=$simple;$bad['components'][]=$ingredient('base',14,13);
    $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'Ingredient reference identifiers must be unique');
    $bad=$simple;$bad['restrictions']['workshop_type']='arbitrary';
    $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'Unknown workshop labels are rejected');

    $invalidRewards=[[],['source'=>'missing'],['source'=>'base','quantity'=>2],['source'=>'base','item'=>$replacement],
        ['source'=>'base','currency'=>['code'=>'COINS','amount'=>1]],['source'=>'base','generation'=>['level'=>['min'=>1,'max'=>2]]],
        ['source'=>'base','set'=>['serial'=>'1']],['source'=>'base','set'=>['raw'=>'copied bytes']],
        ['source'=>'base','set'=>['not_a_stat'=>1]],['source'=>'base','set'=>['level'=>16]],
        ['source'=>'base','increment'=>['level'=>0]],['source'=>'base','increment'=>['level'=>-1]],
        ['source'=>'base','increment'=>['level'=>16]],['source'=>'base','increment'=>['excellent'=>1]],
        ['source'=>'base','merge'=>['sources'=>['missing'],'fields'=>['level'=>'max']]],
        ['source'=>'base','merge'=>['sources'=>['base'],'fields'=>['level'=>'max']]],
        ['source'=>'base','merge'=>['sources'=>['base'],'same_item'=>'false','fields'=>['level'=>'max']]],
        ['currency'=>['code'=>'coins','amount'=>1]],['currency'=>['code'=>'COINS','amount'=>0]],
        ['currency'=>['code'=>'COINS','amount'=>2000000000],'quantity'=>2],
        ['currency'=>['code'=>'COINS','amount'=>1],'set'=>['level'=>1]],
        ['currency'=>['code'=>'COINS','amount'=>1],'increment'=>['level'=>1]],
        ['currency'=>['code'=>'COINS','amount'=>1],'generation'=>['level'=>['min'=>1,'max'=>1]]],
        ['currency'=>['code'=>'COINS','amount'=>1],'merge'=>['sources'=>['base'],'fields'=>['level'=>'max']]]];
    foreach($invalidRewards as $rule){
        $bad=$simple;$bad['components'][1]['rules']=$rule;
        $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'Invalid workshop output specifications are rejected');
    }
    $bad=$simple;$bad['components'][0]['rules']['quantity']=2;
    $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'An output source must reference exactly one physical ingredient');
    $bad=$fusion;$bad['components'][1]['rules']['quantity']=2;
    $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'A fusion donor must reference exactly one physical ingredient');
    foreach([['sources'=>['donor','donor'],'fields'=>['level'=>'max']],
        ['sources'=>['donor'],'fields'=>['level'=>'or']],['sources'=>['donor'],'fields'=>['serial'=>'max']],
        ['sources'=>['donor'],'fields'=>['excellent'=>'max']]] as $rule){
        $bad=$fusion;$bad['components'][2]['rules']['merge']=$rule;
        $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'Fusion allows only unique donors and the explicit supported field strategies');
    }
    $bad=$simple;$bad['components'][]=['role'=>'REWARD','rules'=>['source'=>'base','pool'=>'second']];
    $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'One physical source cannot be emitted by independent reward pools');
    $bad=$fusion;$bad['components'][]=['role'=>'REWARD','rules'=>['source'=>'donor','pool'=>'second']];
    $throws(static function()use($engine,$bad,$caps):void{$engine->validate($bad,$caps);},'A consumed fusion donor cannot also be emitted by another independent pool');
    $alternatives=$fusion;$alternatives['components'][]=$alternatives['components'][2];
    $check(count($engine->evaluate($alternatives,[$base,$donor],[],$context)['rewards'])===1,
        'Alternative rewards in one pool may refer to the same source and donor without duplication');

    $draws=0;$guard=new RecipeEngineService(static function(int $min,int $max)use(&$draws):int{++$draws;return $min;});
    $rejectBeforeChance=static function(array $definition,array $items,array $evaluationContext,string $label)use($guard,$throws,$check,&$draws):void{
        $before=$draws;
        $throws(static function()use($guard,$definition,$items,$evaluationContext):void{$guard->evaluate($definition,$items,[],$evaluationContext);},$label);
        $check($draws===$before,$label.' before any random draw');
    };
    foreach(['ancient'=>4,'harmony'=>6,'sockets'=>[2,255,4,255,255]] as $field=>$value){
        $conflictingBase=$base;$conflictingBase[$field]=$value;
        $conflicting=$fusion;$conflicting['base_success_rate']=0;
        $rejectBeforeChance($conflicting,[$conflictingBase,$donor],$context,'Incompatible fusion stats reject even a certain failure');
    }
    $sameOnly=$different;unset($sameOnly['components'][2]['rules']['merge']['same_item']);
    $rejectBeforeChance($sameOnly,[$base,$other],$context,'Fusion requires the same group and index unless explicitly relaxed');
    $incremented=$simple;$incremented['components'][1]['rules']['increment']=['level'=>1];
    $rejectBeforeChance($incremented,[array_replace($source,['level'=>15])],$context,'Source level increments cannot exceed emulator bounds');
    $incremented['components'][1]['rules']['increment']=['additional'=>1];
    $rejectBeforeChance($incremented,[array_replace($source,['additional'=>7])],$context,'Source additional increments cannot exceed canonical bounds');
    $incremented['components'][1]['rules']['increment']=['durability'=>1];
    $rejectBeforeChance($incremented,[array_replace($source,['durability'=>255])],$context,'Source durability increments cannot overflow');
    $classicContext=$context;$classicContext['capabilities']['supported_options']=['skill','luck','additional','excellent'];
    $classic=ItemFields::normalize(['group'=>0,'index'=>2,'serial'=>'301']);
    $unsupported=$simple;$unsupported['components'][1]['rules']['set']=['ancient'=>5];
    $rejectBeforeChance($unsupported,[$classic],$classicContext,'Transformed rewards enforce emulator option support');
    $unselected=$simple;$unselected['components'][]=['role'=>'REWARD','rules'=>['source'=>'base','increment'=>['level'=>1]],'weight'=>1];
    $rejectBeforeChance($unselected,[array_replace($source,['level'=>15])],$context,'Every alternative output is validated before selection');

    $legacy=$exchange;unset($legacy['restrictions']['workshop_type'],$legacy['components'][0]['rules']['id']);
    $check($engine->evaluate($legacy,[$source],[],$context)['rewards'][0]['item']===$replacement,
        'Existing unlabelled exact-match item reward recipes remain supported');
    $failed=$upgrade;$failed['base_success_rate']=0;$failed['failure_behavior']='KEEP';
    $result=$engine->evaluate($failed,[$source,$material],['COINS'=>25],$context);
    $check(!$result['success']&&$result['rewards']===[]&&$result['failures'][0]['item']===$source,
        'Workshop output capabilities preserve existing failure and original-serial rules');

    $bound=$recipe('fusion',[$ingredient('base',0,2),$ingredient('donor',0,2),
        ['role'=>'REWARD','rules'=>['source'=>'base','merge'=>['sources'=>['donor'],'fields'=>['excellent'=>'or']]]]]);
    $bindingContext=$context;$bindingContext['ingredient_bindings']=['base'=>1,'donor'=>0];
    $result=$engine->evaluate($bound,[$base,$donor],[],$bindingContext);
    $check($result['rewards'][0]['item']['level']===$donor['level']&&$result['rewards'][0]['item']['durability']===$donor['durability']
        &&$result['rewards'][0]['item']['excellent']===6,'Explicit source selection preserves the chosen main item despite overlapping ingredient rules');
    foreach([['missing'=>0],['base'=>2],['base'=>'1'],['base'=>0,'donor'=>0]] as $bindings){
        $invalidContext=$context;$invalidContext['ingredient_bindings']=$bindings;
        $throws(static function()use($engine,$bound,$base,$donor,$invalidContext):void{$engine->evaluate($bound,[$base,$donor],[],$invalidContext);},'Unverified ingredient-role bindings fail closed');
    }
    $currencyCap=$recycling;$currencyCap['components'][1]['rules']['quantity']=1;$currencyCap['components'][1]['rules']['currency']['amount']=1500000000;
    $currencyCap['components'][]=['role'=>'REWARD','rules'=>['currency'=>['code'=>'COINS','amount'=>1000000000],'pool'=>'another']];
    $throws(static function()use($engine,$currencyCap,$caps):void{$engine->validate($currencyCap,$caps);},'Independent currency reward pools obey a combined safety cap');
    $spaceDraws=0;$plans=[];
    $spaceEngine=new RecipeEngineService(static function(int $min,int $max)use(&$spaceDraws):int{++$spaceDraws;return $min;},null,
        static function(array $plan)use(&$plans):void{$plans[]=$plan;throw new DomainException('Synthetic warehouse capacity rejection.');});
    $throws(static function()use($spaceEngine,$simple,$source,$context):void{$spaceEngine->evaluate($simple,[$source],[],$context);},'Warehouse planning may reject an attempt before chance evaluation');
    $check($spaceDraws===0&&count($plans)===1&&isset($plans[0]['matched'][0],$plans[0]['pools']['default'][0]['planned_item']),
        'Capacity planning receives resolved output alternatives and ingredient matches before any random draw');
};
