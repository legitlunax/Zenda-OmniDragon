<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce\Contracts;

/** One physical MSSQL session owns all work in a transaction. */
interface SqlConnectionInterface
{
    public function driver(): string;
    public function fetchAll(string $sql, array $params = []): array;
    public function fetchOne(string $sql, array $params = []): ?array;
    public function execute(string $sql, array $params = []): int;
    public function transaction(callable $operation);
    public function inTransaction(): bool;
}
