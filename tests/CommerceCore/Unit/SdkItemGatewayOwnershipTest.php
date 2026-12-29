<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\Api\CommerceCoreAPI;
use WebEngine\Backend\Commerce\Api\CommerceCoreException;
use WebEngine\Backend\Commerce\ItemCommerceFeatures;
use WebEngine\Backend\Commerce\ItemCommerceRuntime;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

require_once dirname(__DIR__) . '/Support/DraftAuthority.php';

return static function(callable $check,callable $throws):void {
    $root=dirname(__DIR__,3);
    $count=0;
    foreach (['Api','Contracts'] as $area) {
        foreach (glob($root.'/includes/backend/src/Commerce/'.$area.'/*.php') as $path) {
            $suffix=$area.'\\'.basename($path,'.php');
            $canonical='WebEngine\\Backend\\Commerce\\'.$suffix;
            $historical='ZendaMod\\CommerceCore\\'.$suffix;
            $exists=class_exists($historical)||interface_exists($historical)||trait_exists($historical);
            $check($exists,'Historical gateway/contract still loads: '.$suffix);
            $sdk=new ReflectionClass($canonical);$legacy=new ReflectionClass($historical);
            $check($sdk->getName()===$legacy->getName(),'Gateway/contract has one type identity: '.$suffix);
            // A gateway or contract either owns its execution, or it is a
            // compatibility forwarder to the Omniversal SDK that now owns it.
            $own=(string)file_get_contents($path);
            $forwarder=strpos($own,'class_alias(')!==false && strpos($own,'namespace ')===false;
            if ($forwarder) {
                $owner=realpath((string)$sdk->getFileName());
                $check($owner!==realpath($path),'Compatibility forwarder owns no execution: '.$suffix);
                $check(strpos(str_replace('\\','/',(string)$owner),'/includes/backend/src/Omniversal/')!==false,'Compatibility forwarder points at the Omniversal SDK owner: '.$suffix);
            } else {
                $check(realpath($sdk->getFileName())===realpath($path),'SDK owns gateway/contract execution: '.$suffix);
            }
            $shim=(string)file_get_contents($root.'/includes/commerce-core/'.str_replace('\\','/',$suffix).'.php');
            $check(strpos($shim,'class_alias(')!==false && strpos($shim,'namespace ')===false,'Legacy gateway/contract is alias only: '.$suffix);
            ++$count;
        }
    }
    $check($count===23,'All sixteen gateway types and seven contracts transferred');
    $directory=sys_get_temp_dir().'/sdk-gateway-'.bin2hex(random_bytes(8));mkdir($directory,0700);
    $db=new class implements SqlConnectionInterface {
        public array $calls=[];
        public function driver():string{return 'pdo_sqlsrv';}
        public function inTransaction():bool{return false;}
        public function fetchAll(string $sql,array $params=[]):array{$this->calls[]=$sql;return [];}
        public function fetchOne(string $sql,array $params=[]):?array{$this->calls[]=$sql;return null;}
        public function execute(string $sql,array $params=[]):int{throw new LogicException('Construction must never write.');}
        public function transaction(callable $operation){throw new LogicException('Construction must never transact.');}
    };
    try {
        $configuration=new Repository($directory);
        $configuration->save('webengine',['SQL_DB_NAME'=>'SyntheticGame','SQL_USE_2_DB'=>false]);
        // Commerce never works by itself: the runtime is given the authority
        // production requires, an activated universal draft.
        CommerceCoreDraftAuthority::activate($configuration);
        // The deployment configuration as the API composition found it.
        $deploymentConfiguration=$configuration->json('webengine');
        foreach (['sdk-first','compatibility-first'] as $order) {
            $kernel=new Kernel($root,$configuration);
            $resolved=[];$initialized=0;
            $features=new ItemCommerceFeatures(static function(string $id)use(&$resolved):object{
                $resolved[]=$id;
                if($id==='account.lottery')return new class {public function installed():bool{return true;}};
                throw new RuntimeException('SQLSTATE private-provider-secret');
            });
            $runtime=new ItemCommerceRuntime($configuration,static function()use($db):SqlConnectionInterface{return $db;},$root,'dbo',null,[],
                static function(CommerceCoreAPI $api)use($features,&$initialized):void{++$initialized;$features->bind($api);});
            $kernel->services()->replace('omniversal.item-commerce-runtime',static function()use($runtime):ItemCommerceRuntime{return $runtime;});
            $kernel->services()->replace('commerce.core',static function(){throw new LogicException('Legacy composition cannot execute.');});
            $api=$order==='sdk-first'?$kernel->omniversalSdk()->itemCommerce()->api():$kernel->services()->get('commerce.api');
            $check($api->features()===['store','rewards','lottery','gift_codes'],'SDK API is bound regardless of resolution order: '.$order);
            $check($resolved===[],'Feature binding is lazy and contacts no providers: '.$order);
            $check($api===$kernel->omniversalSdk()->itemCommerce()->api() && $api===$kernel->services()->get('commerce.api'),'Both entry points share one initialized API: '.$order);
            $check($initialized===1,'Feature initialization executes once: '.$order);
            $lottery=$api->lottery();
            $check($lottery->installed() && $lottery->installed(),'SDK-bound feature executes successfully: '.$order);
            $check($resolved===['account.lottery'],'Feature backend resolves once and only when requested: '.$order);
            try {$api->giftCodes()->choices();$check(false,'Missing gift backend must refuse');}
            catch (CommerceCoreException $error) {
                $check($error->errorCode()===CommerceCoreException::UNAVAILABLE,'Missing backend refuses through SDK boundary: '.$order);
                $check(strpos($error->getMessage(),'private-provider-secret')===false,'Provider diagnostics stay private: '.$order);
            }
        }
        $attempts=0;
        $retry=new ItemCommerceRuntime($configuration,static function()use($db):SqlConnectionInterface{return $db;},$root,'dbo',null,[],
            static function(CommerceCoreAPI $api)use(&$attempts):void{if(++$attempts===1)throw new DomainException('Binding refused.');});
        $throws(static function()use($retry):void{$retry->api();},'Refused API initialization propagates',DomainException::class);
        $property=new ReflectionProperty(ItemCommerceRuntime::class,'api');$property->setAccessible(true);
        $check($property->getValue($retry)===null,'Refusal never caches partially initialized API');
        $api=$retry->api();
        $check($retry->api()===$api && $attempts===2,'Later successful initialization is cached exactly once');
        $check($configuration->json('webengine')===$deploymentConfiguration,'Success and refusal do not change deployment configuration');
        $kernelSource=(string)file_get_contents($root.'/includes/backend/src/Kernel.php');
        $check(strpos($kernelSource,'bindCommerceFeatures')===false && strpos($kernelSource,"replace('commerce.api'")===false,'Kernel no longer owns a competing API initializer');
    } finally {
        foreach(glob($directory.'/*')?:[] as $file)if(is_file($file))unlink($file);
        rmdir($directory);
    }
};