<?php
declare(strict_types=1);
/**
 * The commerce readiness checklist of the installed deployment.
 *
 * Read-only: it reads the installed configuration and the published
 * measurement, and it writes nothing, connects to nothing and activates
 * nothing. It is the same list the OmniDragon SDK page renders, printed where
 * an engineer can read it.
 *
 * Usage: php dev/tools/commerce-readiness-report.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Omniversal\Commerce\CommerceReadiness;

$configuration = new Repository($root . '/includes/config');
$registry = null;
$cacheFile = $root . '/includes/cache/universal-schema.cache.json';
if (is_file($cacheFile)) {
    $cache = json_decode((string)file_get_contents($cacheFile), true);
    if (is_array($cache) && is_array($cache['capabilities'] ?? null)) {
        // The measurement is only evidence when it was produced under the
        // contract in force. A measurement of another authority is not served,
        // and this report says so instead of comparing against it.
        $authority = (string)($cache['authority'] ?? '');
        if ($authority === AutoDraftRuntime::cacheAuthority($configuration)) {
            $registry = new CapabilityRegistry($cache['capabilities']);
        } else {
            fwrite(STDERR, "The published measurement belongs to another authority ('" . $authority . "'), so no container is compared against it.\n");
        }
    }
}

$checklist = new CommerceReadiness($configuration, $registry);
$rows = $checklist->inspect();
$summary = $checklist->summary();
$labels = [CommerceReadiness::READY => 'READY', CommerceReadiness::NEEDED => 'NEEDED', CommerceReadiness::REVIEW => 'REVIEW'];
foreach ($rows as $row) {
    printf("%-6s %-24s %s\n", $labels[$row['state']] ?? strtoupper($row['state']), $row['label'], $row['detail']);
    if (($row['action'] ?? '') !== '') {
        printf("       %-24s -> %s\n", '', $row['action']);
    }
}
printf("\n%d lines: %d ready, %d need the operator, %d to review. Configuration and measurement only: no database, no write.\n",
    $summary['total'], $summary['ready'], $summary['needed'], $summary['review']);
