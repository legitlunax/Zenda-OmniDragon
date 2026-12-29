<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,2).'/includes/backend/autoload.php';
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Persistence\RecipeRepository;
use ZendaMod\CommerceCore\Migrations\Migrator;
use ZendaMod\CommerceCore\Config\GameplayProfiles;
use ZendaMod\CommerceCore\Adapters\Presets;

/** SQL contract double: no SQL server; transactions reject nesting and restore state. */
final class ProfileMemoryConnection implements SqlConnectionInterface
{
    public array $rows=[];public array $components=[];public array $audit=[];
    public bool $active=false;public bool $fail=false;public int $commits=0;public int $rollbacks=0;
    public bool $dropComponents=false;
    public bool $alterRate=false;
    public bool $databaseFailure=false;
    public string $failureStage='';
    public bool $recipeAudited=false;
    private array $columns=[];private array $indexes=[];
    public function __construct(){
        $types=['ZendaWeb_core_migrations'=>'version:varchar checksum:char','ZendaWeb_core_config'=>'config_key:varchar config_value:nvarchar','ZendaWeb_item_catalog_versions'=>'id:int is_active:bit',
            'ZendaWeb_item_catalog'=>'id:int version_id:int width:tinyint height:tinyint item_group:tinyint item_index:smallint',
            'ZendaWeb_item_locks'=>'id:bigint account_id:varchar source_type:varchar container_key:varchar slot_index:smallint item_serial:decimal item_binary:varbinary',
            'ZendaWeb_currencies'=>'code:varchar','ZendaWeb_transactions'=>'id:bigint idempotency_key:varchar request_hash:char account_id:varchar status:varchar payload:nvarchar',
            'ZendaWeb_delivery_queue'=>'id:bigint transaction_id:bigint delivery_key:varchar status:varchar item_binary:varbinary payload:nvarchar','ZendaWeb_recipes'=>'id:int code:varchar','ZendaWeb_recipe_components'=>'id:int recipe_id:int','ZendaWeb_audit_logs'=>'id:bigint actor_id:varchar'];
        foreach($types as $table=>$fields)foreach(explode(' ',$fields) as $field){[$name,$type]=explode(':',$field);$this->columns[]=['table_name'=>$table,'column_name'=>$name,'type_name'=>$type,'max_length'=>64,'precision'=>20,'scale'=>0];}
        $keys=['ZendaWeb_core_migrations'=>[['version']],'ZendaWeb_core_config'=>[['config_key']],'ZendaWeb_item_catalog_versions'=>[['id']],'ZendaWeb_item_catalog'=>[['id'],['version_id','item_group','item_index']],
            'ZendaWeb_item_locks'=>[['id'],['account_id','source_type','container_key','slot_index'],['item_serial']],'ZendaWeb_currencies'=>[['code']],'ZendaWeb_transactions'=>[['id'],['idempotency_key']],
            'ZendaWeb_delivery_queue'=>[['id'],['delivery_key']],'ZendaWeb_recipes'=>[['id'],['code']],'ZendaWeb_recipe_components'=>[['id']],'ZendaWeb_audit_logs'=>[['id']]];
        foreach($keys as $table=>$sets)foreach($sets as $id=>$fields)foreach($fields as $ordinal=>$name)$this->indexes[]=['table_name'=>$table,'index_id'=>$id+1,'column_name'=>$name,'key_ordinal'=>$ordinal+1,'is_disabled'=>0,'is_hypothetical'=>0,'has_filter'=>0];
    }
    public function driver():string{return 'synthetic';}
    public function inTransaction():bool{return $this->active;}
    public function fetchAll(string $sql,array $p=[]):array{
        if(strpos($sql,'SELECT version,checksum')===0)return (new Migrator($this))->plan();
        if(strpos($sql,'FROM sys.tables')!==false)return strpos($sql,'sys.indexes')!==false?$this->indexes:$this->columns;
        if(strpos($sql,'[ZendaWeb_recipe_components]')!==false)return $this->components[$p['id']]??[];
        if(strpos($sql,'[ZendaWeb_recipes]')!==false)return array_values(array_filter($this->rows,static fn($row)=>strpos($row['code'],'cfgp_')===0));
        throw new RuntimeException('Unexpected synthetic read: '.$sql);
    }
    public function fetchOne(string $sql,array $p=[]):?array{
        if($this->failureStage==='readback'&&$this->recipeAudited&&strpos($sql,'SELECT id,code,name,')===0)throw new \ZendaMod\CommerceCore\Persistence\DatabaseOperationException(['22001',0]);
        if(strpos($sql,'OBJECT_ID')!==false)return ['object_id'=>1];
        if(strpos($sql,'INSERT INTO')===0){$id=$this->rows?max(array_keys($this->rows))+1:1;$this->store($id,$p);return ['id'=>$id];}
        if(strpos($sql,'[ZendaWeb_recipes]')!==false)return $this->rows[$p['id']]??null;
        throw new RuntimeException('Unexpected synthetic read-one.');
    }
    private function store(int $id,array $p):void{
        if($this->databaseFailure)throw new \ZendaMod\CommerceCore\Persistence\DatabaseOperationException(['22001',2628,'private database details']);
        $this->rows[$id]=['id'=>$id,'code'=>$p['code'],'name'=>$p['name'],'base_success_rate'=>$p['base'],'max_success_rate'=>$p['maximum'],'failure_behavior'=>$p['failure'],'active_from'=>$p['from'],'active_until'=>$p['until'],'restrictions'=>$p['restrictions'],'is_enabled'=>$p['enabled']];
        if($this->alterRate)$this->rows[$id]['base_success_rate']=0;
    }
    public function execute(string $sql,array $p=[]):int{
        if(!$this->active)throw new RuntimeException('Write outside transaction.');
        if(($this->failureStage==='component'&&strpos($sql,'INSERT INTO [dbo].[ZendaWeb_recipe_components]')===0)
            ||($this->failureStage==='audit'&&strpos($sql,'[ZendaWeb_audit_logs]')!==false&&($p['action']??'')==='RECIPE_SAVE')){
            throw new \ZendaMod\CommerceCore\Persistence\DatabaseOperationException(['22001',0,'private values']);
        }
        if(strpos($sql,'[ZendaWeb_audit_logs]')!==false){if($this->fail)throw new RuntimeException('Injected audit failure.');if(($p['action']??'')==='RECIPE_SAVE')$this->recipeAudited=true;$this->audit[]=$p;return 1;}
        if(strpos($sql,'[ZendaWeb_recipes]')!==false){if(isset($p['code']))$this->store($p['id'],$p);else $this->rows[$p['id']]['is_enabled']=0;return 1;}
        if(strpos($sql,'[ZendaWeb_recipe_components]')!==false){
            if(strpos($sql,'DELETE')===0)$this->components[$p['id']]=[];
            elseif(!$this->dropComponents) $this->components[$p['recipe']][]=['role'=>$p['role'],'rules_json'=>$p['rules'],'weight'=>$p['weight']];
            return 1;
        }
        throw new RuntimeException('Unexpected synthetic write.');
    }
    public function transaction(callable $operation){
        if($this->active)throw new LogicException('Nested transaction.');
        $before=[$this->rows,$this->components,$this->audit];$this->active=true;
        try{$result=$operation($this);++$this->commits;return $result;}
        catch(Throwable $error){[$this->rows,$this->components,$this->audit]=$before;++$this->rollbacks;throw $error;}
        finally{$this->active=false;}
    }
}
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);++$checks;};
$db=new ProfileMemoryConnection();$caps=Presets::defaults('muemu')['capabilities'];$repository=new RecipeRepository($db,'dbo',$caps);
$high=GameplayProfiles::workshop('s6','high',$caps);$normal=GameplayProfiles::workshop('97d','normal',$caps);
$manual=$normal[0];$manual['code']='manual_recipe';$manual['name']='Keep this manual recipe';$repository->save($manual,'Owner','127.0.0.1');
$beforeManual=$db->rows[1];$commits=$db->commits;
$check($repository->loadProfile($high,'Owner','127.0.0.1')===count($high),'Entire pack saved');
$check($db->commits===$commits+1,'Exactly one transaction for pack');
$check($db->rows[1]===$beforeManual,'Manual recipe preserved');
$count=count($db->rows);$repository->loadProfile($high,'Owner','127.0.0.1');
$check(count($db->rows)===$count,'Reload updates IDs without duplicates');
$repository->loadProfile($normal,'Owner','127.0.0.1');$enabled=0;
foreach($db->rows as $row)if(strpos($row['code'],'cfgp_')===0&&!empty($row['is_enabled']))++$enabled;
$check($enabled===count($normal),'Switching pack disables obsolete managed recipes');
$check($db->rows[1]===$beforeManual,'Manual recipe survives pack switch');
$snapshot=[$db->rows,$db->components,$db->audit];$db->fail=true;
try{$repository->loadProfile($high,'Owner','127.0.0.1');throw new LogicException('Failure was not injected.');}catch(RuntimeException $error){$check($error->getMessage()==='Injected audit failure.','Audit failure surfaced');}
$check([$db->rows,$db->components,$db->audit]===$snapshot&&$db->rollbacks===1,'Audit failure rolls back entire pack');
$db->fail=false;$db->dropComponents=true;
$rollbacks=$db->rollbacks;
try{$repository->loadProfile($high,'Owner','127.0.0.1');throw new LogicException('Incomplete persistence accepted.');}catch(DomainException $error){$check(true,'Missing persisted components cannot report success');}
$check([$db->rows,$db->components,$db->audit]===$snapshot&&$db->rollbacks===$rollbacks+1,'Read-back failure rolls back entire pack');
$db->dropComponents=false;$db->alterRate=true;$rollbacks=$db->rollbacks;
try{$repository->loadProfile($high,'Owner','127.0.0.1');throw new LogicException('Changed persisted recipe accepted.');}catch(DomainException $error){$check(strpos($error->getMessage(),'does not match the requested profile')!==false,'Changed persisted recipe cannot report success');}
$check([$db->rows,$db->components,$db->audit]===$snapshot&&$db->rollbacks===$rollbacks+1,'Persisted mismatch rolls back entire pack');
$db->alterRate=false;$db->databaseFailure=true;$rollbacks=$db->rollbacks;
try{$repository->loadProfile($high,'Owner','127.0.0.1');throw new LogicException('Database failure accepted.');}
catch(DomainException $error){
    $check(strpos($error->getMessage(),'saving recipe cfgp_')!==false&&strpos($error->getMessage(),'22001')!==false&&strpos($error->getMessage(),'2628')!==false,'Database failure names the stage and safe diagnostic codes');
    $check(strpos($error->getMessage(),'private')===false&&$error->getPrevious() instanceof \ZendaMod\CommerceCore\Persistence\DatabaseOperationException,'Diagnostic retains safe cause without driver text');
}
$check([$db->rows,$db->components,$db->audit]===$snapshot&&$db->rollbacks===$rollbacks+1,'Database failure rolls back whole profile before reaching AdminCP');
$db->databaseFailure=false;
foreach(['component'=>'writing component 1 INGREDIENT','audit'=>'recording the recipe audit','readback'=>'reading back the saved definition'] as $failure=>$label){
    $db->failureStage=$failure;$db->recipeAudited=false;$rollbacks=$db->rollbacks;
    try{$repository->loadProfile($high,'Owner','127.0.0.1');throw new LogicException('Sub-stage failure was not injected.');}
    catch(DomainException $error){
        $check(strpos($error->getMessage(),$label)!==false,'Truncation identifies the exact '.$failure.' operation');
        $check(strpos($error->getMessage(),'truncated')!==false&&strpos($error->getMessage(),'Database code 0')!==false&&strpos($error->getMessage(),'private')===false,'SQLSTATE alone provides safe truncation guidance');
    }
    $check([$db->rows,$db->components,$db->audit]===$snapshot&&$db->rollbacks===$rollbacks+1,'Sub-stage '.$failure.' failure rolls back the entire pack');
}
$db->failureStage='';$db->rows[1]['code']='cfgp_manual_collision';
try{$repository->loadProfile($normal,'Owner','127.0.0.1');throw new LogicException('Collision accepted.');}catch(DomainException $error){$check(true,'Manual reserved-code collision rejected');}
echo "PASS: $checks profile persistence checks. In-memory SQL contract double only; no SQL, HTTP or files written.\n";