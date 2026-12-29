<?php
declare(strict_types=1);
namespace WebEngine\Backend\Config;

use WebEngine\Backend\Game\CharacterClasses;

/**
 * Centralized Lookup Registry eliminating raw numeric IDs and magic numbers
 * across AdminCP configuration schemas.
 *
 * Maps system identifiers (Map IDs, Character Class codes, Staff Permission
 * Levels, Bitwise Permission Flags, Canonical Currencies, PvP Drop Modes,
 * and Account VIP Tiers) to human-readable display titles.
 */
final class LookupRegistry
{
    /** Standard MU Online World Map dictionary (Map ID => Human Label). */
    private const MAPS = [
        '0' => 'Lorencia — Safe Continent (Map 0)',
        '1' => 'Dungeon — Underground Labyrinth (Map 1)',
        '2' => 'Devias — Frozen Highlands (Map 2)',
        '3' => 'Noria — Elven Forest (Map 3)',
        '4' => 'LostTower — Cursed Spire (Map 4)',
        '6' => 'Arena / Stadium — Tournament Grounds (Map 6)',
        '7' => 'Atlans — Sunken Kingdom (Map 7)',
        '8' => 'Tarkan — Desert of Mutants (Map 8)',
        '9' => 'Devil Square — Event Arena (Map 9)',
        '10' => 'Icarus — Sky Dimension (Map 10)',
        '11' => 'Blood Castle I–VII — Bridge Siege (Map 11)',
        '18' => 'Chaos Castle I–VI — Survival Ring (Map 18)',
        '24' => 'Kalima I–VII — Kundun Sanctum (Map 24)',
        '30' => 'Valley of Loren — Castle Siege Frontier (Map 30)',
        '31' => 'Land of Trials — Guild Owner Hunting (Map 31)',
        '33' => 'Aida — Dark Forest (Map 33)',
        '34' => 'Crywolf Fortress — Balgass Defense (Map 34)',
        '37' => 'Kanturu Ruins — Maya Frontier (Map 37)',
        '38' => 'Kanturu Relics — Refinery Core (Map 38)',
        '41' => 'Barracks of Balgass — 3rd Quest Zone (Map 41)',
        '42' => 'Balgass Refuge — Dark Elf Sanctum (Map 42)',
        '51' => 'Elbeland — Summoner Homeland (Map 51)',
        '56' => 'Swamp of Calmness — Master Hunting (Map 56)',
        '57' => 'Raklion — Selupan Glacial Lair (Map 57)',
        '62' => 'Santa Town — Festive Village (Map 62)',
        '63' => 'Vulcanus — Duelist Sanctuary (Map 63)',
        '79' => 'Loren Market — Trade Hub (Map 79)',
        '80' => 'Karutan 1 — Scorched Canyon (Map 80)',
        '81' => 'Karutan 2 — Condra Depths (Map 81)',
    ];

    /** AdminCP Staff Access Roles (Role Level => Human Label). */
    private const ADMIN_ROLES = [
        '0' => 'Revoked — No AdminCP Access (Level 0)',
        '1' => 'Support Moderator — Tickets, News & Lookups (Level 1)',
        '50' => 'Game Administrator — Events, Rewards & Services (Level 50)',
        '100' => 'Platform Owner — Full Infrastructure & SDK Authority (Level 100)',
    ];

    /** Bitwise Operator Permission Flags (Bit Value => Metadata). */
    private const OPERATOR_PERMISSIONS = [
        1 => [
            'label' => 'View Audit & Diagnostic Logs',
            'badge' => 'Bit 0 (1)',
            'description' => 'Read access to system audit trails, error references, and connection telemetry.',
        ],
        2 => [
            'label' => 'Manage Account & IP Bans',
            'badge' => 'Bit 1 (2)',
            'description' => 'Issue or lift temporary and permanent account blocks and firewall CIDR bans.',
        ],
        4 => [
            'label' => 'Inspect & Edit Player Characters',
            'badge' => 'Bit 2 (4)',
            'description' => 'Open the OmniDragon Editor to inspect inventories, vaults, and character stats.',
        ],
        8 => [
            'label' => 'Configure Economy, Rates & Store',
            'badge' => 'Bit 3 (8)',
            'description' => 'Adjust experience/drop rates, Webshop packages, and Workshop crafting recipes.',
        ],
        16 => [
            'label' => 'Manage Staff Access & Security Policies',
            'badge' => 'Bit 4 (16)',
            'description' => 'Modify staff roles, API rate limits, and trusted proxy allowlists.',
        ],
        32 => [
            'label' => 'Execute Maintenance & Cache Wipes',
            'badge' => 'Bit 5 (32)',
            'description' => 'Trigger maintenance mode, flush schema/ranking caches, and run scheduled tasks.',
        ],
    ];

