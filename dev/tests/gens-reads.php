<?php
declare(strict_types=1);
/** Isolated Gens characterization: SQLite fixtures, no installed configuration or SQL Server. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Database\Universal\CapabilityRegistry;
use WebEngine\Backend\Database\Universal\UniversalDataAccess;
use WebEngine\Backend\Game\Schema;
use WebEngine\Backend\Game\ServerModes;

$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};
$reject = static function(callable $work, string $type, string $label) use ($check): void {
    try { $work(); } catch (Throwable $error) { $check($error instanceof $type, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
};
$directory = sys_get_temp_dir() . '/omni-gens-read-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$previous = CapabilityRegistry::active();
$trap = static function(string $class): void {
    if ($class === 'WebEngine\\Backend\\Game\\Features') throw new LogicException('Unexpected global capability evaluation.');
};
spl_autoload_register($trap, true, true);
try {
    $config = new Repository($directory);
    $config->save('webengine', ['server_files'=>'xteam','SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,
        'SQL_DB_NAME'=>'GameFixture','SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true,
        'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
    $db = dB::fromPdo(new PDO('sqlite::memory:'));
    $db->executeOrFail('CREATE TABLE Heroes (Hero TEXT, HeroIndex INTEGER, Clan INTEGER, Merit INTEGER, StoredRank INTEGER)');
    $db->executeOrFail("INSERT INTO Heroes VALUES ('Alpha',11,1,12000,8),('Beta',22,1,12000,9),('Low',33,1,9999,10),('Other',44,2,15000,2)");
    $db->executeOrFail('CREATE TABLE Factions (Member TEXT, MemberIndex INTEGER, Side INTEGER, Score INTEGER, Position INTEGER)');
    $db->executeOrFail("INSERT INTO Factions VALUES ('Alpha',11,1,12000,8),('Beta',22,1,12000,9),('Low',33,1,9999,10),('Other',44,2,15000,2)");
    $db->executeOrFail('CREATE TABLE IndexedFactions (Member TEXT, MemberIndex INTEGER, Side INTEGER, Score INTEGER)');
    $db->executeOrFail("INSERT INTO IndexedFactions VALUES ('StaleAlpha',11,1,12000),('StaleBeta',22,1,12000),('StaleLow',33,1,9999)");
    $connections = [];
    $provider = new ConnectionProvider($config, false, static function(string $logical) use ($db,&$connections): dB { $connections[] = $logical; return $db; });
    $base = ['_TBL_GENS_'=>'Factions','_TBL_CHR_'=>'Heroes','_CLMN_CHR_NAME_'=>'Hero',
        '_CLMN_GENS_NAME_'=>'Member','_CLMN_GENS_TYPE_'=>'Side','_CLMN_GENS_POINT_'=>'Score','_GENS_RANK_MODE_'=>'ordinal'];
    $make = static function(array $constants, array $caps, string $status = 'matched') use ($provider): UniversalDataAccess {
        return new UniversalDataAccess($provider, ['constants'=>$constants,'domains'=>['gens'=>[
            'status'=>$status,'connection'=>'Me_MuOnline','table'=>$constants['_TBL_GENS_'] ?? 'Factions']]], new CapabilityRegistry($caps));
    };
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['gens'=>false]]));
    $enabled = ['flags'=>['gens'=>true]];
    foreach ([$enabled, ['operations'=>['gens'=>['supported'=>true]]]] as $caps) {
        $sdk = $make($base,$caps);
        $check($sdk->getGensInfo('Alpha') === ['family'=>1,'rank'=>1,'contribution'=>12000], 'Explicit flag/operation approval bypasses global denial and preserves integer output.');
        $check($sdk->getGensInfo('Beta')['rank'] === 2, 'Ordinal rank orders equal contribution by name.');
        $check($sdk->getGensInfo('Other')['rank'] === 1, 'Ordinal rank partitions by family.');
        $check($sdk->getGensInfo("Alpha' OR 1=1 --") === null, 'Character lookup remains parameterized.');
    }
    $check(end($connections) === 'Me_MuOnline', 'SDK retains declared Gens logical connection.');
    $stored = $base; $stored['_CLMN_GENS_RANK_'] = 'Position';
    $check($make($stored,$enabled)->getGensInfo('Alpha')['rank'] === 8, 'Stored native rank is not recomputed.');
    $check(strpos(Schema::gensQuery($stored),'ROW_NUMBER') === false, 'Stored rank query bypasses ranking window.');
    $spk = $base; $spk['_GENS_RANK_MODE_'] = 'spk';
    $sdk = $make($spk,$enabled);
    $check($sdk->getGensInfo('Alpha')['rank'] === 1 && $sdk->getGensInfo('Beta')['rank'] === 1, 'SPK dense rank preserves ties above threshold.');
    $check($sdk->getGensInfo('Low')['rank'] === 0, 'SPK contribution 9999 remains below the strict threshold.');
    $indexed = $base; $indexed['_TBL_GENS_'] = 'IndexedFactions';
    $indexed['_CLMN_GENS_CHARIDX_'] = 'MemberIndex'; $indexed['_CLMN_CHR_CHARIDX_'] = 'HeroIndex';
    $check($make($indexed,$enabled)->getGensInfo('Alpha') === ['family'=>1,'rank'=>1,'contribution'=>12000], 'Paired index relationship finds a character even when Gens name is stale.');
    $check(strpos(Schema::gensQuery($indexed),'G.[MemberIndex]=C.[HeroIndex]') !== false, 'Index relationship uses both reviewed key identifiers.');
    $unpaired = $indexed; unset($unpaired['_CLMN_CHR_CHARIDX_']);
    $check($make($unpaired,$enabled)->getGensInfo('Alpha') === null, 'Current one-sided index behavior falls back to name join; not inferred as a complete relationship.');
    $inline = $base;
    $inline['_TBL_GENS_'] = 'Heroes'; $inline['_CLMN_GENS_NAME_'] = 'Hero';
    $inline['_CLMN_GENS_TYPE_'] = 'Clan'; $inline['_CLMN_GENS_POINT_'] = 'Merit'; $inline['_CLMN_GENS_RANK_'] = 'StoredRank';
    $check($make($inline,$enabled)->getGensInfo('Beta') === ['family'=>1,'rank'=>9,'contribution'=>12000], 'Explicit same-table inline layout retains existing self-join behavior.');
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['gens'=>true]]));
    foreach ([['flags'=>['gens'=>false]], ['operations'=>['gens'=>['supported'=>false]]],
        ['flags'=>['gens'=>false],'operations'=>['gens'=>['supported'=>true]]]] as $caps) {
        $before = count($connections);
        $check($make($base,$caps)->getGensInfo('Alpha') === null && count($connections) === $before, 'Explicit denial/flag precedence returns null before connection resolution.');
    }
    foreach (['missing','ambiguous'] as $status) {
        $before = count($connections);
        $check($make($base,$enabled,$status)->getGensInfo('Alpha') === null && count($connections) === $before, 'Unavailable domain returns null before resolving connections.');
    }
    $bad = $base; $bad['_TBL_GENS_'] = 'Unsafe; DROP TABLE Heroes';
    $before = count($connections);
    $reject(static function() use ($make,$bad,$enabled): void { $make($bad,$enabled)->getGensInfo('Alpha'); }, DomainException::class, 'Unsafe constant identifier rejects.');
    $check(count($connections) === $before, 'Unsafe identifier rejects before connection resolution.');
    $check($make($base,$enabled)->getGensInfo('Unknown') === null, 'Successful-empty lookup remains null.');
    $descriptorOnly = ['constants'=>$base,'domains'=>['gens'=>['status'=>'matched','connection'=>'Unknown',
        'table'=>'IgnoredSemanticTable','columns'=>['family'=>['status'=>'matched','column'=>'IgnoredFamily']]]]];
    $legacySdk = new UniversalDataAccess($provider,$descriptorOnly,new CapabilityRegistry($enabled));
    $check($legacySdk->getGensInfo('Alpha') === ['family'=>1,'rank'=>1,'contribution'=>12000], 'Current query uses constants rather than semantic table/column descriptors; strict descriptor translation remains outstanding.');
    $check(end($connections) === 'MuOnline', 'Current invalid descriptor routing falls back to game connection; not safe for guarded draft adoption.');
    $missing = $base; $missing['_TBL_GENS_'] = 'MissingRows';
    $reject(static function() use ($make,$missing,$enabled): void { $make($missing,$enabled)->getGensInfo('Alpha'); }, RuntimeException::class, 'Driver failure propagates rather than fabricating empty state.');
    $check(!class_exists('WebEngine\\Backend\\Game\\Features',false), 'Explicit capability paths never load global Features.');
    // Pure query characterization against all registered migration exports.
    $webengine = []; require dirname(__DIR__,2) . '/includes/config/compatibility.php';
    $modes = new ServerModes(dirname(__DIR__,2),$config,$webengine['file_compatibility']);
    foreach (array_keys($webengine['file_compatibility']) as $variant) {
        $contract = $modes->exportAutoDraft($variant);
        if (!isset($contract['mappings']['_TBL_GENS_'])) {
            $check(($contract['capabilities']['gens'] ?? true) === false, $variant . ': absent Gens is explicitly unsupported.');
            continue;
        }
        $constants = $contract['mappings'] + ['_GENS_RANK_MODE_'=>$contract['gens_rank_mode']];
        $sql = Schema::gensQuery($constants);
        $check(substr_count($sql,'?') === 1, $variant . ': exported query has one character parameter.');
        $check(strpos($sql,'G.' . Schema::id('_CLMN_GENS_TYPE_','Family',$constants) . ' AS Family') !== false, $variant . ': family identifier survives export.');
        $check(strpos($sql, isset($constants['_CLMN_GENS_RANK_']) ? 'G.' . Schema::id('_CLMN_GENS_RANK_','Rank',$constants) . ' AS Rank' : ($contract['gens_rank_mode'] === 'spk' ? 'DENSE_RANK()' : 'ROW_NUMBER()')) !== false, $variant . ': stored/dense/ordinal rank branch preserved.');
    }
    // Characterize remaining helper risk, not approval for draft adoption.
    $beforeSql = Schema::gensQuery($base);
    define('_CLMN_GENS_RANK_', 'AmbientRank');
    $check(strpos($beforeSql,'ROW_NUMBER()') !== false && strpos(Schema::gensQuery($base),'G.[AmbientRank] AS Rank') !== false, 'Absent explicit rank key still consults ambient constants; future strict mapping must prevent this.');
    spl_autoload_unregister($trap);
    CapabilityRegistry::setActive(new CapabilityRegistry(['flags'=>['gens'=>false]]));
    $before = count($connections);
    $check($make($base,[])->getGensInfo('Alpha') === null && count($connections) === $before, 'Absent instance decision preserves legacy global denial.');
    echo 'PASS: ' . $checks . ' Gens read checks. No live side effects.' . PHP_EOL;
} finally {
    spl_autoload_unregister($trap);
    CapabilityRegistry::setActive($previous);
    foreach (['webengine.json','webengine.json.lock'] as $file) if (is_file($directory . '/' . $file)) unlink($directory . '/' . $file);
    rmdir($directory);
}