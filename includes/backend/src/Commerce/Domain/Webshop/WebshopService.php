<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Webshop;

use WebEngine\Backend\Database\Universal\Commerce\SqlIdentifier;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Config\WebshopSettings;
use WebEngine\Backend\Commerce\Domain\Items\AncientType;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemCompatibilityValidator;
use WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Audit;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\WebshopSchema;

/**
 * Enterprise Webshop Checkout, Custom Item Maker & Multi-Vault Delivery Service (WebshopService).
 *
 * Orchestrates:
 *  - Real-time Custom Item Maker pricing (`calculateCustomPrice`) and live tooltip previews (`previewTooltip`).
 *  - Pre-flight custom item and warehouse validation (`validateCustom`).
 *  - Atomic, idempotent multi-vault checkout (`buy`) for SINGLE, CUSTOM, and PACKAGE orders.
 */
final class WebshopService
{
    private SqlConnectionInterface $db;
    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private ItemCatalogService $itemCatalog;
    private WebshopCatalogService $catalogService;
    private ItemPackageService $packageService;
    private ItemTooltipService $tooltip;
    private ItemCompatibilityValidator $validator;
    private MultiWarehouseService $multiWarehouse;
    private string $schema;
    private ?string $settingsPath;

    public function __construct(
        SqlConnectionInterface $db,
        DatabaseAdapterInterface $adapter,
        ItemCodecInterface $codec,
        ItemCatalogService $itemCatalog,
        WebshopCatalogService $catalogService,
        ItemPackageService $packageService,
        ItemTooltipService $tooltip,
        ItemCompatibilityValidator $validator,
        MultiWarehouseService $multiWarehouse,
        string $schema = 'dbo',
        ?string $settingsPath = null
    ) {
        Sql::identifier($schema);
        $this->db = $db;
        $this->adapter = $adapter;
        $this->codec = $codec;
        $this->itemCatalog = $itemCatalog;
        $this->catalogService = $catalogService;
        $this->packageService = $packageService;
        $this->tooltip = $tooltip;
        $this->validator = $validator;
        $this->multiWarehouse = $multiWarehouse;
        $this->schema = $schema;
        $this->settingsPath = $settingsPath;
    }

    /**
     * Reads configured Webshop module settings and Custom Item Maker limits from webshop.xml.
     *
     * @return array<string,string>
     */
    public function globalSettings(): array
    {
        return WebshopSettings::read($this->settingsPath ?? WebshopSettings::path());
    }

    public function assertFeatureEnabled(string $feature): void
    {
        $settings = $this->globalSettings();
        // The Webshop's own activation setting is the switch: a deployment
        // that never turned the Webshop off keeps working exactly as before.
        if (empty($settings['active'])) {
            throw new \DomainException('Webshop is currently disabled.');
        }
        $features = [
            'catalog' => ['enable_catalog', 'Item Catalog'],
            'packages' => ['enable_packages', 'Item Sets & Bundles'],
            'custom' => ['enable_custom_maker', 'Custom Item Maker'],
        ];
        if (!isset($features[$feature])) {
            throw new \DomainException('Unknown Webshop feature.');
        }
        [$key, $label] = $features[$feature];
        if (empty($settings[$key])) {
            throw new \DomainException($label . ' is currently disabled.');
        }
    }

    private function assertSupportedMakerItem(int $group, int $index): void
    {
        if ($this->itemCatalog->item($group, $index) === null) {
            throw new \DomainException('This item is not supported in the loaded item catalog.');
        }
    }

    /**
     * Resolves default pricing formula weights configured in AdminCP for custom item maker.
     *
     * @return array<string,int>
     */
    public function globalPricingRules(): array
    {
        $cfg = $this->globalSettings();
        return [
            'level_weight' => max(0, (int)($cfg['maker_pricing_level'] ?? 15)),
            'additional_weight' => max(0, (int)($cfg['maker_pricing_additional'] ?? 20)),
            'skill_price' => max(0, (int)($cfg['maker_pricing_skill'] ?? 50)),
            'luck_price' => max(0, (int)($cfg['maker_pricing_luck'] ?? 75)),
            'exc_option_weight' => max(0, (int)($cfg['maker_pricing_exc'] ?? 100)),
            'ancient_tier1_price' => max(0, (int)($cfg['maker_pricing_ancient_tier1'] ?? 200)),
            'ancient_tier2_price' => max(0, (int)($cfg['maker_pricing_ancient_tier2'] ?? 350)),
            'harmony_price' => max(0, (int)($cfg['maker_pricing_harmony'] ?? 150)),
            'option380_price' => max(0, (int)($cfg['maker_pricing_option380'] ?? 180)),
            'socket_slot_weight' => max(0, (int)($cfg['maker_pricing_socket'] ?? 120)),
        ];
    }

    /**
     * Resolves global custom maker bounds configured in AdminCP.
     *
     * @return array<string,mixed>
     */
    public function globalMakerLimits(): array
    {
        $cfg = $this->globalSettings();
        return [
            'max_level' => max(0, min(15, (int)($cfg['maker_max_level'] ?? 15))),
            'max_additional' => max(0, min(28, (int)($cfg['maker_max_additional'] ?? 28))),
            'allow_skill' => !empty($cfg['maker_allow_skill']),
            'allow_luck' => !empty($cfg['maker_allow_luck']),
            'max_exc' => max(0, min(6, (int)($cfg['maker_max_exc'] ?? 6))),
            'allow_ancient' => !empty($cfg['maker_allow_ancient']),
            'allow_harmony' => !empty($cfg['maker_allow_harmony']),
            'allow_option380' => !empty($cfg['maker_allow_option380']),
            'max_sockets' => max(0, min(5, (int)($cfg['maker_max_sockets'] ?? 5))),
        ];
    }