    /** Canonical Currency Vocabulary (Currency Key => Human Label). */
    private const CURRENCIES = [
        'wcoinc' => 'WCoinC — Cash Shop Primary Coin',
        'wcoinp' => 'WCoinP — In-Game Hunt Points',
        'goblinpoint' => 'Goblin Points — Loyalty & Event Bonus',
        'ruud' => 'Ruud — Mastery Priest James Currency',
        'zen' => 'Zen — Standard Character Gold',
        'credits' => 'Web Credits — Website Account Treasury',
    ];

    /** PvP / PK Item Drop Behavior Modes. */
    private const PVP_DROP_TYPES = [
        '0' => 'Disabled — Zero Item Drop on PvP Death',
        '1' => 'Inventory Bag Only — Equipped Gear Protected',
        '2' => 'Full Outlaw Drop — Bag & Equipment (Hardcore PK)',
        '3' => 'Zen & Consumables Only — Gear & Jewels Protected',
    ];

    /** Account VIP Membership Tiers. */
    private const ACCOUNT_GROUPS = [
        '0' => 'Standard Account — Free Player (Tier 0)',
        '1' => 'Bronze VIP — Starter Boost (Tier 1)',
        '2' => 'Silver VIP — Veteran Boost (Tier 2)',
        '3' => 'Gold VIP — Elite Boost (Tier 3)',
        '4' => 'Diamond VIP — Omniversal Patron (Tier 4)',
    ];

    /** Game Account Password Storage Formats. */
    private const PASSWORD_FORMATS = [
        'none' => 'Plaintext — Unhashed VARCHAR(10) (Server Type 0)',
        'wzmd5' => 'Webzen Binary MD5 — Standard VARBINARY(16) (Server Type 1)',
        'phpmd5' => 'Standard Hex MD5 — VARCHAR(32) Digest (Server Type 2)',
        'sha256' => 'Salted SHA-256 — IGCN VARBINARY/VARCHAR(64) (Server Type 3)',
    ];

    /** SQL Server PDO Driver Identifiers. */
    private const DATABASE_DRIVERS = [
        '3' => 'ODBC — SQL Server Native Client (Driver 3)',
        '2' => 'SQLSRV — Microsoft PHP Driver for SQL Server (Driver 2)',
        '1' => 'DBLIB — FreeTDS Cross-Platform Driver (Driver 1)',
    ];

    /** BattlePass & Commerce Warehouse Delivery Modes. */
    private const VAULT_DELIVERY_MODES = [
        'smart_auto' => 'Smart Auto-Binpack — Player Selected Vault with Overflow Fallback (Vaults 0–9)',
        'active_only' => 'Selected Vault Only — Strict Target Vault Without Overflow',
        'vault_0' => 'Main Warehouse Only — Primary Account Vault (Vault 0)',
    ];

    /** BattlePass Elite Pass Unlock Modes. */
    private const ELITE_UNLOCK_MODES = [
        'coins' => 'Coins Only — Standard Treasury Price',
        'vip' => 'VIP Only — Free Unlock for Eligible VIP Tier',
        'both' => 'VIP + Coins — Requires Both VIP Tier and Treasury Coins',
        'vip_discount' => 'Coins with Automatic VIP Percentage Discount',
        'free' => 'Free Unlock — Open to All Accounts',
    ];

    /** @var array<string,callable> */
    private array $dynamicResolvers = [];

    /**
     * @param array<string,callable> $dynamicResolvers Optional runtime resolvers (e.g. database/cache callbacks)
     */
    public function __construct(array $dynamicResolvers = [])
    {
        $this->dynamicResolvers = $dynamicResolvers;
    }

