<?php
declare(strict_types=1);
/** Isolated operation characterization; synthetic driver, no installed bootstrap. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;

$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function(callable $work, string $type, string $label) use ($check): void {
    try { $work(); } catch (Throwable $error) { $check($error instanceof $type, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};
$directory = sys_get_temp_dir() . '/omni-master-read-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$previous = CapabilityRegistry::active();
$trap = static function(string $class): void {
    if ($class === 'WebEngine\\Backend\\Game\\Features') throw new LogicException('Unexpected global capability evaluation.');
};
spl_autoload_register($trap, true, true);
try {
    $config = new Repository($directory);
    $config->save('webengine', ['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
        'SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'AccountFixture','SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
    $db = new class extends dB {
        public array $queries = [];
        public $row = ['name'=>'Hero','master_level'=>'42','master_exp'=>'1234','master_next_exp'=>'5000','master_point'=>'7'];
        public bool $fail = false;
        public function __construct() { $this->ok = true; }
        public function fetchOneOrFail($sql, array $params = []) {
            $this->queries[] = [$sql,$params];
            if ($this->fail) throw new RuntimeException('Synthetic driver failure.');
            return $this->row;
        }
    };
    $connections = [];
    $provider = new ConnectionProvider($config, false, static function(string $logical) use ($db,&$connections): dB { $connections[] = $logical; return $db; });
    $column = static function(string $name): array { return ['status'=>'matched','column'=>$name]; };
    $mapping = ['domains'=>['master_level'=>['status'=>'matched','connection'=>'Me_MuOnline','table'=>'ReviewedTree',
        'columns'=>['name'=>$column('HeroKey'),'master_level'=>$column('ProgressionLevel'),
            'master_exp'=>$column('ProgressionExp'),'master_next_exp'=>$column('NextExp'),'master_point'=>$column('AvailablePoints')]]]];
    $make = static function(array $map, array $caps) use ($provider): UniversalDataAccess {
        return new UniversalDataAccess($provider, $map, new CapabilityRegistry($caps));
    };
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['master_progression'=>false]]));
    foreach ([['flags'=>['master_progression'=>true]], ['operations'=>['master_progression'=>['supported'=>true]]]] as $caps) {
        $sdk = $make($mapping, $caps);
        $check($sdk->getMasterProgression("Hero' OR 1=1 --") === ['name'=>'Hero','master_level'=>42,'master_exp'=>1234,'master_next_exp'=>5000,'master_point'=>7], 'Explicit flag/operation approval preserves typed shape despite global denial.');
        $query = $db->queries[count($db->queries)-1];
        $check($query[1] === ["Hero' OR 1=1 --"] && strpos($query[0], 'FROM [ReviewedTree] WHERE [HeroKey] = ?') !== false, 'Renamed query binds character instead of interpolating it.');
        $check(end($connections) === 'Me_MuOnline', 'Reviewed logical connection is retained.');
    }
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['master_progression'=>true]]));
    foreach ([['flags'=>['master_progression'=>false]], ['operations'=>['master_progression'=>['supported'=>false]]],
        ['flags'=>['master_progression'=>false],'operations'=>['master_progression'=>['supported'=>true]]]] as $caps) {
        $before = count($connections);
        $check($make($mapping,$caps)->getMasterProgression('Hero') === null, 'Explicit denial retains null and flag precedence over operations.');
        $check(count($connections) === $before, 'Denied capability resolves no connection.');
    }
    $enabled = ['flags'=>['master_progression'=>true]];
    foreach (['missing','ambiguous'] as $status) {
        $bad = $mapping; $bad['domains']['master_level']['status'] = $status;
        $before = count($connections);
        $check($make($bad,$enabled)->getMasterProgression('Hero') === null && count($connections) === $before, 'Unavailable domain returns null before resolving a connection.');
    }
    foreach (['name','master_level'] as $role) {
        foreach (['absent','missing','ambiguous'] as $status) {
            $bad = $mapping;
            if ($status === 'absent') unset($bad['domains']['master_level']['columns'][$role]);
            else $bad['domains']['master_level']['columns'][$role]['status'] = $status;
            $before = count($connections);
            $reject(static function() use ($make,$bad,$enabled): void { $make($bad,$enabled)->getMasterProgression('Hero'); }, DomainException::class, 'Incomplete required ' . $role . ' rejects guessed fallback.');
            $check(count($connections) === $before, 'Required mapping rejection precedes connection resolution.');
        }
    }
    foreach ([null,'Unknown'] as $connection) {
        $bad = $mapping; $bad['domains']['master_level']['connection'] = $connection;
        $before = count($connections);
        $reject(static function() use ($make,$bad,$enabled): void { $make($bad,$enabled)->getMasterProgression('Hero'); }, DomainException::class, 'Invalid explicit routing rejects rather than defaulting to game database.');
        $check(count($connections) === $before, 'Routing rejection resolves no connection.');
    }
    foreach (['table','column'] as $identifier) {
        $bad = $mapping;
        if ($identifier === 'table') $bad['domains']['master_level']['table'] = 'Tree; DROP TABLE Hero';
        else $bad['domains']['master_level']['columns']['name']['column'] = 'Hero; --';
        $before = count($connections);
        $reject(static function() use ($make,$bad,$enabled): void { $make($bad,$enabled)->getMasterProgression('Hero'); }, DomainException::class, 'Unsafe explicit ' . $identifier . ' identifier rejects.');
        $check(count($connections) === $before, 'Unsafe identifier rejects before resolving a connection.');
    }
    $optional = $mapping;
    foreach (['master_exp','master_next_exp','master_point'] as $role) unset($optional['domains']['master_level']['columns'][$role]);
    $db->row = ['name'=>'Hero','master_level'=>'9'];
    $check($make($optional,$enabled)->getMasterProgression('Hero') === ['name'=>'Hero','master_level'=>9,'master_exp'=>0,'master_next_exp'=>0,'master_point'=>0], 'Absent optional values retain zero normalization.');
    $query = $db->queries[count($db->queries)-1][0];
    $check(strpos($query,'ProgressionExp') === false && strpos($query,'AvailablePoints') === false, 'Missing optional columns are not selected.');
    $db->row = null;
    $check($make($mapping,$enabled)->getMasterProgression('Unknown') === null, 'Successful empty driver row remains null.');
    $db->fail = true;
    $reject(static function() use ($make,$mapping,$enabled): void { $make($mapping,$enabled)->getMasterProgression('Hero'); }, RuntimeException::class, 'Driver errors propagate rather than fabricate unsupported state.');
    $db->fail = false;
    $check(!class_exists('WebEngine\\Backend\\Game\\Features',false), 'Explicit capability paths do not load global Features.');
    spl_autoload_unregister($trap);
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['master_progression'=>false]]));
    $before = count($connections);
    $check($make($mapping,[])->getMasterProgression('Hero') === null && count($connections) === $before, 'Absent instance decision preserves legacy global denial.');
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['master_progression'=>true]]));
    define('_TBL_MASTERLVL_', 'LegacyTree');
    define('_CLMN_ML_NAME_', 'LegacyHero');
    define('_CLMN_ML_LVL_', 'LegacyLevel');
    $db->row = ['name'=>'Legacy','master_level'=>1];
    $check($make([],[])->getMasterProgression('Legacy')['master_level'] === 1, 'No explicit mapping retains legacy constant path.');
    $check(strpos($db->queries[count($db->queries)-1][0], 'FROM [LegacyTree] WHERE [LegacyHero] = ?') !== false, 'Legacy table and ownership identifier behavior is preserved.');
    echo 'PASS: ' . $checks . ' master progression read checks. No live side effects.' . PHP_EOL;
} finally {
    spl_autoload_unregister($trap);
    CapabilityRegistry::setActive($previous);
    foreach (['webengine.json','webengine.json.lock'] as $file) if (is_file($directory . '/' . $file)) unlink($directory . '/' . $file);
    rmdir($directory);
}