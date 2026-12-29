<?php
/**
 * Fast AI & Developer CLI for WebEngine CMS / Commerce Core.
 * CLI-only. Zero database, HTTP, or installed configuration side effects.
 *
 * Commands:
 *   php dev/fast.php test <keyword[,keyword2]>   Run matching unit + offline PHP/JS tests in parallel (<0.5s)
 *   php dev/fast.php unit [keyword]              Run CommerceCore in-process unit suites (166 suites in ~4s)
 *   php dev/fast.php lint [file_or_dir...]       Parallel PHP syntax check (defaults to git-modified PHP files)
 *   php dev/fast.php changed                     Lint + run targeted tests for git-modified files
 *   php dev/fast.php map [keyword]               Print instant architecture & file map for any module/domain
 *   php dev/fast.php all                         Run full CommerceCore + offline PHP/Node regression baseline
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$start = microtime(true);
$root = str_replace('\\', '/', dirname(__DIR__));
$cmd = strtolower((string)($argv[1] ?? 'help'));
$args = array_slice($argv, 2);

// Allow shorthand: `php dev/fast.php <keyword>` -> `test <keyword>` if not a built-in subcommand.
$builtIn = ['help', '--help', '-h', 'test', 'unit', 'lint', 'changed', 'map', 'all', 'clean-cache', 'compat'];
if (!in_array($cmd, $builtIn, true)) {
    $args = array_slice($argv, 1);
    $cmd = 'test';
}

function fastGitBinary(): string {
    $winGit = 'C:/Program Files/Git/cmd/git.exe';
    return is_file($winGit) ? $winGit : 'git';
}

function fastRunPool(array $jobs, string $cwd, int $concurrency = 10): array {
    $queue = array_keys($jobs);
    $running = [];
    $results = [];
    while (!empty($queue) || !empty($running)) {
        while (count($running) < $concurrency && !empty($queue)) {
            $idx = array_shift($queue);
            $job = $jobs[$idx];
            $proc = proc_open(
                $job['command'],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                $cwd,
                null,
                ['bypass_shell' => true]
            );
            if (!is_resource($proc)) {
                $results[$idx] = ['status' => 1, 'out' => '', 'err' => 'Could not start process: ' . $job['name']];
                continue;
            }
            fclose($pipes[0]);
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $running[$idx] = ['proc' => $proc, 'pipes' => $pipes, 'out' => '', 'err' => ''];
        }
        foreach ($running as $idx => &$r) {
            $o = stream_get_contents($r['pipes'][1]);
            if ($o !== false && $o !== '') $r['out'] .= $o;
            $e = stream_get_contents($r['pipes'][2]);
            if ($e !== false && $e !== '') $r['err'] .= $e;
            $st = proc_get_status($r['proc']);
            if (!$st['running']) {
                $o2 = stream_get_contents($r['pipes'][1]);
                if ($o2 !== false && $o2 !== '') $r['out'] .= $o2;
                $e2 = stream_get_contents($r['pipes'][2]);
                if ($e2 !== false && $e2 !== '') $r['err'] .= $e2;
                fclose($r['pipes'][1]);
                fclose($r['pipes'][2]);
                $code = proc_close($r['proc']);
                if ($st['exitcode'] !== -1) $code = $st['exitcode'];
                $results[$idx] = ['status' => $code, 'out' => $r['out'], 'err' => $r['err']];
                unset($running[$idx]);
            }
        }
        unset($r);
        if (!empty($running)) {
            usleep(8000);
        }
    }
    ksort($results);
    return $results;
}

function fastChangedFiles(string $root): array {
    if (!is_dir($root . '/.git') && !is_file($root . '/.git')) return [];
    $git = fastGitBinary();
    $proc = @proc_open([$git, 'status', '--porcelain'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, null, ['bypass_shell' => true]);
    if (!is_resource($proc)) return [];
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $files = [];
    foreach ( preg_split('/\r?\n/', trim($out)) as $line ) {
        if (strlen($line) < 4) continue;
        $status = substr($line, 0, 2);
        if (strpos($status, 'D') !== false) continue;
        $path = trim(substr($line, 3), '"');
        if (strpos($path, ' -> ') !== false) {
            $parts = explode(' -> ', $path);
            $path = end($parts);
        }
        if (is_file($root . '/' . $path)) {
            $files[] = $path;
        }
    }
    return array_values(array_unique($files));
}

function fastRunCommerceUnits(string $root, array $keywords = []): array {
    require_once $root . '/includes/backend/autoload.php';
    $allPaths = glob($root . '/tests/CommerceCore/Unit/*Test.php') ?: [];
    $selected = [];
    foreach ($allPaths as $path) {
        $base = basename($path);
        if (empty($keywords)) {
            $selected[] = $path;
            continue;
        }
        foreach ($keywords as $kw) {
            if (stripos($base, $kw) !== false) {
                $selected[] = $path;
                break;
            }
        }
    }
    if (empty($selected)) {
        return ['suites' => 0, 'checks' => 0, 'failures' => []];
    }
    if (empty(getenv('OMNIDRAGON_SCHEMA_REVIEW'))) {
        $external = ['CrossDatabaseUniversalCompatibilityTest.php', 'RankingSchemaTest.php', 'UniversalCompatibilityDashboardTest.php', 'UniversalSdkTest.php'];
        $selected = array_values(array_filter($selected, static function (string $p) use ($external): bool {
            return !in_array(basename($p), $external, true);
        }));
    }
    $checks = 0;
    $suites = 0;
    $failures = [];
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (!$condition) throw new RuntimeException('FAIL: ' . $label);
        ++$checks;
    };
    $throws = static function (callable $work, string $label, string $type = Throwable::class) use ($check): void {
        try {
            $work();
        } catch (Throwable $error) {
            $check($error instanceof $type, $label . ' (exception type)');
            return;
        }
        $check(false, $label . ' (expected rejection)');
    };
    set_error_handler(static function ($level, $message, $file, $line): void {
        throw new ErrorException($message, 0, $level, $file, $line);
    });
    try {
        foreach ($selected as $path) {
            try {
                $suite = require $path;
                if (!is_callable($suite)) throw new RuntimeException('Invalid isolated suite: ' . basename($path));
                $suite($check, $throws);
                ++$suites;
            } catch (Throwable $e) {
                $failures[] = basename($path) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
            }
        }
    } finally {
        restore_error_handler();
    }
    return ['suites' => $suites, 'checks' => $checks, 'failures' => $failures];
}

/**
 * The architecture map of the workspace.
 *
 * It is the generated project index, not a second hand-written copy: a map
 * that is written twice is a map that is wrong in one of the two places.
 * `dev/tools/ai-project-index.php` writes it, `dev/tests/ai-project-index.php`
 * refuses it when it drifts.
 */
