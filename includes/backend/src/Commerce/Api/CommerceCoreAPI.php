<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

use WebEngine\Backend\Database\Universal\Commerce\Contracts\DatabaseAdapterInterface;
use WebEngine\Backend\Omniversal\Items\ItemCodecInterface;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Commerce\Domain\Economy\CurrencyCatalog;
use WebEngine\Backend\Commerce\Domain\Economy\TransactionCoordinator;
use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;
use WebEngine\Backend\Commerce\Domain\Items\ItemImageResolver;
use WebEngine\Backend\Commerce\Domain\Items\ItemTooltipService;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;
use WebEngine\Backend\Commerce\Domain\Storage\StorageService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\Sql;

/**
 * The one door between a commerce module and the backend.
 *
 * A module never opens a connection, never names a table or a column, never
 * decodes an item cell and never manages a transaction. It asks this gateway
 * for a balance, a layout, a free slot, an item or a tooltip, and it receives
 * plain data.
 *
 * The gateway owns three responsibilities and nothing else does them twice:
 *
 * - backend communication, including the transaction that every change needs;
 * - error handling, so a module sees one exception with one safe message;
 * - the shape of the payload, so two modules never build two versions of the
 *   same answer.
 */
final class CommerceCoreAPI
{
    use ApiGuard;

    private SqlConnectionInterface $connection;
    private DatabaseAdapterInterface $adapter;
    private ItemCodecInterface $codec;
    private ItemCatalogService $catalog;
    private StorageService $storage;
    private MultiWarehouseService $warehouses;
    private TransactionCoordinator $economy;
    private CurrencyCatalog $currencies;
    private ItemTooltipService $tooltips;
    private ?ItemImageResolver $images;
    private string $schema;

    private ?CurrencyGateway $currencyGateway = null;
    private ?InventoryGateway $inventoryGateway = null;
    private ?ItemGateway $itemGateway = null;
    private ?StoreGateway $storeGateway = null;
    private ?RewardsGateway $rewardsGateway = null;
    private ?LotteryGateway $lotteryGateway = null;
    private ?GiftCodeGateway $giftCodeGateway = null;
    private ?CatalogGateway $catalogGateway = null;
    private ?\WebEngine\Backend\Commerce\Domain\Catalog\GlobalItemCatalog $globalItemCatalog = null;
    private ?\WebEngine\Backend\Commerce\Domain\Catalog\CatalogDraftPreview $catalogPreview = null;

    /**
     * The features this deployment binds to the gateway.
     *
     * A factory is registered once at boot and resolved on first use, so a
     * site without a lottery never constructs one.
     *
     * @var array<string,BoundGateway>
     */
    private array $bound = [];

    public function __construct(
        SqlConnectionInterface $connection,
        DatabaseAdapterInterface $adapter,
        ItemCodecInterface $codec,
        ItemCatalogService $catalog,
        StorageService $storage,
        MultiWarehouseService $warehouses,
        TransactionCoordinator $economy,
        CurrencyCatalog $currencies,
        ItemTooltipService $tooltips,
        ?ItemImageResolver $images = null,
        string $schema = 'dbo'
    ) {
        $this->connection = $connection;
        $this->adapter = $adapter;
        $this->codec = $codec;
        $this->catalog = $catalog;
        $this->storage = $storage;
        $this->warehouses = $warehouses;
        $this->economy = $economy;
        $this->currencies = $currencies;
        $this->tooltips = $tooltips;
        $this->images = $images;
        $this->schema = $schema;
    }

    /** Coins, Zen and Character Zen. */
    public function currencies(): CurrencyGateway
    {
        if ($this->currencyGateway === null) {
            $this->currencyGateway = new CurrencyGateway(
                $this->connection,
                $this->adapter,
                $this->currencies,
                $this->economy,
                $this->schema
            );
        }
        return $this->currencyGateway;
    }

    /** Inventories and warehouses. */
    public function inventory(): InventoryGateway
    {
        if ($this->inventoryGateway === null) {
            $this->inventoryGateway = new InventoryGateway(
                $this->connection,
                $this->adapter,
                $this->codec,
                $this->storage,
                $this->warehouses,
                $this->schema
            );
        }
        return $this->inventoryGateway;
    }

    /** Item lifecycle, statistics, data, tooltips and pictures. */
    public function items(): ItemGateway
    {
        if ($this->itemGateway === null) {
            $this->itemGateway = new ItemGateway(
                $this->adapter,
                $this->codec,
                $this->catalog,
                $this->tooltips,
                $this->images,
                $this->inventory()
            );
        }
        return $this->itemGateway;
    }

