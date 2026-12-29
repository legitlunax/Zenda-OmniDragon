<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\PlayerDirectory;
use WebEngine\Backend\Omniversal\PlayerDirectoryInterface;

return static function(callable $check,callable $throws):void {
    $unused=static function(){throw new LogicException('Unrelated gateway must remain unresolved.');};
    $sdk=new OmniversalSdk($unused,$unused);
    $check(!$sdk->architecture()['gateways']['player_directory']['configured'],'Missing directory is explicitly unconfigured.');
    $throws(static function()use($sdk){$sdk->playerDirectory();},'Missing directory fails closed.',LogicException::class);
    $calls=0;
    $reader=new class implements PlayerDirectoryInterface {
        public function search(string $kind,string $term='',int $page=1):array{return ['kind'=>$kind,'term'=>$term,'page'=>$page];}
    };
    $factory=static function()use(&$calls,$reader){++$calls;return $calls===1?new stdClass():$reader;};
    $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
    $check($calls===0&&!$sdk->architecture()['gateways']['player_directory']['resolved'],'Directory factory stays lazy during inspection.');
    $throws(static function()use($sdk){$sdk->playerDirectory();},'Invalid factory cannot escape the typed contract.',LogicException::class);
    $check(!$sdk->architecture()['gateways']['player_directory']['resolved'],'Failed factory never advertises resolution.');
    $check($sdk->playerDirectory()===$reader&&$sdk->playerDirectory()===$reader&&$calls===2,'Successful directory is cached; failed resolution can retry.');
    $check($sdk->playerDirectory()->search('character','Hero',2)===['kind'=>'character','term'=>'Hero','page'=>2],'SDK preserves exact search target and page.');
    $check(is_a(\WebEngine\Backend\Admin\PlayerDirectory::class,PlayerDirectory::class,true),'Old admin class is the identical canonical implementation.');
    $directory=sys_get_temp_dir().'/omniversal-directory-'.bin2hex(random_bytes(8));
    mkdir($directory,0700,true);
    try{
        $config=new Repository($directory);
        $config->save('webengine',['SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture',
            'SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_2_DB'=>true,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
        $game=new class extends dB {
            public array $queries=[];
            public function __construct(){}
            public function fetchAllOrFail($sql,array $params=[]):array{$this->queries[]=[$sql,$params];return [];}
        };
        $account=clone $game;$connections=[];
        $provider=new ConnectionProvider($config,true,static function($logical)use($game,$account,&$connections){
            $connections[]=$logical;return $logical==='Me_MuOnline'?$account:$game;
        });
        $kernel=new Kernel($directory,$config);
        $kernel->services()->replace('connections',static function()use($provider){return $provider;});
        $sdk=$kernel->omniversalSdk();
        $check($connections===[]&&$sdk->architecture()['gateways']['player_directory']['configured'],'Production composition does not open handles during SDK inspection.');
        $reader=$sdk->playerDirectory();
        $check($reader instanceof PlayerDirectoryInterface&&$reader===$sdk->playerDirectory(),'Production returns one typed reader.');
        $check($connections===['MuOnline','Me_MuOnline'],'Only SDK composition resolves game/account handles.');
        foreach(['account','online','bans'] as $kind)$reader->search($kind,'Example');
        $reader->search('ip','2001:db8::1');
        $check(count($account->queries)===4&&$game->queries===[],'Account/IP/online/ban readers use the account handle.');
        $reader->search('character','Hero');
        $check(count($game->queries)===1&&$game->queries[0][1]===['%Hero%'],'Character reader uses game handle with bound exact search text.');
        $before=count($account->queries)+count($game->queries);
        $throws(static function()use($reader){$reader->search('account',"' OR 1=1");},'Invalid text fails before SQL.',DomainException::class);
        $check($before===count($account->queries)+count($game->queries),'Invalid search executes no driver read.');
        $check(!$sdk->architecture()['gateways']['data']['resolved'],'Directory reads do not start unrelated SDK data discovery.');
        $source=file_get_contents(dirname(__DIR__,3).'/includes/backend/src/Omniversal/PlayerVisual.php');
        $check(strpos($source,'->playerDirectory()->search(')!==false&&strpos($source,'Connection::Database')===false,'The player visual gateway uses the SDK directory without opening connections.');
    }finally{
        foreach(glob($directory.'/*')?:[] as $path)unlink($path);
        rmdir($directory);
    }
};