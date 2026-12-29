<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\BattlePass;

use WebEngine\Backend\Commerce\Config\BattlePassSettings;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemCompatibilityValidator;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Commerce\VipConfiguration;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\BattlePassSchema;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;
use WebEngine\Backend\Database\Universal\Commerce\SqlIdentifier;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;

/**
 * Production BattlePass Domain Service.
 *
 * Orchestrates:
 *  - 40-Tier reward hydration with live MU Online item images and `.mu-item-tooltip` HTML payloads.
 *  - Configurable Elite Pass access gates (`coins`, `vip`, `both`, `vip_discount`, `free`).
 *  - Transactional, offline-enforced character sacrifices (EXP, Resets, Grand Resets).
 *  - Collision-safe 2D warehouse bin-packing item delivery and currency reward payouts.
 */
final class BattlePassService
{
    private ?SqlConnectionInterface $db;
    private ?DatabaseAdapterInterface $adapter;
    private ?ItemCodecInterface $codec;
    private ItemCatalogService $itemCatalog;
    private ItemTooltipService $tooltip;
    private ?ItemCompatibilityValidator $validator;
    private ?MultiWarehouseService $multiWarehouse;
    private string $schema;
    private ?string $settingsPath;
    private ?CreditCurrencies $credits;

    public function __construct(
        ?SqlConnectionInterface $db = null,
        ?DatabaseAdapterInterface $adapter = null,
        ?ItemCodecInterface $codec = null,
        ?ItemCatalogService $itemCatalog = null,
        ?ItemTooltipService $tooltip = null,
        ?ItemCompatibilityValidator $validator = null,
        ?MultiWarehouseService $multiWarehouse = null,
        string $schema = 'dbo',
        ?string $settingsPath = null,
        ?CreditCurrencies $credits = null
    ) {
        Sql::identifier($schema);
        $this->db = $db;
        $this->adapter = $adapter;
        $this->codec = $codec;
        $this->itemCatalog = $itemCatalog ?? self::fallbackCatalogService();
        $this->tooltip = $tooltip ?? new ItemTooltipService($this->itemCatalog, ItemImageResolver::deploymentDefault());
        $this->validator = $validator;
        $this->multiWarehouse = $multiWarehouse;
        $this->schema = $schema;
        $this->settingsPath = $settingsPath;
        $this->credits = $credits;
    }

    private static function fallbackCatalogService(): ItemCatalogService
    {
        if (function_exists('omniversalSdk')) {
            try {
                $core = omniversalSdk()->itemCommerce();
                if (method_exists($core, 'catalog')) {
                    return $core->catalog();
                }
            } catch (\Throwable $e) {}
        }
        if (function_exists('backend')) {
            try {
                $runtime = backend()->services()->get('omniversal.item-commerce-runtime');
                if ($runtime && method_exists($runtime, 'catalog')) {
                    return $runtime->catalog();
                }
            } catch (\Throwable $e) {}
        }
        return new ItemCatalogService(new class {
            public function versions(): array { return []; }
            public function items(int $v, int $l = 100): array { return []; }
            public function active(): ?array { return null; }
            public function item(int $group, int $index): ?array { return null; }
        });
    }

    public function catalog(): ItemCatalogService
    {
        return $this->itemCatalog;
    }

    private function requireRuntime(): void
    {
        if ($this->db === null || $this->adapter === null) {
            throw new \DomainException('Commerce database connection is required for this BattlePass operation.');
        }
        BattlePassSchema::ensureReady($this->db, $this->schema);
    }

    public function hasLivePersistence(): bool
    {
        return $this->db !== null && $this->adapter !== null;
    }

    /**
     * Reads current BattlePass settings from `includes/config/battlepass.json`.
     *
     * @return array<string,mixed>
     */
    public function settings(): array
    {
        return BattlePassSettings::read($this->settingsPath);
    }

    /**
     * Saves updated BattlePass settings to `includes/config/battlepass.json`.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function saveSettings(array $input): array
    {
        return BattlePassSettings::save($input, $this->settingsPath);
    }

    /**
     * Hydrates a single reward definition with live MU Online item tooltip HTML, rarity colors, and resolved image URL.
     *
     * @param array<string,mixed>|null $reward
     * @param array<string,string> $currencies The published currency names, read once for a whole configuration.
     * @return array<string,mixed>|null
     */
    public function hydrateReward(?array $reward, array $currencies = []): ?array
    {
        if ($reward === null || empty($reward['type'])) {
            return null;
        }
        $norm = BattlePassSettings::normaliseReward($reward);
        if ($norm === null) {
            return null;
        }

        if ($norm['type'] === 'item') {
            $props = [
                'group' => (int)$norm['item_group'],
                'index' => (int)$norm['item_index'],
                'level' => (int)$norm['item_level'],
                'durability' => (int)$norm['item_durability'],
                'skill' => (bool)$norm['item_skill'],
                'luck' => (bool)$norm['item_luck'],
                'additional' => (int)$norm['item_additional'],
                'excellent' => (int)$norm['item_excellent'],
                'ancient' => (int)$norm['item_ancient'],
                'harmony' => (int)$norm['item_harmony'],
                'option380' => (bool)$norm['item_option380'],
                'sockets' => $norm['item_sockets'],
            ];
            $catalogName = $this->itemNameFor((int)$norm['item_group'], (int)$norm['item_index']);
            if ($catalogName !== '') {
                $norm['item_name'] = $catalogName;
                if ($norm['title'] === '' || preg_match('/^Tier\s+\d+\s+Reward$/i', $norm['title']) || preg_match('/^Item\s*\(\d+,\s*\d+\)$/i', $norm['title'])) {
                    $norm['title'] = $catalogName;
                }
            }
            if ($norm['title'] !== '') {
                $props['name'] = $norm['title'];
            } elseif ($catalogName !== '') {
                $props['name'] = $catalogName;
            }

            // If a raw item hex is specified and a codec is available, decode its properties
            if ($norm['item_hex'] !== '' && $this->codec !== null) {
                $byteLen = $this->codec->byteSize();
                $hexClean = $norm['item_hex'];
                if (strlen($hexClean) === $byteLen * 2 && ctype_xdigit($hexClean)) {
                    $bin = hex2bin($hexClean);
                    if (is_string($bin)) {
                        try {
                            $decoded = $this->codec->decode($bin);
                            if (empty($decoded['empty'])) {
                                $props = array_replace($props, $decoded);
                                if ($norm['title'] !== '') {
                                    $props['name'] = $norm['title'];
                                }
                            }
                        } catch (\Throwable $ignored) {
                        }
                    }
                }
            }

            $ttPayload = $this->tooltip->buildPayload($props);
            $norm['title'] = is_array($ttPayload['title'])
                ? (string)($ttPayload['title']['text'] ?? $norm['title'])
                : (string)($ttPayload['title'] ?? $norm['title']);
            $norm['rarity'] = (string)($ttPayload['rarity'] ?? 'normal');
            $norm['color_hex'] = (string)($ttPayload['color_hex'] ?? '#ffffff');
            $norm['color_class'] = (string)($ttPayload['color_class'] ?? 'mu-tt-white');
            $norm['image_url'] = (string)($ttPayload['image'] ?? '');
            $norm['image_asset'] = $ttPayload['image_asset'] ?? [];
            $norm['tooltip'] = $ttPayload;
            $norm['tooltip_html'] = (string)($ttPayload['html'] ?? '');
            $norm['subtitle'] = $this->summarizeItemSubtitle($ttPayload, $props);
            // The name the catalogue gives this item, so an editor that picks
            // an item can name the reward after it.
            $norm['item_name'] = $this->itemNameFor((int)$norm['item_group'], (int)$norm['item_index']);
            return $norm;
        }

        // Currency reward (`coins` or `zen`)
        $isZen = $norm['type'] === 'zen';
        $amountFormatted = number_format((int)$norm['amount'], 0, ',', '.');
        $currCode = $norm['currency_code'] ?: ($isZen ? 'ZEN' : 'WCOINC');
        // A reference is not a name. The pass publishes the name the website
        // gave that balance, so a player never reads "CREDIT:1" where a
        // currency name belongs.
        $currencyTitle = $this->currencyTitleFor($currCode, $currencies);
        $title = $norm['title'] !== '' ? $norm['title'] : ($amountFormatted . ' ' . $currencyTitle);
        $rarity = $isZen ? 'normal' : 'harmony';
        $colorHex = $isZen ? '#facc15' : '#42c7ee';
        $subtitle = $isZen
            ? self::phrase('rewardZenDelivery', 'Depósito directo al Baúl / Personaje')
            : self::phrase('rewardCoinsDelivery', 'Moneda acreditada a tu cuenta ({currency})', ['{currency}' => $currencyTitle]);

        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $tooltipHtml = '<div class="mu-item-tooltip" data-rarity="' . $esc($rarity) . '">'
            . '<div class="mu-tt-title" style="color:' . $esc($colorHex) . ';">' . $esc($title) . '</div>'
            . '<div class="mu-tt-durability">' . $esc(self::phrase('rewardAmountLabel', 'Cantidad')) . ': ' . $esc($amountFormatted) . '</div>'
            . '<div class="mu-tt-option">' . $esc($subtitle) . '</div>'
            . '<div class="mu-tt-section" style="color:#94a3b8;font-size:11px;margin-top:6px;">' . $esc(self::phrase('rewardSeasonFootnote', 'Recompensa oficial de Temporada')) . '</div>'
            . '</div>';

        $norm['title'] = $title;
        $norm['subtitle'] = $subtitle;
        $norm['rarity'] = $rarity;
        $norm['color_hex'] = $colorHex;
        $norm['color_class'] = $isZen ? 'mu-tt-harmony' : 'mu-tt-ancient';
        $norm['image_url'] = '';
        $norm['tooltip_html'] = $tooltipHtml;
        // The name beside the reference, so the page and the interface show
        // the currency a player was given.
        $norm['currency_title'] = $currencyTitle;
        return $norm;
    }

