<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/** Account-scoped storage mutations. Container descriptors contain logical types, never SQL names. */
interface GameDataWriterInterface
{
    public function addItem(array $target, $item, ?int $slot, array $dimensions, callable $dimensionResolver): array;
    public function removeItem(array $source, int $slot, string $expectedSerial): array;
    public function moveItem(array $source, int $slot, array $target, ?int $targetSlot, array $dimensions, callable $dimensionResolver): array;
}