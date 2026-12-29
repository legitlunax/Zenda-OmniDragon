<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Config;

/**
 * BattlePass module configuration: one vocabulary, one file (`includes/config/battlepass.json`), one reader.
 *
 * Controls seasonal parameters, Elite Pass unlock requirements (Coins, VIP rank, or both),
 * character sacrifice rates (EXP, Resets, Grand Resets), warehouse delivery options,
 * and the 40-tier Free & Elite reward track.
 */
final class BattlePassSettings
{
    public const UNLOCK_MODES = ['coins', 'vip', 'both', 'vip_discount', 'free'];
    public const DELIVERY_MODES = ['smart_auto', 'active_only', 'vault_0'];
    public const SACRIFICE_KEYS = ['exp', 'resets', 'grand_resets'];
    public const REWARD_TYPES = ['item', 'coins', 'zen'];

    public static function path(?string $root = null): string
    {
        if ($root !== null && $root !== '') {
            return rtrim($root, '/\\') . '/includes/config/battlepass.json';
        }
        if (defined('__PATH_CONFIGS__')) {
            return rtrim((string)constant('__PATH_CONFIGS__'), '/\\') . '/battlepass.json';
        }
        return dirname(__DIR__, 4) . '/config/battlepass.json';
    }

    /**
     * The season window as an editor shows it: the UTC wall time.
     *
     * The season stores a UTC instant. A calendar edits that very instant, so
     * the field shows the same moment in UTC instead of a second, shifted one.
     *
     * @return string The editor value, or the value as it is when it is not a moment.
     */
    public static function seasonWindowForEditor(string $value): string
    {
        $value = trim($value);
        if ($value === '') return '';
        $stamp = strtotime($value);
        if ($stamp === false) return $value;
        return gmdate('Y-m-d H:i', $stamp);
    }

    /**
     * The season window as the season stores it: a UTC instant.
     *
     * The editor works in UTC, so the value it produces is read as UTC and
     * written back in the ISO shape the season already used. A value that is
     * not a moment is kept exactly as it was written.
     */
    public static function seasonWindowFromEditor(string $value): string
    {
        $value = trim($value);
        if ($value === '') return '';
        $stamp = strtotime($value . ' UTC');
        if ($stamp === false) $stamp = strtotime($value);
        if ($stamp === false) return $value;
        return gmdate('Y-m-d\TH:i:s\Z', $stamp);
    }

    /**
     * Full default configuration including 40 MU Online seasonal reward tiers.
     *
     * @return array<string,mixed>
     */
    public static function defaults(): array
    {
        return [
            'is_active' => true,
            'season_id' => 1,
            'season_name' => 'Temporada 01 · Altar de Ascensión',
            'season_subtitle' => 'Convertí el poder que ya ganaste en gloria eterna. Entregá EXP, Resets o Grand Resets y ascendé en los 40 niveles con recompensas exclusivas.',
            'start_time' => '2026-10-01T00:00:00Z',
            'end_time' => '2026-12-15T23:59:59Z',
            'max_tier' => 40,
            'xp_per_tier' => 1000,
            'require_offline' => true,
            'delivery_vault_mode' => 'smart_auto',
            'elite_unlock' => [
                'enabled' => true,
                'unlock_mode' => 'vip_discount',
                'currency_code' => 'WCOINC',
                'price' => 1500,
                'min_vip_level' => 1,
                'vip_discount_percent' => 50,
            ],
            'sacrifices' => [
                'exp' => [
                    'enabled' => true,
                    'label' => 'Experiencia',
                    'unit_label' => '1.000.000 EXP',
                    'cost_per_unit' => 1000000,
                    'bpxp_awarded' => 100,
                    'min_character_level' => 200,
                    'max_units_per_tx' => 200,
                    'warning' => 'Se descuenta la experiencia acumulada del nivel actual sin perder el nivel alcanzado.',
                ],
                'resets' => [
                    'enabled' => true,
                    'label' => 'Resets',
                    'unit_label' => '1 Reset',
                    'cost_per_unit' => 1,
                    'bpxp_awarded' => 250,
                    'min_remaining_resets' => 0,
                    'max_units_per_tx' => 50,
                    'warning' => 'Se descuentan los Resets indicados del personaje seleccionado.',
                ],
                'grand_resets' => [
                    'enabled' => true,
                    'label' => 'Grand Resets',
                    'unit_label' => '1 Grand Reset',
                    'cost_per_unit' => 1,
                    'bpxp_awarded' => 2000,
                    'min_remaining_gr' => 0,
                    'max_units_per_tx' => 10,
                    'warning' => 'Ofrenda suprema: descuenta Grand Resets permanentemente a cambio de un gran salto de nivel.',
                ],
            ],
            'tiers' => self::defaultTiers(),
        ];
    }

