<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/install/lib/SetupAccess.php';
require_once dirname(__DIR__, 2).'/install/lib/SetupConfig.php';
require_once dirname(__DIR__, 2).'/install/lib/SetupRuntime.php';
require_once dirname(__DIR__, 2).'/includes/backend/src/Game/PasswordCodec.php';

$checks = 0;
function reusableSetupCheck(bool $condition, string $label): void
{ global $checks; if (!$condition) throw new RuntimeException('FAIL: '.$label); $checks++; }
function reusableSetupReject(callable $work, string $label, string $class = RuntimeException::class): void
{
    try { $work(); } catch (Throwable $error) { reusableSetupCheck($error instanceof $class, $label); return; }
    throw new RuntimeException('Expected rejection: '.$label);
}
// The same scalar contract as the loader, supplied without starting any installed session.
function setupScalar($source, $key, $default = '')
{
    $value = $source[$key] ?? $default;
    if (!is_scalar($value)) throw new InvalidArgumentException('Invalid form value.');
    return (string)$value;
}
final class dB
{
    public static array $constructed = [];
    public bool $dead;
    public function __construct($host, $port, $database, $username, $password, $driver)
    {
        self::$constructed[] = [$host, $port, $database, $username, $password, $driver];
        $this->dead = $database === 'SyntheticFailedDb';
    }
}

