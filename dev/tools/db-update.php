<?php declare(strict_types=1);
/*
 * WebEngine CMS - SQL updater (CLI)
 * ------------------------------------------------------------------
 * Executes a .sql file (MSSQL with GO batch separators / :setvar)
 * or an inline query against the database configured in
 * includes/config/webengine.json
 *
 * Usage:
 *   php dev/tools/db-update.php -f "dev/sql/1 - WEBENGINE_TABLES_MODULES.sql"
 *   php dev/tools/db-update.php -q "SELECT TOP 5 name FROM sysobjects"
 *
 * Options (drivers):
 *   --driver 1 dblib | --driver 2 sqlsrv | --driver 3 odbc
 *   (defaults to SQL_PDO_DRIVER from webengine.json)
 *
 * Advanced:
 *   php dev/tools/db-update.php -f file.sql --var DB=MyDb   (replaces :setvar DB with MyDb)
 *   php dev/tools/db-update.php -q "..." --json             (prints results as JSON)
 *   php dev/tools/db-update.php --db MuOnline97D            (overrides configured DB name)
 *
 * Exit codes: 0 success | 1 missing input | 2 args error | 3 connect fail | 4 SQL fail
 */

if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
set_time_limit(0);

$options = getopt('f:q:h', array('driver::', 'var::', 'json', 'db::', 'help'));

if (isset($options['h']) || isset($options['help']) || (empty($options['f']) && empty($options['q']))) {
    fwrite(STDOUT, <<<USAGE
WebEngine SQL updater
  php dev/tools/db-update.php -f <file.sql>     Executes a SQL file (MSSQL, supports GO batches)
  php dev/tools/db-update.php -q <query>        Executes a single query
  --driver <1|2|3>    PDO driver (1=dblib, 2=sqlsrv, 3=odbc). Default: from webengine.json
  --db <name>         Override database name from config
  --var <NAME=value>  Set :setvar variables for the script. Repeatable.
  --json              Output query results as JSON
USAGE
    );
    exit(0);
}

/* ---------- load WebEngine config ---------- */
$cfgFile = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'webengine.json';
if (!is_file($cfgFile)) { fail('webengine.json not found: ' . $cfgFile, 3); }
$web = json_decode((string)file_get_contents($cfgFile), true);
if (!is_array($web)) { fail('Could not parse webengine.json', 3); }

$dbName = isset($options['db']) ? (string)$options['db'] : ($web['SQL_DB_NAME'] ?? '');
$driver = isset($options['driver']) ? (int)$options['driver'] : (int)($web['SQL_PDO_DRIVER'] ?? 1);
if ($driver < 1 || $driver > 3) { fail('Invalid driver "' . $driver . '" (use 1=dblib, 2=sqlsrv, 3=odbc)', 2); }

$host = (string)($web['SQL_DB_HOST'] ?? '');
$port = (string)($web['SQL_DB_PORT'] ?? '1433');
$user = (string)($web['SQL_DB_USER'] ?? '');
$pass = (string)($web['SQL_DB_PASS'] ?? '');
if ($host === '' || $user === '' || $dbName === '') { fail('SQL_DB_HOST, SQL_DB_USER and SQL_DB_NAME are required. Check webengine.json', 2); }

/* ---------- :setvar collection (--var DB=Name --var DB:Name) ---------- */
$vars = array();
if (isset($options['var'])) {
    foreach (is_array($options['var']) ? $options['var'] : array($options['var']) as $v) {
        $v = (string)$v;
        if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)[=:](.*)$/', $v, $m)) {
            $vars[$m[1]] = $m[2];
        }
    }
}

/* ---------- build DSN ---------- */
switch ($driver) {
    case 1: $dsn = 'dblib:host=' . $host . ':' . $port . ';dbname=' . $dbName . ';charset=UTF-8'; break;
    case 2: $dsn = 'sqlsrv:Server=' . $host . ',' . $port . ';Database=' . $dbName; break;
    case 3: $dsn = 'odbc:Driver={SQL Server};Server=' . $host . ';Database=' . $dbName . ';Uid=' . $user . ';Pwd=' . $pass . ';'; break;
    default: fail('Invalid driver', 2);
}

/* ---------- connect ---------- */
try {
    $pdo = ($driver === 3)
        ? new PDO($dsn)
        : new PDO($dsn, $user, $pass, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 15));
} catch (Throwable $e) {
    fail('Connection failed: ' . $e->getMessage() . "\nDSN: " . $dsn, 3);
}

/* ---------- run ---------- */
try {
    if (isset($options['q'])) {
        $rows = runQuery($pdo, (string)$options['q']);
        if (isset($options['json'])) {
            fwrite(STDOUT, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL);
        } else {
            foreach ($rows as $row) {
                fwrite(STDOUT, implode("\t", array_values($row)) . PHP_EOL);
            }
            fwrite(STDOUT, 'OK (' . count($rows) . ' row(s), ' . date('H:i:s') . ')' . PHP_EOL);
        }
        exit(0);
    }

    $file = (string)$options['f'];
    if (!is_file($file)) { fail('SQL file not found: ' . $file, 2); }

    /* read file, parse :setvar and GO batches */
    $sqlRaw = (string)file_get_contents($file);
    if (substr($sqlRaw, 0, 3) === "\xEF\xBB\xBF") { $sqlRaw = substr($sqlRaw, 3); }

    $sqlRaw = preg_replace_callback('/:setvar\s+([A-Za-z_][A-Za-z0-9_]*)\s+([^\r\n]+)/i',
        function ($m) use ($vars) {
            $value = isset($vars[$m[1]]) ? $vars[$m[1]] : $m[2];
            return '/* setvar ' . $m[1] . '=' . $value . ' */';
        }, $sqlRaw);

    /* substitute remaining $(VAR) tokens */
    foreach ($vars as $name => $value) {
        $sqlRaw = str_replace('$(' . $name . ')', $value, $sqlRaw);
    }

    $batches = preg_split('/^\s*GO\s*$/mi', $sqlRaw);
    $executed = 0;
    $affected = 0;
    foreach ($batches as $k => $batch) {
        $batch = trim($batch);
        if ($batch === '' || preg_match('#^\s*/[*](?!\+).*?\*/$#s', $batch)) continue;

        $rows = runQuery($pdo, $batch);
        $executed++;
        $affected += count($rows);
        fwrite(STDOUT, '[batch ' . ($k + 1) . '] OK' . PHP_EOL);
    }
    fwrite(STDOUT, 'Script executed successfully: ' . $executed . ' batch(es)' . PHP_EOL);
    exit(0);
} catch (Throwable $e) {
    fail('SQL error: ' . $e->getMessage() . PHP_EOL, 4);
}

/* ---------- helpers ---------- */
function runQuery(PDO $pdo, string $sql): array {
    $stmt = $pdo->query($sql);
    if ($stmt === false) { return array(); }
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($rows)) { $rows = array(); }
    return $rows;
}

function fail(string $message, int $code): void {
    fwrite(STDERR, '[db-update] ' . $message . PHP_EOL);
    exit($code);
}
