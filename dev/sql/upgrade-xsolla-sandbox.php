<?php
declare(strict_types=1);
/** CLI-only minimal constraint upgrade. Default dry run never bootstraps or connects. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
$arguments = array_slice($argv, 1);
if (array_diff($arguments, ['--dry-run', '--apply']) || (in_array('--dry-run', $arguments, true) && in_array('--apply', $arguments, true))) {
    fwrite(STDERR, "Usage: php dev/sql/upgrade-xsolla-sandbox.php [--dry-run|--apply]\n");
    exit(2);
}

try {
    require_once $root.'/includes/config/webengine.tables.php';
    $prefix = (string)WE_PREFIX;
    if ($prefix !== '' && !preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,79}\z/D', $prefix)) {
        throw new RuntimeException('The configured table prefix cannot be used safely.');
    }
    $source = file_get_contents(__DIR__.'/12 - WEBENGINE XSOLLA.sql');
    if ($source === false || !preg_match('~/\* BEGIN SANDBOX FULFILLMENT UPGRADE \*/(.*?)/\* END SANDBOX FULFILLMENT UPGRADE \*/~s', $source, $match)) {
        throw new RuntimeException('The reviewed Xsolla constraint upgrade is unavailable.');
    }
    $upgrade = $match[1];
    if ($prefix !== '') $upgrade = preg_replace('/\b(?:WEBENGINE_|ZendaWeb_)XSOLLA_ORDERS\b/', $prefix.'ZendaWeb_XSOLLA_ORDERS', $upgrade);
    $sql = "SET XACT_ABORT ON;\nSET ANSI_NULLS ON;\nSET QUOTED_IDENTIFIER ON;\nSET ANSI_PADDING ON;\nSET ANSI_WARNINGS ON;\nSET CONCAT_NULL_YIELDS_NULL ON;\nSET ARITHABORT ON;\nSET NUMERIC_ROUNDABORT OFF;\nBEGIN TRY\n    BEGIN TRANSACTION;\n".$upgrade."\n    COMMIT TRANSACTION;\nEND TRY\nBEGIN CATCH\n    IF XACT_STATE() <> 0 ROLLBACK TRANSACTION;\n    THROW;\nEND CATCH;\n";
    if (!in_array('--apply', $arguments, true)) {
        echo "-- Dry run: no database connection or mutation. Only the known Xsolla fulfillment check is upgraded.\n";
        echo $sql;
        exit(0);
    }

    require_once $root.'/includes/backend/bootstrap.php';
    $db = backend()->connections()->get('MuOnline');
    if ($db->db->inTransaction()) throw new RuntimeException('The constraint upgrade requires its own transaction.');
    $db->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->db->exec($sql);
    echo "Xsolla sandbox fulfillment check upgraded. Existing rewards, orders and payment settings are unchanged.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Xsolla sandbox schema upgrade failed. Review the fulfillment check and deployment procedure.\n");
    exit(1);
}
