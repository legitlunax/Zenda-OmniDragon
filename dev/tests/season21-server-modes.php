<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Activation and upgrade tests use schema facts and an external disposable configuration. */
$root=dirname(__DIR__,2);
require_once $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\ServerModes;
use WebEngine\Backend\Game\Schema;
$webengine=[];require $root.'/includes/config/compatibility.php';
$registered=$webengine['file_compatibility'];$checks=0;
function s21ModeCheck(bool $value,string $label):void{global $checks;if(!$value)throw new RuntimeException('FAIL: '.$label);$checks++;}
function s21ModeReject(callable $call,string $label):void{try{$call();}catch(DomainException $expected){s21ModeCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
$directory=sys_get_temp_dir().'/webengine-s21-modes-'.bin2hex(random_bytes(8));mkdir($directory,0700,true);
$repository=new Repository($directory);
$initial=['server_files'=>'xteam','SQL_ENABLE_MD5'=>false,'password_max_len'=>10,'username_max_len'=>10];
$repository->save('webengine',$initial);$modes=new ServerModes($root,$repository,$registered);
$facts=json_decode(file_get_contents($root.'/dev/fixtures/mudevs-s21-schema.json'),true,64,JSON_THROW_ON_ERROR);
$rows=[];
foreach($facts['tables'] as $table=>$definition)foreach($definition['columns'] as $column){
    preg_match('/\(([0-9]+)\)/',(string)$column['size'],$size);
    $rows[]=['table_name'=>$table,'column_name'=>$column['name'],'data_type'=>$column['type'],'max_length'=>isset($size[1])?(int)$size[1]:8,'has_wzmd5'=>false];
}
$fetch=static function(string $connection)use(&$rows):array{return $rows;};
try{
    foreach(array_keys($registered) as $id){
        s21ModeCheck(!$modes->profiles()[$id]['deletable'],'Built-in profile does not offer deletion: '.$id);
        s21ModeReject(static function()use($modes,$id){$modes->deleteDraft($id,$modes->revision());},'Built-in profile is protected against direct deletion: '.$id);
    }
    $modes->saveDraft('spk','SPK saved draft','spk','Keep built-in profile',[],$modes->revision());
    $defaultDraft=$repository->json('webengine');
    s21ModeReject(static function()use($modes){$modes->deleteDraft('spk',$modes->revision());},'Saving overrides for default SPK never makes it deletable.');
    s21ModeCheck(!$modes->profiles()['spk']['deletable']&&$repository->json('webengine')===$defaultDraft,'SPK default and its saved draft remain intact.');
    $repository->save('webengine',$initial);
    s21ModeCheck($modes->profiles()['mudevs-s21']['base']==='mudevs-s21','MUDevs uses its actual vendor adapter.');
    s21ModeCheck($modes->profiles()['igcn-s21']['base']==='igcn-s21','IGCN uses the deployed Season 21 adapter.');
    s21ModeCheck($modes->supports('legacy_character_market','xteam')&&!$modes->supports('legacy_character_market','mudevs-s21'),'Legacy functionality is preserved and unavailable vendor markets are gated.');
    s21ModeCheck($modes->check('mudevs-s21',$fetch)['ok'],'Supplied vendor metadata passes native account storage validation.');
    $unknown=static function(string $connection)use($rows):array{return array_map(static function(array $row):array{return ['table_name'=>$row['table_name'],'column_name'=>$row['column_name']];},$rows);};
    s21ModeCheck(!$modes->check('mudevs-s21',$unknown)['ok'],'Presence-only metadata cannot establish Season 21 password compatibility.');
    foreach(['phpmd5','sha256','wzmd5'] as $mode){
        $repository->patchLegacy(['SQL_PASSWORD_ENCRYPTION'=>$mode,'SQL_SHA256_SALT'=>'fixture-salt']);
        s21ModeCheck(!$modes->check('mudevs-s21',$fetch)['ok'],'Original varchar(10) rejects incompatible '.$mode.' storage.');
        $before=$repository->json('webengine');s21ModeReject(static function()use($modes,$fetch):void{$modes->activate('mudevs-s21',$modes->revision(),$fetch);},'Incompatible '.$mode.' cannot activate.');
        s21ModeCheck($repository->json('webengine')===$before,'Failed activation preserves all configuration.');
    }
    foreach($rows as &$row)if($row['table_name']==='MEMB_INFO'&&$row['column_name']==='memb__pwd'){$row['data_type']='binary';$row['max_length']=16;}unset($row);
    s21ModeCheck(!$modes->check('mudevs-s21',$fetch)['ok'],'WZ MD5 also requires its deployed function.');
    foreach($rows as &$row)$row['has_wzmd5']=true;unset($row);
    s21ModeCheck($modes->check('mudevs-s21',$fetch)['ok'],'Explicitly compatible WZ storage and function pass.');
    $repository->patchLegacy(['SQL_PASSWORD_ENCRYPTION'=>'sha256']);
    foreach($rows as &$row)if($row['table_name']==='MEMB_INFO'&&$row['column_name']==='memb__pwd')$row['max_length']=32;unset($row);
    s21ModeCheck($modes->check('mudevs-s21',$fetch)['ok'],'SHA256 accepts verified binary(32) with a configured salt.');
    $repository->patchLegacy(['username_max_len'=>11]);
    s21ModeCheck(!$modes->check('mudevs-s21',$fetch)['ok'],'Username capacity is checked before activation.');
    $repository->save('webengine',$initial);
    foreach($rows as &$row)if($row['table_name']==='MEMB_INFO'&&$row['column_name']==='memb__pwd'){$row['data_type']='varchar';$row['max_length']=10;}unset($row);
    $modes->activate('mudevs-s21',$modes->revision(),$fetch);
    s21ModeCheck($modes->active()==='mudevs-s21'&&$repository->json('webengine')['server_modes']['profiles']['mudevs-s21']['activated'],'Passing fresh check commits the native profile.');
    $legacy=$initial;$legacy['server_modes']['profiles']['mudevs-s21']=['name'=>'My old S21 draft','base'=>'xteam','notes'=>'Preserve saved meaning','draft'=>['_TBL_CHR_'=>'OldCharacters'],'overrides'=>['_TBL_CHR_'=>'OldCharacters'],'activated'=>true];
    $repository->save('webengine',$legacy);
    s21ModeCheck($modes->draft('mudevs-s21')['base']==='xteam'&&$modes->catalog('mudevs-s21')['_TBL_CHR_']['table']['value']==='OldCharacters','Pre-upgrade S21 mappings retain their original base and overrides.');
    s21ModeCheck($modes->supports('legacy_character_market','mudevs-s21'),'Old inherited profile capabilities retain their original meaning.');
    $modes->saveDraft('native-mudevs','Native MUDevs','mudevs-s21','',[],$modes->revision());
    s21ModeCheck($modes->draft('native-mudevs')['base']==='mudevs-s21'&&!$modes->supports('legacy_character_market','native-mudevs'),'New named profiles inherit the reviewed vendor semantics.');
    $invalid=$legacy;$invalid['server_modes']['profiles']['mudevs-s21']['base']='custom';$repository->save('webengine',$invalid);
    s21ModeReject(static function()use($modes):void{$modes->profiles();},'Unrelated adapter cannot impersonate a registered Season 21 ID.');
    // SPK facts are schema-only fixture data; no installed connection is resolved.
    $repository->save('webengine',$initial);
    $spkFacts=json_decode(file_get_contents($root.'/dev/fixtures/spk-schema.json'),true,64,JSON_THROW_ON_ERROR);$spkRows=[];
    foreach($spkFacts['columns'] as $column)$spkRows[]=['table_name'=>$column['table_name'],'column_name'=>$column['column_name'],'data_type'=>$column['data_type'],'max_length'=>$column['max_length'],'has_wzmd5'=>false];
    $spkFetch=static function(string $connection)use(&$spkRows):array{return $spkRows;};
    s21ModeCheck($modes->profiles()['spk']['name']==='SPK'&&!$modes->profiles()['spk']['custom'],'SPK is a built-in default profile.');
    $spkCheck=$modes->check('spk',$spkFetch);
    s21ModeCheck($spkCheck['ok']&&count($spkCheck['groups'])===13,'All thirteen SPK mapping groups match twelve inspected tables.');
    s21ModeCheck($modes->catalog('spk')['_TBL_CASHSHOP_']['columns']['_CLMN_CASH_WCOINC_']['value']==='WC'&&$modes->catalog('spk')['_TBL_CASHSHOP_']['columns']['_CLMN_CASH_WCOINP_']['value']==='WP','SPK exposes native short Coin columns.');
    s21ModeCheck(!isset($modes->catalog('spk')['_TBL_MC_'])&&!isset($modes->catalog('spk')['_TBL_CH_']),'Absent legacy credits/history tables are not required by SPK.');
    s21ModeCheck($repository->json('webengine')===$initial,'Listing and checking SPK does not switch the active deployment.');
    $savedRows=$spkRows;$spkRows=array_values(array_filter($spkRows,static function($row){return $row['table_name']!=='CashShopData'||$row['column_name']!=='WC';}));
    s21ModeCheck(!$modes->check('spk',$spkFetch)['ok'],'Missing native Coin storage fails SPK validation.');
    s21ModeReject(static function()use($modes,$spkFetch){$modes->activate('spk',$modes->revision(),$spkFetch);},'Missing SPK columns cannot activate.');
    s21ModeCheck($repository->json('webengine')===$initial,'Failed SPK activation preserves settings.');$spkRows=$savedRows;
    $modes->activate('spk',$modes->revision(),$spkFetch);$custom=$modes->load('spk');
    s21ModeCheck($modes->active()==='spk'&&_CLMN_CASH_GOBLIN_==='WG'&&_CLMN_CASH_RUUD_==='RD'&&_CLMN_CASH_AT_==='AT','Validated SPK loads every native Coin identifier.');
    s21ModeCheck(_TBL_MASTERLVL_==='MasterSkillTree'&&_CLMN_VIP_TYPE_==='AccountLevel'&&_CLMN_VIP_DATE_==='AccountExpireDate','SPK loads master and VIP mappings.');
    s21ModeCheck(!defined('_CLMN_CHR_CHARIDX_')&&!defined('_TBL_ENHANCE_'),'SPK retains name identity without importing Season 21 indexes/trees.');
    $baseGroups=array_unique(array_map(static function($class){return $class['class_group'];},$custom['character_class']));
    s21ModeCheck(count($baseGroups)===7&&!isset($custom['character_class'][112])&&!isset($custom['character_class'][7]),'SPK display content contains seven classic class families.');
    s21ModeCheck($modes->supports('character_class_change','spk')&&!$modes->supports('legacy_inventory_decoder','spk'),'Unified SPK class changes use the authorized website stat policy without enabling the inventory decoder.');
    s21ModeCheck($modes->adapter('spk')['class_change_inventory']==='full'&&$modes->adapter('spk')['inventory_bytes']===3776,'SPK class changes require the complete verified native inventory.');
    s21ModeCheck($modes->catalog('spk')['_TBL_MASTERLVL_']['columns']['_CLMN_ML_ACCID_']['value']==='AccountID','SPK master progression exposes its account owner for transactional sales.');
    $liveFacts=json_decode(file_get_contents($root.'/dev/fixtures/spk-live-schema.json'),true,64,JSON_THROW_ON_ERROR);$liveRows=[];
    foreach($liveFacts['columns'] as $column)$liveRows[]=['table_name'=>$column['table_name'],'column_name'=>$column['column_name'],'data_type'=>$column['sql_type'],'max_length'=>$column['max_length'],'has_wzmd5'=>false];
    $liveFetch=static function(string $connection)use($liveRows):array{return $liveRows;};
    s21ModeCheck($modes->check('spk',$liveFetch)['ok'],'Current live SPK metadata passes profile validation without connecting to the database.');
    $fixtureDb=new PDO('sqlite::memory:');$fixtureDb->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $fixtureDb->exec('CREATE TABLE SpkGensFixture (Name TEXT,Family INTEGER,Contribution INTEGER)');
    $fixtureDb->exec("INSERT INTO SpkGensFixture VALUES ('A',1,20000),('B',1,20000),('C',1,10000),('D',1,9999),('E',2,12000),('F',2,10000),('G',2,1)");
    $rankRows=$fixtureDb->query('SELECT Name,WebEngineGensRank FROM '.Schema::rankedGens(['_TBL_GENS_'=>'SpkGensFixture']).' ORDER BY Name')->fetchAll(PDO::FETCH_KEY_PAIR);
    s21ModeCheck(array_map('intval',array_values($rankRows))===[1,1,2,0,1,2,0],'SPK Gens preserves dense ties, separate families and the server threshold.');
    s21ModeReject(static function()use($modes){$modes->load('xteam');},'SPK rank semantics cannot leak into another profile in one request.');
    echo 'PASS: '.$checks.' Season 21 / SPK activation, storage, rank and upgrade checks.'.PHP_EOL;
}finally{
    $clean = static function(string $dir) use(&$clean): void {
        foreach(scandir($dir) ?: [] as $entry) {
            if($entry === '.' || $entry === '..') continue;
            $path = $dir . '/' . $entry;
            is_dir($path) ? $clean($path) : unlink($path);
        }
        rmdir($dir);
    };
    if(is_dir($directory)) $clean($directory);
}
