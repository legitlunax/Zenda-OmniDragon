<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Contracts;
interface AccountRepositoryInterface
{
    public function find(string $account, bool $lock = false): ?array;
    public function assertUsable(string $account, bool $lock = false): array;
}
