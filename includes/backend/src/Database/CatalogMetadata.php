<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database;

/** Catalogs may contain unrelated SQL objects that cannot be used as CMS mappings. */
final class CatalogMetadata
{
    public static function supported(array $rows): array
    {
        if (count($rows) > 100000) throw new \DomainException('Invalid database catalog metadata.');
        $supported = []; $skipped = 0;
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['table_name'] ?? null) || !is_string($row['column_name'] ?? null)
                || (isset($row['schema_name']) && !is_string($row['schema_name']))) throw new \DomainException('Invalid database catalog metadata.');
            if ((isset($row['schema_name']) && $row['schema_name'] !== 'dbo')
                || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $row['table_name'])
                || !preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $row['column_name'])) {
                ++$skipped;
                continue;
            }
            $supported[] = $row;
        }
        return ['rows'=>$supported, 'skipped'=>$skipped];
    }

    public static function warning(int $skipped): string
    {
        return 'Skipped '.$skipped.' catalog column(s) outside supported dbo mappings. Server Mode uses bare table and column names starting with a letter or underscore, followed by letters, digits or underscores (maximum 128 characters). Required skipped fields remain unavailable; review missing mappings.';
    }
}
