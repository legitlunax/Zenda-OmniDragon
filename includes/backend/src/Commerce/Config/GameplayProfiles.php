<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Config;

use WebEngine\Backend\Commerce\Admin\WebshopWorkspace;
use WebEngine\Backend\Commerce\Domain\Recipes\Templates\Season6Templates;

/** Curated private-server economy starting points, not emulator/codec presets. */
final class GameplayProfiles
{
    public const ERAS = [
        '97d'=>['label'=>'97d · Classic progression','level'=>11,'ancient'=>false,'harmony'=>false,'sockets'=>false,'tier'=>0],
        '99b'=>['label'=>'99b · Expanded classic','level'=>13,'ancient'=>true,'harmony'=>false,'sockets'=>false,'tier'=>1],
        's1'=>['label'=>'Season 1 · Reset economy','level'=>13,'ancient'=>true,'harmony'=>false,'sockets'=>false,'tier'=>1],
        's2'=>['label'=>'Season 2 · Siege economy','level'=>13,'ancient'=>true,'harmony'=>true,'sockets'=>false,'tier'=>2],
        's3'=>['label'=>'Season 3 · Wing progression','level'=>13,'ancient'=>true,'harmony'=>true,'sockets'=>false,'tier'=>3],
        's4'=>['label'=>'Season 4 · Socket progression','level'=>15,'ancient'=>true,'harmony'=>true,'sockets'=>true,'tier'=>4],
        's6'=>['label'=>'Season 6 · Mature trade economy','level'=>15,'ancient'=>true,'harmony'=>true,'sockets'=>true,'tier'=>6],
    ];
    public const COMPLEXITIES = [
        'normal'=>['label'=>'Normal','description'=>'Chaos-style crafting, wings, pets and jewel-funded level upgrades. Progression and jewel sinks; no custom exchanges or fusion.','rate'=>6000,'cost'=>1000000],
        'low'=>['label'=>'Low Custom','description'=>'Normal plus a guaranteed Bless-to-Soul exchange. Convenience without generating free gear; moderate upgrade chances.','rate'=>7000,'cost'=>1500000],
        'mid'=>['label'=>'Mid Custom','description'=>'Low Custom plus +4–+8 equipment recycling into Soul jewels. Higher upgrade chances, higher Zen costs and one-level downgrade on failed equipment upgrades.','rate'=>8000,'cost'=>2500000],
        'high'=>['label'=>'High Custom','description'=>'Mid Custom plus same-item fusion that combines Excellent options and keeps the best level/additional stats. Strong Zen and jewel sinks; 85% upgrades, 60% fusion.','rate'=>8500,'cost'=>5000000],
    ];
    public static function era($id): array
    {
        if (!is_string($id) || !isset(self::ERAS[$id])) throw new \DomainException('Choose an available MU gameplay profile.');
        return self::ERAS[$id];
    }
    public static function webshop($id, array $input, array $caps): array
    {
        $era = self::era($id);
        $max = min(15, (int)($caps['max_item_level'] ?? $caps['max_level'] ?? 0));
        $level = WebshopWorkspace::integer($input['profile_level'] ?? null, 'Profile item level', 0, $max);
        $options = $caps['supported_options'] ?? $caps['options'] ?? [];
        $next = WebshopSettings::defaults();
        // Activation, branding, currency ownership and vault policy are not profile-owned.
        foreach (['active','usercp_active','shop_title','shop_banner_text','delivery_vault_mode','require_offline','disconnect_grace_seconds'] as $key) unset($next[$key]);
        // Older callers which omit pricing must not reset the saved defaults.
        unset($next['maker_base_price'],$next['maker_currency_code']);
        if(array_key_exists('profile_base_price',$input))$next['maker_base_price']=(string)WebshopWorkspace::integer($input['profile_base_price'],'Average base price',1,2000000000);
        $next['maker_max_level'] = (string)$level;
        $next['maker_max_exc'] = (string)WebshopWorkspace::integer($input['profile_exc'] ?? null, 'Excellent option count', 0, 6);
        $next['maker_max_additional'] = (string)WebshopWorkspace::integer($input['profile_additional'] ?? null, 'Additional option', 0, 28);
        if ((int)$next['maker_max_additional'] % 4 !== 0) throw new \DomainException('Additional option must use steps of 4.');
        if ((int)$next['maker_max_additional'] && !in_array('additional', $options, true)) throw new \DomainException('Your adapter does not support additional options.');
        foreach (['skill','luck','ancient','harmony','option380'] as $option) {
            $value = WebshopWorkspace::boolean($input['profile_'.$option] ?? '0', $option);
            if ($value && !in_array($option, $options, true)) throw new \DomainException('Your adapter does not support '.$option.'.');
            $next['maker_allow_'.$option] = $value ? '1' : '0';
        }
        $sockets = WebshopWorkspace::integer($input['profile_sockets'] ?? null, 'Socket count', 0, 5);
        if ($sockets && !in_array('sockets', $options, true)) throw new \DomainException('Your adapter does not support sockets.');
        if ((int)$next['maker_max_exc'] && !in_array('excellent', $options, true)) throw new \DomainException('Your adapter does not support Excellent options.');
        $next['maker_max_sockets'] = (string)$sockets;
        // Relative option weights, not real-money prices. Listings retain their base prices.
        $weight = $era['tier'] < 2 ? 150 : ($era['tier'] < 4 ? 125 : 100);
        foreach (WebshopSettings::NUMERIC as $key=>$bounds) {
            if (strpos($key, 'maker_pricing_') === 0) $next[$key] = (string)(int)round((int)$next[$key] * $weight / 100);
        }
        $next['max_orders_per_hour'] = $era['tier'] < 2 ? '10' : '20';
        $next['global_discount_percent'] = '0';
        $next['discount_announcement'] = '';
        return $next;
    }
    public static function workshop($id, $complexity, array $caps): array
    {
        $era = self::era($id);
        if (!is_string($complexity) || !isset(self::COMPLEXITIES[$complexity])) throw new \DomainException('Choose a Workshop complexity.');
        $style = self::COMPLEXITIES[$complexity];
        if ($era['tier'] >= 2 && (int)($caps['max_item_index'] ?? 0) < 64) throw new \DomainException('This Workshop season requires an extended item-index adapter. Choose 97d, 99b or S1 for classic item formats.');
        $ceiling = min($era['level'], (int)($caps['max_item_level'] ?? $caps['max_level'] ?? 0));
        if ($ceiling < 11) throw new \DomainException('The adapter must support at least +11 items.');
        $recipes = [];
        $templates = Season6Templates::all();
        $keys = ['s6_chaos_weapon','s6_wings_1','s6_dinorant','s6_fruit'];
        if ($era['tier'] >= 1) $keys[] = 's6_wings_2';
        if ($era['tier'] >= 2) $keys = array_merge($keys, ['s6_fenrir_step1','s6_fenrir_step2','s6_fenrir_step3']);
        if ($era['tier'] >= 3) $keys = array_merge($keys, ['s6_wings_3_feather','s6_wings_3']);
        foreach ($keys as $key) {
            $recipe = $templates[$key];
            $recipe['code'] = 'cfgp_'.substr($key,3);
            $recipe['is_official'] = false;
            $recipe['description'] = 'Curated '.$id.' / '.$style['label'].' profile. '.$recipe['description'];
            foreach ($recipe['components'] as &$component) {
                if (isset($component['rules']['max_level'])) $component['rules']['max_level'] = min($ceiling, $component['rules']['max_level']);
            }
            unset($component);
            $recipes[] = $recipe;
        }
        $ingredient = static function(string $name, int $group, int $index, int $quantity = 1): array {
            return ['role'=>'INGREDIENT','rules'=>['id'=>$name,'group'=>$group,'index'=>$index,'quantity'=>$quantity,'failure_behavior'=>'BURN']];
        };
        $make = static function(string $code, string $name, string $type, array $components, int $rate, string $failure = 'BURN'): array {
            return ['code'=>'cfgp_'.$code,'name'=>$name,'description'=>'Curated gameplay profile; review before activation.','category'=>'custom_examples','is_official'=>false,
                'base_success_rate'=>$rate,'max_success_rate'=>$rate,'failure_behavior'=>$failure,'is_enabled'=>true,
                'restrictions'=>['workshop_type'=>$type,'allow_extra_ingredients'=>false], 'components'=>$components];
        };
        for ($group=0; $group<=11; ++$group) {
            for ($level=9; $level<$ceiling; ++$level) {
                $step = $level-8;
                $equipment = ['role'=>'INGREDIENT','rules'=>['id'=>'equipment','group'=>$group,'min_index'=>0,'max_index'=>(int)($caps['max_item_index'] ?? 31),'min_level'=>$level,'max_level'=>$level,'quantity'=>1,'failure_behavior'=>in_array($complexity,['mid','high'],true)?'DOWNGRADE_STEP':'DOWNGRADE_ZERO']];
                $recipe = $make('upgrade_'.$group.'_'.$level, 'Equipment group '.$group.' +'.$level.' → +'.($level+1), 'upgrade', [
                    $equipment,$ingredient('bless',14,13,$step),$ingredient('soul',14,14,$step),$ingredient('chaos',12,15),
                    ['role'=>'CURRENCY','rules'=>['code'=>'ZEN','amount'=>$style['cost']*$step]],
                    ['role'=>'REWARD','rules'=>['source'=>'equipment','increment'=>['level'=>1]]],
                ], max(3000, $style['rate']-($step-1)*500));
                if (in_array($complexity,['mid','high'],true)) $recipe['restrictions']['downgrade_levels'] = 1;
                $recipes[] = $recipe;
            }
        }
        if ($complexity !== 'normal') $recipes[] = $make('exchange_soul','Jewel exchange · 2 Bless → 1 Soul','exchange',[
            $ingredient('bless',14,13,2),['role'=>'CURRENCY','rules'=>['code'=>'ZEN','amount'=>$style['cost']]],
            ['role'=>'REWARD','rules'=>['item'=>['group'=>14,'index'=>14,'durability'=>1]]],
        ],10000);
        if (in_array($complexity,['mid','high'],true)) {
            for ($group=0;$group<=11;++$group) $recipes[] = $make('recycle_'.$group,'Recycle group '.$group.' +4–+8 → Soul','recycling',[
                ['role'=>'INGREDIENT','rules'=>['id'=>'scrap','group'=>$group,'min_index'=>0,'max_index'=>(int)($caps['max_item_index']??31),'min_level'=>4,'max_level'=>8,'quantity'=>1]],
                ['role'=>'CURRENCY','rules'=>['code'=>'ZEN','amount'=>$style['cost']]],
                ['role'=>'REWARD','rules'=>['item'=>['group'=>14,'index'=>14,'durability'=>1]]],
            ],10000);
        }
        if ($complexity === 'high') {
            for ($group=0;$group<=11;++$group) {
                $base = ['group'=>$group,'min_index'=>0,'max_index'=>(int)($caps['max_item_index']??31),'min_level'=>0,'max_level'=>$ceiling,'quantity'=>1,'failure_behavior'=>'KEEP'];
                $recipes[] = $make('fusion_'.$group,'Same-item fusion · group '.$group,'fusion',[
                    ['role'=>'INGREDIENT','rules'=>['id'=>'equipment']+$base],['role'=>'INGREDIENT','rules'=>['id'=>'donor']+$base],
                    $ingredient('chaos',12,15,3),['role'=>'CURRENCY','rules'=>['code'=>'ZEN','amount'=>$style['cost']*10]],
                    ['role'=>'REWARD','rules'=>['source'=>'equipment','merge'=>['sources'=>['donor'],'same_item'=>true,'fields'=>['level'=>'max','additional'=>'max','excellent'=>'or']]]],
                ],6000);
            }
        }
        return $recipes;
    }
}