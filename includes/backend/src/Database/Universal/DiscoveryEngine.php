<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal;

use WebEngine\Backend\Database\ConnectionProvider;

/**
 * Universal Database Discovery Engine.
 *
 * Inspects SQL Server metadata across single or multiple connected databases
 * (tables, views, columns, data types, defaults, primary keys, indexes,
 * foreign keys, stored procedures, functions, triggers, and cross-table
 * relationships) and produces a normalized, deterministic catalog snapshot.
 */
final class DiscoveryEngine
{
    private const ALLOWED_CONNECTIONS = ['MuOnline', 'Me_MuOnline', 'ZendaWeb', 'WebEngine'];

    /**
     * Inspect live database connections through ConnectionProvider or a custom connection fetcher.
     *
     * @param ConnectionProvider|callable $source ConnectionProvider instance or callable(string $connection): object|array
     * @param array<int, string> $connections Logical connection names to inspect
     * @return array<string, mixed>
     */
    public function discover($source, array $connections = ['MuOnline', 'Me_MuOnline']): array
    {
        $rawCatalog = [];
        foreach ($connections as $connection) {
            if (!in_array($connection, self::ALLOWED_CONNECTIONS, true)) {
                throw new \InvalidArgumentException('Unsupported logical connection for discovery: ' . $connection);
            }
            if ($source instanceof ConnectionProvider) {
                try {
                    $db = $source->get($connection);
                    $rawCatalog[$connection] = $this->inspectDatabaseHandle($db, $connection);
                } catch (\Throwable $e) {
                    if ($connection === 'ZendaWeb' || $connection === 'WebEngine') {
                        continue;
                    }
                    throw new \RuntimeException('Database discovery failed for connection ' . $connection . '.', 0, $e);
                }
            } elseif (is_callable($source)) {
                $result = $source($connection);
                if (is_array($result)) {
                    $rawCatalog[$connection] = $this->normalizeMetadataArray($result, $connection);
                } elseif (is_object($result)) {
                    $rawCatalog[$connection] = $this->inspectDatabaseHandle($result, $connection);
                } else {
                    throw new \RuntimeException('Invalid metadata source result for ' . $connection . '.');
                }
            } else {
                throw new \InvalidArgumentException('Discovery source must be a ConnectionProvider or callable.');
            }
        }

        return $this->finalizeCatalog($rawCatalog);
    }

    /**
     * Normalize pre-fetched metadata arrays (such as ServerModes::readMetadata rows or extended catalog arrays).
     *
     * @param array<string, array> $metadataByConnection
     * @return array<string, mixed>
     */
    public function fromMetadata(array $metadataByConnection): array
    {
        $rawCatalog = [];
        foreach ($metadataByConnection as $connection => $data) {
            if (!is_string($connection) || !is_array($data)) {
                throw new \DomainException('Invalid database catalog metadata.');
            }
            $rawCatalog[$connection] = $this->normalizeMetadataArray($data, $connection);
        }
        return $this->finalizeCatalog($rawCatalog);
    }

