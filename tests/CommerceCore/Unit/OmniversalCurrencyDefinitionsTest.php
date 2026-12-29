<?php
declare(strict_types=1);

use WebEngine\Backend\Omniversal\CurrencyDefinitions;
use WebEngine\Backend\Omniversal\CurrencyDefinitionsInterface;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Kernel;

return static function(callable $check,callable $throws):void {
    $definition=['config_title'=>'My Coins','config_database'=>'Me_MuOnline','config_table'=>'[custom].[Balances]','config_credits_col'=>'[Coins]','config_user_col'=>'[Owner]','config_user_col_id'=>'email','config_checkonline'=>false,'config_display'=>true];
    $db=new class {
        public array $writes=[];public array $events=[];public bool $active=false;public bool $fail=false;public bool $throwWrite=false;public bool $failCommit=false;
        public function query($sql,array $params=[]){$this->events[]='write';$this->writes[]=[$sql,$params];if($this->throwWrite)throw new RuntimeException('private driver detail');return !$this->fail;}
        public function transaction(callable $work){if($this->active)throw new LogicException('Nested transaction');$this->events[]='begin';$before=$this->writes;$this->active=true;try{$work($this);if($this->failCommit)throw new RuntimeException('Commit refused');$this->events[]='commit';}catch(Throwable $error){$this->writes=$before;$this->events[]='rollback';throw $error;}finally{$this->active=false;}}
    };
    $policyCalls=[];$refuse=false;
    $policy=static function($transaction,int $id,?array $replacement)use($db,&$policyCalls,&$refuse):void{
        if($transaction!==$db||!$db->active)throw new LogicException('Policy outside owning transaction');
        $db->events[]='policy';$policyCalls[]=[$id,$replacement];if($refuse)throw new DomainException('Saved rewards protect this destination.');
    };
    $writer=new CurrencyDefinitions($db,$policy,'Custom_Config');
    $writer->create($definition);$write=end($db->writes);
    $check(strpos($write[0],'INSERT INTO dbo.[Custom_Config]')===0&&$write[1]['table']==='custom.Balances'&&$write[1]['creditscol']==='Coins'&&$write[1]['usercol']==='Owner','Creation parameterizes values and normalizes bracketed identifiers.');
    $check($write[1]['checkonline']===0&&$write[1]['display']===1&&$policyCalls===[],'Creation preserves explicit flags without running replacement policy.');
    $db->events=[];$writer->update(7,$definition);
    $check($db->events===['begin','policy','write','commit'],'Definition policy precedes update on the owning transaction.');
    $check(end($db->writes)[1]['id']===7&&$policyCalls[0][0]===7&&$policyCalls[0][1]['config_user_col_id']==='email','Update passes exact target and normalized replacement to policy.');
    $db->events=[];$writer->delete(7);
    $check($db->events===['begin','policy','write','commit']&&end($db->writes)[1]===[7]&&end($policyCalls)===[7,null],'Delete runs policy with no replacement before deleting exact target.');
    $refuse=true;
    foreach(['update','delete'] as $operation){$before=$db->writes;$db->events=[];$throws(static function()use($writer,$operation,$definition){if($operation==='update')$writer->update(7,$definition);else $writer->delete(7);},'Obligation refusal blocks '.$operation,DomainException::class);$check($db->writes===$before&&$db->events===['begin','policy','rollback'],'Refused policy performs no write and rolls back.');}
    $refuse=false;
    foreach(['fail','throwWrite','failCommit'] as $flag){$db->$flag=true;$before=$db->writes;$db->events=[];$throws(static function()use($writer,$definition){$writer->update(7,$definition);},'Write/commit failure refuses: '.$flag,RuntimeException::class);$check($db->writes===$before&&end($db->events)==='rollback'&&!$db->active,'Write/commit failure rolls back and releases transaction: '.$flag);$db->$flag=false;}
    $db->fail=true;
    try{$writer->create($definition);throw new LogicException('Expected write failure');}catch(RuntimeException $error){$check($error->getMessage()==='Could not save the currency definition. Please try again.'&&$error->getPrevious()!==null,'Write failure exposes safe text and retains private cause.');}
    $db->fail=false;
    foreach([['config_title',''],['config_title','0'],['config_title','Coins!'],['config_title',str_repeat('x',51)],['config_title',"Coins\n"],['config_database','ZendaWeb'],['config_table','dbo.X;DROP'],['config_credits_col','a.b'],['config_user_col',''],['config_user_col_id','other'],['config_checkonline',2],['config_display',[]]] as [$key,$value]){
        $invalid=$definition;$invalid[$key]=$value;$before=count($db->events);$throws(static function()use($writer,$invalid){$writer->update(7,$invalid);},'Invalid definition rejects before SQL: '.$key,DomainException::class);$check(count($db->events)===$before,'Validation failure opens no transaction or SQL.');
    }
    foreach([0,-1,2147483648] as $id)$throws(static function()use($writer,$id){$writer->delete($id);},'Invalid definition ID refuses.',DomainException::class);
    foreach(['bad.name','x]',''] as $table)$throws(static function()use($db,$policy,$table){new CurrencyDefinitions($db,$policy,$table);},'Invalid definition table refuses.',InvalidArgumentException::class);
    $throws(static function()use($policy){new CurrencyDefinitions(new stdClass(),$policy);},'Transactional database contract is required.',InvalidArgumentException::class);
    $unused=static function(){throw new LogicException('Unrelated gateway resolved');};$sdk=new OmniversalSdk($unused,$unused);
    $check(!$sdk->architecture()['gateways']['currency_definitions']['configured'],'Missing factory is explicitly unconfigured.');
    $throws(static function()use($sdk){$sdk->currencyDefinitions();},'Missing writer factory fails closed.',LogicException::class);
    $calls=0;$factory=static function()use(&$calls,$writer){return ++$calls===1?new stdClass():$writer;};
    $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
    $check($calls===0&&!$sdk->architecture()['gateways']['currency_definitions']['resolved'],'SDK inspection is lazy.');
    $throws(static function()use($sdk){$sdk->currencyDefinitions();},'Incorrect writer type fails closed.',LogicException::class);
    $check(!$sdk->architecture()['gateways']['currency_definitions']['resolved'],'Incorrect type never claims resolution.');
    $check($sdk->currencyDefinitions()===$writer&&$sdk->currencyDefinitions()===$writer&&$calls===2,'Valid factory retry caches the typed writer.');
    $directory=sys_get_temp_dir().'/omniversal-definitions-'.bin2hex(random_bytes(6));mkdir($directory,0700,true);
    try{
        foreach(['single','account','website'] as $mode){
            $config=new Repository($directory);$config->save('webengine',['SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'GameFixture','SQL_USE_2_DB'=>$mode!=='single','SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_3_DB'=>$mode==='website','SQL_DB_3_NAME'=>'WebFixture','SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
            $database=new class extends dB {
                public array $writes=[];public array $reads=[];public array $row=[];public bool $active=false;
                public function __construct(){}
                public function query($sql,$params=[]){$this->writes[]=[$sql,$params];return true;}
                public function transaction(callable $operation){$this->active=true;try{return $operation($this);}finally{$this->active=false;}}
                public function fetchAllOrFail($sql,array $params=[]):array{if(!$this->active)throw new LogicException('Definition lock outside writer transaction');$this->reads[]=[$sql,$params];return [$this->row];}
            };
            $database->row=['config_id'=>7]+$definition;$database->row['config_checkonline']=0;
            $connections=[];$provider=new ConnectionProvider($config,true,static function($logical)use(&$connections,$database){$connections[]=$logical;return $database;});
            $kernel=new Kernel($directory,$config);$kernel->services()->replace('connections',static function()use($provider){return $provider;});$sdk=$kernel->omniversalSdk();
            $check($connections===[]&&$sdk->architecture()['gateways']['currency_definitions']['configured'],'Kernel writer composition is lazy: '.$mode);
            $canonical=$sdk->currencyDefinitions();$check($canonical instanceof CurrencyDefinitionsInterface&&$canonical===$sdk->currencyDefinitions(),'Kernel publishes one typed writer: '.$mode);
            $check($connections===[['single'=>'MuOnline','account'=>'Me_MuOnline','website'=>'ZendaWeb'][$mode]],'Definition writer uses configured website role: '.$mode);
            $canonical->create($definition);$check(count($database->writes)===1,'Website session receives canonical write: '.$mode);
            $canonical->update(7,$definition);
            $expected=['single'=>'GameFixture','account'=>'AccountFixture','website'=>'WebFixture'][$mode];
            $check(count($database->writes)===2&&count($database->reads)===1&&$database->reads[0][1]===[7]&&strpos($database->reads[0][0],'['.$expected.'].[dbo].[')!==false&&strpos($database->reads[0][0],'WITH (UPDLOCK,HOLDLOCK)')!==false,'Kernel obligation policy locks website definition on the writer session: '.$mode);
        }
        $source=file_get_contents(dirname(__DIR__,3).'/admincp/modules/creditsconfigs.php');
        $check(strpos($source,'new CreditSystem')===false&&strpos($source,'->currencyDefinitions()')!==false,'Native administration no longer constructs legacy definition writer.');
        $check(strpos($source,'AdminPolicy::allows')<strpos($source,'omniversalSdk()'),'Page denies roles before private SDK resolution.');
        $source=file_get_contents(dirname(__DIR__,3).'/includes/classes/class.credits.php');
        $check(substr_count($source,'->currencyDefinitions()')===3&&strpos($source,'DELETE FROM ".ZendaWeb_CREDITS_CONFIG')===false&&strpos($source,'INSERT INTO ".ZendaWeb_CREDITS_CONFIG')===false,'Legacy definition mutation methods delegate inward without independent definition SQL.');
    }finally{foreach(glob($directory.'/*')?:[] as $path)unlink($path);rmdir($directory);}
};