    /**
     * Calculates the dynamic price for a single or customized item based on its base price
     * and formula weights configured in `pricing_rules`.
     *
     * @param array<string,mixed> $catalogItem Enriched or raw row from `ZendaWeb_webshop_items`
     * @param array<string,mixed> $normalized Normalized item properties from `ItemCompatibilityValidator`
     * @return array{base_price:int,modifiers:array<string,int>,total_price:int,currency_code:string}
     */
    public function calculateCustomPrice(array $catalogItem, array $normalized): array
    {
        $basePrice = max(0, (int)($catalogItem['base_price'] ?? 0));
        $currencyCode = (string)($catalogItem['currency_code'] ?? '');
        $globalRules = $this->globalPricingRules();
        $itemRules = is_array($catalogItem['pricing_rules'] ?? null)
            ? $catalogItem['pricing_rules']
            : (json_decode((string)($catalogItem['pricing_rules'] ?? '{}'), true) ?: []);
        $rules = array_merge($globalRules, $itemRules);

        $modifiers = [];
        $level = max(0, (int)($normalized['level'] ?? 0));
        $minLevel = (int)($catalogItem['limits']['min_level'] ?? $catalogItem['min_level'] ?? 0);
        $billableLevels = max(0, $level - $minLevel);

        $levelWeight = max(0, (int)($rules['level_weight'] ?? 15));
        if ($billableLevels > 0 && $levelWeight > 0) {
            $modifiers['level'] = $billableLevels * $levelWeight;
        }

        $additional = max(0, (int)($normalized['additional'] ?? 0));
        $additionalWeight = max(0, (int)($rules['additional_weight'] ?? 20));
        if ($additional > 0 && $additionalWeight > 0) {
            $modifiers['additional'] = $additional * $additionalWeight;
        }

        if (!empty($normalized['skill'])) {
            $skillPrice = max(0, (int)($rules['skill_price'] ?? 50));
            if ($skillPrice > 0) {
                $modifiers['skill'] = $skillPrice;
            }
        }

        if (!empty($normalized['luck'])) {
            $luckPrice = max(0, (int)($rules['luck_price'] ?? 75));
            if ($luckPrice > 0) {
                $modifiers['luck'] = $luckPrice;
            }
        }

        $excMask = max(0, min(63, (int)($normalized['excellent'] ?? 0)));
        $excCount = $this->countBits($excMask);
        $excWeight = max(0, (int)($rules['exc_option_weight'] ?? 100));
        if ($excCount > 0 && $excWeight > 0) {
            $modifiers['excellent'] = $excCount * $excWeight;
        }

        $ancient = (int)($normalized['ancient'] ?? 0);
        if ($ancient > 0) {
            // The price follows the type, not a range of byte values. The
            // two types the platform knows are tier one and tier two.
            $isTier2 = $ancient === AncientType::TIER_TWO;
            $ancPrice = $isTier2
                ? max(0, (int)($rules['ancient_tier2_price'] ?? 350))
                : max(0, (int)($rules['ancient_tier1_price'] ?? 200));
            if ($ancPrice > 0) {
                $modifiers['ancient'] = $ancPrice;
            }
        }

        $harmony = max(0, (int)($normalized['harmony'] ?? 0));
        if ($harmony > 0) {
            $harmPrice = max(0, (int)($rules['harmony_price'] ?? 150));
            if ($harmPrice > 0) {
                $modifiers['harmony'] = $harmPrice;
            }
        }

        if (!empty($normalized['option380'])) {
            $opt380Price = max(0, (int)($rules['option380_price'] ?? 180));
            if ($opt380Price > 0) {
                $modifiers['option380'] = $opt380Price;
            }
        }

        $sockets = is_array($normalized['sockets'] ?? null) ? $normalized['sockets'] : [];
        $activeSockets = 0;
        foreach ($sockets as $sv) {
            if ((int)$sv !== 255) {
                ++$activeSockets;
            }
        }
        $socketWeight = max(0, (int)($rules['socket_slot_weight'] ?? 120));
        if ($activeSockets > 0 && $socketWeight > 0) {
            $modifiers['sockets'] = $activeSockets * $socketWeight;
        }

        // Stackable single jewel scaling (when stack_unit_price is set and stack_size > 1)
        $stackSize = max(1, (int)($normalized['stack_size'] ?? (!empty($catalogItem['is_stackable']) ? ($normalized['durability'] ?? 1) : 1)));
        if ($stackSize > 1 && isset($rules['stack_unit_price'])) {
            $unitPrice = max(0, (int)$rules['stack_unit_price']);
            $stackExtra = max(0, ($stackSize * $unitPrice) - $basePrice);
            if ($stackExtra > 0) {
                $modifiers['stack'] = $stackExtra;
            }
        }

        $cfg = $this->globalSettings();
        $discountPct = max(0, min(90, (int)($cfg['global_discount_percent'] ?? 0)));
        $subtotal = $basePrice + array_sum($modifiers);
        $totalPrice = $subtotal;
        if ($discountPct > 0) {
            $discountAmount = (int)round(($subtotal * $discountPct) / 100);
            $totalPrice = max(0, $subtotal - $discountAmount);
            $modifiers['discount'] = -$discountAmount;
        }

        return [
            'base_price' => $basePrice,
            'modifiers' => $modifiers,
            'total_price' => max(0, $totalPrice),
            'currency_code' => $currencyCode,
        ];
    }

