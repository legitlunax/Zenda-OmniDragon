<?php
declare(strict_types=1);
/**
 * The AI project index of the OmniDragon workspace.
 *
 * It answers the two questions an AI model asks first and most often:
 * *where does this behaviour live* and *how do I prove I did not break it*.
 * The taxonomy is `dev/tools/ai-project-domains.php`; this tool turns it into
 * `docs/ai-project-index.json` and into the generated inventory of
 * `docs/AI_FAST_MAP.md`, so the map can never drift away from the code.
 *
 * Read-only: it reads the workspace and writes the index and the map.
 *
 * Usage: php dev/tools/ai-project-index.php [--check]
 *   --check  write nothing; report what would change.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require $root . '/includes/backend/autoload.php';

$check = in_array('--check', $argv ?? [], true);
$domains = require __DIR__ . '/ai-project-domains.php';

/** Every path in the taxonomy has to exist. */
$missing = [];
foreach ($domains as $domain) {
    foreach (['public', 'admin', 'backend', 'views', 'api', 'tests', 'docs'] as $group) {
        foreach ($domain[$group] ?? [] as $path) {
            $absolute = $root . '/' . $path;
            if (substr($path, -1) === '/') {
                if (!is_dir($absolute)) $missing[] = $domain['id'] . ': ' . $path;
                continue;
            }
            if (!is_file($absolute)) $missing[] = $domain['id'] . ': ' . $path;
        }
    }
}
if ($missing) {
    fwrite(STDERR, "The taxonomy names files that do not exist:\n  " . implode("\n  ", $missing) . "\n");
    exit(1);
}

/** The files of a directory, relative to the workspace. */
$expand = static function (string $path) use ($root): array {
    $absolute = $root . '/' . $path;
    if (substr($path, -1) !== '/') return [$path];
    $base = $root . '/' . rtrim($path, '/');
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') continue;
        $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    }
    sort($files);
    return $files;
};

/** How many files of an extension a directory holds. */
$countFiles = static function (string $path, string $extension = 'php') use ($root): int {
    $absolute = $root . '/' . rtrim($path, '/');
    if (!is_dir($absolute)) return 0;
    $count = 0;
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($absolute, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === $extension) ++$count;
    }
    return $count;
};

/** How many files a directory holds, one level deep only. */
$countFilesFlat = static function (string $path) use ($root): int {
    $absolute = $root . '/' . rtrim($path, '/');
    if (!is_dir($absolute)) return 0;
    $count = 0;
    foreach (scandir($absolute) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        if (is_file($absolute . '/' . $entry) && pathinfo($entry, PATHINFO_EXTENSION) === 'php') ++$count;
    }
    return $count;
};

/** The unit suites of the portable baseline. */
$suiteFiles = glob($root . '/tests/CommerceCore/Unit/*.php') ?: [];
sort($suiteFiles);
$runner = (string)file_get_contents($root . '/tests/CommerceCore/run.php');
$external = [];
if (preg_match('/\$external=\[(.*?)\]/s', $runner, $match)) {
    preg_match_all("/'([^']+)'/", $match[1], $names);
    $external = $names[1];
}
$portableSuites = [];
foreach ($suiteFiles as $file) {
    if (in_array(basename($file), $external, true)) continue;
    $portableSuites[] = 'tests/CommerceCore/Unit/' . basename($file);
}

/** The offline fixtures of the workspace. */
$offlineFixtures = [];
$fixtureIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/dev/tests', FilesystemIterator::SKIP_DOTS));
foreach ($fixtureIterator as $file) {
    if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php' && $file->getExtension() !== 'js') continue;
    $relative = 'dev/tests/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    // A `runtime-…` directory is the scratch space of a fixture, not a fixture.
    foreach (explode('/', $relative) as $segment) {
        if (strpos($segment, 'runtime-') === 0) continue 2;
    }
    $offlineFixtures[] = $relative;
}
sort($offlineFixtures);

/** The fixtures the offline release plan actually runs. */
require_once $root . '/dev/run.php';
$planFixtures = [];
foreach (webengineRegressionPlan(['--offline', '--node'], $root) as $planEntry) {
    $planFixtures[] = $planEntry['name'];
}

/**
 * The unit suites that belong to a domain: the ones that name it, and the
 * ones that reference the domain's own authority.
 *
 * The first list is what `dev/fast.php unit <keyword>` runs. The second one
 * is the suites that also exercise the domain without carrying its name.
 */
$suitesFor = static function (string $id, array $backend) use ($root, $suiteFiles): array {
    $needle = strtolower(str_replace('-', '', $id));
    $dash = strtolower($id);
    $authority = [];
    foreach ($backend as $path) {
        $name = basename(rtrim($path, '/'));
        if (substr($path, -1) === '/') {
            foreach (glob($root . '/' . rtrim($path, '/') . '/*.php') ?: [] as $file) {
                $authority[basename($file)] = true;
            }
            continue;
        }
        $authority[$name] = true;
    }
    $named = [];
    $related = [];
    foreach ($suiteFiles as $file) {
        $base = strtolower(basename($file, '.php'));
        if (strpos($base, $needle) !== false || strpos($base, $dash) !== false) {
            $named[] = 'tests/CommerceCore/Unit/' . basename($file);
            continue;
        }
        $source = (string)file_get_contents($file);
        foreach (array_keys($authority) as $name) {
            if (strpos($source, $name) !== false) {
                $related[] = 'tests/CommerceCore/Unit/' . basename($file);
                break;
            }
        }
    }
    return [$named, $related];
};

