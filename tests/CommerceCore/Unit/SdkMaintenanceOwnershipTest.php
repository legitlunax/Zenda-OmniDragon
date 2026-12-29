<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\Maintenance\BulkMaintenance;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\MaintenanceRepository;

return static function(callable $check,callable $throws):void{
    $check(is_a('ZendaMod\\CommerceCore\\Admin\\BulkMaintenance',BulkMaintenance::class,true),'Legacy maintenance name aliases SDK execution.');
    $check(trait_exists('ZendaMod\\CommerceCore\\Admin\\ConfirmsIrreversibleActions'),'Historical confirmation trait remains usable.');
    $check(is_a('ZendaMod\\CommerceCore\\Persistence\\GlobalCatalogSchema','WebEngine\\Backend\\Database\\Universal\\Commerce\\Persistence\\GlobalCatalogSchema',true),'SDK owns catalog schema vocabulary.');
    $db=new class implements SqlConnectionInterface{
        public bool $active=false;public bool $ready=true;public bool $failAudit=false;public int $products=7;public int $rollbacks=0;public array $audits=[];public array $queries=[];public array $rows=[];
        public function driver():string{return 'synthetic';}
        public function inTransaction():bool{return $this->active;}
        public function fetchOne(string $sql,array $params=[]):?array{$this->queries[]=[$sql,$params];return ['object_id'=>$this->ready?1:null];}
        public function fetchAll(string $sql,array $params=[]):array{$this->queries[]=[$sql,$params];return $this->rows;}
        public function execute(string $sql,array $params=[]):int{
            if(!$this->active||strpos($sql,'ZendaWeb_audit_logs')===false)throw new LogicException('Only transactional audit writes allowed.');
            if($this->failAudit)throw new RuntimeException('Synthetic audit failure.');$this->audits[]=$params;return 1;
        }
        public function transaction(callable $work){
            if($this->active)throw new LogicException('Nested transaction refused.');$before=[$this->products,$this->audits];$this->active=true;
            try{return $work();}catch(Throwable $error){[$this->products,$this->audits]=$before;++$this->rollbacks;throw $error;}finally{$this->active=false;}
        }
    };
    $core=new class($db){
        private $db;public array $canceled=[];public array $marketOptions=[];public bool $unexpected=false;public array $recipeIds=[];
        public function __construct($db){$this->db=$db;}
        public function connection(){return $this->db;}
        public function schema():string{return 'website';}
        public function market(array $options){$this->marketOptions=$options;return new class($this){
            private $owner;public function __construct($owner){$this->owner=$owner;}
            public function cancel(string $account,int $id,string $actor,string $ip):void{
                if($this->owner->unexpected)throw new RuntimeException('Unexpected cancellation failure.');
                if($id===2)throw new DomainException('Offline or ownership refusal.');
                $this->owner->canceled[]=[$account,$id,$actor,$ip];
            }
        };}
        public function recipes(){return new class($this){
            private $owner;public function __construct($owner){$this->owner=$owner;}
            public function list():array{return [['id'=>3],['id'=>4]];}
            public function deleteMany(array $ids,string $actor,string $ip):int{$this->owner->recipeIds=$ids;return count($ids);}
        };}
    };
    $catalog=new class($db){
        private $db;public function __construct($db){$this->db=$db;}
        public function clearConfiguredCatalog():array{
            if(!$this->db->active)throw new LogicException('Catalog clear must share outer transaction.');
            $count=$this->db->products;$this->db->products=0;return ['listings'=>0,'package_members'=>0,'packages'=>0,'products'=>$count];
        }
    };
    $resolutions=0;$provider=static function()use($catalog,&$resolutions){++$resolutions;return new class($catalog){private $catalog;public function __construct($catalog){$this->catalog=$catalog;}public function catalog(){return $this->catalog;}};};
    $service=new BulkMaintenance($core,$provider);$reset=['bulk_module'=>'products','bulk_kind'=>'catalog','confirm'=>'1'];
    $check($db->queries===[]&&$resolutions===0,'Construction resolves neither persistence nor API.');
    $throws(static function()use($service){$service->run(['bulk_module'=>'products','bulk_kind'=>'catalog'],'owner','');},'Unconfirmed deletion refuses before persistence.',DomainException::class);
    $throws(static function()use($service){$service->run(['bulk_module'=>'webshop','bulk_kind'=>'catalog','confirm'=>'1'],'owner','');},'Cross-module target refuses.',DomainException::class);
    $check($db->queries===[]&&$db->products===7&&$resolutions===0,'Malformed requests leave stores and providers untouched.');
    foreach([['',''],['owner','invalid address'],[str_repeat('x',51),'']] as [$actor,$ip]){
        $throws(static function()use($service,$reset,$actor,$ip){$service->run($reset,$actor,$ip);},'Invalid audit identity refuses before destruction.',DomainException::class);
        $check($db->products===7&&$db->queries===[]&&$resolutions===0,'Audit preflight failure has no effects.');
    }
    $db->ready=false;
    $throws(static function()use($service,$reset){$service->run($reset,'owner','');},'Missing audit table refuses.',DomainException::class);
    $check($db->products===7&&$resolutions===0,'Missing schema cannot resolve destructive API.');$db->ready=true;
    $db->failAudit=true;
    $throws(static function()use($service,$reset){$service->run($reset,'owner','127.0.0.1');},'Catalog clear audit failure propagates.',RuntimeException::class);
    $check($db->products===7&&$db->audits===[]&&$db->rollbacks===1&&!$db->active,'Catalog clear and audit roll back together on owning session.');
    $db->failAudit=false;$result=$service->run($reset,'owner','127.0.0.1');
    $check($db->products===0&&$result['bulk_result']['processed']===7&&count($db->audits)===1,'Confirmed SDK catalog clear commits and reports counts.');
    $check($db->audits[0]['action']==='BULK_MAINTENANCE'&&$db->audits[0]['actor']==='owner','Historical audit action and actor preserved.');
    $db->rows=[['id'=>1,'seller_account'=>'alice'],['id'=>2,'seller_account'=>'bob'],['id'=>3,'seller_account'=>'alice']];
    $result=$service->run(['bulk_module'=>'market','bulk_kind'=>'market','confirm'=>'1'],'owner','');
    $check($result['bulk_result']===['processed'=>2,'blocked'=>1],'Market domain refusal is retained, not bypassed.');
    $check($core->canceled===[['alice',1,'owner',''],['alice',3,'owner','']],'Cancellation carries exact account, listing and audit identity.');
    $query=$db->queries[count($db->queries)-1][0];
    $check(strpos($query,"WHERE status = 'ACTIVE'")!==false&&strpos($query,'[website].[ZendaWeb_market_listings]')!==false&&strpos($query,'TOP ')===false,'Snapshot covers all active offers with deployment schema and no page cap.');
    $core->unexpected=true;
    $throws(static function()use($service){$service->run(['bulk_module'=>'market','bulk_kind'=>'market','confirm'=>'1'],'owner','');},'Unexpected market failure is not counted as a domain block.',RuntimeException::class);
    $result=$service->run(['bulk_module'=>'recipes','bulk_kind'=>'recipes','admin_confirm'=>'1'],'owner','');
    $check($core->recipeIds===[3,4]&&$result['bulk_result']['processed']===2,'Recipe removal delegates all identifiers to existing repository.');
    $repository=new MaintenanceRepository($db,'website');
    $throws(static function()use($repository){$repository->record('owner','','catalog',[]);},'Repository audit refuses outside transaction.',LogicException::class);
    $throws(static function()use($repository){$repository->definitionIds('players');},'Repository cannot snapshot arbitrary tables.',DomainException::class);
    $root=dirname(__DIR__,3);$source=file_get_contents($root.'/includes/backend/src/Commerce/Maintenance/BulkMaintenance.php');
    $check(!preg_match('/->(?:fetchOne|fetchAll|execute)\s*\(/',$source)&&strpos($source,'ZendaMod\\CommerceCore')===false,'SDK maintenance has no direct SQL or legacy mechanism dependency.');
    foreach(['includes/backend/src/Commerce/Admin/Workspace.php','admincp/modules/commerce_core/bulk.php'] as $path){
        $check(strpos(file_get_contents($root.'/'.$path),'WebEngine\\Backend\\Commerce\\Maintenance\\BulkMaintenance')!==false,'Caller uses canonical SDK operation: '.$path);
    }
};