    /**
     * Generates a live MU-style tooltip payload + HTML and dynamic price calculation
     * for `POST /api/webshop/preview-tooltip`.
     *
     * @param array<string,mixed> $request
     * @return array<string,mixed>
     */
    public function previewTooltip(array $request): array
    {
        $this->catalogService->ensureInitialized();
        $webshopItemId = isset($request['item_id']) ? (int)$request['item_id'] : 0;
        $isCustomMaker = !empty($request['custom_maker']) || !empty($request['is_custom']);
        if ($isCustomMaker) {
            $this->assertFeatureEnabled('custom');
        }
        $rawRule = null;
        if ($webshopItemId > 0) {
            $rawRule = $this->fetchRawWebshopItem($webshopItemId, false);
        }
        if ($webshopItemId <= 0 && !$isCustomMaker && $rawRule === null && isset($request['group'], $request['index']) && !isset($request['custom_maker'])) {
            $rawRule = $this->fetchRawWebshopItemByGroupIndex((int)$request['group'], (int)$request['index'], false);
        }
        if ($webshopItemId > 0 && ($rawRule === null || empty($rawRule['is_enabled']))) {
            throw new \DomainException('The selected Webshop item is unavailable.');
        }
        $persistedRule = $rawRule !== null;
        if ($rawRule === null) {
            $makerLimits = $this->globalMakerLimits();
            $makerSettings = $this->globalSettings();
            $makerCurrency = (string)($makerSettings['maker_currency_code'] ?? '');
            if ($makerCurrency === '') $makerCurrency = (string)($request['currency_code'] ?? $this->catalogService->defaultCurrencyCode());
            if ($isCustomMaker && $makerSettings['maker_currency_code'] !== '' && !isset($this->catalogService->availableCurrencies()[$makerCurrency])) {
                throw new \DomainException('The configured custom maker currency is not enabled. Review the Webshop Config Profile.');
            }
            $rawRule = [
                'item_group' => (int)($request['group'] ?? 0),
                'item_index' => (int)($request['index'] ?? 0),
                'base_price' => $isCustomMaker && $makerSettings['maker_currency_code'] !== '' ? (int)$makerSettings['maker_base_price'] : max(0, (int)($request['base_price'] ?? $makerSettings['maker_base_price'])),
                'currency_code' => $isCustomMaker ? $makerCurrency : (string)($request['currency_code'] ?? $makerCurrency),
                'pricing_rules' => $this->globalPricingRules(),
                'min_level' => 0,
                'max_level' => $makerLimits['max_level'],
                'max_additional' => (int)intdiv($makerLimits['max_additional'], 4),
                'allow_skill' => $makerLimits['allow_skill'] ? 1 : 0,
                'allow_luck' => $makerLimits['allow_luck'] ? 1 : 0,
                'min_exc_options' => 0,
                'max_exc_options' => $makerLimits['max_exc'],
                'allowed_exc_mask' => 63,
                'allow_ancient' => $makerLimits['allow_ancient'] ? 1 : 0,
                'allow_harmony' => $makerLimits['allow_harmony'] ? 1 : 0,
                'allow_option380' => $makerLimits['allow_option380'] ? 1 : 0,
                'max_sockets' => $makerLimits['max_sockets'],
            ];
        }

        if (!$persistedRule) {
        // Draft maker previews only; a persisted listing cannot be overridden.
        if (!$isCustomMaker && isset($request['base_price'])) {
            $rawRule['base_price'] = max(0, (int)$request['base_price']);
        }
        if (!$isCustomMaker && isset($request['currency_code']) && is_string($request['currency_code']) && $request['currency_code'] !== '') {
            $rawRule['currency_code'] = $request['currency_code'];
        }
        if (isset($request['allow_ancient'])) {
            $rawRule['allow_ancient'] = !empty($request['allow_ancient']) ? 1 : 0;
        }
        if (isset($request['allow_harmony'])) {
            $rawRule['allow_harmony'] = !empty($request['allow_harmony']) ? 1 : 0;
        }
        if (isset($request['allow_option380'])) {
            $rawRule['allow_option380'] = !empty($request['allow_option380']) ? 1 : 0;
        }
        if (isset($request['allow_skill'])) {
            $rawRule['allow_skill'] = !empty($request['allow_skill']) ? 1 : 0;
        }
        if (isset($request['allow_luck'])) {
            $rawRule['allow_luck'] = !empty($request['allow_luck']) ? 1 : 0;
        }
        if (isset($request['max_sockets'])) {
            $rawRule['max_sockets'] = max(0, min(5, (int)$request['max_sockets']));
        }
        if (isset($request['max_level'])) {
            $rawRule['max_level'] = max(0, min(15, (int)$request['max_level']));
        }
        if (isset($request['min_level'])) {
            $rawRule['min_level'] = max(0, min(15, (int)$request['min_level']));
        }
        if (isset($request['max_exc_options'])) {
            $rawRule['max_exc_options'] = max(0, min(6, (int)$request['max_exc_options']));
        }
        if (isset($request['min_exc_options'])) {
            $rawRule['min_exc_options'] = max(0, min(6, (int)$request['min_exc_options']));
        }
        if (isset($request['allowed_exc_mask'])) {
            $rawRule['allowed_exc_mask'] = (int)$request['allowed_exc_mask'];
        }

        }

        $request['group'] = (int)($rawRule['item_group'] ?? $request['group'] ?? 0);
        $request['index'] = (int)($rawRule['item_index'] ?? $request['index'] ?? 0);

        if ($persistedRule) {
            $defaults = SaleConfiguration::defaults($rawRule);
            // Respect legacy aliases instead of masking them with a default zero.
            if (isset($request['option']) || isset($request['opt'])) unset($defaults['additional']);
            $request = array_replace($defaults, $request);
        }
        $validation = $this->validator->validate($request, $rawRule);
        if ($isCustomMaker) {
            try {
                $this->assertSupportedMakerItem($request['group'], $request['index']);
            } catch (\DomainException $e) {
                $validation['valid'] = false;
                array_unshift($validation['errors'], $e->getMessage());
            }
        }
        $normalized = $validation['normalized'];
        $characterStats = is_array($request['character_stats'] ?? null) ? $request['character_stats'] : null;

        $tooltipProps = $normalized;
        if ($persistedRule) {
            $tooltipProps['name'] = (string)($rawRule['title'] ?? $rawRule['name'] ?? $this->itemCatalog->definition((int)$normalized['group'], (int)$normalized['index'])['name']);
            $tooltipProps['is_stackable'] = !empty($rawRule['is_stackable']);
        }
        $tooltipPayload = $this->tooltip->buildPayload($tooltipProps, $characterStats);
        $pricing = $this->calculateCustomPrice($rawRule, $normalized);

        return [
            'valid' => $validation['valid'],
            'errors' => $validation['errors'],
            'item' => $normalized,
            'pricing' => $pricing,
            'tooltip' => $tooltipPayload,
            'html' => $tooltipPayload['html'],
            'tooltip_html' => $tooltipPayload['html'],
        ];
    }