    /**
     * Register a dynamic lookup resolver (such as a live database or cache reader).
     */
    public function registerResolver(string $name, callable $resolver): void
    {
        $this->dynamicResolvers[$name] = $resolver;
    }

    /**
     * Return the map lookup dictionary, merging any deployment-specific custom map labels.
     *
     * @param array<int|string,string> $customMaps
     * @return array<string,string>
     */
    public static function maps(array $customMaps = []): array
    {
        $maps = self::MAPS;
        foreach ($customMaps as $id => $name) {
            $key = (string)$id;
            $label = trim((string)$name);
            if ($label !== '') {
                $maps[$key] = strpos($label, 'Map ') !== false ? $label : ($label . ' (Map ' . $key . ')');
            }
        }
        uksort($maps, static function (string $a, string $b): int {
            return (int)$a <=> (int)$b;
        });
        return $maps;
    }

    /**
     * Return human-readable character class choices backed by CharacterClasses.
     *
     * @param bool $baseClassesOnly When true, returns only base classes (codes divisible by 16)
     * @param array $deploymentClasses Optional deployment class overrides
     * @return array<string,string>
     */
    public static function classes(bool $baseClassesOnly = true, array $deploymentClasses = []): array
    {
        $choices = [];
        if ($baseClassesOnly) {
            foreach (CharacterClasses::families() as $code => $famName) {
                $resolved = CharacterClasses::resolve((int)$code, $deploymentClasses);
                $choices[(string)$code] = $resolved['name'] . ' [' . $resolved['short'] . ' · ID ' . $code . ']';
            }
            return $choices;
        }
        foreach (CharacterClasses::catalog() as $code => $entry) {
            $resolved = CharacterClasses::resolve((int)$code, $deploymentClasses);
            $choices[(string)$code] = $resolved['name'] . ' [' . $resolved['short'] . ' · ID ' . $code . ']';
        }
        return $choices;
    }

    /**
     * @return array<string,string>
     */
    public static function adminRoles(): array
    {
        return self::ADMIN_ROLES;
    }

    /**
     * @return array<int,array{label:string,badge:string,description:string}>
     */
    public static function operatorPermissions(): array
    {
        return self::OPERATOR_PERMISSIONS;
    }

    /**
     * @return array<string,string>
     */
    public static function currencies(): array
    {
        return self::CURRENCIES;
    }

    /**
     * @return array<string,string>
     */
    public static function pvpDropTypes(): array
    {
        return self::PVP_DROP_TYPES;
    }

    /**
     * @return array<string,string>
     */
    public static function accountGroups(): array
    {
        return self::ACCOUNT_GROUPS;
    }

    /**
     * @return array<string,string>
     */
    public static function passwordFormats(): array
    {
        return self::PASSWORD_FORMATS;
    }

    /**
     * @return array<string,string>
     */
    public static function databaseDrivers(): array
    {
        return self::DATABASE_DRIVERS;
    }

    /**
     * @return array<string,string>
     */
    public static function vaultDeliveryModes(): array
    {
        return self::VAULT_DELIVERY_MODES;
    }

    /**
     * @return array<string,string>
     */
    public static function eliteUnlockModes(): array
    {
        return self::ELITE_UNLOCK_MODES;
    }

