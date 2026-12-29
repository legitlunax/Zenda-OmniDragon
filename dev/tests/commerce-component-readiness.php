<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * The commerce component readiness, the mapping normalisation and the panels
 * that are gone.
 *
 * The Commerce Core administration used to configure commerce by itself, and
 * four panels carried that second setup surface: the deployment settings and
 * approvals panel, the guided setup preview, the component readiness panel and
 * the compatibility panel. The universal draft owns the setup now, so those
 * panels are deleted and the models they read - the component readiness and
 * the mapping normalisation - kept their own suites.
 *
 * This fixture keeps that coverage at the workspace level: it proves that the
 * retired panels stay retired, that nothing routes them again, that the
 * mapping the universal draft uses is normalised rather than trusted, and that
 * the component readiness reports what it can prove and nothing it cannot.
 *
 * Synthetic only: no database, no HTTP, no activation and no installed
 * configuration.
 */
require dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Database\Universal\Commerce\MappingValidator;
use WebEngine\Backend\Database\Universal\Commerce\Presets;

$checks = 0;
function componentCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}

// --- 1. The retired panels stay retired. -------------------------------------
$root = dirname(__DIR__, 2);
foreach (['setup.php', 'easy-setup.php', 'warnings.php', 'diagnostics.php'] as $panel) {
    componentCheck(!is_file($root . '/admincp/modules/commerce_core/' . $panel),
        'The retired Commerce Core panel is gone: ' . $panel);
}
// No production file routes a retired panel again. The test tree is allowed
// to name them: that is where the retirement is proved.
$orphans = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') continue;
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if (strpos($relative, 'tests/') === 0 || strpos($relative, 'dev/') === 0) continue;
    $source = (string)file_get_contents($file->getPathname());
    foreach (['commerce_core/setup.php', 'commerce_core/easy-setup.php', 'commerce_core/warnings.php', 'commerce_core/diagnostics.php'] as $orphan) {
        if (strpos($source, $orphan) !== false) $orphans[$relative][] = $orphan;
    }
}
componentCheck($orphans === [], 'No production file routes a retired Commerce Core panel: ' . json_encode($orphans));

// --- 2. The mapping the universal draft uses is normalised, not trusted. ------
$preset = Presets::defaults('muemu');
$normalised = MappingValidator::validate($preset);
componentCheck($normalised['profile'] === 'muemu', 'The validated mapping keeps the profile it was reviewed for.');
componentCheck($normalised['mappings']['character']['slots'] === 108,
    'The validated mapping keeps the reviewed character geometry.');
componentCheck($normalised['mappings']['warehouse']['slots'] === 120,
    'The validated mapping keeps the reviewed warehouse geometry.');
componentCheck($normalised['item_bytes'] === 16 && $normalised['codec'] === 'muemu-16',
    'The validated mapping keeps the reviewed item format.');

// A numeric field that an older administration form saved as text is
// normalised into the integer it always meant.
$asText = $preset;
$asText['mappings']['warehouse']['normal_slots'] = '120';
$normalisedText = MappingValidator::validate($asText);
componentCheck($normalisedText['mappings']['warehouse']['normal_slots'] === 120,
    'A normal region that was saved as text is normalised into an integer.');
componentCheck(is_int($normalisedText['mappings']['warehouse']['normal_slots']),
    'The normalised normal region is an integer, not a numeric string.');

// A partial nested block keeps the defaults instead of losing them.
$partial = $preset;
$partial['multi_warehouse'] = ['max_vaults' => 3];
$normalisedPartial = MappingValidator::validate($partial);
componentCheck($normalisedPartial['multi_warehouse']['max_vaults'] === 3,
    'A partial multi-vault block keeps the value the owner chose.');
componentCheck(isset($normalisedPartial['multi_warehouse']['model']),
    'A partial multi-vault block keeps the defaults it did not mention.');
componentCheck(isset($normalisedPartial['multi_warehouse']['chunking']['enabled']),
    'A partial multi-vault block keeps the nested chunking defaults.');

// What the mapping refuses, it refuses.
$refusals = [];
foreach ([
    'unknown entity' => ['mappings' => ['unknown_entity' => ['table' => 'X']]],
    'impossible geometry' => ['mappings' => ['warehouse' => ['slots' => 10, 'width' => 8, 'height' => 15, 'offset' => 0]]],
    'invalid item format' => ['item_bytes' => 17],
    'invalid activation flag' => ['enabled' => 'yes'],
] as $label => $change) {
    $broken = array_replace($preset, $change);
    $message = '';
    try {
        MappingValidator::validate($broken);
    } catch (\DomainException $error) {
        $message = $error->getMessage();
    }
    $refusals[$label] = $message;
    componentCheck($message !== '', 'The mapping refuses an ' . $label . '.');
}

// --- 3. The component readiness reports what it can prove. ------------------
if (!class_exists(\ZendaMod\CommerceCore\Admin\ComponentReadiness::class)) {
    throw new RuntimeException('FAIL: the component readiness model is missing.');
}
$components = \ZendaMod\CommerceCore\Admin\ComponentReadiness::components();
componentCheck(count($components) === 7, 'All seven registered commerce modules are represented.');
componentCheck(array_keys($components) === ['webshop', 'market', 'workshop', 'store', 'rewards', 'lottery', 'gifts'],
    'The report covers the features Commerce Core administers.');
$unknown = \ZendaMod\CommerceCore\Admin\ComponentReadiness::overview([], [], null, []);
foreach ($unknown as $module => $row) {
    componentCheck($row['state'] === 'not_verified',
        'Absent evidence stays unknown for ' . $module . '.');
}
$settings = ['enabled' => true, 'subsystems' => ['storage' => true, 'economy' => true, 'recipes' => true]];
$validation = ['compatible' => true, 'subsystems' => [], 'serial' => ['allocation_allowed' => true],
    'diagnostics' => ['ok' => true, 'read_only' => false, 'checks' => [['code' => 'fixture', 'ok' => true]]]];
foreach ($settings['subsystems'] as $name => $enabled) $validation['subsystems'][$name] = ['compatible' => true];
$evidence = array_fill_keys(array_keys($components), ['verified' => true, 'catalog' => true]);
$ready = \ZendaMod\CommerceCore\Admin\ComponentReadiness::overview($settings, $validation, [['status' => 'APPLIED']], $evidence);
foreach ($ready as $module => $row) {
    componentCheck($row['state'] === 'ready',
        'Complete positive evidence reports configuration readiness for ' . $module . '.');
}
$disabled = $settings;
$disabled['enabled'] = false;
$blocked = \ZendaMod\CommerceCore\Admin\ComponentReadiness::overview($disabled, $validation, [['status' => 'APPLIED']], $evidence);
componentCheck($blocked['webshop']['state'] === 'blocked',
    'A disabled commerce blocks the Webshop.');
componentCheck($blocked['lottery']['state'] === 'ready',
    'A disabled commerce does not block an independent native feature.');

echo 'PASS: ' . $checks . " mapping normalisation, component readiness and retired panel checks. Synthetic configuration only; no SQL, HTTP or activation.\n";
