<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

use WebEngine\Backend\Character\Market;

/**
 * Names the character mechanism's operations.
 *
 * The panel keeps the offline proof, the transaction, the class-change
 * inventory contract and the audit row; the market keeps the snapshot, the
 * price rules, the wallet debit and the byte integrity check. The gateway
 * repeats none of them.
 */
final class Characters implements CharactersInterface
{
    private ?\CharacterPanel $panel;
    private ?Market $market;

    public function __construct(?\CharacterPanel $panel = null, ?Market $market = null)
    {
        $this->panel = $panel; $this->market = $market;
    }

    private function panelService(): \CharacterPanel
    {
        if ($this->panel === null) throw new \LogicException('Character mechanism is unavailable.');
        return $this->panel;
    }

    private function market(): Market
    {
        if ($this->market === null) throw new \LogicException('Character mechanism is unavailable.');
        return $this->market;
    }

    public function service(string $account, int $userId, string $name, string $action, array $input, string $requestId): string
    {
        return (string)$this->panelService()->execute($account, $userId, $name, $action, $input, $requestId);
    }

    public function panel(string $account): array
    {
        return (array)$this->panelService()->characters($account);
    }

    public function classes(): array
    {
        return (array)$this->panelService()->allowedClasses();
    }

    public function classChangeRequiresEmptyInventory(): bool
    {
        return (bool)$this->panelService()->classChangeNeedsEmptyInventory();
    }

    public function marketBrowse(string $account, string $query = '', int $page = 1, array $filters = []): array
    {
        return $this->market()->browse($account, $query, $page, $filters);
    }

    public function marketOwned(string $account): array
    {
        return $this->market()->owned($account);
    }

    public function marketPurchases(string $account): array
    {
        return $this->market()->purchases($account);
    }

    public function marketListing(string $account, string $name): ?array
    {
        $listing = $this->market()->selected($account, $name);
        return is_array($listing) ? $listing : null;
    }

    public function marketList(string $account, string $name, $price, string $request): int
    {
        return $this->market()->listCharacter($account, $name, $price, $request);
    }

    public function marketCancel(string $account, $id): void
    {
        $this->market()->cancel($account, $id);
    }

    public function marketBuy(string $buyer, $id, bool $confirmed): string
    {
        return (string)$this->market()->buy($buyer, $id, $confirmed);
    }
}
