<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/includes/backend/autoload.php';
use WebEngine\Backend\Commerce\Domain\Webshop\LegacyCatalogAdoption;

// Parsing/help never boot installed configuration or open a connection.
$options = getopt('', ['inventory', 'apply:', 'actor:', 'resolutions:', 'maintenance-confirmed', 'help']);
if (isset($options['help']) || (!isset($options['inventory']) && !isset($options['apply']))) {
    echo "Usage: php dev/tools/webshop-catalog-adoption.php --inventory\n";
    echo "Apply only during maintenance: --apply=REVIEWED_SHA256 --actor=ADMIN --maintenance-confirmed [--resolutions=FILE.json]\n";
    echo "Resolution JSON maps product:LEGACY_ID or package:LEGACY_ID to reviewed target IDs, or {target_id:N,listing_id:M} to KEEP an existing listing unchanged.\n";
    exit(isset($options['help']) ? 0 : 1);
}
try {
    if (isset($options['apply']) && (!isset($options['maintenance-confirmed']) || empty($options['actor']))) {
        throw new DomainException('Stop all checkout/catalog writers and provide --maintenance-confirmed and --actor.');
    }
    $resolutions = [];
    if (isset($options['resolutions'])) {
        $resolutions = json_decode((string)file_get_contents($options['resolutions']), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($resolutions)) throw new DomainException('Resolutions must be a JSON object.');
    }
    $kernel = require dirname(__DIR__, 2) . '/includes/backend/bootstrap.php';
    $core = $kernel->services()->get('commerce.core');
    $adoption = new LegacyCatalogAdoption($core->connection(), $core->schema());
    $result = isset($options['apply'])
        ? $adoption->apply((string)$options['apply'], $resolutions, (string)$options['actor'], '127.0.0.1')
        : $adoption->inventory();
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}