function fastModuleMap(): array {
    static $map = null;
    if ($map !== null) return $map;
    $map = [];
    $indexFile = $GLOBALS['root'] . '/docs/ai-project-index.json';
    if (!is_file($indexFile)) return $map;
    $index = json_decode((string)file_get_contents($indexFile), true);
    foreach ($index['domains'] ?? [] as $domain) {
        $tests = [];
        foreach ($domain['unit_suites'] ?? [] as $suite) $tests[] = basename($suite, '.php');
        foreach ($domain['offline_fixtures'] ?? [] as $fixture) $tests[] = basename($fixture);
        $map[$domain['id']] = [
            'title' => [$domain['title']],
            'public_api' => array_merge($domain['public'] ?? [], $domain['api'] ?? []),
            'admin' => $domain['admin'] ?? [],
            'domain' => $domain['backend'] ?? [],
            'views_css_js' => $domain['views'] ?? [],
            'tests' => $tests,
            'prove' => [str_replace('C:\\xampp\\php\\php.exe ', '', $domain['commands']['test'])],
        ];
    }
    return $map;
}

if ($cmd === 'help' || $cmd === '--help' || $cmd === '-h') {
    echo <<<'TXT'
OmniDragon CMS — Fast AI & Developer CLI (dev/fast.php)
======================================================================
Usage:
  C:\xampp\php\php.exe dev/fast.php test <keyword[,kw2]>   Run matching unit & offline PHP/JS tests (<0.5s)
  C:\xampp\php\php.exe dev/fast.php unit [keyword]         Run CommerceCore in-process unit suites (~4s all / ~0.1s filtered)
  C:\xampp\php\php.exe dev/fast.php lint [paths...]        Parallel PHP syntax check on modified or specified files (<0.3s)
  C:\xampp\php\php.exe dev/fast.php changed                Lint & run targeted tests for git-modified files (<1.0s)
  C:\xampp\php\php.exe dev/fast.php map [domain]           Instant architecture lookup from the generated project index
  C:\xampp\php\php.exe dev/fast.php compat                SDK compatibility gate: legacy Commerce Core autoload refused (~3s)
  C:\xampp\php\php.exe dev/fast.php clean-cache            Purge ephemeral sessions and stale profile caches
  C:\xampp\php\php.exe dev/fast.php all                    Run full CommerceCore + offline PHP/Node regression suites

Map: docs/AI_FAST_MAP.md · Index: docs/ai-project-index.json
TXT;
    echo PHP_EOL;
    exit(0);
}

