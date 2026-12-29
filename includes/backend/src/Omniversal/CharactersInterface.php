<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Character services, panel, class change and market; the character mechanism keeps every rule. */
interface CharactersInterface
{
    /** One character service command; the panel owns the offline proof, the transaction and the audit row. */
    public function service(string $account, int $userId, string $name, string $action, array $input, string $requestId): string;
    /** The panel characters of one account. */
    public function panel(string $account): array;
    /** The class-change options the panel offers. */
    public function classes(): array;
    /** Whether this server profile requires an empty inventory before a class change. */
    public function classChangeRequiresEmptyInventory(): bool;
    /** Market listings visible to one account. */
    public function marketBrowse(string $account, string $query = '', int $page = 1, array $filters = []): array;
    /** The account's own listings. */
    public function marketOwned(string $account): array;
    /** The account's completed purchases. */
    public function marketPurchases(string $account): array;
    /** One listing of the account, or null when it has none. */
    public function marketListing(string $account, string $name): ?array;
    /** Publish one character; the market owns the inventory snapshot, the price rules and the listing write. */
    public function marketList(string $account, string $name, $price, string $request): int;
    /** Withdraw one listing; the market owns the ownership proof and the state change. */
    public function marketCancel(string $account, $id): void;
    /** Buy one listing; the market owns the confirmation, the snapshot check and the delivery. */
    public function marketBuy(string $buyer, $id, bool $confirmed): string;
}
