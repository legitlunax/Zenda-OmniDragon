<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Contracts;

/**
 * The Workshop operations a consumer needs, and the deployment geometry it
 * needs them against.
 *
 * The page used to take an untyped object and probe it for methods. A method
 * that was missing did not fail loudly; it quietly took a different path, so
 * the page and the domain could disagree about what a request meant without
 * either of them saying so.
 *
 * Naming the surface turns that into a contract both sides are checked
 * against. `slotBounds` is part of it on purpose: a consumer must be able to
 * ask how many warehouse slots this deployment really has, rather than
 * repeating a slot count that belongs to some other deployment.
 */
interface WorkshopGateway
{
    /** @return array<int,array<string,mixed>> */
    public function recipes(): array;

    /** @return array<int,array<string,mixed>> */
    public function characters(string $account): array;

    /** @return array<string,mixed> */
    public function warehouse(string $account, int $vaultNumber = 0): array;

    /** @return array<string,mixed> */
    public function vaults(string $account): array;

    /** @return array<string,mixed>|null */
    public function itemDefinition(int $group, int $index): ?array;

    /** @return array<string,mixed> */
    public function results(string $account, int $transaction): array;

    /** @return array<string,mixed> */
    public function deliver(string $account, int $transaction): array;

    /** @return array<string,mixed> */
    public function execute(
        string $key,
        string $account,
        int $recipeId,
        array $slots,
        string $character = '',
        array $bindings = [],
        int $vaultNumber = 0
    ): array;

    /**
     * The warehouse slot range this deployment really has.
     *
     * @return array{min:int,max:int}
     */
    public function slotBounds(): array;
}
