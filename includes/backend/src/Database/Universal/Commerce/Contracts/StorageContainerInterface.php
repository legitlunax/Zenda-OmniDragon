<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Contracts;
interface StorageContainerInterface
{
    public function read(string $account, ?string $character = null, int $number = 0, bool $lock = false): array;
    public function compareAndSwap(string $account, string $expected, string $replacement, ?string $character = null, int $number = 0): void;
    public function layout(): array;
}
