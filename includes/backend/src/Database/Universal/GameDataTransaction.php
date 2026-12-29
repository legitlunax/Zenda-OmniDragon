<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

/** Scoped capability: cannot be reused after completion or commit a partially failed batch. */
final class GameDataTransaction implements GameDataWriterInterface
{
    private $add;
    private $remove;
    private $move;
    private bool $active = true;
    private bool $failed = false;
    public function __construct(callable $add, callable $remove, callable $move)
    {
        $this->add=$add;$this->remove=$remove;$this->move=$move;
    }
    private function run(callable $operation, array $arguments): array
    {
        if (!$this->active || $this->failed) throw new \LogicException('Game-data transaction is closed or failed.');
        try { return $operation(...$arguments); }
        catch (\Throwable $error) { $this->failed=true;throw $error; }
    }
    public function addItem(array $target, $item, ?int $slot, array $dimensions, callable $dimensionResolver): array
    { return $this->run($this->add,[$target,$item,$slot,$dimensions,$dimensionResolver]); }
    public function removeItem(array $source, int $slot, string $expectedSerial): array
    { return $this->run($this->remove,[$source,$slot,$expectedSerial]); }
    public function moveItem(array $source, int $slot, array $target, ?int $targetSlot, array $dimensions, callable $dimensionResolver): array
    { return $this->run($this->move,[$source,$slot,$target,$targetSlot,$dimensions,$dimensionResolver]); }
    public function assertSuccessful(): void
    { if ($this->failed) throw new \LogicException('A failed game-data mutation requires rollback.'); }
    public function close(): void { $this->active=false; }
}