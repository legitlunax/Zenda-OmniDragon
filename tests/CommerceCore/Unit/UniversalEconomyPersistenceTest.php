<?php
declare(strict_types=1);

use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;
use WebEngine\Backend\Database\Universal\Commerce\Persistence\EconomyRepository;

return static function(callable $check, callable $throws): void {
    $db=new class implements SqlConnectionInterface {
        public bool $active=false;
        public array $queries=[];
        public array $writes=[];
        public bool $fail=false;
        public function driver():string{return 'synthetic';}
        public function inTransaction():bool{return $this->active;}
        public function fetchOne(string $sql,array $params=[]):?array{$this->queries[]=[$sql,$params];return ['id'=>7];}
        public function fetchAll(string $sql,array $params=[]):array{$this->queries[]=[$sql,$params];return [];}
        public function execute(string $sql,array $params=[]):int{
            $this->queries[]=[$sql,$params];
            if($this->fail)throw new RuntimeException('Synthetic write failure.');
            $this->writes[]=[$sql,$params];return 1;
        }
        public function transaction(callable $operation){
            if($this->active)throw new LogicException('Unexpected nested transaction.');
            $before=$this->writes;$this->active=true;
            try{return $operation($this);}catch(Throwable $error){$this->writes=$before;throw $error;}finally{$this->active=false;}
        }
    };
    $repository=new EconomyRepository($db,'website');
    $check($db->queries===[],'Economy repository construction issues no SQL.');
    $readOnly=['findReplay','pendingDeliveries','deliverySeed','tableMetadata','queue','history','refundSeed'];
    $operations=[];
    foreach((new ReflectionClass($repository))->getMethods(ReflectionMethod::IS_PUBLIC) as $method){
        if($method->isConstructor()||in_array($method->name,$readOnly,true))continue;
        $arguments=[];
        foreach($method->getParameters() as $parameter){
            $type=$parameter->getType();
            $arguments[]=$type->allowsNull()?null:($type->getName()==='int'?7:'fixture');
        }
        $operations[$method->name]=$arguments;
        $throws(static function()use($repository,$method,$arguments):void{$method->invokeArgs($repository,$arguments);},'Requires owning transaction: '.$method->name,LogicException::class);
    }
    $check(count($operations)===23&&$db->queries===[],'Every write and locking read refuses before issuing SQL.');
    $db->transaction(static function()use($db,$repository,$operations,$check):void{
        foreach($operations as $name=>$arguments){
            $repository->$name(...$arguments);
            [$sql,$params]=end($db->queries);
            $check(strpos($sql,'[website].[')!==false,'Mapped schema retained: '.$name);
            if(substr($name,-9)==='ForUpdate')$check(strpos($sql,'WITH (UPDLOCK,HOLDLOCK)')!==false,'Update/range locks retained: '.$name);
            $check($db->active,'Operation preserves caller transaction: '.$name);
        }
        $hex=str_repeat('ab',32);
        $repository->enqueue(7,hash('sha256','delivery'),'alice','WAREHOUSE','warehouse',null,0,'ITEM',$hex,null,null,'{"target_slot":5}');
        [$sql,$params]=end($db->queries);
        $check($params['binary']===$hex&&$params['payload']==='{"target_slot":5}','Frozen item bytes and payload remain unchanged.');
        $check(strpos($sql,'CONVERT(varbinary(64),:binary,2)')!==false,'Item persistence retains exact hex conversion.');
        $repository->findIngredientForUpdate(7,'alice','workshop');
        [$sql,$params]=end($db->queries);
        $check($params===['id'=>7,'account'=>'alice','module'=>'workshop']&&strpos($sql,'expires_at>SYSUTCDATETIME()')!==false,'Recipe reservation remains owner/module scoped and expiration checked.');
        $repository->deferDelivery(6,'DEAD_LETTER',3600,7);
        [$sql,$params]=end($db->queries);
        $check($params===['attempts'=>6,'status'=>'DEAD_LETTER','delay'=>3600,'id'=>7],'Retry policy values are supplied by domain, not recomputed in SDK.');
    });
    $before=$db->writes;
    $throws(static function()use($db,$repository):void{
        $db->transaction(static function()use($db,$repository):void{
            $repository->markDebited(7);$db->fail=true;$repository->markCompleted(7);
        });
    },'Transport failure propagates to owning transaction.',RuntimeException::class);
    $check($before===$db->writes&&!$db->active,'Caller rollback restores all preceding writes.');
    $before=count($db->queries);
    $throws(static function()use($repository):void{$repository->tableMetadata('arbitrary_table');},'Metadata rejects arbitrary identifiers.',DomainException::class);
    $check(count($db->queries)===$before,'Invalid metadata never issues SQL.');
    $repository->tableMetadata('ZendaWeb_transactions');
    [$sql,$params]=end($db->queries);
    $check($params===['name'=>'website.ZendaWeb_transactions'],'Metadata uses configured schema and bound table name.');
    $repository->findReplay("key' OR 1=1--");
    [$sql,$params]=end($db->queries);
    $check(strpos($sql,"key' OR")===false&&$params['key']==="key' OR 1=1--",'Replay identity is bound, never interpolated.');
    $repository->queue();$repository->history();
    foreach(array_slice($db->queries,-2) as [$sql,$params])$check(strpos($sql,'TOP (100)')!==false&&strpos($sql,'ORDER BY id DESC')!==false,'Administrative projections remain bounded and ordered.');
    $throws(static function()use($db):void{new EconomyRepository($db,'dbo]; DROP');},'Invalid schema fails closed.',DomainException::class);
};