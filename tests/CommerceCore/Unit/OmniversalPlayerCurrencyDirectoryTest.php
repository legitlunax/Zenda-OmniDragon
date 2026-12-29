<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\PlayerCurrencyDirectory;
use WebEngine\Backend\Omniversal\PlayerCurrencyDirectoryInterface;

return static function(callable $check,callable $throws):void {
    $database=new class {
        public array $queries=[];public $result=[];public bool $fail=false;
        public function fetchAllOrFail($sql,array $params=[]){$this->queries[]=[$sql,$params];if($this->fail)throw new RuntimeException('private driver detail');return $this->result;}
    };
    $reader=new PlayerCurrencyDirectory($database,'Custom_Config','Custom_Logs');
    $check($reader->configurations()===[],'Empty configurations are explicitly an empty array.');
    $check($database->queries[0]===['SELECT * FROM dbo.[Custom_Config] ORDER BY [config_id] ASC',[]],'Configuration projection/order preserve legacy records without filtering display flags.');
    $database->result=[['config_id'=>7,'config_display'=>0,'extension'=>'kept']];
    $check($reader->configurations()===$database->result,'Complete configuration rows retain extension fields and hidden currencies.');
    $database->result=[['log_id'=>9,'log_identifier'=>'Exact_Name','log_credits'=>'9223372036854775807','extension'=>'kept']];
    $check($reader->recentTransactions()===$database->result,'History preserves exact identifiers, numeric strings and extension fields.');
    $check(end($database->queries)===['SELECT TOP 50 * FROM dbo.[Custom_Logs] ORDER BY [log_id] DESC',[]],'Default history is bounded to latest 50 by ID.');
    $reader->recentTransactions(1);$check(strpos(end($database->queries)[0],'TOP 1 ')!==false,'Minimum history limit is supported.');
    foreach([0,-1,51,2147483647] as $limit){$before=count($database->queries);$throws(static function()use($reader,$limit){$reader->recentTransactions($limit);},'Invalid history limit refuses before SQL.',DomainException::class);$check(count($database->queries)===$before,'Invalid limit performs no database read.');}
    foreach([false,null,'bad',[null]] as $invalid){$database->result=$invalid;$throws(static function()use($reader){$reader->configurations();},'Invalid strict read result is never an empty directory.',RuntimeException::class);}
    $database->fail=true;
    try{$reader->recentTransactions();throw new LogicException('Expected read failure.');}
    catch(RuntimeException $error){$check($error->getMessage()==='Currency directory is unavailable. Please try again.'&&$error->getPrevious()!==null,'Driver error is retained privately without exposing it as UI data.');}
    foreach(['bad.name','bad]','x;DROP',''] as $name)$throws(static function()use($database,$name){new PlayerCurrencyDirectory($database,$name);},'Invalid table identifier refuses construction.',InvalidArgumentException::class);
    $throws(static function(){new PlayerCurrencyDirectory(new stdClass());},'Strict reader is required.',InvalidArgumentException::class);
    $unused=static function(){throw new LogicException('Unrelated gateway resolved.');};
    $sdk=new OmniversalSdk($unused,$unused);
    $check(!$sdk->architecture()['gateways']['player_currency_directory']['configured'],'Missing currency directory is explicitly unconfigured.');
    $throws(static function()use($sdk){$sdk->playerCurrencyDirectory();},'Missing factory fails closed.',LogicException::class);
    $calls=0;$factory=static function()use(&$calls,$reader){++$calls;return $calls===1?new stdClass():$reader;};
    $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
    $check($calls===0&&!$sdk->architecture()['gateways']['player_currency_directory']['resolved'],'Inspection never resolves private currency reads.');
    $throws(static function()use($sdk){$sdk->playerCurrencyDirectory();},'Invalid factory type fails closed.',LogicException::class);
    $check(!$sdk->architecture()['gateways']['player_currency_directory']['resolved'],'Invalid resolution never claims readiness.');
    $check($sdk->playerCurrencyDirectory()===$reader&&$sdk->playerCurrencyDirectory()===$reader&&$calls===2,'Successful retry caches one typed currency directory.');
    $directory=sys_get_temp_dir().'/omniversal-currency-directory-'.bin2hex(random_bytes(8));mkdir($directory,0700,true);
    try{
        foreach(['single','account','website'] as $mode){
            $config=new Repository($directory);
            $config->save('webengine',['SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
                'SQL_USE_2_DB'=>$mode!=='single','SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_3_DB'=>$mode==='website','SQL_DB_3_NAME'=>'WebFixture',
                'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
            $db=new class extends dB {public array $queries=[];public function __construct(){}public function fetchAllOrFail($sql,array $params=[]):array{$this->queries[]=[$sql,$params];return [];}};
            $connections=[];$provider=new ConnectionProvider($config,true,static function($logical)use(&$connections,$db){$connections[]=$logical;return $db;});
            $kernel=new Kernel($directory,$config);$kernel->services()->replace('connections',static function()use($provider){return $provider;});
            $sdk=$kernel->omniversalSdk();
            $check($connections===[]&&$sdk->architecture()['gateways']['player_currency_directory']['configured'],'Kernel inspection is connection-free: '.$mode);
            $canonical=$sdk->playerCurrencyDirectory();
            $check($canonical instanceof PlayerCurrencyDirectoryInterface&&$sdk->playerCurrencyDirectory()===$canonical,'Kernel composes one typed reader: '.$mode);
            $expected=['single'=>'MuOnline','account'=>'Me_MuOnline','website'=>'ZendaWeb'][$mode];
            $check($connections===[$expected],'Website read role routes to the configured database only: '.$mode);
            $canonical->configurations();$canonical->recentTransactions();
            $configuration=defined('ZendaWeb_CREDITS_CONFIG')?constant('ZendaWeb_CREDITS_CONFIG'):'ZendaWeb_CREDITS_CONFIG';
            $check(strpos($db->queries[0][0],'dbo.['.$configuration.']')!==false,'Published website table identity reaches canonical reader: '.$mode);
            $report=$sdk->architecture();$check(!$report['gateways']['data']['resolved']&&!$report['gateways']['player_editor']['resolved']&&!$report['gateways']['player_currency_adjustment']['resolved'],'Currency reads never resolve editors or wallets: '.$mode);
        }
        $check(!is_file(dirname(__DIR__,3).'/admincp/inc/omnidragon-editor-balances.php'),'Alternate currency desk is removed.');
        foreach(['admincp/inc/module-config.php','admincp/inc/player-services.php'] as $consumer){
            $source=file_get_contents(dirname(__DIR__,3).'/'.$consumer);
            $check(strpos($source,'omniversalSdk()->playerCurrencyDirectory()->configurations()')!==false&&strpos($source,'new CreditSystem')===false&&strpos($source,'showConfigs(')===false,'Administrative selector/validator delegates to the typed SDK: '.$consumer);
        }
        foreach(['addstats','buyzen','clearpk','reset','resetstats','unstick'] as $module){
            $source=file_get_contents(dirname(__DIR__,3).'/admincp/modules/mconfig/'.$module.'.php');
            $check(strpos($source,'new CreditSystem')===false&&strpos($source,'admincp_credit_select(')!==false,'Legacy form uses the shared selector without constructing an unused wallet: '.$module);
        }
        $source=file_get_contents(dirname(__DIR__,3).'/admincp/inc/player-services.php');
        $check(strpos($source,'admincp_require_post();')<strpos($source,'omniversalSdk()->playerCurrencyDirectory()')&&strpos($source,"'character','POST'")<strpos($source,'omniversalSdk()->playerCurrencyDirectory()'),'Character service POST guard and role denial precede private validation resolution.');
    }finally{foreach(glob($directory.'/*')?:[] as $path)unlink($path);rmdir($directory);}
};