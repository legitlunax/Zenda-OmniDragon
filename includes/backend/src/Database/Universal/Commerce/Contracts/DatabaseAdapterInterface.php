<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Contracts;
interface DatabaseAdapterInterface
{
    public function connection(): SqlConnectionInterface;
    public function profile(): string;
    public function capabilities(): array;
    public function mapping(): array;
    public function diagnostics(): array;
    public function assertWritable(): void;
    public function accounts(): AccountRepositoryInterface;
    public function characters(): CharacterRepositoryInterface;
    public function storage(string $kind): StorageContainerInterface;
    public function currencies(): CurrencyProviderInterface;
    public function serials(): ItemSerialProviderInterface;
    public function online(): OnlineStatusVerifierInterface;
}