    /**
     * The published name of a currency the pass pays with.
     *
     * A configuration names its currency by reference, and a reference is not
     * a name. The pass resolves it through the currencies the website
     * configured, so a player reads "WCoinC" where a reference was stored.
     *
     * @param array<string,string> $currencies The published names, read once for a whole configuration.
     */
    private function currencyTitleFor(string $reference, array $currencies = []): string
    {
        $reference = trim($reference);
        if ($reference === '') return $reference;
        if ($currencies === []) $currencies = $this->currencyTitles();
        if (isset($currencies[$reference])) return (string)$currencies[$reference];
        // A configuration saved before the references existed names its
        // currency by its title, so the pass resolves it first.
        $resolved = $this->currencyReferenceFor($reference);
        if ($resolved !== null && isset($currencies[$resolved])) return (string)$currencies[$resolved];
        foreach ($currencies as $code => $title) {
            if (strcasecmp((string)$code, $reference) === 0) return (string)$title;
        }
        return $reference;
    }

    /**
     * A phrase of the battle pass, in the language of the reader.
     *
     * The pass publishes what a player reads, so it reads the same catalog
     * the page reads. A language that has not translated the phrase keeps the
     * sentence it already had.
     *
     * @param array<string,string> $replace
     */
    private static function phrase(string $key, string $fallback, array $replace = []): string
    {
        try {
            $copy = \WebEngine\Backend\Localization\Catalog::runtime()->group('battlepass');
            $text = (string)($copy[$key] ?? $fallback);
        } catch (\Throwable $error) {
            $text = $fallback;
        }
        return $replace === [] ? $text : str_replace(array_keys($replace), array_values($replace), $text);
    }

    /**
     * The names of every currency the pass can pay with, read once.
     *
     * @return array<string,string> The reference or code, and its title.
     */
    private function currencyTitles(): array
    {
        $titles = [];
        foreach ($this->payableCurrencies() as $reference => $title) {
            $titles[(string)$reference] = (string)$title;
        }
        return $titles;
    }

    /**
     * @param array<string,mixed> $ttPayload
     * @param array<string,mixed> $props
     */
    private function summarizeItemSubtitle(array $ttPayload, array $props): string
    {
        $parts = [];
        if (!empty($props['ancient'])) {
            $parts[] = 'Ancient';
        }
        if (!empty($props['excellent'])) {
            $parts[] = 'Excellent';
        }
        if (!empty($props['luck'])) {
            $parts[] = '+Luck';
        }
        if (!empty($props['skill'])) {
            $parts[] = '+Skill';
        }
        if (!empty($props['additional'])) {
            $parts[] = '+' . ((int)$props['additional'] * 4) . ' Opt';
        }
        if (!empty($props['option380'])) {
            $parts[] = '380 PvP';
        }
        if (!$parts) {
            $w = (int)($ttPayload['dimensions']['width'] ?? 1);
            $h = (int)($ttPayload['dimensions']['height'] ?? 1);
            $parts[] = self::phrase('rewardVaultFootprint', 'Baúl ({width}×{height})', ['{width}' => (string)$w, '{height}' => (string)$h]);
        }
        return implode(' · ', $parts);
    }

    /**
     * Returns the full hydrated configuration with all 40 tiers and their tooltip payloads.
     *
     * @return array<string,mixed>
     */
    public function hydratedConfig(): array
    {
        $cfg = $this->settings();
        // The currency names are read once for the whole configuration: a
        // configuration publishes forty tiers, and every one of them names
        // the same handful of balances.
        $currencies = $this->currencyTitles();
        $hydratedTiers = [];
        foreach ($cfg['tiers'] as $tierRow) {
            $hydratedTiers[] = [
                'tier' => (int)$tierRow['tier'],
                'xp_required' => (int)$tierRow['xp_required'],
                'milestone' => !empty($tierRow['milestone']),
                'free_reward' => $this->hydrateReward($tierRow['free_reward'] ?? null, $currencies),
                'elite_reward' => $this->hydrateReward($tierRow['elite_reward'] ?? null, $currencies),
            ];
        }
        $cfg['tiers'] = $hydratedTiers;

        $endTs = strtotime((string)$cfg['end_time']);
        $daysRemaining = $endTs !== false ? max(0, (int)ceil(($endTs - time()) / 86400)) : 42;
        $cfg['days_remaining'] = $daysRemaining;

        return $cfg;
    }

    /**
     * Reads complete player state for the current season.
     *
     * @return array<string,mixed>
     */
    public function playerState(string $account): array
    {
        SqlIdentifier::account($account);
        $cfg = $this->settings();
        $seasonId = (int)$cfg['season_id'];

        $xp = 0;
        $eliteUnlocked = ($cfg['elite_unlock']['unlock_mode'] ?? '') === 'free';
        $claimedMap = [];
        $logs = [];
        $characters = [];
        $isOnline = false;
        $vipInfo = ['is_vip' => false, 'vip_level' => 0, 'vip_name' => 'Estándar'];
        $walletBalance = 0;
        $vaults = [['vault_id' => 0, 'name' => 'Baúl Principal #1', 'free_slots' => 120]];

        if ($this->db !== null && $this->adapter !== null) {
            try {
                BattlePassSchema::ensureReady($this->db, $this->schema);
                $accTable = Sql::table($this->schema, BattlePassSchema::TABLE_ACCOUNTS);
                $tierTable = Sql::table($this->schema, BattlePassSchema::TABLE_TIERS);
                $logTable = Sql::table($this->schema, BattlePassSchema::TABLE_LOGS);

                $accRow = $this->db->fetchOne(
                    'SELECT bp_xp, elite_unlocked, elite_unlocked_at, elite_unlock_mode FROM ' . $accTable . ' WHERE season_id = :sid AND account_id = :acc',
                    ['sid' => $seasonId, 'acc' => $account]
                );
                if (is_array($accRow)) {
                    $xp = max(0, (int)($accRow['bp_xp'] ?? 0));
                    if (!empty($accRow['elite_unlocked'])) {
                        $eliteUnlocked = true;
                    }
                }

                $claimRows = $this->db->fetchAll(
                    'SELECT tier, track, claimed_at, delivered_vault_id FROM ' . $tierTable . ' WHERE season_id = :sid AND account_id = :acc',
                    ['sid' => $seasonId, 'acc' => $account]
                );
                foreach ($claimRows as $cRow) {
                    $key = (int)$cRow['tier'] . ':' . strtolower((string)$cRow['track']);
                    $claimedMap[$key] = [
                        'tier' => (int)$cRow['tier'],
                        'track' => strtolower((string)$cRow['track']),
                        'claimed_at' => (string)($cRow['claimed_at'] ?? ''),
                        'vault_id' => isset($cRow['delivered_vault_id']) ? (int)$cRow['delivered_vault_id'] : 0,
                    ];
                }

                $logRows = $this->db->fetchAll(
                    'SELECT TOP 25 id, character_name, action_type, source_key, resource_label, units_sacrificed, bpxp_delta, bpxp_after, level_after, created_at '
                    . 'FROM ' . $logTable . ' WHERE season_id = :sid AND account_id = :acc ORDER BY id DESC',
                    ['sid' => $seasonId, 'acc' => $account]
                );
                foreach ($logRows as $lRow) {
                    $logs[] = [
                        'id' => (int)$lRow['id'],
                        'character' => (string)($lRow['character_name'] ?? 'Cuenta'),
                        'action_type' => (string)$lRow['action_type'],
                        'source_key' => (string)($lRow['source_key'] ?? ''),
                        'resource_label' => (string)$lRow['resource_label'],
                        'units' => (int)$lRow['units_sacrificed'],
                        'bpxp_delta' => (int)$lRow['bpxp_delta'],
                        'bpxp_after' => (int)$lRow['bpxp_after'],
                        'level_after' => (int)$lRow['level_after'],
                        'created_at' => (string)$lRow['created_at'],
                    ];
                }

                $isOnline = $this->adapter->online()->isAccountOnline($account);
                $characters = $this->readAccountCharactersWithExp($account, false);
                $vipInfo = $this->readAccountVipStatus($account, false);

                $unlockCurr = (string)($cfg['elite_unlock']['currency_code'] ?? '');
                $currencyError = null;
                if ($unlockCurr !== '') {
                    try {
                        $walletBalance = $this->readCurrencyBalance($unlockCurr, $account, null, false);
                    } catch (\Throwable $currencyFailure) {
                        // A currency this server does not have is not a zero
                        // balance. The reason travels with the quote so the
                        // player is told why the pass cannot be unlocked.
                        $walletBalance = 0;
                        $currencyError = $currencyFailure->getMessage();
                    }
                }
                if ($this->multiWarehouse !== null) {
                    try {
                        $vList = $this->multiWarehouse->listVaults($account);
                        if ($vList) {
                            $vaults = $vList;
                        }
                    } catch (\Throwable $ignored) {
                    }
                }
            } catch (\Throwable $ignored) {
            }
        }

        $levelInfo = BattlePassSettings::levelForXp($xp, $cfg);
        $unlockQuote = $this->evaluateUnlockQuote($cfg['elite_unlock'], $vipInfo, $walletBalance, $eliteUnlocked);
        $unlockQuote['current_balance'] = $walletBalance;
        if ($currencyError !== null) {
            // The unlock is impossible while the currency is unknown, and the
            // reason is the one the player has to read.
            $unlockQuote['can_unlock'] = false;
            $unlockQuote['currency_error'] = $currencyError;
            $unlockQuote['block_reason'] = $currencyError;
            unset($unlockQuote['current_balance']);
        }

        // Count claimable rewards
        $claimableCount = 0;
        foreach ($cfg['tiers'] as $t) {
            $lvl = (int)$t['tier'];
            if ($lvl > $levelInfo['level']) {
                continue;
            }
            if (!empty($t['free_reward']) && !isset($claimedMap[$lvl . ':free'])) {
                ++$claimableCount;
            }
            if ($eliteUnlocked && !empty($t['elite_reward']) && !isset($claimedMap[$lvl . ':elite'])) {
                ++$claimableCount;
            }
        }

        return [
            'account' => $account,
            'season_id' => $seasonId,
            'is_online' => $isOnline,
            'xp' => $xp,
            'level_info' => $levelInfo,
            'elite_unlocked' => $eliteUnlocked,
            'unlock_quote' => $unlockQuote,
            'vip_info' => $vipInfo,
            'wallet_balance' => $currencyError === null ? $walletBalance : null,
            'claimed' => $claimedMap,
            'claimable_count' => $claimableCount,
            'characters' => $characters,
            'vaults' => $vaults,
            'logs' => $logs,
        ];
    }