$index = [
    'generated_at' => gmdate('c'),
    'workspace' => str_replace('\\', '/', $root),
    'generator' => 'dev/tools/ai-project-index.php',
    'taxonomy' => 'dev/tools/ai-project-domains.php',
    'map' => 'docs/AI_FAST_MAP.md',
    'counts' => [
        'domains' => count($domains),
        'unit_suite_files' => count($suiteFiles),
        'portable_unit_suites' => count($portableSuites),
        'external_schema_suites' => count($external),
        'offline_fixtures' => count($offlineFixtures),
        'offline_plan_fixtures' => count($planFixtures),
        'backend_source_files' => $countFiles('includes/backend/src'),
    ],
    'surfaces' => [
        'public pages' => $countFilesFlat('modules') + $countFilesFlat('modules/usercp')
            + $countFilesFlat('modules/profile') + $countFilesFlat('modules/castlesiege')
            + $countFilesFlat('modules/language'),
        'administration modules' => $countFilesFlat('admincp/modules')
            + $countFilesFlat('admincp/modules/commerce_core') + $countFilesFlat('admincp/modules/mconfig'),
        'administration helpers' => $countFilesFlat('admincp/inc'),
        'API endpoints' => $countFiles('api'),
        'backend source files' => $countFiles('includes/backend/src'),
        'templates' => $countFiles('templates/default/inc'),
        'stylesheets' => $countFiles('templates/default/css', 'css'),
        'scripts' => $countFiles('templates/default/js', 'js'),
        'retired forwarders' => $countFiles('includes/commerce-core'),
    ],
    'verification' => [
        'portable_baseline' => 'C:\\xampp\\php\\php.exe tests\\CommerceCore\\run.php --portable --keep-going',
        'compat_gate' => 'C:\\xampp\\php\\php.exe dev\\fast.php compat',
        'targeted' => 'C:\\xampp\\php\\php.exe dev\\fast.php test <keyword>',
        'unit_filtered' => 'C:\\xampp\\php\\php.exe dev\\fast.php unit <keyword>',
        'lint' => 'C:\\xampp\\php\\php.exe dev\\fast.php lint',
        'full_verify' => 'C:\\xampp\\php\\php.exe dev\\verify.php',
        'browser' => 'npx playwright test --reporter=line',
        'palette_rebuild' => 'C:\\xampp\\php\\php.exe dev\\tools\\template-frames.php default && C:\\xampp\\php\\php.exe dev\\tools\\template-palettes.php default',
        'external_schema_suites' => $external,
    ],
    'domains' => [],
];

foreach ($domains as $domain) {
    $backend = [];
    foreach ($domain['backend'] ?? [] as $path) $backend = array_merge($backend, $expand($path));
    $views = [];
    foreach ($domain['views'] ?? [] as $path) $views = array_merge($views, $expand($path));
    $offline = [];
    foreach ($domain['tests'] ?? [] as $path) {
        if (strpos($path, 'dev/tests/') !== 0 || !is_file($root . '/' . $path)) {
            fwrite(STDERR, 'The taxonomy names a fixture that is not an offline fixture: ' . $path . "\n");
            exit(1);
        }
        $offline[] = $path;
    }
    [$named, $related] = $suitesFor($domain['id'], $domain['backend'] ?? []);
    $index['domains'][] = [
        'id' => $domain['id'],
        'title' => $domain['title'],
        'summary' => $domain['summary'],
        'public' => $domain['public'] ?? [],
        'admin' => $domain['admin'] ?? [],
        'api' => $domain['api'] ?? [],
        'backend' => $backend,
        'views' => $views,
        'unit_suites' => $named,
        'related_unit_suites' => $related,
        'offline_fixtures' => $offline,
        'commands' => [
            'test' => 'C:\\xampp\\php\\php.exe dev\\fast.php test ' . $domain['command'],
            'unit' => $named ? 'C:\\xampp\\php\\php.exe dev\\fast.php unit ' . $domain['command'] : null,
        ],
        'docs' => $domain['docs'] ?? [],
    ];
}

