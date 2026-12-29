<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Domain\Recipes\RecipeEngineService;
use ZendaMod\CommerceCore\Domain\Items\ItemFields;

return static function(callable $check,callable $throws):void{
    $item=ItemFields::normalize(['group'=>12,'index'=>15,'level'=>11,'durability'=>1,'serial'=>'1','luck'=>true],31,11);
    $reward=ItemFields::normalize(['group'=>12,'index'=>0,'level'=>11,'durability'=>10,'serial'=>'0'],31,11);
    $caps=['max_item_level'=>11,'max_item_index'=>31,'serial_bytes'=>4,'supported_options'=>['skill','luck','additional','excellent']];
    $recipe=['code'=>'synthetic','base_success_rate'=>4000,'max_success_rate'=>8000,'failure_behavior'=>'BURN','is_enabled'=>true,
        'restrictions'=>['luck_bonus'=>1000,'talisman_bonus'=>500], 'components'=>[
            ['role'=>'INGREDIENT','rules'=>['group'=>12,'index'=>15,'quantity'=>1,'min_level'=>10,'max_level'=>11,'bonus_bps'=>500]],
            ['role'=>'CURRENCY','rules'=>['code'=>'ZEN','amount'=>100]],
            ['role'=>'CURRENCY','rules_json'=>'{"code":"ZEN","amount":50}'],
            ['role'=>'REWARD','rules'=>['item'=>$reward,'quantity'=>1,'pool'=>'wings'],'weight'=>1],
            ['role'=>'REWARD','rules'=>['item'=>array_replace($reward,['index'=>1]),'quantity'=>1,'pool'=>'wings'],'weight'=>3],
            ['role'=>'REWARD','rules'=>['item'=>array_replace($reward,['group'=>14,'index'=>13]),'quantity'=>2,'pool'=>'jewels'],'weight'=>1]
        ]];
    $engine=new RecipeEngineService(static function(int $min,int $max):int{return $min;});
    $context=['capabilities'=>$caps,'now'=>1792022400,'class'=>0,'character_level'=>100,'account_uses'=>0,'character_uses'=>0];
    $result=$engine->evaluate($recipe,[$item],['ZEN'=>150],$context);
    $check($result['success']&&$result['effective_rate']===6000&&$result['roll']===1,'Basis-point chance combines configured item/luck/talisman bonuses');
    $check($result['costs']===['ZEN'=>150]&&$result['consumed']===[0],'Multi-component currency costs aggregate and ingredients consume once');
    $check(count($result['rewards'])===3&&$result['rewards'][0]['item']['index']===0&&$result['rewards'][0]['needs_serial'],'Each reward pool independently yields weighted fresh-serial rewards');
    foreach($result['rewards'] as $row)$check($row['item']['serial']==='0','Pure evaluator cannot reuse a GameServer serial');
    $last=new RecipeEngineService(static function(int $min,int $max):int{return $max;});
    $certain=$recipe;$certain['base_success_rate']=10000;$certain['max_success_rate']=10000;
    $result=$last->evaluate($certain,[$item],['ZEN'=>150],$context);
    $check($result['success']&&$result['roll']===10000&&$result['rewards'][0]['item']['index']===1,'Inclusive probability and weighted reward upper boundaries');
    $never=$recipe;$never['base_success_rate']=0;$never['restrictions']=[];$never['components'][0]['rules']['bonus_bps']=0;
    $check(!$engine->evaluate($never,[$item],['ZEN'=>150],$context)['success'],'Zero basis points never succeeds');
    $capped=$recipe;$capped['max_success_rate']=5000;$check($engine->evaluate($capped,[$item],['ZEN'=>150],$context)['effective_rate']===5000,'Effective probability is capped');
    foreach(['BURN','DOWNGRADE_ZERO','DOWNGRADE_RANDOM','KEEP'] as $behavior){
        $failure=$never;$failure['failure_behavior']=$behavior;$outcome=$last->evaluate($failure,[$item],['ZEN'=>150],$context);$planned=$outcome['failures'][0];
        $check($planned['behavior']===$behavior&&!$outcome['success']&&$outcome['rewards']===[],'Failure behavior yields no success reward');
        if($behavior==='BURN')$check($planned['item']===null,'Burn removes ingredient');
        elseif($behavior==='DOWNGRADE_ZERO')$check($planned['item']['level']===0&&$planned['item']['serial']==='1','Downgrade zero preserves original serial');
        elseif($behavior==='DOWNGRADE_RANDOM')$check($planned['item']['level']===10&&$planned['item']['serial']==='1','Random downgrade excludes unchanged level');
        else $check($planned['item']===$item,'Keep preserves complete ingredient');
    }
    $stepFail=$never;$stepFail['failure_behavior']='DOWNGRADE_STEP';$stepFail['restrictions']=['downgrade_levels'=>2];
    $outcome=$last->evaluate($stepFail,[$item],['ZEN'=>150],$context);$planned=$outcome['failures'][0];
    $check($planned['item']['level']===9&&$planned['item']['serial']==='1','Downgrade step drops configured amount safely');
    $override=$never;$override['components'][0]['rules']['failure_behavior']='KEEP';$check($last->evaluate($override,[$item],['ZEN'=>150],$context)['failures'][0]['behavior']==='KEEP','Per-ingredient failure override');
    foreach([['ZEN'=>149],['ZEN'=>'150'],[]] as $balances)$throws(static function()use($engine,$recipe,$item,$balances,$context):void{$engine->evaluate($recipe,[$item],$balances,$context);},'Insufficient or unverified currencies fail before chance evaluation');
    foreach([[],[array_replace($item,['level'=>9])],[array_replace($item,['group'=>14])],[$item,$item]] as $ingredients)$throws(static function()use($engine,$recipe,$ingredients,$context):void{$engine->evaluate($recipe,$ingredients,['ZEN'=>150],$context);},'Missing/mismatched/duplicate ingredients rejected');
    $extra=array_replace($item,['serial'=>'2','group'=>14]);$throws(static function()use($engine,$recipe,$item,$extra,$context):void{$engine->evaluate($recipe,[$item,$extra],['ZEN'=>150],$context);},'Unexpected ingredients are not accidentally burned');
    $allow=$recipe;$allow['restrictions']['allow_extra_ingredients']=true;$check($engine->evaluate($allow,[$item,$extra],['ZEN'=>150],$context)['consumed']===[0],'Explicitly allowed extra items are preserved');
    $limits=$recipe;$limits['restrictions']=['classes'=>[0,1],'account_limit'=>2,'character_limit'=>3,'min_level'=>90,'max_level'=>110];
    $check($engine->evaluate($limits,[$item],['ZEN'=>150],$context)['success'],'Verified class/level/account/character usage restrictions');
    foreach(['class'=>16,'character_level'=>89,'account_uses'=>2,'character_uses'=>3] as $key=>$value){$bad=$context;$bad[$key]=$value;$throws(static function()use($engine,$limits,$item,$bad):void{$engine->evaluate($limits,[$item],['ZEN'=>150],$bad);},'Restriction bounds reject invalid character state');}
    $missing=$context;unset($missing['account_uses']);$throws(static function()use($engine,$limits,$item,$missing):void{$engine->evaluate($limits,[$item],['ZEN'=>150],$missing);},'Unavailable usage ledger cannot bypass a limit');
    $window=$recipe;$window['active_from']='2026-10-15T00:00:00Z';$window['active_until']='2026-10-16 00:00:00';$during=$context;$during['now']=strtotime('2026-10-15T12:00:00Z');
    $check($engine->evaluate($window,[$item],['ZEN'=>150],$during)['success'],'Absolute UTC active window');
    foreach(['2026-10-14T23:59:59Z','2026-10-16T00:00:00Z'] as $time){$outside=$during;$outside['now']=strtotime($time);$throws(static function()use($engine,$window,$item,$outside):void{$engine->evaluate($window,[$item],['ZEN'=>150],$outside);},'Outside or end-exclusive recipe window rejected');}
    foreach(['is_enabled'=>false,'base_success_rate'=>10001,'max_success_rate'=>3999,'failure_behavior'=>'UNKNOWN','active_from'=>'tomorrow','active_until'=>'2026-02-30 00:00:00'] as $key=>$value){$bad=$recipe;$bad[$key]=$value;$throws(static function()use($engine,$bad,$item,$context):void{$engine->evaluate($bad,[$item],['ZEN'=>150],$context);},'Invalid recipe controls fail closed');}
    $unsupported=$recipe;$unsupported['components'][3]['rules']['item']['level']=12;$throws(static function()use($engine,$unsupported,$caps):void{$engine->validate($unsupported,$caps);},'Classic upgrade rewards above+11 rejected');
    $unsupported=$recipe;$unsupported['components'][3]['rules']['item']['ancient']=5;$throws(static function()use($engine,$unsupported,$caps):void{$engine->validate($unsupported,$caps);},'Emulator option capability enforced for rewards');
    $serialReuse=$recipe;$serialReuse['components'][3]['rules']['item']['serial']='1';$throws(static function()use($engine,$serialReuse,$caps):void{$engine->validate($serialReuse,$caps);},'Configured reward serial reuse rejected');
    $generated=$recipe;$generated['components'][3]['rules']['generation']=['level'=>['min'=>9,'max'=>11],'additional'=>['min'=>1,'max'=>7]];$check($engine->evaluate($generated,[$item],['ZEN'=>150],$context)['rewards'][0]['item']['level']===9,'Configured generation ranges use injected CSPRNG bounds');
    $generated['components'][3]['rules']['generation']['level']['max']=12;$throws(static function()use($engine,$generated,$caps):void{$engine->validate($generated,$caps);},'Generated options cannot exceed classic emulator bounds');
    $malformed=$recipe;$malformed['components'][0]['rules']['unknown_match']=1;$throws(static function()use($engine,$malformed,$caps):void{$engine->validate($malformed,$caps);},'Unknown ingredient rules cannot silently weaken validation');
    $overflow=$recipe;$overflow['components'][1]['rules']['amount']=2000000000;$throws(static function()use($engine,$overflow,$item,$context):void{$engine->evaluate($overflow,[$item],['ZEN'=>2000000000],$context);},'Multi-component aggregate Zen overflow rejected');
    $badRandom=new RecipeEngineService(static function(int $min,int $max):int{return $max+1;});$throws(static function()use($badRandom,$recipe,$item,$context):void{$badRandom->evaluate($recipe,[$item],['ZEN'=>150],$context);},'Out-of-bounds randomness cannot bias an outcome');

    $matching=$recipe;$matching['restrictions']=[];$matching['components']=[
        ['role'=>'INGREDIENT','rules'=>['group'=>12,'index'=>15,'min_level'=>0,'max_level'=>8]],
        ['role'=>'INGREDIENT','rules'=>['group'=>12,'index'=>15,'min_level'=>5,'max_level'=>11]],
        ['role'=>'INGREDIENT','rules'=>['group'=>12,'index'=>15,'min_level'=>8,'max_level'=>11]],
        ['role'=>'REWARD','rules'=>['item'=>$reward]]
    ];
    $ingredients=[array_replace($item,['level'=>8,'serial'=>'8']),array_replace($item,['level'=>0,'serial'=>'9']),array_replace($item,['level'=>11,'serial'=>'10'])];
    $check($engine->evaluate($matching,$ingredients,[],$context)['consumed']===[0,1,2],'Maximum matching handles overlapping ingredient ranges without false rejection');
    $matching['components'][0]['rules']['quantity']=241;$throws(static function()use($engine,$matching,$caps):void{$engine->validate($matching,$caps);},'Physical ingredient quantities remain bounded');
    $tooManyRewards=$recipe;$tooManyRewards['components'][3]['rules']['quantity']=100;$throws(static function()use($engine,$tooManyRewards,$caps):void{$engine->validate($tooManyRewards,$caps);},'Combined reward pools remain within100 deliveries');
};
