<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Commerce Core no longer configures commerce by itself.
 *
 * The Commerce administration setup actions used to detect, migrate, validate
 * and activate a commerce configuration on their own. The universal draft owns
 * that work now, so those actions have to refuse and say where the work
 * happens instead of leaving a half-configured deployment behind.
 *
 * This fixture replaces the retired easy-setup fixture: it proves the refusal
 * and the guidance, not a setup that must never run again. Synthetic only: no
 * database, no HTTP, no activation and no installed configuration.
 */
require dirname(__DIR__, 2).'/includes/backend/autoload.php';

use WebEngine\Backend\Commerce\Admin\Workspace;

$checks = 0;
$failures = [];
$check = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    if (!$ok) { $failures[] = $label; return; }
    ++$checks;
};

$core = new class {
    public function settings(): array { return []; }
    public function autoDetect(): array { throw new LogicException('The retired setup must not detect anything.'); }
};

// The core is never asked for anything: every action below refuses first.
$workspace = new Workspace($core);
foreach (['easy_setup', 'save_settings', 'preset', 'sync_server_mode'] as $action) {
    $refusal = '';
    try {
        $workspace->dispatch(['commerce_action' => $action], [], 'FixtureOwner', '127.0.0.1');
    } catch (\DomainException $error) {
        $refusal = $error->getMessage();
    }
    $check($refusal !== '', 'The ' . $action . ' action refuses instead of configuring commerce by itself.');
    $check(stripos($refusal, 'universal draft') !== false,
        'The ' . $action . ' refusal names the draft that owns the work.');
    $check(stripos($refusal, 'Server Modes') !== false,
        'The ' . $action . ' refusal names where the work happens.');
    $check(stripos($refusal, 'no longer configures commerce by itself') !== false,
        'The ' . $action . ' refusal states that Commerce Core does not configure commerce.');
}

if ($failures !== []) {
    fwrite(STDERR, 'FAIL: ' . count($failures) . ' commerce setup retirement checks failed.' . PHP_EOL);
    foreach ($failures as $failure) fwrite(STDERR, '  - ' . $failure . PHP_EOL);
    exit(1);
}
echo 'PASS: ' . $checks . ' commerce setup retirement checks. The draft owns the setup; no database, HTTP or activation.' . PHP_EOL;
