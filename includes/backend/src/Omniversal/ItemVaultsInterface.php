<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Vault identity operations; callers authorize, the storage mechanism owns offline and CAS gates. */
interface ItemVaultsInterface
{
    public function listVaults(string $account, bool $includeItems = false): array;
    public function inspectVault(string $account, int $vault = 0): array;
    public function switchActiveVault(string $account, int $vault): array;
}