    /**
     * Inspect a database connection object (\dB, PDO, or test double).
     *
     * @param object $db
     * @param string $connection
     * @return array<string, mixed>
     */
    public function inspectDatabaseHandle(object $db, string $connection = 'MuOnline'): array
    {
        $columnsSql = "SELECT
                s.name AS schema_name,
                t.name AS table_name,
                t.object_type AS object_type,
                c.name AS column_name,
                c.column_id AS column_id,
                ty.name AS data_type,
                CASE WHEN ty.name IN ('nchar','nvarchar') AND c.max_length > 0 THEN c.max_length / 2 ELSE c.max_length END AS max_length,
                c.precision AS numeric_precision,
                c.scale AS numeric_scale,
                c.is_nullable AS is_nullable,
                c.is_identity AS is_identity,
                c.is_computed AS is_computed,
                dc.definition AS default_definition,
                CASE WHEN OBJECT_ID('dbo.fn_md5') IS NOT NULL THEN 1 ELSE 0 END AS has_wzmd5,
                DB_NAME() AS database_name
            FROM (
                SELECT object_id, name, schema_id, 'TABLE' AS object_type FROM sys.tables
                UNION ALL
                SELECT object_id, name, schema_id, 'VIEW' AS object_type FROM sys.views
            ) t
            JOIN sys.schemas s ON s.schema_id = t.schema_id
            JOIN sys.columns c ON c.object_id = t.object_id
            JOIN sys.types ty ON ty.user_type_id = c.user_type_id
            LEFT JOIN sys.default_constraints dc ON dc.parent_object_id = c.object_id AND dc.parent_column_id = c.column_id
            WHERE s.name = ?
            ORDER BY t.name ASC, c.column_id ASC";

        $rows = null;
        try {
            $rows = $this->runQuery($db, $columnsSql, ['dbo']);
        } catch (\Throwable $ignored) {
            $rows = null;
        }

        if (!is_array($rows)) {
            $fallbackSql = "SELECT t.name AS table_name, c.name AS column_name, ty.name AS data_type, CASE WHEN ty.name IN ('nchar','nvarchar') AND c.max_length > 0 THEN c.max_length / 2 ELSE c.max_length END AS max_length, c.is_nullable, CASE WHEN OBJECT_ID('dbo.fn_md5') IS NOT NULL THEN 1 ELSE 0 END AS has_wzmd5 FROM (SELECT object_id,name,schema_id FROM sys.tables UNION ALL SELECT object_id,name,schema_id FROM sys.views) t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.columns c ON c.object_id=t.object_id JOIN sys.types ty ON ty.user_type_id=c.user_type_id WHERE s.name = ?";
            $rows = $this->runQuery($db, $fallbackSql, ['dbo']);
        }

        if (!is_array($rows)) {
            throw new \RuntimeException('Failed to read column metadata from ' . $connection . '.');
        }

        $normalized = $this->normalizeMetadataArray($rows, $connection);

        // Attempt optional enrichment for keys/indexes, foreign keys, and programmable objects
        $this->enrichIndexesAndKeys($db, $normalized);
        $this->enrichForeignKeys($db, $normalized);
        $this->enrichProgrammableObjects($db, $normalized);
        $this->enrichDependencies($db, $normalized);

        return $normalized;
    }

    /**
     * @param object $db
     * @param string $sql
     * @param array<int, mixed> $params
     * @return array<int, array<string, mixed>>|null
     */
    private function runQuery(object $db, string $sql, array $params = []): ?array
    {
        if (method_exists($db, 'fetchAllOrFail')) {
            $res = $db->fetchAllOrFail($sql, $params);
            return is_array($res) ? $res : null;
        }
        if (method_exists($db, 'query_fetch')) {
            $res = $db->query_fetch($sql, $params);
            return is_array($res) ? $res : ($res === null ? [] : null);
        }
        if ($db instanceof \PDO) {
            $stmt = $db->prepare($sql);
            if ($stmt === false || !$stmt->execute($params)) {
                return null;
            }
            $res = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            return is_array($res) ? $res : null;
        }
        return null;
    }

    /**
     * @param object $db
     * @param array<string, mixed> $catalog
     */
    private function enrichIndexesAndKeys(object $db, array &$catalog): void
    {
        $sql = "SELECT
                t.name AS table_name,
                i.name AS index_name,
                i.is_primary_key AS is_primary_key,
                i.is_unique AS is_unique,
                c.name AS column_name,
                ic.key_ordinal AS key_ordinal
            FROM sys.tables t
            JOIN sys.schemas s ON s.schema_id = t.schema_id
            JOIN sys.indexes i ON i.object_id = t.object_id
            JOIN sys.index_columns ic ON ic.object_id = i.object_id AND ic.index_id = i.index_id
            JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
            WHERE s.name = ? AND i.type > 0 AND ic.is_included_column = 0
            ORDER BY t.name ASC, i.index_id ASC, ic.key_ordinal ASC";
        try {
            $rows = $this->runQuery($db, $sql, ['dbo']);
            if (!is_array($rows)) {
                return;
            }
            foreach ($rows as $row) {
                $table = (string)($row['table_name'] ?? '');
                $col = (string)($row['column_name'] ?? '');
                $idx = (string)($row['index_name'] ?? '');
                if ($table === '' || $col === '' || !isset($catalog['tables'][$table])) {
                    continue;
                }
                $isPk = !empty($row['is_primary_key']);
                $isUnique = !empty($row['is_unique']);
                if ($isPk && !in_array($col, $catalog['tables'][$table]['primary_key'], true)) {
                    $catalog['tables'][$table]['primary_key'][] = $col;
                    if (isset($catalog['tables'][$table]['columns'][$col])) {
                        $catalog['tables'][$table]['columns'][$col]['is_primary_key'] = true;
                    }
                }
                if ($idx !== '') {
                    if (!isset($catalog['tables'][$table]['indexes'][$idx])) {
                        $catalog['tables'][$table]['indexes'][$idx] = [
                            'name' => $idx,
                            'is_primary_key' => $isPk,
                            'is_unique' => $isUnique,
                            'columns' => [],
                        ];
                    }
                    if (!in_array($col, $catalog['tables'][$table]['indexes'][$idx]['columns'], true)) {
                        $catalog['tables'][$table]['indexes'][$idx]['columns'][] = $col;
                    }
                }
            }
        } catch (\Throwable $ignored) {
        }
    }