    /**
     * Resolve an `options_source` definition into a normalized `value => label` or bitmask dictionary.
     *
     * Supports:
     * - String lookup keys: `'lookup:maps'`, `'lookup:classes'`, `'lookup:all_classes'`,
     *   `'lookup:admin_roles'`, `'lookup:operator_permissions'`, `'lookup:currencies'`,
     *   `'lookup:pvp_drop_types'`, `'lookup:account_groups'`, `'lookup:password_formats'`,
     *   `'lookup:database_drivers'`
     * - Structured array sources: `['type' => 'enum', 'options' => [...]]`,
     *   `['type' => 'lookup', 'key' => 'maps']`, `['type' => 'callback', 'callable' => ...]`,
     *   `['type' => 'cache', 'path' => ...]`
     * - Direct associative option arrays: `['key' => 'Label']`
     *
     * @param string|array|null $source
     * @return array
     */
    public function resolveOptions($source): array
    {
        if ($source === null || $source === '') {
            return [];
        }
        if (is_string($source)) {
            $key = strpos($source, 'lookup:') === 0 ? substr($source, 7) : $source;
            return $this->resolveNamedDictionary($key);
        }
        if (is_array($source)) {
            $sourceType = $source['type'] ?? null;
            if ($sourceType === 'enum' && isset($source['options']) && is_array($source['options'])) {
                return $source['options'];
            }
            if ($sourceType === 'lookup' && isset($source['key']) && is_string($source['key'])) {
                return $this->resolveNamedDictionary($source['key']);
            }
            if ($sourceType === 'callback' && isset($source['callable']) && is_callable($source['callable'])) {
                $result = ($source['callable'])();
                return is_array($result) ? $result : [];
            }
            if ($sourceType === 'cache' && isset($source['path']) && is_string($source['path']) && is_file($source['path'])) {
                $raw = @file_get_contents($source['path']);
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
                return [];
            }
            return $source;
        }
        return [];
    }

    /**
     * Resolve a named dictionary by key.
     */
    public function resolveNamedDictionary(string $key): array
    {
        if (isset($this->dynamicResolvers[$key])) {
            $resolved = ($this->dynamicResolvers[$key])();
            if (is_array($resolved) && $resolved !== []) {
                return $resolved;
            }
        }
        switch ($key) {
            case 'maps':
                return self::maps();
            case 'classes':
                return self::classes(true);
            case 'all_classes':
                return self::classes(false);
            case 'admin_roles':
                return self::adminRoles();
            case 'operator_permissions':
                return self::operatorPermissions();
            case 'currencies':
                return self::currencies();
            case 'pvp_drop_types':
                return self::pvpDropTypes();
            case 'account_groups':
                return self::accountGroups();
            case 'password_formats':
                return self::passwordFormats();
            case 'database_drivers':
                return self::databaseDrivers();
            case 'vault_delivery_modes':
                return self::vaultDeliveryModes();
            case 'elite_unlock_modes':
                return self::eliteUnlockModes();
            default:
                throw new \InvalidArgumentException('Unknown lookup dictionary: ' . $key);
        }
    }

    /**
     * Decode a stored integer bitmask into an array of active integer bit flags.
     *
     * @param int $mask Stored integer bitmask (e.g. 31)
     * @param array<int|string,mixed> $availableFlags Allowed flag keys (1, 2, 4, 8, 16, ...)
     * @return int[] Active flag values in ascending bit order
     */
    public static function decodeBitmask(int $mask, array $availableFlags = []): array
    {
        if ($mask <= 0) {
            return [];
        }
        $flags = $availableFlags !== [] ? array_keys($availableFlags) : array_keys(self::OPERATOR_PERMISSIONS);
        $active = [];
        foreach ($flags as $bit) {
            $bitInt = (int)$bit;
            if ($bitInt > 0 && ($mask & $bitInt) === $bitInt) {
                $active[] = $bitInt;
            }
        }
        return $active;
    }

    /**
     * Encode an array of selected bit flag checkboxes into a single stored bitwise integer.
     *
     * @param array<int,int|string> $selectedFlags Submitted checkbox values
     * @param array<int|string,mixed> $availableFlags Allowed flag dictionary
     */
    public static function encodeBitmask(array $selectedFlags, array $availableFlags = []): int
    {
        $flags = $availableFlags !== [] ? $availableFlags : self::OPERATOR_PERMISSIONS;
        $allowed = [];
        foreach (array_keys($flags) as $bit) {
            $allowed[(int)$bit] = true;
        }
        $mask = 0;
        foreach ($selectedFlags as $rawBit) {
            if (!is_int($rawBit) && (!is_string($rawBit) || !preg_match('/^\d+$/D', $rawBit))) {
                throw new \DomainException('Bitmask permission flags must be positive integers.');
            }
            $bit = (int)$rawBit;
            if (!isset($allowed[$bit])) {
                throw new \DomainException('Unknown permission bit flag: ' . $bit);
            }
            $mask |= $bit;
        }
        return $mask;
    }
}
