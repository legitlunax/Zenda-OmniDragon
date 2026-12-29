<?php
declare(strict_types=1);
/** Isolated migration/runtime parity; no SQL, HTTP, installed config or CMS bootstrap. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
require_once $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\AutoDraftRuntime;
use WebEngine\Backend\Game\ServerModes;

if (($argv[1] ?? '') === '--load') {
    $repository = new Repository($argv[2]);
    $kernel = new \WebEngine\Backend\Kernel($argv[2], $repository);
    $runtime = $kernel->autoDraft();
    $content = $kernel->loadGameConfiguration();
    if ($kernel->serverModes()->adapter() !== $runtime->active()['adapter']) throw new RuntimeException('Kernel adapter bridge lost standalone behavior.');
    $mapping = [];
    foreach (get_defined_constants() as $key=>$value) if (preg_match('/^_(?:TBL|CLMN)_[A-Z0-9_]+_$/D', $key)) $mapping[$key] = $value;
    ksort($mapping);
    echo json_encode(['mappings'=>$mapping, 'content'=>$content, 'capabilities'=>WEBENGINE_GAME_CAPABILITIES, 'limits'=>WEBENGINE_GAME_LIMITS, 'gens_rank_mode'=>_GENS_RANK_MODE_], JSON_THROW_ON_ERROR);
    exit;
}
$checks = 0;
function autoCheck(bool $condition, string $label): void { global $checks; if (!$condition) throw new RuntimeException('FAIL: '.$label); ++$checks; }
function autoReject(callable $work, string $label): void { try { $work(); } catch (DomainException $error) { autoCheck(true,$label); return; } throw new RuntimeException('FAIL: '.$label); }
$directory = sys_get_temp_dir().'/webengine-autodraft-'.bin2hex(random_bytes(8));
mkdir($directory, 0700);
try {
    $webengine = []; require $root.'/includes/config/compatibility.php';
    $registered = $webengine['file_compatibility'];
    $repo = new Repository($directory);
    $settings = ['server_files'=>'xteam','SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>'1433','SQL_DB_NAME'=>'FixtureGame','SQL_DB_2_NAME'=>'FixtureGame','SQL_USE_2_DB'=>false,'SQL_PASSWORD_ENCRYPTION'=>'none','password_max_len'=>10,'username_max_len'=>10,'extension'=>['preserve'=>true]];
    $repo->save('webengine', $settings);
    $modes = new ServerModes($root, $repo, $registered);
    $runtime = new AutoDraftRuntime($repo);
    $customSettings=$settings;
    $customSettings['server_files']='renamed-server';
    $customSettings['server_modes']['profiles']['renamed-server']=['name'=>'Renamed server','base'=>'xteam','notes'=>'Pending edits must not leak.','draft'=>['_TBL_CHR_'=>'PendingCharacters'],'overrides'=>['_TBL_CHR_'=>'CommittedCharacters'],'activated'=>true];
    $repo->save('webengine',$customSettings);
    $customContract=$modes->exportAutoDraft();
    autoCheck($customContract['mappings']['_TBL_CHR_']==='CommittedCharacters','Migration captures committed overrides, never pending draft edits.');
    $repo->save('webengine',$settings);
    foreach (array_keys($registered) as $base) {
        $contract = $modes->exportAutoDraft($base);
        autoCheck($contract['provenance']['base'] === $base && !isset($contract['adapter']['file']), 'Standalone export retains behavior without executable file: '.$base);
        autoCheck(!defined('_TBL_MI_') && !defined('WEBENGINE_GAME_CAPABILITIES'), 'Export does not pollute request globals: '.$base);
        autoCheck($contract['adapter'] === array_replace(array_diff_key($registered[$base], ['file'=>true,'legacy_bases'=>true]), ['capabilities'=>$contract['capabilities'], 'commerce_family'=>$base]), 'All adapter behavior is preserved: '.$base);
        $rows = ['MuOnline'=>[], 'Me_MuOnline'=>[]];
        foreach ($contract['catalog'] as $group) foreach ($group['columns'] as $key=>$column) {
            $rows[$group['connection']][] = ['table_name'=>$contract['mappings'][$group['table']['key']], 'column_name'=>$contract['mappings'][$key]];
        }
        // Native synthetic password storage; other fields remain intentionally name-only.
        foreach ($rows as &$connectionRows) foreach ($connectionRows as &$row) {
            if ($row['table_name'] === $contract['mappings']['_TBL_MI_'] && in_array($row['column_name'],[$contract['mappings']['_CLMN_PASSWD_'],$contract['mappings']['_CLMN_USERNM_']],true)) $row += ['data_type'=>'varchar','max_length'=>10];
        }
        unset($connectionRows,$row);
        foreach ($rows as &$connectionRows) { $unique=[]; foreach ($connectionRows as $row) $unique[$row['table_name'].'.'.$row['column_name']]=$row; $connectionRows=array_values($unique); } unset($connectionRows);
        $fetch = static function(string $connection) use ($rows): array { return $rows[$connection]; };
        $revision = $runtime->revision();
        $runtime->stage($contract, $revision);
        autoCheck($runtime->check($fetch)['ok'], 'Standalone fresh schema check: '.$base);
        autoReject(static function() use ($runtime,$revision,$fetch): void { $runtime->activate($revision,$fetch); }, 'Stale revision cannot activate: '.$base);
        $runtime->activate($runtime->revision(),$fetch);
        autoCheck($runtime->active() === $contract && $repo->json('webengine')['extension'] === $settings['extension'], 'Activation preserves exact contract and unrelated configuration: '.$base);
        $withoutProfiles=$repo->json('webengine'); unset($withoutProfiles['server_files'],$withoutProfiles['server_modes']);
        $repo->save('webengine',$withoutProfiles);
        $process=proc_open([PHP_BINARY,__FILE__,'--load',$directory],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        fclose($pipes[0]); $out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($process);
        autoCheck($code===0 && $err==='', 'Kernel boots without server_files, server_modes, compatibility registry or mapping files: '.$base);
        $loaded=json_decode($out,true,64,JSON_THROW_ON_ERROR);
        foreach (['mappings','content','capabilities','limits','gens_rank_mode'] as $key) autoCheck($loaded[$key]===$contract[$key], 'Runtime parity '.$key.': '.$base);
        $bad=$contract; $bad['mappings']['_TBL_MI_']='dbo.Unsafe';
        autoReject(static function()use($bad):void{AutoDraftRuntime::validate($bad);},'Reject SQL fragments: '.$base);
        $bad=$contract; $bad['mappings']['_CLMN_UNCHECKED_']='Unchecked';
        autoReject(static function()use($bad):void{AutoDraftRuntime::validate($bad);},'Reject uncatalogued mapping bypass: '.$base);
        $bad=$contract; $bad['capabilities']['unsafe_override']=true;
        autoReject(static function()use($bad):void{AutoDraftRuntime::validate($bad);},'Capability views cannot disagree: '.$base);
        $drift = $rows;
        foreach ($drift as &$connectionRows) $connectionRows=array_values(array_filter($connectionRows,static function(array $row)use($contract):bool{return $row['table_name']!==$contract['mappings']['_TBL_CHR_']||$row['column_name']!==$contract['mappings']['_CLMN_CHR_NAME_'];})); unset($connectionRows);
        autoCheck(!$runtime->check(static function(string $connection) use($drift):array{return $drift[$connection];})['ok'],'Schema drift cannot pass: '.$base);
        $before=$repo->json('webengine');
        autoReject(static function()use($runtime,$drift):void{$runtime->activate($runtime->revision(),static function(string $connection)use($drift):array{return $drift[$connection];});},'Failed fresh check blocks activation: '.$base);
        autoCheck($repo->json('webengine')===$before,'Failed activation is atomic: '.$base);
        autoReject(static function()use($runtime):void{$runtime->deactivate($runtime->revision());},'Rollback requires a preserved legacy selection: '.$base);
        $rollback=$repo->json('webengine'); $rollback['server_files']=$base; $repo->save('webengine',$rollback);
        $runtime->deactivate($runtime->revision());
        autoCheck(!$runtime->enabled() && isset($repo->json('webengine')['game_autodraft']['draft']), 'Explicit rollback preserves the draft: '.$base);
        $runtime->activate($runtime->revision(),$fetch);
    }
    // Creation uses SQL domain specifications, not an adapter registry or executable vendor file.
    $repo->save('webengine', $settings);
    $source = $modes->exportAutoDraft('xteam');
    $metadata = ['MuOnline'=>[], 'Me_MuOnline'=>[]];
    foreach ($source['catalog'] as $group) foreach ($group['columns'] as $key=>$column) {
        $type = strpos($key, 'INV') !== false || strpos($key, 'LOGO') !== false ? 'varbinary' : (strpos($key, 'CLASS') !== false || preg_match('/(?:LVL|LEVEL|RSTS|RES|STR|AGI|VIT|ENE|CMD|POINT|EXP|MONEY|ZEN|CONNSTAT|SCORE|NUMBER|UNION|STATUS)/', $key) || $key === '_CLMN_MEMBID_' ? 'int' : 'varchar');
        $metadata[$group['connection']][] = ['table_name'=>$source['mappings'][$group['table']['key']], 'column_name'=>$source['mappings'][$key], 'data_type'=>$type, 'max_length'=>50];
    }
    $creator = new \WebEngine\Backend\Game\UniversalDraftCreator();
    foreach ($metadata as &$connectionRows) { $unique=[]; foreach ($connectionRows as $row) $unique[$row['table_name'].'.'.$row['column_name']]=$row; $connectionRows=array_values($unique); } unset($connectionRows);
    $behavior = array_intersect_key($source, array_flip(['adapter','content','capabilities','limits','gens_rank_mode']));
    autoReject(static function() use ($creator,$metadata,$settings): void { $creator->create($metadata,$settings,[]); }, 'Universal creation requires reviewed behavior, not an inferred vendor.');
    $result = $creator->create($metadata,$settings,$behavior);
    autoCheck(is_array($result['domains']) && array_key_exists('contract',$result), 'Profile-free creator returns discovery evidence.');
    if (!$result['complete']) throw new RuntimeException('Universal fixture incomplete: '.json_encode($result['errors']));
    autoCheck($result['contract']['provenance']['source']==='universal-discovery', 'New contract has no base-profile provenance.');
    autoCheck($result['contract']['adapter']['validate_password_storage']===true, 'Creator always requires password storage validation.');
    autoCheck(!$runtime->enabled(), 'Profile-free discovery does not activate configuration.');
    $runtime->stage($result['contract'],$runtime->revision());
    autoCheck(isset($repo->json('webengine')['game_autodraft']['draft']), 'Profile-free contract stages through normal revision protection.');
    $easy = $creator->autoConfigure($metadata,$settings,$source['content']);
    autoCheck($easy['complete'] && $easy['contract']['adapter']['commerce_family']==='unconfigured', 'Easy Setup creates a contract without a selected or guessed profile.');
    autoCheck($easy['contract']['content']===$source['content'], 'Easy Setup retains loaded display content without exporting an adapter.');
    autoCheck($easy['contract']['capabilities']['legacy_character_mutations']===false && $easy['contract']['capabilities']['legacy_inventory_decoder']===false, 'Easy Setup does not infer unsafe mutation or item decoding behavior.');
    autoCheck($easy['active_changed']===false && !$runtime->enabled(), 'Easy Setup never activates the configuration.');
    $preserved=$creator->autoConfigure($metadata,$settings,[],$source);
    autoCheck($preserved['contract']['adapter']['commerce_family']===$source['adapter']['commerce_family'] && $preserved['contract']['content']===$source['content'], 'Easy Setup retains explicitly reviewed existing strategy and content.');
    autoCheck(!$creator->autoConfigure($metadata,$settings,[],null,['_CLMN_USERNM_'=>'MissingUsername'])['complete'], 'Easy Setup unresolved corrections block draft creation.');
    $freshSettings=$settings; unset($freshSettings['server_files'],$freshSettings['server_modes']);
    $fresh=$creator->autoConfigure($metadata,$freshSettings);
    autoCheck($fresh['complete'] && isset($fresh['contract']['content']['character_class'][0]), 'Fresh Easy Setup requires neither legacy selection nor display content.');
    autoCheck(!isset($fresh['contract']['content']['character_class'][0]['base_stats']), 'Neutral display content does not invent mutation base stats.');
    $runtime->stage($fresh['contract'],$runtime->revision());
    autoCheck(!$runtime->enabled(), 'Fresh AutoConfigure staging preserves the active runtime.');
    $unresolved=$creator->create($metadata,$settings,$behavior,['_CLMN_USERNM_'=>'DoesNotExist']);
    autoCheck(!$unresolved['complete'] && $unresolved['contract']===null, 'Unresolved explicit overrides cannot silently disappear.');
    $changed=$repo->json('webengine');$changed['SQL_DB_NAME']='DifferentTarget';$repo->save('webengine',$changed);
    autoReject(static function()use($runtime):void{$runtime->active();},'Changed target fails closed instead of falling back to profiles.');
    echo 'PASS: '.$checks.' standalone autodraft migration/runtime checks. No live side effects.'.PHP_EOL;
} finally {
    foreach (['webengine.json','webengine.json.lock'] as $file) if(is_file($directory.'/'.$file)) unlink($directory.'/'.$file);
    rmdir($directory);
}