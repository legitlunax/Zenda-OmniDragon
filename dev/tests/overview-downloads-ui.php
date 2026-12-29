<?php
declare(strict_types=1);
/** Offline rendering and request fixtures. No installed bootstrap, SQL, HTTP or config writes. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
require $root.'/includes/classes/class.database.php';
define('access','admincp');define('__ROOT_DIR__',$root.'/');define('__WEBENGINE_VERSION__','fixture');
require $root.'/admincp/inc/actions.php';
$checks=0;
function uiCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function config($key,$return=false){if($key==='SQL_USE_2_DB')return $GLOBALS['overviewTwoDatabases']??false;return $key==='admins'?['FixtureOwner'=>100]:false;}
function webengineConfigs(){return ['SQL_DB_NAME'=>'FixtureGame'];}
function loadConfig($key){return [];}
function admincp_allowed($key){return !in_array($key,$GLOBALS['deniedModules']??[],true);}
function admincp_base($key=''){return '/admincp/?module='.$key;}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture">';}
function csrf_validate(){return true;}
function message($type,$text){echo '<p role="alert">'.htmlspecialchars($text,ENT_QUOTES,'UTF-8').'</p>';}
function loadModuleConfigs($key){}
function mconfig($key){if(array_key_exists($key,$GLOBALS['downloadSettings']??[]))return $GLOBALS['downloadSettings'][$key];return !in_array($key,$GLOBALS['hiddenSections']??[],true);}
function loadCache($key){return $GLOBALS['downloadRows'];}
function lang($key,$return=false){return $key==='downloads_txt_4'?'MB':'Download';}
function getDownloadsList(){return $GLOBALS['downloadRows'];}
function addDownload(...$args){$GLOBALS['addedDownload']=$args;return true;}
function editDownload(...$args){throw new LogicException('Unexpected edit.');}
function deleteDownload(...$args){throw new LogicException('Unexpected delete.');}
function custom($key){return [0=>['Wizard'],16=>['Knight'],32=>['Elf']];}
set_error_handler(static function($severity,$message,$file,$line){if(!(error_reporting()&$severity))return false;throw new ErrorException($message,0,$severity,$file,$line);});
$dB=new class extends dB {
    public bool $vip=true;
    public bool $guid=true;
    public bool $broken=false;
    public array $queries=[];
    public int $closed=0;
    public int $count=23;
    public bool $connection=true;
    public bool $throwDirectory=false;
    public ?array $directoryRows=null;
    public function __construct(){}
    public function query($sql,$array=''){
        $this->queries[]=$sql;
        if(!$this->connection&&strpos($sql,'[ConnectTM]')!==false)return false;
        if((!$this->vip&&strpos($sql,'AccountLevel')!==false)||(!$this->guid&&strpos($sql,'memb_guid')!==false))return false;
        return new class($this){private $owner;public function __construct($owner){$this->owner=$owner;}public function closeCursor(){$this->owner->closed++;}};
    }
    public function query_fetch_single($sql,$array=''){$this->queries[]=$sql;return $this->broken?false:['result'=>$this->count];}
    public function query_fetch($sql,$array=''){$this->queries[]=$sql;if($this->throwDirectory)throw new RuntimeException('Private driver failure');if($this->broken)return false;if($this->directoryRows!==null)return $this->directoryRows;return [['memb_guid'=>$this->guid?7:null,'memb___id'=>'<Player>','mail_addr'=>'test@example.invalid','bloc_code'=>0,'LastConnection'=>null,'AccountLevel'=>$this->vip?1:null,'AccountExpireDate'=>null]];}
};
$dB2=$dB;
$GLOBALS['dB']=$dB;
$GLOBALS['dB2']=$dB;
$_SESSION=['username'=>'FixtureOwner'];

// The Omniversal SDK is the only overview reader authority, so the home page
// asks the real mapped reader. The reader owns the statement and the
// projection; the fixture only owns the driver.
$overviewConfigDirectory=sys_get_temp_dir().'/overview-downloads-'.bin2hex(random_bytes(6));
mkdir($overviewConfigDirectory,0700,true);
$overviewConfig=new \WebEngine\Backend\Config\Repository($overviewConfigDirectory);
$overviewConfig->save('webengine',['SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'FixtureGame',
    'SQL_DB_2_NAME'=>'Me_MuOnline','SQL_USE_2_DB'=>true,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
$overviewConfig->save('vip',['vip_database'=>'Me_MuOnline','vip_table'=>'MEMB_INFO','vip_id_col'=>'memb___id',
    'vip_level_col'=>'AccountLevel','vip_expire_col'=>'AccountExpireDate','vip_user_id'=>'username']);
$overviewProvider=new \WebEngine\Backend\Database\ConnectionProvider($overviewConfig,true,static function($name):dB{
    // The account handle owns the account reads. A deployment with two
    // databases routes them to the second handle; a single-database
    // deployment routes them to the only one.
    if($name==='Me_MuOnline')return ($GLOBALS['overviewTwoDatabases']??false)?$GLOBALS['dB2']:$GLOBALS['dB'];
    return $GLOBALS['dB'];
});
$overviewColumn=static function($name){return ['status'=>'matched','column'=>$name];};
$overviewMapping=['constants'=>['ZendaWeb_CRON'=>'CronTasks'],'domains'=>[
    'account'=>['status'=>'matched','connection'=>'Me_MuOnline','table'=>'MEMB_INFO','columns'=>[
        'username'=>$overviewColumn('memb___id'),'email'=>$overviewColumn('mail_addr'),
        'block_code'=>$overviewColumn('bloc_code'),'member_guid'=>$overviewColumn('memb_guid')]],
    'online_status'=>['status'=>'matched','connection'=>'Me_MuOnline','table'=>'MEMB_STAT','columns'=>[
        'account_id'=>$overviewColumn('memb___id'),'connect_stat'=>$overviewColumn('ConnectStat')]],
    'character'=>['status'=>'matched','connection'=>'MuOnline','table'=>'Character','columns'=>[]],
    'guild'=>['status'=>'matched','connection'=>'MuOnline','table'=>'Guild','columns'=>[]],
]];
$overviewCapabilities=new \WebEngine\Backend\Database\Universal\CapabilityRegistry(['flags'=>['account_guid'=>true]]);
$overviewData=new \WebEngine\Backend\Database\Universal\UniversalDataAccess($overviewProvider,$overviewMapping,$overviewCapabilities);
$overviewReads=new \WebEngine\Backend\Omniversal\MappedOverviewReads($overviewProvider,$overviewConfig,static function()use($overviewData){return $overviewData;});
function backend(){return $GLOBALS['overviewBackend'];}
$GLOBALS['overviewBackend']=new class{
    public function omniversalSdk(){return new class{
        public function overviewCounts(){return $GLOBALS['overviewReads'];}
        public function overviewDirectory(){return $GLOBALS['overviewReads'];}
    };}
    public function has($name){return false;}
};
$GLOBALS['overviewReads']=$overviewReads;
foreach([[true,true,false],[false,false,false],[false,true,true]] as [$vip,$guid,$broken]){
    $dB->vip=$vip;$dB->guid=$guid;$dB->broken=$broken;
    ob_start();require $root.'/admincp/modules/home.php';$html=ob_get_clean();
    uiCheck(strpos($html,'id="overview-title"')!==false,'Overview renders with optional schema capabilities missing');
    uiCheck(strpos($html,'&lt;Player&gt;')!==false||$broken,'Account names are escaped');
    uiCheck(!$broken||strpos($html,'Currently unavailable')!==false,'Query failures are not reported as zero');
    uiCheck(!$broken||strpos($html,'Account data is temporarily unavailable')!==false,'Account read outages have a distinct state');
    uiCheck($guid||strpos($html,'Account directory')!==false,'GUID-less profiles do not claim registration chronology');
    $metricDom=new DOMDocument();$previousLibxml=libxml_use_internal_errors(true);
    try{$metricDom->loadHTML('<?xml encoding="UTF-8">'.$html);}finally{libxml_clear_errors();libxml_use_internal_errors($previousLibxml);}
    $metricXp=new DOMXPath($metricDom);
    uiCheck($metricXp->query('//article[contains(@class,"overview-metric")]/strong')->length===6,'Read-contract extraction preserves all six metric cards');
    uiCheck($metricXp->query('//article[contains(@class,"overview-metric")]/strong[text()="23"]')->length===($broken?0:($vip?6:5)),'Read-contract extraction preserves values and optional VIP outage rendering');
}
$dB->broken=false;$dB->count=0;
ob_start();require $root.'/admincp/modules/home.php';$zeroHtml=ob_get_clean();
uiCheck(substr_count($zeroHtml,'<strong>0</strong>')===5,'Real zero renders as zero while unsupported VIP remains unavailable');
uiCheck($dB->closed>0,'Capability probes release their cursors');
uiCheck(strpos(implode("\n",$dB->queries),'[Me_MuOnline].[dbo].[MEMB_INFO]')!==false,'Overview uses the SDK-configured qualified account table, not page-global settings');
// M1a: characterize the actual legacy renderer before introducing a typed reader.
// Synthetic rows deliberately preserve join multiplicity and database-provided order.
$renderOverview=static function()use($root,$dB,$dB2):string{
    ob_start();try{require $root.'/admincp/modules/home.php';return ob_get_contents();}finally{ob_end_clean();}
};
$row=['memb_guid'=>42,'memb___id'=>'<A & "B">','mail_addr'=>'<mail@example.invalid>','bloc_code'=>2,'LastConnection'=>null,'AccountLevel'=>null,'AccountExpireDate'=>null];
$dB->vip=true;$dB->guid=true;$dB->queries=[];
$dB->directoryRows=[$row,$row];
$directoryHtml=$renderOverview();
$directorySql=array_values(array_filter($dB->queries,static function($sql){return strpos($sql,'SELECT TOP 12 ')===0;}));
uiCheck(count($directorySql)===1,'Directory performs one bounded row read');
$sql=$directorySql[0];
uiCheck(strpos($sql,'ORDER BY m.[memb_guid] DESC')!==false,'GUID profiles retain descending GUID order');
uiCheck(substr_count($sql,'LEFT JOIN ')===2,'Status and supported VIP remain left joins');
uiCheck(strpos($sql,'COLLATE DATABASE_DEFAULT')!==false,'Cross-database username joins retain collation');
uiCheck(strpos($sql,'DISTINCT')===false&&strpos($sql,'GROUP BY')===false,'Limit applies to joined rows without deduplication');
uiCheck(strpos($sql,'s.[ConnectTM] AS LastConnection')!==false,'Connection timestamp uses status ConnectTM');
uiCheck(strpos($sql,'SELECT *')===false&&stripos($sql,'password')===false,'Directory projection excludes credentials and wildcard reads');
uiCheck(substr_count($directoryHtml,'class="overview-account-name"')===2,'Duplicate joined rows are retained');
uiCheck(strpos($directoryHtml,'&lt;A &amp; &quot;B&quot;&gt;')!==false&&strpos($directoryHtml,'&lt;mail@example.invalid&gt;')!==false,'Private account and email fields are escaped');
uiCheck(strpos($directoryHtml,'players&amp;view=accounts&amp;account='.rawurlencode($row['memb___id']))!==false,'Selected-account URL opens Zenda and is encoded then escaped');
uiCheck(strpos($directoryHtml,'>Banned</span>')!==false,'Any nonzero directory block code is labeled banned');
uiCheck(strpos($directoryHtml,'>Standard</span>')!==false,'Null VIP level on supported mapping remains Standard');
$GLOBALS['deniedModules']=['accountinfo'];
$deniedHtml=$renderOverview();
uiCheck(strpos($deniedHtml,'class="overview-account-link"')===false&&strpos($deniedHtml,'Actions</span>')===false,'Denied account action removes links and header');
uiCheck(substr_count($deniedHtml,'class="overview-account-name"')===2,'Link denial does not silently remove existing private fields');
$GLOBALS['deniedModules']=[];
$dB->guid=false;$dB->vip=false;$dB->connection=false;$dB->queries=[];
$renderOverview();
$sql=array_values(array_filter($dB->queries,static function($sql){return strpos($sql,'SELECT TOP 12 ')===0;}))[0];
uiCheck(strpos($sql,'NULL AS memb_guid')!==false&&strpos($sql,'ORDER BY m.[memb___id] ASC')!==false,'GUID-less fallback uses account-name order');
uiCheck(strpos($sql,'NULL AS LastConnection')!==false&&strpos($sql,'NULL AS AccountLevel, NULL AS AccountExpireDate')!==false,'Missing optional columns project nulls');
uiCheck(substr_count($sql,'LEFT JOIN ')===1,'Unsupported VIP removes only VIP join');
$dB->directoryRows=[];
$emptyHtml=$renderOverview();
uiCheck(strpos($emptyHtml,'No accounts to display yet.')!==false&&strpos($emptyHtml,'Account data is temporarily unavailable')===false,'Successful empty directory differs from failure');
$dB->throwDirectory=true;
$failedHtml=$renderOverview();
uiCheck(strpos($failedHtml,'Account data is temporarily unavailable')!==false&&strpos($failedHtml,'No accounts to display yet.')===false,'Thrown directory read is unavailable, not empty');
uiCheck(strpos($failedHtml,'Private driver failure')===false,'Directory failure does not disclose driver text');
$dB->throwDirectory=false;$dB->connection=true;$dB->vip=true;
$oldTimezone=date_default_timezone_get();date_default_timezone_set('UTC');
try{
    foreach([null,'','not-a-date',0,-1] as $timestamp){
        $dB->directoryRows=[array_replace($row,['LastConnection'=>$timestamp])];
        $timeHtml=$renderOverview();
        uiCheck(strpos($timeHtml,'No connection recorded')!==false,'Absent or invalid connection timestamp is not a registration date');
    }
    foreach([1704067200,'1704067200','2024-01-01 00:00:00'] as $timestamp){
        $dB->directoryRows=[array_replace($row,['LastConnection'=>$timestamp,'AccountLevel'=>4,'AccountExpireDate'=>$timestamp])];
        $timeHtml=$renderOverview();
        uiCheck(strpos($timeHtml,'datetime="2024-01-01T00:00:00+00:00"')!==false,'Numeric and textual connection times preserve instant');
        uiCheck(strpos($timeHtml,'>Level 4</span>')!==false&&strpos($timeHtml,'01 Jan 2024')!==false,'Unknown positive VIP level and past expiry remain displayed');
    }
    $dB->directoryRows=[array_replace($row,['LastConnection'=>4102444800])];
    uiCheck(strpos($renderOverview(),'Just now')!==false,'Future connection age is clamped to zero');
}finally{date_default_timezone_set($oldTimezone);}
$dB->directoryRows=null;
$GLOBALS['overviewTwoDatabases']=true;
$dB2=clone $dB;$GLOBALS['dB2']=$dB2;$dB2->queries=[];$dB->queries=[];
// The provider is intentionally shared. Start a new fixture connection scope
// after replacing its synthetic handle; otherwise it correctly reuses the old one.
$overviewProvider->reset();
ob_start();try{require $root.'/admincp/modules/home.php';$routedHtml=ob_get_contents();}finally{ob_end_clean();}
$isDirectorySql=static function($sql){return strpos($sql,'SELECT TOP 12 ')===0;};
uiCheck(count(array_filter($dB2->queries,$isDirectorySql))===1&&count(array_filter($dB->queries,$isDirectorySql))===0,'Separate account handle owns the directory query, never game handle');
uiCheck(strpos($routedHtml,'&lt;Player&gt;')!==false,'Separate account-handle directory still reaches legacy renderer');
$GLOBALS['overviewTwoDatabases']=false;$dB2=$dB;$GLOBALS['dB2']=$dB;
$overviewProvider->reset();

// The installed presentation may consume evidence, never repeat schema discovery.
$homeSource=file_get_contents($root.'/admincp/modules/home.php');
foreach(['CreditCurrencies','SELECT TOP 0','universalDb()','webengineConfigs()'] as $forbidden)
    uiCheck(strpos($homeSource,$forbidden)===false,'Overview presentation retires direct persistence dependency: '.$forbidden);
$GLOBALS['overviewBackend']=new class {
    public int $resolutions=0;
    public function omniversalSdk(){
        ++$this->resolutions;
        return new class {
            public function overviewCounts(){return new class implements \WebEngine\Backend\Omniversal\OverviewCountsInterface {
                public function counts():array{$rows=[];foreach(['accounts','characters','guilds','online','vip','banned','tasks'] as $id)$rows[$id]=['state'=>'available','value'=>0];return $rows;}
            };}
            public function overviewDirectory(){return new class implements \WebEngine\Backend\Omniversal\OverviewDirectoryInterface {
                public function directory():array{return ['state'=>'available','order'=>'name_asc','vip'=>'unverified','connection'=>'unverified','rows'=>[
                    ['memb_guid'=>null,'memb___id'=>'SDKOnly','mail_addr'=>'sdk@example.invalid','bloc_code'=>0,'LastConnection'=>null,'AccountLevel'=>1,'AccountExpireDate'=>null]
                ]];}
            };}
        };
    }
};
$renderSdkOnly=static function()use($root):string {
    // Deliberately no $dB/$dB2 in the page scope and no provider globals.
    ob_start();try{require $root.'/admincp/modules/home.php';return ob_get_contents();}finally{ob_end_clean();}
};
$queriesBefore=$dB->queries;
$sdkOnlyHtml=$renderSdkOnly();
uiCheck(strpos($sdkOnlyHtml,'SDKOnly')!==false&&strpos($sdkOnlyHtml,'Account directory')!==false,'Overview renders typed directory evidence without database globals.');
uiCheck(strpos($sdkOnlyHtml,'>Unavailable</span>')!==false,'Unverified SDK VIP evidence cannot be overridden by a page-owned probe.');
uiCheck($dB->queries===$queriesBefore&&$GLOBALS['overviewBackend']->resolutions===2,'SDK-only rendering performs no direct SQL or extra gateway resolution.');
$beforeResolution=$GLOBALS['overviewBackend']->resolutions;
$_SESSION=['username'=>'NotStaff'];
try{$renderSdkOnly();throw new RuntimeException('Denied Overview unexpectedly rendered.');}
catch(\WebEngine\Backend\Http\Exception $error){uiCheck($error->status===403,'Denied Overview refuses before presentation reads.');}
uiCheck($GLOBALS['overviewBackend']->resolutions===$beforeResolution&&$dB->queries===$queriesBefore,'Denied role cannot resolve SDK or execute page-owned probes.');
$_SESSION=['username'=>'FixtureOwner'];
$GLOBALS['downloadRows']=[
    ['download_id'=>1,'download_type'=>1,'download_title'=>'PC <client>','download_description'=>'<b>Install</b>','download_link'=>'https://files.invalid/game.zip','download_size'=>100],
    ['download_id'=>2,'download_type'=>4,'download_title'=>'Mobile client','download_description'=>'Android','download_link'=>'https://files.invalid/get?id=2','download_size'=>50],
    ['download_id'=>3,'download_type'=>1,'download_title'=>'Legacy APK','download_link'=>'https://files.invalid/GAME.APK?token=1'],
    ['download_id'=>4,'download_type'=>2,'download_title'=>'Unsafe link','download_link'=>'javascript:alert(1)'],
];
$_SESSION=['language_display'=>'en'];
ob_start();require $root.'/modules/downloads.php';$html=ob_get_clean();
$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);
uiCheck($xp->query('//*[@id="dg-android"]//article')->length===2,'Explicit Android and legacy .apk client links appear in Android');
uiCheck($xp->query('//*[@id="dg-client"]//article')->length===1,'PC client section stays separate');
uiCheck(strpos($html,'PC &lt;client&gt;')!==false,'Download titles are escaped');
uiCheck($xp->query('//a[starts-with(@href,"javascript:")]')->length===0,'Unsafe download schemes never become links');
uiCheck($xp->query('//a[@target="_blank" and @rel="noopener noreferrer"]')->length===3,'External download links retain opener protection');
$GLOBALS['hiddenSections']=['show_client_downloads'];
ob_start();require $root.'/modules/downloads.php';$html=ob_get_clean();
uiCheck(strpos($html,'id="dg-android"')!==false&&strpos($html,'id="dg-client"')===false,'PC visibility does not hide the APK category');
$GLOBALS['hiddenSections']=['show_apk_downloads'];
ob_start();require $root.'/modules/downloads.php';$html=ob_get_clean();
uiCheck(strpos($html,'id="dg-android"')===false&&strpos($html,'id="dg-client"')!==false,'APK visibility does not hide the PC category');
uiCheck(strpos($html,'href="#dg-android"')===false,'Disabled APK category is removed from navigation');
$GLOBALS['hiddenSections']=['show_client_downloads','show_apk_downloads'];
ob_start();require $root.'/modules/downloads.php';$html=ob_get_clean();
uiCheck(strpos($html,'id="dg-android"')===false&&strpos($html,'id="dg-client"')===false,'Both client categories can be disabled');
$GLOBALS['downloadSettings']=['show_apk_downloads'=>null];
ob_start();require $root.'/modules/downloads.php';$html=ob_get_clean();
uiCheck(strpos($html,'id="dg-android"')===false,'Missing APK setting inherits the legacy disabled client setting');
$GLOBALS['hiddenSections']=[];
ob_start();require $root.'/modules/downloads.php';$html=ob_get_clean();
uiCheck(strpos($html,'id="dg-android"')!==false,'Missing APK setting inherits the legacy enabled client setting');
$GLOBALS['downloadSettings']=[];
$GLOBALS['hiddenSections']=[];
$_SERVER['REQUEST_METHOD']='POST';$_POST=['downloads_add_submit'=>'1','downloads_add_title'=>'Android release','downloads_add_desc'=>'Install package','downloads_add_link'=>'https://files.invalid/client.apk','downloads_add_size'=>'50','downloads_add_type'=>'4'];
ob_start();require $root.'/admincp/modules/mconfig/downloads.php';$html=ob_get_clean();
uiCheck((string)($GLOBALS['addedDownload'][4]??'')==='4','Admin accepts APK through the existing validated persistence contract');
uiCheck(strpos($html,'Android APK')!==false&&strpos($html,'admin-download-entry')!==false,'Admin renders platform choices and collapsible editors');
uiCheck(strpos($html,'name="downloads_add_desc"')!==false&&strpos($html,'maxlength="100"')!==false,'Admin length limits match persistence');
uiCheck(strpos($html,'PC game client downloads')!==false&&strpos($html,'Android APK client downloads')!==false,'Admin exposes separate PC and APK visibility controls');
$downloadSchema=admincp_module_schema('downloads');
uiCheck($downloadSchema['setting_2']['key']==='show_client_downloads'&&$downloadSchema['setting_5']['key']==='show_apk_downloads'&&$downloadSchema['setting_5']['type']==='bool','APK boolean appends without renumbering existing settings');
$visibilityValues=admincp_validate_module_post('downloads',['setting_1'=>'1','setting_2'=>'0','setting_3'=>'1','setting_4'=>'1','setting_5'=>'1']);
uiCheck($visibilityValues['setting_2']==='0'&&$visibilityValues['setting_5']==='1','Admin validates independent visibility values');
$rejected=false;try{admincp_validate_module_post('downloads',['setting_1'=>'1','setting_2'=>'1','setting_3'=>'1','setting_4'=>'1','setting_5'=>'invalid']);}catch(DomainException $error){$rejected=true;}
uiCheck($rejected,'APK visibility rejects invalid values');
$marketClasses=[0=>'Wizard',16=>'Knight'];$filters=['class'=>'','min_resets'=>'','max_resets'=>'','currency'=>'','sort'=>'newest'];
$esc=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$marketUrl='/character-market/';$marketCurrency=['reference'=>'credit:1','title'=>'Credits'];$marketBrowse=['rows'=>[],'has_more'=>false];$page=1;$query='';
ob_start();require $root.'/templates/default/inc/character-exchange/browse.php';$html=ob_get_clean();
uiCheck(strpos($html,'Wizard')!==false&&strpos($html,'Knight')!==false&&strpos($html,'>Elf<')===false,'Market filters show only configured enabled classes');
$playerBalances=['coin'=>['name'=>'Coins <gold>','balance'=>12345],'zero'=>['name'=>'Empty wallet','balance'=>0]];
ob_start();require $root.'/templates/default/inc/webshop-wallet.php';$html=ob_get_clean();
uiCheck(strpos($html,'Coins &lt;gold&gt;')!==false&&strpos($html,'12,345')!==false,'Wallet escapes currency labels and formats balances');
uiCheck(strpos($html,'<dd>0</dd>')!==false&&strpos($html,'style=')===false,'Zero balances remain visible without inline styles');
$playerBalances=[];ob_start();require $root.'/templates/default/inc/webshop-wallet.php';$html=ob_get_clean();
uiCheck(trim($html)==='','Empty balances do not create an empty wallet panel');
$css=file_get_contents($root.'/templates/default/css/downloads-gaming.css');
uiCheck(strpos($css,'--theme-color-')===false&&!preg_match('/#[a-f0-9]{3,8}\b/i',$css),'Downloads use only semantic palette colors');
foreach(['blue','gold','green','navy','pink','purple','red','silver','teal'] as $palette){
    $paletteCss=file_get_contents($root.'/templates/default/css/palettes/'.$palette.'.css');
    $semanticCss=file_get_contents($root.'/templates/default/css/global-blue.css');
    foreach(['--gb-panel:','--gb-panel-2:','--gb-text:','--gb-muted:','--gb-line:','--gb-cyan:'] as $token)uiCheck(strpos($semanticCss,$token)!==false,'Shared theme provides '.$token.' to '.$palette);
    foreach(['--theme-color-091321ff:','--theme-color-0d1a2bff:','--theme-color-eef7ffff:','--theme-color-8194aaff:','--theme-color-4ac7ffff:','--theme-frame-separator:'] as $token)uiCheck($palette==='blue'||strpos($paletteCss,$token)!==false,'Palette '.$palette.' overrides semantic dependency '.$token);
}
restore_error_handler();
echo 'PASS: '.$checks." overview/downloads/market UI checks. Synthetic data only; no SQL, HTTP or installed writes.\n";