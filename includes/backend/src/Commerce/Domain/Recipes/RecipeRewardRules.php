<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Recipes;

use WebEngine\Backend\Commerce\Domain\Items\ItemValidator;

/** Declarative outputs shared by every Workshop recipe category. */
final class RecipeRewardRules
{
    private const POLICIES = ['level'=>'max','durability'=>'max','additional'=>'max','skill'=>'or','luck'=>'or',
        'excellent'=>'or','option380'=>'or','ancient'=>'compatible','harmony'=>'compatible','sockets'=>'compatible'];

    private static function integer($value, int $min, int $max): int
    {
        if (is_string($value) && preg_match('/^(0|[1-9][0-9]{0,9})$/D', $value)) $value = (int)$value;
        if (!is_int($value) || $value < $min || $value > $max) throw new \DomainException('An output value exceeds its permitted bounds.');
        return $value;
    }

    public static function identifier($value): string
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,29}$/D', $value)) throw new \DomainException('Use a valid, stable ingredient ID.');
        return $value;
    }

    public static function validate(array $rules, array $caps): array
    {
        if (array_diff(array_keys($rules), ['item','source','currency','quantity','pool','generation','set','increment','add_options','merge'])) throw new \DomainException('Unsupported recipe output rule.');
        $modes = array_intersect(['item','source','currency'], array_keys($rules));
        if (count($modes) !== 1) throw new \DomainException('Choose exactly one output: a new item, an ingredient, or currency.');
        $mode = reset($modes);
        $rules['quantity'] = self::integer($rules['quantity'] ?? 1, 1, 100);
        $rules['pool'] = $rules['pool'] ?? 'default';
        if (!is_string($rules['pool']) || !preg_match('/^[A-Za-z0-9_]{1,30}$/D', $rules['pool'])) throw new \DomainException('Invalid recipe reward pool.');
        if ($mode === 'currency') {
            if (array_intersect(['set','increment','add_options','merge','generation'], array_keys($rules))) throw new \DomainException('Currency rewards cannot transform item options.');
            $currency = $rules['currency'];
            if (!is_array($currency) || array_diff(array_keys($currency), ['code','amount']) || !is_string($currency['code'] ?? null)
                || !preg_match('/^[A-Z][A-Z0-9_]{0,19}$/D', $currency['code'])) throw new \DomainException('Invalid recipe reward currency.');
            $currency['amount'] = self::integer($currency['amount'] ?? null, 1, 2000000000);
            if ($currency['amount'] > intdiv(2000000000, $rules['quantity'])) throw new \DomainException('A recipe currency reward exceeds its safety cap.');
            $rules['currency'] = $currency;
            return $rules;
        }
        if ($mode === 'item') {
            if (array_intersect(['set','increment','add_options','merge'], array_keys($rules)) || !is_array($rules['item'])) throw new \DomainException('Only ingredient outputs can inherit or merge options.');
            $rules['item'] = ItemValidator::validate($rules['item'], $caps);
            if ($rules['item']['serial'] !== '0') throw new \DomainException('Recipe rewards must allocate a fresh serial during delivery.');
            unset($rules['item']['raw']);
            $generation = $rules['generation'] ?? [];
            if (!is_array($generation)) throw new \DomainException('Invalid reward option generation.');
            $bounds = ['level'=>(int)($caps['max_item_level'] ?? 15),'durability'=>255,'additional'=>7,'excellent'=>63];
            foreach ($generation as $field => $range) {
                if (!isset($bounds[$field]) || !is_array($range) || array_diff(array_keys($range), ['min','max'])) throw new \DomainException('Unsupported generated item option.');
                $min = self::integer($range['min'] ?? null, 0, $bounds[$field]);
                $max = self::integer($range['max'] ?? null, 0, $bounds[$field]);
                if ($min > $max) throw new \DomainException('Invalid generated option range.');
                $generation[$field] = ['min'=>$min,'max'=>$max];
                ItemValidator::validate(array_replace($rules['item'], [$field=>$max]), $caps);
            }
            $rules['generation'] = $generation;
            return $rules;
        }
        $rules['source'] = self::identifier($rules['source']);
        if ($rules['quantity'] !== 1 || array_key_exists('generation',$rules)) throw new \DomainException('An inherited item produces exactly one output without random option replacement.');
        foreach (['set','increment','add_options','merge'] as $key) if (array_key_exists($key,$rules) && !is_array($rules[$key])) throw new \DomainException('Invalid item transformation.');
        $set = $rules['set'] ?? [];
        if (array_diff(array_keys($set), array_merge(['group','index'], array_keys(self::POLICIES)))) throw new \DomainException('An item transformation cannot set serials or binary data.');
        ItemValidator::validate(array_replace(['group'=>0,'index'=>0], $set), $caps);
        $rules['set'] = $set;
        $increment = $rules['increment'] ?? [];
        foreach ($increment as $field => $value) {
            $bounds = ['level'=>(int)($caps['max_item_level'] ?? 15),'durability'=>255,'additional'=>7];
            if (!isset($bounds[$field])) throw new \DomainException('Unsupported item increment.');
            $increment[$field] = self::integer($value, 1, $bounds[$field]);
        }
        $rules['increment'] = $increment;
        $add = $rules['add_options'] ?? [];
        if (array_diff(array_keys($add), ['excellent','skill','luck','option380'])) throw new \DomainException('Unsupported additive item option.');
        if (isset($add['excellent'])) $add['excellent'] = self::integer($add['excellent'],0,63);
        foreach (['skill','luck','option380'] as $flag) if (array_key_exists($flag,$add) && !is_bool($add[$flag])) throw new \DomainException('Additive item flags must be booleans.');
        ItemValidator::validate(array_replace(['group'=>0,'index'=>0],$add),$caps);
        $rules['add_options'] = $add;
        if (isset($rules['merge'])) {
            $merge = $rules['merge'];
            if (!is_array($merge) || array_diff(array_keys($merge), ['sources','same_item','fields']) || !is_array($merge['sources'] ?? null)
                || !$merge['sources'] || count($merge['sources']) > 32 || array_values($merge['sources']) !== $merge['sources']) throw new \DomainException('Define bounded ingredient sources for a fusion.');
            $seen = [$rules['source']=>true];
            foreach ($merge['sources'] as $id) { self::identifier($id); if (isset($seen[$id])) throw new \DomainException('A fusion cannot use an ingredient twice.'); $seen[$id] = true; }
            $merge['same_item'] = $merge['same_item'] ?? true;
            if (!is_bool($merge['same_item']) || !is_array($merge['fields'] ?? null) || !$merge['fields']) throw new \DomainException('Define explicit fusion option policies.');
            foreach ($merge['fields'] as $field => $policy) {
                if (!isset(self::POLICIES[$field]) || $policy !== self::POLICIES[$field]) throw new \DomainException('Unsupported fusion option policy.');
                if (!in_array($field, ['level','durability'], true) && isset($caps['supported_options']) && !in_array($field, $caps['supported_options'], true)) throw new \DomainException('The selected emulator cannot merge this option.');
            }
            $rules['merge'] = $merge;
        }
        return $rules;
    }

    /** No ingredient can be cloned into two independent reward pools. Alternatives may share it. */
    public static function validateReferences(array $components): void
    {
        $ingredients = []; $claims = [];
        foreach ($components as $component) if ($component['role'] === 'INGREDIENT' && isset($component['rules']['id'])) {
            $id = $component['rules']['id'];
            if (isset($ingredients[$id])) throw new \DomainException('Ingredient IDs must be unique.');
            $ingredients[$id] = $component['rules'];
        }
        foreach ($components as $component) if ($component['role'] === 'REWARD' && isset($component['rules']['source'])) {
            $rules = $component['rules'];
            foreach (array_merge([$rules['source']], $rules['merge']['sources'] ?? []) as $id) {
                if (!isset($ingredients[$id]) || $ingredients[$id]['quantity'] !== 1) throw new \DomainException('Item outputs must reference one identified ingredient per source.');
                if (isset($claims[$id]) && $claims[$id] !== $rules['pool']) throw new \DomainException('An ingredient cannot produce duplicate outputs in independent pools.');
                $claims[$id] = $rules['pool'];
            }
        }
    }

    /** Resolve every possible inherited output before rolling or charging a recipe. */
    public static function item(array $rules, array $sources, array $caps): array
    {
        if (isset($rules['item'])) return $rules['item'];
        $item = $sources[$rules['source']];
        if (isset($rules['merge'])) foreach ($rules['merge']['sources'] as $id) {
            $donor = $sources[$id];
            if ($rules['merge']['same_item'] && ($item['group'] !== $donor['group'] || $item['index'] !== $donor['index'])) throw new \DomainException('This fusion requires matching item types.');
            foreach ($rules['merge']['fields'] as $field => $policy) {
                if ($policy === 'max') $item[$field] = max($item[$field], $donor[$field]);
                elseif ($policy === 'or') $item[$field] = is_bool($item[$field]) ? ($item[$field] || $donor[$field]) : ($item[$field] | $donor[$field]);
                elseif ($field === 'sockets') {
                    $left = $item['sockets'] ?: array_fill(0, 5, 255); $right = $donor['sockets'] ?: array_fill(0, 5, 255);
                    foreach ($left as $slot => $value) $left[$slot] = self::compatible($value, $right[$slot], 255);
                    $item['sockets'] = $left;
                } else $item[$field] = self::compatible($item[$field], $donor[$field], 0);
            }
        }
        $item = array_replace($item, $rules['set']);
        foreach ($rules['increment'] as $field => $amount) $item[$field] += $amount;
        foreach ($rules['add_options'] as $field => $value) $item[$field] = is_bool($value) ? ($item[$field] || $value) : ($item[$field] | $value);
        $item['serial'] = '0'; unset($item['raw']);
        return ItemValidator::validate($item, $caps);
    }

    private static function compatible(int $left, int $right, int $empty): int
    {
        if ($left !== $empty && $right !== $empty && $left !== $right) throw new \DomainException('The fusion contains conflicting options that cannot be preserved in one item.');
        return $left === $empty ? $right : $left;
    }
}
