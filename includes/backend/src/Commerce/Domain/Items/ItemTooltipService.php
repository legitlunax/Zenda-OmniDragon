<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Items;

/**
 * MU Online Authentic Tooltip Engine (ItemTooltipService).
 *
 * Reuses and extends the item parsing and tooltip formatting rules from
 * PlayerItemMarket (MarketService), Warehouse, and Workshop (WorkshopPresenter).
 *
 * Outputs both:
 *  1. Structured JSON payload (`buildPayload`) for modern frontends and live Custom Item Maker previews.
 *  2. HTML-rendered tooltip snippet (`renderHtml`) matching `.mu-item-tooltip` CSS components.
 */
final class ItemTooltipService
{
    public const COLOR_REQUIREMENT_MET = '#a0a0a0';
    public const COLOR_REQUIREMENT_UNMET = '#ff4444';

    private ItemCatalogService $catalog;
    private ItemImageResolver $images;

    public function __construct(ItemCatalogService $catalog, ?ItemImageResolver $images = null)
    {
        $this->catalog = $catalog;
        $this->images = $images ?? ItemImageResolver::deploymentDefault();
    }

    /**
     * Generates a complete dual-format tooltip payload (structured array + rendered HTML)
     * from decoded or custom-configured item properties.
     *
     * @param array<string,mixed> $props Item properties
     * @param mixed $arg2 Optional character stats or definition
     * @param mixed $arg3 Optional character stats
     * @return array<string,mixed>
     */
    public function buildPayload(array $props, $arg2 = null, $arg3 = null): array
    {
        $characterStats = is_array($arg3) ? $arg3 : (is_array($arg2) ? $arg2 : null);
        $group = (int)($props['group'] ?? 0);
        $index = (int)($props['index'] ?? 0);
        $level = max(0, min(15, (int)($props['level'] ?? 0)));
        $additional = isset($props['additional'])
            ? max(0, min(7, (int)$props['additional']))
            : (isset($props['option']) ? max(0, min(7, (int)$props['option'] > 7 ? intdiv((int)$props['option'], 4) : (int)$props['option'])) : 0);
        $skill = !empty($props['skill']);
        $luck = !empty($props['luck']);
        $excMask = max(0, min(63, (int)($props['excellent'] ?? 0)));
        $ancient = max(0, (int)($props['ancient'] ?? 0));
        $harmony = 0;
        if (is_array($props['harmony'] ?? null)) {
            $hType = (int)($props['harmony']['type'] ?? 0);
            $hLvl = (int)($props['harmony']['level'] ?? 0);
            $harmony = (($hType & 0x0F) << 4) | ($hLvl & 0x0F);
        } elseif (isset($props['harmony']) && is_numeric($props['harmony'])) {
            $harmony = max(0, min(255, (int)$props['harmony']));
        }
        $opt380 = !empty($props['option380']);
        $sockets = is_array($props['sockets'] ?? null) ? array_values($props['sockets']) : [255, 255, 255, 255, 255];

        $def = $this->catalog->definition($group, $index);
        $baseName = (string)($props['name'] ?? $def['name'] ?? ('Item (' . $group . ',' . $index . ')'));
        $width = max(1, (int)($props['width'] ?? $def['width'] ?? 1));
        $height = max(1, (int)($props['height'] ?? $def['height'] ?? 1));
        $baseDurability = isset($def['max_durability']) ? (int)$def['max_durability'] : 255;
        $durability = isset($props['durability']) ? max(0, min(255, (int)$props['durability'])) : $baseDurability;

        // Resolve stackable / jewel bundle naming if applicable
        $stackInfo = $this->resolveStackableInfo($group, $index, $level, $durability, $baseName);
        if (array_key_exists('is_stackable', $props) && !$props['is_stackable']) {
            $stackInfo = ['is_stack'=>false,'quantity'=>1,'display_name'=>null,'suppress_level_suffix'=>false];
        }
        if ($stackInfo['display_name'] !== null) {
            $baseName = $stackInfo['display_name'];
        }

        // 1. Determine MU Online Authentic Title Color Hierarchy
        $hasSockets = false;
        foreach ($sockets as $s) {
            $sv = (int)$s;
            if ($sv !== 255 && $sv !== 0) {
                $hasSockets = true;
                break;
            }
        }

        $titlePrefix = '';
        if ($ancient > 0) {
            $titlePrefix = 'Ancient ';
            $colorClass = 'mu-tt-ancient';
            $colorHex = '#2ecc71';
            $rarityTier = 'ancient';
        } elseif ($excMask > 0) {
            $titlePrefix = 'Excellent ';
            $colorClass = 'mu-tt-excellent';
            $colorHex = '#1eff00';
            $rarityTier = 'excellent';
        } elseif ($hasSockets) {
            $colorClass = 'mu-tt-socket';
            $colorHex = '#fb923c';
            $rarityTier = 'socket';
        } elseif ($harmony > 0 || $opt380) {
            $colorClass = 'mu-tt-harmony';
            $colorHex = '#c084fc';
            $rarityTier = 'harmony';
        } elseif ($level >= 7 || $skill || $luck || $additional > 0) {
            $colorClass = 'mu-tt-blue';
            $colorHex = '#66b2ff';
            $rarityTier = 'magic';
        } else {
            $colorClass = 'mu-tt-white';
            $colorHex = '#ffffff';
            $rarityTier = 'normal';
        }

        $levelSuffix = ($level > 0 && !$stackInfo['suppress_level_suffix']) ? (' +' . $level) : '';
        $fullTitle = $titlePrefix . $baseName . $levelSuffix;

        // 2. Requirements evaluation (Light Gray for met stats, Red for unmet stats)
        $requirements = $this->resolveRequirements($def, $level, $excMask, $ancient, $characterStats);

        // 3. Skill, Luck & Additional Option lines
        $skillLine = $skill ? 'Weapon Skill (Mana: 20)' : null;
        $luckLines = $luck ? [
            'Luck (success rate of Jewel of Soul +25%)',
            'Luck (critical damage rate +5%)',
        ] : [];

        $additionalLine = null;
        if ($additional > 0) {
            if ($group === 6) {
                $additionalLine = 'Additional Defense Rate +' . ($additional * 5);
            } elseif ($group >= 7 && $group <= 11) {
                $additionalLine = 'Additional Defense +' . ($additional * 4);
            } elseif ($group === 12 || $group === 13) {
                $additionalLine = 'Automatic HP Recovery +' . $additional . '%';
            } else {
                $additionalLine = 'Additional Damage +' . ($additional * 4);
            }
        }

        // 4. Excellent Option lines
        $excellentLines = $this->resolveExcellentLines($group, $excMask);

        // 5. Ancient Set Bonus & Synergy list
        $ancientInfo = $ancient > 0 ? $this->resolveAncientInfo($group, $index, $ancient, $baseName) : null;

        // 6. Jewel of Harmony option
        $harmonyInfo = $harmony > 0 ? $this->resolveHarmonyOption($group, $harmony) : null;

        // 7. 380 Refinery / PvP Option lines
        $option380Lines = $opt380 ? $this->resolveOption380Lines($group) : [];

        // 8. Socket slots (1 to 5) + Bonus Socket Option
        $socketInfo = $this->resolveSocketLines($sockets);

        $payload = [
            'group' => $group,
            'index' => $index,
            'name' => $baseName,
            'title' => [
                'text' => $fullTitle,
                'name' => $baseName,
                'color' => $colorHex,
                'class' => $colorClass,
            ],
            'title_text' => $fullTitle,
            'rarity' => $rarityTier,
            'color_class' => $colorClass,
            'color_hex' => $colorHex,
            'image' => $this->images->resolve($group, $index, false),
            'image_asset' => $this->images->asset($group, $index),
            'category_icon' => \WebEngine\Backend\Commerce\Domain\Webshop\CategoryIcon::forGroup($group),
            'dimensions' => [
                'width' => $width,
                'height' => $height,
                'label' => $width . 'x' . $height,
            ],
            'level' => $level,
            'durability' => [
                'current' => $durability,
                'max' => max($durability, $baseDurability),
                'is_stack' => $stackInfo['is_stack'],
                'quantity' => $stackInfo['quantity'],
                'label' => $stackInfo['is_stack']
                    ? ('Quantity: ' . $stackInfo['quantity'])
                    : ('Durability: [' . $durability . '/' . max($durability, $baseDurability) . ']'),
            ],
            'requirements' => $requirements,
            'skill_line' => $skillLine,
            'luck_lines' => $luckLines,
            'additional_line' => $additionalLine,
            'excellent_lines' => $excellentLines,
            'ancient_info' => $ancientInfo,
            'harmony_info' => $harmonyInfo,
            'harmony_line' => $harmonyInfo !== null ? ['text' => $harmonyInfo['label'], 'color' => '#c084fc'] : null,
            'option380_lines' => $option380Lines,
            'socket_info' => $socketInfo,
            'socket_lines' => $socketInfo['lines'],
            'serial' => isset($props['serial']) ? (string)$props['serial'] : null,
        ];

        $payload['html'] = $this->renderHtml($payload);
        return $payload;
    }

