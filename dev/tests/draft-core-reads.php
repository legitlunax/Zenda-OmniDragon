<?php
declare(strict_types=1);
/** Isolated active-draft reads; SQLite only, never boots the installed website. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\ReadService;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\GameModule;

$checks = 0;
$check = static function(bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function(callable $operation, string $type, string $label) use ($check): void {
    try { $operation(); } catch (Throwable $error) { $check($error instanceof $type, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};
// Fresh process proves the reader never loads any profile/discovery/global fallback.
$trap = static function(string $class): void {
    if (in_array($class, ['WebEngine\\Backend\\Game\\Features', 'WebEngine\\Backend\\Game\\ServerModes',
        'WebEngine\\Backend\\Database\\Universal\\UniversalDatabaseManager'], true)) {
        throw new LogicException('Forbidden fallback: ' . $class);
    }
};
spl_autoload_register($trap, true, true);
$directory = sys_get_temp_dir() . '/omni-draft-core-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$previous = CapabilityRegistry::active();
try {
    $config = new Repository($directory);
    $settings = ['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
        'SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3];
    $mappings = ['_TBL_MI_'=>'Logins','_CLMN_USERNM_'=>'Login','_CLMN_PASSWD_'=>'Secret','_CLMN_MEMBID_'=>'MemberId',
        '_TBL_MS_'=>'Sessions','_CLMN_CONNSTAT_'=>'Connected','_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'Hero',
        '_CLMN_CHR_ACCID_'=>'Owner','_CLMN_CHR_CLASS_'=>'Job','_CLMN_CHR_LVL_'=>'ExperienceLevel','_CLMN_CHR_RSTS_'=>'Rebirth'];
    $catalog = [];
    foreach (['_TBL_MI_'=>['_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_MEMBID_'],
        '_TBL_MS_'=>['_CLMN_CONNSTAT_'],
        '_TBL_CHR_'=>['_CLMN_CHR_NAME_','_CLMN_CHR_ACCID_','_CLMN_CHR_CLASS_','_CLMN_CHR_LVL_','_CLMN_CHR_RSTS_']] as $table=>$keys) {
        $columns = [];
        foreach ($keys as $key) $columns[$key] = ['label'=>$key];
        $catalog[$table] = ['label'=>$table,'connection'=>$table === '_TBL_CHR_' ? 'MuOnline' : 'Me_MuOnline',
            'table'=>['key'=>$table],'columns'=>$columns];
    }
    $contract = ['version'=>1,'target'=>AutoDraftRuntime::target($settings),'mappings'=>$mappings,'catalog'=>$catalog,
        'adapter'=>['name'=>'Reviewed custom','commerce_family'=>'unconfigured','capabilities'=>['resets'=>true]],
        'content'=>[],'capabilities'=>['resets'=>true],'limits'=>['character_slots'=>1],'gens_rank_mode'=>'ordinal'];
    $settings['game_autodraft']['active'] = $contract;
    $config->save('webengine', $settings);
    $runtime = new AutoDraftRuntime($config);
    $db = dB::fromPdo(new PDO('sqlite::memory:'));
    $db->executeOrFail('CREATE TABLE Heroes (Hero TEXT, Owner TEXT, Job INTEGER, ExperienceLevel INTEGER, Rebirth INTEGER)');
    $db->executeOrFail("INSERT INTO Heroes VALUES ('Beta','owner',0,90,2),('Alpha','owner',16,120,3),('Secret','other',32,400,20)");
    $db->executeOrFail('CREATE TABLE Sessions (Connected INTEGER)');
    $db->executeOrFail('INSERT INTO Sessions VALUES (1),(0),(1)');
    $aliases = [];
    $provider = new ConnectionProvider($config, false, static function(string $name) use ($db, &$aliases): dB {
        $aliases[] = $name;
        return $db;
    });
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['resets'=>false,'unreviewed'=>true]]));
    $global = CapabilityRegistry::active();
    $service = ReadService::fromActiveDraft($provider, $runtime);
    $check($aliases === [], 'Composition opens no connection.');
    $check($service->online() === 2, 'Online count uses active renamed table and column.');
    $check($service->characters('owner') === [['name'=>'Alpha','class'=>16,'level'=>120,'resets'=>3],
        ['name'=>'Beta','class'=>0,'level'=>90,'resets'=>2]], 'Summary preserves owner, ordering, public shape and explicit reset approval despite global denial.');
    $check(in_array('Me_MuOnline', $aliases, true) && in_array('MuOnline', $aliases, true), 'Read operations retain separate logical connection roles.');
    $check($service->characters("owner' OR 1=1 --") === [] && $service->characters('missing') === [], 'Ownership is parameterized and empty results stay empty.');
    $check(CapabilityRegistry::active() === $global, 'Composition does not replace global capabilities.');
    $check(!method_exists($service, 'storage') && !method_exists($service, 'adjustCurrencyOffline'), 'Partial SDK is not exposed as mutation/storage API.');
    $before = count($aliases);
    $reject(static function() use ($service): void { $service->characters(' '); }, Exception::class, 'Empty account rejects through the existing public error contract.');
    $check(count($aliases) === $before, 'Empty account rejects before connection resolution.');
    // Test-only container opt-in: production Kernel registration stays unchanged.
    $kernel = new Kernel($directory, $config);
    $resolved = 0;
    $kernel->services()->replace('game', static function() use ($provider,$runtime,&$resolved): ReadService {
        ++$resolved;
        return ReadService::fromActiveDraft($provider, $runtime);
    });
    (new GameModule())->register($kernel);
    $before = count($aliases);
    $reject(static function() use ($kernel): void {
        $kernel->router()->dispatch(new Request('GET', '/me/characters'), [$kernel->identity(), 'guard']);
    }, Exception::class, 'Session guard denies unauthenticated character route.');
    $check($resolved === 0 && count($aliases) === $before, 'Denied route does not compose the draft reader or resolve a database.');
    $kernel->router()->dispatch(new Request('GET', '/status'), [$kernel->identity(), 'guard']);
    $check($resolved === 1, 'Actual public game route can use explicit isolated container opt-in lazily.');
    foreach ([false, null] as $resetFlag) {
        $changed = $contract;
        if ($resetFlag === null) unset($changed['capabilities']['resets']);
        else $changed['capabilities']['resets'] = $resetFlag;
        $changed['adapter']['capabilities'] = $changed['capabilities'];
        $settings['game_autodraft']['active'] = $changed;
        $config->save('webengine', $settings);
        CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['resets'=>true]]));
        $check(ReadService::fromActiveDraft($provider, $runtime)->characters('owner')[0]['resets'] === 0,
            'Denied or undeclared draft reset flag cannot inherit global approval.');
    }
    $changed = $contract;
    unset($changed['mappings']['_CLMN_CHR_RSTS_'], $changed['catalog']['_TBL_CHR_']['columns']['_CLMN_CHR_RSTS_']);
    $settings['game_autodraft']['active'] = $changed;
    $config->save('webengine', $settings);
    $check(ReadService::fromActiveDraft($provider, $runtime)->characters('owner')[0]['resets'] === 0, 'Missing optional reset column does not invent an identifier.');
    foreach (['_CLMN_CHR_ACCID_','_CLMN_CHR_CLASS_','_CLMN_CHR_LVL_'] as $key) {
        $changed = $contract;
        unset($changed['mappings'][$key], $changed['catalog']['_TBL_CHR_']['columns'][$key]);
        $settings['game_autodraft']['active'] = $changed;
        $config->save('webengine', $settings);
        $limited = ReadService::fromActiveDraft($provider, $runtime);
        $before = count($aliases);
        try { $limited->characters('owner'); throw new LogicException('Incomplete mapping accepted.'); }
        catch (Exception $error) { $check($error->status === 503 && $error->getPrevious() instanceof DomainException, 'Missing required role fails behind the generic 503 contract.'); }
        $check(count($aliases) === $before, 'Incomplete operation rejects before connection resolution.');
        $check($limited->online() === 2, 'Incomplete character mapping does not disable a covered online read.');
    }
    $before = count($aliases);
    foreach ([null, [], ['version'=>2]] as $invalid) {
        $settings['game_autodraft']['active'] = $invalid;
        $config->save('webengine', $settings);
        $reject(static function() use ($provider,$runtime): void { ReadService::fromActiveDraft($provider,$runtime); }, DomainException::class, 'Invalid active contract never selects legacy fallback.');
    }
    unset($settings['game_autodraft']);
    $config->save('webengine', $settings);
    $reject(static function() use ($provider,$runtime): void { ReadService::fromActiveDraft($provider,$runtime); }, DomainException::class, 'Absent active state cannot use opt-in draft composition.');
    $settings['game_autodraft']['active'] = $contract;
    $settings['SQL_DB_NAME'] = 'ChangedTarget';
    $config->save('webengine', $settings);
    $reject(static function() use ($provider,$runtime): void { ReadService::fromActiveDraft($provider,$runtime); }, DomainException::class, 'Target mismatch rejects before composing reads.');
    $check(count($aliases) === $before, 'All invalid active/target paths remain connection-free.');
    $check(!class_exists('WebEngine\\Backend\\Game\\Features', false), 'Explicit flags avoid even loading global Features.');
    // Retained readers refresh repository state, but never silently rebuild mappings.
    $settings['SQL_DB_NAME'] = 'GameFixture';
    $settings['game_autodraft']['active'] = $contract;
    $config->save('webengine', $settings);
    $service = ReadService::fromActiveDraft($provider, $runtime);
    $writer = new Repository($directory);
    $baseline = $settings;
    $assertStale = static function(string $label) use ($service, &$aliases, $check): void {
        $before = count($aliases);
        foreach ([static function() use ($service): void { $service->online(); },
            static function() use ($service): void { $service->characters('owner'); }] as $read) {
            try { $read(); throw new LogicException('Stale reader accepted.'); }
            catch (Exception $error) { $check($error->status === 503 && $error->getPrevious() instanceof DomainException, $label . ' preserves public unavailable contract.'); }
        }
        $check(count($aliases) === $before, $label . ' rejects both operations before connection resolution.');
    };
    foreach (['mapping','capability','content','target','retargeted_contract','removed','invalid'] as $change) {
        $edited = $baseline;
        if ($change === 'mapping') $edited['game_autodraft']['active']['mappings']['_TBL_MS_'] = 'DifferentSessions';
        if ($change === 'capability') {
            $edited['game_autodraft']['active']['capabilities']['resets'] = false;
            $edited['game_autodraft']['active']['adapter']['capabilities']['resets'] = false;
        }
        if ($change === 'content') $edited['game_autodraft']['active']['content']['review_note'] = 'Changed';
        if ($change === 'target') $edited['SQL_DB_NAME'] = 'DifferentTarget';
        if ($change === 'retargeted_contract') {
            $edited['SQL_DB_NAME'] = 'DifferentTarget';
            $edited['game_autodraft']['active']['target'] = AutoDraftRuntime::target($edited);
        }
        if ($change === 'removed') unset($edited['game_autodraft']);
        if ($change === 'invalid') $edited['game_autodraft']['active'] = null;
        $writer->save('webengine', $edited);
        $assertStale('External ' . $change . ' change');
        $writer->save('webengine', $baseline);
        $check($service->online() === 2, 'Exact restored contract/target is accepted without invented activation history.');
    }
    $edited = $baseline;
    $edited['website_title'] = 'Unrelated website edit';
    $edited['game_autodraft']['draft'] = ['pending'=>'not active'];
    $writer->save('webengine', $edited);
    $check($service->online() === 2 && $service->characters('owner')[0]['resets'] === 3, 'Unrelated settings and staged draft do not invalidate active-contract identity.');
    $edited = $baseline;
    $edited['game_autodraft']['active']['capabilities']['resets'] = false;
    $edited['game_autodraft']['active']['adapter']['capabilities']['resets'] = false;
    $writer->save('webengine', $edited);
    $rebuilt = ReadService::fromActiveDraft($provider, $runtime);
    $check($rebuilt->characters('owner')[0]['resets'] === 0, 'Explicit reconstruction adopts the newly validated active revision.');
    $assertStale('Retained old reader after reconstruction');
    $otherProvider = new ConnectionProvider(new Repository($directory), false, static function() use (&$aliases): dB {
        $aliases[] = 'forbidden';
        throw new LogicException('Mismatched provider resolved.');
    });
    $before = count($aliases);
    $reject(static function() use ($otherProvider,$runtime): void { ReadService::fromActiveDraft($otherProvider,$runtime); }, DomainException::class, 'Separate repository instances reject even when pointing at the same path.');
    $check(count($aliases) === $before, 'Configuration owner mismatch rejects without resolving connections.');
    $writer->save('webengine', $baseline);
    $sharedCalls = 0;
    $shared = new ConnectionProvider($config, true, static function() use ($db,&$sharedCalls): dB { ++$sharedCalls; return $db; });
    $sharedReader = ReadService::fromActiveDraft($shared, $runtime);
    $check($sharedReader->online() === 2 && $sharedCalls === 1, 'Shared connection can be populated under the pinned revision.');
    $writer->save('webengine', $edited);
    try { $sharedReader->online(); throw new LogicException('Shared stale reader accepted.'); }
    catch (Exception $error) { $check($error->status === 503 && $error->getPrevious() instanceof DomainException, 'Cached connection cannot bypass revision preflight.'); }
    $check($sharedCalls === 1, 'Stale shared reader never resolves another connection.');
    $writer->save('webengine', $baseline);
    // Deterministic boundary injection: mutate config/environment inside connection
    // creation, after the runtime captured/validated the operation's settings.
    $originalHost = getenv('WEBENGINE_SQL_DB_HOST');
    $originalAccountDb = getenv('WEBENGINE_SQL_DB_2_NAME');
    $boundaryCalls = 0;
    $observed = [];
    $racingProvider = new ConnectionProvider($config, true, static function(string $logical, array $captured) use ($db,$config,$baseline,&$boundaryCalls,&$observed): dB {
        ++$boundaryCalls;
        $observed[] = [$logical,$captured['SQL_DB_HOST'],$captured['SQL_DB_2_NAME']];
        $changed = $baseline;
        $changed['SQL_DB_NAME'] = 'ChangedDuringConnect';
        $changed['game_autodraft']['active']['mappings']['_TBL_MS_'] = 'ChangedSessions';
        $config->save('webengine', $changed);
        putenv('WEBENGINE_SQL_DB_HOST=changed-during-connect');
        putenv('WEBENGINE_SQL_DB_2_NAME=ChangedAccountDb');
        return $db;
    });
    try {
        $racingReader = ReadService::fromActiveDraft($racingProvider, $runtime);
        $check($racingReader->online() === 2, 'In-flight read retains validated mappings/settings when configuration changes during connection creation.');
        $check($observed === [['Me_MuOnline','fixture','AccountFixture']], 'Connection factory receives captured routing/host rather than late environment changes.');
        $before = $boundaryCalls;
        $reject(static function() use ($racingReader): void { $racingReader->online(); }, Exception::class, 'Next operation rejects the changed active target instead of reusing a stale snapshot.');
        $check($boundaryCalls === $before, 'Next invalid operation does not call the connection factory.');
    } finally {
        putenv($originalHost === false ? 'WEBENGINE_SQL_DB_HOST' : 'WEBENGINE_SQL_DB_HOST=' . $originalHost);
        putenv($originalAccountDb === false ? 'WEBENGINE_SQL_DB_2_NAME' : 'WEBENGINE_SQL_DB_2_NAME=' . $originalAccountDb);
        $config->save('webengine', $baseline);
    }
    $snapshot = $runtime->readSnapshot($provider);
    $snapshotProvider = $snapshot['connections'];
    $check($snapshot['contract'] === $contract && $snapshotProvider !== $provider, 'Runtime returns validated contract and isolated provider, not settings in the draft.');
    $changed = $baseline;
    $changed['SQL_USE_2_DB'] = false;
    $changed['SQL_DB_NAME'] = 'ChangedGame';
    $config->save('webengine', $changed);
    $check($snapshotProvider->qualifiedTable('Me_MuOnline','Sessions') === '[AccountFixture].[dbo].[Sessions]', 'Snapshot qualification retains the same captured two-database routing.');
    $snapshotProvider->reset();
    $check($snapshotProvider->qualifiedTable('MuOnline','Heroes') === '[GameFixture].[dbo].[Heroes]', 'Reset clears only connections, not operation snapshot identity.');
    $check($provider->qualifiedTable('Me_MuOnline','Sessions') === '[ChangedGame].[dbo].[Sessions]', 'Original provider remains live and was not mutated by snapshot binding.');
    $config->save('webengine', $baseline);
    $cacheCalls = 0;
    $cachedSource = new ConnectionProvider($config, true, static function() use ($db,&$cacheCalls): dB { ++$cacheCalls; return $db; });
    $cachedSource->get('Me_MuOnline');
    $isolated = $runtime->readSnapshot($cachedSource)['connections'];
    $isolated->get('Me_MuOnline');
    $isolated->get('Me_MuOnline');
    $check($cacheCalls === 2, 'Snapshot never inherits source connections but retains sharing within its own operation.');
    $cachedSource->get('Me_MuOnline');
    $check($cacheCalls === 2, 'Snapshot construction does not clear source connection cache.');
    $freshCalls = 0;
    $freshSource = new ConnectionProvider($config, true, static function() use ($db,&$freshCalls): dB { ++$freshCalls; return $db; });
    $freshReader = ReadService::fromActiveDraft($freshSource, $runtime);
    $freshReader->online();
    $freshReader->online();
    $check($freshCalls === 2, 'Separate reader operations receive separate connection snapshots even with a shared source provider.');
    $db->executeOrFail('DROP TABLE Sessions');
    try { $service->online(); throw new LogicException('Driver failure hidden.'); }
    catch (Exception $error) { $check($error->status === 503 && $error->getMessage() === 'Game database is unavailable.' && $error->getPrevious() !== null, 'Driver error preserves generic public response and diagnostic cause.'); }
    echo 'PASS: ' . $checks . ' active-draft core read checks. No live side effects.' . PHP_EOL;
} finally {
    CapabilityRegistry::setActive($previous);
    spl_autoload_unregister($trap);
    foreach (['webengine.json','webengine.json.lock'] as $file) if (is_file($directory . '/' . $file)) unlink($directory . '/' . $file);
    rmdir($directory);
}