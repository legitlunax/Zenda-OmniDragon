<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Every guarded commerce form carries the marker the guard asks for.
 *
 * The commerce mutation guard refuses a submission that does not carry the
 * completeness marker, and it says so with "The form is incomplete. Reload
 * this page before submitting." That sentence is a poor way to learn that a
 * button was never wired to its form: the operator sees a broken button and
 * no clue. The guard is right to ask - it proves the form was rendered in
 * full before it was submitted - so the forms have to answer it.
 *
 * This fixture scans the administration forms and proves that every form that
 * posts a guarded action carries the marker, and that the guard really does
 * refuse without it and accept with it. Static and behavioural only: no
 * database, no HTTP, no activation and no installed configuration.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Commerce\Security\Guard;

$checks = 0;
function formCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

// The forms that post a guarded action. A directory guards every form it
// renders; a file guards the actions it names.
$guarded = [
    $root . '/admincp/modules/commerce_core' => null,
    $root . '/admincp/modules/commerce_core.php' => null,
    $root . '/admincp/inc/autodraft.php' => ['commerce_prepare', 'commerce_setup', 'commerce_serial', 'commerce_review'],
    $root . '/admincp/modules/backend.php' => ['commerce_diagnose'],
    $root . '/admincp/inc/omnidragon.php' => ['commerce_mode'],
];

$files = [];
foreach ($guarded as $path => $actions) {
    if (is_dir($path)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'php') $files[$file->getPathname()] = null;
        }
        continue;
    }
    if (is_file($path)) $files[$path] = $actions;
}
formCheck(count($files) > 0, 'The guarded administration forms were found.');

foreach ($files as $file => $actions) {
    $source = (string)file_get_contents($file);
    $chunks = preg_split('/<form\b/i', $source);
    array_shift($chunks);
    foreach ($chunks as $chunk) {
        if (stripos($chunk, 'method="post"') === false && stripos($chunk, "method='post'") === false) continue;
        $chunk = substr($chunk, 0, 12000);
        $posts = null;
        if ($actions === null) {
            $posts = true;
        } else {
            foreach ($actions as $action) {
                if (strpos($chunk, 'value="' . $action . '"') !== false || strpos($chunk, "value='" . $action . "'") !== false) {
                    $posts = true;
                    break;
                }
            }
        }
        if ($posts !== true) continue;
        formCheck(strpos($chunk, 'commerce_complete') !== false,
            'The guarded form in ' . str_replace($root . '/', '', $file) . ' carries the completeness marker.');
    }
}

// The guard refuses without the marker and accepts with it.
$now = time();
$session = [
    'username' => 'Owner',
    'userid' => 1,
    'valid' => true,
    'csrf_token' => str_repeat('a', 64),
    'admincp_verified_at' => $now,
    'admincp_verified_user' => 'Owner',
];
$administrators = ['Owner' => 100, 'Moderator' => 1];
$server = ['REQUEST_METHOD' => 'POST'];
$refused = '';
try {
    Guard::mutation($administrators, $session, $server, ['csrf_token' => $session['csrf_token']], $now);
} catch (\DomainException $error) {
    $refused = $error->getMessage();
}
formCheck(strpos($refused, 'The form is incomplete') !== false,
    'The commerce mutation guard refuses a submission without the completeness marker.');

$accepted = false;
try {
    Guard::mutation($administrators, $session, $server, ['csrf_token' => $session['csrf_token'], 'commerce_complete' => '1'], $now);
    $accepted = true;
} catch (\DomainException $error) {
    $accepted = false;
}
formCheck($accepted, 'The commerce mutation guard accepts a submission that carries the marker.');

echo 'PASS: ' . $checks . " guarded commerce form checks. Static and behavioural only; no database, HTTP, activation or installed configuration.\n";
