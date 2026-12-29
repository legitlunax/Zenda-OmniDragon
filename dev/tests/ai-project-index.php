<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * The AI map is complete and current.
 *
 * A map that drifts is worse than no map: an AI model trusts it, acts on it and
 * edits the wrong thing. This fixture refuses that outcome. It proves that
 *
 * 1. the index is exactly what the generator produces today (no manual edit),
 * 2. every entry point of the workspace belongs to a domain - a public page, an
 *    administration module, an API endpoint and a backend namespace,
 * 3. every file the index names exists,
 * 4. no domain names the retired `includes/commerce-core/` package as an
 *    authority,
 * 5. the numbers the map and `AGENTS.md` quote are the numbers of the workspace,
 * 6. the commands the map offers really select the suites it claims.
 *
 * Synthetic and read-only: it reads the workspace, it writes nothing, it
 * connects to nothing.
 */
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

$checks = 0;
function mapCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

$indexFile = $root . '/docs/ai-project-index.json';
$mapFile = $root . '/docs/AI_FAST_MAP.md';
mapCheck(is_file($indexFile), 'The machine-readable index exists.');
mapCheck(is_file($mapFile), 'The AI fast map exists.');
$index = json_decode((string)file_get_contents($indexFile), true);
mapCheck(is_array($index) && isset($index['domains']), 'The index is readable and carries its domains.');

// --- 1. The index is what the generator produces today. ----------------------
$generator = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/dev/tools/ai-project-index.php') . ' --check';
$output = [];
$status = 0;
exec($generator . ' 2>&1', $output, $status);
mapCheck($status === 0, 'The index is current. ' . implode(' ', $output));

// --- 2. Every entry point belongs to a domain. ------------------------------
$claimed = [];
foreach ($index['domains'] as $domain) {
    foreach (['public', 'admin', 'api'] as $group) {
        foreach ($domain[$group] ?? [] as $path) {
            mapCheck(!isset($claimed[$path]), 'The path ' . $path . ' belongs to one domain only.');
            $claimed[$path] = $domain['id'];
        }
    }
}
$unclaimed = [];
foreach (glob($root . '/modules/*.php') ?: [] as $file) {
    $path = 'modules/' . basename($file);
    if (!isset($claimed[$path])) $unclaimed[] = $path;
}
foreach (glob($root . '/modules/*/*.php') ?: [] as $file) {
    $path = 'modules/' . basename(dirname($file)) . '/' . basename($file);
    if (!isset($claimed[$path])) $unclaimed[] = $path;
}
foreach (glob($root . '/admincp/modules/*.php') ?: [] as $file) {
    $path = 'admincp/modules/' . basename($file);
    if (!isset($claimed[$path])) $unclaimed[] = $path;
}
foreach (glob($root . '/admincp/modules/*/*.php') ?: [] as $file) {
    $path = 'admincp/modules/' . basename(dirname($file)) . '/' . basename($file);
    if (!isset($claimed[$path])) $unclaimed[] = $path;
}
foreach (glob($root . '/api/*.php') ?: [] as $file) {
    $path = 'api/' . basename($file);
    if (!isset($claimed[$path])) $unclaimed[] = $path;
}
mapCheck($unclaimed === [], 'Every page, administration module and API endpoint belongs to a domain: '
    . implode(', ', $unclaimed));

$namespaces = [];
foreach ($index['domains'] as $domain) {
    foreach ($domain['backend'] ?? [] as $path) {
        if (strpos($path, 'includes/backend/src/') !== 0) continue;
        $relative = substr($path, strlen('includes/backend/src/'));
        $namespace = strtok($relative, '/');
        if ($namespace !== false && $namespace !== '') $namespaces[$namespace] = true;
    }
}
$missingNamespaces = [];
foreach (glob($root . '/includes/backend/src/*', GLOB_ONLYDIR) ?: [] as $directory) {
    $name = basename($directory);
    if (!isset($namespaces[$name])) $missingNamespaces[] = $name;
}
mapCheck($missingNamespaces === [], 'Every backend namespace belongs to a domain: ' . implode(', ', $missingNamespaces));

// --- 3. Every file the index names exists. ----------------------------------
$missingFiles = [];
foreach ($index['domains'] as $domain) {
    foreach (['public', 'admin', 'api', 'backend', 'views', 'docs'] as $group) {
        foreach ($domain[$group] ?? [] as $path) {
            if (!is_file($root . '/' . $path)) $missingFiles[] = $domain['id'] . ': ' . $path;
        }
    }
    foreach ($domain['offline_fixtures'] ?? [] as $path) {
        if (!is_file($root . '/' . $path)) $missingFiles[] = $domain['id'] . ': ' . $path;
    }
    foreach ($domain['unit_suites'] ?? [] as $path) {
        if (!is_file($root . '/' . $path)) $missingFiles[] = $domain['id'] . ': ' . $path;
    }
}
mapCheck($missingFiles === [], 'Every file the index names exists: ' . implode(', ', $missingFiles));

// --- 4. The retired package is never an authority. --------------------------
$retired = [];
foreach ($index['domains'] as $domain) {
    foreach ($domain['backend'] ?? [] as $path) {
        if (strpos($path, 'includes/commerce-core/') === 0) $retired[] = $domain['id'] . ': ' . $path;
    }
}
mapCheck($retired === [], 'No domain names the retired Commerce Core package as an authority: ' . implode(', ', $retired));
$map = (string)file_get_contents($mapFile);
mapCheck(strpos($map, 'includes/commerce-core/Application/') === false,
    'The map does not point a domain at the retired Commerce Core application.');

