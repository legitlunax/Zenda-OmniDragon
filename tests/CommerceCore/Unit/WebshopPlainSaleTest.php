<?php
declare(strict_types=1);

use ZendaMod\CommerceCore\Admin\GlobalCatalogWorkspace;
use ZendaMod\CommerceCore\Domain\Webshop\SaleConfiguration;

return static function (callable $check, callable $throws): void {
    $reflection = new ReflectionClass(GlobalCatalogWorkspace::class);
    $workspace = $reflection->newInstanceWithoutConstructor();
    $input = $reflection->getMethod('productInput');
    $input->setAccessible(true);
    $source = ['item_group'=>'14','item_index'=>'11','item_level'=>'12',
        'item_excellent'=>'63','min_exc_options'=>'6','max_exc_options'=>'6',
        'allowed_exc_bits'=>[1,2,4,8,16,32], 'allow_luck'=>'1',
        'allow_harmony'=>'1', 'max_sockets'=>'5', 'stack_sizes'=>'[1,10]',
        'is_stackable'=>'1', 'item_durability'=>'10', 'sale_preset'=>'plain_fixed'];
    $plain = $input->invoke($workspace, $source);
    $check($plain['min_level'] === '12' && $plain['max_level'] === '12', 'Admin preset locks both level bounds to the raw sale level');
    $check($plain['max_exc_options'] === 0 && $plain['min_exc_options'] === 0 && $plain['allowed_exc_mask'] === 0 && !isset($plain['allowed_exc_bits']), 'Admin preset clears stale Excellent constraints and selected bits');
    $check(!$plain['allow_luck'] && !$plain['allow_harmony'] && $plain['max_sockets'] === 0 && $plain['item_excellent'] === 0, 'Admin preset clears fixed and optional enhancements');
    $check($plain['stack_sizes'] === '[1,10]' && $plain['is_stackable'] && $plain['item_durability'] === '10', 'Admin preset preserves stack and durability settings');
    $unchanged = $input->invoke($workspace, array_replace($source, ['sale_preset'=>'customizable']));
    $check($unchanged['max_exc_options'] === '6' && $unchanged['allow_luck'], 'Ordinary product saves retain existing customization allowances');
    $throws(static function () use ($input,$workspace,$source): void {
        $input->invoke($workspace, array_replace($source,['sale_preset'=>[]]));
    }, 'Malformed sale preset is rejected', DomainException::class);
    $defaults = SaleConfiguration::defaults(['item_group'=>0,'item_index'=>0,'min_level'=>0,'max_level'=>15,'min_exc_options'=>2,'allowed_exc_mask'=>20]);
    $check($defaults['excellent'] === 20 && $defaults['level'] === 0, 'Required Excellent choices use only allowed bits, not maximum upgrades');
    $draft = $reflection->getMethod('productDraft');
    $draft->setAccessible(true);
    $retained = $draft->invoke($workspace, array_replace($source, [GlobalCatalogWorkspace::actionKey()=>'save_product']));
    $check($retained['sale_preset'] === 'plain_fixed', 'Refused product saves retain the selected sale preset');
    foreach (['consumable','non_excellent','wings'] as $preset) {
        $saved = $input->invoke($workspace, array_replace($source, ['sale_preset'=>$preset, 'item_luck'=>'1', 'allow_luck'=>'1']));
        $check($saved['item_excellent'] === 0 && $saved['allowed_exc_mask'] === 0, 'Preset clears stale Excellent choices: '.$preset);
        $kept = $draft->invoke($workspace, array_replace($source, ['catalog_action'=>'save_product','sale_preset'=>$preset]));
        $check($kept['sale_preset'] === $preset, 'Rejected save keeps the item-family preset: '.$preset);
        if ($preset === 'wings') $check(!$saved['allow_harmony'] && !$saved['allow_ancient'] && !$saved['max_sockets'] && $saved['allow_luck'], 'Conservative wing preset retains Luck but never assumes equipment-only advanced options');
        if ($preset === 'non_excellent') $check($saved['allow_luck'] && $saved['allow_harmony'], 'Non-Excellent does not silently strip independently configured options');
    }
    $items = new \ZendaMod\CommerceCore\Domain\Items\ItemCatalogService(new class {
        public function item(int $group, int $index): ?array { return ['item_group'=>$group,'item_index'=>$index,'max_level'=>15,'max_durability'=>1]; }
    });
    foreach ([10,16,32] as $bytes) {
        $validator = new \ZendaMod\CommerceCore\Domain\Items\ItemCompatibilityValidator($items, ['item_bytes'=>$bytes]);
        foreach ([[14,13,0],[14,11,12],[13,5,0],[0,1,7],[12,0,9]] as $vector) {
            if ($bytes === 10 && $vector[2] > 11) continue;
            $rule = SaleConfiguration::plain(['item_group'=>$vector[0],'item_index'=>$vector[1],'item_level'=>$vector[2],'is_stackable'=>0,'item_durability'=>1]);
            $request = SaleConfiguration::defaults($rule);
            $valid = $validator->validate($request, $rule);
            $check($valid['valid'] && $valid['normalized']['excellent'] === 0 && $valid['normalized']['level'] === $vector[2], 'Plain jewel / box / misc / equipment / wing keeps its raw level in '.$bytes.' bytes');
            if ($bytes !== 32) {
                $codec = $bytes === 10 ? new \ZendaMod\CommerceCore\Domain\Items\Hex10ByteCodec() : new \ZendaMod\CommerceCore\Domain\Items\Hex16ByteCodec();
                $binary = $codec->encode($valid['normalized']);
                $decoded = $codec->decode($binary);
                $check(strlen($binary) === $bytes && $decoded['group'] === $vector[0] && $decoded['index'] === $vector[1] && $decoded['level'] === $vector[2] && $decoded['excellent'] === 0, 'Plain item retains exact identity and level through the writable codec');
            }
            $check(!$validator->validate(array_replace($request,['excellent'=>1]),$rule)['valid'], 'Non-Excellent item rejects forged enhancements in '.$bytes.' bytes');
            $check(!$validator->validate(array_replace($request,['stack_size'=>10]),$rule)['valid'], 'Non-stackable definition rejects forged quantities');
        }
        $rule = SaleConfiguration::plain(['item_group'=>14,'item_index'=>13,'item_level'=>0,'is_stackable'=>1,'stack_sizes'=>'[1,10,20,30]','item_durability'=>10]);
        $request = SaleConfiguration::defaults($rule);
        $check($request['stack_size'] === 10 && $validator->validate($request,$rule)['normalized']['durability'] === 10, 'Configured jewel stack uses the same default in preview and checkout');
        $check(!$validator->validate(array_replace($request,['stack_size'=>255]),$rule)['valid'], 'Unconfigured jewel stack is rejected');
        $rule['item_group'] = 12; $rule['item_index'] = 30; $rule['max_level'] = 2; $rule['stack_sizes'] = '[10,20,30]';
        foreach ([10=>0,20=>1,30=>2] as $quantity=>$level) {
            $valid = $validator->validate(['group'=>12,'index'=>30,'level'=>$level,'stack_size'=>$quantity],$rule);
            $check($valid['valid'] && $valid['normalized']['level'] === $level && $valid['normalized']['durability'] === $quantity, 'Compressed jewel quantity preserves encoded level and durability');
        }
        $rule['max_level'] = 0;
        $check(!$validator->validate(['group'=>12,'index'=>30,'level'=>0,'stack_size'=>30],$rule)['valid'], 'Stack mapping cannot bypass fixed level bounds');
    }
};