<?php
declare(strict_types=1);
/** Explicit CLI-only schema deployment. The default prints a dry run and never connects. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
$arguments = array_slice($argv, 1);
if (array_diff($arguments, ['--dry-run', '--apply']) || (in_array('--dry-run', $arguments, true) && in_array('--apply', $arguments, true))) {
    fwrite(STDERR, "Usage: php dev/sql/install-xsolla.php [--dry-run|--apply]\n");
    exit(2);
}

try {
    require_once $root.'/includes/config/webengine.tables.php';
    $prefix = (string)WE_PREFIX;
    if ($prefix !== '' && !preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,79}\z/D', $prefix)) {
        throw new RuntimeException('The configured table prefix cannot be used safely.');
    }
    $sql = file_get_contents(__DIR__.'/12 - WEBENGINE XSOLLA.sql');
    if ($sql === false || trim($sql) === '') throw new RuntimeException('The Xsolla migration file is unavailable.');
    if ($prefix !== '') {
        // Table names and schema-scoped constraints must be independent per installation.
        $sql = preg_replace_callback('/\bWEBENGINE_(?:VIPSHOP_ORDERS|XSOLLA_ORDERS|XSOLLA_EVENTS)\b/', static function (array $match) use ($prefix): string {
            return $prefix.$match[0];
        }, $sql);
        $sql = preg_replace_callback('/\b(CONSTRAINT\s+)([A-Za-z_][A-Za-z0-9_]*)/i', static function (array $match) use ($prefix): string {
            return $match[1].$prefix.$match[2];
        }, $sql);
    }
    if (!in_array('--apply', $arguments, true)) {
        echo "-- Dry run: no database connection or mutation. Review this SQL before --apply.\n";
        echo $sql;
        exit(0);
    }

    require_once $root.'/includes/backend/bootstrap.php';
    $db = backend()->connections()->get('MuOnline');
    $db->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // The SQL owns its XACT_ABORT transaction and rolls back all its schema changes on error.
    $db->db->exec($sql);
    echo "Xsolla payment schema installed. Payment configuration and production availability are unchanged.\n";
} catch (Throwable $error) {
    // Driver messages can contain connection details; keep CLI failure output generic.
    fwrite(STDERR, "Xsolla schema installation failed. No production setting was changed. Review the database deployment logs.\n");
    exit(1);
}