    /**
     * Evaluates whether the player meets the Elite Pass unlock requirements and calculates effective price.
     *
     * @param array<string,mixed> $eliteCfg
     * @param array{is_vip:bool,vip_level:int,vip_name:string} $vipInfo
     * @return array<string,mixed>
     */
    public function evaluateUnlockQuote(array $eliteCfg, array $vipInfo, int $walletBalance, bool $alreadyUnlocked): array
    {
        $enabled = !empty($eliteCfg['enabled']);
        $mode = (string)($eliteCfg['unlock_mode'] ?? 'vip_discount');
        $basePrice = max(0, (int)($eliteCfg['price'] ?? 1500));
        $currCode = (string)($eliteCfg['currency_code'] ?? 'WCOINC');
        $minVip = max(0, (int)($eliteCfg['min_vip_level'] ?? 1));
        $discountPct = max(0, min(100, (int)($eliteCfg['vip_discount_percent'] ?? 50)));

        $playerVipLevel = (int)($vipInfo['vip_level'] ?? 0);
        $meetsVip = $playerVipLevel >= $minVip;

        $effectivePrice = $basePrice;
        $requiresVip = false;
        $requiresCoins = false;

        if ($mode === 'free') {
            $effectivePrice = 0;
        } elseif ($mode === 'vip') {
            $requiresVip = true;
            $effectivePrice = 0;
        } elseif ($mode === 'coins') {
            $requiresCoins = $basePrice > 0;
            $effectivePrice = $basePrice;
        } elseif ($mode === 'both') {
            $requiresVip = true;
            $requiresCoins = $basePrice > 0;
            $effectivePrice = $basePrice;
        } elseif ($mode === 'vip_discount') {
            if ($meetsVip && $minVip > 0) {
                $effectivePrice = (int)floor($basePrice * (100 - $discountPct) / 100);
            }
            $requiresCoins = $effectivePrice > 0;
        }

        $meetsCoins = !$requiresCoins || ($walletBalance >= $effectivePrice);
        $canUnlock = $enabled && !$alreadyUnlocked && (!$requiresVip || $meetsVip) && $meetsCoins;

        // The price of the pass is shown in the name of the balance it is
        // paid with, never in the reference the configuration stores.
        $currencyLabel = $this->currencyTitleFor((string)($eliteCfg['currency_label'] ?? '') ?: $currCode);

        $blockReason = null;
        if (!$enabled) {
            $blockReason = self::phrase('unlockDisabled', 'El desbloqueo del Pase Élite está deshabilitado actualmente.');
        } elseif ($alreadyUnlocked) {
            $blockReason = self::phrase('unlockAlreadyActive', 'El Pase Élite ya está activo en tu cuenta.');
        } elseif ($requiresVip && !$meetsVip) {
            $blockReason = self::phrase('unlockNeedsVip', 'Requiere rango VIP nivel {level} o superior.', ['{level}' => (string)$minVip]);
        } elseif ($requiresCoins && !$meetsCoins) {
            $blockReason = self::phrase('unlockInsufficientBalance', 'Saldo insuficiente de {currency} ({balance} / {price}).', [
                '{currency}' => $currencyLabel,
                '{balance}' => number_format($walletBalance, 0, ',', '.'),
                '{price}' => number_format($effectivePrice, 0, ',', '.'),
            ]);
        }

        return [
            'enabled' => $enabled,
            'mode' => $mode,
            'currency_code' => $currCode,
            'currency_label' => $currencyLabel,
            'base_price' => $basePrice,
            'effective_price' => $effectivePrice,
            'min_vip_level' => $minVip,
            'vip_discount_percent' => $discountPct,
            'meets_vip' => !$requiresVip || $meetsVip,
            'meets_coins' => $meetsCoins,
            'can_unlock' => $canUnlock,
            'block_reason' => $blockReason,
        ];
    }

