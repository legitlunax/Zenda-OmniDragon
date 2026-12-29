<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * The persisted approvals of a Commerce Core deployment.
 *
 * The tool is driven over a synthetic deployment and a synthetic root, so the
 * fixture never reads the installed settings and never depends on what this
 * machine happens to have. It reads no database and writes nothing outside
 * its own temporary directory.
 */
$root = dirname(__DIR__, 2);
$checks = 0;
function approvalCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

/** @return array{code:int,out:string,err:string} */
function approvalRun(array $arguments): array {
    global $root;
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open(
        array_merge([PHP_BINARY, $root . '/dev/tools/commerce-approvals.php'], $arguments),
        $descriptors,
        $pipes,
        $root
    );
    if (!is_resource($process)) throw new RuntimeException('The approvals tool did not start.');
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['code' => proc_close($process), 'out' => $out, 'err' => $err];
}

$owned = sys_get_temp_dir() . '/commerce-approvals-' . bin2hex(random_bytes(6));
if (!mkdir($owned . '/includes/config', 0700, true)) throw new RuntimeException('Could not create the owned fixture root.');

try {
    mkdir($owned . '/includes/commerce-core/Resources', 0700, true);
    file_put_contents($owned . '/includes/commerce-core/Resources/serial-allocators-dynamic.php', '<?php throw new LogicException("Inert fixture must not execute.");');
    // A deployment that approved its format, states a thin note, and has the
    // unsafe serial override on.
    $settings = [
        'profile' => 'muemu', 'enabled' => true, 'format_verified' => true,
        'allow_unreviewed_serial_allocator' => true,
        'format_evidence' => 'A tested vendor layout.',
        'item_bytes' => 16, 'codec' => 'muemu-16',
    ];
    file_put_contents($owned . '/includes/config/commerce-core.json', json_encode($settings, JSON_THROW_ON_ERROR));

    $run = approvalRun(['--root=' . $owned, '--settings=' . $owned . '/includes/config/commerce-core.json', '--json']);
    approvalCheck($run['code'] === 0, 'The approvals tool reports a deployment.');
    $review = json_decode($run['out'], true);
    approvalCheck(is_array($review), 'The approvals tool reports in JSON when it is asked to.');

    $conditions = [];
    foreach ($review['conditions'] as $condition) $conditions[$condition['id']] = $condition;
    approvalCheck(isset($conditions['schema.diagnostic']) && $conditions['schema.diagnostic']['state'] === null,
        'The live schema condition is reported as unknown, because the tool measures no database.');
    approvalCheck(($conditions['schema.diagnostic']['source'] ?? '') === 'live fact',
        'The live schema condition is reported as a live fact.');
    approvalCheck(($conditions['format.verified']['state'] ?? null) === true,
        'The operator format approval is reported as satisfied.');
    approvalCheck(($conditions['format.verified']['source'] ?? '') === 'operator attestation',
        'The operator format approval is reported as an attestation and not as a fact.');
    approvalCheck(($conditions['format.writer']['state'] ?? null) === true,
        'The emulator preset gives this deployment a writer.');

    approvalCheck(($review['verdict']['no_persisted_approval_authorises_a_write_alone'] ?? false) === true,
        'The review states that no persisted approval authorises a write on its own.');
    approvalCheck(strpos((string)($review['verdict']['serial_requires'] ?? ''), 'unsafe override') !== false,
        'The unsafe serial override is named when it is on.');
    approvalCheck((int)($review['verdict']['reviewed_contracts'] ?? 0) >= 1,
        'The review counts the reviewed allocator contracts that ship with the code.');

    $surfaces = [];
    foreach ($review['approvals'] as $approval) $surfaces[$approval['surface']] = $approval;
    approvalCheck(($surfaces['settings.format_evidence']['grants'] ?? '') === 'nothing',
        'The format evidence note grants nothing.');
    approvalCheck(($surfaces['settings.format_evidence']['kind'] ?? '') === 'operator note',
        'The format evidence note is reported as a note.');
    approvalCheck((int)($review['verdict']['evidence_length'] ?? 0) === mb_strlen('A tested vendor layout.'),
        'The review reports the length of the note the operator wrote.');

    $inert = [];
    foreach ($review['inert_records'] as $record) $inert[$record['surface']] = $record;
    approvalCheck(isset($inert['Resources/serial-allocators-dynamic.php']),
        'The historical generated registry is reported.');
    approvalCheck(($inert['Resources/serial-allocators-dynamic.php']['grants'] ?? '') === 'nothing',
        'The historical generated registry grants nothing.');
    approvalCheck($inert['Resources/serial-allocators-dynamic.php']['entries'] === null,
        'Generated PHP is not executed to count entries.');
    approvalCheck(!isset($inert['includes/config/server-mode-profiles.json']),
        'A deployment with no profile record reports none.');

    // A deployment that approved nothing says so, and still claims nothing.
    file_put_contents($owned . '/includes/config/unverified.json', json_encode([
        'profile' => 'muemu', 'enabled' => true, 'format_verified' => false,
        'format_evidence' => '', 'item_bytes' => 16, 'codec' => 'muemu-16',
    ], JSON_THROW_ON_ERROR));
    $unverified = approvalRun(['--root=' . $owned, '--settings=' . $owned . '/includes/config/unverified.json', '--json']);
    approvalCheck($unverified['code'] === 0, 'A deployment without a format approval is still reviewed.');
    $unverifiedReview = json_decode($unverified['out'], true);
    $unverifiedConditions = [];
    foreach ($unverifiedReview['conditions'] as $condition) $unverifiedConditions[$condition['id']] = $condition;
    approvalCheck(($unverifiedConditions['format.verified']['state'] ?? null) === false,
        'A deployment without a format approval fails the format condition.');
    approvalCheck(($unverifiedReview['verdict']['no_persisted_approval_authorises_a_write_alone'] ?? false) === true,
        'A deployment without a format approval still grants no write on its own.');
    approvalCheck(strpos((string)($unverifiedReview['verdict']['serial_requires'] ?? ''), 'unsafe override') === false,
        'A deployment without the unsafe override is told it needs a reviewed contract.');

    // The human rendering says the same thing, and says it measured nothing.
    $text = approvalRun(['--root=' . $owned, '--settings=' . $owned . '/includes/config/commerce-core.json']);
    approvalCheck($text['code'] === 0, 'The approvals tool renders for a reader.');
    approvalCheck(strpos($text['out'], 'No persisted approval authorises a write on its own') !== false,
        'The reader rendering states the verdict.');
    approvalCheck(strpos($text['out'], 'measured no database') !== false,
        'The reader rendering says it measured no database.');
    approvalCheck(strpos($text['out'], 'serial-allocators-dynamic.php') !== false,
        'The reader rendering names the record that grants nothing.');

    // A deployment with no settings file is told where to look, not given a
    // verdict about nothing.
    $missing = approvalRun(['--root=' . $owned, '--settings=' . $owned . '/includes/config/absent.json']);
    approvalCheck($missing['code'] === 1, 'A missing settings file is a failure, not a clean review.');
    approvalCheck(strpos($missing['err'], 'settings file is not present') !== false,
        'A missing settings file is named in the failure.');

    $help = approvalRun(['--help']);
    approvalCheck($help['code'] === 0 && strpos($help['out'], 'Usage:') === 0,
        'The approvals tool explains itself.');
} finally {
    @unlink($owned . '/includes/commerce-core/Resources/serial-allocators-dynamic.php');
    @rmdir($owned . '/includes/commerce-core/Resources');
    @rmdir($owned . '/includes/commerce-core');
    foreach (glob($owned . '/includes/config/*') ?: [] as $file) @unlink($file);
    @rmdir($owned . '/includes/config');
    @rmdir($owned . '/includes');
    @rmdir($owned);
}

echo "PASS: {$checks} persisted approval review checks. Synthetic deployment; no database, writes or installed settings.\n";