    /**
     * @param object $db
     * @param array<string, mixed> $catalog
     */
    private function enrichForeignKeys(object $db, array &$catalog): void
    {
        $sql = "SELECT
                fk.name AS fk_name,
                tp.name AS parent_table,
                cp.name AS parent_column,
                tr.name AS referenced_table,
                cr.name AS referenced_column
            FROM sys.foreign_keys fk
            JOIN sys.foreign_key_columns fkc ON fkc.constraint_object_id = fk.object_id
            JOIN sys.tables tp ON tp.object_id = fkc.parent_object_id
            JOIN sys.columns cp ON cp.object_id = fkc.parent_object_id AND cp.column_id = fkc.parent_column_id
            JOIN sys.tables tr ON tr.object_id = fkc.referenced_object_id
            JOIN sys.columns cr ON cr.object_id = fkc.referenced_object_id AND cr.column_id = fkc.referenced_column_id
            JOIN sys.schemas s ON s.schema_id = tp.schema_id
            WHERE s.name = ?";
        try {
            $rows = $this->runQuery($db, $sql, ['dbo']);
            if (!is_array($rows)) {
                return;
            }
            foreach ($rows as $row) {
                $parentTable = (string)($row['parent_table'] ?? '');
                $parentCol = (string)($row['parent_column'] ?? '');
                $refTable = (string)($row['referenced_table'] ?? '');
                $refCol = (string)($row['referenced_column'] ?? '');
                if ($parentTable === '' || $parentCol === '' || $refTable === '' || $refCol === '') {
                    continue;
                }
                $fkEntry = [
                    'name' => (string)($row['fk_name'] ?? ''),
                    'from_table' => $parentTable,
                    'from_column' => $parentCol,
                    'to_table' => $refTable,
                    'to_column' => $refCol,
                ];
                $catalog['foreign_keys'][] = $fkEntry;
                if (isset($catalog['tables'][$parentTable])) {
                    $catalog['tables'][$parentTable]['foreign_keys'][] = $fkEntry;
                }
            }
        } catch (\Throwable $ignored) {
        }
    }

    /**
     * @param object $db
     * @param array<string, mixed> $catalog
     */
    private function enrichProgrammableObjects(object $db, array &$catalog): void
    {
        $sql = "SELECT
                o.name AS object_name,
                o.type_desc AS type_desc,
                o.type AS object_type,
                m.definition AS definition
            FROM sys.objects o
            JOIN sys.schemas s ON s.schema_id = o.schema_id
            LEFT JOIN sys.sql_modules m ON m.object_id = o.object_id
            WHERE s.name = ? AND o.type IN ('P', 'FN', 'IF', 'TF', 'TR', 'V')
            ORDER BY o.name ASC";
        try {
            $rows = $this->runQuery($db, $sql, ['dbo']);
            if (!is_array($rows)) {
                return;
            }
            foreach ($rows as $row) {
                $name = (string)($row['object_name'] ?? '');
                $type = trim((string)($row['object_type'] ?? ''));
                $def = isset($row['definition']) && is_string($row['definition']) ? $row['definition'] : null;
                if ($name === '') {
                    continue;
                }
                $normalizedHash = null;
                if ($def !== null && trim($def) !== '') {
                    $norm = preg_replace('/--.*$/m', '', $def) ?? $def;
                    $norm = preg_replace('/\/\*.*?\*\//s', '', $norm) ?? $norm;
                    $norm = strtolower(preg_replace('/\s+/', ' ', trim($norm)) ?? '');
                    $normalizedHash = hash('sha256', $norm);
                }
                $entry = [
                    'name' => $name,
                    'type' => $type,
                    'type_desc' => (string)($row['type_desc'] ?? ''),
                    'has_definition' => $def !== null && trim($def) !== '',
                    'definition_hash' => $normalizedHash,
                ];
                if ($type === 'P') {
                    $catalog['procedures'][$name] = $entry;
                } elseif (in_array($type, ['FN', 'IF', 'TF'], true)) {
                    $catalog['functions'][$name] = $entry;
                    if (strcasecmp($name, 'fn_md5') === 0) {
                        $catalog['has_wzmd5'] = true;
                    }
                } elseif ($type === 'TR') {
                    $catalog['triggers'][$name] = $entry;
                } elseif ($type === 'V' && isset($catalog['tables'][$name])) {
                    $catalog['tables'][$name]['object_type'] = 'VIEW';
                    $catalog['views'][$name] = $entry;
                }
            }
        } catch (\Throwable $ignored) {
        }
    }

