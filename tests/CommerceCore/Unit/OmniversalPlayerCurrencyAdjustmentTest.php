<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\PlayerCurrencyAdjustment;
use WebEngine\Backend\Omniversal\PlayerCurrencyAdjustmentInterface;

return static function(callable $check,callable $throws):void {
    $unused=static function(){throw new LogicException('Unrelated SDK gateway resolved.');};
    $sdk=new OmniversalSdk($unused,$unused);
    $check(!$sdk->architecture()['gateways']['player_currency_adjustment']['configured'],'Absent currency gateway is explicitly unconfigured.');
    $throws(static function()use($sdk){$sdk->playerCurrencyAdjustment();},'Missing currency gateway fails closed.',LogicException::class);
    $calls=0;$service=new PlayerCurrencyAdjustment(new stdClass(),[]);
    $factory=static function()use(&$calls,$service){++$calls;return $calls===1?new stdClass():$service;};
    $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
    $check($calls===0&&!$sdk->architecture()['gateways']['player_currency_adjustment']['resolved'],'Inspection never resolves the currency factory.');
    $throws(static function()use($sdk){$sdk->playerCurrencyAdjustment();},'Invalid currency contract fails closed.',LogicException::class);
    $check(!$sdk->architecture()['gateways']['player_currency_adjustment']['resolved'],'Invalid factory is not cached as ready.');
    $check($sdk->playerCurrencyAdjustment()===$service&&$sdk->playerCurrencyAdjustment()===$service&&$calls===2,'Valid currency factory retries and caches exactly one operation owner.');
    $check(is_a(\WebEngine\Backend\Admin\PlayerCurrencyAdjustment::class,PlayerCurrencyAdjustment::class,true),'Historical currency class is a canonical identity alias.');
    $directory=sys_get_temp_dir().'/omniversal-currency-'.bin2hex(random_bytes(8));mkdir($directory,0700,true);
    try{
        $config=new Repository($directory);
        $config->save('webengine',['SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
            'SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true,'SQL_USE_3_DB'=>true,'SQL_DB_3_NAME'=>'WebFixture',
            'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
        $handle=new stdClass();$db=new class($handle) extends dB {public function __construct($handle){$this->db=$handle;}};
        $connections=[];$provider=new ConnectionProvider($config,true,static function($logical)use(&$connections,$db){$connections[]=$logical;return $db;});
        $kernel=new Kernel($directory,$config);$kernel->services()->replace('connections',static function()use($provider){return $provider;});
        $sdk=$kernel->omniversalSdk();
        $check($connections===[]&&$sdk->architecture()['gateways']['player_currency_adjustment']['configured'],'Kernel configures currency without opening handles.');
        $canonical=$sdk->playerCurrencyAdjustment();
        $check($canonical instanceof PlayerCurrencyAdjustmentInterface&&$sdk->playerCurrencyAdjustment()===$canonical,'Kernel lazily composes and caches the typed currency owner.');
        $check($connections===['MuOnline'],'Only the game transaction connection is opened, not separate account or website sessions.');
        $reflection=new ReflectionObject($canonical);$property=$reflection->getProperty('pdo');$property->setAccessible(true);
        $check($property->getValue($canonical)===$handle,'Kernel supplies the original transaction handle, not a second connection.');
        foreach(['accountPrefix'=>'[AccountFixture].','webPrefix'=>'[WebFixture].'] as $name=>$expected){
            $property=$reflection->getProperty($name);$property->setAccessible(true);
            $check($property->getValue($canonical)===$expected,'Kernel preserves qualified '.$name.' routing.');
        }
        $report=$sdk->architecture();
        $check(!$report['gateways']['data']['resolved']&&!$report['gateways']['tasks']['resolved']&&!$report['gateways']['player_moderation']['resolved'],'Currency resolution leaves unrelated gateways unresolved.');
        $check(!is_file(dirname(__DIR__,3).'/admincp/inc/omnidragon-editor-balances.php'),'Alternate balance editor is physically removed; SDK transaction fixture remains.');
    }finally{foreach(glob($directory.'/*')?:[] as $path)unlink($path);rmdir($directory);}
    // The fixture drives the actual typed SDK for all arithmetic/transaction paths.
    $process=proc_open([PHP_BINARY,dirname(__DIR__,3).'/dev/tests/admin-player-currency.php'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('Cannot start isolated currency transaction fixture.');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);$status=proc_close($process);
    $check($status===0&&trim($errors)==='','Canonical currency preserves targeting, arithmetic, routing, offline and rollback behavior: '.$output.$errors);
    $check(preg_match('/PASS: \d+ atomic player currency checks/',$output)===1,'Currency fixture reports its completed checks.');
};