if ($cmd === 'map') {
    $filter = strtolower(trim((string)($args[0] ?? '')));
    $map = fastModuleMap();
    if (!$map) {
        echo "The project index is missing. Run: C:\\xampp\\php\\php.exe dev\\tools\\ai-project-index.php\n";
        exit(1);
    }
    foreach ($map as $name => $info) {
        if ($filter !== '' && strpos($name, $filter) === false && stripos(json_encode($info), $filter) === false) {
            continue;
        }
        echo "[$name]\n";
        foreach ($info as $k => $list) {
            // The full list lives in docs/ai-project-index.json; the terminal
            // shows the head of it and the count of the rest.
            $shown = array_slice($list, 0, 4);
            $rest = count($list) - count($shown);
            $line = implode(', ', $shown);
            if ($rest > 0) $line .= ' … and ' . $rest . ' more';
            echo sprintf("  %-14s: %s\n", $k, $line);
        }
        echo "\n";
    }
    exit(0);
}

if ($cmd === 'clean-cache') {
    $removed = 0;
    foreach (glob($root . '/includes/cache/sessions/sess_*') ?: [] as $f) {
        if (@unlink($f)) ++$removed;
    }
    foreach (glob($root . '/includes/cache/profiles/players/*.cache') ?: [] as $f) {
        if (@unlink($f)) ++$removed;
    }
    foreach (glob($root . '/includes/cache/profiles/guilds/*.cache') ?: [] as $f) {
        if (@unlink($f)) ++$removed;
    }
    $ms = round((microtime(true) - $start) * 1000);
    echo "PASS: Purged $removed ephemeral session/profile cache files in {$ms}ms.\n";
    exit(0);
}

if ($cmd === 'lint') {
    $targets = [];
    if (!empty($args)) {
        foreach ($args as $arg) {
            $path = $root . '/' . ltrim(str_replace('\\', '/', $arg), '/');
            if (is_file($path) && strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'php') {
                $targets[] = $path;
            } elseif (is_dir($path)) {
                $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
                        $targets[] = str_replace('\\', '/', $f->getPathname());
                    }
                }
            }
        }
    } else {
        foreach (fastChangedFiles($root) as $rel) {
            if (strtolower(pathinfo($rel, PATHINFO_EXTENSION)) === 'php') {
                $targets[] = $root . '/' . $rel;
            }
        }
    }
    $targets = array_values(array_unique($targets));
    if (empty($targets)) {
        echo "PASS: 0 PHP files to lint.\n";
        exit(0);
    }
    $failed = 0;
    foreach ($targets as $file) {
        try {
            token_get_all((string)file_get_contents($file), TOKEN_PARSE);
        } catch (ParseError $e) {
            ++$failed;
            fwrite(STDERR, "FAIL LINT: $file:{$e->getLine()} — {$e->getMessage()}\n");
        }
    }
    $ms = round((microtime(true) - $start) * 1000);
    if ($failed > 0) {
        fwrite(STDERR, "FAILED: $failed of " . count($targets) . " PHP files failed syntax check ({$ms}ms).\n");
        exit(1);
    }
    echo 'PASS: ' . count($targets) . " PHP files passed syntax lint in {$ms}ms.\n";
    exit(0);
}