    /**
     * @param object $db
     * @param array<string, mixed> $catalog
     */
    private function enrichDependencies(object $db, array &$catalog): void
    {
        $sql = "SELECT
                OBJECT_NAME(d.referencing_id) AS referencing_object,
                d.referenced_database_name AS referenced_database,
                d.referenced_schema_name AS referenced_schema,
                d.referenced_entity_name AS referenced_entity
            FROM sys.sql_expression_dependencies d
            WHERE d.referencing_id IS NOT NULL AND d.referenced_entity_name IS NOT NULL";
        try {
            $rows = $this->runQuery($db, $sql, []);
            if (!is_array($rows)) {
                return;
            }
            foreach ($rows as $row) {
                $from = (string)($row['referencing_object'] ?? '');
                $to = (string)($row['referenced_entity'] ?? '');
                if ($from === '' || $to === '') {
                    continue;
                }
                $catalog['dependencies'][] = [
                    'from' => $from,
                    'referenced_database' => $row['referenced_database'] ?? null,
                    'referenced_schema' => $row['referenced_schema'] ?? 'dbo',
                    'to' => $to,
                ];
            }
        } catch (\Throwable $ignored) {
        }
    }

    /**
     * Normalize either raw flat column rows or structured catalog input.
     *
     * @param array<mixed> $data
     * @param string $connection
     * @return array<string, mixed>
     */
    private function normalizeMetadataArray(array $data, string $connection): array
    {
        // If already normalized with 'tables' key, validate and return
        if (isset($data['tables']) && is_array($data['tables']) && isset($data['connection'])) {
            return $data;
        }

        $tables = [];
        $hasWzMd5 = false;
        $databaseName = $connection;

        $filtered = \WebEngine\Backend\Database\CatalogMetadata::supported($data);
        foreach ($filtered['rows'] as $row) {
            $table = $row['table_name'] ?? null;
            $column = $row['column_name'] ?? null;
            if (isset($tables[$table]['columns'][$column])) {
                throw new \DomainException('Duplicate database catalog metadata.');
            }

            if (!empty($row['database_name']) && is_string($row['database_name'])) {
                $databaseName = $row['database_name'];
            }
            if (!empty($row['has_wzmd5'])) {
                $hasWzMd5 = true;
            }

            $rawType = $row['data_type'] ?? $row['sql_type'] ?? null;
            $type = is_string($rawType) && preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D', $rawType) ? strtolower($rawType) : null;
            $rawLength = $row['max_length'] ?? null;
            $length = (is_int($rawLength) || (is_string($rawLength) && preg_match('/^-?[0-9]{1,10}$/D', $rawLength))) && (float)$rawLength >= -1 && (float)$rawLength <= 2147483647 ? (int)$rawLength : null;

            $objectType = strtoupper((string)($row['object_type'] ?? 'TABLE'));
            if (!in_array($objectType, ['TABLE', 'VIEW'], true)) {
                $objectType = 'TABLE';
            }

            if (!isset($tables[$table])) {
                $tables[$table] = [
                    'name' => $table,
                    'schema' => (string)($row['schema_name'] ?? 'dbo'),
                    'object_type' => $objectType,
                    'columns' => [],
                    'primary_key' => [],
                    'indexes' => [],
                    'foreign_keys' => [],
                ];
            }

            $isPk = !empty($row['is_primary_key']);
            if ($isPk && !in_array($column, $tables[$table]['primary_key'], true)) {
                $tables[$table]['primary_key'][] = $column;
            }

            $tables[$table]['columns'][$column] = [
                'name' => $column,
                'data_type' => $type,
                'family' => self::typeFamily($type),
                'max_length' => $length,
                'precision' => isset($row['numeric_precision']) ? (int)$row['numeric_precision'] : null,
                'scale' => isset($row['numeric_scale']) ? (int)$row['numeric_scale'] : null,
                'is_nullable' => isset($row['is_nullable']) ? (bool)$row['is_nullable'] : true,
                'is_identity' => !empty($row['is_identity']),
                'is_computed' => !empty($row['is_computed']),
                'is_primary_key' => $isPk,
                'default_definition' => isset($row['default_definition']) && is_string($row['default_definition']) ? $row['default_definition'] : null,
            ];
        }

        // Infer primary key candidates if sys.indexes was not available
        foreach ($tables as $tName => &$tMeta) {
            if (empty($tMeta['primary_key'])) {
                foreach ($tMeta['columns'] as $cName => $cMeta) {
                    if ($cMeta['is_identity']) {
                        $tMeta['primary_key'][] = $cName;
                        break;
                    }
                }
            }
        }
        unset($tMeta);

        $functions = [];
        if ($hasWzMd5) {
            $functions['fn_md5'] = [
                'name' => 'fn_md5',
                'type' => 'FN',
                'type_desc' => 'SQL_SCALAR_FUNCTION',
                'has_definition' => true,
                'definition_hash' => null,
            ];
        }

        return [
            'connection' => $connection,
            'skipped_identifiers' => $filtered['skipped'],
            'database_name' => $databaseName,
            'has_wzmd5' => $hasWzMd5,
            'tables' => $tables,
            'views' => array_filter($tables, static function (array $t): bool {
                return ($t['object_type'] ?? 'TABLE') === 'VIEW';
            }),
            'procedures' => [],
            'functions' => $functions,
            'triggers' => [],
            'foreign_keys' => [],
            'dependencies' => [],
        ];
    }

