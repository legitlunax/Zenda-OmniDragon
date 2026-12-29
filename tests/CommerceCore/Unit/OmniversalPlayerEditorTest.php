<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\PlayerEditor;
use WebEngine\Backend\Omniversal\PlayerEditorInterface;

return static function(callable $check,callable $throws):void {
    $unused=static function(){throw new LogicException('Unrelated SDK gateway resolved.');};
    $sdk=new OmniversalSdk($unused,$unused);
    $check(!$sdk->architecture()['gateways']['player_editor']['configured'],'Absent player editor is explicitly unconfigured.');
    $throws(static function()use($sdk){$sdk->playerEditor();},'Missing editor factory fails closed.',LogicException::class);
    $calls=0;$service=new PlayerEditor(new stdClass(),[],[],[],[]);
    $factory=static function()use(&$calls,$service){++$calls;return $calls===1?new stdClass():$service;};
    $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
    $check($calls===0&&!$sdk->architecture()['gateways']['player_editor']['resolved'],'Architecture inspection never resolves editor persistence.');
    $throws(static function()use($sdk){$sdk->playerEditor();},'Invalid editor contract fails closed.',LogicException::class);
    $check(!$sdk->architecture()['gateways']['player_editor']['resolved'],'Failed factory never advertises a resolved editor.');
    $check($sdk->playerEditor()===$service&&$sdk->playerEditor()===$service&&$calls===2,'Valid retry caches one canonical editor owner.');
    $check(is_a(\WebEngine\Backend\Admin\PlayerEditor::class,PlayerEditor::class,true),'Historical editor class aliases the canonical implementation.');
    $directory=sys_get_temp_dir().'/omniversal-editor-'.bin2hex(random_bytes(8));mkdir($directory,0700,true);
    $previousCustom=$GLOBALS['custom']??null;$hadCustom=array_key_exists('custom',$GLOBALS);
    try{
        mkdir($directory.'/includes',0700);mkdir($directory.'/includes/config',0700);
        // Register only synthetic source metadata, never load installed configuration.
        file_put_contents($directory.'/includes/config/compatibility.php',"<?php \$webengine['file_compatibility']=['fixture'=>['name'=>'Synthetic','file'=>'fixture.tables.php']];");
        file_put_contents($directory.'/includes/config/fixture.tables.php',"<?php\n");
        $config=new Repository($directory);
        $config->save('webengine',['server_files'=>'fixture','SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>1433,
            'SQL_DB_NAME'=>'GameFixture','SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'AccountFixture',
            'SQL_USE_3_DB'=>true,'SQL_DB_3_NAME'=>'WebFixture','SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
        $GLOBALS['custom']=['character_class'=>[0=>['Fixture Wizard']]];
        $handle=new stdClass();$db=new class($handle) extends dB {public function __construct($handle){$this->db=$handle;}};
        $connections=[];$provider=new ConnectionProvider($config,true,static function($logical)use(&$connections,$db){$connections[]=$logical;return $db;});
        foreach([false,true] as $historicalFirst){
            $connections=[];$provider->reset();$kernel=new Kernel($directory,$config);
            $kernel->services()->replace('connections',static function()use($provider){return $provider;});
            $sdk=$kernel->omniversalSdk();
            $check($connections===[]&&$sdk->architecture()['gateways']['player_editor']['configured'],'Kernel inspection configures editor without opening handles.');
            $editor=$historicalFirst?$kernel->services()->get('admin.player_editor'):$sdk->playerEditor();
            $check($editor instanceof PlayerEditorInterface&&$sdk->playerEditor()===$editor&&$kernel->services()->get('admin.player_editor')===$editor,'Both accessor orders share the canonical editor identity.');
            $check($connections===['MuOnline'],'Editor composition opens only the owning game connection.');
            $reflection=new ReflectionObject($editor);$property=$reflection->getProperty('pdo');$property->setAccessible(true);
            $check($property->getValue($editor)===$handle,'Editor receives the original transaction handle.');
            $check($editor->classes()===[0=>'Fixture Wizard'],'Existing class configuration reaches the SDK operation.');
            $property=$reflection->getProperty('web');$property->setAccessible(true);$web=$property->getValue($editor);
            $check($web['SQL_DB_2_NAME']==='AccountFixture'&&$web['SQL_DB_3_NAME']==='WebFixture','Account/website qualification settings remain intact.');
            $report=$sdk->architecture();
            $check(!$report['gateways']['data']['resolved']&&!$report['gateways']['player_storage']['resolved']&&!$report['gateways']['player_currency_adjustment']['resolved'],'Editor construction never resolves unrelated gateways.');
        }
        $source=file_get_contents(dirname(__DIR__,3).'/includes/backend/src/Omniversal/PlayerVisual.php');
        $check(strpos($source,'->playerEditor()')!==false&&strpos($source,'Connection::Database')===false,'The player visual gateway consumes canonical SDK editor reads.');
    }finally{
        if($hadCustom)$GLOBALS['custom']=$previousCustom;else unset($GLOBALS['custom']);
        foreach(glob($directory.'/includes/config/*')?:[] as $path)unlink($path);
        if(is_dir($directory.'/includes/config'))rmdir($directory.'/includes/config');
        if(is_dir($directory.'/includes'))rmdir($directory.'/includes');
        foreach(glob($directory.'/*')?:[] as $path)unlink($path);rmdir($directory);
    }
    $process=proc_open([PHP_BINARY,dirname(__DIR__,3).'/dev/tests/admin-players.php'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('Cannot start isolated SDK editor fixture.');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);fclose($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[2]);$status=proc_close($process);
    $check($status===0&&trim($errors)==='','SDK editor preserves ownership, revision, offline, rollback and guarded administration: '.$output.$errors);
    $check(preg_match('/PASS: \d+ player editor transaction/',$output)===1,'Isolated SDK editor fixture reports completed checks.');
};