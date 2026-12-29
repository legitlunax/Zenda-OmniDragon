<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Contracts;

/**
 * The Player Item Market operations a consumer needs.
 *
 * The page and the HTTP adapter used to hold an untyped object and call
 * whatever they found on it. A consumer that asked for an operation the
 * deployment did not provide did not fail loudly; it quietly took another
 * path, so the page and the domain could disagree about what a request meant
 * without either of them saying so.
 *
 * Naming the surface turns that into a contract both sides are checked
 * against. It is the same move the currency work made for its gateways and
 * the same one the Workshop made with WorkshopGateway: a deployment can now
 * replace the market contract itself, and a replacement that is missing an
 * operation is refused where it is handed over rather than somewhere deeper
 * in a request.
 *
 * The contract owns the request vocabulary, the deployment bounds, the
 * offline guard and the idempotency rule. The domain keeps owning the
 * transactions, the escrow and the money.
 */
interface MarketApplicationInterface
{
    /**
     * The bounds and settings this deployment really offers.
     *
     * @return array<string,mixed>
     */
    public function limits(): array;

    /**
     * The MU item group names, as the vocabulary names them.
     *
     * @return array<int|string,string>
     */
    public function categories(): array;

    /**
     * The excellent option definitions, as the vocabulary names them.
     *
     * @return array<string,mixed>
     */
    public function excellentOptions(): array;

    /**
     * The presentation of one item.
     *
     * @param array<string,mixed> $item
     * @return array<string,mixed>
     */
    public function formatItemDetails(array $item): array;

    /**
     * Whether the account is connected to the game server.
     */
    public function isOnline(string $account): bool;

    /**
     * The normalised browsing request.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function browseRequest(array $input): array;

    /**
     * One page of listings.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function browse(array $input): array;

    /**
     * The seller's own listings.
     *
     * @return array<int,array<string,mixed>>
     */
    public function sellerListings(string $account, ?string $status = null): array;

    /**
     * What the account has bought.
     *
     * @return array<int,array<string,mixed>>
     */
    public function purchaseHistory(string $account): array;

    /**
     * One listing, with the shared presentation.
     *
     * @return array<string,mixed>|null
     */
    public function listing(int $listingId): ?array;

    /**
     * The items in one storage container.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function storageGrid(string $account, array $input = []): array;

    /**
     * List an item for sale.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function listItem(array $input, string $account, string $actorIp): array;

    /**
     * Buy a listing.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function purchase(array $input, string $account, string $actorIp): array;

    /**
     * Cancel a listing and return the item.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function cancelListing(array $input, string $account, string $actorIp, ?string $actorId = null): array;

    /**
     * Reclaim an expired listing.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function reclaimListing(array $input, string $account, string $actorIp, ?string $actorId = null): array;

    /**
     * The vaults this account owns, under the names consumers read.
     *
     * @return array<string,mixed>
     */
    public function vaultSummary(string $account): array;

    /**
     * Refuse a mutation while the account is connected.
     *
     * @throws \DomainException when the account is still connected.
     */
    public function assertOffline(string $account, string $action): void;

    /**
     * The ledger key of an intent, taken from the request when it carries one.
     *
     * @param array<string,mixed> $input
     */
    public function idempotencyKey(array $input, string $prefix): string;

    /**
     * A fresh ledger key for an intent the request did not name.
     */
    public function newIdempotencyKey(string $prefix = 'market'): string;
}