// --- 5. The numbers the map quotes are the numbers of the workspace. --------
$unitSuites = glob($root . '/tests/CommerceCore/Unit/*.php') ?: [];
mapCheck(count($unitSuites) === $index['counts']['unit_suite_files'],
    'The index counts every unit suite of the workspace.');
mapCheck($index['counts']['portable_unit_suites'] + $index['counts']['external_schema_suites']
    === $index['counts']['unit_suite_files'],
    'The portable suites and the external-schema suites add up to every suite.');
$fixtures = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/dev/tests', FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!$file instanceof SplFileInfo) continue;
    if ($file->getExtension() !== 'php' && $file->getExtension() !== 'js') continue;
    // A `runtime-…` directory is the scratch space of a fixture, not a fixture.
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    foreach (explode('/', $relative) as $segment) {
        if (strpos($segment, 'runtime-') === 0) continue 2;
    }
    $fixtures[] = true;
}
mapCheck(count($fixtures) === $index['counts']['offline_fixtures'],
    'The index counts every offline fixture of the workspace.');
$backendFiles = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes/backend/src', FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file instanceof SplFileInfo && $file->getExtension() === 'php') $backendFiles[] = true;
}
mapCheck(count($backendFiles) === $index['counts']['backend_source_files'],
    'The index counts every backend source file.');
mapCheck($index['counts']['domains'] === count($index['domains']),
    'The index counts its own domains.');
mapCheck(strpos($map, (string)$index['counts']['portable_unit_suites'] . ' portable unit suites') !== false,
    'The map quotes the number of portable unit suites of the workspace.');

// --- 6. The commands select what the index claims. --------------------------
$fixtureNames = [];
foreach (glob($root . '/dev/tests/*.php') ?: [] as $file) $fixtureNames[] = basename($file, '.php');
foreach (glob($root . '/dev/tests/*.js') ?: [] as $file) $fixtureNames[] = basename($file, '.js');
$empty = [];
foreach ($index['domains'] as $domain) {
    $keyword = trim(str_replace('C:\\xampp\\php\\php.exe dev\\fast.php test ', '', $domain['commands']['test']));
    $selected = 0;
    foreach (glob($root . '/tests/CommerceCore/Unit/*.php') ?: [] as $suite) {
        if (stripos(basename($suite), str_replace('-', '', $keyword)) !== false) ++$selected;
    }
    foreach ($fixtureNames as $fixture) {
        if (stripos($fixture, $keyword) !== false) ++$selected;
    }
    if ($selected === 0) $empty[] = $domain['id'] . ' (' . $keyword . ')';
    // A unit command is only offered when it selects a unit suite.
    if ($domain['commands']['unit'] !== null) {
        $units = 0;
        foreach (glob($root . '/tests/CommerceCore/Unit/*.php') ?: [] as $suite) {
            if (stripos(basename($suite), str_replace('-', '', $keyword)) !== false) ++$units;
        }
        mapCheck($units > 0, 'The unit command of ' . $domain['id'] . ' selects at least one unit suite.');
    }
}
mapCheck($empty === [], 'Every domain has a command that selects at least one suite: ' . implode(', ', $empty));

// --- 7. AGENTS.md and the map agree with the index. -------------------------
$agents = (string)file_get_contents($root . '/AGENTS.md');
mapCheck(strpos($agents, 'docs/AI_FAST_MAP.md') !== false,
    'The project rules point at the AI fast map.');
mapCheck(strpos($agents, 'docs/ai-project-index.json') !== false,
    'The project rules point at the machine-readable index.');
mapCheck(strpos($map, 'docs/ai-project-index.json') !== false,
    'The map points at the machine-readable index.');
// The handover is the entry point of the next model: it has to exist, and the
// documents a model reads first have to point at it.
$handover = $root . '/docs/AI_HANDOVER.md';
mapCheck(is_file($handover), 'The handover for the next model exists.');
if (is_file($handover)) {
    $handoverText = (string)file_get_contents($handover);
    foreach (['AGENTS.md', 'docs/AI_FAST_MAP.md', 'docs/ai-project-index.json'] as $pointer) {
        mapCheck(strpos($handoverText, $pointer) !== false,
            'The handover names ' . $pointer . ' as part of the reading order.');
    }
    mapCheck(strpos($agents, 'docs/AI_HANDOVER.md') !== false,
        'The project rules point at the handover.');
    mapCheck(strpos($map, 'docs/AI_HANDOVER.md') !== false,
        'The map points at the handover.');
}
$quoted = [];
if (preg_match('/(\d+) portable unit suites/', $agents, $match)) $quoted[] = (int)$match[1];
if (preg_match('/(\d+) portable unit suites/', $map, $match)) $quoted[] = (int)$match[1];
foreach ($quoted as $number) {
    mapCheck($number === $index['counts']['portable_unit_suites'],
        'The number of portable unit suites quoted in the documents is the number of the workspace (' . $number . ').');
}

echo 'PASS: ' . $checks . " AI map checks. The index is current, every entry point belongs to a domain, every named file exists and the documents agree. Read-only; no database, HTTP or write.\n";
