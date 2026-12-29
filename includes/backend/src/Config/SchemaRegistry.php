<?php
declare(strict_types=1);
namespace WebEngine\Backend\Config;

/**
 * Decoupled Configuration Schema Registry & Preset Catalog.
 *
 * Defines every configurable parameter with rich metadata:
 * - `id`: Machine key stored in configuration file or database table
 * - `label`: Human-readable display title
 * - `description`: Plain-language explanation & operational notes
 * - `category` & `group`: Logical tab and collapsible card section
 * - `type`: UI control (`switch`, `select`, `search_select`, `slider`, `range_number`,
 *           `tag_input`, `multi_select`, `bitmask`, `text`, `textarea`, `url`, `secret`)
 * - `options_source`: LookupRegistry key, static enum array, or dynamic callback/cache
 * - `default`: Safe fallback value
 * - `depends_on`: Conditional visibility rule (`['field' => ..., 'operator' => ..., 'value' => ...]`)
 * - `validation`: Server-side & client-side constraints (`min`, `max`, `step`, `regex`, `type`)
 * - `unit`: Human unit badge (`multiplier x`, `%`, `seconds`, `ms`, `cells`, `points`, `port`)
 * - `impact`: Operational risk badge and pre-save confirmation prompt
 */
final class SchemaRegistry
{
    /** @var array<string,array> */
    private array $definitions = [];

    /** @var array<string,array{label:string,description:string,badge:string,values:array<string,mixed>}> */
    private array $presets = [];

    public function __construct(array $definitions = [], array $presets = [])
    {
        $this->definitions = $definitions !== [] ? self::normalizeAll($definitions) : self::defaultDefinitions();
        $this->presets = $presets !== [] ? $presets : self::defaultPresets();
    }

