<?php
declare(strict_types=1);
/**
 * Schema identity: the activated draft is the authority the schema identity
 * binds to, and the legacy profile selection is not.
 *
 * The schema identity names the player and guild profile caches and the
 * rankings' definition stamp. Under a legacy installation the profile id is
 * part of it, because the profile decides the interpretation there. Under an
 * activated draft the profile selection is not an authority any more, so the
 * identity binds to the draft's own decisions instead, and the profile id
 * leaves it.
 *
 * The modes run in separate processes because PHP constants cannot be
 * redefined. The parent compares the identities the modes report.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\Schema;
use WebEngine\Backend\Game\ServerModes;

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

if ((string)($argv[1] ?? '') === '') {
    // Parent: every mode runs in its own process, because PHP constants
    // cannot be redefined. The parent compares the reported identities.
    $failed = [];
    $reported = [];
    foreach (['legacy', 'legacy-renamed', 'draft', 'draft-renamed', 'draft-capabilities', 'draft-content'] as $child) {
        $process = proc_open([PHP_BINARY, __FILE__, $child], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start isolated schema identity mode: ' . $child);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        if (proc_close($process) !== 0 || trim($errors) !== '') { $failed[] = $child . ': ' . trim($output . ' ' . $errors); continue; }
        $reported[$child] = json_decode(trim($output), true, 64, JSON_THROW_ON_ERROR);
        $checks += (int)($reported[$child]['checks'] ?? 0);
    }
    if ($failed !== []) throw new RuntimeException('FAIL: ' . implode(' | ', $failed));
    if (($reported['legacy']['fingerprint'] ?? '') === ($reported['legacy-renamed']['fingerprint'] ?? '')) {
        throw new RuntimeException('FAIL: The legacy profile selection is not part of a legacy schema identity.');
    }
    ++$checks;
    if (($reported['draft']['fingerprint'] ?? '') !== ($reported['draft-renamed']['fingerprint'] ?? '')) {
        throw new RuntimeException('FAIL: The legacy profile selection is part of a drafted schema identity.');
    }
    ++$checks;
    if (($reported['draft']['fingerprint'] ?? '') === ($reported['draft-capabilities']['fingerprint'] ?? '')) {
        throw new RuntimeException('FAIL: The draft capabilities are not part of a drafted schema identity.');
    }
    ++$checks;
    if (($reported['draft']['fingerprint'] ?? '') !== ($reported['draft-content']['fingerprint'] ?? '')) {
        throw new RuntimeException('FAIL: The draft content is part of a drafted schema identity.');
    }
    ++$checks;
    echo 'PASS: ' . $checks . " draft schema identity checks across six isolated modes. Synthetic configuration and no database.\n";
    exit;
}

$mode = (string)($argv[1] ?? '');
if (!in_array($mode, ['legacy', 'legacy-renamed', 'draft', 'draft-renamed', 'draft-capabilities', 'draft-content'], true)) {
    throw new RuntimeException('Unknown schema identity mode.');
}

$webengine = [];
require $root . '/includes/config/compatibility.php';
$registered = $webengine['file_compatibility'];

$settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'FixtureGame',
    'SQL_DB_2_NAME' => 'FixtureAccount', 'SQL_USE_2_DB' => true,
    'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3,
    'SQL_PASSWORD_ENCRYPTION' => 'none', 'password_max_len' => 10, 'username_max_len' => 10];

$mappings = ['_TBL_MI_' => 'Draft_Logins', '_CLMN_USERNM_' => 'DraftLogin', '_CLMN_PASSWD_' => 'DraftPassword',
    '_CLMN_MEMBID_' => 'DraftMemberId', '_TBL_MS_' => 'Draft_Status', '_CLMN_CONNSTAT_' => 'DraftConnectStat',
    '_TBL_CHR_' => 'Draft_Heroes', '_CLMN_CHR_NAME_' => 'DraftHero'];
$catalog = [];
foreach (['_TBL_MI_' => ['_CLMN_USERNM_', '_CLMN_PASSWD_', '_CLMN_MEMBID_'],
    '_TBL_MS_' => ['_CLMN_CONNSTAT_'], '_TBL_CHR_' => ['_CLMN_CHR_NAME_']] as $table => $keys) {
    $columns = [];
    foreach ($keys as $key) $columns[$key] = ['label' => $key];
    $catalog[$table] = ['label' => $table, 'connection' => 'Me_MuOnline', 'table' => ['key' => $table], 'columns' => $columns];
}
$capabilities = ['resets' => true];
if ($mode === 'draft-capabilities') $capabilities = ['resets' => true, 'legacy_inventory_decoder' => true];
$content = ['character_class' => [0 => ['Class 0']]];
if ($mode === 'draft-content') $content = ['character_class' => [0 => ['Renamed Class 0']]];
$contract = ['version' => 1, 'target' => AutoDraftRuntime::target($settings), 'mappings' => $mappings, 'catalog' => $catalog,
    'adapter' => ['name' => 'Reviewed standalone contract', 'commerce_family' => 'unconfigured', 'capabilities' => $capabilities],
    'content' => $content, 'capabilities' => $capabilities, 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];

$directory = sys_get_temp_dir() . '/omni-schema-identity-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $repository = new Repository($directory);
    $profile = ($mode === 'legacy-renamed' || $mode === 'draft-renamed') ? 'spk' : 'xteam';
    $stored = array_replace($settings, ['server_files' => $profile]);
    if (strpos($mode, 'draft') === 0) $stored['game_autodraft'] = ['active' => $contract];
    $repository->save('webengine', $stored);

    if (strpos($mode, 'draft') === 0) {
        // The activated draft publishes the authority the identity binds to.
        (new AutoDraftRuntime($repository))->load();
        $modes = new ServerModes($root, $repository, $registered);
        // A server profile is not an authority beside the draft, so it cannot
        // be activated or selected while the draft is in force.
        $fetcher = static function (string $connection): array { return []; };
        $refusal = '';
        try { $modes->activate($profile, $modes->revision(), $fetcher); }
        catch (DomainException $error) { $refusal = $error->getMessage(); }
        $check(strpos($refusal, 'compatibility authority') !== false,
            'A server profile cannot be activated beside an activated draft.');
        $refusal = '';
        try { $modes->selectRegistered($profile, $modes->revision()); }
        catch (DomainException $error) { $refusal = $error->getMessage(); }
        $check(strpos($refusal, 'compatibility authority') !== false,
            'A registered profile cannot be selected beside an activated draft.');
        // The explicit rollback restores the profile path.
        $runtime = new AutoDraftRuntime($repository);
        $runtime->deactivate($runtime->revision());
        $check(!$runtime->enabled(), 'The explicit rollback removes the activated draft.');
        $refusal = '';
        try { $modes->activate($profile, $modes->revision(), $fetcher); }
        catch (DomainException $error) { $refusal = $error->getMessage(); }
        $check(strpos($refusal, 'compatibility authority') === false,
            'The profile activation is available again after the rollback.');
    }

    $identity = array_replace($settings, ['server_files' => $profile]);
    echo json_encode(['fingerprint' => Schema::fingerprint($identity), 'server_files' => $profile, 'checks' => $checks], JSON_THROW_ON_ERROR);
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) @unlink($file);
    @rmdir($directory);
}