    /**
     * Register one feature gateway.
     *
     * The SDK runtime owns the wiring, payload and error boundary. Host services
     * are injected lazily; resolving the historical service ID is not required.
     */
    public function bind(string $feature, BoundGateway $gateway): void
    {
        $this->bound[$feature] = $gateway;
    }

    /** The features this gateway currently serves. */
    public function features(): array
    {
        return array_keys($this->bound);
    }

    /** The VIP store: catalog, orders, balances and VIP membership. */
    public function store(): StoreGateway
    {
        if ($this->storeGateway === null) {
            $this->storeGateway = $this->feature('store');
        }
        return $this->storeGateway;
    }

    /** Community Rewards: votes, points, redemptions, sharing and Discord. */
    public function rewards(): RewardsGateway
    {
        if ($this->rewardsGateway === null) {
            $this->rewardsGateway = $this->feature('rewards');
        }
        return $this->rewardsGateway;
    }

    /** The lottery: entries, draws and prize claims. */
    public function lottery(): LotteryGateway
    {
        if ($this->lotteryGateway === null) {
            $this->lotteryGateway = $this->feature('lottery');
        }
        return $this->lotteryGateway;
    }

    /** The global item catalog and packages every channel sells from. */
    public function catalog(): CatalogGateway
    {
        if ($this->catalogGateway === null) {
            $this->catalogGateway = new CatalogGateway(
                $this->globalCatalog(),
                new \WebEngine\Backend\Commerce\Domain\Catalog\ItemRewardService(
                    $this->connection,
                    $this->adapter,
                    $this->codec,
                    $this->catalog,
                    $this->warehouses,
                    $this->globalCatalog()
                ),
                $this->catalogPreview()
            );
        }
        return $this->catalogGateway;
    }

    /**
     * The read-only preview the catalogue editor renders with.
     *
     * The capabilities are asked for when the preview is first used, not
     * when the gateway is built, so a deployment is never asked about its
     * item format by a page that only lists a catalogue.
     */
    private function catalogPreview(): \WebEngine\Backend\Commerce\Domain\Catalog\CatalogDraftPreview
    {
        if ($this->catalogPreview === null) {
            $this->catalogPreview = new \WebEngine\Backend\Commerce\Domain\Catalog\CatalogDraftPreview(
                $this->globalCatalog(),
                $this->tooltips,
                $this->catalog,
                function (): array {
                    return $this->adapter->capabilities();
                }
            );
        }
        return $this->catalogPreview;
    }

    /** The global item and package catalog. */
    private function globalCatalog(): \WebEngine\Backend\Commerce\Domain\Catalog\GlobalItemCatalog
    {
        if ($this->globalItemCatalog === null) {
            $this->globalItemCatalog = new \WebEngine\Backend\Commerce\Domain\Catalog\GlobalItemCatalog(
                $this->connection,
                $this->schema
            );
        }
        return $this->globalItemCatalog;
    }

    /** Gift codes: validation, redemption and history. */
    public function giftCodes(): GiftCodeGateway
    {
        if ($this->giftCodeGateway === null) {
            $this->giftCodeGateway = $this->feature('gift_codes');
        }
        return $this->giftCodeGateway;
    }

    /**
     * Resolve one bound feature or report it as unavailable.
     *
     * @return BoundGateway
     */
    private function feature(string $feature): BoundGateway
    {
        if (!isset($this->bound[$feature])) {
            throw new CommerceCoreException(
                CommerceCoreException::UNAVAILABLE,
                'This commerce feature is not enabled on this installation.'
            );
        }
        return $this->bound[$feature];
    }

    /**
     * What this deployment supports, without a single secret or table name.
     *
     * @return array{profile:string,capabilities:array<string,mixed>,cell_bytes:int,storage_model:string,currencies:array<int,string>,features:array<int,string>}
     */
    public function profile(): array
    {
        return $this->guard(function (): array {
            return [
                'profile' => $this->adapter->profile(),
                'capabilities' => $this->adapter->capabilities(),
                'cell_bytes' => $this->codec->byteSize(),
                'storage_model' => $this->warehouses->detectStorageModel(),
                'currencies' => array_keys($this->currencies->active()),
                'features' => $this->features(),
            ];
        });
    }

    /**
     * The state of one account.
     *
     * A module needs to know whether an account is in game before it offers a
     * change, and it asks the gateway instead of reading a status column.
     *
     * @return array{account:string,online:bool}
     */
    public function account(string $account): array
    {
        return $this->guard(function () use ($account): array {
            Sql::account($account);
            return ['account' => $account, 'online' => $this->adapter->online()->isAccountOnline($account)];
        });
    }
}
