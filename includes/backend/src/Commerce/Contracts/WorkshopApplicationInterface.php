<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Contracts;

/**
 * The Workshop operations a consumer needs.
 *
 * The Workshop already had a domain seam - WorkshopGateway - and already
 * had a typed page. What it did not have was a name for the contract the
 * page holds, so the page was typed against a final class: a deployment
 * could not hand the Workshop a different implementation without editing
 * the page's own signature.
 *
 * Naming the surface fixes that. It is the same move the market and the
 * webshop made, and the same one the currency work made for its gateways:
 * a deployment can now replace the Workshop contract, and a replacement
 * that is missing an operation is refused where it is handed over rather
 * than somewhere deeper in a request.
 *
 * The contract owns the request vocabulary, the deployment bounds, the
 * vault vocabulary and the mix key. The domain keeps owning the recipe
 * rules, the escrow, the transactions and the delivery.
 */
interface WorkshopApplicationInterface
{
    /**
     * The item names this deployment presents.
     */
    public function vocabulary(): ItemVocabularyInterface;

    /**
     * The limits of this deployment, including the real slot range.
     *
     * @return array<string,int>
     */
    public function limits(): array;

    /**
     * The normalised submission a request describes.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function submission(array $input): array;

    /**
     * The ledger key of a mix.
     */
    public function mixKey(): string;

    /**
     * The vaults this account owns, under the names consumers read.
     *
     * @return array<string,mixed>
     */
    public function vaults(string $account): array;

    /**
     * The recipes this deployment offers.
     *
     * @return array<int,array<string,mixed>>
     */
    public function recipes(): array;

    /**
     * The account's characters.
     *
     * @return array<int,array<string,mixed>>
     */
    public function characters(string $account): array;

    /**
     * The items in one warehouse.
     *
     * @return array<string,mixed>
     */
    public function warehouse(string $account, int $vaultNumber = 0): array;

    /**
     * The definition of one item.
     *
     * @return array<string,mixed>|null
     */
    public function itemDefinition(int $group, int $index): ?array;

    /**
     * The state of one mix.
     *
     * @return array<string,mixed>
     */
    public function results(string $account, int $transaction): array;

    /**
     * Deliver a committed mix.
     *
     * @return array<string,mixed>
     */
    public function deliver(string $account, int $transaction): array;

    /**
     * Run a mix.
     *
     * @param array<int,int> $slots
     * @param array<string,int> $bindings
     * @return array<string,mixed>
     */
    public function execute(
        string $key,
        string $account,
        int $recipeId,
        array $slots,
        string $character = '',
        array $bindings = [],
        int $vaultNumber = 0
    ): array;
}