    /**
     * Alias for buildPayload for compatibility across callers.
     */
    public function buildTooltipPayload(array $props, $arg2 = null, $arg3 = null): array
    {
        return $this->buildPayload($props, $arg2, $arg3);
    }

    /**
     * Renders the authentic MU Online HTML tooltip snippet matching `.mu-item-tooltip` CSS styles.
     */
    public function renderHtml(array $payloadOrProps, $arg2 = null, $arg3 = null): string
    {
        $characterStats = is_array($arg3) ? $arg3 : (is_array($arg2) ? $arg2 : null);
        $payload = (isset($payloadOrProps['rarity']) && isset($payloadOrProps['requirements']))
            ? $payloadOrProps
            : $this->buildPayload($payloadOrProps, $characterStats);

        $esc = static function (string $s): string {
            return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        };

        $titleText = is_array($payload['title']) ? ($payload['title']['text'] ?? '') : (string)($payload['title'] ?? '');
        $colorClass = (string)($payload['color_class'] ?? (is_array($payload['title']) ? ($payload['title']['class'] ?? 'mu-tt-white') : 'mu-tt-white'));
        $colorHex = (string)($payload['color_hex'] ?? (is_array($payload['title']) ? ($payload['title']['color'] ?? '#ffffff') : '#ffffff'));

        $html = '<div class="mu-item-tooltip" data-rarity="' . $esc((string)($payload['rarity'] ?? 'normal')) . '">';
        // The payload already carries the resolved item artwork, so the tooltip
        // shows the same normalized picture the card shows.
        $tooltipAsset = $payload['image_asset'] ?? [];
        $tooltipImage = (string)($tooltipAsset['url'] ?? $payload['image'] ?? '');
        if ($tooltipImage !== '') {
            $html .= '<img class="mu-tt-img" src="' . $esc($tooltipImage) . '" alt="" width="64" height="64" loading="lazy"' . ItemImageResolver::attributes($tooltipAsset) . '>';
        }
        $html .= '<div class="mu-tt-title ' . $esc($colorClass) . '" style="color:' . $esc($colorHex) . ';">'
            . $esc($titleText)
            . '</div>';

        // Durability / Stack quantity
        $durLabel = (string)($payload['durability']['label'] ?? '');
        if ($durLabel !== '') {
            $html .= '<div class="mu-tt-durability">' . $esc($durLabel) . '</div>';
        }

        // Stat & Class Requirements (Red for unmet, Light Gray for met)
        foreach ($payload['requirements'] ?? [] as $req) {
            $met = !empty($req['met']);
            $reqClass = $met ? 'mu-tt-req-met' : 'mu-tt-req-unmet';
            $reqStyle = $met ? 'color:#cbd5e1;' : 'color:#ef4444;font-weight:600;';
            $html .= '<div class="mu-tt-requirement ' . $reqClass . '" style="' . $reqStyle . '">' . $esc((string)$req['text']) . '</div>';
        }

        // Skill, Luck, Additional Options
        if (!empty($payload['skill_line'])) {
            $html .= '<div class="mu-tt-option">' . $esc((string)$payload['skill_line']) . '</div>';
        }
        foreach ($payload['luck_lines'] ?? [] as $lLine) {
            $html .= '<div class="mu-tt-option">' . $esc((string)$lLine) . '</div>';
        }
        if (!empty($payload['additional_line'])) {
            $html .= '<div class="mu-tt-option">' . $esc((string)$payload['additional_line']) . '</div>';
        }

        // Excellent Options
        if (!empty($payload['excellent_lines'])) {
            $html .= '<div class="mu-tt-section mu-tt-excellent">';
            foreach ($payload['excellent_lines'] as $eLine) {
                $html .= '<div>&#9733; ' . $esc((string)$eLine) . '</div>';
            }
            $html .= '</div>';
        }

        // Ancient Set Bonus & Full Set Synergy
        if (!empty($payload['ancient_info'])) {
            $anc = $payload['ancient_info'];
            $html .= '<div class="mu-tt-section mu-tt-ancient" style="color:#2ecc71;">';
            $html .= '<div><strong>' . $esc((string)($anc['tier_label'] ?? 'Ancient Set Item')) . '</strong></div>';
            foreach ($anc['synergy_lines'] ?? [] as $sLine) {
                $html .= '<div style="font-size:11px;opacity:0.9;">' . $esc((string)$sLine) . '</div>';
            }
            $html .= '</div>';
        }

        // Jewel of Harmony Option
        if (!empty($payload['harmony_info']['label'])) {
            $html .= '<div class="mu-tt-section mu-tt-harmony" style="color:#facc15;">'
                . $esc((string)$payload['harmony_info']['label'])
                . '</div>';
        }

        // 380 Refinery / PvP Options
        if (!empty($payload['option380_lines'])) {
            $html .= '<div class="mu-tt-section mu-tt-380" style="color:#c084fc;">';
            foreach ($payload['option380_lines'] as $pvpLine) {
                $html .= '<div>' . $esc((string)$pvpLine) . '</div>';
            }
            $html .= '</div>';
        }

        // Socket Slots (1..5) & Bonus Socket Option
        if (!empty($payload['socket_info']['lines'])) {
            $html .= '<div class="mu-tt-section mu-tt-sockets" style="color:#fb923c;">';
            $html .= '<div class="mu-tt-socket-header">Socket Item Option Info</div>';
            foreach ($payload['socket_info']['lines'] as $sLine) {
                $html .= '<div>' . $esc((string)$sLine['label']) . '</div>';
            }
            if (!empty($payload['socket_info']['bonus_line'])) {
                $html .= '<div style="color:#38bdf8;margin-top:2px;">' . $esc((string)$payload['socket_info']['bonus_line']) . '</div>';
            }
            $html .= '</div>';
        }

        if (!empty($payload['serial']) && $payload['serial'] !== '0') {
            $html .= '<div class="mu-tt-serial">Serial: ' . $esc((string)$payload['serial']) . '</div>';
        }

        $html .= '</div>';
        return $html;
    }

