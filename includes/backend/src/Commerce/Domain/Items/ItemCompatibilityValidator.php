<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Items;

/**
 * Deep Compatibility & Rule Enforcement Service (ItemCompatibilityValidator).
 *
 * Enforces:
 *  - Season (Section, Index) boundaries and item byte format capabilities (10, 16, or 32 bytes).
 *  - Catalog item option bounds (min/max level, max additional, skill/luck toggles, excellent bitmask/count).
 *  - Socket compatibility (base item definition flags & catalog max_sockets).
 *  - Ancient / Harmony / Socket / 380 mutex rules driven by runtime server settings.
 *  - Stackable durability normalization for consumables, single jewels, and bundled jewel packs (x10, x20, x30).
 */
final class ItemCompatibilityValidator
{
    private ItemCatalogService $catalog;
    private array $settings;

    public function __construct(ItemCatalogService $catalog, array $settings = [])
    {
        $this->catalog = $catalog;
        $this->settings = $settings;
    }

    /**
     * Validates and normalizes a requested item configuration against both Season capabilities
     * and the optional Webshop catalog item rule record (`$webshopRule`).
     *
     * @param array<string,mixed> $requested Raw item options (`group`, `index`, `level`, `additional`, `skill`, `luck`, `excellent`, `ancient`, `harmony`, `option380`, `sockets`, `durability`, `stack_size`)
     * @param array<string,mixed>|null $webshopRule Optional row from `ZendaWeb_webshop_items`
     * @return array{valid:bool,errors:string[],normalized:array<string,mixed>}
     */
    public function validate(array $requested, ?array $webshopRule = null): array
    {
        $errors = [];
        $itemBytes = (int)($this->settings['item_bytes'] ?? 16);
        $maxIndexByFormat = $itemBytes === 10 ? 31 : ($itemBytes === 32 ? 2047 : 511);
        $maxLevelByFormat = (int)($this->settings['capabilities']['max_item_level'] ?? ($itemBytes === 10 ? 11 : 15));

        $group = isset($requested['group']) ? (int)$requested['group'] : (int)($webshopRule['item_group'] ?? -1);
        $index = isset($requested['index']) ? (int)$requested['index'] : (int)($webshopRule['item_index'] ?? -1);

        // 1. Validate (Section, Index) Bounds
        if ($group < 0 || $group > 15) {
            $errors[] = 'Item section (group) must be between 0 and 15.';
        }
        if ($index < 0 || $index > $maxIndexByFormat) {
            $errors[] = 'Item index (' . $index . ') is outside the active Season limit (0..' . $maxIndexByFormat . ').';
        }

        $catalogDef = ($group >= 0 && $group <= 15 && $index >= 0)
            ? $this->catalog->definition($group, $index)
            : null;

        if ($webshopRule !== null && isset($webshopRule['item_group'], $webshopRule['item_index'])) {
            if ((int)$webshopRule['item_group'] !== $group || (int)$webshopRule['item_index'] !== $index) {
                $errors[] = 'Item (group, index) does not match the selected Webshop catalog entry.';
            }
        } elseif ($catalogDef === null && !empty($this->settings['webshop_rules']['require_catalog_definition'])) {
            $errors[] = 'Item (' . $group . ', ' . $index . ') does not exist in the active server item catalog.';
        }

        // 2. Level & Additional Option Bounds
        $minLevel = (int)($webshopRule['min_level'] ?? 0);
        $maxLevel = min(
            $maxLevelByFormat,
            (int)($webshopRule['max_level'] ?? $catalogDef['max_level'] ?? $maxLevelByFormat)
        );
        $level = isset($requested['level']) ? (int)$requested['level'] : $minLevel;
        if ($level < $minLevel || $level > $maxLevel) {
            $errors[] = 'Item level (+' . $level . ') must be between +' . $minLevel . ' and +' . $maxLevel . '.';
        }

        $maxAdditional = (int)($webshopRule['max_additional'] ?? 7);
        $additional = isset($requested['additional'])
            ? (int)$requested['additional']
            : (isset($requested['option']) ? (int)$requested['option'] : (isset($requested['opt']) ? (int)$requested['opt'] : 0));
        // Support callers passing +4..+28 instead of 1..7
        if ($additional > 7 && ($additional % 4) === 0 && $additional <= 28) {
            $additional = intdiv($additional, 4);
        }
        if ($additional < 0 || $additional > $maxAdditional) {
            $errors[] = 'Additional option level must be between 0 and +' . ($maxAdditional * 4) . '.';
        }

        // 3. Skill & Luck
        $allowSkill = $webshopRule !== null
            ? !empty($webshopRule['allow_skill'])
            : (bool)($catalogDef['raw_attributes']['skill'] ?? ($group >= 0 && $group <= 6));
        $allowLuck = $webshopRule !== null
            ? !empty($webshopRule['allow_luck'])
            : (bool)($catalogDef['raw_attributes']['luck'] ?? ($group >= 0 && $group <= 12));

        $skill = !empty($requested['skill']);
        $luck = !empty($requested['luck']);
        if ($skill && !$allowSkill) {
            $errors[] = 'Weapon Skill option is not supported on this item.';
        }
        if ($luck && !$allowLuck) {
            $errors[] = 'Luck option is not supported on this item.';
        }

        // 4. Excellent Options Bitmask & Count Bounds
        $excMask = isset($requested['excellent']) ? (int)$requested['excellent'] : 0;
        $minExc = (int)($webshopRule['min_exc_options'] ?? 0);
        $maxExc = (int)($webshopRule['max_exc_options'] ?? 6);
        $allowedExcMask = (int)($webshopRule['allowed_exc_mask'] ?? 63);

        if ($excMask < 0 || $excMask > 63) {
            $errors[] = 'Excellent option bitmask must be between 0 and 63.';
        } elseif (($excMask & ~$allowedExcMask) !== 0) {
            $errors[] = 'One or more selected Excellent options are disallowed for this item.';
        }
        $excCount = $this->countBits($excMask & 63);
        if ($excCount < $minExc) {
            $errors[] = 'At least ' . $minExc . ' Excellent option(s) must be selected.';
        }
        if ($excCount > $maxExc) {
            $errors[] = 'Maximum allowed Excellent options for this item is ' . $maxExc . ' (' . $excCount . ' selected).';
        }

        // 5. Ancient, Harmony, 380 & Socket Compatibility + Mutex Rules
        $ancient = isset($requested['ancient']) ? (int)$requested['ancient'] : 0;
        $harmony = 0;
        if (isset($requested['harmony'])) {
            if (is_array($requested['harmony'])) {
                $hType = max(0, min(15, (int)($requested['harmony']['type'] ?? 0)));
                $hLvl = max(0, min(15, (int)($requested['harmony']['level'] ?? 0)));
                $harmony = $hType > 0 ? (($hType << 4) | ($hLvl & 0x0F)) : 0;
            } else {
                $harmony = max(0, min(255, (int)$requested['harmony']));
            }
        }
        $option380 = !empty($requested['option380']);
        $rawSockets = is_array($requested['sockets'] ?? null) ? array_values($requested['sockets']) : [255, 255, 255, 255, 255];
        $sockets = [];
        for ($i = 0; $i < 5; ++$i) {
            $sockets[$i] = isset($rawSockets[$i]) ? (int)$rawSockets[$i] : 255;
        }

        $activeSocketCount = 0;
        foreach ($sockets as $slotIdx => $sVal) {
            if ($sVal < 0 || $sVal > 255) {
                $errors[] = 'Socket slot #' . ($slotIdx + 1) . ' value (' . $sVal . ') is out of bounds (0..255).';
            } elseif ($sVal !== 255) {
                ++$activeSocketCount;
            }
        }

        if ($itemBytes === 10 && ($harmony > 0 || $option380 || $activeSocketCount > 0)) {
            $errors[] = '10-byte classic item format does not support Harmony, 380 PvP, or Socket options.';
        }

        $allowAncient = $webshopRule !== null ? !empty($webshopRule['allow_ancient']) : true;
        $allowHarmony = $webshopRule !== null ? !empty($webshopRule['allow_harmony']) : ($itemBytes >= 16);
        $allowOption380 = $webshopRule !== null ? !empty($webshopRule['allow_option380']) : ($itemBytes >= 16);

        $catalogSupportsSockets = $this->catalogSupportsSockets($catalogDef, $webshopRule);
        $maxSockets = $webshopRule !== null
            ? (int)($webshopRule['max_sockets'] ?? 0)
            : ($catalogSupportsSockets ? 5 : 0);

        if ($ancient > 0 && !$allowAncient) {
            $errors[] = 'Ancient Set options are not allowed on this item.';
        }
        if ($ancient > 0 && !AncientType::isSupported($ancient)) {
            // The ancient option is a type, so a request for a byte the
            // platform does not know is refused rather than written.
            $errors[] = 'Choose an ancient option: none, type 5 or type 6.';
        }
        if ($harmony > 0 && !$allowHarmony) {
            $errors[] = 'Jewel of Harmony options are not allowed on this item.';
        }
        if ($option380 && !$allowOption380) {
            $errors[] = '380 Refinery / PvP options are not allowed on this item.';
        }
        if ($activeSocketCount > 0 && !$catalogSupportsSockets) {
            $errors[] = 'Socket assignments (socket options) are not supported by this base item definition.';
        } elseif ($activeSocketCount > $maxSockets) {
            $errors[] = 'This item supports at most ' . $maxSockets . ' socket slot(s) (' . $activeSocketCount . ' requested).';
        }

        // Mutex Rules (Ancient vs Harmony, Ancient vs Sockets, Harmony vs Sockets)
        $mutexRules = $this->settings['webshop_rules'] ?? [];
        $allowAncientHarmony = !empty($mutexRules['allow_ancient_harmony']);
        $allowAncientSockets = !empty($mutexRules['allow_ancient_sockets']);
        $allowSocketHarmony = !empty($mutexRules['allow_socket_harmony']);
        $allowExcSockets = array_key_exists('allow_excellent_sockets', $mutexRules)
            ? !empty($mutexRules['allow_excellent_sockets'])
            : true;

        if ($ancient > 0 && $harmony > 0 && !$allowAncientHarmony) {
            $errors[] = 'Ancient items cannot receive Jewel of Harmony enhancements under active server mutex rules.';
        }
        if ($ancient > 0 && $activeSocketCount > 0 && !$allowAncientSockets) {
            $errors[] = 'Ancient items cannot receive Socket enhancements under active server mutex rules.';
        }
        if ($activeSocketCount > 0 && $harmony > 0 && !$allowSocketHarmony) {
            $errors[] = 'Socket items cannot receive Jewel of Harmony enhancements under active server mutex rules.';
        }
        if ($excMask > 0 && $activeSocketCount > 0 && !$allowExcSockets) {
            $errors[] = 'Socket items cannot combine with Excellent options under active server mutex rules.';
        }

        // 6. Durability Normalization & Stackable Rules
        $durabilityInfo = $this->normalizeDurabilityAndLevel($group, $index, $level, $requested, $catalogDef, $webshopRule, $errors);
        if ($durabilityInfo['level'] < $minLevel || $durabilityInfo['level'] > $maxLevel) {
            $errors[] = 'The encoded stack level is outside this product\'s allowed item levels.';
        }

        $normalized = [
            'group' => max(0, min(15, $group)),
            'index' => max(0, $index),
            'level' => $durabilityInfo['level'],
            'durability' => $durabilityInfo['durability'],
            'skill' => $skill,
            'luck' => $luck,
            'additional' => max(0, min(7, $additional)),
            'excellent' => max(0, min(63, $excMask)),
            'ancient' => AncientType::isSupported($ancient) ? max(0, $ancient) : 0,
            'harmony' => max(0, min(255, $harmony)),
            'option380' => $option380,
            'sockets' => $sockets,
        ];

        return [
            'ok' => $errors === [],
            'valid' => $errors === [],
            'errors' => $errors,
            'normalized' => $normalized,
            'stack_size' => $durabilityInfo['stack_size'],
        ];
    }

