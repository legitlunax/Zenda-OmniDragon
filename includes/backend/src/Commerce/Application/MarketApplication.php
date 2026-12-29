<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Application;

use WebEngine\Backend\Commerce\Domain\AccountOfflineRequiredException;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Market\ItemVocabulary;
use WebEngine\Backend\Commerce\Domain\Market\MarketService;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Commerce\Contracts\ItemVocabularyInterface;
use WebEngine\Backend\Commerce\Contracts\MarketApplicationInterface;

/**
 * The shared application contract of the Player Item Market.
 *
 * The market page and the market HTTP adapter used to own their own request
 * vocabulary, their own bounds and their own offline guard, so the same
 * request behaved differently depending on how it arrived. This contract owns
 * them once:
 *
 * - the request vocabulary, so every consumer reads the same names;
 * - the bounds, which come from the deployment instead of a repeated literal;
 * - the offline guard, with one message for every action;
 * - the idempotency contract, so a retry of the same intent replays instead
 *   of starting a second purchase;
 * - the listing presentation, so a listing reads the same everywhere.
 *
 * The domain keeps owning the transactions, the escrow and the money. This
 * contract never writes to the game database by itself.
 */
final class MarketApplication implements MarketApplicationInterface
{
    private MarketService $market;
    private ItemCatalogService $catalog;
    private ItemVocabularyInterface $vocabulary;

    public function __construct(MarketService $market, ItemCatalogService $catalog, ?ItemVocabularyInterface $vocabulary = null)
    {
        $this->market = $market;
        $this->catalog = $catalog;
        // The vocabulary is structural, so it is built once and shared. A
        // consumer asks this contract for the names it presents.
        $this->vocabulary = $vocabulary ?? new ItemVocabulary();
    }

    /**
     * The warehouse service the market itself uses, so the application and
     * the domain always describe the same vaults.
     */
    private function multiWarehouse(): MultiWarehouseService
    {
        return $this->market->multiWarehouse();
    }

    /**
     * The limits of this deployment.
     *
     * A consumer must not repeat a number that the deployment owns. The slot
     * range comes from the native warehouse layout, so a deployment with a
     * larger warehouse offers the slots it really has instead of the slot
     * count another deployment happened to use.
     *
     * @return array<string,mixed>
     */
    public function limits(): array
    {
        $config = $this->market->config();
        $layout = $this->multiWarehouse()->vaultLayout();
        $slots = max(1, (int)($layout['slots'] ?? 120));
        return [
            'slot_min' => 0,
            'slot_max' => $slots - 1,
            'min_price' => max(1, (int)($config['min_price'] ?? 1)),
            'max_price' => max(1, (int)($config['max_price'] ?? 2000000000)),
            'min_duration_days' => max(1, (int)($config['min_duration_days'] ?? 1)),
            'max_duration_days' => max(1, (int)($config['max_duration_days'] ?? 30)),
            'default_duration_days' => max(1, (int)($config['default_duration_days'] ?? 7)),
            'fee_percent' => (int)($config['fee_percent'] ?? 5),
            'pin_enabled' => !empty($config['pin_enabled']),
            'allowed_currencies' => array_values($config['allowed_currencies'] ?? []),
            'enabled' => !empty($config['enabled']),
            // A market with no price currency is unavailable, and a consumer
            // has to be able to say so rather than offer a currency the
            // market cannot settle.
            'available' => !empty($config['available']),
            'unavailable_reason' => (string)($config['unavailable_reason'] ?? ''),
            // The price currencies a deployment declared that the currency
            // registry refused. A declaration narrows the registry and never
            // widens it, so a consumer that offers a currency has to be
            // able to say which declared codes were dropped.
            'refused_currencies' => array_values($config['refused_currencies'] ?? []),
        ];
    }

    /**
     * The item categories a consumer presents.
     *
     * The vocabulary is structural to every MU Online schema, so it needs no
     * deployment state and no connection.
     *
     * @return array<int|string,string>
     */
    public function categories(): array
    {
        return $this->vocabulary->groups();
    }

    /**
     * The excellent option definitions a consumer presents.
     *
     * @return array<string,array<string,mixed>>
     */
    public function excellentOptions(): array
    {
        return $this->vocabulary->excellentOptions();
    }

    /**
     * The presentation details of one item, named by the same vocabulary.
     *
     * A template used to assemble this itself, which meant it named the
     * domain service and read the item names from wherever they were.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    public function formatItemDetails(array $item): array
    {
        return MarketService::formatItemDetails($item, null, $this->vocabulary);
    }

    /**
     * Whether the account is connected to the game server.
     *
     * The market presents this state, and the domain refuses a mutation while
     * the account is online. Both read the same source.
     */
    public function isOnline(string $account): bool
    {
        return $this->market->isAccountOnline($account);
    }

