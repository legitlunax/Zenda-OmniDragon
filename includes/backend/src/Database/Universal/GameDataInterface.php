<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/** Internal game-data API. Authentication/authorization and durable request idempotency belong to callers. */
interface GameDataInterface
{
    public function inventory(string $account, string $character): ?array;
    public function warehouse(string $account, int $vault = 0): ?array;
    public function item(string $account, array $container, int $slot): ?array;
    public function addItem(string $account, array $target, $item, ?int $slot, array $dimensions, callable $dimensionResolver): array;
    public function removeItem(string $account, array $source, int $slot, string $expectedSerial): array;
    public function moveItem(string $account, array $source, int $slot, array $target, ?int $targetSlot, array $dimensions, callable $dimensionResolver): array;
    /** Callback receives GameDataWriterInterface, never a database connection. Any failed mutation aborts the batch. */
    public function transaction(string $account, callable $operation);
}