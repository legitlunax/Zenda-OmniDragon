<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\EscrowRepository;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\SettingsRepository;

return static function(callable $check, callable $throws): void {
    $db = new class implements SqlConnectionInterface {
        public bool $active=false;
        public array $queries=[];
        public array $writes=[];
        public ?array $stored=null;
        public int $lock=0;
        public int $affected=1;
        public bool $failAudit=false;
        public function driver():string{return 'synthetic';}
        public function inTransaction():bool{return $this->active;}
        public function fetchAll(string $sql,array $params=[]):array{throw new LogicException('Unexpected query.');}
        public function fetchOne(string $sql,array $params=[]):?array{
            $this->queries[]=[$sql,$params];
            if(strpos($sql,'sp_getapplock')!==false)return ['lock_result'=>$this->lock];
            if(strpos($sql,'OBJECT_ID')!==false)return ['object_id'=>1];
            if(strpos($sql,'INSERT INTO')!==false)return ['id'=>7];
            if(strpos($sql,'ZendaWeb_item_locks')!==false)return ['id'=>7,'binary_hex'=>str_repeat('ab',16)];
            return $this->stored;
        }
        public function execute(string $sql,array $params=[]):int{
            $this->queries[]=[$sql,$params];
            if($this->failAudit&&strpos($sql,'ZendaWeb_audit_logs')!==false)throw new RuntimeException('Synthetic audit failure.');
            $this->writes[]=[$sql,$params];return $this->affected;
        }
        public function transaction(callable $operation){
            if($this->active)throw new LogicException('Unexpected independent transaction.');
            $before=$this->writes;$this->active=true;
            try{return $operation($this);}catch(Throwable $error){$this->writes=$before;throw $error;}finally{$this->active=false;}
        }
    };
    $settings=new SettingsRepository($db,'website');
    $escrow=new EscrowRepository($db,'website');
    $check($db->queries===[],'SDK repository construction is connection-free.');
    $throws(static function()use($settings):void{$settings->saveInTransaction('commerce.settings',[],'owner','');},'Settings refuse writes outside caller transaction.',LogicException::class);
    $throws(static function()use($escrow):void{$escrow->lockAccount('alice');},'Account locks refuse independent sessions.',LogicException::class);
    $throws(static function()use($escrow):void{$escrow->findOwnedForUpdate(7,'alice','workshop');},'Escrow lock reads require transaction.',LogicException::class);
    $throws(static function()use($escrow):void{$escrow->deleteOwned(7,'alice','workshop');},'Escrow deletion requires transaction.',LogicException::class);
    $throws(static function()use($escrow):void{$escrow->hasQueuedWarehouseItemsForUpdate('alice');},'Queued delivery locks require transaction.',LogicException::class);
    $check($db->queries===[],'Rejected writes do not issue SQL.');
    $check($settings->read('commerce.settings')===null,'Missing settings return null.');
    $db->stored=['config_value'=>'{"enabled":false}'];
    $check($settings->read('commerce.settings')===['enabled'=>false],'Settings hydrate without business activation.');
    $db->transaction(static function()use($db,$settings,$escrow,$check):void{
        $settings->saveInTransaction('commerce.settings',['enabled'=>false],'owner','');
        $check($db->active,'Settings preserve caller transaction.');
        $escrow->lockAccount('alice');
        $lock=end($db->queries);
        $check($lock[1]['resource']==='commerce:account:'.hash('sha256','ALICE'),'Account mutex identity is unchanged.');
        $binary=hex2bin(str_repeat('ab',16));
        $id=$escrow->reserve('alice',null,'WAREHOUSE','warehouse',0,2,'123',$binary,'workshop',600);
        $query=end($db->queries);
        $check($id===7&&$query[1]['binary']===bin2hex($binary),'Escrow preserves exact binary bytes and allocated identity.');
        $check(strpos($query[0],'[website].[ZendaWeb_item_locks]')!==false,'Escrow honors website schema.');
        $escrow->findOwnedForUpdate(7,'alice','workshop');
        $query=end($db->queries);
        $check(strpos($query[0],'WITH (UPDLOCK,HOLDLOCK)')!==false,'Escrow retains update and range locks.');
        $escrow->hasQueuedWarehouseItemsForUpdate('alice');
        $query=end($db->queries);
        $check(strpos($query[0],"'DEAD_LETTER'")!==false&&strpos($query[0],'WITH (UPDLOCK,HOLDLOCK)')!==false,'Queued warehouse capacity check retains dead-letter and range locking semantics.');
        $escrow->deleteOwned(7,'alice','workshop');
        $query=end($db->queries);
        $check($query[1]===['id'=>7,'account'=>'alice','module'=>'workshop'],'Deletion is scoped to reservation owner and module.');
        $check($db->active,'Escrow never commits caller transaction.');
    });
    $db->lock=-1;
    $throws(static function()use($db,$escrow):void{$db->transaction(static function()use($escrow):void{$escrow->lockAccount('alice');});},'Busy account fails closed.',DomainException::class);
    $db->affected=0;
    $throws(static function()use($db,$escrow):void{$db->transaction(static function()use($escrow):void{$escrow->deleteOwned(7,'alice','workshop');});},'Lost escrow row is rejected.',RuntimeException::class);
    $db->affected=1;$db->failAudit=true;$before=$db->writes;
    $throws(static function()use($db,$settings):void{$db->transaction(static function()use($settings):void{$settings->saveInTransaction('commerce.settings',['enabled'=>false],'owner','');});},'Audit failure aborts settings transaction.',RuntimeException::class);
    $check($db->writes===$before&&!$db->active,'Caller rolls back configuration when audit fails.');
    $throws(static function()use($db):void{new EscrowRepository($db,'dbo]; DROP');},'Reject invalid schema identifiers.',DomainException::class);
    foreach(['Audit','CatalogRepository','CoreSchema','DatabaseOperationException','Sql','WebshopSchema'] as $name){
        $legacy='ZendaMod\\CommerceCore\\Persistence\\'.$name;
        $sdk='WebEngine\\Backend\\Database\\Universal\\Commerce\\Persistence\\'.$name;
        $check(class_exists($legacy)&&is_a($legacy,$sdk,true),'Compatibility class identity: '.$name);
    }
    $root=dirname(__DIR__,3);
    $paths=[
        '/includes/commerce-core/Bootstrap.php',
        '/includes/backend/src/Commerce/Domain/Storage/StorageService.php',
        '/includes/backend/src/Commerce/Domain/Economy/TransactionCoordinator.php',
        '/includes/commerce-core/Migrations/Migrator.php',
    ];
    foreach(glob($root.'/includes/commerce-core/Persistence/*.php') as $path)$paths[]=substr($path,strlen($root));
    foreach($paths as $path){
        $source=(string)file_get_contents($root.$path);
        $check(!preg_match('/->(?:fetchOne|fetchAll|execute|query|prepare)\s*\(/',$source),'No raw database calls in migrated consumer: '.$path);
        foreach(token_get_all($source) as $token){
            if(!is_array($token)||!in_array($token[0],[T_CONSTANT_ENCAPSED_STRING,T_ENCAPSED_AND_WHITESPACE],true))continue;
            $check(!preg_match('/\b(?:SELECT\s+(?:.+?\s+FROM\b|OBJECT_ID\b)|INSERT\s+INTO\b|UPDATE\s+.+?\s+SET\b|DELETE\s+FROM\b|CREATE\s+TABLE\b|EXEC\s+.+?sp_)/is',$token[1]),'No embedded SQL in migrated consumer: '.$path);
        }
    }
    foreach(glob($root.'/includes/backend/src/Database/Universal/Commerce/Persistence/*.php') as $path){
        $check(strpos((string)file_get_contents($path),'ZendaMod\\CommerceCore')===false,'SDK persistence does not depend on Commerce: '.basename($path));
    }
};