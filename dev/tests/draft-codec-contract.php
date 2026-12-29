<?php
declare(strict_types=1);
/** Isolated draft codec contract: the draft declares password behavior and never carries a secret. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\PasswordCodec;

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function(callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};

$settings = ['SQL_DB_HOST' => 'fixture', 'SQL_DB_PORT' => 1433, 'SQL_DB_NAME' => 'GameFixture',
    'SQL_DB_2_NAME' => 'AccountFixture', 'SQL_USE_2_DB' => true, 'SQL_DB_USER' => '', 'SQL_DB_PASS' => '', 'SQL_PDO_DRIVER' => 3];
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
    'adapter' => ['name' => 'Reviewed custom', 'commerce_family' => 'unconfigured', 'capabilities' => ['resets' => true]],
    'content' => [], 'capabilities' => ['resets' => true], 'limits' => ['character_slots' => 1], 'gens_rank_mode' => 'ordinal'];
$deployment = ['SQL_PASSWORD_ENCRYPTION' => 'wzmd5', 'SQL_ENABLE_MD5' => true, 'SQL_SHA256_SALT' => 'deployment-secret'];

// A contract that declares nothing keeps every legacy deployment decision.
$undeclared = AutoDraftRuntime::codecContract($contract);
$check($undeclared === ['declared' => false, 'mode' => null, 'case_sensitive' => null],
    'A contract without a codec section declares no codec behavior.');

// The draft phase must not consult the ambient capability fallback at all.
$trap = static function(string $class): void {
    if ($class === 'WebEngine\\Backend\\Game\\Features') throw new LogicException('Forbidden fallback: ' . $class);
};
spl_autoload_register($trap, true, true);
try {
    $declared = $contract;
    $declared['codec'] = ['password' => ['mode' => 'wzmd5', 'case_sensitive' => true]];
    $resolved = AutoDraftRuntime::codecContract($declared);
    $check($resolved === ['declared' => true, 'mode' => 'wzmd5', 'case_sensitive' => true],
        'A declared codec reports its reviewed mode and comparison decision.');
    $check(!array_key_exists('salt', $resolved) && strpos((string)json_encode($resolved), 'deployment-secret') === false,
        'The resolved codec never carries secret material.');
    $codec = PasswordCodec::fromDraft($declared, $deployment);
    $check($codec->mode() === 'wzmd5', 'The draft codec keeps the deployment password format.');
    $comparison = $codec->sqlComparison('Password', 'secret', 'owner');
    $check(strpos($comparison['sql'], 'CONVERT(varbinary(max),Password)') !== false,
        'The declared comparison decision replaces the ambient capability default.');
    $check(!class_exists('WebEngine\\Backend\\Game\\Features', false),
        'A declared codec never loads the ambient capability fallback.');
    $explicit = $codec->sqlComparison('Password', 'secret', 'owner', false);
    $check(strpos($explicit['sql'], 'CONVERT(varbinary(max)') === false && strpos($explicit['sql'], 'Password = ') !== false,
        'An explicit per-call comparison still overrides the declared decision.');
    $reject(static function() use ($declared, $deployment): void {
        PasswordCodec::fromDraft($declared, ['SQL_PASSWORD_ENCRYPTION' => 'sha256', 'SQL_SHA256_SALT' => 'deployment-secret']);
    }, 'A declared codec mode that contradicts the deployment is rejected.');
    $salted = $declared;
    $salted['codec']['password']['salt'] = 'attempted';
    $reject(static function() use ($salted): void { AutoDraftRuntime::codecContract($salted); },
        'A codec section that carries a secret is rejected.');
    foreach ([['password' => ['mode' => 'invalid', 'case_sensitive' => true]], ['password' => ['mode' => 'wzmd5']],
        ['password' => ['mode' => 'wzmd5', 'case_sensitive' => 'yes']], ['password' => ['mode' => 'wzmd5', 'case_sensitive' => true], 'extra' => true],
        ['unexpected' => ['mode' => 'wzmd5', 'case_sensitive' => true]]] as $index => $codecSection) {
        $invalid = $contract;
        $invalid['codec'] = $codecSection;
        $reject(static function() use ($invalid): void { AutoDraftRuntime::codecContract($invalid); },
            'An invalid codec section is rejected: ' . $index);
    }
} finally {
    spl_autoload_unregister($trap);
}

// Legacy callers keep the deployment behavior when no codec is declared.
$legacy = PasswordCodec::fromDraft($contract, $deployment);
$legacySql = $legacy->sqlComparison('Password', 'secret', 'owner')['sql'];
$check($legacy->mode() === 'wzmd5' && $legacySql === 'Password = [dbo].[fn_md5](?, ?)',
    'An undeclared codec keeps the legacy deployment comparison behavior.');
$check(PasswordCodec::fromConfig($deployment)->sqlComparison('Password', 'secret', 'owner')['sql'] === 'Password = [dbo].[fn_md5](?, ?)',
    'The legacy codec construction is unchanged.');
$check(PasswordCodec::fromConfig($deployment, true)->sqlComparison('Password', 'secret', 'owner')['sql']
    === 'CONVERT(varbinary(max),Password) = CONVERT(varbinary(max),[dbo].[fn_md5](?, ?))',
    'An explicit codec comparison decision replaces the ambient capability default.');
$salted = PasswordCodec::fromConfig(['SQL_PASSWORD_ENCRYPTION' => 'sha256', 'SQL_SHA256_SALT' => 'deployment-secret']);
$check($salted->mode() === 'sha256' && strpos($salted->sqlValue('secret', 'owner')['sql'], 'CONVERT(binary(32)') !== false,
    'The deployment salt stays the only source of the password salt.');
echo 'PASS: ' . $checks . " draft codec contract checks. Synthetic contract and configuration only; no credentials, database or writes.\n";
