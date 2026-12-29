<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce;

use WebEngine\Backend\Omniversal\ItemVaultsInterface;
use WebEngine\Backend\Commerce\Domain\Storage\MultiWarehouseService;

/** Named SDK boundary over the existing reviewed multi-vault mechanism. */
final class ItemVaults implements ItemVaultsInterface
{
    private MultiWarehouseService $storage;
    public function __construct(MultiWarehouseService $storage) { $this->storage = $storage; }
    public function listVaults(string $account, bool $includeItems = false): array { return $this->storage->listVaults($account, $includeItems); }
    public function inspectVault(string $account, int $vault = 0): array { return $this->storage->inspectVault($account, $vault); }
    public function switchActiveVault(string $account, int $vault): array { return $this->storage->switchActiveVault($account, $vault); }
}