    /**
     * Normalise a browse request.
     *
     * Every consumer reads the same names, and a name that is absent stays
     * absent instead of becoming a filter that excludes everything.
     *
     * @return array{filters:array<string,mixed>,page:int,limit:int}
     */
    public function browseRequest(array $input): array
    {
        $filters = [];
        foreach (['group', 'level', 'level_min', 'level_max', 'exc_min'] as $key) {
            $value = $input[$key] ?? null;
            if ($value === null || $value === '' || !is_numeric($value)) {
                continue;
            }
            $number = (int)$value;
            if ($number < 0) {
                continue;
            }
            $filters[$key] = $number;
        }
        foreach (['currency', 'seller', 'name', 'sort', 'skill', 'luck', 'ancient', 'is_excellent'] as $key) {
            $value = $input[$key] ?? null;
            if (!is_string($value) || trim($value) === '') {
                continue;
            }
            $filters[$key] = trim($value);
        }
        if (isset($filters['currency'])) {
            $filters['currency'] = strtoupper($filters['currency']);
        }
        if (isset($input['exc_opts']) && is_array($input['exc_opts'])) {
            $options = array_values(array_filter($input['exc_opts'], 'is_string'));
            if ($options !== []) {
                $filters['exc_opts'] = $options;
            }
        }
        if (isset($input['exc_match']) && in_array($input['exc_match'], ['all', 'any'], true)) {
            $filters['exc_match'] = (string)$input['exc_match'];
        }
        $page = $input['market_page'] ?? $input['page'] ?? 1;
        $limit = $input['per_page'] ?? $input['limit'] ?? 20;
        return [
            'filters' => $filters,
            'page' => BrowseInput::positiveInt($page, 1),
            'limit' => BrowseInput::positiveInt($limit, 20, 100),
        ];
    }

    /**
     * Browse active listings with the shared vocabulary and presentation.
     *
     * @return array<string,mixed>
     */
    public function browse(array $input): array
    {
        $request = $this->browseRequest($input);
        $data = $this->market->browse($request['filters'], $request['page'], $request['limit']);
        foreach ($data['items'] as &$item) {
            $item['details'] = $this->details($item);
        }
        unset($item);
        return $data;
    }

    /**
     * The seller's own listings.
     *
     * @return array<int,array<string,mixed>>
     */
    public function sellerListings(string $account, ?string $status = null): array
    {
        $listings = $this->market->sellerListings($account, $status);
        foreach ($listings as &$listing) {
            $listing['details'] = $this->details($listing);
        }
        unset($listing);
        return $listings;
    }

    /**
     * The account's completed purchases.
     *
     * @return array<int,array<string,mixed>>
     */
    public function purchaseHistory(string $account): array
    {
        $history = $this->market->buyerHistory($account);
        foreach ($history as &$entry) {
            $entry['details'] = $this->details($entry);
        }
        unset($entry);
        return $history;
    }

    /**
     * One listing with the shared presentation.
     *
     * @return array<string,mixed>|null
     */
    public function listing(int $listingId): ?array
    {
        $listing = $this->market->getListing($listingId);
        if ($listing === null) {
            return null;
        }
        $listing['details'] = $this->details($listing);
        return $listing;
    }

    /**
     * The storage grid a seller picks a listing slot from.
     *
     * @return array<string,mixed>
     */
    public function storageGrid(string $account, array $input = []): array
    {
        $vault = $this->vaultNumber($input);
        $kind = $this->container($input);
        $character = $this->optionalText($input, 'character');
        return $this->market->getStorageItems($account, $kind, $character, $vault);
    }

    /**
     * List an item for sale.
     *
     * @return array<string,mixed>
     */
    public function listItem(array $input, string $account, string $actorIp): array
    {
        $this->assertOffline($account, 'listing items');
        $limits = $this->limits();
        $slot = $this->integer($input, 'slot', $limits['slot_min'], $limits['slot_max']);
        if ($slot === null) {
            throw new \DomainException('Select a valid item from your warehouse.');
        }
        $currency = strtoupper($this->text($input, 'currency', 'ZEN'));
        $price = $this->integer($input, 'price', $limits['min_price'], $limits['max_price']);
        if ($price === null) {
            throw new \DomainException('Enter a valid price between ' . $limits['min_price'] . ' and ' . number_format($limits['max_price']) . '.');
        }
        $duration = $this->integer($input, 'duration', $limits['min_duration_days'], $limits['max_duration_days']);
        if ($duration === null) {
            $duration = $limits['default_duration_days'];
        }
        $pin = $this->optionalText($input, 'pin');
        $vault = $this->vaultNumber($input);
        $kind = $this->container($input);
        // A character identifies the inventory row. A vault or a warehouse
        // belongs to the account, so a character would be meaningless there.
        $character = $kind === 'inventory' ? $this->optionalText($input, 'character') : null;
        return $this->market->list($account, $kind, $slot, $currency, $price, $duration, $character, $pin, $vault);
    }