    /**
     * Canonical schema definitions covering Rates & Progression, Events & Drops,
     * Security & Access, and Network & Database.
     *
     * @return array<string,array>
     */
    public static function defaultDefinitions(): array
    {
        return self::normalizeAll([
            [
                'id' => 'server_exp_rate',
                'label' => 'Base Experience Multiplier',
                'description' => 'Controls standard monster experience gain across all non-event maps. Higher multipliers accelerate character leveling toward Reset thresholds.',
                'category' => 'Rates & Progression',
                'group' => 'Experience & Economy Rates',
                'type' => 'slider',
                'unit' => 'multiplier x',
                'options_source' => null,
                'default' => 100,
                'depends_on' => null,
                'validation' => [
                    'type' => 'int',
                    'min' => 1,
                    'max' => 10000,
                    'step' => 1,
                    'required' => true,
                ],
            ],
            [
                'id' => 'primary_reward_currency',
                'label' => 'Primary Reset & Event Reward Currency',
                'description' => 'Select the canonical treasury currency credited when players complete character resets, seasonal events, or community milestones.',
                'category' => 'Rates & Progression',
                'group' => 'Experience & Economy Rates',
                'type' => 'select',
                'options_source' => 'lookup:currencies',
                'default' => 'wcoinc',
                'depends_on' => null,
                'validation' => [
                    'type' => 'enum',
                    'required' => true,
                ],
            ],
            [
                'id' => 'drop_system_enabled',
                'label' => 'Custom Item Drop Override System',
                'description' => 'Enable custom global item drop probability and PvP outlaw drop rules. When disabled, the server uses base emulator MonsterSetBase tables.',
                'category' => 'Events & Drops',
                'group' => 'Item Drop & PvP Mechanics',
                'type' => 'switch',
                'options_source' => null,
                'default' => true,
                'depends_on' => null,
                'validation' => [
                    'type' => 'bool',
                    'required' => true,
                ],
            ],
            [
                'id' => 'global_item_drop_rate',
                'label' => 'Global Item Drop Probability',
                'description' => 'Percentage chance that a defeated monster drops an item or Zen bundle when Custom Item Drop Override is active.',
                'category' => 'Events & Drops',
                'group' => 'Item Drop & PvP Mechanics',
                'type' => 'slider',
                'unit' => '%',
                'options_source' => null,
                'default' => 30,
                'depends_on' => [
                    'field' => 'drop_system_enabled',
                    'operator' => '==',
                    'value' => true,
                ],
                'validation' => [
                    'type' => 'int',
                    'min' => 1,
                    'max' => 100,
                    'step' => 1,
                    'required' => true,
                ],
            ],
            [
                'id' => 'pvp_drop_type',
                'label' => 'PvP Outlaw (PK) Drop Behavior',
                'description' => 'Determines whether Outlaw characters (PK Level 4+) drop items when defeated in non-safe zones.',
                'category' => 'Events & Drops',
                'group' => 'Item Drop & PvP Mechanics',
                'type' => 'select',
                'options_source' => 'lookup:pvp_drop_types',
                'default' => '0',
                'depends_on' => [
                    'field' => 'drop_system_enabled',
                    'operator' => '==',
                    'value' => true,
                ],
                'validation' => [
                    'type' => 'enum',
                    'required' => true,
                ],
            ],
            [
                'id' => 'default_respawn_map_id',
                'label' => 'Safe Unstick & Reset Sanctuary Map',
                'description' => 'Searchable world map selector where stuck or freshly reset characters are teleported. Replaces bare numeric Map IDs.',
                'category' => 'Events & Drops',
                'group' => 'World & Class Eligibility',
                'type' => 'search_select',
                'options_source' => 'lookup:maps',
                'default' => '0',
                'depends_on' => null,
                'validation' => [
                    'type' => 'enum',
                    'required' => true,
                ],
            ],
            [
                'id' => 'allowed_class_evolutions',
                'label' => 'Eligible Character Classes for Class Change',
                'description' => 'Choose which base character classes players may switch into through the Character Panel.',
                'category' => 'Events & Drops',
                'group' => 'World & Class Eligibility',
                'type' => 'multi_select',
                'options_source' => 'lookup:classes',
                'default' => ['0', '16', '32', '48', '64'],
                'depends_on' => null,
                'validation' => [
                    'type' => 'array',
                    'min_items' => 1,
                    'max_items' => 16,
                    'required' => true,
                ],
            ],
            [
                'id' => 'moderator_permission_mask',
                'label' => 'Staff Moderator Permission Bitmask',
                'description' => 'Toggle granular staff capabilities visually. Selected checkboxes automatically serialize into a single bitwise integer without manual binary calculation.',
                'category' => 'Security & Access',
                'group' => 'Staff Permissions & Firewall',
                'type' => 'bitmask',
                'options_source' => 'lookup:operator_permissions',
                'unit' => 'bitmask',
                'default' => 7,
                'depends_on' => null,
                'validation' => [
                    'type' => 'bitmask',
                    'min' => 0,
                    'max' => 63,
                    'required' => true,
                ],
            ],
            [
                'id' => 'session_inactivity_timeout',
                'label' => 'Session Inactivity Timeout',
                'description' => 'Duration of inactivity before an authenticated player or staff browser session is automatically signed out.',
                'category' => 'Security & Access',
                'group' => 'Staff Permissions & Firewall',
                'type' => 'range_number',
                'unit' => 'seconds',
                'options_source' => null,
                'default' => 3600,
                'depends_on' => null,
                'validation' => [
                    'type' => 'int',
                    'min' => 300,
                    'max' => 86400,
                    'step' => 60,
                    'required' => true,
                ],
            ],
            [
                'id' => 'ip_blacklist_cidrs',
                'label' => 'Blocked IP & CIDR Firewall List',
                'description' => 'List of IPv4/IPv6 addresses or CIDR blocks denied access to account authentication and public API routes.',
                'category' => 'Security & Access',
                'group' => 'Staff Permissions & Firewall',
                'type' => 'tag_input',
                'options_source' => null,
                'default' => [],
                'depends_on' => null,
                'validation' => [
                    'type' => 'tags',
                    'regex' => '/^[0-9a-fA-F:.\-\/]{3,49}$/D',
                    'max_items' => 100,
                    'required' => false,
                ],
            ],
            [
                'id' => 'game_server_port',
                'label' => 'GameServer Primary TCP Port',
                'description' => 'TCP port probed by live server status checks and connection routing (standard MU GameServer port is 55901).',
                'category' => 'Network & Database',
                'group' => 'Game Server Endpoint & Lifecycle',
                'type' => 'range_number',
                'unit' => 'port',
                'options_source' => null,
                'default' => 55901,
                'depends_on' => null,
                'impact' => [
                    'level' => 'warning',
                    'badge' => 'Live Port Re-bind',
                    'confirm' => 'Re-binding the GameServer TCP port immediately changes live status probes. Proceed?',
                ],
                'validation' => [
                    'type' => 'int',
                    'min' => 1024,
                    'max' => 65535,
                    'step' => 1,
                    'required' => true,
                ],
            ],
            [
                'id' => 'reset_clear_inventory_mode',
                'label' => 'Wipe Character Inventory on Reset',
                'description' => 'DANGER: When enabled, performing a character reset permanently deletes equipped and carried inventory items unless stored in the Warehouse Vault.',
                'category' => 'Network & Database',
                'group' => 'Game Server Endpoint & Lifecycle',
                'type' => 'switch',
                'options_source' => null,
                'default' => false,
                'depends_on' => null,
                'impact' => [
                    'level' => 'danger',
                    'badge' => 'Destructive Item Wipe',
                    'confirm' => 'CRITICAL WARNING: Enabling Wipe Character Inventory on Reset will permanently destroy unvaulted player equipment on reset. Confirm this change?',
                    'require_confirm' => true,
                ],
                'validation' => [
                    'type' => 'bool',
                    'required' => true,
                ],
            ],
            [
                'id' => 'server_announcement_banner',
                'label' => 'Global Realm Notice Banner',
                'description' => 'Plain-text operational notice displayed at the top of the player control panel. Leave empty to hide.',
                'category' => 'Network & Database',
                'group' => 'Game Server Endpoint & Lifecycle',
                'type' => 'text',
                'options_source' => null,
                'default' => 'Season 6 — All realms online and protected.',
                'depends_on' => null,
                'validation' => [
                    'type' => 'string',
                    'max' => 160,
                    'regex' => '/^[^\x00-\x1f\x7f]*$/u',
                    'required' => false,
                ],
            ],
        ]);
    }