    /**
     * Finalize multi-connection catalog, infer cross-table/cross-database relationships,
     * and compute a deterministic schema fingerprint.
     *
     * @param array<string, array<string, mixed>> $connectionsCatalog
     * @return array<string, mixed>
     */
    private function finalizeCatalog(array $connectionsCatalog): array
    {
        $flatMetadata = [];
        $skipped = 0;
        $fingerprintPayload = [];
        $sharedSingleDatabase = false;

        if (isset($connectionsCatalog['MuOnline'], $connectionsCatalog['Me_MuOnline'])) {
            $db1 = (string)($connectionsCatalog['MuOnline']['database_name'] ?? 'MuOnline');
            $db2 = (string)($connectionsCatalog['Me_MuOnline']['database_name'] ?? 'Me_MuOnline');
            $sharedSingleDatabase = strcasecmp($db1, $db2) === 0
                || array_keys($connectionsCatalog['MuOnline']['tables']) === array_keys($connectionsCatalog['Me_MuOnline']['tables']);
        }

        foreach ($connectionsCatalog as $conn => $cat) {
            $skipped += (int)($cat['skipped_identifiers'] ?? 0);
            $flatMetadata[$conn] = [];
            $connFp = ['tables' => [], 'has_wzmd5' => !empty($cat['has_wzmd5']), 'procedures' => array_keys($cat['procedures'] ?? [])];
            ksort($cat['tables']);
            foreach ($cat['tables'] as $tName => $tMeta) {
                $colFp = [];
                foreach ($tMeta['columns'] as $cName => $cMeta) {
                    $flatMetadata[$conn][] = [
                        'table_name' => $tName,
                        'column_name' => $cName,
                        'data_type' => $cMeta['data_type'],
                        'max_length' => $cMeta['max_length'],
                        'is_nullable' => $cMeta['is_nullable'] ? 1 : 0,
                        'has_wzmd5' => !empty($cat['has_wzmd5']) ? 1 : 0,
                    ];
                    $colFp[$cName] = [$cMeta['data_type'], $cMeta['max_length'], $cMeta['is_nullable'] ? 1 : 0];
                }
                ksort($colFp);
                $connFp['tables'][$tName] = $colFp;
            }
            sort($connFp['procedures']);
            $fingerprintPayload[$conn] = $connFp;
        }
        ksort($fingerprintPayload);

        $relationships = $this->inferRelationships($connectionsCatalog);
        $fingerprint = hash('sha256', json_encode($fingerprintPayload, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));

        return [
            'fingerprint' => $fingerprint,
            'warnings' => $skipped > 0 ? [\WebEngine\Backend\Database\CatalogMetadata::warning($skipped)] : [],
            'shared_database' => $sharedSingleDatabase,
            'connections' => $connectionsCatalog,
            'flat_metadata' => $flatMetadata,
            'relationships' => $relationships,
        ];
    }