    /**
     * Unlocks the Elite Pass track atomically.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function unlockElite(string $account, $payload = [], string $actorIp = '127.0.0.1'): array
    {
        if (is_string($payload)) {
            $payload = ['idempotency_key' => $payload];
        }
        if (!is_array($payload)) {
            $payload = [];
        }
        $this->requireRuntime();
        SqlIdentifier::account($account);

        $cfg = $this->settings();
        if (empty($cfg['is_active'])) {
            throw new \DomainException('El Pase de Batalla está desactivado actualmente.');
        }
        $eliteCfg = $cfg['elite_unlock'];
        if (empty($eliteCfg['enabled'])) {
            throw new \DomainException('El Pase Élite no está habilitado en esta temporada.');
        }

        $idempotencyKey = trim((string)($payload['idempotency_key'] ?? ''));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw new \DomainException('Se requiere una clave de idempotencia válida (idempotency_key).');
        }

        $seasonId = (int)$cfg['season_id'];
        $requireOffline = !empty($cfg['require_offline']);
        if ($requireOffline) {
            $this->adapter->online()->assertOffline($account, false);
        }

        return $this->db->transaction(function () use ($account, $seasonId, $eliteCfg, $idempotencyKey, $actorIp, $requireOffline): array {
            $this->acquireAccountLock($account);

            if ($requireOffline) {
                $this->adapter->online()->assertOffline($account, true);
            }

            $accTable = Sql::table($this->schema, BattlePassSchema::TABLE_ACCOUNTS);
            $logTable = Sql::table($this->schema, BattlePassSchema::TABLE_LOGS);

            // Idempotency replay check
            $existingLog = $this->db->fetchOne(
                'SELECT id FROM ' . $logTable . ' WITH (UPDLOCK, HOLDLOCK) WHERE idempotency_key = :ik',
                ['ik' => $idempotencyKey]
            );
            if ($existingLog !== null) {
                return [
                    'unlocked' => true,
                    'replayed' => true,
                    'state' => $this->playerState($account),
                ];
            }

            $accRow = $this->ensureAccountRowLocked($account, $seasonId);
            if (!empty($accRow['elite_unlocked'])) {
                return [
                    'unlocked' => true,
                    'replayed' => true,
                    'state' => $this->playerState($account),
                ];
            }

            $vipInfo = $this->readAccountVipStatus($account, true);
            $currCode = (string)($eliteCfg['currency_code'] ?? 'WCOINC');
            $balance = $currCode !== '' ? $this->readCurrencyBalance($currCode, $account, null, true) : 0;

            $quote = $this->evaluateUnlockQuote($eliteCfg, $vipInfo, $balance, false);
            if (!$quote['can_unlock']) {
                throw new \DomainException($quote['block_reason'] ?? 'No cumplís los requisitos para desbloquear el Pase Élite.');
            }

            $priceToPay = (int)$quote['effective_price'];
            if ($priceToPay > 0) {
                $this->adjustCurrencyBalance($currCode, $account, -$priceToPay, null);
            }

            $this->db->execute(
                'UPDATE ' . $accTable . ' SET elite_unlocked = 1, elite_unlocked_at = SYSUTCDATETIME(), '
                . 'elite_unlock_mode = :mode, elite_price_paid = :paid, elite_currency_code = :curr, updated_at = SYSUTCDATETIME() '
                . 'WHERE season_id = :sid AND account_id = :acc',
                [
                    'mode' => (string)$quote['mode'],
                    'paid' => $priceToPay,
                    'curr' => $currCode,
                    'sid' => $seasonId,
                    'acc' => $account,
                ]
            );

            $currentXp = (int)($accRow['bp_xp'] ?? 0);
            $lvlInfo = BattlePassSettings::levelForXp($currentXp, $this->settings());

            $this->db->execute(
                'INSERT INTO ' . $logTable . ' (season_id, account_id, character_name, action_type, source_key, resource_label, units_sacrificed, bpxp_delta, bpxp_after, level_after, idempotency_key, actor_ip) '
                . 'VALUES (:sid, :acc, NULL, :act, :src, :lbl, :units, 0, :xpa, :lvla, :ik, :ip)',
                [
                    'sid' => $seasonId,
                    'acc' => $account,
                    'act' => 'UNLOCK_ELITE',
                    'src' => (string)$quote['mode'],
                    'lbl' => $priceToPay > 0 ? ($priceToPay . ' ' . $currCode) : 'VIP / Gratis',
                    'units' => $priceToPay,
                    'xpa' => $currentXp,
                    'lvla' => $lvlInfo['level'],
                    'ik' => $idempotencyKey,
                    'ip' => substr($actorIp, 0, 45),
                ]
            );

            Audit::record($this->db, $this->schema, $account, '', 'BATTLEPASS_UNLOCK_ELITE', 'season:' . $seasonId, [], [
                'mode' => $quote['mode'],
                'price_paid' => $priceToPay,
                'currency' => $currCode,
            ]);

            return [
                'unlocked' => true,
                'replayed' => false,
                'price_paid' => $priceToPay,
                'currency_code' => $currCode,
                'state' => $this->playerState($account),
            ];
        });
    }

    /**
     * Executes an atomic, offline-verified character sacrifice (EXP, Resets, or Grand Resets)
     * and awards BattlePass XP.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function sacrifice(string $account, $payload, ...$extra): array
    {
        $actorIp = '127.0.0.1';
        if (is_array($payload)) {
            $actorIp = isset($extra[0]) && is_string($extra[0]) ? $extra[0] : '127.0.0.1';
        } else {
            $payload = [
                'character' => (string)$payload,
                'source_type' => isset($extra[0]) ? (string)$extra[0] : '',
                'units' => isset($extra[1]) ? (int)$extra[1] : 0,
                'idempotency_key' => isset($extra[2]) ? (string)$extra[2] : '',
            ];
            $actorIp = isset($extra[3]) && is_string($extra[3]) ? $extra[3] : '127.0.0.1';
        }
        $this->requireRuntime();
        SqlIdentifier::account($account);

        $cfg = $this->settings();
        if (empty($cfg['is_active'])) {
            throw new \DomainException('El Pase de Batalla está desactivado actualmente.');
        }

        $character = trim((string)($payload['character'] ?? ''));
        SqlIdentifier::character($character);

        $sourceKey = strtolower(trim((string)($payload['source_type'] ?? $payload['source_key'] ?? '')));
        if (!in_array($sourceKey, BattlePassSettings::SACRIFICE_KEYS, true)) {
            throw new \DomainException('Seleccioná un tipo de sacrificio válido (exp, resets, grand_resets).');
        }

        $sacCfg = $cfg['sacrifices'][$sourceKey] ?? null;
        if (!is_array($sacCfg) || empty($sacCfg['enabled'])) {
            throw new \DomainException('Este tipo de sacrificio está deshabilitado actualmente.');
        }

        $units = max(0, (int)($payload['units'] ?? 0));
        $maxUnits = max(1, (int)($sacCfg['max_units_per_tx'] ?? 100));
        if ($units < 1 || $units > $maxUnits) {
            throw new \DomainException('La cantidad de unidades a sacrificar debe estar entre 1 y ' . $maxUnits . '.');
        }

        $idempotencyKey = trim((string)($payload['idempotency_key'] ?? ''));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw new \DomainException('Se requiere una clave de idempotencia válida (idempotency_key).');
        }

        // Strict Offline Invariant: pre-flight check before opening transaction
        $this->adapter->online()->assertOffline($account, false);

        $seasonId = (int)$cfg['season_id'];
        $costPerUnit = max(1, (int)$sacCfg['cost_per_unit']);
        $bpxpPerUnit = max(1, (int)$sacCfg['bpxp_awarded']);
        $totalResourceCost = $units * $costPerUnit;
        $totalBpXpAwarded = $units * $bpxpPerUnit;

        return $this->db->transaction(function () use (
            $account,
            $character,
            $sourceKey,
            $sacCfg,
            $units,
            $totalResourceCost,
            $totalBpXpAwarded,
            $seasonId,
            $idempotencyKey,
            $actorIp,
            $cfg
        ): array {
            $this->acquireAccountLock($account);

            // Strict Offline Invariant: verify MEMB_STAT.ConnectStat = 0 inside transaction with UPDLOCK, HOLDLOCK
            $this->adapter->online()->assertOffline($account, true);

            $accTable = Sql::table($this->schema, BattlePassSchema::TABLE_ACCOUNTS);
            $logTable = Sql::table($this->schema, BattlePassSchema::TABLE_LOGS);

            // Idempotency replay check
            $existingLog = $this->db->fetchOne(
                'SELECT id, bpxp_delta, bpxp_after, level_after FROM ' . $logTable . ' WITH (UPDLOCK, HOLDLOCK) WHERE idempotency_key = :ik',
                ['ik' => $idempotencyKey]
            );
            if ($existingLog !== null) {
                return [
                    'sacrificed' => true,
                    'replayed' => true,
                    'bpxp_awarded' => (int)$existingLog['bpxp_delta'],
                    'state' => $this->playerState($account),
                ];
            }

            $accRow = $this->ensureAccountRowLocked($account, $seasonId);
            $currentXp = (int)($accRow['bp_xp'] ?? 0);
            $lvlInfo = BattlePassSettings::levelForXp($currentXp, $cfg);
            if ($lvlInfo['is_max']) {
                throw new \DomainException('Ya alcanzaste el nivel máximo (' . $cfg['max_tier'] . ') del Pase de Batalla.');
            }

            // Lock and read character row
            $charRow = $this->lockAndReadCharacter($account, $character);
            if (!empty($charRow['blocked'])) {
                throw new \DomainException('El personaje seleccionado está bloqueado o no disponible.');
            }

            $this->deductCharacterResource($account, $character, $charRow, $sourceKey, $sacCfg, $units, $totalResourceCost);

            $newXp = $currentXp + $totalBpXpAwarded;
            $newLvlInfo = BattlePassSettings::levelForXp($newXp, $cfg);

            $this->db->execute(
                'UPDATE ' . $accTable . ' SET bp_xp = :xp, updated_at = SYSUTCDATETIME() WHERE season_id = :sid AND account_id = :acc',
                ['xp' => $newXp, 'sid' => $seasonId, 'acc' => $account]
            );

            $resourceLabel = $sourceKey === 'exp'
                ? (number_format($totalResourceCost, 0, ',', '.') . ' EXP')
                : ($totalResourceCost . ' ' . $sacCfg['label']);

            $this->db->execute(
                'INSERT INTO ' . $logTable . ' (season_id, account_id, character_name, action_type, source_key, resource_label, units_sacrificed, bpxp_delta, bpxp_after, level_after, idempotency_key, actor_ip) '
                . 'VALUES (:sid, :acc, :chr, :act, :src, :lbl, :units, :delta, :xpa, :lvla, :ik, :ip)',
                [
                    'sid' => $seasonId,
                    'acc' => $account,
                    'chr' => $character,
                    'act' => 'SACRIFICE_' . strtoupper($sourceKey),
                    'src' => $sourceKey,
                    'lbl' => $resourceLabel,
                    'units' => $units,
                    'delta' => $totalBpXpAwarded,
                    'xpa' => $newXp,
                    'lvla' => $newLvlInfo['level'],
                    'ik' => $idempotencyKey,
                    'ip' => substr($actorIp, 0, 45),
                ]
            );

            Audit::record($this->db, $this->schema, $account, '', 'BATTLEPASS_SACRIFICE', 'season:' . $seasonId, [], [
                'character' => $character,
                'source' => $sourceKey,
                'units' => $units,
                'resource_cost' => $totalResourceCost,
                'bpxp_awarded' => $totalBpXpAwarded,
                'level_before' => $lvlInfo['level'],
                'level_after' => $newLvlInfo['level'],
            ]);

            return [
                'sacrificed' => true,
                'replayed' => false,
                'character' => $character,
                'source_key' => $sourceKey,
                'units' => $units,
                'resource_label' => $resourceLabel,
                'bpxp_awarded' => $totalBpXpAwarded,
                'level_before' => $lvlInfo['level'],
                'level_after' => $newLvlInfo['level'],
                'state' => $this->playerState($account),
            ];
        });
    }

    /**
     * Claims a single tier reward (`tier`, `track`) or all claimable rewards (`claim_all = true`),
     * delivering items to the player's warehouse using 2D bin-packing or crediting currencies.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function claimReward(string $account, $payload, ...$extra): array
    {
        $actorIp = '127.0.0.1';
        if (is_array($payload)) {
            $actorIp = isset($extra[0]) && is_string($extra[0]) ? $extra[0] : '127.0.0.1';
        } else {
            $payload = [
                'tier' => (int)$payload,
                'track' => isset($extra[0]) ? (string)$extra[0] : 'free',
                'claim_all' => !empty($extra[1]),
                'vault_id' => $extra[2] ?? null,
                'idempotency_key' => isset($extra[3]) ? (string)$extra[3] : '',
            ];
            $actorIp = isset($extra[4]) && is_string($extra[4]) ? $extra[4] : '127.0.0.1';
        }
        $this->requireRuntime();
        SqlIdentifier::account($account);

        $cfg = $this->settings();
        if (empty($cfg['is_active'])) {
            throw new \DomainException('El Pase de Batalla está desactivado actualmente.');
        }

        $idempotencyKey = trim((string)($payload['idempotency_key'] ?? ''));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw new \DomainException('Se requiere una clave de idempotencia válida (idempotency_key).');
        }

        $claimAll = !empty($payload['claim_all']);
        $targetTier = (int)($payload['tier'] ?? 0);
        $targetTrack = strtolower(trim((string)($payload['track'] ?? 'free')));
        if (!$claimAll && ($targetTier < 1 || $targetTier > (int)$cfg['max_tier'] || !in_array($targetTrack, ['free', 'elite'], true))) {
            throw new \DomainException('Seleccioná un nivel y track de recompensa válido.');
        }

        $preferredVaultId = isset($payload['vault_id']) && $payload['vault_id'] !== '' && $payload['vault_id'] !== 'auto'
            ? (int)$payload['vault_id']
            : null;
        if ($preferredVaultId === null && ($cfg['delivery_vault_mode'] ?? 'smart_auto') === 'vault_0') {
            $preferredVaultId = 0;
        }

        $requireOffline = !empty($cfg['require_offline']);
        if ($requireOffline) {
            $this->adapter->online()->assertOffline($account, false);
        }

        $seasonId = (int)$cfg['season_id'];

        return $this->db->transaction(function () use (
            $account,
            $seasonId,
            $cfg,
            $claimAll,
            $targetTier,
            $targetTrack,
            $preferredVaultId,
            $idempotencyKey,
            $actorIp,
            $requireOffline
        ): array {
            $this->acquireAccountLock($account);

            if ($requireOffline) {
                $this->adapter->online()->assertOffline($account, true);
            }

            $tierTable = Sql::table($this->schema, BattlePassSchema::TABLE_TIERS);
            $logTable = Sql::table($this->schema, BattlePassSchema::TABLE_LOGS);

            // Idempotency replay check
            $existingLog = $this->db->fetchOne(
                'SELECT id FROM ' . $logTable . ' WITH (UPDLOCK, HOLDLOCK) WHERE idempotency_key = :ik',
                ['ik' => $idempotencyKey]
            );
            if ($existingLog !== null) {
                return [
                    'claimed' => true,
                    'replayed' => true,
                    'delivered' => [],
                    'state' => $this->playerState($account),
                ];
            }

            $accRow = $this->ensureAccountRowLocked($account, $seasonId);
            $currentXp = (int)($accRow['bp_xp'] ?? 0);
            $eliteUnlocked = !empty($accRow['elite_unlocked']) || (($cfg['elite_unlock']['unlock_mode'] ?? '') === 'free');
            $lvlInfo = BattlePassSettings::levelForXp($currentXp, $cfg);
            $playerLevel = $lvlInfo['level'];

            $claimRows = $this->db->fetchAll(
                'SELECT tier, track FROM ' . $tierTable . ' WITH (UPDLOCK, HOLDLOCK) WHERE season_id = :sid AND account_id = :acc',
                ['sid' => $seasonId, 'acc' => $account]
            );
            $alreadyClaimed = [];
            foreach ($claimRows as $cr) {
                $alreadyClaimed[(int)$cr['tier'] . ':' . strtolower((string)$cr['track'])] = true;
            }

            $tiersMap = [];
            foreach ($cfg['tiers'] as $tRow) {
                $tiersMap[(int)$tRow['tier']] = $tRow;
            }

            $toClaim = [];
            if ($claimAll) {
                for ($lvl = 1; $lvl <= $playerLevel; ++$lvl) {
                    $tDef = $tiersMap[$lvl] ?? null;
                    if ($tDef === null) {
                        continue;
                    }
                    if (!empty($tDef['free_reward']) && !isset($alreadyClaimed[$lvl . ':free'])) {
                        $toClaim[] = ['tier' => $lvl, 'track' => 'free', 'reward' => $tDef['free_reward']];
                    }
                    if ($eliteUnlocked && !empty($tDef['elite_reward']) && !isset($alreadyClaimed[$lvl . ':elite'])) {
                        $toClaim[] = ['tier' => $lvl, 'track' => 'elite', 'reward' => $tDef['elite_reward']];
                    }
                }
                if (!$toClaim) {
                    throw new \DomainException('No tenés recompensas pendientes para reclamar en este momento.');
                }
            } else {
                if ($targetTier > $playerLevel) {
                    throw new \DomainException('Aún no alcanzaste el nivel ' . $targetTier . ' del Pase de Batalla.');
                }
                if ($targetTrack === 'elite' && !$eliteUnlocked) {
                    throw new \DomainException('Necesitás desbloquear el Pase Élite para reclamar esta recompensa.');
                }
                if (isset($alreadyClaimed[$targetTier . ':' . $targetTrack])) {
                    throw new \DomainException('Esta recompensa ya fue reclamada anteriormente.');
                }
                $tDef = $tiersMap[$targetTier] ?? null;
                $rewardDef = $tDef[$targetTrack . '_reward'] ?? null;
                if (!is_array($rewardDef) || empty($rewardDef['type'])) {
                    throw new \DomainException('Este nivel no contiene una recompensa en el track seleccionado.');
                }
                $toClaim[] = ['tier' => $targetTier, 'track' => $targetTrack, 'reward' => $rewardDef];
            }

            $deliveredSummary = [];
            foreach ($toClaim as $idx => $entry) {
                $slotKey = $idempotencyKey . ':' . $idx;
                $delivery = $this->deliverSingleReward($account, $entry['reward'], $preferredVaultId);
                $hydrated = $this->hydrateReward($entry['reward']);
                $rewardTitle = (string)($hydrated['title'] ?? $entry['reward']['title'] ?? ('Tier ' . $entry['tier']));

                $this->db->execute(
                    'INSERT INTO ' . $tierTable . ' (season_id, account_id, tier, track, reward_type, reward_title, delivered_vault_id, delivered_serials, idempotency_key) '
                    . 'VALUES (:sid, :acc, :tier, :trk, :rtype, :rtitle, :vid, :sers, :ik)',
                    [
                        'sid' => $seasonId,
                        'acc' => $account,
                        'tier' => $entry['tier'],
                        'trk' => $entry['track'],
                        'rtype' => (string)$entry['reward']['type'],
                        'rtitle' => substr($rewardTitle, 0, 150),
                        'vid' => $delivery['vault_id'],
                        'sers' => $delivery['serials'] ? json_encode($delivery['serials']) : null,
                        'ik' => substr($slotKey, 0, 64),
                    ]
                );

                $deliveredSummary[] = [
                    'tier' => $entry['tier'],
                    'track' => $entry['track'],
                    'type' => (string)$entry['reward']['type'],
                    'title' => $rewardTitle,
                    'vault_id' => $delivery['vault_id'],
                    'serials' => $delivery['serials'],
                ];
            }

            $firstTitle = count($deliveredSummary) === 1
                ? ($deliveredSummary[0]['title'] . ' (Nv.' . $deliveredSummary[0]['tier'] . ')')
                : (count($deliveredSummary) . ' recompensas reclamadas');

            $this->db->execute(
                'INSERT INTO ' . $logTable . ' (season_id, account_id, character_name, action_type, source_key, resource_label, units_sacrificed, bpxp_delta, bpxp_after, level_after, idempotency_key, actor_ip) '
                . 'VALUES (:sid, :acc, NULL, :act, :src, :lbl, :units, 0, :xpa, :lvla, :ik, :ip)',
                [
                    'sid' => $seasonId,
                    'acc' => $account,
                    'act' => 'CLAIM_REWARD',
                    'src' => $claimAll ? 'claim_all' : ($targetTrack . ':' . $targetTier),
                    'lbl' => substr($firstTitle, 0, 120),
                    'units' => count($deliveredSummary),
                    'xpa' => $currentXp,
                    'lvla' => $playerLevel,
                    'ik' => $idempotencyKey,
                    'ip' => substr($actorIp, 0, 45),
                ]
            );

            Audit::record($this->db, $this->schema, $account, '', 'BATTLEPASS_CLAIM', 'season:' . $seasonId, [], [
                'claimed_count' => count($deliveredSummary),
                'items' => $deliveredSummary,
            ]);

            return [
                'claimed' => true,
                'replayed' => false,
                'delivered' => $deliveredSummary,
                'state' => $this->playerState($account),
            ];
        });
    }

    /**
     * Delivers a single reward (Item into Warehouse via 2D Bin-Packing, or Coins/Zen into Wallet).
     *
     * @param array<string,mixed> $reward
     * @return array{vault_id:?int,serials:array<int,string>}
     */
    private function deliverSingleReward(string $account, array $reward, ?int $preferredVaultId): array
    {
        $norm = BattlePassSettings::normaliseReward($reward);
        if ($norm === null) {
            throw new \DomainException('Configuración de recompensa inválida.');
        }

        if ($norm['type'] === 'item') {
            if ($this->codec === null || $this->multiWarehouse === null || $this->adapter === null) {
                throw new \DomainException('El servicio de entrega al Baúl (Warehouse) no está disponible.');
            }
            if ($this->codec instanceof \WebEngine\Backend\Omniversal\Items\Hex32ByteCodec && !$this->codec->writable()) {
                throw new \DomainException('La escritura binaria de ítems está deshabilitada hasta verificar el layout de 32 bytes.');
            }
            $this->adapter->assertWritable();

            $qty = max(1, min(10, (int)($norm['amount'] ?? 1)));
            $encodedBatch = [];
            $serials = [];

            for ($i = 0; $i < $qty; ++$i) {
                $serial = $this->adapter->serials()->next();
                $itemProps = [
                    'group' => (int)$norm['item_group'],
                    'index' => (int)$norm['item_index'],
                    'level' => (int)$norm['item_level'],
                    'durability' => (int)$norm['item_durability'],
                    'skill' => (bool)$norm['item_skill'],
                    'luck' => (bool)$norm['item_luck'],
                    'additional' => (int)$norm['item_additional'],
                    'excellent' => (int)$norm['item_excellent'],
                    'ancient' => (int)$norm['item_ancient'],
                    'harmony' => (int)$norm['item_harmony'],
                    'option380' => (bool)$norm['item_option380'],
                    'sockets' => $norm['item_sockets'],
                    'serial' => $serial,
                ];
                $binary = $this->codec->encode($itemProps);
                $dims = $this->itemCatalog->dimensions((int)$norm['item_group'], (int)$norm['item_index']);

                $encodedBatch[] = [
                    'binary' => $binary,
                    'width' => max(1, (int)$dims['width']),
                    'height' => max(1, (int)$dims['height']),
                    'group' => (int)$norm['item_group'],
                    'index' => (int)$norm['item_index'],
                ];
                $serials[] = (string)$serial;
            }

            $delivery = $this->multiWarehouse->deliverItemsInTransaction($account, $encodedBatch, $preferredVaultId);
            return [
                'vault_id' => (int)$delivery['vault_id'],
                'serials' => $serials,
            ];
        }

        // Coins or Zen delivery
        $currCode = $norm['currency_code'] ?: ($norm['type'] === 'zen' ? 'ZEN' : 'WCOINC');
        $amount = max(1, (int)$norm['amount']);
        $this->adjustCurrencyBalance($currCode, $account, $amount, null);

        return [
            'vault_id' => null,
            'serials' => [],
        ];
    }