    /**
     * Preset Quick-Loader profiles for one-click configuration staging.
     *
     * @return array<string,array{label:string,description:string,badge:string,values:array<string,mixed>}>
     */
    public static function defaultPresets(): array
    {
        return [
            'development' => [
                'label' => 'Development / Test Sandbox',
                'description' => 'Accelerated 1000x progression, 80% drop chance, full staff diagnostics (bitmask 63), and zero destructive penalties.',
                'badge' => 'Sandbox · 1000x',
                'values' => [
                    'server_exp_rate' => 1000,
                    'primary_reward_currency' => 'wcoinc',
                    'drop_system_enabled' => true,
                    'global_item_drop_rate' => 80,
                    'pvp_drop_type' => '0',
                    'default_respawn_map_id' => '0',
                    'allowed_class_evolutions' => ['0', '16', '32', '48', '64', '80', '96'],
                    'moderator_permission_mask' => 63,
                    'session_inactivity_timeout' => 28800,
                    'game_server_port' => 55901,
                    'reset_clear_inventory_mode' => false,
                ],
            ],
            'production_classic' => [
                'label' => 'Production Classic (Low-Rate)',
                'description' => 'Authentic 10x classic progression, 20% item drop rate, least-privilege moderator permissions (bitmask 7), and strict 1-hour session timeout.',
                'badge' => 'Classic · 10x',
                'values' => [
                    'server_exp_rate' => 10,
                    'primary_reward_currency' => 'goblinpoint',
                    'drop_system_enabled' => true,
                    'global_item_drop_rate' => 20,
                    'pvp_drop_type' => '1',
                    'default_respawn_map_id' => '0',
                    'allowed_class_evolutions' => ['0', '16', '32', '48', '64'],
                    'moderator_permission_mask' => 7,
                    'session_inactivity_timeout' => 3600,
                    'game_server_port' => 55901,
                    'reset_clear_inventory_mode' => false,
                ],
            ],
            'high_rate_speed' => [
                'label' => 'High-Rate Speed Server',
                'description' => 'Fast-paced 5000x seasonal speed server, 60% drop chance, Arena tournament respawn (Map 6), and WCoinP hunt rewards.',
                'badge' => 'Speed · 5000x',
                'values' => [
                    'server_exp_rate' => 5000,
                    'primary_reward_currency' => 'wcoinp',
                    'drop_system_enabled' => true,
                    'global_item_drop_rate' => 60,
                    'pvp_drop_type' => '3',
                    'default_respawn_map_id' => '6',
                    'allowed_class_evolutions' => ['0', '16', '32', '48', '64', '80', '96'],
                    'moderator_permission_mask' => 15,
                    'session_inactivity_timeout' => 7200,
                    'game_server_port' => 55901,
                    'reset_clear_inventory_mode' => false,
                ],
            ],
        ];
    }

