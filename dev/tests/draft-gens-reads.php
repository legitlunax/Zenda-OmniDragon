<?php
declare(strict_types=1);
/** Active draft Gens execution; synthetic configuration, SQLite only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Game\AutoDraftRuntime;

$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks;
};
$reject = static function(callable $work, string $type, string $label) use ($check): void {
    try { $work(); } catch (Throwable $error) { $check($error instanceof $type,$label); return; }
    throw new RuntimeException('FAIL: '.$label);
};
$trap = static function(string $class): void {
    if (in_array($class,['WebEngine\\Backend\\Game\\Features','WebEngine\\Backend\\Game\\ServerModes',
        'WebEngine\\Backend\\Database\\Universal\\UniversalDatabaseManager'],true)) throw new LogicException('Forbidden fallback: '.$class);
};
spl_autoload_register($trap,true,true);
$directory = sys_get_temp_dir().'/omni-draft-gens-'.bin2hex(random_bytes(8)); mkdir($directory,0700);
$previous = CapabilityRegistry::active();
try {
    $config = new Repository($directory); $writer = new Repository($directory);
    $settings = ['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
        'SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3];
    $mappings = ['_TBL_MI_'=>'Logins','_CLMN_USERNM_'=>'Login','_CLMN_PASSWD_'=>'Secret','_CLMN_MEMBID_'=>'MemberId',
        '_TBL_MS_'=>'Sessions','_CLMN_CONNSTAT_'=>'Connected','_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'Hero',
        '_CLMN_REVIEW_INDEX_'=>'HeroIndex','_TBL_REVIEW_GENS_'=>'Factions','_CLMN_REVIEW_MEMBER_'=>'Member',
        '_CLMN_REVIEW_KEY_'=>'MemberIndex','_CLMN_REVIEW_FAMILY_'=>'Side','_CLMN_REVIEW_POINTS_'=>'Score','_CLMN_REVIEW_RANK_'=>'Position'];
    $catalog = [];
    foreach (['_TBL_MI_'=>['_CLMN_USERNM_','_CLMN_PASSWD_','_CLMN_MEMBID_'],'_TBL_MS_'=>['_CLMN_CONNSTAT_'],
        '_TBL_CHR_'=>['_CLMN_CHR_NAME_','_CLMN_REVIEW_INDEX_'],
        '_TBL_REVIEW_GENS_'=>['_CLMN_REVIEW_MEMBER_','_CLMN_REVIEW_KEY_','_CLMN_REVIEW_FAMILY_','_CLMN_REVIEW_POINTS_','_CLMN_REVIEW_RANK_']] as $table=>$keys) {
        $columns = []; foreach ($keys as $key) $columns[$key] = ['label'=>$key];
        $catalog[$table] = ['label'=>$table,'connection'=>'Me_MuOnline','table'=>['key'=>$table],'columns'=>$columns];
    }
    $contract = ['version'=>1,'target'=>AutoDraftRuntime::target($settings),'mappings'=>$mappings,'catalog'=>$catalog,
        'adapter'=>['name'=>'Custom','commerce_family'=>'unconfigured','capabilities'=>['gens'=>true,'gens_read'=>true]],
        'capabilities'=>['gens'=>true,'gens_read'=>true],'content'=>[],'limits'=>['character_slots'=>1],'gens_rank_mode'=>'ordinal',
        'gens_read'=>['version'=>1,'layout'=>'joined',
            'source'=>['table'=>'_TBL_REVIEW_GENS_','lookup_key'=>'_CLMN_REVIEW_KEY_','family'=>'_CLMN_REVIEW_FAMILY_','contribution'=>'_CLMN_REVIEW_POINTS_'],
            'character'=>['table'=>'_TBL_CHR_','lookup_key'=>'_CLMN_REVIEW_INDEX_','name'=>'_CLMN_CHR_NAME_'],
            'rank'=>['mode'=>'ordinal','tie_breakers'=>['_CLMN_REVIEW_MEMBER_','_CLMN_REVIEW_KEY_']]]];
    $baseline = $settings; $baseline['game_autodraft']['active'] = $contract;
    $writer->save('webengine',$baseline); $runtime = new AutoDraftRuntime($config);
    $db = dB::fromPdo(new PDO('sqlite::memory:'));
    $db->executeOrFail("ATTACH DATABASE ':memory:' AS dbo");
    $db->executeOrFail('CREATE TABLE dbo.Heroes (Hero TEXT, HeroIndex INTEGER)');
    $db->executeOrFail("INSERT INTO dbo.Heroes VALUES ('Alpha',11),('Beta',22),('Low',33)");
    $db->executeOrFail('CREATE TABLE dbo.Factions (Member TEXT, MemberIndex INTEGER, Side INTEGER, Score INTEGER, Position INTEGER)');
    $db->executeOrFail("INSERT INTO dbo.Factions VALUES ('Stale',11,1,12000,8),('Beta',22,1,12000,9),('Low',33,1,9999,10)");
    $resolved = []; $duringResolve = null;
    $provider = new ConnectionProvider($config,true,static function(string $logical,array $captured) use ($db,&$resolved,&$duringResolve): dB {
        if ($duringResolve !== null) { $work = $duringResolve; $duringResolve = null; $work(); }
        $resolved[] = [$logical,$captured]; return $db;
    });
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['gens'=>false,'gens_read'=>false]]));
    $reader = UniversalDataAccess::activeDraftGensReader($provider,$runtime);
    $check(count($resolved) === 0,'Composition resolves no connections.');
    $check($reader('Alpha') === ['family'=>1,'rank'=>2,'contribution'=>12000],'Explicit index lookup with stale source name and typed results.');
    $check($reader('Beta')['rank'] === 1,'Whole-source rank computed before filter.');
    $check($reader("Alpha' OR 1=1 --") === null && $reader('Unknown') === null,'Parameterized and successful-empty results stay null.');
    $check($resolved[0][0] === 'Me_MuOnline' && $resolved[0][1]['SQL_DB_2_NAME'] === 'AccountFixture','Catalog routing and settings snapshot are preserved.');
    $check(count($resolved) === 4,'Each operation uses fresh snapshot, no shared source connection cache.');
    $save = static function(array $draft) use ($writer,$baseline): void { $stored = $baseline; $stored['game_autodraft']['active'] = $draft; $writer->save('webengine',$stored); };
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['gens'=>true,'gens_read'=>true]]));
    foreach ([['gens'=>false,'gens_read'=>true],['gens'=>true,'gens_read'=>false],['gens'=>true],['gens_read'=>true],[]] as $flags) {
        $denied = $contract; $denied['capabilities'] = $denied['adapter']['capabilities'] = $flags; $save($denied);
        $before = count($resolved); $limited = UniversalDataAccess::activeDraftGensReader($provider,$runtime);
        $check($limited('Alpha') === null && count($resolved) === $before,'Missing/denied feature or operation cannot inherit ambient approval.');
    }
    $save($contract);
    foreach (['mapping','rank','extension','capability'] as $change) {
        $changed = $contract;
        if ($change === 'mapping') $changed['mappings']['_CLMN_REVIEW_POINTS_'] = 'NewScore';
        if ($change === 'rank') $changed['gens_read']['rank'] = ['mode'=>'stored','column'=>'_CLMN_REVIEW_RANK_'];
        if ($change === 'extension') $changed['review_note'] = 'changed';
        if ($change === 'capability') $changed['capabilities']['gens_read'] = $changed['adapter']['capabilities']['gens_read'] = false;
        $save($changed); $before = count($resolved);
        $reject(static function() use ($reader): void { $reader('Alpha'); },DomainException::class,$change.' revision rejects retained reader.');
        $check(count($resolved) === $before,'Revision mismatch rejects before resolution.'); $save($contract);
    }
    foreach ([[],['version'=>2]] as $invalid) {
        $save($invalid);
        $before = count($resolved);
        $reject(static function() use ($reader): void { $reader('Alpha'); },DomainException::class,'Malformed active rejects.');
        $check(count($resolved) === $before,'Malformed active remains connection-free.');
    }
    $broken = $contract; $broken['gens_read']['source']['family'] = '_CLMN_PASSWD_'; $save($broken);
    $before = count($resolved);
    $reject(static function() use ($provider,$runtime): void { UniversalDataAccess::activeDraftGensReader($provider,$runtime); },DomainException::class,'Wrong ownership rejects composition.');
    $missing = $contract; unset($missing['gens_read']); $save($missing);
    $reject(static function() use ($provider,$runtime): void { UniversalDataAccess::activeDraftGensReader($provider,$runtime); },DomainException::class,'No declaration means no fallback.');
    $check(count($resolved) === $before,'Bad/absent declarations cannot resolve a connection.');
    $broken = $contract; $broken['catalog']['_TBL_CHR_']['connection'] = 'MuOnline'; $save($broken);
    $reject(static function() use ($provider,$runtime): void { UniversalDataAccess::activeDraftGensReader($provider,$runtime); },DomainException::class,'Cross-connection relationship rejects before execution.');
    $check(count($resolved) === $before,'Invalid relationship remains connection-free.');
    $save($contract);
    $other = new ConnectionProvider(new Repository($directory),false,static function() use ($db): dB { return $db; });
    $reject(static function() use ($other,$runtime): void { UniversalDataAccess::activeDraftGensReader($other,$runtime); },DomainException::class,'Exact Repository identity required.');
    foreach (['missing','null','target'] as $case) {
        $bad = $baseline;
        if ($case === 'missing') unset($bad['game_autodraft']);
        if ($case === 'null') $bad['game_autodraft']['active'] = null;
        if ($case === 'target') $bad['SQL_DB_NAME'] = 'Changed';
        $writer->save('webengine',$bad); $before = count($resolved);
        $reject(static function() use ($reader): void { $reader('Alpha'); },DomainException::class,$case.' active/target rejects.');
        $check(count($resolved) === $before,'Invalid active/target rejects before resolution.');
    }
    $save($contract);
    $freshSettings = $baseline; $freshSettings['SQL_DB_USER'] = 'SyntheticRotatedUser';
    $writer->save('webengine',$freshSettings);
    $check($reader('Alpha')['contribution'] === 12000,'Non-target effective settings refresh without changing contract revision.');
    $check($resolved[count($resolved)-1][1]['SQL_DB_USER'] === 'SyntheticRotatedUser','Next operation captures current effective settings, not factory-time settings.');
    $save($contract);
    define('_TBL_GENS_','AmbientWrongTable'); define('_CLMN_GENS_RANK_','AmbientWrongRank'); define('_GENS_RANK_MODE_','spk');
    $check($reader('Alpha')['rank'] === 2,'Ambient table/rank/mode constants cannot change opt-in SQL.');
    $duringResolve = static function() use ($writer,$baseline): void { $changed = $baseline; $changed['SQL_DB_2_NAME'] = 'ChangedDuringRead'; $writer->save('webengine',$changed); };
    $check($reader('Alpha')['contribution'] === 12000,'In-flight read retains validated capture after configuration changes.');
    $last = $resolved[count($resolved)-1];
    $check($last[1]['SQL_DB_2_NAME'] === 'AccountFixture','In-flight provider never switches to newly written target.');
    $before = count($resolved);
    $reject(static function() use ($reader): void { $reader('Alpha'); },DomainException::class,'Subsequent read refreshes and rejects changed target.');
    $check(count($resolved) === $before,'Changed target rejection precedes next connection.');
    $save($contract);
    $stored = $contract; $stored['gens_read']['rank'] = ['mode'=>'stored','column'=>'_CLMN_REVIEW_RANK_']; $save($stored);
    $check((UniversalDataAccess::activeDraftGensReader($provider,$runtime))('Alpha')['rank'] === 8,'Rebuilt reader uses current stored rank.');
    $db->executeOrFail('UPDATE dbo.Factions SET Side=NULL,Score=NULL,Position=NULL WHERE MemberIndex=11');
    $check((UniversalDataAccess::activeDraftGensReader($provider,$runtime))('Alpha') === ['family'=>0,'rank'=>0,'contribution'=>0],'Null numeric fields preserve legacy zero defaults.');
    $db->executeOrFail('UPDATE dbo.Factions SET Side=1,Score=12000,Position=8 WHERE MemberIndex=11');
    $named = $stored; $named['gens_read']['source']['lookup_key'] = '_CLMN_REVIEW_MEMBER_';
    $named['gens_read']['character']['lookup_key'] = '_CLMN_CHR_NAME_'; $save($named);
    $namedReader = UniversalDataAccess::activeDraftGensReader($provider,$runtime);
    $check($namedReader('Beta')['rank'] === 9 && $namedReader('Alpha') === null,'Explicit name relationship does not infer indexes for stale names.');
    $dense = $contract; $dense['gens_read']['rank'] = ['mode'=>'dense_threshold','threshold'=>9999]; $save($dense);
    $denseReader = UniversalDataAccess::activeDraftGensReader($provider,$runtime);
    $check($denseReader('Alpha')['rank'] === 1 && $denseReader('Low')['rank'] === 0,'Explicit dense rank threshold executes.');
    $inline = $stored; $inline['gens_read']['layout'] = 'inline'; $inline['gens_read']['character'] = null;
    $inline['gens_read']['source']['lookup_key'] = '_CLMN_REVIEW_MEMBER_'; $save($inline);
    $check((UniversalDataAccess::activeDraftGensReader($provider,$runtime))('Beta')['rank'] === 9,'Inline declared layout executes without join.');
    $db->executeOrFail('DROP TABLE dbo.Factions');
    $reject(static function() use ($provider,$runtime): void { (UniversalDataAccess::activeDraftGensReader($provider,$runtime))('Beta'); },RuntimeException::class,'Driver errors propagate, no fallback.');
    $check(!class_exists('WebEngine\\Backend\\Game\\Features',false) && !class_exists('WebEngine\\Backend\\Game\\ServerModes',false)
        && !class_exists('WebEngine\\Backend\\Database\\Universal\\UniversalDatabaseManager',false),'No global/profile/discovery fallback loaded.');
    echo 'PASS: '.$checks.' active-draft Gens read checks. No live side effects.'.PHP_EOL;
} finally {
    CapabilityRegistry::setActive($previous); spl_autoload_unregister($trap);
    foreach (['webengine.json','webengine.json.lock'] as $file) if (is_file($directory.'/'.$file)) unlink($directory.'/'.$file);
    rmdir($directory);
}