    /**
     * Reads account characters including their live `Experience`, `cLevel`, `ResetCount`, and `MasterResetCount`.
     *
     * @return array<int,array<string,mixed>>
     */
    public function readAccountCharactersWithExp(string $account, bool $lock = false): array
    {
        if ($this->db === null || $this->adapter === null) {
            return [];
        }
        $map = $this->adapter->mapping()['mappings']['character'] ?? [];
        $chrTable = $this->adapter->table($map);
        $ownerCol = SqlIdentifier::quote((string)($map['owner'] ?? 'AccountID'));
        $nameCol = SqlIdentifier::quote((string)($map['key'] ?? 'Name'));
        $classCol = isset($map['class']) && $map['class'] !== null ? SqlIdentifier::quote((string)$map['class']) : '0';
        $lvlCol = isset($map['level']) && $map['level'] !== null ? SqlIdentifier::quote((string)$map['level']) : '1';
        $rstCol = isset($map['reset']) && $map['reset'] !== null ? SqlIdentifier::quote((string)$map['reset']) : '0';
        $grCol = isset($map['grand_reset']) && $map['grand_reset'] !== null ? SqlIdentifier::quote((string)$map['grand_reset']) : '0';
        $expCol = SqlIdentifier::quote($this->resolveExperienceColumn($map));

        try {
            $rows = $this->db->fetchAll(
                'SELECT TOP 20 '
                . $nameCol . ' AS [name], '
                . $classCol . ' AS [class], '
                . $lvlCol . ' AS [level], '
                . $rstCol . ' AS [resets], '
                . $grCol . ' AS [grand_resets], '
                . 'CAST(' . $expCol . ' AS BIGINT) AS [exp] '
                . 'FROM ' . $chrTable . ($lock ? ' WITH (UPDLOCK, HOLDLOCK)' : '')
                . ' WHERE ' . $ownerCol . ' = :acc ORDER BY ' . $nameCol,
                ['acc' => $account]
            );
        } catch (\Throwable $e) {
            // Fallback without Experience column if custom schema names it differently
            $basicRows = $this->adapter->characters()->listForAccount($account);
            $rows = [];
            foreach ($basicRows as $b) {
                $rows[] = [
                    'name' => (string)$b['name'],
                    'class' => (int)($b['class'] ?? 0),
                    'level' => (int)($b['level'] ?? 1),
                    'resets' => (int)($b['reset'] ?? 0),
                    'grand_resets' => (int)($b['grand_reset'] ?? 0),
                    'exp' => 0,
                ];
            }
        }

        $result = [];
        foreach ($rows as $r) {
            $cName = trim((string)($r['name'] ?? ''));
            if ($cName === '') {
                continue;
            }
            // The character view is published in the shape the BattlePass
            // presentation consumes. The balances are nested, so a reader that
            // expects them there finds the real values instead of zero.
            $result[] = [
                'id' => $cName,
                'name' => $cName,
                'class_code' => (int)($r['class'] ?? 0),
                'class' => self::classLabel((int)($r['class'] ?? 0)),
                'className' => self::classLabel((int)($r['class'] ?? 0)),
                'level' => max(1, (int)($r['level'] ?? 1)),
                'masterLevel' => 0,
                'exp' => max(0, (int)($r['exp'] ?? 0)),
                'resets' => max(0, (int)($r['resets'] ?? 0)),
                'grandResets' => max(0, (int)($r['grand_resets'] ?? 0)),
                'balances' => [
                    'exp' => max(0, (int)($r['exp'] ?? 0)),
                    'resets' => max(0, (int)($r['resets'] ?? 0)),
                    'grandResets' => max(0, (int)($r['grand_resets'] ?? 0)),
                    'grand_resets' => max(0, (int)($r['grand_resets'] ?? 0)),
                ],
            ];
        }
        return $result;
    }