// The index is stamped with the moment the workspace it describes was last
// touched, not with the moment it was generated: a stamp that moves on every
// run would make the index look stale when it is not.
$newest = 0;
$referenced = [$root . '/dev/tools/ai-project-domains.php'];
foreach ($index['domains'] as $domain) {
    foreach (['public', 'admin', 'api', 'backend', 'views', 'docs'] as $group) {
        foreach ($domain[$group] ?? [] as $path) $referenced[] = $root . '/' . $path;
    }
    foreach (array_merge($domain['offline_fixtures'] ?? [], $domain['unit_suites'] ?? []) as $path) {
        $referenced[] = $root . '/' . $path;
    }
}
foreach ($referenced as $file) {
    if (is_file($file)) $newest = max($newest, (int)filemtime($file));
}
$index['generated_at'] = gmdate('c', $newest > 0 ? $newest : time());
$index['workspace_touched_at'] = gmdate('c', $newest > 0 ? $newest : time());

$json = json_encode($index, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
$jsonFile = $root . '/docs/ai-project-index.json';
$mapFile = $root . '/docs/AI_FAST_MAP.md';

/** The generated inventory of the map. */
$lines = [];
$lines[] = '<!-- BEGIN GENERATED: ai-project-index (dev/tools/ai-project-index.php) -->';
$lines[] = '';
$lines[] = '| Domain | Public / API | Administration | Backend authority | Views | Prove with |';
$lines[] = '| :--- | :--- | :--- | :--- | :--- | :--- |';
foreach ($index['domains'] as $domain) {
    $cell = static function (array $paths): string {
        if (!$paths) return '—';
        $shown = array_slice($paths, 0, 3);
        $rest = count($paths) - count($shown);
        $list = implode('<br>', array_map('strval', $shown));
        if ($rest > 0) $list .= '<br>… and ' . $rest . ' more';
        return $list;
    };
    $short = static function (string $command): string {
        $position = strpos($command, 'dev\\fast.php ');
        return $position === false ? $command : substr($command, $position);
    };
    $prove = '`fast.php ' . $short(str_replace('C:\\xampp\\php\\php.exe dev\\fast.php ', '', $domain['commands']['test'])) . '`';
    if ($domain['commands']['unit'] !== null) {
        $prove .= '<br>`fast.php ' . $short(str_replace('C:\\xampp\\php\\php.exe dev\\fast.php ', '', $domain['commands']['unit'])) . '`';
    }
    $lines[] = '| **' . $domain['title'] . '**<br>`' . $domain['id'] . '` | ' . $cell(array_merge($domain['public'], $domain['api']))
        . ' | ' . $cell($domain['admin']) . ' | ' . $cell($domain['backend'])
        . ' | ' . $cell($domain['views']) . ' | ' . $prove . ' |';
}
$lines[] = '';
$lines[] = '### 1.1 The entry points, by surface';
$lines[] = '';
$lines[] = '| Surface | Where it lives | Files |';
$lines[] = '| :--- | :--- | :--- |';
$surfaceWhere = [
    'public pages' => '`modules/**`',
    'administration modules' => '`admincp/modules/**`',
    'administration helpers' => '`admincp/inc/*.php`',
    'API endpoints' => '`api/**`',
    'backend source files' => '`includes/backend/src/**`',
    'templates' => '`templates/default/inc/**`',
    'stylesheets' => '`templates/default/css/**`',
    'scripts' => '`templates/default/js/**`',
    'retired forwarders' => '`includes/commerce-core/**` (alias only)',
];
foreach ($index['surfaces'] as $surface => $files) {
    $lines[] = '| ' . ucfirst($surface) . ' | ' . ($surfaceWhere[$surface] ?? '') . ' | ' . $files . ' |';
}
$lines[] = '';
$lines[] = '**Counts at generation time:** ' . $index['counts']['domains'] . ' domains · '
    . $index['counts']['portable_unit_suites'] . ' portable unit suites ('
    . $index['counts']['external_schema_suites'] . ' external-schema suites not run) · '
    . $index['counts']['offline_fixtures'] . ' offline fixtures, '
    . $index['counts']['offline_plan_fixtures'] . ' of them in the release plan · '
    . $index['counts']['backend_source_files'] . ' backend source files.';
$lines[] = '';
$lines[] = '<!-- END GENERATED: ai-project-index -->';
$block = implode("\n", $lines);

$map = (string)file_get_contents($mapFile);
$pattern = '/<!-- BEGIN GENERATED: ai-project-index.*?<!-- END GENERATED: ai-project-index -->/s';
if (!preg_match($pattern, $map)) {
    fwrite(STDERR, "The map has no generated index block.\n");
    exit(1);
}
$updated = preg_replace($pattern, str_replace('$', '\\$', $block), $map, 1);

if ($check) {
    $changed = [];
    if (!is_file($jsonFile) || (string)file_get_contents($jsonFile) !== $json) $changed[] = 'docs/ai-project-index.json';
    if ($updated !== $map) $changed[] = 'docs/AI_FAST_MAP.md';
    if ($changed) {
        fwrite(STDERR, "The project index is stale: " . implode(', ', $changed) . "\n");
        exit(1);
    }
    echo "PASS: The project index is current.\n";
    exit(0);
}

file_put_contents($jsonFile, $json);
file_put_contents($mapFile, $updated);
echo 'PASS: ' . count($index['domains']) . " domains indexed. docs/ai-project-index.json and the generated block of docs/AI_FAST_MAP.md are current.\n";
