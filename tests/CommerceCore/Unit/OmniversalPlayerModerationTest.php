<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\PlayerModeration;
use WebEngine\Backend\Omniversal\PlayerModerationInterface;

return static function(callable $check,callable $throws):void {
    $unused=static function(){throw new LogicException('Unrelated gateway resolved.');};
    $sdk=new OmniversalSdk($unused,$unused);
    $check(!$sdk->architecture()['gateways']['player_moderation']['configured'],'Absent moderation is explicitly unconfigured.');
    $throws(static function()use($sdk){$sdk->playerModeration();},'Missing moderation fails closed.',LogicException::class);
    $calls=0;$service=new PlayerModeration(new stdClass());
    $factory=static function()use(&$calls,$service){++$calls;return $calls===1?new stdClass():$service;};
    $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
    $check($calls===0&&!$sdk->architecture()['gateways']['player_moderation']['resolved'],'Inspection never resolves moderation.');
    $throws(static function()use($sdk){$sdk->playerModeration();},'Invalid moderation factory fails closed.',LogicException::class);
    $check(!$sdk->architecture()['gateways']['player_moderation']['resolved'],'Failed resolution never advertises readiness.');
    $check($sdk->playerModeration()===$service&&$sdk->playerModeration()===$service&&$calls===2,'Successful moderation is cached; failed factory can retry.');
    $check(is_a(\WebEngine\Backend\Admin\PlayerModeration::class,PlayerModeration::class,true),'Historical moderation identity has no alternate implementation.');
    $directory=sys_get_temp_dir().'/omniversal-moderation-'.bin2hex(random_bytes(8));mkdir($directory,0700,true);
    try{
        $config=new Repository($directory);
        $config->save('webengine',['SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
            'SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
        $db=new class extends dB { public function __construct(){} };
        $connections=[];
        $provider=new ConnectionProvider($config,true,static function($logical)use(&$connections,$db){$connections[]=$logical;return $db;});
        $kernel=new Kernel($directory,$config);$kernel->services()->replace('connections',static function()use($provider){return $provider;});
        $sdk=$kernel->omniversalSdk();
        $check($connections===[]&&$sdk->architecture()['gateways']['player_moderation']['configured'],'Kernel inspection configures moderation without opening a connection.');
        $check($sdk->playerModeration() instanceof PlayerModerationInterface,'Kernel composes the canonical moderation contract.');
        $check($connections===['Me_MuOnline'],'Moderation resolves only the owning account connection.');
        $report=$sdk->architecture();
        $check(!$report['gateways']['tasks']['resolved']&&!$report['gateways']['data']['resolved']&&!$report['gateways']['player_directory']['resolved'],'Moderation construction does not resolve scheduler or unrelated data.');
        $check(!is_file(dirname(__DIR__,3).'/admincp/inc/omnidragon-editor-operations.php'),'Removed alternate moderation forms are not retained as an editor.');
    }finally{foreach(glob($directory.'/*')?:[] as $path)unlink($path);rmdir($directory);}
    // Keep raw PDO/facade rollback, offline checks and SDK post-commit callbacks
    // in the portable gate without leaking fixture functions/constants here.
    $process=proc_open([PHP_BINARY,dirname(__DIR__,3).'/dev/tests/admin-player-moderation.php'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('Cannot start isolated moderation transaction fixture.');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $errors=stream_get_contents($pipes[2]);fclose($pipes[2]);$status=proc_close($process);
    $check($status===0&&trim($errors)==='','Canonical moderation preserves transaction/offline/cache behavior: '.$output.$errors);
    $check(preg_match('/PASS: \d+ player moderation checks/',$output)===1,'Isolated moderation fixture reports its evidence.');
};