<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Omniversal\Commerce;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Kernel;

return static function(callable $check,callable $throws):void {
    $row=['config_id'=>7,'config_title'=>'Coins','config_database'=>'MuOnline','config_table'=>'Balances','config_credits_col'=>'Coins','config_user_col'=>'Owner','config_user_col_id'=>'username','config_checkonline'=>0];
    $database=new class {
        public array $row=[];public array $reads=[];public bool $fail=false;public bool $saved=false;
        public function fetchAllOrFail($sql,array $params=[]):array{$this->reads[]=[$sql,$params];if($this->fail)throw new RuntimeException('Read refused');return [$this->row];}
        public function fetchOneOrFail($sql,array $params=[]):?array{$this->reads[]=[$sql,$params];if($this->fail)throw new RuntimeException('Read refused');if(strpos($sql,'OBJECT_ID')!==false)return ['object_id'=>$this->saved&&strpos($params[0],'VIPSHOP_ORDERS')!==false?1:null];return $this->saved?['credits_type'=>'credit:7']:null;}
    };
    $database->row=$row;
    $settings=['SQL_DB_NAME'=>'GameFixture','SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'AccountFixture','SQL_USE_3_DB'=>true,'SQL_DB_3_NAME'=>'WebFixture'];
    $configuration=['vipshop'=>['coins'=>[['credit_type'=>'credit:7']]],'voteshop'=>['points_credit_config'=>'credit:7','coin_rewards'=>[['credit_type'=>'credit:7']]]];
    $names=[];$factoryCalls=0;
    $factory=static function()use($database,$settings,&$configuration,&$names,&$factoryCalls):CreditCurrencies{
        ++$factoryCalls;
        return new CreditCurrencies($database,$settings,'Me_MuOnline',static function(string $name)use(&$configuration,&$names){$names[]=$name;return $configuration[$name]??[];});
    };
    $gateway=new Commerce(null,$factory);
    $check($factoryCalls===0&&$database->reads===[],'Usage composition performs no reads.');
    $check($gateway->usage('credit:7')===['VIP Store packages','Community Rewards earning and spending','Community Rewards packages'],'SDK usage retains configured reward labels and ordering without global backend.');
    $check($names===['vipshop','voteshop'],'Usage reads only the owning configuration dependencies.');
    $check(strpos($database->reads[0][0],'[WebFixture].[dbo].[ZendaWeb_CREDITS_CONFIG]')!==false,'Usage resolves definitions through the configured website database.');
    $configuration=[];
    $check($gateway->usage('credit:7')===[]&&$factoryCalls===2,'Each usage call sees fresh definitions and configuration.');
    $database->saved=true;
    $check($gateway->usage('credit:7')===['Saved store purchases'],'Saved purchase evidence remains protected independently of current packages.');
    $database->saved=false;$database->fail=true;
    $throws(static function()use($gateway){$gateway->usage('credit:7');},'Reader failure is not a successful unused result.',RuntimeException::class);
    $database->fail=false;$configuration=['vipshop'=>'invalid'];
    $throws(static function()use($gateway){$gateway->usage('credit:7');},'Malformed configuration refuses usage evidence.',RuntimeException::class);
    $bad=new Commerce(null,static function(){return new stdClass();});
    $throws(static function()use($bad){$bad->usage('credit:7');},'Invalid factory contract refuses instead of falling back.',LogicException::class);
    $throws(static function()use($gateway){$gateway->balance('credit:7','fixture');},'Usage-only composition grants no wallet access.',LogicException::class);

    $directory=sys_get_temp_dir().'/omniversal-usage-'.bin2hex(random_bytes(6));mkdir($directory,0700,true);
    try {
        $config=new Repository($directory);
        $config->save('webengine',$settings+['SQL_DB_HOST'=>'synthetic','SQL_DB_PORT'=>1433,'SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
        $config->save('vipshop',['coins'=>[['credit_type'=>'credit:7']]]);
        $db=new class extends dB {
            public array $row=[];public array $reads=[];public array $writes=[];public bool $active=false;public array $events=[];
            public function __construct(){}
            public function fetchAllOrFail($sql,array $params=[]):array{$this->reads[]=[$sql,$params];return [$this->row];}
            public function fetchOneOrFail($sql,array $params=[]):?array{$this->reads[]=[$sql,$params];return ['object_id'=>null];}
            public function query($sql,$params=[]){$this->writes[]=[$sql,$params];return true;}
            public function transaction(callable $work){$this->active=true;$this->events[]='begin';try{$result=$work($this);$this->events[]='commit';return $result;}catch(Throwable $error){$this->events[]='rollback';throw $error;}finally{$this->active=false;}}
        };
        $db->row=$row;$connections=[];
        $provider=new ConnectionProvider($config,true,static function($logical)use(&$connections,$db){$connections[]=$logical;return $db;});
        $kernel=new Kernel($directory,$config);$kernel->services()->replace('connections',static function()use($provider){return $provider;});
        $sdk=$kernel->omniversalSdk();
        $check($connections===[],'Kernel SDK inspection opens no connection.');
        $commerce=$sdk->commerce();
        $check($connections===['MuOnline'],'Wallet composition does not resolve the private usage connection.');
        $check($commerce->usage('credit:7')===['VIP Store packages']&&$connections===['MuOnline','Me_MuOnline'],'SDK usage preserves the account connection and reads its own Kernel configuration.');
        $throws(static function()use($sdk){$sdk->currencyDefinitions()->delete(7);},'Owning definition transaction refuses configured obligations without global backend.',DomainException::class);
        $check($db->writes===[]&&$db->events===['begin','rollback']&&!$db->active,'Obligation refusal rolls back before mutation.');
        $lock=array_values(array_filter($db->reads,static function(array $read):bool{return strpos($read[0],'UPDLOCK,HOLDLOCK')!==false;}));
        $check(count($lock)===1&&strpos($lock[0][0],'[WebFixture]')!==false&&$lock[0][1]===[7],'Definition protection retains its exact-target website lock.');
        $source=file_get_contents(dirname(__DIR__,3).'/admincp/modules/creditsconfigs.php');
        $check(strpos($source,'new \\WebEngine\\Backend\\Commerce\\CreditCurrencies')===false&&strpos($source,'->commerce()')!==false,'OmniDragon administration consumes SDK usage rather than constructing persistence.');
    } finally {
        foreach(glob($directory.'/*')?:[] as $path)unlink($path);rmdir($directory);
    }
};