    /**
     * Alias for validate() returning the ok boolean field expected by custom builder endpoints.
     */
    public function validateCustomConfig(array $requested, ?array $webshopRule = null): array
    {
        $res = $this->validate($requested, $webshopRule);
        $res['ok'] = $res['valid'];
        return $res;
    }

    private function catalogSupportsSockets(?array $catalogDef, ?array $webshopRule): bool
    {
        if ($webshopRule !== null) {
            return (int)($webshopRule['max_sockets'] ?? 0) > 0;
        }
        if ($catalogDef === null) {
            return true;
        }
        $raw = is_array($catalogDef['raw_attributes'] ?? null)
            ? $catalogDef['raw_attributes']
            : (is_string($catalogDef['raw_attributes'] ?? null) ? json_decode($catalogDef['raw_attributes'], true) : []);
        if (!is_array($raw)) {
            $raw = [];
        }
        if (array_key_exists('socket_item', $raw)) {
            return !empty($raw['socket_item']);
        }
        if (array_key_exists('max_sockets', $raw)) {
            return (int)$raw['max_sockets'] > 0;
        }
        if (array_key_exists('socket_slots', $raw)) {
            return (int)$raw['socket_slots'] > 0;
        }
        if (isset($raw['type']) && (int)$raw['type'] === 2) {
            return true;
        }
        return true;
    }

