<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Contracts;

/**
 * The Webshop operations a consumer needs.
 *
 * The same reasoning as the market contract applies here. The page and the
 * HTTP adapter used to read the request differently, so the same request
 * meant two different things; they now read it through one contract. Naming
 * the surface is what lets a deployment replace that contract: a
 * replacement that is missing an operation is refused where it is handed
 * over rather than somewhere deeper in a request.
 *
 * The contract owns the request vocabulary, the field coercion and the
 * checkout shape. The domain keeps owning the pricing, the escrow, the
 * transaction and the delivery.
 */
interface WebshopApplicationInterface
{
    /**
     * The categories this deployment sells.
     *
     * @return array<int|string,array<string,mixed>>
     */
    public function categories(bool $onlyEnabled = true): array;

    /**
     * The MU item group names, as the vocabulary names them.
     *
     * @return array<int|string,string>
     */
    public function itemGroups(): array;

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
     * One page of the catalogue.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function browse(array $input): array;

    /**
     * The normalised package request.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function packageRequest(array $input): array;

    /**
     * The bundles on offer.
     *
     * @param array<string,mixed> $input
     * @return array<int,array<string,mixed>>
     */
    public function packages(array $input = []): array;

    /**
     * One bundle, with the shared presentation.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>|null
     */
    public function package(int $packageId, ?string $account = null, array $input = []): ?array;

    /**
     * The custom fields a request overrides.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function customOverrides(array $input): array;

    /**
     * The custom item configuration a request describes.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function customConfig(array $input): array;

    /**
     * The normalised custom preview request.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function customPreviewRequest(array $input): array;

    /**
     * The preview of a custom item.
     *
     * @param array<string,mixed> $input
     * @param array<string,mixed>|null $characterStats
     * @return array<string,mixed>
     */
    public function customPreview(array $input, ?array $characterStats = null): array;

    /**
     * Whether a custom item can be bought.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function validateCustom(array $input): array;

    /**
     * The normalised checkout request.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function checkoutRequest(array $input): array;

    /**
     * Buy something.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function checkout(array $input, string $account, string $actorIp): array;

    /**
     * What the account has bought.
     *
     * @return array<int,array<string,mixed>>
     */
    public function orders(string $account, int $limit = 50): array;

    /**
     * The account's own view of the shop.
     *
     * @return array<string,mixed>
     */
    public function viewModel(string $account): array;

    /**
     * The vaults this account owns, under the names consumers read.
     *
     * @return array<string,mixed>
     */
    public function vaultSummary(string $account): array;

    /**
     * The ledger key of an intent, taken from the request when it carries one.
     *
     * @param array<string,mixed> $input
     */
    public function idempotencyKey(array $input, string $prefix): string;

    /**
     * A fresh ledger key for an intent the request did not name.
     */
    public function newIdempotencyKey(string $prefix = 'webshop'): string;
}
