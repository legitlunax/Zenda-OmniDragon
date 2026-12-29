<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Api;

use WebEngine\Backend\Commerce\Domain\Catalog\GlobalItemCatalog;
use WebEngine\Backend\Commerce\Domain\Catalog\CatalogDraftPreview;
use WebEngine\Backend\Commerce\Domain\Catalog\ItemRewardService;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\GlobalCatalogSchema as Schema;

/**
 * The global item catalog and packages, behind the Commerce Core door.
 *
 * A commerce channel never defines an item. It selects a product or a package
 * from this catalog and sets a price in its own listing, so the webshop, the VIP
 * store, community rewards, gift codes and the lottery can all sell the same
 * item without a single duplicated definition.
 */
final class CatalogGateway
{
    use ApiGuard;

    private GlobalItemCatalog $catalog;
    private ItemRewardService $rewards;
    private ?CatalogDraftPreview $preview;

    /**
     * @param CatalogDraftPreview|null $preview the read-only draft preview.
     *   It is optional so a deployment that does not render a catalogue
     *   editor does not have to build one.
     */
    public function __construct(
        GlobalItemCatalog $catalog,
        ItemRewardService $rewards,
        ?CatalogDraftPreview $preview = null
    ) {
        $this->catalog = $catalog;
        $this->rewards = $rewards;
        $this->preview = $preview;
    }

    /** Whether the global catalog has been installed on this deployment. */
    public function installed(): bool
    {
        return $this->guard(function (): bool {
            return $this->catalog->installed();
        });
    }

    /**
     * The products a channel may list, with the item definition attached.
     *
     * @return array<int,array<string,mixed>>
     */
    public function products(array $filters = [], int $limit = 200): array
    {
        return $this->guard(function () use ($filters, $limit): array {
            return $this->catalog->products($filters, $limit);
        });
    }

    /**
     * One page of products, with the total the same filter matched.
     *
     * A list that shows twenty of two hundred products has to say so, so the
     * count comes from the filter the rows were read with.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,pages:int}
     */
    public function productPage(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return $this->guard(function () use ($filters, $page, $perPage): array {
            return $this->catalog->productPage($filters, $page, $perPage);
        });
    }

    /**
     * One page of packages, with the total the same filter matched.
     *
     * @param array<string,mixed> $filters
     * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,pages:int}
     */
    public function packagePage(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        return $this->guard(function () use ($filters, $page, $perPage): array {
            return $this->catalog->packagePage($filters, $page, $perPage);
        });
    }

    /** One product by identifier, or null. */
    public function product(int $id): ?array
    {
        return $this->guard(function () use ($id): ?array {
            return $this->catalog->product($id);
        });
    }

    /**
     * The packages a channel may offer, each with its resolved members.
     *
     * @return array<int,array<string,mixed>>
     */
    public function packages(bool $enabledOnly = false): array
    {
        return $this->guard(function () use ($enabledOnly): array {
            return $this->catalog->packages($enabledOnly);
        });
    }

    /**
     * What an unsaved catalogue draft would look like.
     *
     * The preview is a reader. It writes nothing, allocates no serial, moves
     * no inventory and charges nobody, so an editor can show an operator
     * exactly what a draft would become before it is saved.
     *
     * @param array<string,mixed> $draft
     * @return array<string,mixed>
     */
    public function previewDraft(array $draft): array
    {
        return $this->guard(function () use ($draft): array {
            if ($this->preview === null) {
                throw new \DomainException('The catalogue preview is not available on this deployment.');
            }
            $kind = strtolower(trim((string)($draft['kind'] ?? 'product')));
            if ($kind === 'package') {
                $members = [];
                foreach ((array)($draft['members'] ?? []) as $member) {
                    if (is_array($member)) $members[] = $member;
                }
                return $this->preview->previewPackage($draft, $members);
            }
            return $this->preview->previewProduct($draft);
        });
    }

    /** One package with its members, or null. */
    public function package(int $id): ?array
    {
        return $this->guard(function () use ($id): ?array {
            return $this->catalog->package($id);
        });
    }