if ($cmd === 'unit') {
    $keywords = [];
    foreach ($args as $a) {
        foreach (explode(',', $a) as $part) {
            $part = trim($part);
            if ($part !== '') $keywords[] = $part;
        }
    }
    $res = fastRunCommerceUnits($root, $keywords);
    $ms = round((microtime(true) - $start) * 1000);
    if (!empty($res['failures'])) {
        foreach ($res['failures'] as $f) fwrite(STDERR, "FAIL: $f\n");
        exit(1);
    }
    echo "PASS: {$res['checks']} Commerce Core checks across {$res['suites']} unit suites in {$ms}ms.\n";
    exit(0);
}

if ($cmd === 'changed') {
    $changed = fastChangedFiles($root);
    $phpFiles = array_values(array_filter($changed, static function (string $f): bool {
        return strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'php';
    }));
    if (!empty($phpFiles)) {
        foreach ($phpFiles as $f) {
            try {
                token_get_all((string)file_get_contents($root . '/' . $f), TOKEN_PARSE);
            } catch (ParseError $e) {
                fwrite(STDERR, "FAIL LINT: $f:{$e->getLine()} — {$e->getMessage()}\n");
                exit(1);
            }
        }
    }
    $keywords = [];
    foreach ($changed as $f) {
        $base = strtolower(pathinfo($f, PATHINFO_FILENAME));
        $base = preg_replace('/^(?:class\.|usercp-|admin-)/', '', $base);
        if (strlen($base) >= 3 && !in_array($base, ['index', 'run', 'fast', 'functions', 'handler'], true)) {
            $keywords[] = $base;
        }
    }
    $keywords = array_slice(array_values(array_unique($keywords)), 0, 12);
    if (empty($keywords)) {
        $unitRes = fastRunCommerceUnits($root, []);
        $ms = round((microtime(true) - $start) * 1000);
        echo 'PASS: Linted ' . count($phpFiles) . " PHP files + {$unitRes['checks']} Commerce Core unit checks in {$ms}ms.\n";
        exit(0);
    }
    $cmd = 'test';
    $args = [implode(',', $keywords)];
}

if ($cmd === 'test') {
    $keywords = [];
    foreach ($args as $a) {
        foreach (explode(',', $a) as $part) {
            $part = strtolower(trim($part));
            if ($part !== '') $keywords[] = $part;
        }
    }
    if (empty($keywords)) {
        fwrite(STDERR, "Usage: php dev/fast.php test <keyword[,keyword2]>\n");
        exit(1);
    }
    $unitRes = fastRunCommerceUnits($root, $keywords);
    require_once $root . '/dev/run.php';
    $offlinePlan = webengineRegressionPlan(['--offline', '--node'], $root);
    // Also allow matching direct isolated dev/tests files such as template-frames.php, guilds.php or setup fixtures
    $extraSafe = [
        'autodraft-runtime.php',
        'template-frames.php', 'guilds.php', 'guilds-language.php', 'guilds-website-settings.php',
        'gift-market.php', 'gift-market-ui.php', 'character-market-profiles.php', 'character-market-snapshots.php',
        'setup-accounts.php', 'setup-currencies.php', 'setup-currency-references.php', 'setup-wizard.php', 'setup-clean-install.php',
        'reusable-setup-security.php', 'reusable-setup-schema.php', 'commerce-setup-retired.php',
        'setup-detection.php', 'setup-ownership.php', 'kayito-setup-accounts.php', 'kayito-setup-schema.php', 'kayito-setup-wizard.php',
        'admin-players.php', 'admin-player-directory.php', 'admin-player-moderation.php', 'admin-player-hub.php',
        'admin-player-currency.php', 'admin-player-storage.php',
        'omniversal-player-visual.php', 'omniversal-player-visual-dom.js', 'omniversal-player-visual-ui.js',
        'omniversal-mechanisms.php',
        'universal-warehouse-container.php', 'admin-commerce-family.php', 'battlepass.php', 'battlepass-claimed-ui.js',
        'admin-assets.php', 'admin-navigation.php', 'kayito-admin-guilds.php', 'draft-player-directory.php', 'draft-player-editor.php'
    ];
    $seen = [];
    $jobs = [];
    foreach ($offlinePlan as $item) {
        $seen[$item['name']] = true;
        foreach ($keywords as $kw) {
            if (stripos($item['name'], $kw) !== false) {
                $jobs[] = $item;
                break;
            }
        }
    }
    foreach ($extraSafe as $extra) {
        if (isset($seen[$extra]) || !is_file($root . '/dev/tests/' . $extra)) continue;
        foreach ($keywords as $kw) {
            if (stripos($extra, $kw) !== false) {
                  $jobs[] = ['name' => $extra, 'command' => [substr($extra, -3) === '.js' ? 'node' : PHP_BINARY, $root . '/dev/tests/' . $extra]];
                break;
            }
        }
    }
    $results = fastRunPool($jobs, $root, 10);
    $failed = false;
    foreach ($results as $idx => $res) {
        $name = $jobs[$idx]['name'];
        if ($res['status'] !== 0) {
            $failed = true;
            fwrite(STDERR, "FAIL [$name]:\n{$res['out']}{$res['err']}\n");
        } else {
            $summary = trim($res['out']);
            $lines = preg_split('/\r?\n/', $summary);
            $lastLine = end($lines) ?: 'OK';
            echo "PASS [$name]: $lastLine\n";
        }
    }
    if (!empty($unitRes['failures'])) {
        $failed = true;
        foreach ($unitRes['failures'] as $f) fwrite(STDERR, "FAIL [CommerceCore]: $f\n");
    } elseif ($unitRes['suites'] > 0) {
        echo "PASS [CommerceCore]: {$unitRes['checks']} checks across {$unitRes['suites']} unit suites\n";
    }
    $ms = round((microtime(true) - $start) * 1000);
    if ($failed) {
        fwrite(STDERR, "FAILED in {$ms}ms.\n");
        exit(1);
    }
    $totalSuites = $unitRes['suites'] + count($jobs);
    echo "DONE: $totalSuites targeted suites passed in {$ms}ms.\n";
    exit(0);
}

