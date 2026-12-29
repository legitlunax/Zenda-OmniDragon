<?php
declare(strict_types=1);
/** Profile validation uses sanitized catalog facts and an owned config; no SQL/HTTP or installed writes. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(count($argv)!==1)throw new RuntimeException('This offline fixture takes no arguments.');
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\Features;
use WebEngine\Backend\Game\ServerModes;
$webengine=[];require $root.'/includes/config/compatibility.php';$registered=$webengine['file_compatibility'];
$checks=0;
function kayitoModeCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function kayitoModeReject(callable $call,string $label):void{try{$call();}catch(DomainException $expected){kayitoModeCheck(true,$label);return;}throw new RuntimeException('FAIL: '.$label);}
final class KayitoModeMetadataDatabase extends dB {
    public array $rows,$queries=[],$executed=[];
    public function __construct(array $rows){$this->rows=$rows;$this->dead=false;$this->ok=true;}
    public function fetchAllOrFail($sql,array $params=[]):array{
        if(strpos($sql,'FROM (SELECT object_id,name,schema_id FROM sys.tables UNION ALL SELECT object_id,name,schema_id FROM sys.views)')===false||$params!==['dbo'])throw new RuntimeException('Unreviewed non-catalog metadata query.');
        $this->queries[]=$sql;return $this->rows;
    }
    public function executeOrFail($sql,array $params=[]):int{
        $this->executed[]=$sql;return 1;
    }
}
$directory=sys_get_temp_dir().'/webengine-kayito-modes-'.bin2hex(random_bytes(8));mkdir($directory,0700);
$repository=new Repository($directory);
$initial=['server_files'=>'xteam','SQL_USE_2_DB'=>false,'SQL_DB_NAME'=>'MuOnline97k','SQL_DB_2_NAME'=>'MuOnline97k','SQL_DB_HOST'=>'invalid-fixture-host','SQL_DB_PORT'=>1433,'SQL_DB_USER'=>'fixture','SQL_DB_PASS'=>'fixture-only','SQL_PDO_DRIVER'=>3,'SQL_PASSWORD_ENCRYPTION'=>'none','password_max_len'=>10,'username_max_len'=>10,'admins'=>['Owner'=>100],'preserved_extension'=>['value'=>7]];
$repository->save('webengine',$initial);$modes=new ServerModes($root,$repository,$registered);
$facts=json_decode(file_get_contents($root.'/dev/fixtures/kayito97k-live-schema.json'),true,512,JSON_THROW_ON_ERROR);$native=[];$accounts=[];
foreach($facts['columns'] as $column){
    $row=['table_name'=>$column['table_name'],'column_name'=>$column['column_name'],'data_type'=>$column['sql_type'],'max_length'=>$column['max_length'],'is_nullable'=>$column['is_nullable'],'has_wzmd5'=>false];
    $native[]=$row;if($column['table_name']==='MEMB_INFO'){$row['table_name']='ZendaWeb_KAYITO_ACCOUNTS';$accounts[]=$row;}
}
$accounts[]=['table_name'=>'ZendaWeb_KAYITO_ACCOUNTS','column_name'=>'memb_guid','data_type'=>'int','max_length'=>4,'is_nullable'=>true,'has_wzmd5'=>false];
$metadata=array_merge($native,$accounts);$calls=[];
$fetch=static function(string $logical)use(&$metadata,&$calls):array{if(!in_array($logical,['MuOnline','Me_MuOnline'],true))throw new RuntimeException('Unexpected logical database.');$calls[]=$logical;return $metadata;};
try{
    $profile=$modes->profiles()['kayito97k'];$adapter=$modes->adapter('kayito97k');$catalog=$modes->catalog('kayito97k');
    kayitoModeCheck($profile['base']==='kayito97k'&&!$profile['custom']&&!$profile['deletable'],'Kayito is a protected built-in sparse profile.');
    kayitoModeCheck(count($catalog)===7,'Only the seven native/account-view mapping groups are required.');
    foreach(['_TBL_MASTERLVL_','_TBL_GENS_','_TBL_CASHSHOP_','_TBL_MUCASTLE_DATA_','_TBL_MUCASTLE_RS_','_TBL_MUCASTLE_SGL_','_TBL_ENHANCE_','_TBL_CH_'] as $key)kayitoModeCheck(!isset($catalog[$key]),'Sparse profile does not invent '.$key.'.');
    kayitoModeCheck($catalog['_TBL_CHR_']['table']['value']==='Character'&&$catalog['_TBL_GUILD_']['table']['value']==='Guild'&&$catalog['_TBL_AC_']['table']['value']==='AccountCharacter','Game tables remain their original direct native tables.');
    kayitoModeCheck($catalog['_TBL_MI_']['table']['value']==='ZendaWeb_KAYITO_ACCOUNTS'&&$catalog['_TBL_MI_']['columns']['_CLMN_MEMBID_']['value']==='memb_guid','Website identity uses only its explicitly named account view.');
    kayitoModeCheck($catalog['_TBL_VIP_']['table']['value']==='ZendaWeb_KAYITO_ACCOUNTS'&&$catalog['_TBL_VIP_']['connection']==='Me_MuOnline'&&$catalog['_TBL_VIP_']['columns']['_CLMN_VIP_ID_']['value']==='memb___id','Native VIP fields share the account view and account connection.');
    kayitoModeCheck($catalog['_TBL_VIP_']['columns']['_CLMN_VIP_TYPE_']['value']==='AccountLevel'&&$catalog['_TBL_VIP_']['columns']['_CLMN_VIP_DATE_']['value']==='AccountExpireDate','Native VIP level/expiration mappings are retained.');
    kayitoModeCheck($catalog['_TBL_CHR_']['columns']['_CLMN_CHR_GRSTS_']['value']==='GrandResetCount'&&!isset($catalog['_TBL_CHR_']['columns']['_CLMN_CHR_STAT_CMD_']),'Native grand resets and four-stat character layout are explicit.');
    for($slot=1;$slot<=5;++$slot)kayitoModeCheck($catalog['_TBL_AC_']['columns']['_CLMN_AC_GAMEID_'.$slot.'_']['value']==='GameID'.$slot,'Native character slot '.$slot.' is available.');
    kayitoModeCheck(!isset($catalog['_TBL_AC_']['columns']['_CLMN_AC_GAMEID_6_']),'Profile requires only its five native slots.');
    kayitoModeCheck($adapter['inventory_format']==='kayito97k'&&$adapter['inventory_bytes']===760&&$adapter['item_bytes']===10&&$adapter['class_change_inventory']==='full','Native inventory dimensions and whole-inventory class-change policy are retained.');
    kayitoModeCheck($adapter['rename_references']===[['OptionData','Name'],['ResetInfo','Name'],['RankingBloodCastle','Name'],['RankingDevilSquare','Name']],'Native option/reset/event name references are tracked.');
    foreach(['master_progression','master_skill_reset','leadership','gens','castle_siege','guild_unions','guild_ranks','account_control_code','modern_event_rankings','event_weekly_scores','legacy_character_mutations','legacy_character_market','legacy_class_change'] as $feature)kayitoModeCheck(!$modes->supports($feature,'kayito97k'),'Unavailable native capability stays disabled: '.$feature);
    foreach(['website_account_identity','case_sensitive_password','character_class_change','legacy_inventory_decoder'] as $feature)kayitoModeCheck($modes->supports($feature,'kayito97k'),'Verified capability remains available: '.$feature);
    $metadata=$native;$report=$modes->check('kayito97k',$fetch);
    kayitoModeCheck(!$report['ok'],'Native catalog alone cannot pretend the missing numeric identity exists.');
    $guidNative = $modes->kayitoGuidStatus('kayito97k', $native);
    kayitoModeCheck($guidNative['applicable'] && $guidNative['status'] === 'pending' && !$guidNative['installed'] && $guidNative['can_install'], 'Native Kayito status reports pending GUID addon with installation available.');
    kayitoModeReject(static function()use($modes,$fetch){$modes->activate('kayito97k',$modes->revision(),$fetch);},'Unprepared native account schema cannot activate.');
    kayitoModeCheck($repository->json('webengine')===$initial,'Rejected profile activation leaves existing configuration unchanged.');
    $metadata=array_merge($native,array_filter($accounts,static function($row){return $row['column_name']!=='memb_guid';}));
    kayitoModeCheck(!$modes->check('kayito97k',$fetch)['ok'],'A website account view without numeric identity is also rejected.');
    $metadata=array_merge($native,$accounts);$calls=[];
    kayitoModeCheck($modes->check('kayito97k',$fetch)['ok']&&count($calls)===count(array_unique($calls)),'Native facts plus the website account view pass with one read per logical database.');
    $guidVerified = $modes->kayitoGuidStatus('kayito97k', $metadata);
    kayitoModeCheck($guidVerified['applicable'] && $guidVerified['status'] === 'verified' && $guidVerified['installed'] && !$guidVerified['can_install'], 'Kayito facts with account view report verified GUID identity status.');
    $guidOther = $modes->kayitoGuidStatus('xteam', $metadata);
    kayitoModeCheck(!$guidOther['applicable'], 'Non-Kayito profile reports GUID status not applicable.');
    $inspection = $modes->profileInspection('kayito97k');
    kayitoModeCheck(isset($inspection['overview']['kayito_guid']) && $inspection['overview']['kayito_guid']['applicable'], 'Profile inspection includes Kayito GUID status.');
    $database=new KayitoModeMetadataDatabase($metadata);$provider=new ConnectionProvider($repository,true,static function()use($database):dB{return $database;});
    kayitoModeCheck($modes->check('kayito97k',$modes->metadataFetcher($provider))['ok']&&count($database->queries)===2,'Production metadata reader includes SQL views without reading game rows.');
    $installRes = $modes->installKayitoGuidFix($provider, 'kayito97k', $facts);
    kayitoModeCheck($installRes['ok'] && $installRes['batches_executed'] === 8 && count($database->executed) === 8, 'installKayitoGuidFix executes 8 schema batches on mock database.');
    kayitoModeReject(static function() use ($modes, $provider, $facts) { $modes->installKayitoGuidFix($provider, 'xteam', $facts); }, 'installKayitoGuidFix rejects non-Kayito server profile.');
    foreach(['phpmd5','sha256','wzmd5'] as $encoding){$repository->patchLegacy(['SQL_PASSWORD_ENCRYPTION'=>$encoding,'SQL_SHA256_SALT'=>'synthetic-salt']);kayitoModeCheck(!$modes->check('kayito97k',$fetch)['ok'],'Native varchar password storage rejects incompatible '.$encoding.'.');}
    $repository->save('webengine',$initial);
    kayitoModeReject(static function()use($modes){$modes->saveDraft('native-kayito','Native Kayito','kayito97k','',['_CLMN_CHR_STAT_CMD_'=>'Leadership'],$modes->revision());},'Custom profiles cannot reintroduce an absent native Command mapping.');
    $modes->saveDraft('native-kayito','Native Kayito','kayito97k','Synthetic renamed-column compatibility.',['_CLMN_CHR_NAME_'=>'NativeHeroName'],$modes->revision());
    foreach(['master_progression','castle_siege','guild_ranks'] as $feature)kayitoModeCheck(!$modes->supports($feature,'native-kayito'),'Named profiles inherit sparse capabilities: '.$feature);
    kayitoModeCheck($modes->adapter('native-kayito')['file']==='kayito97k.tables.php','Named profile inherits the trusted native capability/limit source.');
    foreach($metadata as &$row)if($row['table_name']==='Character'&&$row['column_name']==='Name')$row['column_name']='NativeHeroName';unset($row);
    $modes->activate('native-kayito',$modes->revision(),$fetch);$loaded=$modes->load('native-kayito');
    kayitoModeCheck($modes->active()==='native-kayito'&&_CLMN_CHR_NAME_==='NativeHeroName'&&_TBL_CHR_==='Character'&&_TBL_MI_==='ZendaWeb_KAYITO_ACCOUNTS','Validated named profile loads compatible aliases while retaining direct native tables.');
    kayitoModeCheck(array_keys($loaded['character_class'])===[0,1,16,17,32,33,48],'Runtime supplies exactly the seven native classic class codes.');
    kayitoModeCheck(is_array($loaded['map_list']??null)&&($loaded['map_list'][0]??null)==='Lorencia'&&($loaded['map_list'][2]??null)==='Devias'&&($loaded['map_list'][9]??null)==='Devil Square'&&($loaded['map_list'][10]??null)==='Icarus'&&($loaded['map_list'][16]??null)==='Blood Castle 6','Public map labels use the expected map_list contract and native map IDs.');
    foreach($loaded['character_class'] as $class)kayitoModeCheck($class['base_stats']['cmd']===0,'Classic class base stats expose no Command value.');
    kayitoModeCheck(!defined('_TBL_MASTERLVL_')&&!defined('_TBL_GENS_')&&!defined('_CLMN_CHR_STAT_CMD_')&&!Features::supports('guild_ranks')&&Features::limit('guild_members')===40,'Runtime publishes sparse capabilities and limits without phantom constants.');
    kayitoModeReject(static function()use($modes){$modes->load('xteam');},'A running request cannot silently change its loaded schema.');
    $stored=$repository->json('webengine');foreach(['SQL_DB_NAME','SQL_DB_PASS','admins','preserved_extension'] as $key)kayitoModeCheck($stored[$key]===$initial[$key],'Profile work preserves unrelated synthetic setting '.$key.'.');
    echo 'PASS: '.$checks.' Kayito sparse Server Mode checks. Catalog facts, fake reader and owned config only.'.PHP_EOL;
}finally{foreach(new DirectoryIterator($directory) as $entry)if(!$entry->isDot()&&$entry->isFile())unlink($entry->getPathname());if(is_dir($directory.'/private')){foreach(new DirectoryIterator($directory.'/private') as $entry)if(!$entry->isDot()&&$entry->isFile())unlink($entry->getPathname());rmdir($directory.'/private');}rmdir($directory);}