    /**
     * What one channel is currently selling.
     *
     * A channel that has listed nothing is simply empty: the global catalog is
     * shared, the shop is not.
     *
     * @return array<int,array<string,mixed>>
     */
    public function listings(string $channel, bool $enabledOnly = false): array
    {
        return $this->guard(function () use ($channel, $enabledOnly): array {
            return $this->catalog->listings($channel, $enabledOnly);
        });
    }

    /** Explicit administrative reset of configured listings, products and packages. */
    public function clearConfiguredCatalog(): array
    {
        return $this->guard(function (): array { return $this->catalog->clearConfiguredCatalog(); });
    }

    /** One listing of one channel, or null. */
    public function listing(int $id): ?array
    {
        return $this->guard(function () use ($id): ?array {
            return $this->catalog->listing($id);
        });
    }

    /**
     * Put a product or a package on sale in one channel at one price.
     *
     * This is the whole commercial contract: a channel chooses what to sell
     * from the global catalog and what it costs.
     */
    public function list(string $channel, string $targetKind, int $targetId, string $currency, int $price, array $options = []): int
    {
        return $this->guard(function () use ($channel, $targetKind, $targetId, $currency, $price, $options): int {
            return $this->catalog->saveListing(array_merge($options, [
                'channel' => $channel,
                'target_kind' => $targetKind,
                'target_id' => $targetId,
                'currency_code' => $currency,
                'price' => $price,
            ]));
        });
    }

    /** Remove a webshop listing, never its catalog definition or order history. */
    public function deleteWebshopListing(int $id): void
    {
        $this->guard(function () use ($id): void { $this->catalog->deleteWebshopListing($id); });
    }

    /** Open or close one listing. */
    public function setListingEnabled(int $id, bool $enabled): void
    {
        $this->guard(function () use ($id, $enabled): void {
            $this->catalog->setListingEnabled($id, $enabled);
        });
    }

    /** Create or update one product in the global catalog. */
    public function saveProduct(array $data, ?int $id = null): int
    {
        return $this->guard(function () use ($data, $id): int {
            return $this->catalog->saveProduct($data, $id);
        });
    }

    /** Delete an unused product; referenced products must be disabled instead. */
    public function deleteProduct(int $id): void
    {
        $this->guard(function () use ($id): void { $this->catalog->deleteProduct($id); });
    }

    /** Delete an unused package and its members, never its underlying products. */
    public function deletePackage(int $id): void
    {
        $this->guard(function () use ($id): void { $this->catalog->deletePackage($id); });
    }

    /** Open or close one product. */
    public function setProductEnabled(int $id, bool $enabled): void
    {
        $this->guard(function () use ($id, $enabled): void {
            $this->catalog->setProductEnabled($id, $enabled);
        });
    }

    /** Create or update one package and replace its members. */
    public function savePackage(array $data, array $items, ?int $id = null): int
    {
        return $this->guard(function () use ($data, $items, $id): int {
            return $this->catalog->savePackage($data, $items, $id);
        });
    }

    /** Open or close one package. */
    public function setPackageEnabled(int $id, bool $enabled): void
    {
        $this->guard(function () use ($id, $enabled): void {
            $this->catalog->setPackageEnabled($id, $enabled);
        });
    }

    /**
     * What one catalog entry would deliver, without delivering it.
     *
     * A channel shows this before charging anybody.
     */
    public function preview(string $targetKind, int $targetId): array
    {
        return $this->guard(function () use ($targetKind, $targetId): array {
            return $this->rewards->resolve($targetKind, $targetId);
        });
    }

    /**
     * Deliver a product or a package to an account.
     *
     * No money moves here. A channel settles its price first and then asks for
     * the goods, which keeps a refund from producing an orphaned delivery.
     *
     * @param array{character?:?string,vault_id?:?int} $options
     * @return array{channel:string,kind:string,target:int,items:array<int,array<string,mixed>>,vault_id:int,serial_count:int}
     */
    public function grant(string $account, string $targetKind, int $targetId, array $options = [], string $channel = 'webshop'): array
    {
        return $this->guard(function () use ($account, $targetKind, $targetId, $options, $channel): array {
            return $this->rewards->deliver($account, $targetKind, $targetId, $options, $channel);
        });
    }

    /** The channels that may list a catalog entry. */
    public function channels(): array
    {
        return $this->guard(function (): array {
            return Schema::CHANNELS;
        });
    }
}