if ($cmd === 'compat') {
    // The SDK compatibility gate. These fixtures refuse the legacy Commerce Core
    // autoload, so a legacy dependency in a player surface fails here instead of
    // falling back silently. A missing gate is a failure, never a silent pass.
    $gates = ['sdk-commerce-independent.php', 'sdk-surface-compatibility.php', 'sdk-entry-point.php', 'commerce-readiness.php', 'ai-project-index.php', 'commerce-deployment-candidate.php'];
    $jobs = [];
    foreach ($gates as $gate) {
        $path = $root . '/dev/tests/' . $gate;
        if (!is_file($path)) {
            fwrite(STDERR, "FAIL [$gate]: the compatibility fixture is missing.\n");
            exit(1);
        }
        $jobs[] = ['name' => $gate, 'command' => [PHP_BINARY, $path]];
    }
    $results = fastRunPool($jobs, $root, 2);
    $failed = false;
    foreach ($results as $idx => $res) {
        $name = $jobs[$idx]['name'];
        if ($res['status'] !== 0) {
            $failed = true;
            fwrite(STDERR, "FAIL [$name]:\n{$res['out']}{$res['err']}\n");
            continue;
        }
        if (trim((string)$res['err']) !== '') fwrite(STDERR, (string)$res['err'] . PHP_EOL);
        $lines = preg_split('/\r?\n/', trim((string)$res['out']));
        echo 'PASS [' . $name . ']: ' . (end($lines) ?: 'OK') . PHP_EOL;
    }
    $ms = round((microtime(true) - $start) * 1000);
    if ($failed) {
        fwrite(STDERR, "FAILED in {$ms}ms.\n");
        exit(1);
    }
    echo 'DONE: ' . count($jobs) . " SDK compatibility gates passed in {$ms}ms.\n";
    exit(0);
}

if ($cmd === 'all') {
    $unitRes = fastRunCommerceUnits($root, []);
    if (!empty($unitRes['failures'])) {
        foreach ($unitRes['failures'] as $f) fwrite(STDERR, "FAIL [CommerceCore]: $f\n");
        exit(1);
    }
    echo "PASS [CommerceCore]: {$unitRes['checks']} checks across {$unitRes['suites']} unit suites.\n";
    require_once $root . '/dev/run.php';
    $code = webengineRegressionMain(['--offline', '--node']);
    $sec = round(microtime(true) - $start, 2);
    echo "TOTAL TIME: {$sec}s\n";
    exit($code);
}