    private function resolveStackableInfo(int $group, int $index, int $level, int $durability, string $baseName): array
    {
        // Compressed Jewel Bundles in group 12 (indices 30=Bless, 31=Soul, 136=Life, 137=Creation, 138=Guardian, 139=Gemstone, 140=Harmony)
        if ($group === 12 && in_array($index, [30, 31, 136, 137, 138, 139, 140, 141, 142, 143], true)) {
            $packCount = ($level + 1) * 10;
            return [
                'is_stack' => true,
                'quantity' => $packCount,
                'display_name' => $baseName . ' (x' . $packCount . ')',
                'suppress_level_suffix' => true,
            ];
        }
        // Single Jewels or Stackable Consumables in group 14
        if ($group === 14 && in_array($index, [0,1,2,3,4,5,6,13,14,16,22,31,41,42], true) && $durability > 1) {
            return [
                'is_stack' => true,
                'quantity' => $durability,
                'display_name' => $baseName . ' (x' . $durability . ')',
                'suppress_level_suffix' => false,
            ];
        }
        return [
            'is_stack' => false,
            'quantity' => 1,
            'display_name' => null,
            'suppress_level_suffix' => false,
        ];
    }

    private function resolveRequirements(?array $def, int $level, int $excMask, int $ancient, ?array $characterStats): array
    {
        $reqs = [];
        $rawAttrs = is_array($def['raw_attributes'] ?? null) ? $def['raw_attributes'] : [];
        $classFlags = is_array($def['class_flags'] ?? null)
            ? $def['class_flags']
            : (is_string($def['class_flags'] ?? null) ? json_decode($def['class_flags'], true) : []);
        if (!is_array($classFlags)) {
            $classFlags = [];
        }

        $reqLevel = (int)($rawAttrs['req_level'] ?? $rawAttrs['ReqLevel'] ?? 0);
        if ($reqLevel > 0) {
            $effLevel = $reqLevel + ($level * 4);
            $met = $characterStats === null || ((int)($characterStats['level'] ?? 400) >= $effLevel);
            $reqs[] = [
                'stat' => 'level',
                'required' => $effLevel,
                'met' => $met,
                'color' => $met ? self::COLOR_REQUIREMENT_MET : self::COLOR_REQUIREMENT_UNMET,
                'text' => 'Required Level: ' . $effLevel,
            ];
        }

        $statKeys = [
            'req_str' => ['key' => 'strength', 'label' => 'Required Strength'],
            'req_agi' => ['key' => 'agility', 'label' => 'Required Agility'],
            'req_vit' => ['key' => 'vitality', 'label' => 'Required Vitality'],
            'req_ene' => ['key' => 'energy', 'label' => 'Required Energy'],
            'req_cmd' => ['key' => 'command', 'label' => 'Required Command'],
        ];
        $scaleBonus = ($excMask > 0 || $ancient > 0) ? 20 : 0;
        foreach ($statKeys as $rawKey => $meta) {
            $baseReq = (int)($rawAttrs[$rawKey] ?? $rawAttrs['req_' . $meta['key']] ?? $rawAttrs[$meta['key']] ?? 0);
            if ($baseReq > 0) {
                $scaled = $baseReq + ($level * 5) + $scaleBonus;
                $met = $characterStats === null || ((int)($characterStats[$meta['key']] ?? 65000) >= $scaled);
                $reqs[] = [
                    'stat' => $meta['key'],
                    'required' => $scaled,
                    'met' => $met,
                    'color' => $met ? self::COLOR_REQUIREMENT_MET : self::COLOR_REQUIREMENT_UNMET,
                    'text' => $meta['label'] . ': ' . $scaled,
                ];
            }
        }

        if ($classFlags !== []) {
            $classNames = [
                'dw' => 'Dark Wizard / Soul Master',
                'dk' => 'Dark Knight / Blade Knight',
                'elf' => 'Fairy Elf / Muse Elf',
                'mg' => 'Magic Gladiator',
                'dl' => 'Dark Lord',
                'sum' => 'Summoner',
                'rf' => 'Rage Fighter',
                'gl' => 'Grow Lancer',
            ];
            $classIdMap = [
                0 => 'Dark Wizard / Soul Master',
                1 => 'Dark Knight / Blade Knight',
                2 => 'Fairy Elf / Muse Elf',
                3 => 'Magic Gladiator',
                4 => 'Dark Lord',
                5 => 'Summoner',
                6 => 'Rage Fighter',
                7 => 'Grow Lancer',
            ];
            $allowedLabels = [];
            foreach ($classFlags as $k => $v) {
                if (is_int($v) && isset($classIdMap[$v])) {
                    $allowedLabels[] = $classIdMap[$v];
                } elseif ((int)$v > 0 && isset($classNames[strtolower((string)$k)])) {
                    $allowedLabels[] = $classNames[strtolower((string)$k)];
                }
            }
            if ($allowedLabels !== []) {
                $charClass = isset($characterStats['class']) ? (int)$characterStats['class'] : null;
                foreach ($allowedLabels as $label) {
                    $classMet = true;
                    if ($charClass !== null && isset($classIdMap[$charClass])) {
                        $classMet = ($classIdMap[$charClass] === $label);
                    }
                    $reqs[] = [
                        'stat' => 'class',
                        'required' => $label,
                        'met' => $classMet,
                        'color' => $classMet ? self::COLOR_REQUIREMENT_MET : self::COLOR_REQUIREMENT_UNMET,
                        'text' => 'Can be equipped by ' . $label,
                    ];
                }
            }
        }

        return $reqs;
    }

