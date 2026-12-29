<?php
declare(strict_types=1);

/**
 * The bounded browser suite, as an offline release gate.
 *
 * The suite needs Node, the Playwright runner and one Chromium build. A machine
 * that has none of them is not a failing machine: the gate reports that the
 * browser evidence was not collected and exits successfully, so the release
 * gate never blocks on a browser that was never installed. A machine that has
 * them runs the suite, and its failures are failures.
 *
 * The suite never touches the installed site: it serves a page that was
 * rendered offline from the platform's own source.
 */
$root = dirname(__DIR__, 3);

$runner = is_file($root . '/node_modules/@playwright/test/package.json')
    ? (is_file($root . '/node_modules/.bin/playwright.cmd') ? $root . '/node_modules/.bin/playwright.cmd' : $root . '/node_modules/.bin/playwright')
    : null;
if ($runner === null) {
    echo 'SKIP: bounded browser evidence not collected. Playwright is not installed (run: npm install && npx playwright install chromium).' . PHP_EOL;
    exit(0);
}

$browserCache = getenv('LOCALAPPDATA') !== false && getenv('LOCALAPPDATA') !== ''
    ? getenv('LOCALAPPDATA') . '/ms-playwright'
    : (getenv('HOME') ?: sys_get_temp_dir()) . '/.cache/ms-playwright';
if (!is_dir($browserCache) || count(glob($browserCache . '/*chromium*') ?: []) === 0) {
    echo 'SKIP: bounded browser evidence not collected. No Chromium build is installed (run: npx playwright install chromium).' . PHP_EOL;
    exit(0);
}

$command = escapeshellarg($runner) . ' test --reporter=list';
$descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$process = proc_open($command, $descriptors, $pipes, $root);
if (!is_resource($process)) {
    fwrite(STDERR, "FAIL: the bounded browser suite could not start.\n");
    exit(1);
}
$output = (string)stream_get_contents($pipes[1]);
$errors = (string)stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$status = proc_close($process);
echo trim($output) . PHP_EOL;
if (trim($errors) !== '') echo trim($errors) . PHP_EOL;
if ($status !== 0) {
    fwrite(STDERR, 'FAIL: the bounded browser suite failed.' . PHP_EOL);
    exit($status);
}
echo 'PASS: bounded browser evidence. The rendered page, in a real browser, without the installed site.' . PHP_EOL;
