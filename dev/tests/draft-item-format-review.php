<?php
declare(strict_types=1);
/**
 * The activation review shows the item format decision.
 *
 * The binary cell width decides how every stored item blob is read, so the
 * review states what the draft declares and reports the difference when the
 * published format would be replaced or dropped. The published values are
 * read through their one reader, so the review cannot answer from a second
 * source.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PublishedAuthority;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

$mode = (string)($argv[1] ?? '');
if ($mode === 'published') {
    // The published authority of an activated draft that declares a format.
    define('WEBENGINE_GAME_ITEM_FORMAT', ['item_bytes' => 10, 'codec_family' => 'kayito97k-10', 'layout_id' => null]);
    define('WEBENGINE_GAME_CAPABILITIES', ['shared' => true]);
    define('WEBENGINE_GAME_LIMITS', ['guild_members' => 40]);
    $check(PublishedAuthority::itemFormat() !== null, 'The published authority reports the item format.');
    echo json_encode(['format' => PublishedAuthority::itemFormat()], JSON_THROW_ON_ERROR);
    exit;
}

$settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'GameFixture',
    'SQL_DB_2_NAME' => 'AccountFixture', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3];
$mappings = ['_TBL_MI_' => 'Logins', '_CLMN_USERNM_' => 'Login', '_CLMN_PASSWD_' => 'Secret', '_CLMN_MEMBID_' => 'MemberId',
    '_TBL_MS_' => 'Sessions', '_CLMN_CONNSTAT_' => 'Connected', '_TBL_CHR_' => 'Heroes', '_CLMN_CHR_NAME_' => 'Hero'];
$catalog = [];
foreach (['_TBL_MI_' => ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_'],
    '_TBL_MS_' => ['_CLMN_CONNSTAT_'],
    '_TBL_CHR_' => ['_CLMN_CHR_NAME_']] as $table => $keys) {
    $columns = [];
    foreach ($keys as $key) $columns[$key] = ['label' => $key];
    $catalog[$table] = ['label' => $table, 'connection' => $table === '_TBL_CHR_' ? 'MuOnline' : 'Me_MuOnline',
        'table' => ['key' => $table], 'columns' => $columns];
}
$contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings, 'catalog' => $catalog,
    'adapter' => ['name' => 'Reviewed custom', 'commerce_family' => 'unconfigured', 'capabilities' => ['shared' => true]],
    'content' => [], 'capabilities' => ['shared' => true], 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];

// A draft without an item format states that it declares none.
$review = AutoDraftRuntime::authorityReview($contract, [], []);
$check($review['item_format']['declared'] === false, 'The review states that the draft declares no item format.');
$check($review['item_format']['item_bytes'] === null && $review['item_format']['codec'] === null,
    'The review reports no declared width or codec.');
$check($review['item_format']['omitted'] === false && $review['item_format']['changed'] === false,
    'The review reports no difference when no format is published.');

// A draft with an item format states the reviewed width and codec.
$declared = $contract;
$declared['commerce'] = ['item_bytes' => 16, 'codec' => 'muemu-16'];
$declaredReview = AutoDraftRuntime::authorityReview($declared, [], []);
$check($declaredReview['item_format']['declared'] === true, 'The review states that the draft declares an item format.');
$check($declaredReview['item_format']['item_bytes'] === 16, 'The review reports the declared width.');
$check($declaredReview['item_format']['codec'] === 'muemu-16', 'The review reports the declared codec.');

// A published format that the draft replaces is reported as a change.
$publishedTen = ['item_bytes' => 10, 'codec_family' => 'kayito97k-10'];
$changed = AutoDraftRuntime::authorityReview($declared, [], [], $publishedTen);
$check($changed['item_format']['changed'] === true, 'The review reports a changed item format.');
$check($changed['item_format']['omitted'] === false, 'The review does not report an omitted item format when one is declared.');
$check($changed['item_format']['current_item_bytes'] === 10, 'The review reports the published width.');
$check(count($changed['warnings']) === 1, 'The review warns once about the changed item format.');
$check(strpos((string)$changed['warnings'][0], '16 byte item format') !== false
    && strpos((string)$changed['warnings'][0], '10 byte item format') !== false,
    'The warning names both cell widths.');

// A published format that the draft drops is reported as an omission.
$omitted = AutoDraftRuntime::authorityReview($contract, [], [], $publishedTen);
$check($omitted['item_format']['omitted'] === true, 'The review reports an omitted item format.');
$check($omitted['item_format']['changed'] === false, 'The review does not report a change when no format is declared.');
$check(count($omitted['warnings']) === 1, 'The review warns once about the omitted item format.');
$check(strpos((string)$omitted['warnings'][0], '10 byte cells') !== false,
    'The warning names the published cell width.');

// A draft that declares the published format changes nothing.
$same = $contract;
$same['commerce'] = ['item_bytes' => 10, 'codec' => 'kayito97k-10'];
$equal = AutoDraftRuntime::authorityReview($same, [], [], $publishedTen);
$check($equal['item_format']['changed'] === false && $equal['item_format']['omitted'] === false,
    'The review reports no difference for the published item format.');
$check($equal['warnings'] === [], 'The review warns about nothing when the item format does not change.');

// The inspection report carries the review, so the operator sees the format
// decision on the activation screen.
$metadata = ['MuOnline' => [], 'Me_MuOnline' => []];
foreach ($catalog as $group) foreach ($group['columns'] as $key => $column) {
    $row = ['table_name' => $mappings[$group['table']['key']], 'column_name' => $mappings[$key]];
    if ($row['table_name'] === $mappings['_TBL_MI_'] && in_array($row['column_name'], [$mappings['_CLMN_PASSWD_'], $mappings['_CLMN_USERNM_']], true)) {
        $row += ['data_type' => 'varchar', 'max_length' => 32];
    }
    $metadata[$group['connection']][] = $row;
}
$fetch = static function(string $logical) use (&$metadata): array { return $metadata[$logical] ?? []; };
$report = AutoDraftRuntime::inspect($declared, $settings, $fetch);
$check(($report['authority']['item_format']['declared'] ?? false) === true,
    'The inspection report carries the item format decision.');
$check((int)($report['authority']['item_format']['item_bytes'] ?? 0) === 16,
    'The inspection report carries the declared width.');

// The published values are read through their one reader, so the review
// reports what the runtime publishes rather than a second copy of it.
$process = proc_open([PHP_BINARY, __FILE__, 'published'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
if (!is_resource($process)) throw new RuntimeException('Cannot start the isolated published authority mode.');
fclose($pipes[0]);
$output = stream_get_contents($pipes[1]); fclose($pipes[1]);
$errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
if (proc_close($process) !== 0 || trim($errors) !== '') {
    throw new RuntimeException('FAIL: The isolated published authority mode failed: ' . $output . $errors);
}
$published = json_decode(trim($output), true, 64, JSON_THROW_ON_ERROR);
$check((int)($published['format']['item_bytes'] ?? 0) === 10,
    'The published authority reports the published cell width.');

echo 'PASS: ' . $checks . " draft item format review checks. Synthetic contract and no database.\n";
