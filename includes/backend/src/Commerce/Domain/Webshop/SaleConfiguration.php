<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Webshop;

/** Initial purchasable variant shared by cards, previews and checkout. */
final class SaleConfiguration
{
    public static function defaults(array $row): array
    {
        $min = (int)($row['min_level'] ?? 0);
        $max = (int)($row['max_level'] ?? 15);
        $level = max($min, min($max, (int)($row['item_level'] ?? $min)));
        $mask = 0;
        $remaining = (int)($row['min_exc_options'] ?? 0);
        $allowed = (int)($row['allowed_exc_mask'] ?? 63);
        for ($bit = 1; $bit <= 32 && $remaining > 0; $bit <<= 1) {
            if (($allowed & $bit) !== 0) { $mask |= $bit; --$remaining; }
        }
        $defaults = ['group'=>(int)$row['item_group'], 'index'=>(int)$row['item_index'],
            'level'=>$level, 'additional'=>0, 'skill'=>false, 'luck'=>false,
            'excellent'=>$mask, 'ancient'=>0, 'harmony'=>0, 'option380'=>false,
            'sockets'=>[255,255,255,255,255]];
        if (!empty($row['is_stackable'])) {
            $sizes = is_array($row['stack_sizes'] ?? null) ? $row['stack_sizes'] : json_decode((string)($row['stack_sizes'] ?? '[1]'), true);
            $sizes = is_array($sizes) && $sizes !== [] ? array_values(array_map('intval', $sizes)) : [1];
            $preferred = (int)($row['item_durability'] ?? $row['default_durability'] ?? 0);
            if (self::compressedJewels($defaults['group'], $defaults['index'])) $preferred = ($level + 1) * 10;
            $defaults['stack_size'] = in_array($preferred, $sizes, true) ? $preferred : $sizes[0];
            if (self::compressedJewels($defaults['group'], $defaults['index'])) $defaults['level'] = max(0, min(2, intdiv($defaults['stack_size'], 10) - 1));
        }
        return $defaults;
    }

    public static function compressedJewels(int $group, int $index): bool
    {
        return $group === 12 && in_array($index, [30,31,136,137,138,139,140,141,142,143], true);
    }

    /** Conservative, explicit presets; never infer wing options from a group number. */
    public static function preset(array $values, string $preset): array
    {
        if ($preset === 'plain_fixed' || $preset === 'consumable') return self::plain($values);
        if ($preset === 'non_excellent' || $preset === 'wings') {
            foreach (['item_excellent','min_exc_options','max_exc_options','allowed_exc_mask'] as $key) $values[$key] = 0;
            unset($values['allowed_exc_bits']);
            if ($preset === 'wings') {
                foreach (['item_skill','allow_skill','item_ancient','allow_ancient','item_harmony','allow_harmony','item_option380','allow_option380','max_sockets'] as $key) $values[$key] = 0;
                $values['item_sockets'] = '';
            }
        }
        return $values;
    }

    /** Explicit opt-in preset, without item-group guessing or schema changes. */
    public static function plain(array $values): array
    {
        $values['min_level'] = $values['item_level'] ?? 0;
        $values['max_level'] = $values['item_level'] ?? 0;
        foreach (['item_additional','item_excellent','item_ancient','item_harmony',
                  'max_additional','min_exc_options','max_exc_options','allowed_exc_mask','max_sockets'] as $key) $values[$key] = 0;
        foreach (['item_skill','item_luck','item_option380','allow_skill','allow_luck','allow_ancient','allow_harmony','allow_option380'] as $key) $values[$key] = false;
        $values['item_sockets'] = '';
        unset($values['allowed_exc_bits']);
        return $values;
    }
}