<?php
declare(strict_types=1);
/** Pure contract and SQLite execution fixtures. No installed bootstrap or connections. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\Schema;
use WebEngine\Backend\Game\ServerModes;

$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
};
$reject = static function(array $contract, string $label) use ($check): void {
    try { Schema::gensReadPlan($contract); }
    catch (DomainException $error) { $check(true, $label); return; }
    throw new RuntimeException('FAIL: '.$label);
};
$trap = static function(string $class): void {
    if (in_array($class, ['WebEngine\\Backend\\Game\\Features','WebEngine\\Backend\\Database\\ConnectionProvider'], true)) {
        throw new LogicException('Pure contract unexpectedly resolved runtime services.');
    }
};
spl_autoload_register($trap, true, true);
$directory = sys_get_temp_dir().'/omni-gens-contract-'.bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("ATTACH DATABASE ':memory:' AS reviewed");
    $pdo->exec('CREATE TABLE reviewed.Heroes (Hero TEXT, HeroIndex INTEGER, Clan INTEGER, Merit INTEGER, NativeRank INTEGER)');
    $pdo->exec("INSERT INTO reviewed.Heroes VALUES ('Alpha',11,1,12000,8),('Beta',22,1,12000,9),('Low',33,1,9999,10),('Other',44,2,15000,2)");
    $pdo->exec('CREATE TABLE reviewed.Factions (Member TEXT, MemberIndex INTEGER, Side INTEGER, Score INTEGER, Position INTEGER)');
    $pdo->exec("INSERT INTO reviewed.Factions VALUES ('Alpha',11,1,12000,8),('Beta',22,1,12000,9),('Low',33,1,9999,10),('Other',44,2,15000,2)");
    $contract = ['version'=>1,'scope'=>'gens_read_only','connection'=>'Me_MuOnline','layout'=>'joined',
        'source'=>['schema'=>'reviewed','table'=>'Factions','lookup_key'=>'Member','family'=>'Side','contribution'=>'Score'],
        'character'=>['schema'=>'reviewed','table'=>'Heroes','lookup_key'=>'Hero','name'=>'Hero'],
        'rank'=>['mode'=>'ordinal','tie_breakers'=>['Member','MemberIndex']]];
    $read = static function(array $input, string $name) use ($pdo): ?array {
        $plan = Schema::gensReadPlan($input);
        $statement = $pdo->prepare($plan['sql']); $statement->execute([$name]);
        $row = $statement->fetch(PDO::FETCH_ASSOC); $statement->closeCursor();
        return $row === false ? null : array_map('intval', $row);
    };
    $before = $contract; $plan = Schema::gensReadPlan($contract);
    $check($before === $contract && $plan === Schema::gensReadPlan($contract), 'Pure deterministic construction preserves input.');
    $check(array_keys($plan) === ['connection','sql'] && $plan['connection'] === 'Me_MuOnline', 'Plan returns only explicit routing and SQL, not authorization.');
    $check(substr_count($plan['sql'],'?') === 1 && strpos($plan['sql'],'[reviewed].[Factions]') !== false, 'Explicit schema qualification and one parameter.');
    $check($read($contract,'Alpha') === ['Family'=>1,'Rank'=>1,'Contribution'=>12000], 'Name-keyed joined read.');
    $check($read($contract,'Beta')['Rank'] === 2 && $read($contract,'Other')['Rank'] === 1, 'Ordinal ties and family partitions.');
    $check($read($contract,"Alpha' OR 1=1 --") === null, 'Parameterized lookup never interpolates input.');
    $check($read($contract,'Unknown') === null, 'Successful-empty stays empty.');
    $indexed = $contract; $indexed['source']['lookup_key'] = 'MemberIndex'; $indexed['character']['lookup_key'] = 'HeroIndex';
    $pdo->exec("UPDATE reviewed.Factions SET Member='StaleAlpha' WHERE MemberIndex=11");
    $check($read($indexed,'Alpha')['Contribution'] === 12000 && $read($contract,'Alpha') === null, 'Explicit index relationship does not infer name join.');
    $pdo->exec("UPDATE reviewed.Factions SET Member='Alpha' WHERE MemberIndex=11");
    $stored = $contract; $stored['rank'] = ['mode'=>'stored','column'=>'Position'];
    $check($read($stored,'Alpha')['Rank'] === 8 && strpos(Schema::gensReadPlan($stored)['sql'],'OVER') === false, 'Stored rank bypasses windows.');
    $dense = $contract; $dense['rank'] = ['mode'=>'dense_threshold','threshold'=>9999];
    $check($read($dense,'Alpha')['Rank'] === 1 && $read($dense,'Beta')['Rank'] === 1, 'Thresholded dense ties.');
    $check($read($dense,'Low')['Rank'] === 0, 'Strict threshold boundary.');
    $dense['rank']['threshold'] = 12000;
    $check($read($dense,'Alpha')['Rank'] === 0, 'Threshold is explicit, not vendor default.');
    $inline = $contract; $inline['layout'] = 'inline'; $inline['character'] = null;
    $inline['source'] = ['schema'=>'reviewed','table'=>'Heroes','lookup_key'=>'Hero','family'=>'Clan','contribution'=>'Merit'];
    $inline['rank'] = ['mode'=>'stored','column'=>'NativeRank'];
    $check($read($inline,'Beta') === ['Family'=>1,'Rank'=>9,'Contribution'=>12000], 'Inline layout reads source directly.');
    $check(strpos(Schema::gensReadPlan($inline)['sql'],'JOIN') === false, 'Inline contract creates no synthetic relationship.');
    $pdo->exec("INSERT INTO reviewed.Heroes VALUES ('TieA',55,3,5000,0),('TieB',66,3,5000,0)");
    $pdo->exec("INSERT INTO reviewed.Factions VALUES ('SameName',66,3,5000,0),('SameName',55,3,5000,0)");
    $check($read($indexed,'TieA')['Rank'] === 1 && $read($indexed,'TieB')['Rank'] === 2, 'Explicit index tie-breaker preserves stable ordinal order for duplicate source names.');
    $dense['rank']['threshold'] = 0;
    $check($read($dense,'Low')['Rank'] === 2, 'Zero threshold is valid and ranking precedes character filtering.');
    $dense['rank']['threshold'] = 2147483647;
    $check($read($dense,'Alpha')['Rank'] === 0, 'Maximum supported integer threshold is accepted.');
    $badCases = [];
    foreach (array_keys($contract) as $field) { $bad = $contract; unset($bad[$field]); $badCases['missing '.$field] = $bad; }
    foreach (['version'=>2,'scope'=>'core_reads_only','connection'=>'Unknown','layout'=>'indexed','extension'=>true] as $field=>$value) {
        $bad = $contract; $bad[$field] = $value; $badCases['invalid '.$field] = $bad;
    }
    foreach (['source','character'] as $group) {
        foreach (array_keys($contract[$group]) as $field) {
            $bad = $contract; unset($bad[$group][$field]); $badCases[$group.' missing '.$field] = $bad;
            foreach ([null, '', 'dbo.Table', 'x]; DROP TABLE Heroes--', 123] as $i=>$value) {
                $bad = $contract; $bad[$group][$field] = $value; $badCases[$group.' invalid '.$field.' '.$i] = $bad;
            }
        }
        $bad = $contract; $bad[$group]['connection'] = 'MuOnline'; $badCases[$group.' cross-connection override'] = $bad;
    }
    foreach ([null, [], ['mode'=>'vendor'], ['mode'=>'stored'], ['mode'=>'stored','column'=>'Bad.Name'],
        ['mode'=>'ordinal','tie_breakers'=>[]], ['mode'=>'ordinal','tie_breakers'=>['Member','Member']],
        ['mode'=>'ordinal','tie_breakers'=>['Member;']], ['mode'=>'ordinal','tie_breakers'=>[1=>'Member']],
        ['mode'=>'dense_threshold','threshold'=>'9999'], ['mode'=>'dense_threshold','threshold'=>-1],
        ['mode'=>'dense_threshold','threshold'=>2147483648], ['mode'=>'dense_threshold','threshold'=>null],
        ['mode'=>'dense_threshold','threshold'=>9999.0], ['mode'=>'dense_threshold','threshold'=>true],
        ['mode'=>'stored','column'=>'Position','threshold'=>9999]] as $i=>$value) {
        $bad = $contract; $bad['rank'] = $value; $badCases['invalid rank '.$i] = $bad;
    }
    $bad = $inline; $bad['character'] = $contract['character']; $badCases['inline with join'] = $bad;
    $bad = $contract; $bad['character'] = null; $badCases['joined without relationship'] = $bad;
    foreach ($badCases as $label=>$bad) $reject($bad,$label);
    // Test-only translation of migration exports; deliberately not a runtime importer.
    $webengine = []; require dirname(__DIR__,2).'/includes/config/compatibility.php';
    $config = new Repository($directory);
    $config->save('webengine', ['SQL_DB_NAME'=>'GameFixture','SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true]);
    $modes = new ServerModes(dirname(__DIR__,2),$config,$webengine['file_compatibility']);
    foreach (array_keys($webengine['file_compatibility']) as $variant) {
        $export = $modes->exportAutoDraft($variant); $map = $export['mappings'];
        if (!isset($map['_TBL_GENS_'])) {
            $check(($export['capabilities']['gens'] ?? true) === false,$variant.': unsupported export not translated.'); continue;
        }
        $fixture = new PDO('sqlite::memory:'); $fixture->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $fixture->exec("ATTACH DATABASE ':memory:' AS dbo");
        $quote = static function(string $name): string { return '['.$name.']'; };
        $gensKeys = ['_CLMN_GENS_NAME_','_CLMN_GENS_TYPE_','_CLMN_GENS_POINT_'];
        foreach (['_CLMN_GENS_RANK_','_CLMN_GENS_CHARIDX_'] as $key) if (isset($map[$key])) $gensKeys[] = $key;
        $characterKeys = ['_CLMN_CHR_NAME_'];
        if (isset($map['_CLMN_CHR_CHARIDX_'])) $characterKeys[] = '_CLMN_CHR_CHARIDX_';
        foreach ([['_TBL_GENS_',$gensKeys],['_TBL_CHR_',$characterKeys]] as [$tableKey,$keys]) {
            $names = array_map(static function(string $key) use ($map,$quote): string { return $quote($map[$key]); },$keys);
            $fixture->exec('CREATE TABLE dbo.'.$quote($map[$tableKey]).' ('.implode(',',$names).')');
            $insert = $fixture->prepare('INSERT INTO dbo.'.$quote($map[$tableKey]).' VALUES ('.implode(',',array_fill(0,count($keys),'?')).')');
            foreach (['Alpha','Beta','Low','Other'] as $i=>$name) {
                $values = ['_CLMN_GENS_NAME_'=>$name,'_CLMN_CHR_NAME_'=>$name,'_CLMN_GENS_TYPE_'=>$i===3?2:1,
                    '_CLMN_GENS_POINT_'=>$i===2?9999:12000,'_CLMN_GENS_RANK_'=>$i+8,'_CLMN_GENS_CHARIDX_'=>$i+11,'_CLMN_CHR_CHARIDX_'=>$i+11];
                $insert->execute(array_map(static function(string $key) use ($values) { return $values[$key]; },$keys));
            }
            $insert->closeCursor();
        }
        $converted = $contract;
        $routes = [];
        foreach ($export['catalog'] as $group) $routes[$group['table']['key']] = $group['connection'];
        $check($routes['_TBL_GENS_'] === $routes['_TBL_CHR_'], $variant.': export fixtures share one logical connection.');
        $converted['connection'] = $routes['_TBL_GENS_'];
        $converted['source'] = ['schema'=>'dbo','table'=>$map['_TBL_GENS_'],
            'lookup_key'=>$map['_CLMN_GENS_CHARIDX_'] ?? $map['_CLMN_GENS_NAME_'],
            'family'=>$map['_CLMN_GENS_TYPE_'],'contribution'=>$map['_CLMN_GENS_POINT_']];
        $converted['character'] = ['schema'=>'dbo','table'=>$map['_TBL_CHR_'],
            'lookup_key'=>isset($map['_CLMN_GENS_CHARIDX_']) ? $map['_CLMN_CHR_CHARIDX_'] : $map['_CLMN_CHR_NAME_'], 'name'=>$map['_CLMN_CHR_NAME_']];
        $converted['rank'] = isset($map['_CLMN_GENS_RANK_']) ? ['mode'=>'stored','column'=>$map['_CLMN_GENS_RANK_']]
            : ($export['gens_rank_mode']==='spk' ? ['mode'=>'dense_threshold','threshold'=>9999]
                : ['mode'=>'ordinal','tie_breakers'=>array_values(array_filter([$map['_CLMN_GENS_NAME_'],$map['_CLMN_GENS_CHARIDX_'] ?? null]))]);
        $legacy = Schema::gensQuery($map + ['_GENS_RANK_MODE_'=>$export['gens_rank_mode']]);
        $strict = Schema::gensReadPlan($converted)['sql'];
        foreach (['Alpha','Beta','Low','Other','Unknown'] as $name) {
            $rows = [];
            foreach ([$legacy,$strict] as $sql) {
                $statement = $fixture->prepare($sql); $statement->execute([$name]);
                $rows[] = $statement->fetch(PDO::FETCH_ASSOC); $statement->closeCursor();
            }
            $check($rows[0] === $rows[1],$variant.': legacy/strict result parity for '.$name);
        }
    }
    define('_CLMN_GENS_RANK_','AmbientRank'); define('_TBL_GENS_','AmbientTable'); define('_GENS_RANK_MODE_','spk');
    $check(Schema::gensReadPlan($contract) === $plan, 'Ambient constants do not change strict plan.');
    $check($read($contract,'Alpha')['Rank'] === 1 && $read($stored,'Alpha')['Rank'] === 8, 'Conflicting ambient rank/table/mode cannot affect executed strict reads.');
    $check(!class_exists('WebEngine\\Backend\\Game\\Features',false) && !class_exists('WebEngine\\Backend\\Database\\ConnectionProvider',false), 'No global capabilities or connection service resolved.');
    echo 'PASS: '.$checks.' strict Gens read contract checks. No live side effects.'.PHP_EOL;
} finally {
    spl_autoload_unregister($trap);
    foreach (['webengine.json','webengine.json.lock'] as $file) if (is_file($directory.'/'.$file)) unlink($directory.'/'.$file);
    rmdir($directory);
}