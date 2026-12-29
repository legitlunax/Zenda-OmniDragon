<?php
declare(strict_types=1);

/**
 * Explicit, read-only SQL Server catalog inventory for Server Mode draft work.
 * No CMS bootstrap, player rows, stored procedures, configuration saves or DDL.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

function serverModeSchemaHelp(): void
{
    echo "Server Mode schema catalog (read-only)\n\n";
    echo "  php dev/tools/server-mode-schema.php --inspect [--database=NAME]\n\n";
    echo "Without --inspect, this tool does not connect. --inspect inventories accessible\n";
    echo "online user databases using installed connection settings in this process only.\n";
    echo "Only schema/table/view/column/type metadata is read; no game rows or procedure\n";
    echo "definitions are read. The schema-only snapshot is saved to\n";
    echo "dev/artifacts/server-mode-schema-review.json. No settings or SQL data are changed.\n";
}

$inspect = false;
$selected = null;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--inspect' && !$inspect) { $inspect = true; continue; }
    if (strpos($argument, '--database=') === 0 && $selected === null) {
        $selected = substr($argument, 11);
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_$ -]{0,127}\z/D', $selected)) {
            fwrite(STDERR, "Database name must be a simple SQL identifier (maximum 128 characters).\n");
            exit(2);
        }
        continue;
    }
    if (($argument === '--help' || $argument === '-h') && count($argv) === 2) {
        serverModeSchemaHelp(); exit;
    }
    fwrite(STDERR, "Unsupported or duplicate option. Use --help.\n"); exit(2);
}
if (!$inspect) { serverModeSchemaHelp(); exit($selected === null ? 0 : 2); }

$root = dirname(__DIR__, 2);
// Do not allow filesystem/driver warnings to bypass the sanitized error boundary.
set_error_handler(static function (): bool { throw new RuntimeException('Schema catalog unavailable.'); });
try {
    require_once $root . '/includes/backend/autoload.php';
    require_once $root . '/includes/classes/class.database.php';
    $config = new \WebEngine\Backend\Config\Repository($root . '/includes/config');
    $connections = new \WebEngine\Backend\Database\ConnectionProvider($config);
    $database = $connections->get('MuOnline');
    $databases = $database->fetchAllOrFail(
        'SELECT TOP (65) name AS database_name FROM sys.databases '
        . 'WHERE database_id > 4 AND state = 0 AND source_database_id IS NULL '
        . 'AND HAS_DBACCESS(name) = 1 ORDER BY name'
    );
    if (count($databases) > 64) throw new RuntimeException('Schema inventory limit exceeded.');
    $report = [
        'format' => 'webengine-server-mode-schema-v1',
        'catalog_only' => true,
        'player_rows_read' => false,
        'database_writes' => false,
        'databases' => [],
    ];
    $summary = [];
    $matched = false;
    foreach ($databases as $entry) {
        $name = (string)($entry['database_name'] ?? '');
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_$ -]{0,127}\z/D', $name)) continue;
        if ($selected !== null && strcasecmp($name, $selected) !== 0) continue;
        $matched = true;
        // Name came from sys.databases, passed the identifier allowlist and is quoted.
        $catalog = '[' . str_replace(']', ']]', $name) . '].sys.';
        try {
            $rows = $database->fetchAllOrFail(
                'SELECT TOP (50001) s.name AS schema_name, o.name AS table_name, '
                . 'o.type AS object_type, c.name AS column_name, c.column_id, '
                . 'ty.name AS data_type, c.max_length AS byte_length, '
                . "CASE WHEN ty.name IN ('nchar','nvarchar') AND c.max_length > 0 "
                . 'THEN c.max_length / 2 ELSE c.max_length END AS max_length, '
                . 'c.precision, c.scale, c.is_nullable, c.is_identity, c.is_computed '
                . 'FROM ' . $catalog . 'objects o '
                . 'JOIN ' . $catalog . 'schemas s ON s.schema_id = o.schema_id '
                . 'JOIN ' . $catalog . 'columns c ON c.object_id = o.object_id '
                . 'JOIN ' . $catalog . 'types ty ON ty.user_type_id = c.user_type_id '
                . "WHERE o.type IN ('U','V') AND o.is_ms_shipped = 0 "
                . 'ORDER BY s.name,o.name,c.column_id'
            );
            if (count($rows) > 50000) throw new RuntimeException('Schema inventory limit exceeded.');
            $functions = $database->fetchAllOrFail(
                'SELECT TOP (32) s.name AS schema_name, o.name AS function_name '
                . 'FROM ' . $catalog . 'objects o '
                . 'JOIN ' . $catalog . 'schemas s ON s.schema_id = o.schema_id '
                . "WHERE o.type IN ('FN','FS','IF','TF') AND s.name = 'dbo' "
                . "AND o.name IN ('fn_md5','WZ_MD5') ORDER BY o.name"
            );
            $schemas = [];
            $tables = [];
            $views = [];
            foreach ($rows as &$row) {
                foreach (['column_id','byte_length','max_length','precision','scale','is_nullable','is_identity','is_computed'] as $field) {
                    $row[$field] = (int)$row[$field];
                }
                $row['object_type'] = trim((string)$row['object_type']);
                $schemas[(string)$row['schema_name']] = true;
                $key = $row['schema_name'] . '.' . $row['table_name'];
                if ($row['object_type'] === 'V') $views[$key] = true;
                else $tables[$key] = true;
            }
            unset($row);
            $counts = ['schemas' => count($schemas), 'tables' => count($tables), 'views' => count($views), 'columns' => count($rows)];
            $report['databases'][] = ['database_name' => $name, 'status' => 'readable', 'counts' => $counts, 'functions' => $functions, 'columns' => $rows];
            $summary[] = array_merge(['database_name' => $name, 'status' => 'readable'], $counts);
        } catch (Throwable $error) {
            // A database can become unavailable or lack metadata permissions mid-run.
            $report['databases'][] = ['database_name' => $name, 'status' => 'metadata_unavailable'];
            $summary[] = ['database_name' => $name, 'status' => 'metadata_unavailable'];
        }
    }
    if ($selected !== null && !$matched) throw new RuntimeException('Selected database is unavailable.');
    $directory = $root . '/dev/artifacts';
    if (!is_dir($directory) && !mkdir($directory, 0700)) throw new RuntimeException('Snapshot directory unavailable.');
    $encoded = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
    $temporary = tempnam($directory, '.server-mode-schema-');
    if ($temporary === false) throw new RuntimeException('Snapshot unavailable.');
    try {
        if (file_put_contents($temporary, $encoded, LOCK_EX) !== strlen($encoded)
            || !rename($temporary, $directory . '/server-mode-schema-review.json')) {
            throw new RuntimeException('Snapshot unavailable.');
        }
    } finally {
        if (is_file($temporary)) unlink($temporary);
    }
    echo json_encode([
        'catalog_only' => true,
        'player_rows_read' => false,
        'database_writes' => false,
        'snapshot' => 'dev/artifacts/server-mode-schema-review.json',
        'databases' => $summary,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, "Schema catalog inspection unavailable. No settings, game data or SQL schema were changed.\n");
    exit(1);
} finally {
    restore_error_handler();
}