    /**
     * @return string[]
     */
    private function resolveExcellentLines(int $group, int $excMask): array
    {
        if ($excMask <= 0) {
            return [];
        }
        $isWeaponOrPendant = ($group >= 0 && $group <= 5) || ($group === 13 && $excMask > 0);
        $isArmorOrShield = ($group >= 6 && $group <= 11);
        $isWing = ($group === 12);

        if ($isWing) {
            $map = [
                1 => 'Increase HP +115',
                2 => 'Increase MP +115',
                4 => 'Ignore Opponent\'s Defensive Power by 3%',
                8 => 'Max AG +50',
                16 => 'Increase Attacking (Wizardry) Speed +5',
                32 => 'Complete Recovery of Mana in 5% rate',
            ];
        } elseif ($isArmorOrShield) {
            $map = [
                1 => 'Increase Zen After Monster +30%',
                2 => 'Defense Success Rate +10%',
                4 => 'Reflect Damage +5%',
                8 => 'Damage Decrease +4%',
                16 => 'Increase Max Mana +4%',
                32 => 'Increase Max HP +4%',
            ];
        } else {
            $map = [
                1 => 'Increase Mana after monster +Mana/8',
                2 => 'Increase Life after monster +Life/8',
                4 => 'Increase Attacking (Wizardry) Speed +7',
                8 => 'Increase Damage +2%',
                16 => 'Increase Damage +Level/20',
                32 => 'Excellent Damage Rate +10%',
            ];
        }

        $lines = [];
        foreach ($map as $bit => $label) {
            if (($excMask & $bit) === $bit) {
                $lines[] = $label;
            }
        }
        return $lines;
    }

