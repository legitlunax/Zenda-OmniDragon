<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Database\Universal\Commerce\MappingValidator;
use WebEngine\Backend\Commerce\Config\Settings;
use WebEngine\Backend\Database\Universal\Commerce\Diagnostics\ApprovalReview;
use WebEngine\Backend\Database\Universal\Commerce\TrustedItemContracts;

// Reading the approvals never boots the installed configuration and never
// opens a connection. The tool reads the settings file, because that is the
// only copy of them a reader can have without a database.
$options = getopt('', ['root:', 'settings:', 'json', 'help']);
if (isset($options['help'])) {
    echo "Usage: php dev/tools/commerce-approvals.php [--root=DIR] [--settings=FILE] [--json]\n";
    echo "Reports what every persisted approval of a Commerce Core deployment grants, and what it is matched against.\n";
    echo "It reads the settings file and the trusted registries. It opens no database and writes nothing.\n";
    exit(0);
}

$code = dirname(__DIR__, 2);
$root = rtrim(str_replace('\\', '/', (string)($options['root'] ?? $code)), '/');
$settingsFile = (string)($options['settings'] ?? $root . '/includes/config/commerce-core.json');

try {
    if (!is_file($settingsFile)) {
        throw new DomainException('The Commerce Core settings file is not present at ' . $settingsFile
            . '. A deployment that keeps its settings in the database has to be reviewed there.');
    }
    $raw = json_decode((string)file_get_contents($settingsFile), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($raw)) throw new DomainException('The Commerce Core settings file must hold an object.');

    $settings = Settings::validate(array_replace(Settings::defaults(), $raw));
    try {
        $adapterSettings = MappingValidator::validate($settings);
    } catch (Throwable $error) {
        // Settings that do not validate have no writer and no reviewed
        // contract. The review still reports what it can, and says so.
        $adapterSettings = $settings;
    }
    // The registries ship with the code. The deployment root only decides
    // where the settings file and the deployment's own records live.
    $layouts = TrustedItemContracts::layouts();
    $contracts = TrustedItemContracts::serialAllocators();

    $review = new ApprovalReview(
        $adapterSettings,
        is_array($contracts) ? $contracts : [],
        is_array($layouts) ? $layouts : [],
        ApprovalReview::inertRecords($root)
    );
    $result = $review->review();
    $result['settings_source'] = $settingsFile;

    if (isset($options['json'])) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        exit(0);
    }

    echo 'Commerce Core persisted approvals' . PHP_EOL;
    echo 'Profile: ' . $result['profile'] . '  Item bytes: ' . $result['item_bytes'] . '  Codec: ' . $result['codec'] . PHP_EOL;
    echo 'Settings: ' . $settingsFile . PHP_EOL . PHP_EOL;

    echo 'What a write requires' . PHP_EOL;
    foreach ($result['conditions'] as $condition) {
        $state = $condition['state'] === null ? 'unknown' : ($condition['state'] ? 'yes' : 'no');
        echo '  [' . str_pad($state, 7) . '] ' . str_pad($condition['id'], 22) . $condition['source'] . PHP_EOL;
        echo '             ' . $condition['detail'] . PHP_EOL;
    }
    echo PHP_EOL;

    echo 'What each persisted surface grants' . PHP_EOL;
    foreach ($result['approvals'] as $approval) {
        echo '  ' . $approval['surface'] . PHP_EOL;
        echo '    kind:     ' . $approval['kind'] . PHP_EOL;
        echo '    grants:   ' . $approval['grants'] . PHP_EOL;
        echo '    matched:  ' . $approval['matched_against'] . PHP_EOL;
        echo '    detail:   ' . $approval['detail'] . PHP_EOL;
    }
    echo PHP_EOL;

    echo 'Records that read like approvals and grant nothing' . PHP_EOL;
    if (!$result['inert_records']) {
        echo '  (none found)' . PHP_EOL;
    }
    foreach ($result['inert_records'] as $record) {
        $count = isset($record['entries']) ? (string)(int)$record['entries'] . ' entries' : 'entries not inspected';
        echo '  ' . $record['surface'] . ' (' . $count . ')' . PHP_EOL;
        echo '    grants:   ' . $record['grants'] . PHP_EOL;
        echo '    detail:   ' . $record['detail'] . PHP_EOL;
    }
    echo PHP_EOL;

    echo 'Verdict' . PHP_EOL;
    echo '  No persisted approval authorises a write on its own: '
        . ($result['verdict']['no_persisted_approval_authorises_a_write_alone'] ? 'yes' : 'no') . PHP_EOL;
    echo '  Serial allocation requires: ' . $result['verdict']['serial_requires'] . PHP_EOL;
    echo '  Reviewed allocator contracts: ' . (int)$result['verdict']['reviewed_contracts'] . PHP_EOL;
    echo '  Format evidence note: ' . (int)$result['verdict']['evidence_length'] . ' characters'
        . ' (the platform asks for at least ' . (int)$result['verdict']['evidence_minimum_length'] . ')' . PHP_EOL;
    echo PHP_EOL;
    echo 'This review approves nothing and measured no database. The live conditions stay unknown until they are measured.' . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
