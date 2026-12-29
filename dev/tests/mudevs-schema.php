<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/** Portable MUDevs S21 checks against sanitized facts from the supplied vendor DDL. */
$root = dirname(__DIR__, 2);
if (($argv[1] ?? '') === '--worker') {
    if (($argv[2] ?? '') === 'override') {
        define('_TBL_ENHANCE_', 'FixtureEnhancement');
        define('_CLMN_ENH_POINT_', 'FixturePoints');
    }
    $custom = [];
    require $root.'/includes/config/mudevs-s21.tables.php';
    require $root.'/includes/config/mudevs-s21.tables.php';
    $mappings = [];
    foreach (get_defined_constants() as $key=>$value) if (preg_match('/^_(TBL|CLMN)_/', $key)) $mappings[$key] = $value;
    echo json_encode(['mappings'=>$mappings,'custom'=>$custom], JSON_THROW_ON_ERROR);
    exit;
}
require_once $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\ServerModes;
$checks = 0;
function muDevsCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    $checks++;
}
function muDevsWorker(bool $override = false): array {
    $pipes = [];
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', $override ? 'override' : ''],
        [1=>['pipe','w'],2=>['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated MUDevs mapping worker.');
    $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
    muDevsCheck($exit === 0 && $error === '', 'MUDevs adapter loads repeatedly without warnings: '.$error);
    return json_decode($output, true, 64, JSON_THROW_ON_ERROR);
}
$fixture = json_decode(file_get_contents($root.'/dev/fixtures/mudevs-s21-schema.json'), true, 64, JSON_THROW_ON_ERROR);
muDevsCheck(($fixture['source']['sha256'] ?? '') === '7d6686c49a65d26e53a29d14c167700a22bceda805505aa195c09af0351298a0', 'Schema fixture identifies the exact supplied DDL.');
$runtime = sys_get_temp_dir().'/webengine-mudevs-schema-'.bin2hex(random_bytes(8));
mkdir($runtime.'/includes/config', 0700, true);
foreach (['mudevs-s21.tables.php','season21-content.php'] as $file) copy($root.'/includes/config/'.$file, $runtime.'/includes/config/'.$file);
$repository = new Repository($runtime.'/includes/config');
$repository->save('webengine', ['server_files'=>'mudevs-s21']);
$modes = new ServerModes($runtime, $repository, ['mudevs-s21'=>['name'=>'MUDevs S21','file'=>'mudevs-s21.tables.php','validate_password_storage'=>true]]);
try {
    $catalog = $modes->catalog('mudevs-s21');
    muDevsCheck(count($catalog) === 14, 'All fourteen mapping groups are exposed by the editable catalog.');
    $runtimeData = muDevsWorker(); $seen = []; $fieldCount = 0;
    foreach ($catalog as $groupKey=>$group) {
        $table = $group['table']['value']; $columns = [];
        muDevsCheck(isset($fixture['tables'][$table]), 'Mapped table exists in the supplied DDL: '.$table);
        foreach ($fixture['tables'][$table]['columns'] as $column) $columns[$column['name']] = $column;
        muDevsCheck(($runtimeData['mappings'][$groupKey] ?? null) === $table, 'Runtime and AdminCP select the same table: '.$groupKey);
        $seen[$groupKey] = true; $fieldCount++;
        $mappedColumns = [];
        foreach ($group['columns'] as $key=>$column) {
            $name = $column['value'];
            muDevsCheck(isset($columns[$name]), 'Mapped column exists in the supplied DDL: '.$table.'.'.$name);
            muDevsCheck(($runtimeData['mappings'][$key] ?? null) === $name, 'Runtime and AdminCP select the same column: '.$key);
            muDevsCheck(!isset($mappedColumns[strtolower($name)]), 'Different fields do not alias the same column: '.$table.'.'.$name);
            $mappedColumns[strtolower($name)] = true; $seen[$key] = true; $fieldCount++;
        }
        $expected = in_array($groupKey, ['_TBL_MI_','_TBL_MS_','_TBL_VIP_'], true) ? 'Me_MuOnline' : 'MuOnline';
        muDevsCheck($group['connection'] === $expected, 'Group uses the appropriate account/game database: '.$groupKey);
    }
    muDevsCheck($fieldCount === 129 && count($runtimeData['mappings']) === $fieldCount, 'Every runtime mapping has a checked editable catalog field.');
    foreach (['_TBL_MC_','_TBL_CH_','_CLMN_SECCODE_','_CLMN_ML_NEXP_','_CLMN_ML_I4SP_','_CLMN_GENS_RANK_'] as $absent)
        muDevsCheck(!isset($runtimeData['mappings'][$absent]), 'Missing vendor fields are not invented: '.$absent);
    muDevsCheck($runtimeData['mappings']['_TBL_ENHANCE_'] === 'EnhanceSkillTree', 'Fourth skill tree uses the actual provided table name.');
    muDevsCheck($runtimeData['mappings']['_TBL_VIP_'] === 'MEMB_INFO' && $runtimeData['mappings']['_CLMN_VIP_TYPE_'] === 'AccountLevel', 'MUDevs VIP uses account level/expiration fields.');
    muDevsCheck($runtimeData['mappings']['_TBL_CASHSHOP_'] === 'CashShopData', 'Cash Shop currency mapping is explicit.');
    $custom = $runtimeData['custom'];
    muDevsCheck(count($custom['character_class']) === 76, 'Shared upstream evolution catalog covers all sixteen families.');
    foreach ($custom['character_class'] as $id=>$class) {
        $family = (string)$class['class_group'];
        muDevsCheck(isset($fixture['base_stats'][$family]), 'Family exists in vendor DefaultClassType seeds: '.$id);
        muDevsCheck($class['base_stats'] === $fixture['base_stats'][$family], 'Each evolution inherits the actual vendor base stats: '.$id);
    }
    foreach ([1,2,3,4,5,6,7,8,9,10] as $slot)
        muDevsCheck(($runtimeData['mappings']['_CLMN_AC_CHARIDX_'.$slot.'_'] ?? null) === 'CharacterIndex_'.$slot, 'Character slot has its actual identity mapping: '.$slot);
    $sizes = [];
    foreach ($fixture['tables'] as $table=>$definition) foreach ($definition['columns'] as $column) $sizes[$table.'.'.$column['name']] = $column['type'].$column['size'];
    foreach (['Character.Inventory'=>'varbinary(5975)','Character.MagicList'=>'varbinary(246)','MasterSkillTree.MasterSkill'=>'varbinary(360)','EnhanceSkillTree.EnhanceSkill'=>'varbinary(480)','EnhanceSkillTree.EnhanceSkillPassive'=>'varbinary(160)','Character.CharacterIndex'=>'bigint','MEMB_INFO.memb__pwd'=>'varchar(10)'] as $key=>$type)
        muDevsCheck(($sizes[$key] ?? null) === $type, 'Vendor storage format remains explicit: '.$key);
    $metadata = [];
    $fixedLengths = ['tinyint'=>1,'smallint'=>2,'int'=>4,'bigint'=>8,'bit'=>1,'real'=>4,'money'=>8,'datetime'=>8,'smalldatetime'=>4];
    foreach ($fixture['tables'] as $table=>$definition) foreach ($definition['columns'] as $column) {
        $length = $column['size'] !== null ? (int)trim($column['size'], '()') : $fixedLengths[$column['type']];
        $metadata[] = ['table_name'=>$table,'column_name'=>$column['name'],'data_type'=>$column['type'],'max_length'=>$length,
            'is_nullable'=>$column['nullable'] ? 1 : 0,'is_identity'=>$column['identity'] === null ? 0 : 1];
    }
    muDevsCheck($modes->check('mudevs-s21', static function(string $connection) use ($metadata): array { return $metadata; })['ok'], 'All adapter fields pass the real AdminCP metadata validation using vendor schema facts.');
    $missing = array_values(array_filter($metadata, static function(array $entry): bool {
        return !($entry['table_name'] === 'EnhanceSkillTree' && $entry['column_name'] === 'CharacterIndex');
    }));
    muDevsCheck(!$modes->check('mudevs-s21', static function(string $connection) use ($missing): array { return $missing; })['ok'], 'Missing enhancement identity prevents database validation.');
    $override = muDevsWorker(true);
    muDevsCheck($override['mappings']['_TBL_ENHANCE_'] === 'FixtureEnhancement' && $override['mappings']['_CLMN_ENH_POINT_'] === 'FixturePoints', 'Guarded MUDevs definitions preserve committed mapping overrides.');
    muDevsCheck($override['custom'] === $custom, 'Database overrides preserve vendor-specific class content.');
    muDevsCheck(!isset($custom['character_slot_limit']), 'Ten DDL slots do not automatically change the server creation limit.');
    foreach (['MEMB_INFO'=>'memb_guid','AccountCharacter'=>'AccountIndex','Character'=>'CharacterIndex','Guild'=>'Number'] as $table=>$identity) {
        $columns = array_column($fixture['tables'][$table]['columns'], null, 'name');
        muDevsCheck($columns[$identity]['identity'] === ['seed'=>1,'increment'=>1], 'Supplied identity seed and increment are preserved: '.$table.'.'.$identity);
    }
    muDevsCheck($fixture['tables']['MEMB_INFO']['primary_key'] === ['memb_guid'], 'Actual account primary key is its numeric member identity.');
    muDevsCheck($fixture['tables']['Character']['primary_key'] === ['Name','CharacterIndex'], 'Actual character primary key includes the character identity.');
    muDevsCheck($fixture['tables']['CashShopData']['primary_key'] === ['AccountID'], 'Actual wallet primary key uniquely identifies its account.');
} finally {
    // Only these exact generated files under our unique temporary directory are removed.
    $files = glob($runtime.'/includes/config/*');
    if (is_array($files)) foreach ($files as $f) if (is_file($f)) unlink($f);
    @rmdir($runtime.'/includes/config'); @rmdir($runtime.'/includes'); @rmdir($runtime);
}
echo 'PASS: '.$checks.' MUDevs vendor schema checks.'.PHP_EOL;
