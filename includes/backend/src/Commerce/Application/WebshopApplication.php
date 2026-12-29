<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Application;

use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Commerce\Domain\Items\AncientType;
use WebEngine\Backend\Commerce\Domain\Market\ItemVocabulary;
use WebEngine\Backend\Commerce\Domain\Webshop\ItemPackageService;
use WebEngine\Backend\Commerce\Domain\Webshop\WebshopCatalogService;
use WebEngine\Backend\Commerce\Domain\Webshop\WebshopService;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Commerce\Contracts\ItemVocabularyInterface;
use WebEngine\Backend\Commerce\Contracts\WebshopApplicationInterface;

/**
 * The shared application contract of the Webshop.
 *
 * The webshop page and the webshop HTTP adapter used to read the request
 * differently: the page filtered and clamped the fields it forwarded, and the
 * adapter forwarded whatever it received. The same request therefore meant
 * two different things. This contract owns the request vocabulary, the field
 * coercion and the checkout shape once, so a consumer only gathers the raw
 * input and presents the result.
 *
 * The domain keeps owning the pricing, the escrow, the transaction and the
 * delivery. This contract never writes to the game database by itself.
 */
final class WebshopApplication implements WebshopApplicationInterface
{
    private WebshopService $webshop;
    private WebshopCatalogService $catalog;
    private ItemPackageService $packages;
    private MultiWarehouseService $multiWarehouse;
    private DatabaseAdapterInterface $adapter;
    private ItemVocabularyInterface $vocabulary;

    public function __construct(WebshopService $webshop, WebshopCatalogService $catalog, ItemPackageService $packages, MultiWarehouseService $multiWarehouse, DatabaseAdapterInterface $adapter, ?ItemVocabularyInterface $vocabulary = null)
    {
        $this->webshop = $webshop;
        $this->catalog = $catalog;
        $this->packages = $packages;
        $this->multiWarehouse = $multiWarehouse;
        $this->adapter = $adapter;
        $this->vocabulary = $vocabulary ?? new ItemVocabulary();
    }

    /**
     * The catalog categories a consumer presents.
     *
     * @return array<int|string,string>
     */
    public function categories(bool $onlyEnabled = true): array
    {
        return $this->catalog->categories($onlyEnabled);
    }

    /**
     * The item groups a custom order names.
     *
     * The catalog categories above are what this deployment sells. The item
     * groups are the MU Online sections a custom item is forged in, and they
     * are structural: no connection and no deployment state.
     *
     * @return array<int|string,string>
     */
    public function itemGroups(): array
    {
        return $this->vocabulary->groups();
    }

    /**
     * Whether the account is connected to the game server.
     *
     * The webshop presents this state, and the domain refuses a mutation while
     * the account is online. Both read the same source.
     */
    public function isOnline(string $account): bool
    {
        return $this->adapter->online()->isAccountOnline($account);
    }