    /**
     * Construct a SchemaRegistry pre-loaded with BattlePass (Altar of Ascension) metadata and presets.
     */
    public static function forBattlePass(): self
    {
        return new self(self::battlePassDefinitions(), self::battlePassPresets());
    }

    /**
     * Schema-driven configuration definitions for the BattlePass (Altar of Ascension) module.
     *
     * @return array<string,array>
     */
    public static function battlePassDefinitions(): array
    {
        return self::normalizeAll([
            [
                'id' => 'battlepass_is_active',
                'label' => 'Enable BattlePass (Altar of Ascension)',
                'description' => 'Master switch controlling public visibility and live transactions for the seasonal 40-tier BattlePass.',
                'category' => 'Season & Delivery',
                'group' => 'Seasonal Lifecycle & Warehouse Delivery',
                'type' => 'switch',
                'default' => true,
                'validation' => ['type' => 'bool', 'required' => true],
            ],
            [
                'id' => 'battlepass_season_id',
                'label' => 'Active Season Number',
                'description' => 'Numeric identifier for the current season ledger (1–9999). Incrementing this starts a fresh progression ledger for all accounts.',
                'category' => 'Season & Delivery',
                'group' => 'Seasonal Lifecycle & Warehouse Delivery',
                'type' => 'range_number',
                'unit' => 'season',
                'default' => 1,
                'depends_on' => ['field' => 'battlepass_is_active', 'operator' => '==', 'value' => true],
                'impact' => [
                    'level' => 'warning',
                    'badge' => 'Season Ledger Switch',
                    'confirm' => 'Changing the Season Number switches all players to a new seasonal progression ledger. Proceed?',
                ],
                'validation' => [
                    'type' => 'int',
                    'min' => 1,
                    'max' => 9999,
                    'step' => 1,
                    'required' => true,
                ],
            ],
            [
                'id' => 'battlepass_xp_per_tier',
                'label' => 'Ascension XP Required Per Tier',
                'description' => 'Amount of BattlePass XP required to advance one tier across the 40-tier reward track.',
                'category' => 'Season & Delivery',
                'group' => 'Seasonal Lifecycle & Warehouse Delivery',
                'type' => 'slider',
                'unit' => 'XP',
                'default' => 1000,
                'depends_on' => ['field' => 'battlepass_is_active', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'int', 'min' => 100, 'max' => 100000, 'step' => 50, 'required' => true],
            ],
            [
                'id' => 'battlepass_require_offline',
                'label' => 'Require Offline Account Before Mutation',
                'description' => 'Enforce strict MEMB_STAT ConnectStat = 0 verification inside the transaction before sacrificing character stats or delivering items.',
                'category' => 'Season & Delivery',
                'group' => 'Seasonal Lifecycle & Warehouse Delivery',
                'type' => 'switch',
                'default' => true,
                'depends_on' => ['field' => 'battlepass_is_active', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'bool', 'required' => true],
            ],
            [
                'id' => 'battlepass_delivery_vault_mode',
                'label' => 'Warehouse Item Delivery Target Mode',
                'description' => 'Controls whether claimed item rewards auto-overflow across unlocked Extended Vaults (0–9), stay strictly in the selected vault, or target Main Vault (0).',
                'category' => 'Season & Delivery',
                'group' => 'Seasonal Lifecycle & Warehouse Delivery',
                'type' => 'select',
                'options_source' => 'lookup:vault_delivery_modes',
                'default' => 'smart_auto',
                'depends_on' => ['field' => 'battlepass_is_active', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'enum', 'required' => true],
            ],
            [
                'id' => 'battlepass_elite_enabled',
                'label' => 'Enable Elite Pass Premium Track',
                'description' => 'Allow players to unlock and claim rewards from the 40-tier Elite Pass track.',
                'category' => 'Elite Pass & VIP Rules',
                'group' => 'Elite Track Unlock & Pricing',
                'type' => 'switch',
                'default' => true,
                'depends_on' => ['field' => 'battlepass_is_active', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'bool', 'required' => true],
            ],
            [
                'id' => 'battlepass_elite_unlock_mode',
                'label' => 'Elite Pass Unlock Requirement Mode',
                'description' => 'Determines whether unlocking the Elite Pass requires treasury coins, VIP tier eligibility, both, or coins with a VIP discount.',
                'category' => 'Elite Pass & VIP Rules',
                'group' => 'Elite Track Unlock & Pricing',
                'type' => 'select',
                'options_source' => 'lookup:elite_unlock_modes',
                'default' => 'coins',
                'depends_on' => ['field' => 'battlepass_elite_enabled', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'enum', 'required' => true],
            ],
            [
                'id' => 'battlepass_elite_currency',
                'label' => 'Elite Pass Treasury Currency',
                'description' => 'Select the canonical currency deducted when unlocking the Elite Pass.',
                'category' => 'Elite Pass & VIP Rules',
                'group' => 'Elite Track Unlock & Pricing',
                'type' => 'select',
                'options_source' => 'lookup:currencies',
                'allow_saved' => true,
                'default' => 'wcoinc',
                'depends_on' => ['field' => 'battlepass_elite_unlock_mode', 'operator' => 'in', 'value' => ['coins', 'both', 'vip_discount']],
                'validation' => ['type' => 'enum', 'required' => true],
            ],
            [
                'id' => 'battlepass_elite_price',
                'label' => 'Elite Pass Base Unlock Price',
                'description' => 'Base treasury coin cost to unlock the Elite Pass for the active season.',
                'category' => 'Elite Pass & VIP Rules',
                'group' => 'Elite Track Unlock & Pricing',
                'type' => 'range_number',
                'unit' => 'points',
                'default' => 1500,
                'depends_on' => ['field' => 'battlepass_elite_unlock_mode', 'operator' => 'in', 'value' => ['coins', 'both', 'vip_discount']],
                'validation' => ['type' => 'int', 'min' => 0, 'max' => 2000000000, 'step' => 1, 'required' => true],
            ],
            [
                'id' => 'battlepass_elite_min_vip_level',
                'label' => 'Minimum VIP Membership Tier',
                'description' => 'Minimum Account VIP Tier required for VIP-only unlock, combined VIP+Coins unlock, or automatic VIP discount.',
                'category' => 'Elite Pass & VIP Rules',
                'group' => 'Elite Track Unlock & Pricing',
                'type' => 'select',
                'options_source' => 'lookup:account_groups',
                'default' => '1',
                'depends_on' => ['field' => 'battlepass_elite_unlock_mode', 'operator' => 'in', 'value' => ['vip', 'both', 'vip_discount']],
                'validation' => ['type' => 'enum', 'required' => true],
            ],
            [
                'id' => 'battlepass_vip_discount_percent',
                'label' => 'VIP Unlock Discount Percentage',
                'description' => 'Percentage discount applied to the Elite Pass price when an eligible VIP player unlocks in VIP Discount mode.',
                'category' => 'Elite Pass & VIP Rules',
                'group' => 'Elite Track Unlock & Pricing',
                'type' => 'slider',
                'unit' => '%',
                'default' => 25,
                'depends_on' => ['field' => 'battlepass_elite_unlock_mode', 'operator' => '==', 'value' => 'vip_discount'],
                'validation' => ['type' => 'int', 'min' => 0, 'max' => 100, 'step' => 1, 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_exp_enabled',
                'label' => 'Enable Character Level / EXP Sacrifice',
                'description' => 'Allow players to sacrifice a max-level character back to level 1 in exchange for BattlePass XP.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'switch',
                'default' => true,
                'validation' => ['type' => 'bool', 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_exp_min_level',
                'label' => 'Minimum Character Level for EXP Sacrifice',
                'description' => 'Character level required before a player can offer an EXP sacrifice at the Altar.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'range_number',
                'unit' => 'level',
                'default' => 400,
                'depends_on' => ['field' => 'battlepass_sacrifice_exp_enabled', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'int', 'min' => 1, 'max' => 2000, 'step' => 1, 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_exp_reward',
                'label' => 'BattlePass XP Granted Per Level Sacrifice',
                'description' => 'Ascension XP credited when a character sacrifices its level at the Altar.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'range_number',
                'unit' => 'XP',
                'default' => 450,
                'depends_on' => ['field' => 'battlepass_sacrifice_exp_enabled', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'int', 'min' => 1, 'max' => 1000000, 'step' => 10, 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_reset_enabled',
                'label' => 'Enable Character Reset Sacrifice',
                'description' => 'Allow players to sacrifice character Resets in exchange for BattlePass XP.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'switch',
                'default' => true,
                'validation' => ['type' => 'bool', 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_reset_cost',
                'label' => 'Resets Consumed Per Sacrifice',
                'description' => 'Number of character Resets deducted per Reset sacrifice.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'range_number',
                'unit' => 'resets',
                'default' => 1,
                'depends_on' => ['field' => 'battlepass_sacrifice_reset_enabled', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'int', 'min' => 1, 'max' => 1000, 'step' => 1, 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_reset_reward',
                'label' => 'BattlePass XP Granted Per Reset Sacrifice',
                'description' => 'Ascension XP credited when a character sacrifices Resets.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'range_number',
                'unit' => 'XP',
                'default' => 1200,
                'depends_on' => ['field' => 'battlepass_sacrifice_reset_enabled', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'int', 'min' => 1, 'max' => 1000000, 'step' => 50, 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_greset_enabled',
                'label' => 'Enable Grand Reset Sacrifice',
                'description' => 'Allow players to sacrifice character Grand Resets in exchange for high-value BattlePass XP.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'switch',
                'default' => true,
                'validation' => ['type' => 'bool', 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_greset_cost',
                'label' => 'Grand Resets Consumed Per Sacrifice',
                'description' => 'Number of character Grand Resets deducted per Grand Reset sacrifice.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'range_number',
                'unit' => 'grand resets',
                'default' => 1,
                'depends_on' => ['field' => 'battlepass_sacrifice_greset_enabled', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'int', 'min' => 1, 'max' => 500, 'step' => 1, 'required' => true],
            ],
            [
                'id' => 'battlepass_sacrifice_greset_reward',
                'label' => 'BattlePass XP Granted Per Grand Reset Sacrifice',
                'description' => 'Ascension XP credited when a character sacrifices Grand Resets.',
                'category' => 'Altar Sacrifices',
                'group' => 'Altar of Ascension Conversion Rates',
                'type' => 'range_number',
                'unit' => 'XP',
                'default' => 5000,
                'depends_on' => ['field' => 'battlepass_sacrifice_greset_enabled', 'operator' => '==', 'value' => true],
                'validation' => ['type' => 'int', 'min' => 1, 'max' => 1000000, 'step' => 100, 'required' => true],
            ],
        ]);
    }

    /**
     * Preset profiles for BattlePass seasonal balancing.
     *
     * @return array<string,array{label:string,description:string,badge:string,values:array<string,mixed>}>
     */
    public static function battlePassPresets(): array
    {
        return [
            'standard_season' => [
                'label' => 'Standard Seasonal Altar (1000 XP/Tier)',
                'description' => 'Balanced 40-tier progression with 1500 WCoinC Elite Pass and all three Altar sacrifices enabled.',
                'badge' => 'Balanced · 1000 XP',
                'values' => [
                    'battlepass_is_active' => true,
                    'battlepass_season_id' => 1,
                    'battlepass_xp_per_tier' => 1000,
                    'battlepass_require_offline' => true,
                    'battlepass_delivery_vault_mode' => 'smart_auto',
                    'battlepass_elite_enabled' => true,
                    'battlepass_elite_unlock_mode' => 'coins',
                    'battlepass_elite_currency' => 'wcoinc',
                    'battlepass_elite_price' => 1500,
                    'battlepass_sacrifice_exp_enabled' => true,
                    'battlepass_sacrifice_exp_min_level' => 400,
                    'battlepass_sacrifice_exp_reward' => 450,
                    'battlepass_sacrifice_reset_enabled' => true,
                    'battlepass_sacrifice_reset_cost' => 1,
                    'battlepass_sacrifice_reset_reward' => 1200,
                    'battlepass_sacrifice_greset_enabled' => true,
                    'battlepass_sacrifice_greset_cost' => 1,
                    'battlepass_sacrifice_greset_reward' => 5000,
                ],
            ],
            'vip_patron_season' => [
                'label' => 'VIP Patron Discount Season',
                'description' => 'Coins unlock with automatic 25% discount for Bronze+ VIP accounts and Main Warehouse delivery.',
                'badge' => 'VIP Discount · 25%',
                'values' => [
                    'battlepass_is_active' => true,
                    'battlepass_season_id' => 1,
                    'battlepass_xp_per_tier' => 1000,
                    'battlepass_require_offline' => true,
                    'battlepass_delivery_vault_mode' => 'vault_0',
                    'battlepass_elite_enabled' => true,
                    'battlepass_elite_unlock_mode' => 'vip_discount',
                    'battlepass_elite_currency' => 'wcoinc',
                    'battlepass_elite_price' => 2000,
                    'battlepass_elite_min_vip_level' => '1',
                    'battlepass_vip_discount_percent' => 25,
                ],
            ],
        ];
    }

    /**
     * Normalize an array of schema entries (keyed by id or list of objects) into canonical metadata.
     *
     * @return array<string,array>
     */
    public static function normalizeAll(array $schema): array
    {
        $normalized = [];
        foreach ($schema as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $id = isset($entry['id']) && is_string($entry['id']) && $entry['id'] !== ''
                ? $entry['id']
                : (is_string($key) ? $key : '');
            if ($id === '') {
                continue;
            }
            $normalized[$id] = self::normalizeEntry($id, $entry);
        }
        return $normalized;
    }

    /**
     * Normalize a single field definition so legacy and modern schemas share one contract.
     */
    public static function normalizeEntry(string $id, array $entry): array
    {
        $rawType = strtolower((string)($entry['type'] ?? 'text'));
        $typeAliases = [
            'bool' => 'switch',
            'boolean' => 'switch',
            'choice' => 'select',
            'dropdown' => 'select',
            'int' => 'range_number',
        ];
        $type = $typeAliases[$rawType] ?? $rawType;

        $validation = is_array($entry['validation'] ?? null) ? $entry['validation'] : [];
        foreach (['min', 'max', 'step', 'regex', 'required', 'min_items', 'max_items'] as $constraint) {
            if (array_key_exists($constraint, $entry) && !array_key_exists($constraint, $validation)) {
                $validation[$constraint] = $entry[$constraint];
            }
        }
        if (!isset($validation['required'])) {
            $validation['required'] = true;
        }

        $optionsSource = $entry['options_source'] ?? null;
        if ($optionsSource === null && isset($entry['choices']) && is_array($entry['choices'])) {
            $optionsSource = ['type' => 'enum', 'options' => $entry['choices']];
        }

        $dependsOn = null;
        if (is_array($entry['depends_on'] ?? null) && isset($entry['depends_on']['field'])) {
            $dependsOn = [
                'field' => (string)$entry['depends_on']['field'],
                'operator' => (string)($entry['depends_on']['operator'] ?? '=='),
                'value' => $entry['depends_on']['value'] ?? true,
            ];
        } elseif (is_string($entry['depends_on'] ?? null) && $entry['depends_on'] !== '') {
            $dependsOn = [
                'field' => $entry['depends_on'],
                'operator' => '==',
                'value' => true,
            ];
        }

        $impact = null;
        if (is_array($entry['impact'] ?? null)) {
            $impact = [
                'level' => (string)($entry['impact']['level'] ?? 'warning'),
                'badge' => (string)($entry['impact']['badge'] ?? 'High Impact'),
                'confirm' => (string)($entry['impact']['confirm'] ?? ''),
                'require_confirm' => !empty($entry['impact']['require_confirm']),
            ];
        }

        return [
            'id' => $id,
            'label' => (string)($entry['label'] ?? ucwords(str_replace('_', ' ', $id))),
            'description' => (string)($entry['description'] ?? ''),
            'category' => (string)($entry['category'] ?? 'General Settings'),
            'group' => (string)($entry['group'] ?? 'Core Parameters'),
            'type' => $type,
            'raw_type' => $rawType,
            'options_source' => $optionsSource,
            'allow_saved' => (bool)($entry['allow_saved'] ?? false),
            'default' => $entry['default'] ?? ($type === 'switch' ? false : ($type === 'multi_select' || $type === 'tag_input' ? [] : '')),
            'depends_on' => $dependsOn,
            'validation' => $validation,
            'unit' => isset($entry['unit']) ? (string)$entry['unit'] : null,
            'impact' => $impact,
        ];
    }

    /**
     * @return array<string,array>
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * Return default values for all registered settings.
     *
     * @return array<string,mixed>
     */
    public function defaults(): array
    {
        $defaults = [];
        foreach ($this->definitions as $id => $definition) {
            $defaults[$id] = $definition['default'];
        }
        return $defaults;
    }

    /**
     * @return array<string,array{label:string,description:string,badge:string,values:array<string,mixed>}>
     */
    public function presets(): array
    {
        return $this->presets;
    }

    /**
     * Group schema definitions into a 2-level hierarchy: `category => group => id => definition`.
     *
     * @return array<string,array<string,array<string,array>>>
     */
    public function grouped(): array
    {
        $tree = [];
        foreach ($this->definitions as $id => $definition) {
            $category = $definition['category'];
            $group = $definition['group'];
            if (!isset($tree[$category])) {
                $tree[$category] = [];
            }
            if (!isset($tree[$category][$group])) {
                $tree[$category][$group] = [];
            }
            $tree[$category][$group][$id] = $definition;
        }
        return $tree;
    }

    /**
     * Evaluate whether a field's `depends_on` condition is satisfied by the given values map.
     *
     * @param array $definition Normalized field definition
     * @param array<string,mixed> $values Current/submitted field values
     */
    public static function isDependencyMet(array $definition, array $values): bool
    {
        $rule = $definition['depends_on'] ?? null;
        if (!is_array($rule) || empty($rule['field'])) {
            return true;
        }
        $targetField = (string)$rule['field'];
        $actual = $values[$targetField] ?? null;
        $expected = $rule['value'] ?? true;
        $operator = (string)($rule['operator'] ?? '==');

        if (is_bool($expected)) {
            $actualBool = in_array($actual, [true, 1, '1', 'true', 'on'], true);
            return $operator === '!=' ? ($actualBool !== $expected) : ($actualBool === $expected);
        }
        if ($operator === 'in' && is_array($expected)) {
            return in_array((string)$actual, array_map('strval', $expected), true);
        }
        if ($operator === '!=') {
            return (string)$actual !== (string)$expected;
        }
        if ($operator === '>') {
            return (float)$actual > (float)$expected;
        }
        if ($operator === '>=') {
            return (float)$actual >= (float)$expected;
        }
        if ($operator === '<') {
            return (float)$actual < (float)$expected;
        }
        return (string)$actual === (string)$expected;
    }
}