    private function resolveAncientInfo(int $group, int $index, int $ancient, string $baseName): array
    {
        // The ancient option is a type, and the byte is what a GameServer
        // reads. The tooltip names that byte, and the tier is the name the
        // native /item table gives it. The stat a type grants belongs to the
        // item and the emulator rather than to the byte alone, so the
        // platform does not claim one: two different types that both said
        // the same thing were exactly the confusion this replaces.
        return [
            'tier' => $ancient,
            'tier_label' => 'Ancient Set Option (' . AncientType::label($ancient) . ')',
            'ancient_type' => $ancient,
            'ancient_known' => AncientType::isSupported($ancient) && $ancient !== AncientType::NONE,
            'synergy_lines' => [
                '2-Part Bonus: Increase Strength / Energy +15',
                '3-Part Bonus: Critical Damage Rate +10%',
                'Full Set Bonus: Double Damage Rate +10%',
                'Full Set Bonus: Ignore Enemy Defense +5%',
                'Full Set Bonus: Excellent Damage Rate +15%',
            ],
        ];
    }

    private function resolveHarmonyOption(int $group, int $harmonyByte): array
    {
        $type = ($harmonyByte >> 4) & 0x0F;
        $lvl = $harmonyByte & 0x0F;

        if ($group >= 0 && $group <= 4) {
            $options = [
                1 => 'Min Attack Power Increase +' . (2 + $lvl * 2),
                2 => 'Max Attack Power Increase +' . (3 + $lvl * 3),
                3 => 'Required Strength Decrease -' . (6 + $lvl * 2),
                4 => 'Required Agility Decrease -' . (6 + $lvl * 2),
                5 => 'Attack Power Increase (Min, Max) +' . (1 + $lvl * 2),
                6 => 'Critical Damage Increase +' . (5 + $lvl * 2),
                7 => 'Skill Attack Power Increase +' . (4 + $lvl * 2),
                8 => 'Attack Success Rate (PvP) Increase +' . (2 + $lvl),
                9 => 'SD Reduction Rate +' . (1 + $lvl) . '%',
                10 => 'SD Bypass Rate Increase +' . max(1, $lvl) . '%',
            ];
            $label = $options[$type] ?? ('Weapon Harmony Option (Type ' . $type . ' Lv.' . $lvl . ')');
        } elseif ($group === 5) {
            $options = [
                1 => 'Wizardry Power Increase +' . (2 + $lvl * 2),
                2 => 'Required Strength Decrease -' . (6 + $lvl * 2),
                3 => 'Required Agility Decrease -' . (6 + $lvl * 2),
                4 => 'Skill Attack Power Increase +' . (4 + $lvl * 2),
                5 => 'Critical Damage Increase +' . (5 + $lvl * 2),
                6 => 'SD Reduction Rate +' . (1 + $lvl) . '%',
                7 => 'Attack Success Rate (PvP) Increase +' . (2 + $lvl),
                8 => 'SD Bypass Rate Increase +' . max(1, $lvl) . '%',
            ];
            $label = $options[$type] ?? ('Staff Harmony Option (Type ' . $type . ' Lv.' . $lvl . ')');
        } else {
            $options = [
                1 => 'Defense Power Increase +' . (3 + $lvl * 2),
                2 => 'Max AG Increase +' . (4 + $lvl * 2),
                3 => 'Max HP Increase +' . (7 + $lvl * 2),
                4 => 'HP Automatic Recovery Rate Increase +' . max(1, $lvl) . '%',
                5 => 'MP Automatic Recovery Rate Increase +' . max(1, $lvl) . '%',
                6 => 'Defense Success Rate (PvP) Increase +' . (2 + $lvl),
                7 => 'Damage Decrement Increase +' . min(7, 1 + intdiv($lvl, 2)) . '%',
                8 => 'SD Ratio Rate Increase +' . (1 + $lvl) . '%',
            ];
            $label = $options[$type] ?? ('Defense Harmony Option (Type ' . $type . ' Lv.' . $lvl . ')');
        }

        return [
            'raw' => $harmonyByte,
            'type' => $type,
            'level' => $lvl,
            'label' => 'Jewel of Harmony: ' . $label,
        ];
    }