    /**
     * Buy a listing.
     *
     * The idempotency key identifies the purchase intent, so a retry of the
     * same intent replays the original receipt instead of starting a second
     * purchase.
     *
     * @return array<string,mixed>
     */
    public function purchase(array $input, string $account, string $actorIp): array
    {
        $this->assertOffline($account, 'purchasing items');
        $listingId = $this->integer($input, 'listing_id', 1, PHP_INT_MAX);
        if ($listingId === null) {
            throw new \DomainException('Invalid listing ID.');
        }
        $pin = $this->optionalText($input, 'pin');
        $vault = $this->vaultNumber($input);
        $kind = $this->container($input);
        $key = $this->idempotencyKey($input, 'market');
        return $this->market->buy($key, $account, $listingId, $pin, $kind, null, $vault);
    }

    /**
     * Cancel an active listing and return its item to the seller.
     *
     * @return array<string,mixed>
     */
    public function cancelListing(array $input, string $account, string $actorIp, ?string $actorId = null): array
    {
        $this->assertOffline($account, 'cancelling listings');
        $listingId = $this->integer($input, 'listing_id', 1, PHP_INT_MAX);
        if ($listingId === null) {
            throw new \DomainException('Invalid listing ID.');
        }
        return $this->market->cancel($account, $listingId, $actorId ?? $account, $actorIp);
    }

    /**
     * Reclaim an expired listing and return its item to the seller.
     *
     * @return array<string,mixed>
     */
    public function reclaimListing(array $input, string $account, string $actorIp, ?string $actorId = null): array
    {
        $this->assertOffline($account, 'reclaiming expired items');
        $listingId = $this->integer($input, 'listing_id', 1, PHP_INT_MAX);
        if ($listingId === null) {
            throw new \DomainException('Invalid listing ID.');
        }
        return $this->market->reclaimExpired($account, $listingId, $actorId ?? $account, $actorIp);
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
            // A vault list is a list of vaults. The items live in an inspection.
            return VaultSummary::normalize($this->multiWarehouse()->listVaults($account, false));
    }

    /**
     * The offline guard, with one message for every market action.
     */
    public function assertOffline(string $account, string $action): void
    {
        if ($this->market->isAccountOnline($account)) {
            // The rule carries its identifier, so a consumer recognises it
            // instead of recognising the wording of the sentence.
            throw new AccountOfflineRequiredException('You must disconnect from the game server before ' . $action . '.');
        }
    }

    /**
     * The idempotency key of one purchase intent.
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
     * The buy form of a single listing already knows what it is buying, so it
     * renders a key once and every submission of that form replays one
     * purchase instead of paying for a second one. A form that is reused for
     * several listings cannot do this: it has to mint a key when the player
     * picks the listing, or the second purchase would replay the first
     * receipt.
     */
    public function newIdempotencyKey(string $prefix = 'market'): string
    {
        return IdempotencyKey::mint($prefix);
    }

    /**
     * The shared presentation of one listed item.
     *
     * @param array<string,mixed> $listing
     * @return array<string,mixed>
     */
    private function details(array $listing): array
    {
        $item = is_array($listing['item'] ?? null) ? $listing['item'] : [];
        $group = (int)($listing['group'] ?? ($item['group'] ?? 0));
        $index = (int)($listing['index'] ?? ($item['index'] ?? 0));
        return MarketService::formatItemDetails($item, $this->catalog->item($group, $index));
    }

    /**
     * The vault a request addresses.
     */
    private function vaultNumber(array $input): int
    {
        return VaultSummary::requestedNumber($input) ?? 0;
    }

    /**
     * The storage container a request addresses.
     */
    private function container(array $input): string
    {
        $kind = strtolower(trim((string)($input['container'] ?? 'warehouse')));
        return in_array($kind, ['warehouse', 'inventory', 'ext_warehouse'], true) ? $kind : 'warehouse';
    }

    private function text(array $input, string $key, string $default): string
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return $default;
        }
        return trim($value);
    }

    private function optionalText(array $input, string $key): ?string
    {
        $value = $input[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        return trim($value);
    }

    /**
     * A bounded integer, or null when the request does not carry a valid one.
     */
    private function integer(array $input, string $key, int $minimum, int $maximum): ?int
    {
        $value = $input[$key] ?? null;
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        $number = (int)$value;
        if ($number < $minimum || $number > $maximum) {
            return null;
        }
        return $number;
    }
}