$root = sys_get_temp_dir().'/webengine-setup-security-'.bin2hex(random_bytes(8));
mkdir($root.'/includes/config', 0700, true);
$env = [];
foreach (array_merge(SetupRuntime::ENV_KEYS, ['SQL_ENABLE_MD5']) as $key) {
    $env[$key] = getenv('WEBENGINE_'.$key);
    putenv('WEBENGINE_'.$key);
}
function reusableSetupRemove(string $path): void
{
    if (!is_dir($path) || is_link($path)) { if (file_exists($path) || is_link($path)) unlink($path); return; }
    foreach (new DirectoryIterator($path) as $item) if (!$item->isDot()) reusableSetupRemove($item->getPathname());
    rmdir($path);
}
try {
    $access = new SetupAccess($root);
    reusableSetupCheck($access->state() === null && !$access->authorized(null), 'A fresh folder is locked until enabled from the server.');
    reusableSetupReject(static function() use ($access): void { $access->unlock(str_repeat('a',64)); }, 'Disabled setup rejects a syntactically valid key.');
    foreach ([0,4,121,'60'] as $minutes) reusableSetupReject(static function() use ($access,$minutes): void { $access->enable($minutes); }, 'Invalid expiration arguments cannot enable setup.', InvalidArgumentException::class);
    $key = $access->enable(5); $state = $access->state();
    reusableSetupCheck((bool)preg_match('/\A[a-f0-9]{64}\z/D', $key) && $state['expires'] >= time()+299, 'The server generates a random expiring key.');
    reusableSetupCheck($state['hash'] === hash('sha256',$key) && strpos(file_get_contents($root.'/includes/config/setup-access.json'), $key) === false, 'Only the setup key hash is persisted.');
    $grant = $access->unlock($key);
    reusableSetupCheck($access->authorized($grant), 'An unlocked session is authorized by its current server key.');
    $idle = $grant; $idle['last_seen'] = time()-1800;
    reusableSetupCheck(!$access->authorized($idle), 'A grant expires at the 30-minute inactivity boundary.');
    $expired = $grant; $expired['expires'] = time();
    reusableSetupCheck(!$access->authorized($expired), 'An expired grant cannot use a still-current key.');
    $changed = $grant; $changed['hash'] = str_repeat('b',64);
    reusableSetupCheck(!$access->authorized($changed), 'A mismatched grant hash is rejected.');
    $lease = $access->beginOperation($grant);
    reusableSetupReject(static function() use ($access,$grant): void { $access->beginOperation($grant); }, 'Authorization lock serializes setup mutations.');
    $access->consumeOperation($lease, $grant['hash']);
    flock($lease,LOCK_UN); fclose($lease);
    reusableSetupCheck($access->state() === null && !$access->authorized($grant), 'Completion consumes the key while holding authorization.');
    reusableSetupReject(static function() use ($access,$grant): void { $access->beginOperation($grant); }, 'Consumed authorization cannot begin a mutation.');
    $key = $access->enable(5); $grant = $access->unlock($key);
    for ($attempt=0; $attempt<10; $attempt++) reusableSetupReject(static function() use ($access): void { $access->unlock(str_repeat('f',64)); }, 'Incorrect keys consume the attempt budget.');
    reusableSetupReject(static function() use ($access,$key): void { $access->unlock($key); }, 'The attempt lockout also applies to the correct key.');
    $replacement = $access->enable(5);
    reusableSetupCheck(!$access->authorized($grant), 'Server-side key rotation revokes previous grants.');
    reusableSetupReject(static function() use ($access,$grant): void { $access->beginOperation($grant); }, 'Rotated authorization cannot begin a mutation.');
    reusableSetupReject(static function() use ($access,$grant): void { $access->disable($grant['hash']); }, 'A stale browser cannot disable a newly rotated key.');
    $grant = $access->unlock($replacement);
    $access->disable($grant['hash']);
    reusableSetupCheck(!$access->authorized($grant) && $access->state() === null, 'Completing/locking setup removes its key and revokes existing grants.');
    file_put_contents($root.'/includes/config/setup-access.json', '{bad json');
    reusableSetupCheck($access->state() === null && !$access->authorized($grant), 'Invalid access-state JSON fails closed.');
    unlink($root.'/includes/config/setup-access.json');

    $permanentKey = $access->enablePermanent(); $permanentState = $access->state();
    reusableSetupCheck($permanentState['expires'] === 0 && $permanentState['hash'] === hash('sha256',$permanentKey), 'Permanent keys have no timed expiration and remain hashed.');
    reusableSetupCheck(strpos(file_get_contents($root.'/includes/config/setup-access.json'),$permanentKey) === false, 'Permanent plaintext keys are never persisted.');
    $permanentGrant = $access->unlock($permanentKey);
    reusableSetupCheck($access->authorized($permanentGrant), 'Permanent credentials unlock a revocable browser session.');
    $incomplete = $permanentGrant; unset($incomplete['expires']);
    reusableSetupCheck(!$access->authorized($incomplete), 'Missing expiry cannot authorize a permanent grant.');
    $incomplete = $permanentGrant; unset($incomplete['generation']);
    reusableSetupCheck(!$access->authorized($incomplete), 'Missing generation cannot authorize a permanent grant.');
    $idlePermanent = $permanentGrant; $idlePermanent['last_seen'] = time()-1800;
    reusableSetupCheck(!$access->authorized($idlePermanent), 'Permanent credentials retain the browser inactivity boundary.');
    $corruptPermanent = $permanentState; $corruptPermanent['expires'] = -1;
    file_put_contents($root.'/includes/config/setup-access.json',json_encode($corruptPermanent));
    reusableSetupCheck($access->state() === null, 'Negative stored expiry fails closed.');
    $corruptPermanent = $permanentState; unset($corruptPermanent['generation']);
    file_put_contents($root.'/includes/config/setup-access.json',json_encode($corruptPermanent));
    reusableSetupCheck($access->state() === null, 'Permanent state without revocation generation fails closed.');
    file_put_contents($root.'/includes/config/setup-access.json',json_encode($permanentState));
    $permanentLease = $access->beginOperation($permanentGrant);
    $access->consumeOperation($permanentLease,$permanentGrant['hash']);
    flock($permanentLease,LOCK_UN); fclose($permanentLease);
    $closedPermanent = $access->state();
    reusableSetupCheck($closedPermanent['hash'] === $permanentState['hash'] && $closedPermanent['expires'] === 0 && $closedPermanent['generation'] !== $permanentState['generation'], 'Permanent completion closes sessions without deleting the key.');
    reusableSetupCheck(!$access->authorized($permanentGrant), 'Permanent completion revokes every prior grant.');
    $reusedGrant = $access->unlock($permanentKey);
    reusableSetupCheck($access->authorized($reusedGrant), 'The same permanent key reopens setup after completion.');
    reusableSetupReject(static function() use ($access,$permanentGrant): void { $access->close($permanentGrant); }, 'A stale session cannot close sessions from a later generation.');
    reusableSetupCheck($access->authorized($reusedGrant), 'Rejected stale lock leaves current sessions authorized.');
    $access->close($reusedGrant);
    reusableSetupCheck(!$access->authorized($reusedGrant) && $access->state()['hash'] === $permanentState['hash'], 'Browser locking retains permanent credentials and revokes sessions.');
    $reusedGrant = $access->unlock($permanentKey);
    reusableSetupCheck($access->authorized($reusedGrant), 'Permanent credentials remain reusable after browser locking.');
    $access->disable($reusedGrant['hash']);
    reusableSetupCheck($access->state() === null && !$access->authorized($reusedGrant), 'Explicit revocation removes a permanent key.');

    $config = new SetupConfig($root);
    $defaults = ['admins'=>['templateadmin'=>100], 'server_name'=>'Synthetic Mu', 'cron_api_key'=>'static-template-key', 'custom'=>['retained'=>true]];
    file_put_contents($root.'/includes/config/webengine.json.default', json_encode($defaults));
    $first = $config->defaults(); $second = $config->defaults();
    reusableSetupCheck(!isset($first['admins']) && $first['cron_api_key'] !== $defaults['cron_api_key'] && $first['cron_api_key'] !== $second['cron_api_key'], 'Fresh defaults omit template admins and generate a per-install cron secret.');
    reusableSetupCheck($config->read('webengine') === [] && $config->revision('webengine') === 'missing', 'Missing configuration is represented explicitly.');
    reusableSetupReject(static function() use ($config): void { $config->read('../outside'); }, 'Config paths are restricted to the three setup configuration files.', InvalidArgumentException::class);
    $original = ['admins'=>['ExistingOwner'=>100,'Moderator'=>1], 'server_name'=>'Original Mu', 'SQL_DB_PASS'=>'fixture-password', 'server_modes'=>['profiles'=>['private-custom'=>['activated'=>true]]], 'providers'=>['private'=>['secret'=>'fixture-provider-secret']], 'unknown_custom'=>['x'=>1]];
    file_put_contents($root.'/includes/config/webengine.json', json_encode($original));
    file_put_contents($root.'/includes/config/vipshop.json', json_encode(['currencies'=>['old'=>'credits:2'], 'products'=>['preserved'=>true]]));
    $revisions = $config->revisions();
    $backup = $config->save(['webengine'=>['server_name'=>'Updated Mu'], 'vipshop'=>['currencies'=>['old'=>'credits:2','points'=>'credits:7']]], $revisions);
    $saved = $config->read('webengine');
    reusableSetupCheck($saved['server_name'] === 'Updated Mu' && array_diff_key($saved,['server_name'=>true,'SQL_DB_PASS'=>true]) === array_diff_key($original,['server_name'=>true,'SQL_DB_PASS'=>true]) && $saved['SQL_DB_PASS'] === '' && $config->readSecrets()['SQL_DB_PASS'] === 'fixture-password', 'Setup preserves buyer settings and migrates credentials to private storage.');
    reusableSetupCheck(json_decode(file_get_contents($backup.'/webengine.json'),true) === $original, 'The private backup contains the exact prior configuration.');
    reusableSetupCheck($config->read('vipshop')['products'] === ['preserved'=>true], 'Updating currency references keeps existing shop products.');
    $before = file_get_contents($root.'/includes/config/webengine.json');
    reusableSetupReject(static function() use ($config,$revisions): void { $config->save(['webengine'=>['server_name'=>'Stale overwrite']],$revisions); }, 'Stale setup revisions cannot overwrite changes.');
    reusableSetupCheck(file_get_contents($root.'/includes/config/webengine.json') === $before, 'A stale save changes no configuration bytes.');
    file_put_contents($root.'/includes/config/voteshop.json', '{invalid');
    reusableSetupReject(static function() use ($config): void { $config->read('voteshop'); }, 'Corrupt current JSON is never silently replaced with defaults.');
    unlink($root.'/includes/config/voteshop.json');
    // Force a second-file rename failure after a successful first-file write; all resources are owned fixtures.
    unlink($root.'/includes/config/webengine.json'); mkdir($root.'/includes/config/webengine.json');
    file_put_contents($root.'/includes/config/voteshop.json', json_encode(['unchanged'=>'fixture']));
    $voteBefore = file_get_contents($root.'/includes/config/voteshop.json'); $revision = $config->revisions();
    reusableSetupReject(static function() use ($config,$revision): void { $config->save(['voteshop'=>['changed'=>true], 'webengine'=>['server_name'=>'Cannot write']],$revision); }, 'A second-file replacement failure rejects a multi-config save.');
    reusableSetupCheck(file_get_contents($root.'/includes/config/voteshop.json') === $voteBefore, 'A later config-write failure rolls back the earlier file exactly.');
    rmdir($root.'/includes/config/webengine.json');

    $base = ['SQL_DB_HOST'=>'127.0.0.1', 'SQL_DB_PORT'=>1433, 'SQL_DB_NAME'=>'FixtureGame', 'SQL_DB_2_NAME'=>'FixtureAccounts', 'SQL_DB_USER'=>'fixtureuser', 'SQL_DB_PASS'=>'fixture-password', 'SQL_PDO_DRIVER'=>3, 'SQL_USE_2_DB'=>true, 'SQL_ENABLE_MD5'=>false, 'SQL_PASSWORD_ENCRYPTION'=>'none', 'SQL_SHA256_SALT'=>'fixture-salt', 'server_files'=>'fixture'];
    $profiles = ['fixture'=>'Fixture Adapter'];
    $form = ['SQL_DB_HOST'=>'127.0.0.2','SQL_DB_PORT'=>'1434','SQL_DB_NAME'=>'FixtureGame2','SQL_DB_2_NAME'=>'FixtureAccounts2','SQL_DB_USER'=>'fixtureuser2','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>'2','SQL_PASSWORD_ENCRYPTION'=>'none','SQL_SHA256_SALT'=>'','SQL_USE_2_DB'=>'1','server_files'=>'fixture'];
    $patch = SetupRuntime::connectionPatch($form,$base,$profiles);
    $clearedLimits = ['username_min_len'=>'', 'username_max_len'=>'', 'password_min_len'=>'', 'password_max_len'=>''];
    $recoveredLimits = SetupRuntime::connectionPatch(array_replace($form, $clearedLimits), array_replace($base, $clearedLimits), $profiles);
    reusableSetupCheck($recoveredLimits['username_min_len'] === 4 && $recoveredLimits['username_max_len'] === 10 && $recoveredLimits['password_min_len'] === 4 && $recoveredLimits['password_max_len'] === 10, 'Cleared template, saved session and submitted limits recover without restarting setup.');
    $retainedLimits = SetupRuntime::connectionPatch(array_replace($form, $clearedLimits), array_replace($base, ['username_min_len'=>5,'username_max_len'=>12,'password_min_len'=>6,'password_max_len'=>20]), $profiles);
    reusableSetupCheck($retainedLimits['password_max_len'] === 20 && $retainedLimits['password_min_len'] === 6 && $retainedLimits['username_max_len'] === 12, 'Blank optional limits retain valid saved limits.');
    foreach ([['password_min_len'=>11,'password_max_len'=>10],['username_min_len'=>0],['password_max_len'=>129],['username_max_len'=>['invalid']]] as $limits) {
        reusableSetupReject(static function() use ($form,$limits,$base,$profiles): void { SetupRuntime::connectionPatch(array_replace($form,$limits),$base,$profiles); }, 'Invalid account length limits rejected before connection.', InvalidArgumentException::class);
    }
    reusableSetupCheck($patch['SQL_DB_PASS'] === $base['SQL_DB_PASS'] && $patch['SQL_SHA256_SALT'] === $base['SQL_SHA256_SALT'], 'Blank secret fields preserve existing SQL credentials and salt.');
    reusableSetupCheck($patch['SQL_DB_HOST'] === '127.0.0.2' && $patch['SQL_DB_PORT'] === '1434' && $patch['SQL_USE_2_DB'], 'Validated connection fields are retained in their compatible format.');
    putenv('WEBENGINE_SQL_DB_PASS=environment-fixture-secret'); putenv('WEBENGINE_SQL_DB_HOST=127.0.0.3');
    $environmentPatch = SetupRuntime::connectionPatch($form,$base,$profiles);
    reusableSetupCheck(!isset($environmentPatch['SQL_DB_PASS'],$environmentPatch['SQL_DB_HOST']) && SetupRuntime::effective(array_replace($base,$environmentPatch))['SQL_DB_PASS'] === 'environment-fixture-secret', 'Environment values remain authoritative and are never copied into saved patches.');
    putenv('WEBENGINE_SQL_DB_PASS'); putenv('WEBENGINE_SQL_DB_HOST');
    foreach (['SQL_DB_HOST'=>'server;Injected=value','SQL_DB_NAME'=>'name{bad}','SQL_DB_USER'=>"user\nname",'SQL_DB_PORT'=>'0','SQL_PDO_DRIVER'=>'9','SQL_DB_2_NAME'=>'','SQL_PASSWORD_ENCRYPTION'=>'unsupported','server_files'=>'unregistered'] as $field=>$invalid) {
        $malformed = array_replace($form,[$field=>$invalid]);
        reusableSetupReject(static function() use ($malformed,$base,$profiles): void { SetupRuntime::connectionPatch($malformed,$base,$profiles); }, 'Invalid connection/profile/password-format inputs fail before connection construction.', $field === 'SQL_PASSWORD_ENCRYPTION' ? DomainException::class : InvalidArgumentException::class);
    }
    $malformed = array_replace($form,['SQL_DB_HOST'=>['array']]);
    reusableSetupReject(static function() use ($malformed,$base,$profiles): void { SetupRuntime::connectionPatch($malformed,$base,$profiles); }, 'Array-valued form fields are rejected before connection construction.', InvalidArgumentException::class);
    $sha = array_replace($form,['SQL_PASSWORD_ENCRYPTION'=>'sha256']);
    $shaBase = array_replace($base,['SQL_SHA256_SALT'=>'']);
    reusableSetupReject(static function() use ($sha,$shaBase,$profiles): void { SetupRuntime::connectionPatch($sha,$shaBase,$profiles); }, 'SHA256 selection requires a configured salt.', DomainException::class);
    dB::$constructed = [];
    $connections = SetupRuntime::connections($base);
    reusableSetupCheck($connections['MuOnline'] !== $connections['Me_MuOnline'] && count(dB::$constructed) === 2 && dB::$constructed[1][2] === 'FixtureAccounts', 'Split game/account database selection uses the same supplied credentials and configured account database.');
    $shared = array_replace($base,['SQL_USE_2_DB'=>false]); dB::$constructed = [];
    $connections = SetupRuntime::connections($shared);
    reusableSetupCheck($connections['MuOnline'] === $connections['Me_MuOnline'] && count(dB::$constructed) === 1, 'Single-database setup shares its owning connection.');
    reusableSetupReject(static function() use ($base): void { SetupRuntime::connections(array_replace($base,['SQL_DB_NAME'=>'SyntheticFailedDb'])); }, 'Connection failures have a generic credential-safe error.');
    $registered = ['fixture'=>['name'=>'Fixture Adapter']];
    $profiles = SetupRuntime::profiles($registered,['server_modes'=>['profiles'=>['active-custom'=>['name'=>'Active Custom','base'=>'fixture','activated'=>true], 'pending-custom'=>['name'=>'Pending','base'=>'fixture','activated'=>false]]]]);
    reusableSetupCheck(isset($profiles['fixture'],$profiles['active-custom']) && !isset($profiles['pending-custom']), 'Only deployed adapters and activated custom profiles are selectable.');
    reusableSetupCheck(!function_exists('backend') && !defined('_TBL_MI_'), 'Helper tests never bootstrap tasks or global game mappings.');
    $repositorySource = file_get_contents(dirname(__DIR__,2).'/includes/backend/src/Config/Repository.php');
    foreach (SetupRuntime::ENV_KEYS as $key) reusableSetupCheck(strpos($repositorySource,"'".$key."'") !== false, 'Setup environment key is supported by the website '.$key);
} finally {
    foreach ($env as $key=>$value) { if ($value === false) putenv('WEBENGINE_'.$key); else putenv('WEBENGINE_'.$key.'='.$value); }
    reusableSetupRemove($root);
}
echo "PASS: $checks reusable setup access/config/runtime checks. Owned temporary files and synthetic connections only.\n";
