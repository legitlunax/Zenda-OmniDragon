<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Offline only: tokenize sources; optionally syntax-lint with this CLI binary.
// Run --lint with EACH supported interpreter. A newer parser cannot certify 7.4 syntax.
$root = dirname(__DIR__, 2);
$lint = in_array('--lint', $argv, true);
$files = [];
$excluded = ['.git', 'cache', 'logs', 'private', 'artifacts', 'db', 'setup-backups'];
// Independently-versioned packages share this workspace but are not application
// source. A package is skipped only when it declares its own PHP floor above
// 7.4; without that declaration the application scan still covers it. Such a
// package is verified by its own toolchain and contract tests, not by this
// application guarantee.
$independentPackages = ['OmniDragon_UI_Kit'];
foreach ($independentPackages as $package) {
    $manifest = $root . '/' . $package . '/composer.json';
    if (!is_file($manifest)) continue;
    $declared = json_decode((string)file_get_contents($manifest), true);
    $floor = is_array($declared) ? (string)($declared['require']['php'] ?? '') : '';
    if (!preg_match('/>=\s*v?([0-9]+(?:\.[0-9]+)*)/', $floor, $matches)) continue;
    if (version_compare($matches[1], '7.4', '>')) $excluded[] = $package;
}
$directory = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
$filter = new RecursiveCallbackFilterIterator($directory, static function ($entry) use ($excluded): bool {
    return !$entry->isDir() || !in_array($entry->getFilename(), $excluded, true);
});
foreach (new RecursiveIteratorIterator($filter) as $entry) {
    if ($entry->isFile() && strtolower($entry->getExtension()) === 'php') $files[] = $entry->getPathname();
}
sort($files);
$failures = [];
$unsupportedTokens = ['T_MATCH', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_ENUM', 'T_READONLY'];
$unsupportedFunctions = ['str_contains', 'str_starts_with', 'str_ends_with', 'array_is_list',
    'get_debug_type', 'get_resource_id', 'fdiv', 'preg_last_error_msg', 'array_find', 'array_find_key',
    'array_any', 'array_all', 'json_validate'];
foreach ($files as $file) {
    $tokens = [];
    foreach (token_get_all((string)file_get_contents($file)) as $token) {
        if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML], true)) continue;
        $tokens[] = $token;
    }
    foreach ($tokens as $index => $token) {
        if (!is_array($token)) continue;
        $name = token_name($token[0]);
        $text = strtolower(ltrim($token[1], '\\'));
        $next = $tokens[$index + 1] ?? null;
        $previous = $tokens[$index - 1] ?? null;
        $previousText = is_array($previous) ? strtolower($previous[1]) : $previous;
        $nextText = is_array($next) ? $next[1] : $next;
        $reason = null;
        if (in_array($name, $unsupportedTokens, true)) $reason = $name . ' requires PHP 8+';
        // Standalone attribute lines are comments on 7.4 (vendor SensitiveParameter
        // and PDO fixture ReturnTypeWillChange annotations are deliberately portable).
        // On 7.4 these otherwise parse as class names and fail only when called.
        if (in_array($text, ['mixed', 'never'], true)
            && ((is_array($next) && $next[0] === T_VARIABLE) || $previousText === ':')) {
            $reason = $text . ' native type requires PHP 8+';
        }
        // Token names vary by interpreter; inspect significant token text too.
        if ($text === 'match' && $nextText === '(' && !in_array($previousText, ['->', '::', 'function'], true)) {
            $reason = 'match expression requires PHP 8+';
        }
        if (in_array($text, $unsupportedFunctions, true) && $nextText === '('
            && !in_array($previousText, ['->', '::', 'function'], true)) {
            $reason = $text . ' is not available on PHP 7.4; use a shared compatible implementation';
        }
        if ($text === 'fetch_default' && $previousText === '::') $reason = 'PDO::FETCH_DEFAULT requires PHP 8+';
        if ($reason !== null) $failures[] = substr($file, strlen($root) + 1) . ':' . $token[2] . ': ' . $reason;
    }
    if ($lint) {
        $process = proc_open([PHP_BINARY, '-l', $file], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        if (!is_resource($process)) throw new RuntimeException('Could not start PHP syntax check.');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) $failures[] = trim($output);
    }
}
if ($failures) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

require_once $root . '/includes/backend/autoload.php';
use ZendaMod\CommerceCore\Application\IdempotencyKey;
use ZendaMod\CommerceCore\Api\CommerceCoreException;
use ZendaMod\CommerceCore\Api\CommerceFailure;
use WebEngine\Backend\Database\Universal\GuildSchemaAdapter;
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
foreach ([null, false, 123, [], new stdClass()] as $value) {
    $check(IdempotencyKey::normalize($value) === null, 'Invalid idempotency input stays rejected on both runtimes');
    $check(!IdempotencyKey::isValid($value), 'Idempotency validation accepts arbitrary input without a native mixed type');
}
$key = IdempotencyKey::mint('webshop');
$check(IdempotencyKey::normalize($key) === $key, 'Generated key retains its identity');
foreach ([CommerceCoreException::CONFLICT => 409, CommerceCoreException::NOT_FOUND => 404,
    CommerceCoreException::UNAVAILABLE => 503, CommerceCoreException::REJECTED => 422] as $code => $status) {
    $check(CommerceFailure::status(new CommerceCoreException($code, 'Safe fixture')) === $status, 'Failure status mapping');
}
$outage = CommerceFailure::classify(new RuntimeException('Private fixture detail'));
$check(CommerceFailure::playerMessage($outage) === null, 'Unexpected detail stays private');
$adapter = new GuildSchemaAdapter([], [], []);
foreach ([128 => 'Guild Master', 64 => 'Assistant Master', 32 => 'Battle Master', 0 => 'Miembro', 99 => 'Miembro'] as $status => $role) {
    $check($adapter->normalizeMemberRow(['G_Status' => $status])['role_name'] === $role, 'Guild role mapping');
}
$method = new ReflectionMethod(WebEngine\Backend\Modules\CommerceModule::class, 'fail');
$method->setAccessible(true);
try {
    $method->invoke(null, new RuntimeException('Private fixture detail'));
    $check(false, 'HTTP failure must throw');
} catch (WebEngine\Backend\Http\Exception $error) {
    $check($error->getMessage() === CommerceFailure::OUTAGE_MESSAGE, 'HTTP error boundary works without native never type');
}
echo 'PASS: PHP ' . PHP_VERSION . '; ' . count($files) . ' PHP files scanned'
    . ($lint ? ' and syntax-linted' : ' (syntax lint requires --lint on each target CLI)')
    . '; ' . $checks . ' compatibility runtime checks. No installed bootstrap, SQL or HTTP.' . PHP_EOL;
