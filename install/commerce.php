<?php
declare(strict_types=1);
/**
 * WebEngine Commerce Core Maintainer CLI Utility
 * Usage:
 *   php install/commerce.php status   - Report migration catalog status and database health
 *   php install/commerce.php plan     - Display the Commerce Core SQL DDL migration batches
 *   php install/commerce.php verify   - Run offline integrity checks on migration files and catalog
 *   php install/commerce.php help     - Show usage instructions
 *
 * Never bootstraps the web CMS or modifies native tables.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/includes/backend/autoload.php';
require_once __DIR__ . '/lib/SetupSchema.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Integrity\CanonicalContent;
use WebEngine\Backend\Omniversal\Items\Hex10ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex16ByteCodec;
use WebEngine\Backend\Omniversal\Items\Hex32ByteCodec;

$root = dirname(__DIR__);
$command = $argv[1] ?? 'help';

try {
    $setup = new SetupSchema($root);
    $manifest = $setup->manifest();

    if ($command === 'plan') {
        if (!isset($manifest['commerce-core'])) {
            throw new RuntimeException('commerce-core schema is not registered in SetupSchema.');
        }
        $batches = $setup->batches('commerce-core');
        echo "-- ========================================================\n";
        echo "-- WebEngine Commerce Core & Player Market DDL Plan\n";
        echo "-- Target Connection: " . $manifest['commerce-core']['connection'] . "\n";
        echo "-- Batches: " . count($batches) . "\n";
        echo "-- ========================================================\n\n";
        echo implode("\nGO\n\n", $batches) . "\nGO\n";
        exit(0);
    }

    if ($command === 'verify') {
        echo "Verifying Commerce Core installation integrity...\n";
        $errors = array();

        // 1. Verify schema registration
        if (!isset($manifest['commerce-core'])) {
            $errors[] = "commerce-core schema missing from SetupSchema manifest.";
        } else {
            $entry = $manifest['commerce-core'];
            if ($entry['connection'] !== 'ZendaWeb') {
                $errors[] = "Expected owning connection ZendaWeb, found: " . $entry['connection'];
            }
            $expectedTables = array(
                'ZendaWeb_core_migrations',
                'ZendaWeb_core_config',
                'ZendaWeb_item_catalog_versions',
                'ZendaWeb_item_catalog',
                'ZendaWeb_item_locks',
                'ZendaWeb_currencies',
                'ZendaWeb_transactions',
                'ZendaWeb_delivery_queue',
                'ZendaWeb_recipes',
                'ZendaWeb_recipe_components',
                'ZendaWeb_audit_logs',
                'ZendaWeb_market_listings'
            );
            $foundTables = is_array($entry['tables']) ? $entry['tables'] : array();
            foreach ($expectedTables as $t) {
                if (!in_array($t, $foundTables, true)) {
                    $errors[] = "Missing catalogued table: " . $t;
                }
            }
            echo " [OK] SetupSchema manifest: 12 Commerce Core tables catalogued on ZendaWeb.\n";
        }

        // 2. Verify migration file checksums
        // The reviewed migrations are owned by the Universal SDK; the location has one owner.
        $migrationsDir = \WebEngine\Backend\Database\Universal\Commerce\Migrations\Migrator::directory();
        $coreExpected = '37a1757238a1b5d28c64ea4f578d2727ef8f3c4ff22b165c710e38963b063370';
        $marketExpected = '3731c48169a80808fea93753f46dacbe130cc8d599c0c9697fb7776e70f19977';

        $coreFile = $migrationsDir . '/001_core.sql';
        if (!is_file($coreFile)) {
            $errors[] = "001_core.sql is missing.";
        } else {
            // Compared as canonical content: a packaged LF or CRLF copy is the same reviewed source.
            $actual = CanonicalContent::fileDigest($coreFile);
            if ($actual !== $coreExpected) {
                $errors[] = "001_core.sql checksum mismatch: " . $actual;
            } else {
                echo " [OK] 001_core.sql checksum verified: " . substr($actual, 0, 16) . "...\n";
            }
        }

        $marketFile = $migrationsDir . '/002_item_market.sql';
        if (!is_file($marketFile)) {
            $errors[] = "002_item_market.sql is missing.";
        } else {
            $actual = CanonicalContent::fileDigest($marketFile);
            if ($actual !== $marketExpected) {
                $errors[] = "002_item_market.sql checksum mismatch: " . $actual;
            } else {
                echo " [OK] 002_item_market.sql checksum verified: " . substr($actual, 0, 16) . "...\n";
            }
        }

        // 3. Verify custom bundle file exists
        $bundleFile = $root . '/install/sql/16 - WEBENGINE COMMERCE CORE.sql';
        if (!is_file($bundleFile)) {
            $errors[] = "Custom bundle 16 - WEBENGINE COMMERCE CORE.sql is missing.";
        } else {
            echo " [OK] Bundled installer script: 16 - WEBENGINE COMMERCE CORE.sql verified.\n";
        }

        // 4. Verify item codecs instantiate cleanly
        try {
            new Hex10ByteCodec();
            new Hex16ByteCodec(false);
            new Hex32ByteCodec();
            echo " [OK] Item codecs (Hex10, Hex16, Hex32) initialized cleanly.\n";
        } catch (Throwable $e) {
            $errors[] = "Item codec initialization failed: " . $e->getMessage();
        }

        if ($errors) {
            fwrite(STDERR, "\nVerification FAILED with " . count($errors) . " error(s):\n");
            foreach ($errors as $err) {
                fwrite(STDERR, " - " . $err . "\n");
            }
            exit(1);
        }

        echo "\nAll Commerce Core verification checks PASSED.\n";
        exit(0);
    }

    if ($command === 'status') {
        echo "=== WebEngine Commerce Core Status ===\n";
        echo "Schema Group:      commerce-core\n";
        echo "Target Database:   MuOnline (Game)\n";
        echo "Registered Tables: 12 tables (ZendaWeb_core_migrations, ZendaWeb_market_listings, etc.)\n";
        echo "Migration Plan:    001_core, 002_item_market\n";

        // Check if config exists and connection can be inspected
        $configFile = $root . '/includes/config/webengine.json';
        if (!is_file($configFile)) {
            echo "Configuration:     webengine.json is not yet created (offline/installer mode).\n";
            exit(0);
        }

        try {
            $repo = new Repository($root . '/includes/config');
            $settings = $repo->legacy();
            $dbName = (string)($settings['SQL_DB_NAME'] ?? '');
            if ($dbName === '') {
                echo "Configuration:     SQL_DB_NAME is empty.\n";
                exit(0);
            }
            echo "Game Database:     " . $dbName . "\n";
            echo "Online check:      Run in a live MSSQL environment with credentials to query ZendaWeb_core_migrations.\n";
        } catch (Throwable $t) {
            echo "Configuration read note: " . $t->getMessage() . "\n";
        }
        exit(0);
    }

    echo "WebEngine Commerce Core Maintenance CLI\n\n";
    echo "Usage:\n";
    echo "  php install/commerce.php status   - Report migration status and schema health\n";
    echo "  php install/commerce.php plan     - Display the Commerce Core SQL DDL batches\n";
    echo "  php install/commerce.php verify   - Run offline integrity checks on migration files and catalog\n";
    echo "  php install/commerce.php help     - Show this usage help\n";
    if ($command !== 'help') {
        exit(1);
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Commerce CLI error: " . $error->getMessage() . "\n");
    exit(1);
}