    /**
     * Locks and reads a single character row with `Experience`, `cLevel`, `ResetCount`, and `MasterResetCount`.
     *
     * @return array<string,mixed>
     */
    private function lockAndReadCharacter(string $account, string $character): array
    {
        $map = $this->adapter->mapping()['mappings']['character'] ?? [];
        $chrTable = $this->adapter->table($map);
        $ownerCol = SqlIdentifier::quote((string)($map['owner'] ?? 'AccountID'));
        $nameCol = SqlIdentifier::quote((string)($map['key'] ?? 'Name'));
        $lvlCol = isset($map['level']) && $map['level'] !== null ? SqlIdentifier::quote((string)$map['level']) : '1';
        $rstCol = isset($map['reset']) && $map['reset'] !== null ? SqlIdentifier::quote((string)$map['reset']) : '0';
        $grCol = isset($map['grand_reset']) && $map['grand_reset'] !== null ? SqlIdentifier::quote((string)$map['grand_reset']) : '0';
        $blkCol = isset($map['blocked']) && $map['blocked'] !== null ? SqlIdentifier::quote((string)$map['blocked']) : '0';
        $expColName = $this->resolveExperienceColumn($map);
        $expCol = SqlIdentifier::quote($expColName);

        try {
            $rows = $this->db->fetchAll(
                'SELECT TOP 2 '
                . $nameCol . ' AS [name], '
                . $lvlCol . ' AS [level], '
                . $rstCol . ' AS [resets], '
                . $grCol . ' AS [grand_resets], '
                . $blkCol . ' AS [blocked], '
                . 'CAST(' . $expCol . ' AS BIGINT) AS [exp] '
                . 'FROM ' . $chrTable . ' WITH (UPDLOCK, HOLDLOCK, ROWLOCK) '
                . 'WHERE ' . $ownerCol . ' = :acc AND ' . $nameCol . ' = :chr',
                ['acc' => $account, 'chr' => $character]
            );
        } catch (\Throwable $e) {
            $found = $this->adapter->characters()->find($account, $character, true);
            $rows = $found !== null ? [[
                'name' => $found['name'],
                'level' => $found['level'],
                'resets' => $found['reset'],
                'grand_resets' => $found['grand_reset'],
                'blocked' => $found['blocked'],
                'exp' => 0,
            ]] : [];
        }

        if (count($rows) !== 1) {
            throw new \DomainException('El personaje seleccionado no existe o no pertenece a tu cuenta.');
        }

        $row = $rows[0];
        return [
            'name' => (string)$row['name'],
            'level' => (int)($row['level'] ?? 1),
            'resets' => (int)($row['resets'] ?? 0),
            'grand_resets' => (int)($row['grand_resets'] ?? 0),
            'blocked' => !in_array($row['blocked'] ?? 0, [0, '0', false, null], true),
            'exp' => max(0, (int)($row['exp'] ?? 0)),
        ];
    }