    /**
     * Infer explicit and implicit structural relationships across tables and databases.
     *
     * @param array<string, array<string, mixed>> $connectionsCatalog
     * @return array<int, array<string, string>>
     */
    private function inferRelationships(array $connectionsCatalog): array
    {
        $relationships = [];
        foreach ($connectionsCatalog as $conn => $cat) {
            foreach ($cat['foreign_keys'] ?? [] as $fk) {
                $relationships[] = [
                    'type' => 'foreign_key',
                    'from_connection' => $conn,
                    'from_table' => $fk['from_table'],
                    'from_column' => $fk['from_column'],
                    'to_connection' => $conn,
                    'to_table' => $fk['to_table'],
                    'to_column' => $fk['to_column'],
                ];
            }
        }

        // Find account anchor table (e.g. MEMB_INFO) and character anchor table (e.g. Character)
        $accountAnchor = null;
        foreach (['Me_MuOnline', 'MuOnline'] as $conn) {
            if (!isset($connectionsCatalog[$conn])) {
                continue;
            }
            foreach ($connectionsCatalog[$conn]['tables'] as $tName => $tMeta) {
                foreach ($tMeta['columns'] as $cName => $cMeta) {
                    if (in_array(strtolower($cName), ['memb___id', 'account', 'accountid'], true) && isset($tMeta['columns']['memb__pwd']) || strtolower($tName) === 'memb_info') {
                        $accountAnchor = ['connection' => $conn, 'table' => $tName, 'column' => $cName];
                        break 3;
                    }
                }
            }
        }

        if ($accountAnchor !== null) {
            foreach ($connectionsCatalog as $conn => $cat) {
                foreach ($cat['tables'] as $tName => $tMeta) {
                    if ($conn === $accountAnchor['connection'] && $tName === $accountAnchor['table']) {
                        continue;
                    }
                    foreach ($tMeta['columns'] as $cName => $cMeta) {
                        if ($cMeta['family'] === 'text' && in_array(strtolower($cName), ['accountid', 'memb___id', 'id', 'account', 'userguid'], true)) {
                            $relationships[] = [
                                'type' => 'inferred_account_key',
                                'from_connection' => $conn,
                                'from_table' => $tName,
                                'from_column' => $cName,
                                'to_connection' => $accountAnchor['connection'],
                                'to_table' => $accountAnchor['table'],
                                'to_column' => $accountAnchor['column'],
                            ];
                            break;
                        }
                    }
                }
            }
        }

        return $relationships;
    }

    public static function typeFamily(?string $type): string
    {
        if ($type === null) {
            return 'unknown';
        }
        $normalized = strtolower($type);
        $families = [
            'text' => ['char', 'varchar', 'nchar', 'nvarchar', 'text', 'ntext'],
            'numeric' => ['bit', 'tinyint', 'smallint', 'int', 'bigint', 'decimal', 'numeric', 'money', 'smallmoney', 'float', 'real'],
            'binary' => ['binary', 'varbinary', 'image'],
            'date' => ['date', 'datetime', 'datetime2', 'smalldatetime', 'datetimeoffset', 'time'],
            'other' => ['uniqueidentifier', 'xml', 'sql_variant', 'timestamp', 'rowversion', 'geography', 'geometry', 'hierarchyid'],
        ];
        foreach ($families as $family => $list) {
            if (in_array($normalized, $list, true)) {
                return $family;
            }
        }
        return 'unknown';
    }
}

