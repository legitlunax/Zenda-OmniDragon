<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Brings item artwork back under the Commerce Core media budget.
 *
 *   php dev/tools/normalize-item-images.php --dry-run   report only (default)
 *   php dev/tools/normalize-item-images.php --apply      rewrite the artwork
 *
 * The public template directory is rewritten in place. Managed media files are
 * re-stored through the media service so their database alias stays valid.
 */

function normalizeItemImagesHelp(): void
{
    echo "Item image media budget\n\n";
    echo "  php dev/tools/normalize-item-images.php --dry-run\n";
    echo "  php dev/tools/normalize-item-images.php --apply\n\n";
    echo "--dry-run reports what would change without touching a file.\n";
    echo "--apply rewrites the artwork, keeps one file per item address and\n";
    echo "refreshes the media alias of every managed picture.\n";
}

$apply = false;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--apply' && !$apply) { $apply = true; continue; }
    if ($argument === '--dry-run' && !$apply) { continue; }
    if ($argument === '--help' || $argument === '-h') { normalizeItemImagesHelp(); exit(0); }
    fwrite(STDERR, "Unsupported or duplicate option. Use --help.\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
set_error_handler(static function (): bool { throw new RuntimeException('Item image maintenance is unavailable.'); });
try {
    $kernel = require $root . '/includes/backend/bootstrap.php';
    $core = $kernel->services()->get('commerce.core');
    if (!method_exists($core, 'itemImageMaintenance')) {
        throw new RuntimeException('This Commerce Core build does not expose the item image maintenance service.');
    }
    $maintenance = $core->itemImageMaintenance();
    $public = $maintenance->normalizePublicImages($apply);
    $managed = ['scanned' => 0, 'changed' => 0, 'bytes_before' => 0, 'bytes_after' => 0, 'details' => [], 'error' => null];
    try {
        $managed = $maintenance->normalizeManagedImages($apply);
    } catch (Throwable $error) {
        $managed['error'] = $error->getMessage();
    }
    $report = static function (string $label, array $rows): void {
        echo $label . ': ' . (int)$rows['scanned'] . ' scanned, ' . (int)$rows['changed'] . ' changed';
        if ((int)$rows['bytes_before'] > 0) {
            echo ', ' . number_format((int)$rows['bytes_before']) . 'B -> ' . number_format((int)$rows['bytes_after']) . 'B';
        }
        echo PHP_EOL;
        foreach ($rows['details'] as $detail) {
            echo '  ' . $detail['file'] . ': ' . $detail['from'] . ' -> ' . $detail['to'] . PHP_EOL;
        }
        if (!empty($rows['error'])) echo '  media store unavailable: ' . $rows['error'] . PHP_EOL;
    };
    $report('Public item images', $public);
    $report('Managed media', $managed);
    echo $apply ? 'Artwork was normalized.' : 'Dry run only. Repeat with --apply to rewrite the artwork.' . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Item image maintenance failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
} finally {
    restore_error_handler();
}
