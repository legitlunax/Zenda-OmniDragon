<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/includes/backend/autoload.php';

use WebEngine\Backend\Integrity\CanonicalContent;

/**
 * Content identity belongs to the reviewed source, not to the checkout that
 * produced it. A CRLF checkout and an LF checkout must satisfy the same
 * reviewed baselines, and a genuine content change must still fail them.
 *
 * This fixture reviews the two pinned content families in the repository: the
 * rendered ranking ticker markup and the Commerce Core migration checksums.
 */
$checks = 0;
function contentIdentityCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}

// The canonical form folds CRLF and lone CR to LF and leaves LF untouched.
$lf = "alpha\nbeta\ngamma";
$crlf = "alpha\r\nbeta\r\ngamma";
$cr = "alpha\rbeta\rgamma";
contentIdentityCheck(CanonicalContent::canonicalize($lf) === $lf, 'LF content is already canonical.');
contentIdentityCheck(CanonicalContent::canonicalize($crlf) === $lf, 'CRLF content folds to the LF form.');
contentIdentityCheck(CanonicalContent::canonicalize($cr) === $lf, 'Lone CR content folds to the LF form.');

// Every line-ending convention of one content shares a single digest.
contentIdentityCheck(CanonicalContent::digest($lf) === CanonicalContent::digest($crlf), 'CRLF and LF content share one digest.');
contentIdentityCheck(CanonicalContent::digest($lf) === CanonicalContent::digest($cr), 'Lone CR and LF content share one digest.');
// A real content change still changes the digest; canonicalisation weakens nothing.
contentIdentityCheck(CanonicalContent::digest($lf) !== CanonicalContent::digest("alpha\nbeta\nGAMMA"), 'A changed value still changes the digest.');
contentIdentityCheck(CanonicalContent::digest($lf) !== CanonicalContent::digest("alpha\nbeta\ngamma\n"), 'An added line still changes the digest.');
contentIdentityCheck(CanonicalContent::digest($lf) !== CanonicalContent::digest("alpha\nbeta\ngamm"), 'A removed character still changes the digest.');

// A digest recorded under any convention is recognised for the same source.
contentIdentityCheck(CanonicalContent::matchesRecordedDigest($crlf, CanonicalContent::digest($lf)), 'A digest recorded from an LF copy is recognised for a CRLF source.');
contentIdentityCheck(CanonicalContent::matchesRecordedDigest($lf, hash('sha256', $crlf)), 'A digest recorded from a CRLF copy is recognised for an LF source.');
contentIdentityCheck(!CanonicalContent::matchesRecordedDigest($lf, str_repeat('a', 64)), 'An unrelated recorded digest is not accepted.');

// A file is read through the same rule; a missing file is never a pass.
$ownedRoot = sys_get_temp_dir().'/omnidragon-content-identity-'.bin2hex(random_bytes(6));
if (!mkdir($ownedRoot, 0700, true)) throw new RuntimeException('Could not create the owned content identity fixture.');
try {
    file_put_contents($ownedRoot.'/lf.txt', $lf);
    file_put_contents($ownedRoot.'/crlf.txt', $crlf);
    contentIdentityCheck(CanonicalContent::fileDigest($ownedRoot.'/lf.txt') === CanonicalContent::fileDigest($ownedRoot.'/crlf.txt'), 'Two checkouts of one file share one digest.');
    contentIdentityCheck(CanonicalContent::fileDigest($ownedRoot.'/missing.txt') === null, 'A missing file has no digest.');
    file_put_contents($ownedRoot.'/other.txt', "alpha\nbeta\nGAMMA");
    contentIdentityCheck(CanonicalContent::fileDigest($ownedRoot.'/other.txt') !== CanonicalContent::fileDigest($ownedRoot.'/lf.txt'), 'A changed file no longer matches the reviewed digest.');
} finally {
    foreach (glob($ownedRoot.'/*') ?: [] as $ownedFile) unlink($ownedFile);
    if (is_dir($ownedRoot)) rmdir($ownedRoot);
}

// The reviewed Commerce Core migration checksums hold for both conventions.
$migrationDirectory = dirname(__DIR__, 2).'/includes/backend/src/Database/Universal/Commerce/Migrations';
foreach (['001_core.sql' => '37a1757238a1b5d28c64ea4f578d2727ef8f3c4ff22b165c710e38963b063370',
    '002_item_market.sql' => '3731c48169a80808fea93753f46dacbe130cc8d599c0c9697fb7776e70f19977'] as $file => $expected) {
    $raw = (string)file_get_contents($migrationDirectory.'/'.$file);
    contentIdentityCheck(CanonicalContent::digest($raw) === $expected, 'The reviewed migration checksum holds for this checkout copy: '.$file);
    contentIdentityCheck(CanonicalContent::digest(str_replace("\r\n", "\n", $raw)) === $expected, 'The reviewed migration checksum holds for an LF copy: '.$file);
    contentIdentityCheck(CanonicalContent::digest(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $raw))) === $expected, 'The reviewed migration checksum holds for a CRLF copy: '.$file);
}

// The reviewed ranking ticker markup holds for both conventions of the template.
define('access', 'index');
define('__BASE_URL__', 'https://fixture.invalid/');
$_SESSION = ['language_display' => 'en'];
$tickerLeaders = [['title' => 'Levels', 'slug' => 'levels', 'name' => 'Leader', 'fame' => false, 'guild' => false],
    ['title' => 'Levels', 'slug' => 'hall-of-fame', 'name' => 'Leader', 'fame' => true, 'guild' => false],
    ['title' => 'Hall of Honor', 'slug' => 'hall-of-honor', 'name' => "Honor<One> \xc2\xb7 OtherCharacter",
        'guild' => false, 'fame' => false, 'honor' => true]];
$tickerTemplate = dirname(__DIR__, 2).'/templates/default/inc/ranking-ticker.php';
$tickerSource = (string)file_get_contents($tickerTemplate);
$renderTicker = static function (string $source): string {
    $path = sys_get_temp_dir().'/omnidragon-ticker-'.bin2hex(random_bytes(6)).'.php';
    if (file_put_contents($path, $source) === false) throw new RuntimeException('Could not write the owned ticker fixture.');
    $tickerLeaders = $GLOBALS['contentIdentityTickerLeaders'];
    ob_start();
    try { require $path; return ob_get_clean(); }
    finally { unlink($path); }
};
$GLOBALS['contentIdentityTickerLeaders'] = $tickerLeaders;
$tickerBaseline = '2e22e20fa516df0079a9e4a744c420c0a21518641ea6ffbc54ecd16bf9b5d15e';
contentIdentityCheck(CanonicalContent::digest($renderTicker($tickerSource)) === $tickerBaseline, 'The reviewed ticker markup holds for this checkout copy of the template.');
contentIdentityCheck(CanonicalContent::digest($renderTicker(str_replace("\r\n", "\n", $tickerSource))) === $tickerBaseline, 'The reviewed ticker markup holds for an LF copy of the template.');
contentIdentityCheck(CanonicalContent::digest($renderTicker(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $tickerSource)))) === $tickerBaseline, 'The reviewed ticker markup holds for a CRLF copy of the template.');
unset($GLOBALS['contentIdentityTickerLeaders']);

echo "PASS: $checks content identity contracts. Canonical LF/CRLF equivalence and reviewed baselines only; no installed configuration, connection or provider used.\n";