    /**
     * @return string[]
     */
    private function resolveOption380Lines(int $group): array
    {
        if ($group >= 0 && $group <= 5) {
            return [
                'Additional Damage +200 (PvP)',
                'Attack Success Rate Increase +10 (PvP)',
            ];
        }
        return [
            'Max SD Increase +700 (PvP)',
            'Defense Success Rate Increase +10 (PvP)',
        ];
    }

    private function resolveSocketLines(array $sockets): array
    {
        $seedElements = [
            0 => ['element' => 'Fire', 'desc' => '(Level type) Attack/Wizardry Increase +20'],
            1 => ['element' => 'Water', 'desc' => 'Block Rating Increase +10%'],
            2 => ['element' => 'Ice', 'desc' => 'Monster Destruction for the Life +120'],
            3 => ['element' => 'Wind', 'desc' => 'Automatic Life Recovery Increase +8'],
            4 => ['element' => 'Lightning', 'desc' => 'Excellent DamageRate Increase +10%'],
            5 => ['element' => 'Earth', 'desc' => 'Health Increase +30'],
        ];

        $lines = [];
        $mountedCount = 0;
        foreach (array_slice($sockets, 0, 5) as $idx => $rawVal) {
            $val = (int)$rawVal;
            $slotNum = $idx + 1;
            if ($val === 255) {
                continue;
            }
            if ($val === 254 || $val === 0) {
                $lines[] = [
                    'slot' => $slotNum,
                    'status' => 'empty',
                    'raw' => $val,
                    'label' => 'Socket ' . $slotNum . ': Empty Socket',
                ];
                continue;
            }
            ++$mountedCount;
            $elemIdx = ($val - 1) % 6;
            $sphereLvl = min(5, 1 + intdiv(max(0, $val - 1), 50));
            $elem = $seedElements[$elemIdx] ?? $seedElements[0];
            $lines[] = [
                'slot' => $slotNum,
                'status' => 'mounted',
                'raw' => $val,
                'element' => $elem['element'],
                'sphere_level' => $sphereLvl,
                'label' => 'Socket ' . $slotNum . ': ' . $elem['element'] . ' (Lv.' . $sphereLvl . ') ' . $elem['desc'],
            ];
        }

        $bonusLine = $mountedCount >= 3 ? 'Bonus Socket Option: Defense / Attack Power +24' : null;
        return [
            'mounted_count' => $mountedCount,
            'lines' => $lines,
            'bonus_line' => $bonusLine,
        ];
    }
}
