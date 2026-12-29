<?php
declare(strict_types=1);
/**
 * The typed Omniversal SDK entry point must exist at runtime.
 *
 * Six production call sites use the documented `omniversalSdk()` idiom. The
 * helper was never defined next to `backend()`, so the Commerce administration
 * workspace and the "import the commerce contract into draft" action both
 * failed with an undefined function, and every commerce surface stayed closed.
 *
 * This fixture boots the backend the way the site does, in a child process,
 * and proves that the helper exists, resolves through the kernel, and hands
 * back the one SDK the kernel published. The kernel is lazy: nothing here
 * opens a connection, writes a setting or activates anything.
 *
 * The source-level half of the same invariant lives in the CommerceCore suite
 * `SdkEntryPointOwnershipTest`, so the portable baseline covers it too.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    if (!$ok) { $failures[] = $label; return; }
    ++$checks;
};

$script = <<<'PHP'
$kernel = require getenv('OMNI_ROOT') . '/includes/backend/bootstrap.php';
echo json_encode([
    'defined' => function_exists('omniversalSdk'),
    'one_authority' => function_exists('omniversalSdk') && omniversalSdk() === $kernel->omniversalSdk(),
    'commerce' => function_exists('omniversalSdk')
        && omniversalSdk()->itemCommerce() instanceof \WebEngine\Backend\Omniversal\ItemCommerceInterface,
    'same_runtime' => function_exists('omniversalSdk')
        && omniversalSdk()->itemCommerce() === $kernel->services()->get('omniversal.item-commerce-runtime'),
]);
PHP;

$process = proc_open(
    [PHP_BINARY, '-r', $script],
    [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    $root,
    ['OMNI_ROOT' => $root],
    ['bypass_shell' => true]
);
if (!is_resource($process)) {
    $failures[] = 'The runtime entry point check could not start';
} else {
    $output = (string)stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $errors = (string)stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $result = json_decode(trim($output), true);
    if (!is_array($result)) {
        // The setup maintenance lock answers with a page instead of booting.
        $check(is_file($root . '/includes/config/setup-maintenance.lock'),
            'The runtime entry point check produced no result: ' . trim(substr($errors, 0, 200)));
    } else {
        $check(($result['defined'] ?? false) === true, 'The SDK entry point exists at runtime');
        $check(($result['one_authority'] ?? false) === true,
            'The SDK entry point hands back the one SDK the kernel published');
        $check(($result['commerce'] ?? false) === true,
            'The SDK entry point reaches the commerce runtime');
        $check(($result['same_runtime'] ?? false) === true,
            'The SDK entry point and the kernel share one commerce runtime');
    }
}

if ($failures !== []) {
    fwrite(STDERR, 'FAIL: ' . count($failures) . ' SDK entry point checks failed.' . PHP_EOL);
    foreach ($failures as $failure) fwrite(STDERR, '  - ' . $failure . PHP_EOL);
    exit(1);
}
echo 'PASS: ' . $checks . ' SDK entry point runtime checks. Kernel booted read-only; no connection, write or activation.';
echo PHP_EOL;
