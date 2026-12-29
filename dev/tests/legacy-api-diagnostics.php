<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';
use WebEngine\Backend\Support\ErrorHandler;

// Actual entry source executes against an owned fake CMS, never the installed bootstrap.
if (($argv[1] ?? '') === '--worker') {
    $fixtureRoot = $argv[2];
    $GLOBALS['fixtureMode'] = $argv[4];
    $_SERVER['SERVER_SOFTWARE'] = 'fixture-server';
    ErrorHandler::install($fixtureRoot);
    register_shutdown_function(static function (): void { fwrite(STDERR, 'STATUS:' . http_response_code()); });
    require $fixtureRoot . '/api/' . $argv[3] . '.php';
    exit;
}

$checks = 0;
function legacyDiagnosticCheck(bool $value, string $label): void {
    global $checks;
    if (!$value) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}
$root = dirname(__DIR__, 2);
$fixtureRoot = sys_get_temp_dir() . '/webengine-legacy-diagnostics-' . bin2hex(random_bytes(8));
foreach (['/api', '/includes/backend', '/includes/logs'] as $directory) mkdir($fixtureRoot . $directory, 0700, true);
try {
    foreach (['version', 'castlesiege'] as $api) copy($root . '/api/' . $api . '.php', $fixtureRoot . '/api/' . $api . '.php');
    file_put_contents($fixtureRoot . '/includes/backend/autoload.php', '<?php require_once ' . var_export($root . '/includes/backend/autoload.php', true) . ';');
    file_put_contents($fixtureRoot . '/includes/webengine.php', <<<'PHP'
<?php
if ($GLOBALS['fixtureMode'] === 'exception') throw new RuntimeException('synthetic-private-password SQL binding account');
if ($GLOBALS['fixtureMode'] === 'error') throw new Error('synthetic-private-password payload');
define('__WEBENGINE_VERSION__', 'fixture-version');
class Handler { public function versionApiListener(): void {} }
class CastleSiege { public function siegeData(): array { return ['warfare_stage_timeleft' => 456]; } }
PHP
    );
    foreach (['version', 'castlesiege'] as $api) {
        foreach (['success', 'exception', 'error'] as $mode) {
            $log = $fixtureRoot . '/includes/logs/backend.jsonl';
            if (is_file($log)) unlink($log);
            $process = proc_open([PHP_BINARY, __FILE__, '--worker', $fixtureRoot, $api, $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($process)) throw new RuntimeException('Could not start isolated API fixture.');
            $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]); $status = proc_close($process);
            legacyDiagnosticCheck($status === 0, $api . ' ' . $mode . ' exits normally');
            $data = json_decode($out, true);
            legacyDiagnosticCheck(is_array($data), $api . ' returns a JSON object');
            if ($mode === 'success') {
                $expected = $api === 'version'
                    ? ['code' => 200, 'apache' => function_exists('apache_get_version') ? apache_get_version() : 'fixture-server', 'php' => PHP_VERSION, 'webengine' => 'fixture-version']
                    : ['TimeLeft' => 456];
                legacyDiagnosticCheck($data === $expected && $err === 'STATUS:200', $api . ' success envelope/status unchanged');
                legacyDiagnosticCheck(!is_file($log), 'Successful API does not write an error record');
            } else {
                legacyDiagnosticCheck($data === ['code' => 500, 'error' => 'An internal error occurred.'] && $err === 'STATUS:500', $api . ' preserves failure keys/status with safe message');
                $row = json_decode(trim(file_get_contents($log)), true);
                legacyDiagnosticCheck($row['module'] === 'api.' . $api && $row['operation'] === 'request' && $row['error_id'] === 'API_REQUEST_FAILED', 'Failure identifies the legacy API');
                legacyDiagnosticCheck(preg_match('/^[a-f0-9]{16}$/D', $row['request_id']) === 1, 'Failure has a server-generated correlation ID');
                legacyDiagnosticCheck(strpos($out . $err . json_encode($row), 'synthetic-private-password') === false, 'No failure text leaks into response or diagnostic');
                legacyDiagnosticCheck(!isset($row['trace']), 'Production API logs omit traces');
            }
        }
    }
} finally {
    foreach (['/api/version.php', '/api/castlesiege.php', '/includes/backend/autoload.php', '/includes/webengine.php', '/includes/logs/backend.jsonl'] as $file) {
        if (is_file($fixtureRoot . $file)) unlink($fixtureRoot . $file);
    }
    foreach (['/api', '/includes/backend', '/includes/logs', '/includes', ''] as $directory) rmdir($fixtureRoot . $directory);
}
echo 'PASS: ' . $checks . ' legacy API diagnostic contracts. Owned fake CMS only; no HTTP or installed configuration.' . PHP_EOL;
