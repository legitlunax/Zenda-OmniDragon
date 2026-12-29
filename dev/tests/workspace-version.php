<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// VERSION parsing and rejected refresh only: no installed configuration, store, keys or manifest writes.
require dirname(__DIR__, 3).'/src/bootstrap.php';

use ZendaMU\Owner\Manifest;

$versionFixture = tempnam(sys_get_temp_dir(), 'zm-version-');
if ($versionFixture === false) throw new RuntimeException('Cannot create version fixture.');
$versionChecks = 0;
try {
    foreach (['2026.10-commercial.8', "2026.10-commercial.9\r\n", '1', '2'.str_repeat('x', 63)] as $value) {
        file_put_contents($versionFixture, $value);
        if (Manifest::releaseVersion($versionFixture) !== trim($value)) throw new RuntimeException('Valid release version was rejected.');
        $versionChecks++;
    }
    foreach (['', 'release.1', '1/other', "1\n2", '1 other', '1'.str_repeat('x', 64), '1'.str_repeat(' ', 128)] as $value) {
        file_put_contents($versionFixture, $value);
        $rejected = false;
        try { Manifest::releaseVersion($versionFixture); } catch (RuntimeException $error) { $rejected = true; }
        if (!$rejected) throw new RuntimeException('Invalid release version was accepted.');
        $versionChecks++;
    }
    unlink($versionFixture);
    $rejected = false;
    try { Manifest::releaseVersion($versionFixture); } catch (RuntimeException $error) { $rejected = true; }
    if (!$rejected) throw new RuntimeException('Missing release version used a fallback.');
    $versionChecks++;

    $manifestPath = ZendaMU\Owner\ROOT.'/manifest.json';
    $manifestHash = hash_file('sha256', $manifestPath);
    $buildLock = fopen(ZendaMU\Owner\ROOT.'/build.lock', 'c');
    if (!$buildLock) throw new RuntimeException('Cannot open the release lock fixture.');
    try {
        if (!flock($buildLock, LOCK_EX|LOCK_NB)) throw new RuntimeException('A real build or release is running; stop before testing this fixture.');
        $rejected = false;
        try { Manifest::create(); } catch (RuntimeException $error) {
            $rejected = $error->getMessage() === 'Another build or release is running.';
        }
        if (!$rejected) throw new RuntimeException('Manifest refresh did not reject the busy build lock first.');
        $versionChecks++;
        if (!hash_equals($manifestHash, hash_file('sha256', $manifestPath))) throw new RuntimeException('Rejected refresh changed the frozen manifest.');
        $versionChecks++;
    } finally {
        flock($buildLock, LOCK_UN);
        fclose($buildLock);
    }
    echo 'PASS: '.$versionChecks.' release version/lock checks.'."\n";
} finally {
    if (is_file($versionFixture)) unlink($versionFixture);
}
