<?php
declare(strict_types=1);

/**
 * CommerceCore Gallery Asset Service Discovery & Resolution Tests.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use ZendaMod\CommerceCore\Admin\GalleryAssetService;

$checks = 0;
function testGalleryCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    ++$checks;
}

// 1. Verify candidate directories discovery
$referenceDir = is_dir('C:/xampp/_references/ZendaMod/license/private/commercial/website/dev/WebShop Reference')
    ? 'C:/xampp/_references/ZendaMod/license/private/commercial/website/dev/WebShop Reference'
    : $root . '/dev/WebShop Reference';

$gal = new GalleryAssetService(
    $referenceDir,
    $root . '/includes/cache/commerce-media',
    $root . '/templates/default/img/items'
);

$dirs = $gal->candidateReferenceDirs();
testGalleryCheck(!empty($dirs), 'Candidate reference directories are discovered.');

// 2. Verify resolution of reference item
$relPath = 'DmN Webshop 1.6 - Version gratis - Soporte para 32 bits/templates/def_images/item_images/14/1.gif';
$resolved = $gal->resolvePath($relPath);
testGalleryCheck($resolved !== null, 'Gallery asset resolves from website runtime path.');
testGalleryCheck(is_file($resolved), 'Resolved gallery asset exists on disk.');

// 3. Verify directory traversal rejection
testGalleryCheck($gal->resolvePath('../../../../includes/webengine.php') === null, 'Directory traversal path is rejected.');
testGalleryCheck($gal->resolvePath('..\\..\\..\\..\\includes\\webengine.php') === null, 'Backslash directory traversal is rejected.');

// 4. Verify nonexistent asset returns null
testGalleryCheck($gal->resolvePath('nonexistent_collection/nonexistent_image_123.gif') === null, 'Nonexistent asset returns null.');

echo "PASS: {$checks} CommerceCore gallery asset resolution checks passed.\n";