    /**
     * Deducts the sacrificed resource (`exp`, `resets`, or `grand_resets`) from the locked character row.
     *
     * @param array<string,mixed> $charRow
     * @param array<string,mixed> $sacCfg
     */
    private function deductCharacterResource(
        string $account,
        string $character,
        array $charRow,
        string $sourceKey,
        array $sacCfg,
        int $units,
        int $totalResourceCost
    ): void {
        $map = $this->adapter->mapping()['mappings']['character'] ?? [];
        $chrTable = $this->adapter->table($map);
        $ownerCol = SqlIdentifier::quote((string)($map['owner'] ?? 'AccountID'));
        $nameCol = SqlIdentifier::quote((string)($map['key'] ?? 'Name'));

        if ($sourceKey === 'exp') {
            $minLevel = max(1, (int)($sacCfg['min_character_level'] ?? 200));
            if ($charRow['level'] < $minLevel) {
                throw new \DomainException('El personaje ' . $character . ' debe ser al menos nivel ' . $minLevel . ' para sacrificar EXP (actual: ' . $charRow['level'] . ').');
            }
            if ($charRow['exp'] < $totalResourceCost) {
                throw new \DomainException('Experiencia insuficiente en ' . $character . ' (' . number_format($charRow['exp'], 0, ',', '.') . ' disponible, ' . number_format($totalResourceCost, 0, ',', '.') . ' requerida).');
            }
            $expCol = SqlIdentifier::quote($this->resolveExperienceColumn($map));
            $this->db->execute(
                'UPDATE ' . $chrTable . ' SET ' . $expCol . ' = ' . $expCol . ' - :cost WHERE ' . $ownerCol . ' = :acc AND ' . $nameCol . ' = :chr AND ' . $expCol . ' >= :cost_chk',
                ['cost' => $totalResourceCost, 'acc' => $account, 'chr' => $character, 'cost_chk' => $totalResourceCost]
            );
            return;
        }

        if ($sourceKey === 'resets') {
            $rstColRaw = $map['reset'] ?? null;
            if ($rstColRaw === null || $rstColRaw === '') {
                throw new \DomainException('Este perfil de servidor no tiene columna de Resets configurada.');
            }
            $minRemaining = max(0, (int)($sacCfg['min_remaining_resets'] ?? 0));
            if (($charRow['resets'] - $totalResourceCost) < $minRemaining) {
                throw new \DomainException('Resets insuficientes en ' . $character . ' (' . $charRow['resets'] . ' disponibles, se requieren ' . ($totalResourceCost + $minRemaining) . ').');
            }
            $rstCol = SqlIdentifier::quote((string)$rstColRaw);
            $this->db->execute(
                'UPDATE ' . $chrTable . ' SET ' . $rstCol . ' = ' . $rstCol . ' - :cost WHERE ' . $ownerCol . ' = :acc AND ' . $nameCol . ' = :chr AND ' . $rstCol . ' >= :cost_chk',
                ['cost' => $totalResourceCost, 'acc' => $account, 'chr' => $character, 'cost_chk' => $totalResourceCost]
            );
            return;
        }

        if ($sourceKey === 'grand_resets') {
            $grColRaw = $map['grand_reset'] ?? null;
            if ($grColRaw === null || $grColRaw === '') {
                throw new \DomainException('Este perfil de servidor no tiene columna de Grand Resets configurada.');
            }
            $minRemaining = max(0, (int)($sacCfg['min_remaining_gr'] ?? 0));
            if (($charRow['grand_resets'] - $totalResourceCost) < $minRemaining) {
                throw new \DomainException('Grand Resets insuficientes en ' . $character . ' (' . $charRow['grand_resets'] . ' disponibles, se requieren ' . ($totalResourceCost + $minRemaining) . ').');
            }
            $grCol = SqlIdentifier::quote((string)$grColRaw);
            $this->db->execute(
                'UPDATE ' . $chrTable . ' SET ' . $grCol . ' = ' . $grCol . ' - :cost WHERE ' . $ownerCol . ' = :acc AND ' . $nameCol . ' = :chr AND ' . $grCol . ' >= :cost_chk',
                ['cost' => $totalResourceCost, 'acc' => $account, 'chr' => $character, 'cost_chk' => $totalResourceCost]
            );
        }
    }

    /**
     * @param array<string,mixed> $charMap
     */
    private function resolveExperienceColumn(array $charMap): string
    {
        if (!empty($charMap['experience']) && is_string($charMap['experience'])) {
            return $charMap['experience'];
        }
        if (defined('_CLMN_CHR_EXP_')) {
            return (string)constant('_CLMN_CHR_EXP_');
        }
        return 'Experience';
    }

    /**
     * Reads the player's VIP status using `VipConfiguration` or `MEMB_INFO` columns.
     *
     * @return array{is_vip:bool,vip_level:int,vip_name:string}
     */
    public function readAccountVipStatus(string $account, bool $lock = false): array
    {
        if ($this->db === null || $this->adapter === null) {
            return ['is_vip' => false, 'vip_level' => 0, 'vip_name' => 'Estándar'];
        }
        try {
            $accMap = $this->adapter->mapping()['mappings']['account'] ?? [];
            $miTable = $this->adapter->table($accMap);
            $keyCol = SqlIdentifier::quote((string)($accMap['key'] ?? 'memb___id'));
            $vipMapping = VipConfiguration::resolve([]);
            $lvlCol = SqlIdentifier::quote((string)($vipMapping['vip_level_col'] ?? 'AccountLevel'));
            $expCol = SqlIdentifier::quote((string)($vipMapping['vip_expire_col'] ?? 'AccountExpireDate'));

            $row = $this->db->fetchOne(
                'SELECT ' . $lvlCol . ' AS vip_level, ' . $expCol . ' AS vip_expire FROM ' . $miTable
                . ($lock ? ' WITH (UPDLOCK, HOLDLOCK)' : '')
                . ' WHERE ' . $keyCol . ' = :acc',
                ['acc' => $account]
            );
            if (!is_array($row)) {
                return ['is_vip' => false, 'vip_level' => 0, 'vip_name' => 'Estándar'];
            }
            $lvl = max(0, (int)($row['vip_level'] ?? 0));
            if ($lvl <= 0) {
                return ['is_vip' => false, 'vip_level' => 0, 'vip_name' => 'Estándar'];
            }
            $expRaw = $row['vip_expire'] ?? null;
            if ($expRaw !== null && $expRaw !== '') {
                $expTs = is_numeric($expRaw) ? (int)$expRaw : strtotime((string)$expRaw);
                if ($expTs !== false && $expTs > 0 && $expTs < time()) {
                    return ['is_vip' => false, 'vip_level' => 0, 'vip_name' => 'VIP Expirado'];
                }
            }
            return [
                'is_vip' => true,
                'vip_level' => $lvl,
                'vip_name' => 'VIP Nivel ' . $lvl,
            ];
        } catch (\Throwable $ignored) {
            return ['is_vip' => false, 'vip_level' => 0, 'vip_name' => 'Estándar'];
        }
    }

    /** The name the catalogue gives an item, or an empty name when it knows none. */
    private function itemNameFor(int $group, int $index): string
    {
        if ($this->itemCatalog === null) return '';
        try {
            $definition = $this->itemCatalog->definition($group, $index);
        } catch (\Throwable $error) {
            return '';
        }
        return trim((string)($definition['name'] ?? ''));
    }

    /** The currencies this pass can pay with, as the editor offers them.
     *
     * The currencies the website configured on its Credits Configurations
     * page come first, because those are the ones a player was given, and the
     * commerce registry follows with the currencies of the game itself.
     *
     * @return array<string,string> The reference or code, and its title.
     */
    public function payableCurrencies(): array
    {
        $choices = [];
        $wallet = $this->credits();
        if ($wallet !== null) {
            foreach ($wallet->choices(true) as $reference => $title) {
                $choices[(string)$reference] = (string)$title;
            }
        }
        if ($this->adapter !== null) {
            foreach ($this->adapter->currencies()->definitions() as $code => $meta) {
                $code = (string)$code;
                if (isset($choices[$code])) continue;
                $choices[$code] = (string)($meta['name'] ?? $code);
            }
        }
        // The Zen of the game is paid with the account Zen.
        if (!isset($choices['ZEN'])) $choices['ZEN'] = 'Zen';
        return $choices;
    }

    /** Whether this pass can pay with the given currency code. */
    public function currencyIsPayable(string $currencyCode): bool
    {
        try {
            $this->currencyReference($currencyCode);
            return true;
        } catch (\Throwable $error) {
            return false;
        }
    }

    /**
     * The reference or code this pass pays the given currency with.
     *
     * A configuration saved before the references existed names its currency by
     * its title, so the editor shows the currency the pass really uses.
     */
    public function currencyReferenceFor(string $currencyCode): ?string
    {
        try {
            return $this->currencyReference($currencyCode);
        } catch (\Throwable $error) {
            return null;
        }
    }

