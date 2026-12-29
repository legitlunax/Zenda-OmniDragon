<?php
declare(strict_types=1);
use WebEngine\Backend\Commerce\WorkshopPresenter;
use ZendaMod\CommerceCore\Domain\Items\ItemFields;
use ZendaMod\CommerceCore\Contracts\ItemVocabularyInterface;

return static function(callable $check,callable $throws):void{
    // The catalog is a pure lookup double; canonical items and frozen receipts are synthetic.
    $lookups=[];
    $presenter=new WorkshopPresenter(static function(int $group,int $index)use(&$lookups):?array{
        $lookups[]=[$group,$index];
        $names=['0:2'=>'Dragon Blade <synthetic>','1:42'=>'Evolved Blade','12:0'=>'Crafted Wings'];
        $key=$group.':'.$index;
        return isset($names[$key])?['group'=>$group,'index'=>$index,'name'=>$names[$key],'width'=>2,'height'=>3]:null;
    });
    $flatten=static function(array $card):string{
        $rows=[];foreach($card['tooltip'] as $row)$rows[]=$row['label'].': '.$row['value'];return implode(' | ',$rows);
    };
    // A card names the group an item belongs to, and it reads that name from
    // the vocabulary it was given rather than from the market service.
    $named=new WorkshopPresenter(static function(int $group,int $index):?array{return null;},new class implements ItemVocabularyInterface {
        public function groups():array{return [0=>'Deployment Blades',1=>'Deployment Axes'];}
        public function excellentOptions():array{return [];}
        public function excellentOptionMap():array{return [];}
    });
    $namedCard=$named->recipe([
        'id'=>'r1','name'=>'Named recipe','code'=>'named','base_success_rate'=>50,'max_success_rate'=>80,
        'failure_behavior'=>'KEEP',
        'components'=>[
            ['role'=>'INGREDIENT','rules'=>['id'=>'base','group'=>0,'index'=>2,'quantity'=>1,'min_level'=>0,'max_level'=>15]],
        ],
        'restrictions'=>[],
    ]);
    $namedText=$flatten($namedCard['ingredient_cards'][0]);
    $check(strpos($namedText,'Category: Deployment Blades')!==false,'A card names the group from the vocabulary the presenter was given');
    $item=ItemFields::normalize(['group'=>0,'index'=>2,'level'=>9,'durability'=>80,'serial'=>'101',
        'skill'=>true,'luck'=>true,'additional'=>4,'excellent'=>63,'ancient'=>5,'harmony'=>42,'option380'=>true,
        'sockets'=>[1,2,255,4,5],'raw'=>'PRIVATE-PRESENTATION-BYTES']);
    $card=$presenter->item($item,['slot'=>4,'quantity'=>2,'subtitle'=>'Selected ingredient',
        'raw_item'=>['raw'=>'PRIVATE-NESTED-BYTES'],'binary'=>'PRIVATE-BINARY-BYTES','raw'=>'PRIVATE-EXTRA-BYTES']);$text=$flatten($card);
    $check(strpos($card['full_name'],'Dragon Blade <synthetic>')!==false&&strpos($card['full_name'],'+9')!==false,
        'Item cards resolve catalog names and retain the actual item level');
    $check(is_string($card['image'])&&$card['image']!==''&&$card['quantity']===2&&$card['slot']===4,
        'Item cards provide the existing item image and preserve prepared warehouse metadata');
    $check(strpos(json_encode($card),'PRIVATE-')===false&&!array_key_exists('raw',$card)&&!array_key_exists('raw_item',$card)&&!array_key_exists('binary',$card),
        'Presentation cannot expose original binary item data');
    foreach(['level','durability','skill','luck','additional','ancient','harmony','380','socket'] as $field){
        $check(stripos($text,$field)!==false,'Actual item tooltip includes '.$field.' options');
    }
    $check(strpos($text,'80')!==false&&strpos($text,'42')!==false&&strpos($text,'5')!==false,
        'Tooltip values come from the complete canonical item rather than a classic-only formatter');
    $excellent=[];foreach($card['tooltip'] as $row)if($row['tone']==='excellent')$excellent[]=$row['label'].': '.$row['value'];
    $check(count(array_unique($excellent))>=6,'All six excellent bits have readable distinct tooltip options');
    $socketRows=[];foreach($card['tooltip'] as $row)if(stripos($row['label'],'socket')!==false)$socketRows[]=$row;
    $socketText=implode(' | ',array_column($socketRows,'value'));
    $check(count($socketRows)===5||str_replace(' ','',$socketText)==='1,2,255,4,5','All five socket positions remain visible in order, including an empty position');
    foreach($card['tooltip'] as $row)$check(in_array($row['tone'],['normal','option','excellent','muted'],true)&&is_string($row['label'])&&is_string($row['value']),
        'Tooltip rows are prepared plain text with supported presentation tones');
    $check($item['serial']==='101'&&$item['raw']==='PRIVATE-PRESENTATION-BYTES','Formatting does not change the caller item or its original serial');

    $fixed=ItemFields::normalize(['group'=>12,'index'=>0,'level'=>3,'durability'=>55,'serial'=>'0','luck'=>true]);
    $recipe=['id'=>7,'code'=>'synthetic_presentation','name'=>'Synthetic upgrade','base_success_rate'=>6500,'max_success_rate'=>8500,
        'failure_behavior'=>'DOWNGRADE_STEP','is_enabled'=>true,'restrictions'=>['workshop_type'=>'evolution','downgrade_levels'=>2],
        'components'=>[
            ['role'=>'INGREDIENT','rules'=>['id'=>'base','group'=>0,'index'=>2,'quantity'=>1,'min_level'=>0,'max_level'=>15]],
            ['role'=>'INGREDIENT','rules'=>['id'=>'donor','group'=>0,'min_index'=>1,'max_index'=>8,'quantity'=>1,'min_level'=>5,'max_level'=>11,'excellent'=>0]],
            ['role'=>'CURRENCY','rules'=>['code'=>'COINS','amount'=>20]],
            ['role'=>'CURRENCY','rules'=>['code'=>'COINS','amount'=>5]],
            ['role'=>'REWARD','rules'=>['source'=>'base','quantity'=>1,'pool'=>'evolution','set'=>['group'=>1,'index'=>42],
                'increment'=>['level'=>1],'add_options'=>['luck'=>true,'excellent'=>1],
                'merge'=>['sources'=>['donor'],'same_item'=>true,'fields'=>['excellent'=>'or','ancient'=>'compatible']]],'weight'=>3],
            ['role'=>'REWARD','rules'=>['item'=>$fixed,'quantity'=>2,'pool'=>'wings','generation'=>['level'=>['min'=>3,'max'=>5]]],'weight'=>1],
            ['role'=>'REWARD','rules'=>['currency'=>['code'=>'ZEN','amount'=>10],'quantity'=>3,'pool'=>'salvage'],'weight'=>1],
            ['role'=>'REWARD','rules'=>['item'=>$fixed,'quantity'=>1,'pool'=>'evolution'],'weight'=>1]
        ]];
    $before=$recipe;$prepared=$presenter->recipe($recipe);
    $check($prepared['id']===7&&$prepared['name']==='Synthetic upgrade'&&$prepared['base_rate']===6500&&$prepared['max_rate']===8500,
        'Recipe cards retain their identity and display basis-point chance bounds accurately');
    $check($prepared['costs']===['COINS'=>25],'Recipe presentation aggregates repeated currency costs');
    $check(count($prepared['ingredient_cards'])===2&&count($prepared['reward_cards'])===4,'Prepared recipes expose all ingredient and possible reward cards');
    $ingredient=$prepared['ingredient_cards'][0];
    $check($ingredient['ingredient_id']==='base'&&$ingredient['quantity']===1&&strpos($ingredient['failure_text'],'2')!==false,
        'Ingredient cards preserve binding identity and the actual configured failure downgrade');
    $range=$prepared['ingredient_cards'][1];$rangeText=$flatten($range);
    $check(strpos($rangeText,'1')!==false&&strpos($rangeText,'8')!==false&&stripos($rangeText,'excellent')!==false,
        'Range ingredients retain their actual identity bounds and exact non-excellent restriction');
    $source=$prepared['reward_cards'][0];$sourceText=$flatten($source);
    $check(strpos($source['full_name'],'Evolved Blade')!==false,'Evolution preview resolves the configured output identity');
    $check(stripos($sourceText,'inherit')!==false||stripos($sourceText,'preserv')!==false,
        'Inherited reward tooltips describe preserved source stats instead of pretending to know the chosen item');
    $invented=[];foreach($source['tooltip'] as $row)if(in_array(strtolower($row['label']),['level','durability','skill','luck','additional option'],true)&&in_array(strtolower($row['value']),['0','no','false'],true))$invented[]=$row;
    $check($invented===[],'Conditional inherited outputs do not invent zero or absent option values');
    $fixedCard=$prepared['reward_cards'][1];$fixedText=$flatten($fixedCard);
    $check(strpos($fixedCard['full_name'],'Crafted Wings')!==false&&strpos($fixedText,'55')!==false&&stripos($fixedText,'luck')!==false,
        'Explicit item reward cards include the known complete item stats');
    $currencyText=$flatten($prepared['reward_cards'][2]);
    $check(strpos($currencyText.' '.$prepared['reward_cards'][2]['full_name'],'30')!==false&&$prepared['reward_cards'][2]['quantity']===1,
        'Currency reward presentation aggregates quantity once without implying a second multiplier');
    $check(abs($prepared['reward_cards'][0]['chance']-75)<0.001&&abs($prepared['reward_cards'][3]['chance']-25)<0.001,
        'Reward weights are shown within each independent outcome pool');
    $check($recipe===$before,'Preparing a recipe cannot mutate its configured matching or reward rules');
    $generated=$recipe;$generated['components'][5]['rules']['item']['excellent']=1;$generated['components'][5]['rules']['item']['additional']=1;
    $generated['components'][5]['rules']['generation']=['excellent'=>['min'=>0,'max'=>63],'additional'=>['min'=>0,'max'=>7]];
    $generatedCard=$presenter->recipe($generated)['reward_cards'][1];$staticOptions=[];
    foreach($generatedCard['tooltip'] as $row)if($row['label']===''&&($row['tone']==='excellent'||strpos($row['value'],'Additional ')===0))$staticOptions[]=$row;
    $check($staticOptions===[]&&strpos($flatten($generatedCard),'random')!==false,
        'Generated options describe random bounds without promising template default option effects');
    $check(strpos($generatedCard['full_name'],'Excellent ')!==0,
        'A generated reward that may roll no excellent options does not promise an Excellent item title');

    $frozenItem=array_replace($item,['level'=>10,'durability'=>100,'serial'=>'1001']);unset($frozenItem['raw']);
    $frozen=['id'=>31,'status'=>'DEBITED','outcome'=>['success'=>true,'effective_rate'=>7000,'roll'=>100],
        'items'=>[['kind'=>'reward','status'=>'DELIVERED','item'=>$frozenItem],['kind'=>'return','status'=>'PENDING','item'=>array_replace($frozenItem,['level'=>4])]],
        'currencies'=>[['code'=>'COINS','amount'=>55,'status'=>'DELIVERED']]];
    $receipt=$presenter->receipt($frozen);$receiptText=json_encode($receipt);$frozenBefore=$frozen;
    $check($receipt['success']===true&&count($receipt['result_cards'])===3,'Frozen receipt presentation includes actual item outputs, returned items and currency outputs');
    $check(strpos($receiptText,'+10')!==false&&strpos($receiptText,'+4')!==false&&strpos($receiptText,'55')!==false,
        'Results use frozen outcome values rather than the current recipe or warehouse item');
    $check(strpos($receiptText,'PRIVATE-')===false&&$frozen===$frozenBefore,'Rendering a receipt neither exposes raw bytes nor changes its frozen data');
    $check(stripos($receipt['result_cards'][2]['subtitle'],'warehouse')===false,'Currency receipts describe credited balances rather than an item placed in warehouse');
    $check($receipt['can_retry']===true&&$receipt['requires_review']===false&&stripos($receipt['result_cards'][0]['subtitle'],'Delivered')!==false&&stripos($receipt['result_cards'][1]['subtitle'],'Queued')!==false,
        'A partially delivered receipt preserves each card status and allows pending delivery retries');
    $dead=$frozen;$dead['items'][1]['status']='DEAD_LETTER';$deadReceipt=$presenter->receipt($dead);
    $check($deadReceipt['requires_review']===true&&$deadReceipt['can_retry']===false&&stripos($deadReceipt['status_label'],'administrator review')!==false,
        'A receipt with only delivered or terminal failed rows requires review without advertising an ineffective retry');
    $dead['currencies'][0]['status']='PENDING';$mixed=$presenter->receipt($dead);
    $check($mixed['requires_review']===true&&$mixed['can_retry']===true&&stripos($mixed['result_cards'][2]['subtitle'],'Queued')!==false,
        'A terminal item and separate pending currency retain review and retry status independently');
    $failure=['id'=>32,'status'=>'COMPLETED','outcome'=>['success'=>false],'items'=>[],'currencies'=>[]];
    $check($presenter->receipt($failure)['success']===false&&$presenter->receipt($failure)['result_cards']===[],
        'A failed burn result does not fabricate output items');
};