    /**
     * @param string[] $errors
     * @return array{level:int,durability:int,stack_size:int}
     */
    private function normalizeDurabilityAndLevel(
        int $group,
        int $index,
        int $level,
        array $requested,
        ?array $catalogDef,
        ?array $webshopRule,
        array &$errors
    ): array {
        $compressed = \WebEngine\Backend\Commerce\Domain\Webshop\SaleConfiguration::compressedJewels($group, $index);
        $isStackable = $webshopRule !== null ? !empty($webshopRule['is_stackable']) : ($compressed
            || ($group === 14 && in_array($index, [0, 1, 2, 3, 4, 5, 6, 13, 14, 16, 22, 31, 41, 42], true)));

        $isBundle = !empty($webshopRule['is_bundle']) || !empty($requested['is_bundle']);
        $bundleQty = (int)($requested['bundle_quantity'] ?? $webshopRule['bundle_quantity'] ?? 0);
        if ($isBundle && $bundleQty > 0) {
            return [
                'level' => max(0, min(15, $level)),
                'durability' => max(1, min(255, $bundleQty)),
                'stack_size' => max(1, $bundleQty),
            ];
        }

        $allowedStacks = [1];
        if (!empty($webshopRule['stack_sizes'])) {
            $decodedStacks = is_array($webshopRule['stack_sizes'])
                ? $webshopRule['stack_sizes']
                : json_decode((string)$webshopRule['stack_sizes'], true);
            if (is_array($decodedStacks) && $decodedStacks !== []) {
                $allowedStacks = array_values(array_map('intval', $decodedStacks));
            }
        } elseif ($isStackable) {
            $allowedStacks = ($group === 12) ? [10, 20, 30] : [1, 10, 20, 30];
        }

        // Compressed Jewel Bundle (Group 12: Bless=30, Soul=31, Life=136, etc.)
        if ($compressed && $isStackable) {
            $stackSize = isset($requested['stack_size'])
                ? (int)$requested['stack_size']
                : (($level + 1) * 10);
            if (!in_array($stackSize, [10, 20, 30], true) || !in_array($stackSize, $allowedStacks, true)) {
                $errors[] = 'Compressed jewel bundles only support pack quantities of x10, x20, or x30.';
            }
            $mappedLevel = max(0, min(2, intdiv($stackSize, 10) - 1));
            return [
                'level' => $mappedLevel,
                'durability' => $stackSize,
                'stack_size' => $stackSize,
            ];
        }

        if ($isStackable) {
            $stackSize = isset($requested['stack_size'])
                ? (int)$requested['stack_size']
                : (isset($requested['durability']) ? (int)$requested['durability'] : ($allowedStacks[0] ?? 1));
            if (!in_array($stackSize, $allowedStacks, true)) {
                $errors[] = 'Requested stack quantity (' . $stackSize . ') is not in allowed stack sizes (' . implode(', ', $allowedStacks) . ').';
            }
            return [
                'level' => max(0, min(15, $level)),
                'durability' => max(1, min(255, $stackSize)),
                'stack_size' => max(1, $stackSize),
            ];
        }

        if (isset($requested['stack_size']) && (int)$requested['stack_size'] !== 1) {
            $errors[] = 'This product does not allow stacked quantities.';
        }
        // Non-stackable items: preserve the explicit catalog durability, including zero.
        $baseDur = (int)($webshopRule['default_durability'] ?? $catalogDef['max_durability'] ?? 255);
        if ($baseDur < 0) {
            $baseDur = 255;
        }
        $durability = isset($requested['durability']) && (int)$requested['durability'] > 0
            ? min(255, (int)$requested['durability'])
            : min(255, $baseDur);

        return [
            'level' => max(0, min(15, $level)),
            'durability' => $durability,
            'stack_size' => 1,
        ];
    }

    private function countBits(int $mask): int
    {
        $count = 0;
        $v = $mask & 0xFF;
        while ($v > 0) {
            $count += ($v & 1);
            $v >>= 1;
        }
        return $count;
    }
}