    /**
     * Normalise a catalog browse request.
     *
     * @return array{filters:array<string,mixed>,page:int,per_page:int}
     */
    public function browseRequest(array $input): array
    {
        $filters = [];
        foreach (['keyword' => ['keyword', 'q'], 'currency_code' => ['currency_code', 'currency']] as $name => $keys) {
            $value = BrowseInput::firstText($input, $keys);
            if ($value !== null) $filters[$name] = $value;
        }
        foreach (['category_id', 'class_mask', 'price_min', 'price_max', 'tier'] as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '' || !is_numeric($value)) {
                continue;
            }
            $filters[$key] = (int)$value;
        }
        foreach (['is_excellent', 'is_ancient', 'is_socket', 'is_harmony', 'is_380', 'is_bundle'] as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '' || !is_numeric($value)) {
                continue;
            }
            $filters[$key] = (int)$value;
        }
        $sort = $input['sort'] ?? null;
        if (is_string($sort) && trim($sort) !== '') {
            $filters['sort'] = trim($sort);
        }
        $page = $input['catalog_page'] ?? $input['ws_page'] ?? null;
        if ($page === null || !is_numeric($page)) {
            $page = is_numeric($input['page'] ?? null) ? $input['page'] : 1;
        }
        $perPage = $input['per_page'] ?? $input['limit'] ?? 24;
        return [
            'filters' => $filters,
            'page' => BrowseInput::positiveInt($page, 1),
            'per_page' => BrowseInput::positiveInt($perPage, 24, 100),
        ];
    }

    /**
     * Browse the catalog with the shared vocabulary.
     *
     * @return array<string,mixed>
     */
    public function browse(array $input): array
    {
        $this->webshop->assertFeatureEnabled('catalog');
        $request = $this->browseRequest($input);
        return $this->catalog->searchItems($request['filters'], $request['page'], $request['per_page']);
    }

    /**
     * Normalise a package request.
     *
     * @return array{filters:array<string,mixed>,package_id:?int,vault_number:?int}
     */
    public function packageRequest(array $input): array
    {
        $filters = [];
        $category = $input['category_id'] ?? null;
        if ($category !== null && $category !== '' && is_numeric($category)) {
            $filters['category_id'] = (int)$category;
        }
        foreach (['currency_code' => ['currency_code', 'currency'], 'keyword' => ['keyword', 'q']] as $name => $keys) {
            $value = BrowseInput::firstText($input, $keys);
            if ($value !== null) $filters[$name] = $value;
        }
        $packageId = $input['package_id'] ?? null;
        return [
            'filters' => $filters,
            'package_id' => ($packageId !== null && $packageId !== '' && is_numeric($packageId)) ? (int)$packageId : null,
            'vault_number' => $this->optionalVault($input),
        ];
    }

    /**
     * The packages a consumer lists.
     *
     * @return array<int,array<string,mixed>>
     */
    public function packages(array $input = []): array
    {
        $this->webshop->assertFeatureEnabled('packages');
        $request = $this->packageRequest($input);
        return $this->packages->listPackages($request['filters'], true);
    }

    /**
     * One package with its simulated allocation for an account.
     *
     * @return array<string,mixed>|null
     */
    public function package(int $packageId, ?string $account = null, array $input = []): ?array
    {
        $this->webshop->assertFeatureEnabled('packages');
        $package = $this->packages->getPackage($packageId, $account, $this->optionalVault($input));
        if ($package === null) {
            return null;
        }
        if ($account !== null) {
            $package['allocation'] = $this->packages->simulateAllocation($account, $packageId, $this->optionalVault($input));
        }
        return $package;
    }

    /**
     * The clamped custom item fields the request carries.
     *
     * A field the request does not carry stays absent, so a single-item order
     * keeps meaning "override these fields only". The bounds come from the
     * deployment's maker limits, so a consumer cannot ask for more than the
     * deployment offers.
     *
     * @return array<string,mixed>
     */
    public function customOverrides(array $input, bool $listing = false): array
    {
        $limits = $this->webshop->globalMakerLimits();
        // Maker settings are not listing rules. A fixed box may encode its
        // reward tier as +12 even when custom equipment upgrades are disabled.
        if ($listing) $limits = ['max_level'=>15,'max_additional'=>28,'allow_skill'=>true,'allow_luck'=>true,'allow_ancient'=>true,'allow_option380'=>true,'allow_harmony'=>true,'max_sockets'=>5];
        $overrides = [];
        if (array_key_exists('stack_size', $input)) {
            $stack = $input['stack_size'];
            if ((!is_int($stack) && (!is_string($stack) || !preg_match('/\A[0-9]{1,3}\z/D', $stack))) || (int)$stack < 1 || (int)$stack > 255) {
                throw new \DomainException('Choose a stack quantity between 1 and 255.');
            }
            $overrides['stack_size'] = (int)$stack;
        }
        if (array_key_exists('level', $input)) {
            $overrides['level'] = max(0, min((int)$limits['max_level'], (int)$input['level']));
        }
        if (array_key_exists('option', $input)) {
            $overrides['option'] = max(0, min((int)$limits['max_additional'], (int)$input['option']));
        }
        if (array_key_exists('skill', $input)) {
            $overrides['skill'] = (!empty($limits['allow_skill']) && !empty($input['skill'])) ? 1 : 0;
        }
        if (array_key_exists('luck', $input)) {
            $overrides['luck'] = (!empty($limits['allow_luck']) && !empty($input['luck'])) ? 1 : 0;
        }
        if (array_key_exists('excellent', $input) || array_key_exists('exc_bits', $input)) {
            $overrides['excellent'] = $this->excellentMask($input);
        }
        if (array_key_exists('ancient', $input)) {
            // The ancient option is a type. A request for a byte the platform
            // does not know carries no ancient option at all, so the price
            // the buyer is quoted never includes an ancient tier they do not
            // receive.
            $ancient = (int)$input['ancient'];
            $overrides['ancient'] = !empty($limits['allow_ancient']) && AncientType::isSupported($ancient)
                ? $ancient
                : 0;
        }
        if (array_key_exists('option380', $input)) {
            $overrides['option380'] = (!empty($limits['allow_option380']) && !empty($input['option380'])) ? 1 : 0;
        }
        if (array_key_exists('harmony', $input) || array_key_exists('harmony_type', $input) || array_key_exists('harmony_level', $input)) {
            $harmony = is_array($input['harmony'] ?? null) ? $input['harmony'] : [];
            $overrides['harmony'] = !empty($limits['allow_harmony']) ? [
                'type' => max(0, min(15, (int)($harmony['type'] ?? ($input['harmony_type'] ?? 0)))),
                'level' => max(0, min(15, (int)($harmony['level'] ?? ($input['harmony_level'] ?? 0)))),
            ] : ['type' => 0, 'level' => 0];
        }
        if (array_key_exists('sockets', $input)) {
            $overrides['sockets'] = $this->sockets($input['sockets'], (int)$limits['max_sockets']);
        }
        return $overrides;
    }

    /**
     * The complete custom item configuration of a custom order.
     *
     * @return array<string,mixed>
     */
    public function customConfig(array $input): array
    {
        $config = [
            'item_id' => max(0, (int)($input['item_id'] ?? 0)),
            'group' => max(0, min(15, (int)($input['group'] ?? 0))),
            'index' => max(0, min(511, (int)($input['index'] ?? 0))),
            'level' => 0,
            'option' => 0,
            'skill' => 0,
            'luck' => 0,
            'excellent' => 0,
            'ancient' => 0,
            'option380' => 0,
            'harmony' => ['type' => 0, 'level' => 0],
            'sockets' => [],
        ];
        return array_replace($config, $this->customOverrides($input));
    }

    /**
     * The custom item configuration a preview starts from.
     *
     * @return array<string,mixed>
     */
    public function customPreviewRequest(array $input): array
    {
        if (!empty($input['item_id']) && empty($input['custom_maker']) && empty($input['is_custom'])) {
            // Omitted fields must stay omitted: the persisted listing owns
            // defaults, not the equipment maker's initial demonstration item.
            $identity = ['item_id'=>max(0, (int)$input['item_id'])];
            if (array_key_exists('group', $input)) $identity['group'] = max(0, min(15, (int)$input['group']));
            if (array_key_exists('index', $input)) $identity['index'] = max(0, min(2047, (int)$input['index']));
            return array_replace($identity, $this->customOverrides($input, true));
        }
        $limits = $this->webshop->globalMakerLimits();
        $defaults = [
            'item_id' => 0,
            'group' => 0,
            'index' => 22,
            'level' => min(13, (int)$limits['max_level']),
            'option' => min(16, (int)$limits['max_additional']),
            'skill' => !empty($limits['allow_skill']) ? 1 : 0,
            'luck' => !empty($limits['allow_luck']) ? 1 : 0,
            'excellent' => 7,
            'ancient' => 0,
            'option380' => !empty($limits['allow_option380']) ? 1 : 0,
            'harmony' => ['type' => 0, 'level' => 0],
            'sockets' => [],
        ];
        // Option overrides deliberately exclude item identity. A live purchase
        // preview must also retain the selected listing and game vector;
        // otherwise every modal falls back to the initial maker item (0:22).
        $identity = [];
        if (array_key_exists('item_id', $input)) {
            $identity['item_id'] = max(0, (int)$input['item_id']);
        }
        if (array_key_exists('group', $input)) {
            $identity['group'] = max(0, min(15, (int)$input['group']));
        }
        if (array_key_exists('index', $input)) {
            $identity['index'] = max(0, min(511, (int)$input['index']));
        }
        if (array_key_exists('custom_maker', $input) || array_key_exists('is_custom', $input)) {
            $identity['custom_maker'] = !empty($input['custom_maker']) || !empty($input['is_custom']);
        }
        return array_replace($defaults, $identity, $this->customOverrides($input));
    }

    /**
     * Preview a custom item.
     *
     * @return array<string,mixed>
     */
    public function customPreview(array $input, ?array $characterStats = null): array
    {
        return $this->webshop->previewCustomItem($this->customPreviewRequest($input), $characterStats);
    }

    /**
     * Validate a custom item configuration.
     *
     * @return array<string,mixed>
     */
    public function validateCustom(array $input): array
    {
        return $this->webshop->validateCustom($this->customConfig($input));
    }

    /**
     * Normalise a checkout request.
     *
     * @return array<string,mixed>
     */
    public function checkoutRequest(array $input): array
    {
        $orderType = strtoupper(trim((string)($input['order_type'] ?? 'SINGLE')));
        if (!in_array($orderType, ['SINGLE', 'CUSTOM', 'PACKAGE'], true)) {
            throw new \DomainException('Invalid webshop order_type. Must be SINGLE, CUSTOM, or PACKAGE.');
        }
        $request = ['order_type' => strtolower($orderType)];
        if ($orderType === 'SINGLE') {
            $itemId = $this->positiveInteger($input, 'item_id');
            if ($itemId === null) {
                throw new \DomainException('Select a valid Webshop catalog item.');
            }
            $request['item_id'] = $itemId;
            $request['custom_item'] = $this->customOverrides($input, true);
        } elseif ($orderType === 'CUSTOM') {
            $request['custom_item'] = $this->customConfig($input);
        } else {
            $packageId = $this->positiveInteger($input, 'package_id');
            if ($packageId === null) {
                throw new \DomainException('Select a valid equipment package.');
            }
            $request['package_id'] = $packageId;
        }
        $request['currency_code'] = trim((string)($input['currency_code'] ?? ''));
        $request['vault_number'] = $this->vaultNumber($input);
        $character = $input['character'] ?? null;
        $request['character'] = (is_string($character) && trim($character) !== '') ? trim($character) : null;
        $request['idempotency_key'] = $this->idempotencyKey($input, 'webshop');
        return $request;
    }

    /**
     * Run a checkout.
     *
     * @return array<string,mixed>
     */
    public function checkout(array $input, string $account, string $actorIp): array
    {
        return $this->webshop->buy($account, $this->checkoutRequest($input), $actorIp);
    }

    /**
     * The account's webshop orders.
     *
     * @return array<int,array<string,mixed>>
     */
    public function orders(string $account, int $limit = 50): array
    {
        return $this->webshop->orderHistory($account, $limit);
    }

    /**
     * What a consumer presents above the catalog.
     *
     * @return array<string,mixed>
     */
    public function viewModel(string $account): array
    {
        return [
            'currencies' => $this->webshop->activeCurrencies(),
            'settings' => $this->webshop->globalSettings(),
            'balances' => $account !== '' ? $this->webshop->balances($account) : [],
        ];
    }

    /**
     * The vault summary a consumer presents.
     *
     * A lookup that fails is reported as a failure. Presenting synthetic
     * vault data would tell the player they own a vault the deployment could
     * not confirm.
     *
     * @return array<string,mixed>
     */
    public function vaultSummary(string $account): array
    {
        return VaultSummary::normalize($this->multiWarehouse->listVaults($account, false));
    }

    /**
     * The idempotency key of one checkout intent.
     *
     * A supplied key is used as it is, so a retry replays. A request without a
     * key gets one, which is how a first attempt is identified.
     */
    public function idempotencyKey(array $input, string $prefix): string
    {
        return IdempotencyKey::fromInput($input, $prefix);
    }

    /**
     * A key for a form that renders exactly one intent.
     *
     * A bundle form already knows which bundle it is buying, so it renders a
     * key once and every submission of that form replays one order. The
     * custom maker and the single-item modal are reused for several items and
     * for many option sets, so they cannot carry a key minted at render: it
     * has to be minted when the player settles on an intent, or the next
     * purchase would replay the previous receipt.
     */
    public function newIdempotencyKey(string $prefix = 'webshop'): string
    {
        return IdempotencyKey::mint($prefix);
    }

    /**
     * The excellent option mask a request carries.
     */
    private function excellentMask(array $input): int
    {
        $bits = $input['exc_bits'] ?? null;
        if (is_array($bits)) {
            $mask = 0;
            foreach ($bits as $bit) {
                $mask |= (int)$bit;
            }
            return $mask;
        }
        return max(0, (int)($input['excellent'] ?? 0));
    }

    /**
     * The socket values a request carries.
     *
     * @param mixed $values
     * @return array<int,int>
     */
    private function sockets($values, int $maximum): array
    {
        if (!is_array($values)) {
            return [];
        }
        $sockets = [];
        foreach (array_slice($values, 0, max(0, $maximum)) as $value) {
            $sockets[] = max(0, min(255, (int)$value));
        }
        return $sockets;
    }

    /**
     * The vault a request addresses, or null when it does not choose one.
     */
    private function optionalVault(array $input): ?int
    {
        return VaultSummary::requestedNumber($input);
    }

    /**
     * The vault a checkout addresses.
     *
     * @return int|string
     */
    private function vaultNumber(array $input)
    {
        return VaultSummary::requestedNumber($input) ?? 'auto';
    }

    private function positiveInteger(array $input, string $key): ?int
    {
        $value = $input[$key] ?? null;
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $number = (int)$value;
        return $number >= 1 ? $number : null;
    }
}
