<?php
declare(strict_types=1);
namespace WebEngine\Backend\Omniversal;

/** Read-only table/column discovery; does not activate drafts or infer mappings. */
final class SchemaCatalog implements SchemaCatalogInterface
{
    private $connection;
    public function __construct(callable $connection) { $this->connection = $connection; }

    public function tables(string $connection): array
    {
        if (!in_array($connection, ['MuOnline','Me_MuOnline'], true)) throw new \DomainException('Select a supported schema connection.');
        try {
            $database = ($this->connection)($connection);
            if (!is_object($database) || !method_exists($database, 'fetchAllOrFail')) throw new \LogicException('A strict schema reader is required.');
            $rows = $database->fetchAllOrFail('SELECT s.name AS schema_name, t.name AS table_name, c.name AS column_name FROM sys.tables t INNER JOIN sys.schemas s ON s.schema_id=t.schema_id INNER JOIN sys.columns c ON c.object_id=t.object_id WHERE t.is_ms_shipped=0 ORDER BY s.name,t.name,c.column_id', []);
            if (!is_array($rows)) throw new \RuntimeException('Invalid schema result.');
            $tables = [];
            foreach ($rows as $row) {
                if (!is_array($row)) throw new \RuntimeException('Invalid schema row.');
                foreach (['schema_name','table_name','column_name'] as $key) {
                    if (!isset($row[$key]) || !is_string($row[$key]) || $row[$key] === '') throw new \RuntimeException('Invalid schema identifier.');
                }
                $table = $row['schema_name'] === 'dbo' ? $row['table_name'] : $row['schema_name'].'.'.$row['table_name'];
                $tables[$table][$row['column_name']] = $row['column_name'];
            }
            return $tables;
        } catch (\Throwable $error) {
            throw new \RuntimeException('Schema catalog is unavailable. Please try again.', 0, $error);
        }
    }
}