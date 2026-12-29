<?php
declare(strict_types=1);
/**
 * Exported draft codec authority: an exported draft carries the reviewed
 * password format and the reviewed comparison decision, instead of keeping
 * the legacy comparison default.
 *
 * The runtime modes run in their own processes. PHP constants cannot be
 * redefined, so a legacy profile and an activated draft never share a
 * process, and the discovery registry can never veto the decision in either.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\Features;
use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Game\PublishedAuthority;
use WebEngine\Backend\Game\ServerModes;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

if ((string)($argv[1] ?? '') === 'boot') {
    $directory = (string)($argv[2] ?? '');
    $repository = new Repository($directory);
    $kernel = new \WebEngine\Backend\Kernel($root, $repository);
    $kernel->loadGameConfiguration();
    $legacy = $repository->legacy();
    $active = $repository->json('webengine')['game_autodraft']['active'] ?? null;
    $codec = is_array($active) ? PasswordCodec::fromDraft($active, $legacy) : PasswordCodec::fromConfig($legacy);
    echo json_encode([
        'authority' => PublishedAuthority::isDraft() ? 'draft' : 'legacy',
        'comparison' => Features::supports('case_sensitive_password', false),
        'mode' => $codec->mode(),
        'capabilities' => PublishedAuthority::capabilities(),
    ], JSON_THROW_ON_ERROR);
    exit;
}

$webengine = [];
require $root . '/includes/config/compatibility.php';
$registered = $webengine['file_compatibility'];

$settings = [
    'server_files' => 'kayito97k',
    'SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => '1433', 'SQL_DB_NAME' => 'FixtureGame',
    'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
    'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
    'SQL_PASSWORD_ENCRYPTION' => 'wzmd5', 'SQL_ENABLE_MD5' => true,
    'SQL_SHA256_SALT' => 'fixture-salt-material',
    'username_max_len' => 10, 'password_max_len' => 10,
];

$directory = sys_get_temp_dir() . '/omni-export-codec-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$boot = static function (array $stored) use ($directory, $root): array {
    $repository = new Repository($directory);
    $repository->save('webengine', $stored);
    $process = proc_open([PHP_BINARY, __FILE__, 'boot', $directory],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start the isolated export codec boot.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    if (proc_close($process) !== 0 || trim($errors) !== '') {
        throw new RuntimeException('FAIL: The isolated export codec boot failed: ' . $output . $errors);
    }
    return json_decode(trim($output), true, 64, JSON_THROW_ON_ERROR);
};

try {
    $repository = new Repository($directory);
    $repository->save('webengine', $settings);
    $modes = new ServerModes($root, $repository, $registered);

    // A profile that declares the comparison keeps it, and the export records
    // the reviewed format instead of leaving the decision to the legacy default.
    $kayito = $modes->exportAutoDraft('kayito97k');
    $check(($kayito['codec']['password']['mode'] ?? null) === 'wzmd5',
        'The export records the deployment password format.');
    $check(($kayito['codec']['password']['case_sensitive'] ?? null) === true,
        'The export records the reviewed comparison decision.');
    $check(($kayito['capabilities']['case_sensitive_password'] ?? null) === true,
        'The exported capabilities state the comparison decision.');
    $codecContract = AutoDraftRuntime::codecContract($kayito);
    $check($codecContract === ['declared' => true, 'mode' => 'wzmd5', 'case_sensitive' => true],
        'The exported contract declares its codec behavior.');
    $check(AutoDraftRuntime::effectiveCapabilities($kayito)['case_sensitive_password'] === true,
        'The published capabilities follow the exported codec.');
    $check(strpos((string)json_encode($kayito), 'fixture-salt-material') === false,
        'The salt never travels with the exported contract.');
    $check(PasswordCodec::fromDraft($kayito, $settings)->mode() === 'wzmd5',
        'The exported contract resolves against the deployment it was migrated from.');

    // A deployment that changed after the export is rejected instead of
    // silently comparing stored credentials with another format.
    $changed = $settings;
    $changed['SQL_PASSWORD_ENCRYPTION'] = 'phpmd5';
    $reject(static fn() => PasswordCodec::fromDraft($kayito, $changed),
        'A changed deployment password format is rejected by the exported contract.');

    // A profile that declares nothing keeps the legacy comparison default,
    // and the export states that decision instead of leaving it implicit.
    $xteam = $modes->exportAutoDraft('xteam');
    $check(($xteam['codec']['password']['mode'] ?? null) === 'wzmd5',
        'Every exported profile records the deployment password format.');
    $check(($xteam['codec']['password']['case_sensitive'] ?? null) === false,
        'An undeclared comparison decision exports as the legacy default.');
    $check(($xteam['capabilities']['case_sensitive_password'] ?? null) === false,
        'The exported capabilities state the undeclared comparison decision.');
    $check(AutoDraftRuntime::effectiveCapabilities($xteam)['case_sensitive_password'] === false,
        'The published capabilities follow the exported codec.');

    // A deployment whose format cannot be resolved skips the codec section
    // instead of failing the migration; the activation check still rejects it.
    $unresolved = $settings;
    $unresolved['SQL_PASSWORD_ENCRYPTION'] = 'sha256';
    $unresolved['SQL_SHA256_SALT'] = '';
    $repository->save('webengine', $unresolved);
    $skipped = $modes->exportAutoDraft('kayito97k');
    $check(!array_key_exists('codec', $skipped),
        'An unresolvable deployment format exports no codec section.');
    $check(AutoDraftRuntime::codecContract($skipped)['declared'] === false,
        'An exported contract without a codec section declares no codec behavior.');
    $repository->save('webengine', $settings);

    // Runtime parity: the activated draft decides exactly what the legacy
    // profile decided, in a separate process for each authority.
    foreach ([['kayito97k', true], ['xteam', false]] as [$profile, $expected]) {
        $legacyBoot = $boot(['server_files' => $profile] + $settings);
        $check($legacyBoot['authority'] === 'legacy', 'The legacy profile boots without a draft: ' . $profile);
        $check($legacyBoot['comparison'] === $expected, 'The legacy profile keeps its comparison decision: ' . $profile);
        $check($legacyBoot['mode'] === 'wzmd5', 'The legacy profile keeps its password format: ' . $profile);

        $contract = $modes->exportAutoDraft($profile);
        $draftBoot = $boot(['server_files' => $profile, 'game_autodraft' => ['active' => $contract]] + $settings);
        $check($draftBoot['authority'] === 'draft', 'The exported draft boots as the authority: ' . $profile);
        $check($draftBoot['comparison'] === $legacyBoot['comparison'],
            'The exported draft keeps the comparison decision of the profile it replaced: ' . $profile);
        $check($draftBoot['mode'] === $legacyBoot['mode'],
            'The exported draft keeps the password format of the profile it replaced: ' . $profile);
    }
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}

echo 'PASS: ' . $checks . " draft export codec authority checks. Synthetic configuration only; no database, HTTP or activation.\n";
