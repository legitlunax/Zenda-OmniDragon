<?php
declare(strict_types=1);
/** Isolated activation review: the draft's capability and limit decisions must be visible before activation. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

// The runtime authority currently in force, as the legacy profile publishes it.
define('WEBENGINE_GAME_CAPABILITIES', ['shared' => true, 'legacy_only' => true, 'legacy_off' => false]);
define('WEBENGINE_GAME_LIMITS', ['guild_members' => 40]);

$settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'GameFixture',
    'SQL_DB_2_NAME' => 'GameFixture', 'SQL_USE_2_DB' => false, 'SQL_PASSWORD_ENCRYPTION' => 'none',
    'password_max_len' => 10, 'username_max_len' => 10];
$mappings = ['_TBL_MI_' => 'Logins', '_CLMN_USERNM_' => 'Login', '_CLMN_PASSWD_' => 'Secret', '_CLMN_MEMBID_' => 'MemberId',
    '_TBL_MS_' => 'Sessions', '_CLMN_CONNSTAT_' => 'Connected', '_TBL_CHR_' => 'Heroes', '_CLMN_CHR_NAME_' => 'Hero',
    '_CLMN_CHR_ACCID_' => 'Owner', '_CLMN_CHR_CLASS_' => 'Job', '_CLMN_CHR_LVL_' => 'ExperienceLevel', '_CLMN_CHR_RSTS_' => 'Rebirth'];
$catalog = [];
foreach (['_TBL_MI_' => ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_'],
    '_TBL_MS_' => ['_CLMN_CONNSTAT_'],
    '_TBL_CHR_' => ['_CLMN_CHR_NAME_', '_CLMN_CHR_ACCID_', '_CLMN_CHR_CLASS_', '_CLMN_CHR_LVL_', '_CLMN_CHR_RSTS_']] as $table => $keys) {
    $columns = [];
    foreach ($keys as $key) $columns[$key] = ['label' => $key];
    $catalog[$table] = ['label' => $table, 'connection' => $table === '_TBL_CHR_' ? 'MuOnline' : 'Me_MuOnline',
        'table' => ['key' => $table], 'columns' => $columns];
}
$contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings, 'catalog' => $catalog,
    'adapter' => ['name' => 'Reviewed custom', 'commerce_family' => 'unconfigured', 'capabilities' => ['shared' => true, 'draft_only' => true]],
    'content' => [], 'capabilities' => ['shared' => true, 'draft_only' => true], 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];

// The pure review, with the legacy authority supplied explicitly.
$review = AutoDraftRuntime::authorityReview($contract, ['shared' => true, 'legacy_only' => true, 'legacy_off' => false], ['guild_members' => 40]);
$check($review['capabilities']['granted'] === ['shared', 'draft_only'], 'The review lists the capabilities the draft grants.');
$check($review['capabilities']['omitted'] === ['legacy_only'], 'The review lists a granted capability the draft does not declare.');
$check($review['capabilities']['denied'] === [], 'The review does not report a capability the draft never granted.');
$check($review['capabilities']['added'] === ['draft_only'], 'The review lists a capability the current runtime does not grant.');
$check($review['limits']['granted'] === ['character_slots' => 1], 'The review lists the limits the draft declares.');
$check($review['limits']['omitted'] === ['guild_members'], 'The review lists a published limit the draft does not declare.');
$check($review['limits']['changed'] === [], 'The review reports no changed limit when the draft declares none of them.');
$check(count($review['warnings']) === 2, 'The review warns about the omitted capability and the omitted limit.');
$check(strpos(implode(' ', $review['warnings']), 'legacy_only') !== false && strpos(implode(' ', $review['warnings']), 'guild_members') !== false,
    'The warnings name the capability and limit that change.');
$empty = AutoDraftRuntime::authorityReview($contract, [], []);
$check($empty['warnings'] === [] && $empty['capabilities']['omitted'] === [] && $empty['limits']['omitted'] === [],
    'A review without a published legacy authority reports no difference.');
$disabled = $contract;
$disabled['capabilities'] = ['shared' => false, 'draft_only' => true];
$disabled['adapter']['capabilities'] = $disabled['capabilities'];
$denied = AutoDraftRuntime::authorityReview($disabled, ['shared' => true, 'legacy_only' => true], ['guild_members' => 40]);
$check($denied['capabilities']['denied'] === ['shared'] && $denied['capabilities']['omitted'] === ['legacy_only'],
    'The review separates an explicitly disabled capability from an omitted one.');

// The inspection report carries the review, so the operator sees it before activation.
$metadata = ['MuOnline' => [], 'Me_MuOnline' => []];
foreach ($catalog as $group) foreach ($group['columns'] as $key => $column) {
    $row = ['table_name' => $mappings[$group['table']['key']], 'column_name' => $mappings[$key]];
    if ($row['table_name'] === $mappings['_TBL_MI_'] && in_array($row['column_name'], [$mappings['_CLMN_PASSWD_'], $mappings['_CLMN_USERNM_']], true)) {
        $row += ['data_type' => 'varchar', 'max_length' => 32];
    }
    $metadata[$group['connection']][] = $row;
}
$fetch = static function(string $logical) use (&$metadata): array { return $metadata[$logical] ?? []; };
$report = AutoDraftRuntime::inspect($contract, $settings, $fetch);
$check(isset($report['authority']['capabilities']) && isset($report['authority']['limits']), 'The inspection report carries the authority review.');
$check($report['warnings'] === $report['authority']['warnings'] && count($report['warnings']) === 2,
    'The inspection report exposes the review warnings for the activation screen.');
$check(!in_array('The draft password codec (sha256) does not match the deployment password format (none).', $report['errors'], true),
    'A draft without a codec declaration raises no codec error.');

// A declared codec that contradicts the deployment is an activation error, not a runtime surprise.
$declared = $contract;
$declared['codec'] = ['password' => ['mode' => 'sha256', 'case_sensitive' => false]];
$codecReport = AutoDraftRuntime::inspect($declared, $settings, $fetch);
$check(in_array('The draft password codec (sha256) does not match the deployment password format (none).', $codecReport['errors'], true),
    'A declared codec that contradicts the deployment blocks the activation review.');
$check(!$codecReport['ok'], 'The activation review fails when the declared codec contradicts the deployment.');
$check(($codecReport['authority']['codec']['mode'] ?? null) === 'sha256' && ($codecReport['authority']['codec']['deployment_mode'] ?? null) === 'none',
    'The review reports the declared and deployment password formats.');
$matching = $contract;
$matching['codec'] = ['password' => ['mode' => 'none', 'case_sensitive' => true]];
$matchingReport = AutoDraftRuntime::inspect($matching, $settings, $fetch);
$check(!in_array('The draft password codec (none) does not match the deployment password format (none).', $matchingReport['errors'], true),
    'A declared codec that matches the deployment raises no codec error.');
$check(($matchingReport['authority']['codec']['case_sensitive'] ?? null) === true, 'The review reports the declared comparison decision.');
echo 'PASS: ' . $checks . " activation authority review checks. Synthetic contract and metadata only; no installed configuration or database writes.\n";