    /**
     * Alias for validateCustom supporting custom item preview workflows.
     */
    public function previewCustomItem(array $request, ?array $characterStats = null): array
    {
        if ($characterStats !== null) {
            $request['character_stats'] = $characterStats;
        }
        if (!empty($request['item_id']) && empty($request['custom_maker']) && empty($request['is_custom'])) {
            $this->assertFeatureEnabled('catalog');
            return $this->previewTooltip($request);
        }
        return $this->validateCustom($request);
    }

    /**
     * Validates a custom item configuration, calculates exact price, and checks warehouse space
     * and dynamic currency balance for `POST /api/webshop/validate-custom`.
     *
     * @param array<string,mixed> $request
     */
    public function validateCustom(array $request, ?string $account = null): array
    {
        $request['custom_maker'] = true;
        $preview = $this->previewTooltip($request);
        $normalized = $preview['item'];
        $pricing = $preview['pricing'];
        $errors = $preview['errors'];

        $vaultCheck = null;
        $balanceCheck = null;

        if ($errors === [] && $account !== null && $account !== '') {
            $preferredVault = isset($request['vault_id']) && $request['vault_id'] !== '' && $request['vault_id'] !== 'auto'
                ? (int)$request['vault_id']
                : null;
            $dims = $this->itemCatalog->dimensions((int)$normalized['group'], (int)$normalized['index']);
            try {
                $resolved = $this->multiWarehouse->resolveTargetVault(
                    $account,
                    [['group' => (int)$normalized['group'], 'index' => (int)$normalized['index'], 'width' => $dims['width'], 'height' => $dims['height']]],
                    $preferredVault,
                    false
                );
                $vaultCheck = [
                    'fits' => true,
                    'vault_id' => $resolved['vault_id'],
                    'slot' => $resolved['allocations'][0] ?? 0,
                ];
            } catch (\Throwable $e) {
                $vaultCheck = ['fits' => false, 'vault_id' => $preferredVault, 'error' => $e->getMessage()];
                $errors[] = $e->getMessage();
            }

            if ($pricing['currency_code'] !== '') {
                $character = isset($request['character']) && is_string($request['character']) && $request['character'] !== ''
                    ? trim($request['character'])
                    : null;
                try {
                    $balance = $this->adapter->currencies()->balance($pricing['currency_code'], $account, $character, false);
                    $sufficient = $balance >= $pricing['total_price'];
                    $balanceCheck = [
                        'currency_code' => $pricing['currency_code'],
                        'balance' => $balance,
                        'required' => $pricing['total_price'],
                        'sufficient' => $sufficient,
                    ];
                    if (!$sufficient) {
                        $errors[] = 'Insufficient ' . $pricing['currency_code'] . ' balance (' . $balance . ' available, ' . $pricing['total_price'] . ' required).';
                    }
                } catch (\Throwable $e) {
                    $balanceCheck = [
                        'currency_code' => $pricing['currency_code'],
                        'balance' => 0,
                        'required' => $pricing['total_price'],
                        'sufficient' => false,
                        'error' => $e->getMessage(),
                    ];
                }
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'item' => $normalized,
            'pricing' => $pricing,
            'vault_check' => $vaultCheck,
            'balance_check' => $balanceCheck,
            'tooltip' => $preview['tooltip'],
            'html' => $preview['html'] ?? ($preview['tooltip']['html'] ?? ''),
            'tooltip_html' => $preview['tooltip_html'] ?? ($preview['tooltip']['html'] ?? ''),
        ];
    }

    /**
     * Executes an atomic, idempotent checkout & multi-vault delivery pipeline (`POST /api/webshop/buy`)
     * for SINGLE, CUSTOM, or PACKAGE orders.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public function buy(string $account, array $payload, string $actorIp = '127.0.0.1'): array
    {
        SqlIdentifier::account($account);
        $this->catalogService->ensureInitialized();

        $orderType = strtoupper(trim((string)($payload['order_type'] ?? 'SINGLE')));
        if (!in_array($orderType, ['SINGLE', 'CUSTOM', 'PACKAGE'], true)) {
            throw new \DomainException('Invalid webshop order_type. Must be SINGLE, CUSTOM, or PACKAGE.');
        }
        $this->assertFeatureEnabled(['SINGLE' => 'catalog', 'CUSTOM' => 'custom', 'PACKAGE' => 'packages'][$orderType]);

        $idempotencyKey = trim((string)($payload['idempotency_key'] ?? ''));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw new \DomainException('A valid idempotency_key (1..64 characters) is required for Webshop checkout.');
        }

        $character = isset($payload['character']) && is_string($payload['character']) && trim($payload['character']) !== ''
            ? trim($payload['character'])
            : null;
        if ($character !== null) {
            SqlIdentifier::character($character);
        }

        $realmId = max(1, (int)($payload['realm_id'] ?? $payload['server_id'] ?? 1));
        $cfg = $this->globalSettings();
        $preferredVaultId = isset($payload['vault_id']) && $payload['vault_id'] !== '' && $payload['vault_id'] !== 'auto'
            ? (int)$payload['vault_id']
            : (isset($payload['vault_number']) && $payload['vault_number'] !== '' && $payload['vault_number'] !== 'auto' ? (int)$payload['vault_number'] : null);

        if ($preferredVaultId === null && ($cfg['delivery_vault_mode'] ?? 'smart_auto') === 'active_only') {
            try {
                $preferredVaultId = $this->multiWarehouse->getActiveVaultIndex($account);
            } catch (\Throwable $ignored) {
                $preferredVaultId = 0;
            }
        }

        // Pre-flight check: if order was already completed with this idempotency_key, return saved order immediately
        $existingOrder = $this->findOrderByIdempotencyKey($idempotencyKey, false);
        if ($existingOrder !== null && (string)$existingOrder['account_id'] === $account) {
            return $this->formatOrderResponse($existingOrder, true);
        }

        $requireOffline = !empty($cfg['require_offline']);

        // Step 1: Pre-flight offline & adapter writability checks
        if ($this->codec instanceof \WebEngine\Backend\Omniversal\Items\Hex32ByteCodec && !$this->codec->writable()) {
            throw new \DomainException('Item binary writing is disabled until the server codec layout is verified.');
        }
        $this->adapter->assertWritable();
        if ($requireOffline) {
            $this->adapter->online()->assertOffline($account, false);
        }

        // Step 2: Execute atomic transaction with pessimistic locking, serial generation, binary injection, and currency deduction
        return $this->db->transaction(function () use (
            $account,
            $character,
            $orderType,
            $idempotencyKey,
            $realmId,
            $preferredVaultId,
            $payload,
            $actorIp,
            $requireOffline
        ): array {
            $lockRes = $this->db->fetchOne(
                "DECLARE @r int; EXEC @r = sys.sp_getapplock @Resource = :res, @LockMode = 'Exclusive', @LockOwner = 'Transaction', @LockTimeout = 10000; SELECT @r AS lock_result;",
                ['res' => 'ZendaMod.CommerceCore.Webshop.' . $account]
            );
            if (!is_array($lockRes) || (int)($lockRes['lock_result'] ?? -1) < 0) {
                throw new \RuntimeException('Could not acquire Webshop checkout lock for this account.');
            }

            // Re-check idempotency inside transaction lock
            $existingInTx = $this->findOrderByIdempotencyKey($idempotencyKey, true);
            if ($existingInTx !== null) {
                if ((string)$existingInTx['account_id'] !== $account) {
                    throw new \DomainException('Idempotency key belongs to another account.');
                }
                return $this->formatOrderResponse($existingInTx, true);
            }

            // Re-verify offline status inside transaction
            if ($requireOffline) {
                $this->adapter->online()->assertOffline($account, true);
            }

            // Resolve items, currency, and total price under pessimistic lock
            if ($orderType === 'PACKAGE') {
                $pkgId = (int)($payload['package_id'] ?? $payload['reference_id'] ?? 0);
                if ($pkgId <= 0) {
                    throw new \DomainException('A valid package_id is required for PACKAGE orders.');
                }
                $pkgRow = $this->fetchRawPackage($pkgId, true);
                if ($pkgRow === null || empty($pkgRow['is_enabled'])) {
                    throw new \DomainException('The selected Webshop package is unavailable.');
                }
                if (isset($pkgRow['stock_limit']) && $pkgRow['stock_limit'] !== null && (int)$pkgRow['sold_count'] >= (int)$pkgRow['stock_limit']) {
                    throw new \DomainException('This Webshop package is out of stock.');
                }

                $hydratedPkg = $this->packageService->getPackage($pkgId);
                if ($hydratedPkg === null || empty($hydratedPkg['items'])) {
                    throw new \DomainException('The selected Webshop package contains no items.');
                }

                $currencyCode = (string)$hydratedPkg['currency_code'];
                $totalPrice = (int)$hydratedPkg['final_price'];
                $referenceId = $pkgId;
                $itemsToSynthesize = [];

                foreach ($hydratedPkg['items'] as $comp) {
                    $val = $this->validator->validate($comp['properties'], null);
                    if (!$val['valid']) {
                        throw new \DomainException('Package component validation failed: ' . implode(' ', $val['errors']));
                    }
                    $itemsToSynthesize[] = $val['normalized'];
                }
            } else {
                $optionsInput = is_array($payload['options'] ?? null) ? $payload['options']
                    : (is_array($payload['custom_item'] ?? null) ? $payload['custom_item'] : $payload);
                $itemId = (int)($payload['item_id'] ?? $payload['reference_id'] ?? 0);
                $isMakerOrder = $orderType === 'CUSTOM' && $itemId <= 0 && (int)($optionsInput['item_id'] ?? 0) <= 0;
                if ($orderType === 'CUSTOM' && $itemId <= 0) {
                    $itemId = (int)($optionsInput['item_id'] ?? 0);
                    if ($itemId <= 0) {
                        $listed = $this->fetchRawWebshopItemByGroupIndex((int)($optionsInput['group'] ?? -1), (int)($optionsInput['index'] ?? -1), true);
                        $itemId = (int)($listed['id'] ?? 0);
                    }
                }
                if ($itemId <= 0) {
                    throw new \DomainException('A valid item_id is required for Webshop checkout.');
                }
                $itemRow = $this->fetchRawWebshopItem($itemId, true);
                if ($itemRow === null || empty($itemRow['is_enabled'])) {
                    throw new \DomainException('The selected Webshop item is unavailable.');
                }
                if (isset($itemRow['stock_limit']) && $itemRow['stock_limit'] !== null && (int)$itemRow['sold_count'] >= (int)$itemRow['stock_limit']) {
                    throw new \DomainException('This Webshop item is out of stock.');
                }

                $optionsInput['group'] = (int)$itemRow['item_group'];
                $optionsInput['index'] = (int)$itemRow['item_index'];
                if ($orderType === 'SINGLE') {
                    $defaults = SaleConfiguration::defaults($itemRow);
                    if (isset($optionsInput['option']) || isset($optionsInput['opt'])) unset($defaults['additional']);
                    $optionsInput = array_replace($defaults, $optionsInput);
                }

                if ($orderType === 'CUSTOM') {
                    $this->assertSupportedMakerItem((int)$optionsInput['group'], (int)$optionsInput['index']);
                    $makerSettings=$this->globalSettings();
                    // Profile pricing is opt-in; historical listing pricing is
                    // preserved until an operator chooses a profile currency.
                    if($isMakerOrder && $makerSettings['maker_currency_code']!==''){
                        $makerCurrency=$makerSettings['maker_currency_code'];
                        if(!isset($this->catalogService->availableCurrencies()[$makerCurrency]))throw new \DomainException('The configured custom maker currency is not enabled. Review the Webshop Config Profile.');
                        $itemRow['base_price']=(int)$makerSettings['maker_base_price'];
                        $itemRow['currency_code']=$makerCurrency;
                        $itemRow['pricing_rules']=$this->globalPricingRules();
                    }
                }
                $val = $this->validator->validate($optionsInput, $itemRow);
                if (!$val['valid']) {
                    throw new \DomainException(implode(' ', $val['errors']));
                }

                $normalizedItem = $val['normalized'];
                $pricing = $this->calculateCustomPrice($itemRow, $normalizedItem);
                $currencyCode = $pricing['currency_code'];
                $totalPrice = $pricing['total_price'];
                $referenceId = $itemId;
                $itemsToSynthesize = [$normalizedItem];
            }

            // Step 2b: Deduct dynamic currency via CommerceCore (zero hardcoded currency strings)
            $newBalance = 0;
            if ($totalPrice > 0) {
                $newBalance = $this->adapter->currencies()->adjust($currencyCode, $account, -$totalPrice, $character);
            } else {
                $newBalance = $this->adapter->currencies()->balance($currencyCode, $account, $character, true);
            }

            // Step 2c: Generate unique hardware/database item serials and encode binary blobs
            $encodedItems = [];
            $serialsGenerated = [];
            $hexDumps = [];
            $itemsDeliveredMeta = [];

            foreach ($itemsToSynthesize as $norm) {
                $serial = $this->adapter->serials()->next();
                $norm['serial'] = $serial;
                $bin = $this->codec->encode($norm);
                $hex = strtoupper(bin2hex($bin));
                $dims = $this->itemCatalog->dimensions((int)$norm['group'], (int)$norm['index']);
                $def = $this->itemCatalog->definition((int)$norm['group'], (int)$norm['index']);

                $encodedItems[] = [
                    'binary' => $bin,
                    'width' => (int)$dims['width'],
                    'height' => (int)$dims['height'],
                    'group' => (int)$norm['group'],
                    'index' => (int)$norm['index'],
                ];
                $serialsGenerated[] = $serial;
                $hexDumps[] = $hex;
                $itemsDeliveredMeta[] = [
                    'group' => (int)$norm['group'],
                    'index' => (int)$norm['index'],
                    'name' => (string)($def['name'] ?? ('Item (' . $norm['group'] . ',' . $norm['index'] . ')')),
                    'level' => (int)$norm['level'],
                    'durability' => (int)$norm['durability'],
                    'skill' => (bool)$norm['skill'],
                    'luck' => (bool)$norm['luck'],
                    'additional' => (int)$norm['additional'],
                    'excellent' => (int)$norm['excellent'],
                    'ancient' => (int)$norm['ancient'],
                    'harmony' => (int)$norm['harmony'],
                    'option380' => (bool)$norm['option380'],
                    'sockets' => $norm['sockets'],
                    'serial' => $serial,
                    'hex' => $hex,
                ];
            }

            // Step 2d: Inject encoded item(s) into target or auto-resolved Multi-Warehouse vault via CAS
            $deliveryResult = $this->multiWarehouse->deliverItemsInTransaction($account, $encodedItems, $preferredVaultId);
            $deliveredVaultId = $deliveryResult['vault_id'];
            foreach ($deliveryResult['slots'] as $idx => $slotIdx) {
                if (isset($itemsDeliveredMeta[$idx])) {
                    $itemsDeliveredMeta[$idx]['slot'] = $slotIdx;
                    $itemsDeliveredMeta[$idx]['vault_id'] = $deliveredVaultId;
                }
            }

            // The same global listing all channels administer owns the stock.
            (new WebshopListings($this->db, $this->schema))->recordSale($orderType === 'PACKAGE' ? 'package' : 'product', $referenceId);

            // Step 2f: Record transaction in ZendaWeb_transactions and immutable order log in ZendaWeb_webshop_orders_log
            $orderUuid = bin2hex(random_bytes(16));
            $txPayload = [
                'order_uuid' => $orderUuid,
                'order_type' => $orderType,
                'reference_id' => $referenceId,
                'catalog_listing_id' => $referenceId,
                'vault_id' => $deliveredVaultId,
                'currency_code' => $currencyCode,
                'total_price' => $totalPrice,
                'serials' => $serialsGenerated,
            ];
            $txTable = Sql::table($this->schema, 'ZendaWeb_transactions');
            $reqHash = hash('sha256', Sql::json($txPayload));
            $this->db->execute(
                'INSERT INTO ' . $txTable . ' (idempotency_key, request_hash, account_id, module, status, payload) '
                . "VALUES (:key, :hash, :acc, 'webshop', 'COMPLETED', :payload)",
                [
                    'key' => 'ws:' . substr($idempotencyKey, 0, 60),
                    'hash' => $reqHash,
                    'acc' => $account,
                    'payload' => Sql::json($txPayload),
                ]
            );
            $txRow = $this->db->fetchOne(
                'SELECT id FROM ' . $txTable . ' WHERE idempotency_key = :key',
                ['key' => 'ws:' . substr($idempotencyKey, 0, 60)]
            );
            $transactionId = isset($txRow['id']) ? (int)$txRow['id'] : null;

            $ordersTable = Sql::table($this->schema, WebshopSchema::TABLE_ORDERS_LOG);
            $this->db->execute(
                'INSERT INTO ' . $ordersTable . ' (order_uuid, idempotency_key, transaction_id, account_id, character_name, realm_id, vault_id, '
                . 'order_type, reference_id, catalog_listing_id, currency_code, total_price, items_delivered, serials_generated, hex_dumps, status, actor_ip) '
                . "VALUES (:uuid, :idemp, :txid, :acc, :char, :realm, :vault, :otype, :ref, :listing, :curr, :price, :items, :serials, :hexes, 'COMPLETED', :ip)",
                [
                    'uuid' => $orderUuid,
                    'idemp' => $idempotencyKey,
                    'txid' => $transactionId,
                    'acc' => $account,
                    'char' => $character,
                    'realm' => $realmId,
                    'vault' => $deliveredVaultId,
                    'otype' => $orderType,
                    'ref' => $referenceId,
                    'listing' => $referenceId,
                    'curr' => $currencyCode,
                    'price' => $totalPrice,
                    'items' => Sql::json($itemsDeliveredMeta),
                    'serials' => Sql::json($serialsGenerated),
                    'hexes' => Sql::json($hexDumps),
                    'ip' => substr($actorIp, 0, 45),
                ]
            );

            Audit::record(
                $this->db,
                $this->schema,
                $account,
                $actorIp,
                'webshop.buy.' . strtolower($orderType),
                'order:' . $orderUuid,
                [],
                [
                    'order_uuid' => $orderUuid,
                    'transaction_id' => $transactionId,
                    'vault_id' => $deliveredVaultId,
                    'currency_code' => $currencyCode,
                    'total_price' => $totalPrice,
                    'new_balance' => $newBalance,
                    'slots' => $deliveryResult['slots'],
                ]
            );

            return [
                'order_uuid' => $orderUuid,
                'idempotent_replay' => false,
                'replayed' => false,
                'transaction_id' => $transactionId,
                'account_id' => $account,
                'character_name' => $character,
                'realm_id' => $realmId,
                'vault_id' => $deliveredVaultId,
                'vault_number' => $deliveredVaultId,
                'order_type' => $orderType,
                'reference_id' => $referenceId,
                'catalog_listing_id' => $referenceId,
                'currency_code' => $currencyCode,
                'total_price' => $totalPrice,
                'new_balance' => $newBalance,
                'items_delivered' => count($itemsDeliveredMeta),
                'items' => $itemsDeliveredMeta,
                'serials_generated' => $serialsGenerated,
                'hex_dumps' => $hexDumps,
                'status' => 'COMPLETED',
            ];
        });
    }

    /**
     * Returns all active dynamic currencies registered in CommerceCore.
     *
     * @return array<string,array{code:string,name:string,owner:string,database:string,table:string,column:string}>
     */
    public function activeCurrencies(): array
    {
        return $this->catalogService->activeCurrencies();
    }

    /**
     * Retrieves balances for all active currencies for the given account.
     *
     * @param string $account
     * @param string|null $character
     * @return array<string,array{code:string,name:string,balance:int,decimals:int}>
     */
    public function balances(string $account, ?string $character = null): array
    {
        $currencies = $this->activeCurrencies();
        $result = [];
        foreach ($currencies as $code => $info) {
            try {
                $bal = $this->adapter->currencies()->balance($code, $account, $character, false);
                $result[$code] = [
                    'code' => $code,
                    'name' => $info['name'] ?? $code,
                    'balance' => (int)$bal,
                    'decimals' => (int)($info['decimals'] ?? 0),
                ];
            } catch (\Throwable $ignoreEx) {
                $result[$code] = [
                    'code' => $code,
                    'name' => $info['name'] ?? $code,
                    'balance' => 0,
                    'decimals' => (int)($info['decimals'] ?? 0),
                ];
            }
        }
        return $result;
    }

    public function catalog(): WebshopCatalogService
    {
        return $this->catalogService;
    }

    public function packages(): ItemPackageService
    {
        return $this->packageService;
    }

    /**
     * Returns recent Webshop orders for the given account or all recent orders if account is omitted.
     *
     * @return array<int,array>
     */
    public function orderHistory(?string $account = null, int $limit = 25): array
    {
        $this->catalogService->ensureInitialized();
        $ordersTable = Sql::table($this->schema, WebshopSchema::TABLE_ORDERS_LOG);
        $limitInt = max(1, min(100, $limit));

        if ($account !== null && $account !== '') {
            SqlIdentifier::account($account);
            $rows = $this->db->fetchAll(
                'SELECT TOP ' . $limitInt . ' * FROM ' . $ordersTable
                . ' WHERE account_id = :acc ORDER BY id DESC',
                ['acc' => $account]
            );
        } else {
            $rows = $this->db->fetchAll(
                'SELECT TOP ' . $limitInt . ' * FROM ' . $ordersTable . ' ORDER BY id DESC'
            );
        }

        return array_map(fn(array $r): array => $this->formatOrderResponse($r, false), $rows);
    }

    private function fetchRawWebshopItem(int $itemId, bool $lock): ?array
    {
        return (new WebshopListings($this->db, $this->schema))->find('product', $itemId, $lock);
    }

    private function fetchRawPackage(int $packageId, bool $lock): ?array
    {
        return (new WebshopListings($this->db, $this->schema))->find('package', $packageId, $lock);
    }

    private function findOrderByIdempotencyKey(string $idempotencyKey, bool $lock): ?array
    {
        $table = Sql::table($this->schema, WebshopSchema::TABLE_ORDERS_LOG);
        return $this->db->fetchOne(
            'SELECT * FROM ' . $table . ($lock ? ' WITH (UPDLOCK, HOLDLOCK)' : '') . ' WHERE idempotency_key = :key',
            ['key' => $idempotencyKey]
        );
    }

    private function fetchRawWebshopItemByGroupIndex(int $group, int $index, bool $lock): ?array
    {
        $source = (new WebshopListings($this->db, $this->schema))->source('product', $lock);
        return $this->db->fetchOne('SELECT TOP 1 * FROM ' . $source . ' ws WHERE item_group = :grp AND item_index = :idx AND is_enabled = 1 ORDER BY id', ['grp' => $group, 'idx' => $index]);
    }

    private function formatOrderResponse(array $row, bool $replay): array
    {
        $deliveredItems = json_decode((string)($row['items_delivered'] ?? '[]'), true) ?: [];
        return [
            'order_uuid' => (string)$row['order_uuid'],
            'idempotent_replay' => $replay,
            'replayed' => $replay,
            'transaction_id' => $row['transaction_id'] !== null ? (int)$row['transaction_id'] : null,
            'account_id' => (string)$row['account_id'],
            'character_name' => $row['character_name'] !== null ? (string)$row['character_name'] : null,
            'realm_id' => (int)($row['realm_id'] ?? 1),
            'vault_id' => (int)($row['vault_id'] ?? 0),
            'vault_number' => (int)($row['vault_id'] ?? 0),
            'order_type' => (string)$row['order_type'],
            'reference_id' => $row['reference_id'] !== null ? (int)$row['reference_id'] : null,
            'catalog_listing_id' => isset($row['catalog_listing_id']) ? (int)$row['catalog_listing_id'] : null,
            'currency_code' => (string)$row['currency_code'],
            'total_price' => (int)$row['total_price'],
            'items_delivered' => count($deliveredItems),
            'items_delivered_count' => count($deliveredItems),
            'items' => $deliveredItems,
            'serials_generated' => json_decode((string)($row['serials_generated'] ?? '[]'), true) ?: [],
            'hex_dumps' => json_decode((string)($row['hex_dumps'] ?? '[]'), true) ?: [],
            'status' => (string)($row['status'] ?? 'COMPLETED'),
            'created_at' => (string)($row['created_at'] ?? ''),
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