    /**
     * Generates the default 40-tier catalog with real MU Online item coordinates,
     * levels, options, excellent flags, ancient sets, and coin rewards.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function defaultTiers(): array
    {
        $tiers = [];
        for ($lvl = 1; $lvl <= 40; ++$lvl) {
            $milestone = ($lvl % 5 === 0) || $lvl === 1 || $lvl === 40;
            $tiers[] = [
                'tier' => $lvl,
                'xp_required' => $lvl * 1000,
                'milestone' => $milestone,
                'free_reward' => self::defaultFreeReward($lvl),
                'elite_reward' => self::defaultEliteReward($lvl),
            ];
        }
        return $tiers;
    }

    /**
     * @return array<string,mixed>|null
     */
    private static function defaultFreeReward(int $lvl): ?array
    {
        $catalog = [
            1  => ['type' => 'item', 'title' => 'Jewel of Bless Bundle', 'item_group' => 12, 'item_index' => 30, 'item_level' => 0, 'amount' => 1],
            2  => ['type' => 'zen',  'title' => '25.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 25000000],
            3  => ['type' => 'item', 'title' => 'Jewel of Soul Bundle', 'item_group' => 12, 'item_index' => 31, 'item_level' => 0, 'amount' => 1],
            4  => ['type' => 'item', 'title' => 'Jewel of Chaos', 'item_group' => 12, 'item_index' => 15, 'item_level' => 0, 'amount' => 1],
            5  => ['type' => 'coins','title' => '150 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 150],
            6  => ['type' => 'item', 'title' => 'Jewel of Life', 'item_group' => 14, 'item_index' => 16, 'item_level' => 0, 'amount' => 1],
            7  => ['type' => 'zen',  'title' => '50.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 50000000],
            8  => ['type' => 'item', 'title' => 'Jewel of Creation', 'item_group' => 14, 'item_index' => 22, 'item_level' => 0, 'amount' => 1],
            9  => null,
            10 => ['type' => 'item', 'title' => 'Box of Kundun +3', 'item_group' => 14, 'item_index' => 11, 'item_level' => 10, 'amount' => 1],
            11 => ['type' => 'item', 'title' => 'Loch\'s Feather', 'item_group' => 13, 'item_index' => 14, 'item_level' => 0, 'amount' => 1],
            12 => ['type' => 'zen',  'title' => '75.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 75000000],
            13 => ['type' => 'item', 'title' => 'Jewel of Harmony', 'item_group' => 14, 'item_index' => 42, 'item_level' => 0, 'amount' => 1],
            14 => null,
            15 => ['type' => 'item', 'title' => 'Excellent Ring of Ice +4', 'item_group' => 13, 'item_index' => 8, 'item_level' => 4, 'item_additional' => 3, 'item_excellent' => 3, 'amount' => 1],
            16 => ['type' => 'coins','title' => '200 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 200],
            17 => ['type' => 'item', 'title' => 'Jewel ofBless Bundle +1', 'item_group' => 12, 'item_index' => 30, 'item_level' => 1, 'amount' => 1],
            18 => ['type' => 'item', 'title' => 'Jewel of Soul Bundle +1', 'item_group' => 12, 'item_index' => 31, 'item_level' => 1, 'amount' => 1],
            19 => null,
            20 => ['type' => 'item', 'title' => 'Excellent Pendant of Lighting', 'item_group' => 13, 'item_index' => 12, 'item_level' => 4, 'item_additional' => 3, 'item_excellent' => 5, 'amount' => 1],
            21 => ['type' => 'zen',  'title' => '100.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 100000000],
            22 => ['type' => 'item', 'title' => 'Jewel of Guardian', 'item_group' => 14, 'item_index' => 31, 'item_level' => 0, 'amount' => 1],
            23 => ['type' => 'item', 'title' => 'Talisman of Luck', 'item_group' => 14, 'item_index' => 53, 'item_level' => 0, 'amount' => 1],
            24 => null,
            25 => ['type' => 'coins','title' => '300 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 300],
            26 => ['type' => 'item', 'title' => 'Box of Kundun +4', 'item_group' => 14, 'item_index' => 11, 'item_level' => 11, 'amount' => 1],
            27 => ['type' => 'item', 'title' => 'Demon Pet', 'item_group' => 13, 'item_index' => 64, 'item_level' => 0, 'item_durability' => 255, 'amount' => 1],
            28 => ['type' => 'zen',  'title' => '150.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 150000000],
            29 => null,
            30 => ['type' => 'item', 'title' => 'Wings of Dragon +9', 'item_group' => 12, 'item_index' => 3, 'item_level' => 9, 'item_luck' => true, 'item_additional' => 4, 'amount' => 1],
            31 => ['type' => 'item', 'title' => 'Jewel of Bless Bundle +2', 'item_group' => 12, 'item_index' => 30, 'item_level' => 2, 'amount' => 1],
            32 => ['type' => 'item', 'title' => 'Jewel of Soul Bundle +2', 'item_group' => 12, 'item_index' => 31, 'item_level' => 2, 'amount' => 1],
            33 => ['type' => 'coins','title' => '350 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 350],
            34 => null,
            35 => ['type' => 'item', 'title' => 'Box of Kundun +5', 'item_group' => 14, 'item_index' => 11, 'item_level' => 12, 'amount' => 1],
            36 => ['type' => 'item', 'title' => 'Spirit of Guardian', 'item_group' => 13, 'item_index' => 65, 'item_level' => 0, 'item_durability' => 255, 'amount' => 1],
            37 => ['type' => 'zen',  'title' => '250.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 250000000],
            38 => ['type' => 'item', 'title' => 'Condor Feather', 'item_group' => 13, 'item_index' => 53, 'item_level' => 0, 'amount' => 1],
            39 => ['type' => 'coins','title' => '500 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 500],
            40 => ['type' => 'item', 'title' => 'Excellent Bone Blade +11', 'item_group' => 0, 'item_index' => 22, 'item_level' => 11, 'item_skill' => true, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 7, 'amount' => 1],
        ];
        if (!isset($catalog[$lvl])) {
            return null;
        }
        return self::normaliseReward($catalog[$lvl]);
    }

    /**
     * @return array<string,mixed>
     */
    private static function defaultEliteReward(int $lvl): array
    {
        $catalog = [
            1  => ['type' => 'item', 'title' => 'Excellent Ring of Wind +7', 'item_group' => 13, 'item_index' => 9, 'item_level' => 7, 'item_additional' => 4, 'item_excellent' => 3, 'amount' => 1],
            2  => ['type' => 'coins','title' => '200 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 200],
            3  => ['type' => 'item', 'title' => 'Jewel of Bless Bundle +1', 'item_group' => 12, 'item_index' => 30, 'item_level' => 1, 'amount' => 1],
            4  => ['type' => 'item', 'title' => 'Jewel of Soul Bundle +1', 'item_group' => 12, 'item_index' => 31, 'item_level' => 1, 'amount' => 1],
            5  => ['type' => 'item', 'title' => 'Excellent Kundun Staff +11', 'item_group' => 5, 'item_index' => 10, 'item_level' => 11, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 7, 'amount' => 1],
            6  => ['type' => 'coins','title' => '250 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 250],
            7  => ['type' => 'item', 'title' => 'Box of Kundun +4', 'item_group' => 14, 'item_index' => 11, 'item_level' => 11, 'amount' => 1],
            8  => ['type' => 'item', 'title' => 'Demon Pet', 'item_group' => 13, 'item_index' => 64, 'item_level' => 0, 'item_durability' => 255, 'amount' => 1],
            9  => ['type' => 'zen',  'title' => '150.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 150000000],
            10 => ['type' => 'item', 'title' => 'Wings of Dragon +11', 'item_group' => 12, 'item_index' => 3, 'item_level' => 11, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 3, 'amount' => 1],
            11 => ['type' => 'item', 'title' => 'Talisman of Chaos Assembly', 'item_group' => 14, 'item_index' => 96, 'item_level' => 0, 'amount' => 1],
            12 => ['type' => 'coins','title' => '300 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 300],
            13 => ['type' => 'item', 'title' => 'Ancient Hyon Dragon Helm +11', 'item_group' => 7, 'item_index' => 1, 'item_level' => 11, 'item_luck' => true, 'item_additional' => 4, 'item_ancient' => 5, 'amount' => 1],
            14 => ['type' => 'item', 'title' => 'Ancient Hyon Dragon Boots +11', 'item_group' => 11, 'item_index' => 1, 'item_level' => 11, 'item_luck' => true, 'item_additional' => 4, 'item_ancient' => 5, 'amount' => 1],
            15 => ['type' => 'item', 'title' => 'Ancient Hyon Gloves +11', 'item_group' => 10, 'item_index' => 1, 'item_level' => 11, 'item_luck' => true, 'item_additional' => 4, 'item_ancient' => 5, 'amount' => 1],
            16 => ['type' => 'coins','title' => '350 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 350],
            17 => ['type' => 'item', 'title' => 'Jewel of Bless Bundle +2', 'item_group' => 12, 'item_index' => 30, 'item_level' => 2, 'amount' => 1],
            18 => ['type' => 'item', 'title' => 'Jewel of Soul Bundle +2', 'item_group' => 12, 'item_index' => 31, 'item_level' => 2, 'amount' => 1],
            19 => ['type' => 'item', 'title' => 'Box of Kundun +5', 'item_group' => 14, 'item_index' => 11, 'item_level' => 12, 'amount' => 1],
            20 => ['type' => 'item', 'title' => 'Excellent Knight Blade +13', 'item_group' => 0, 'item_index' => 20, 'item_level' => 13, 'item_skill' => true, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 15, 'amount' => 1],
            21 => ['type' => 'coins','title' => '400 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 400],
            22 => ['type' => 'item', 'title' => 'Condor Flame', 'item_group' => 13, 'item_index' => 52, 'item_level' => 0, 'amount' => 1],
            23 => ['type' => 'item', 'title' => 'Condor Feather', 'item_group' => 13, 'item_index' => 53, 'item_level' => 0, 'amount' => 1],
            24 => ['type' => 'zen',  'title' => '250.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 250000000],
            25 => ['type' => 'item', 'title' => 'Horn of Fenrir (Red)', 'item_group' => 13, 'item_index' => 37, 'item_level' => 0, 'item_durability' => 255, 'item_skill' => true, 'amount' => 1],
            26 => ['type' => 'coins','title' => '450 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 450],
            27 => ['type' => 'item', 'title' => 'Excellent Great Dragon Armor +13', 'item_group' => 8, 'item_index' => 21, 'item_level' => 13, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 12, 'amount' => 1],
            28 => ['type' => 'item', 'title' => 'Excellent Great Dragon Helm +13', 'item_group' => 7, 'item_index' => 21, 'item_level' => 13, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 12, 'amount' => 1],
            29 => ['type' => 'item', 'title' => 'Excellent Great Dragon Pants +13', 'item_group' => 9, 'item_index' => 21, 'item_level' => 13, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 12, 'amount' => 1],
            30 => ['type' => 'item', 'title' => 'Wings of Storm +13', 'item_group' => 12, 'item_index' => 36, 'item_level' => 13, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 7, 'amount' => 1],
            31 => ['type' => 'item', 'title' => 'Excellent Great Dragon Gloves +13', 'item_group' => 10, 'item_index' => 21, 'item_level' => 13, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 12, 'amount' => 1],
            32 => ['type' => 'item', 'title' => 'Excellent Great Dragon Boots +13', 'item_group' => 11, 'item_index' => 21, 'item_level' => 13, 'item_luck' => true, 'item_additional' => 4, 'item_excellent' => 12, 'amount' => 1],
            33 => ['type' => 'coins','title' => '600 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 600],
            34 => ['type' => 'item', 'title' => 'Excellent Ring of Ice +13', 'item_group' => 13, 'item_index' => 8, 'item_level' => 13, 'item_additional' => 4, 'item_excellent' => 31, 'amount' => 1],
            35 => ['type' => 'item', 'title' => 'Horn of Fenrir (Black)', 'item_group' => 13, 'item_index' => 37, 'item_level' => 0, 'item_durability' => 255, 'item_skill' => true, 'item_excellent' => 1, 'amount' => 1],
            36 => ['type' => 'item', 'title' => 'Excellent Pendant of Fire +13', 'item_group' => 13, 'item_index' => 13, 'item_level' => 13, 'item_additional' => 4, 'item_excellent' => 31, 'amount' => 1],
            37 => ['type' => 'zen',  'title' => '500.000.000 Zen', 'currency_code' => 'ZEN', 'amount' => 500000000],
            38 => ['type' => 'coins','title' => '800 WCoinC', 'currency_code' => 'WCOINC', 'amount' => 800],
            39 => ['type' => 'item', 'title' => 'Horn of Fenrir (Gold)', 'item_group' => 13, 'item_index' => 37, 'item_level' => 0, 'item_durability' => 255, 'item_skill' => true, 'item_excellent' => 4, 'amount' => 1],
            40 => ['type' => 'item', 'title' => 'Divine Sword of Archangel +15 (Full Exc)', 'item_group' => 0, 'item_index' => 19, 'item_level' => 15, 'item_skill' => true, 'item_luck' => true, 'item_additional' => 7, 'item_excellent' => 63, 'item_option380' => true, 'amount' => 1],
        ];
        return self::normaliseReward($catalog[$lvl] ?? $catalog[1]);
    }

    /**
     * @param array<string,mixed>|null $reward
     * @return array<string,mixed>|null
     */
    public static function normaliseReward(?array $reward): ?array
    {
        if ($reward === null || empty($reward['type'])) {
            return null;
        }
        if (isset($reward['item']) && is_array($reward['item'])) {
            $nested = $reward['item'];
            $reward = array_merge([
                'item_group' => $nested['group'] ?? 0,
                'item_index' => $nested['index'] ?? 0,
                'item_level' => $nested['level'] ?? 0,
                'item_durability' => $nested['durability'] ?? 255,
                'item_skill' => $nested['skill'] ?? false,
                'item_luck' => $nested['luck'] ?? false,
                'item_additional' => $nested['opt'] ?? $nested['additional'] ?? 0,
                'item_excellent' => $nested['exc'] ?? $nested['excellent'] ?? 0,
                'item_ancient' => $nested['ancient'] ?? 0,
                'item_harmony' => $nested['harmony'] ?? 0,
                'item_option380' => $nested['opt380'] ?? $nested['option380'] ?? false,
                'item_sockets' => $nested['sockets'] ?? [255, 255, 255, 255, 255],
            ], $reward);
        }
        $type = strtolower(trim((string)$reward['type']));
        if (!in_array($type, self::REWARD_TYPES, true)) {
            return null;
        }
        $sockets = $reward['item_sockets'] ?? [255, 255, 255, 255, 255];
        if (is_string($sockets)) {
            // An editor writes the socket options as one comma separated line.
            $sockets = $sockets === '' ? [] : preg_split('/\s*,\s*/', trim($sockets, " \t\n\r\0\x0B,"));
        }
        if (!is_array($sockets)) {
            $sockets = [255, 255, 255, 255, 255];
        }
        $sockets = array_slice(array_pad(array_map('intval', array_values($sockets)), 5, 255), 0, 5);

        return [
            'type' => $type,
            'title' => trim((string)($reward['title'] ?? '')),
            'item_hex' => strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string)($reward['item_hex'] ?? ''))),
            'item_group' => max(0, min(15, (int)($reward['item_group'] ?? $reward['group'] ?? 0))),
            'item_index' => max(0, min(511, (int)($reward['item_index'] ?? $reward['index'] ?? 0))),
            'item_level' => max(0, min(15, (int)($reward['item_level'] ?? $reward['level'] ?? 0))),
            'item_durability' => max(1, min(255, (int)($reward['item_durability'] ?? $reward['durability'] ?? 255))),
            'item_skill' => !empty($reward['item_skill'] ?? $reward['skill'] ?? false),
            'item_luck' => !empty($reward['item_luck'] ?? $reward['luck'] ?? false),
            'item_additional' => max(0, min(7, (int)($reward['item_additional'] ?? $reward['additional'] ?? 0))),
            'item_excellent' => max(0, min(63, (int)($reward['item_excellent'] ?? $reward['excellent'] ?? 0))),
            'item_ancient' => max(0, min(255, (int)($reward['item_ancient'] ?? $reward['ancient'] ?? 0))),
            'item_harmony' => max(0, min(255, (int)($reward['item_harmony'] ?? $reward['harmony'] ?? 0))),
            'item_option380' => !empty($reward['item_option380'] ?? $reward['option380'] ?? false),
            'item_sockets' => $sockets,
            'currency_code' => strtoupper(trim((string)($reward['currency_code'] ?? ($type === 'zen' ? 'ZEN' : 'WCOINC')))),
            'amount' => max(1, min(2000000000, (int)($reward['amount'] ?? 1))),
        ];
    }

    /**
     * Reads and validates configuration from disk, merging missing keys from defaults.
     *
     * @return array<string,mixed>
     */
    public static function read(?string $path = null): array
    {
        $file = $path ?? self::path();
        $defaults = self::defaults();
        if (!is_file($file)) {
            return $defaults;
        }
        $raw = @file_get_contents($file);
        if (!is_string($raw) || trim($raw) === '') {
            return $defaults;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        return self::validate($decoded);
    }

    /**
     * Validates and normalises configuration input.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function validate(array $input): array
    {
        $defaults = self::defaults();
        $maxTier = max(1, min(100, (int)($input['max_tier'] ?? $defaults['max_tier'])));
        $xpPerTier = max(100, min(1000000, (int)($input['xp_per_tier'] ?? $defaults['xp_per_tier'])));
        $deliveryMode = (string)($input['delivery_vault_mode'] ?? $defaults['delivery_vault_mode']);
        if (!in_array($deliveryMode, self::DELIVERY_MODES, true)) {
            $deliveryMode = 'smart_auto';
        }

        $eliteIn = is_array($input['elite_unlock'] ?? null) ? $input['elite_unlock'] : [];
        $unlockMode = strtolower(trim((string)($eliteIn['unlock_mode'] ?? $defaults['elite_unlock']['unlock_mode'])));
        if (!in_array($unlockMode, self::UNLOCK_MODES, true)) {
            $unlockMode = 'vip_discount';
        }

        $eliteUnlock = [
            'enabled' => array_key_exists('enabled', $eliteIn) ? (bool)$eliteIn['enabled'] : true,
            'unlock_mode' => $unlockMode,
            'currency_code' => trim((string)($eliteIn['currency_code'] ?? $defaults['elite_unlock']['currency_code'])),
            'price' => max(0, min(2000000000, (int)($eliteIn['price'] ?? $defaults['elite_unlock']['price']))),
            'min_vip_level' => max(0, min(255, (int)($eliteIn['min_vip_level'] ?? $defaults['elite_unlock']['min_vip_level']))),
            'vip_discount_percent' => max(0, min(100, (int)($eliteIn['vip_discount_percent'] ?? $defaults['elite_unlock']['vip_discount_percent']))),
        ];

        $sacIn = is_array($input['sacrifices'] ?? null) ? $input['sacrifices'] : [];
        $sacrifices = [];
        foreach (self::SACRIFICE_KEYS as $key) {
            $defSac = $defaults['sacrifices'][$key];
            $curSac = is_array($sacIn[$key] ?? null) ? $sacIn[$key] : [];
            $entry = [
                'enabled' => array_key_exists('enabled', $curSac) ? (bool)$curSac['enabled'] : (bool)$defSac['enabled'],
                'label' => trim((string)($curSac['label'] ?? $defSac['label'])),
                'unit_label' => trim((string)($curSac['unit_label'] ?? $defSac['unit_label'])),
                'cost_per_unit' => max(1, min(2000000000, (int)($curSac['cost_per_unit'] ?? $defSac['cost_per_unit']))),
                'bpxp_awarded' => max(1, min(1000000, (int)($curSac['bpxp_awarded'] ?? $defSac['bpxp_awarded']))),
                'max_units_per_tx' => max(1, min(10000, (int)($curSac['max_units_per_tx'] ?? $defSac['max_units_per_tx']))),
                'warning' => trim((string)($curSac['warning'] ?? $defSac['warning'])),
            ];
            if ($key === 'exp') {
                $entry['min_character_level'] = max(1, min(2000, (int)($curSac['min_character_level'] ?? $defSac['min_character_level'])));
            } elseif ($key === 'resets') {
                $entry['min_remaining_resets'] = max(0, min(10000, (int)($curSac['min_remaining_resets'] ?? $defSac['min_remaining_resets'])));
            } elseif ($key === 'grand_resets') {
                $entry['min_remaining_gr'] = max(0, min(1000, (int)($curSac['min_remaining_gr'] ?? $defSac['min_remaining_gr'])));
            }
            $sacrifices[$key] = $entry;
        }

        $tiersIn = is_array($input['tiers'] ?? null) ? $input['tiers'] : [];
        $tiersByLevel = [];
        foreach ($tiersIn as $t) {
            if (is_array($t) && isset($t['tier'])) {
                $tiersByLevel[(int)$t['tier']] = $t;
            }
        }

        $tiers = [];
        for ($lvl = 1; $lvl <= $maxTier; ++$lvl) {
            $custom = $tiersByLevel[$lvl] ?? null;
            $defTier = $defaults['tiers'][$lvl - 1] ?? [
                'tier' => $lvl,
                'xp_required' => $lvl * $xpPerTier,
                'milestone' => ($lvl % 5 === 0),
                'free_reward' => null,
                'elite_reward' => self::defaultEliteReward(1),
            ];
            if (is_array($custom)) {
                $freeReward = array_key_exists('free_reward', $custom)
                    ? (is_array($custom['free_reward']) ? self::normaliseReward($custom['free_reward']) : null)
                    : $defTier['free_reward'];
                $eliteReward = array_key_exists('elite_reward', $custom) && is_array($custom['elite_reward'])
                    ? (self::normaliseReward($custom['elite_reward']) ?? $defTier['elite_reward'])
                    : $defTier['elite_reward'];
                $tiers[] = [
                    'tier' => $lvl,
                    'xp_required' => max(100, (int)($custom['xp_required'] ?? ($lvl * $xpPerTier))),
                    'milestone' => array_key_exists('milestone', $custom) ? (bool)$custom['milestone'] : ($lvl % 5 === 0 || $lvl === 1 || $lvl === $maxTier),
                    'free_reward' => $freeReward,
                    'elite_reward' => $eliteReward,
                ];
            } else {
                $defTier['xp_required'] = $lvl * $xpPerTier;
                $tiers[] = $defTier;
            }
        }

        return [
            'is_active' => array_key_exists('is_active', $input) ? (bool)$input['is_active'] : (bool)$defaults['is_active'],
            'season_id' => max(1, min(9999, (int)($input['season_id'] ?? $defaults['season_id']))),
            'season_name' => trim((string)($input['season_name'] ?? $defaults['season_name'])) ?: $defaults['season_name'],
            'season_subtitle' => trim((string)($input['season_subtitle'] ?? $defaults['season_subtitle'])) ?: $defaults['season_subtitle'],
            'start_time' => trim((string)($input['start_time'] ?? $defaults['start_time'])),
            'end_time' => trim((string)($input['end_time'] ?? $defaults['end_time'])),
            'max_tier' => $maxTier,
            'xp_per_tier' => $xpPerTier,
            'require_offline' => array_key_exists('require_offline', $input) ? (bool)$input['require_offline'] : true,
            'delivery_vault_mode' => $deliveryMode,
            'elite_unlock' => $eliteUnlock,
            'sacrifices' => $sacrifices,
            'tiers' => $tiers,
        ];
    }

    /**
     * Saves validated configuration atomically to `includes/config/battlepass.json`.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function save(array $input, ?string $path = null): array
    {
        $validated = self::validate($input);
        $file = $path ?? self::path();
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $json = json_encode($validated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            throw new \RuntimeException('Failed to encode BattlePass configuration JSON.');
        }
        $tmp = $file . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            throw new \RuntimeException('Could not write BattlePass configuration file.');
        }
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            if (@file_put_contents($file, $json . "\n", LOCK_EX) === false) {
                throw new \RuntimeException('Could not persist BattlePass configuration file.');
            }
        }
        return $validated;
    }

    /**
     * Computes level, XP into current tier, XP remaining to next tier, and percentage.
     *
     * @param array<string,mixed>|null $settings
     * @return array{level:int,max_tier:int,xp:int,xp_per_tier:int,xp_into_tier:int,xp_to_next:int,progress_percent:float,max_xp:int,is_max:bool}
     */
    public static function levelForXp(int $xp, ?array $settings = null): array
    {
        $cfg = $settings ?? self::read();
        $maxTier = max(1, (int)($cfg['max_tier'] ?? 40));
        $xpPerTier = max(100, (int)($cfg['xp_per_tier'] ?? 1000));
        $maxXp = ($maxTier - 1) * $xpPerTier;
        $clampedXp = max(0, $xp);

        $level = min($maxTier, intdiv($clampedXp, $xpPerTier) + 1);
        $isMax = $level >= $maxTier;
        $xpIntoTier = $isMax ? $xpPerTier : ($clampedXp % $xpPerTier);
        $xpToNext = $isMax ? 0 : ($xpPerTier - $xpIntoTier);
        $progressPercent = $isMax ? 100.0 : round(($xpIntoTier / $xpPerTier) * 100, 1);

        return [
            'level' => $level,
            'max_tier' => $maxTier,
            'xp' => $clampedXp,
            'xp_per_tier' => $xpPerTier,
            'xp_into_tier' => $xpIntoTier,
            'xp_to_next' => $xpToNext,
            'progress_percent' => $progressPercent,
            'max_xp' => $maxXp,
            'is_max' => $isMax,
        ];
    }

    /**
     * Return the SchemaRegistry instance describing the BattlePass configuration controls.
     */
    public static function schemaRegistry(): \WebEngine\Backend\Config\SchemaRegistry
    {
        return \WebEngine\Backend\Config\SchemaRegistry::forBattlePass();
    }

    /**
     * Project a BattlePass configuration array into flat `battlepass_*` schema field values
     * suitable for `SchemaRenderer` and `SchemaHandler`.
     *
     * @param array<string,mixed>|null $settings
     * @return array<string,mixed>
     */
    public static function toSchemaValues(?array $settings = null): array
    {
        $cfg = $settings !== null ? self::validate($settings) : self::read();
        $elite = is_array($cfg['elite_unlock'] ?? null) ? $cfg['elite_unlock'] : [];
        $sac = is_array($cfg['sacrifices'] ?? null) ? $cfg['sacrifices'] : [];

        return [
            'battlepass_is_active' => (bool)($cfg['is_active'] ?? true),
            'battlepass_season_id' => (int)($cfg['season_id'] ?? 1),
            'battlepass_xp_per_tier' => (int)($cfg['xp_per_tier'] ?? 1000),
            'battlepass_require_offline' => (bool)($cfg['require_offline'] ?? true),
            'battlepass_delivery_vault_mode' => (string)($cfg['delivery_vault_mode'] ?? 'smart_auto'),
            'battlepass_elite_enabled' => (bool)($elite['enabled'] ?? true),
            'battlepass_elite_unlock_mode' => (string)($elite['unlock_mode'] ?? 'coins'),
            'battlepass_elite_currency' => strtolower((string)($elite['currency_code'] ?? 'wcoinc')),
            'battlepass_elite_price' => (int)($elite['price'] ?? 1500),
            'battlepass_elite_min_vip_level' => (string)($elite['min_vip_level'] ?? 1),
            'battlepass_vip_discount_percent' => (int)($elite['vip_discount_percent'] ?? 25),
            'battlepass_sacrifice_exp_enabled' => (bool)($sac['exp']['enabled'] ?? true),
            'battlepass_sacrifice_exp_min_level' => (int)($sac['exp']['min_character_level'] ?? 400),
            'battlepass_sacrifice_exp_reward' => (int)($sac['exp']['bpxp_awarded'] ?? 450),
            'battlepass_sacrifice_reset_enabled' => (bool)($sac['resets']['enabled'] ?? true),
            'battlepass_sacrifice_reset_cost' => (int)($sac['resets']['cost_per_unit'] ?? 1),
            'battlepass_sacrifice_reset_reward' => (int)($sac['resets']['bpxp_awarded'] ?? 1200),
            'battlepass_sacrifice_greset_enabled' => (bool)($sac['grand_resets']['enabled'] ?? true),
            'battlepass_sacrifice_greset_cost' => (int)($sac['grand_resets']['cost_per_unit'] ?? 1),
            'battlepass_sacrifice_greset_reward' => (int)($sac['grand_resets']['bpxp_awarded'] ?? 5000),
        ];
    }

    /**
     * Merge validated `battlepass_*` schema values back into a full BattlePass configuration array
     * (preserving the 40-tier catalog, season titles, and window timestamps).
     *
     * @param array<string,mixed> $schemaValues Validated output from `SchemaHandler::validate()`
     * @param array<string,mixed>|null $current Existing BattlePass configuration
     * @return array<string,mixed>
     */
    public static function applySchemaValues(array $schemaValues, ?array $current = null): array
    {
        $base = $current !== null ? self::validate($current) : self::read();

        if (array_key_exists('battlepass_is_active', $schemaValues)) {
            $base['is_active'] = (bool)$schemaValues['battlepass_is_active'];
        }
        if (array_key_exists('battlepass_season_id', $schemaValues)) {
            $base['season_id'] = (int)$schemaValues['battlepass_season_id'];
        }
        if (array_key_exists('battlepass_xp_per_tier', $schemaValues)) {
            $base['xp_per_tier'] = (int)$schemaValues['battlepass_xp_per_tier'];
        }
        if (array_key_exists('battlepass_require_offline', $schemaValues)) {
            $base['require_offline'] = (bool)$schemaValues['battlepass_require_offline'];
        }
        if (array_key_exists('battlepass_delivery_vault_mode', $schemaValues)) {
            $base['delivery_vault_mode'] = (string)$schemaValues['battlepass_delivery_vault_mode'];
        }

        if (array_key_exists('battlepass_elite_enabled', $schemaValues)) {
            $base['elite_unlock']['enabled'] = (bool)$schemaValues['battlepass_elite_enabled'];
        }
        if (array_key_exists('battlepass_elite_unlock_mode', $schemaValues)) {
            $base['elite_unlock']['unlock_mode'] = (string)$schemaValues['battlepass_elite_unlock_mode'];
        }
        if (array_key_exists('battlepass_elite_currency', $schemaValues)) {
            $base['elite_unlock']['currency_code'] = (string)$schemaValues['battlepass_elite_currency'];
        }
        if (array_key_exists('battlepass_elite_price', $schemaValues)) {
            $base['elite_unlock']['price'] = (int)$schemaValues['battlepass_elite_price'];
        }
        if (array_key_exists('battlepass_elite_min_vip_level', $schemaValues)) {
            $base['elite_unlock']['min_vip_level'] = (int)$schemaValues['battlepass_elite_min_vip_level'];
        }
        if (array_key_exists('battlepass_vip_discount_percent', $schemaValues)) {
            $base['elite_unlock']['vip_discount_percent'] = (int)$schemaValues['battlepass_vip_discount_percent'];
        }

        if (array_key_exists('battlepass_sacrifice_exp_enabled', $schemaValues)) {
            $base['sacrifices']['exp']['enabled'] = (bool)$schemaValues['battlepass_sacrifice_exp_enabled'];
        }
        if (array_key_exists('battlepass_sacrifice_exp_min_level', $schemaValues)) {
            $base['sacrifices']['exp']['min_character_level'] = (int)$schemaValues['battlepass_sacrifice_exp_min_level'];
        }
        if (array_key_exists('battlepass_sacrifice_exp_reward', $schemaValues)) {
            $base['sacrifices']['exp']['bpxp_awarded'] = (int)$schemaValues['battlepass_sacrifice_exp_reward'];
        }

        if (array_key_exists('battlepass_sacrifice_reset_enabled', $schemaValues)) {
            $base['sacrifices']['resets']['enabled'] = (bool)$schemaValues['battlepass_sacrifice_reset_enabled'];
        }
        if (array_key_exists('battlepass_sacrifice_reset_cost', $schemaValues)) {
            $base['sacrifices']['resets']['cost_per_unit'] = (int)$schemaValues['battlepass_sacrifice_reset_cost'];
        }
        if (array_key_exists('battlepass_sacrifice_reset_reward', $schemaValues)) {
            $base['sacrifices']['resets']['bpxp_awarded'] = (int)$schemaValues['battlepass_sacrifice_reset_reward'];
        }

        if (array_key_exists('battlepass_sacrifice_greset_enabled', $schemaValues)) {
            $base['sacrifices']['grand_resets']['enabled'] = (bool)$schemaValues['battlepass_sacrifice_greset_enabled'];
        }
        if (array_key_exists('battlepass_sacrifice_greset_cost', $schemaValues)) {
            $base['sacrifices']['grand_resets']['cost_per_unit'] = (int)$schemaValues['battlepass_sacrifice_greset_cost'];
        }
        if (array_key_exists('battlepass_sacrifice_greset_reward', $schemaValues)) {
            $base['sacrifices']['grand_resets']['bpxp_awarded'] = (int)$schemaValues['battlepass_sacrifice_greset_reward'];
        }

        return self::validate($base);
    }
}