    /**
     * The currency a configured code names.
     *
     * A code the site registered is the currency the administrator chose. The
     * game's Zen is the one exception: a site may declare it under its own
     * name, and the Zen a BattlePass delivers is always that account Zen. A
     * code the site does not know is refused instead of being replaced by
     * another currency: a price paid in a currency nobody configured, and a
     * reward delivered in one, are both a false statement about the pass.
     *
     * @param array<string,array<string,mixed>> $definitions The registered currencies.
     */
    public static function resolveCurrencyCode(string $currencyCode, array $definitions): string
    {
        $code = strtoupper(trim($currencyCode));
        if ($code === '') {
            throw new \DomainException('La moneda del pase no está configurada.');
        }
        if (isset($definitions[$code])) {
            return $code;
        }
        if ($code === 'ZEN') {
            foreach ($definitions as $candidate => $meta) {
                $candidate = (string)$candidate;
                if ($candidate === 'ZEN') {
                    continue;
                }
                if (stripos($candidate, 'ZEN') !== false && !empty($meta['is_native'])) {
                    return $candidate;
                }
            }
        }
        throw new \DomainException(
            'La moneda configurada (' . $code . ') no está registrada en este servidor. '
            . 'Registrala en Commerce Core → Currencies o elegí otra moneda en la configuración del pase.'
        );
    }

    /**
     * The currency the pass pays with.
     *
     * A currency the website configured on its Credits Configurations page is
     * paid through the configured wallet, so the pass spends and delivers the
     * very currency the administrator chose there. Every other code belongs to
     * the commerce registry and is paid through the adapter.
     */
    private function currencyReference(string $currencyCode): string
    {
        $code = trim($currencyCode);
        if ($code === '') {
            throw new \DomainException('La moneda del pase no está configurada.');
        }
        $wallet = $this->credits();
        if ($wallet !== null) {
            if (preg_match('/\Acredit:[1-9][0-9]{0,9}\z/Di', $code)) {
                // The configuration keeps a reference in its own case.
                return strtolower($code);
            }
            $reference = $wallet->referenceForName($code);
            if ($reference !== null) {
                return $reference;
            }
        }
        if ($this->adapter === null) {
            throw new \DomainException('The commerce runtime is required to resolve a currency.');
        }
        return self::resolveCurrencyCode($code, $this->adapter->currencies()->definitions());
    }

    /** The configured wallet of the website, when the pass runs with one. */
    private function credits(): ?CreditCurrencies
    {
        return $this->credits;
    }

    private function readCurrencyBalance(string $currencyCode, string $account, ?string $character, bool $lock): int
    {
        $reference = $this->currencyReference($currencyCode);
        $wallet = $this->credits();
        if ($wallet !== null && stripos($reference, 'credit:') === 0) {
            return $lock
                ? $wallet->balanceSnapshot($reference, $account, $character, true)['balance']
                : $wallet->balance($reference, $account, $character);
        }
        $currencies = $this->adapter->currencies();
        return $currencies->balance($reference, $account, $character, $lock);
    }

    private function adjustCurrencyBalance(string $currencyCode, string $account, int $delta, ?string $character): int
    {
        $reference = $this->currencyReference($currencyCode);
        $wallet = $this->credits();
        if ($wallet !== null && stripos($reference, 'credit:') === 0) {
            return $wallet->adjust($reference, $account, $delta, 'battlepass', $character);
        }
        $currencies = $this->adapter->currencies();
        return $currencies->adjust($reference, $account, $delta, $character);
    }

    private function acquireAccountLock(string $account): void
    {
        // The lock belongs to the transaction, so it is released with it. The
        // wait is short on purpose: a request that already holds the lock must
        // never freeze the pages of the same account.
        $lockRes = $this->db->fetchOne(
            "DECLARE @r int; EXEC @r = sys.sp_getapplock @Resource = :res, @LockMode = 'Exclusive', @LockOwner = 'Transaction', @LockTimeout = 3000; SELECT @r AS lock_result;",
            ['res' => 'ZendaMod.CommerceCore.BattlePass.' . $account]
        );
        if (!is_array($lockRes) || (int)($lockRes['lock_result'] ?? -1) < 0) {
            throw new \RuntimeException('Otra operacion del Pase de Batalla esta en curso para esta cuenta. Intentalo de nuevo en un momento.');
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function ensureAccountRowLocked(string $account, int $seasonId): array
    {
        $accTable = Sql::table($this->schema, BattlePassSchema::TABLE_ACCOUNTS);
        $row = $this->db->fetchOne(
            'SELECT * FROM ' . $accTable . ' WITH (UPDLOCK, HOLDLOCK) WHERE season_id = :sid AND account_id = :acc',
            ['sid' => $seasonId, 'acc' => $account]
        );
        if (is_array($row)) {
            return $row;
        }
        $this->db->execute(
            'INSERT INTO ' . $accTable . ' (season_id, account_id, bp_xp, elite_unlocked) VALUES (:sid, :acc, 0, 0)',
            ['sid' => $seasonId, 'acc' => $account]
        );
        $created = $this->db->fetchOne(
            'SELECT * FROM ' . $accTable . ' WITH (UPDLOCK, HOLDLOCK) WHERE season_id = :sid AND account_id = :acc',
            ['sid' => $seasonId, 'acc' => $account]
        );
        return is_array($created) ? $created : ['season_id' => $seasonId, 'account_id' => $account, 'bp_xp' => 0, 'elite_unlocked' => 0];
    }

    /**
     * AdminCP helper: adjusts an account's BattlePass XP or Elite status.
     *
     * @return array<string,mixed>
     */
    public function adminAdjustAccount(string $account, int $xpDelta, ?bool $setElite, string $staffActor, string $actorIp = '127.0.0.1'): array
    {
        $this->requireRuntime();
        SqlIdentifier::account($account);
        $cfg = $this->settings();
        $seasonId = (int)$cfg['season_id'];

        return $this->db->transaction(function () use ($account, $seasonId, $xpDelta, $setElite, $staffActor, $actorIp, $cfg): array {
            $this->acquireAccountLock($account);
            $accRow = $this->ensureAccountRowLocked($account, $seasonId);
            $newXp = max(0, (int)($accRow['bp_xp'] ?? 0) + $xpDelta);
            $newElite = $setElite !== null ? ($setElite ? 1 : 0) : (int)($accRow['elite_unlocked'] ?? 0);

            $accTable = Sql::table($this->schema, BattlePassSchema::TABLE_ACCOUNTS);
            $logTable = Sql::table($this->schema, BattlePassSchema::TABLE_LOGS);

            $this->db->execute(
                'UPDATE ' . $accTable . ' SET bp_xp = :xp, elite_unlocked = :el, updated_at = SYSUTCDATETIME() WHERE season_id = :sid AND account_id = :acc',
                ['xp' => $newXp, 'el' => $newElite, 'sid' => $seasonId, 'acc' => $account]
            );

            $lvlInfo = BattlePassSettings::levelForXp($newXp, $cfg);
            $ik = 'admin:' . bin2hex(random_bytes(12));
            $this->db->execute(
                'INSERT INTO ' . $logTable . ' (season_id, account_id, character_name, action_type, source_key, resource_label, units_sacrificed, bpxp_delta, bpxp_after, level_after, idempotency_key, actor_ip) '
                . 'VALUES (:sid, :acc, :chr, :act, :src, :lbl, 0, :delta, :xpa, :lvla, :ik, :ip)',
                [
                    'sid' => $seasonId,
                    'acc' => $account,
                    'chr' => substr($staffActor, 0, 20),
                    'act' => 'ADMIN_ADJUST',
                    'src' => 'admin',
                    'lbl' => 'Ajuste Admin (' . ($xpDelta >= 0 ? '+' . $xpDelta : (string)$xpDelta) . ' BP XP)',
                    'delta' => $xpDelta,
                    'xpa' => $newXp,
                    'lvla' => $lvlInfo['level'],
                    'ik' => $ik,
                    'ip' => substr($actorIp, 0, 45),
                ]
            );

            return $this->playerState($account);
        });
    }

    /**
     * AdminCP helper: lists recent sacrifice and claim logs across the server.
     *
     * @return array<int,array<string,mixed>>
     */
    public function adminRecentLogs(int $limit = 50): array
    {
        if ($this->db === null) {
            return [];
        }
        try {
            BattlePassSchema::ensureReady($this->db, $this->schema);
            $logTable = Sql::table($this->schema, BattlePassSchema::TABLE_LOGS);
            $lim = max(1, min(200, $limit));
            return $this->db->fetchAll(
                'SELECT TOP ' . $lim . ' * FROM ' . $logTable . ' ORDER BY id DESC'
            );
        } catch (\Throwable $ignored) {
            return [];
        }
    }

    private static function classLabel(int $code): string
    {
        $map = [
            0 => 'Dark Wizard', 1 => 'Soul Master', 2 => 'Grand Master', 3 => 'Grand Master',
            16 => 'Dark Knight', 17 => 'Blade Knight', 18 => 'Blade Master', 19 => 'Blade Master',
            32 => 'Fairy Elf', 33 => 'Muse Elf', 34 => 'High Elf', 35 => 'High Elf',
            48 => 'Magic Gladiator', 49 => 'Duel Master', 50 => 'Duel Master',
            64 => 'Dark Lord', 65 => 'Lord Emperor', 66 => 'Lord Emperor',
            80 => 'Summoner', 81 => 'Bloody Summoner', 82 => 'Dimension Master', 83 => 'Dimension Master',
            96 => 'Rage Fighter', 97 => 'Fist Master', 98 => 'Fist Master',
            112 => 'Grow Lancer', 114 => 'Mirage Lancer',
        ];
        return $map[$code] ?? ('Class #' . $code);
    }
}
