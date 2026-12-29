<?php
declare(strict_types=1);

use WebEngine\Backend\Commerce\Config\Settings;
use WebEngine\Backend\Commerce\ItemCommerceSettings;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\Commerce\Contracts\SqlConnectionInterface;

return static function(callable $check,callable $throws):void{
    $root=dirname(__DIR__,3);
    foreach(['Settings','MarketSettings','WebshopSettings','GameplayProfiles'] as $name){
        $sdk='WebEngine\\Backend\\Commerce\\Config\\'.$name;
        $legacy='ZendaMod\\CommerceCore\\Config\\'.$name;
        $check(class_exists($legacy)&&is_a($legacy,$sdk,true),'Historical configuration identity: '.$name);
        $check(strpos(str_replace('\\','/',(new ReflectionClass($legacy))->getFileName()),'/includes/backend/src/Commerce/Config/')!==false,'SDK implementation owns '.$name);
    }
    $check(is_a('ZendaMod\\CommerceCore\\Persistence\\RecipeRepository','WebEngine\\Backend\\Commerce\\Recipes\\RecipeRepository',true),'Recipe validation/import use the SDK implementation.');
    $check(\WebEngine\Backend\Commerce\Config\WebshopSettings::path()===$root.'/includes/config/modules/webshop.xml','Moved settings retain installation-relative XML location.');
    $directory=sys_get_temp_dir().'/sdk-item-settings-'.bin2hex(random_bytes(8));mkdir($directory,0700);
    $db=new class implements SqlConnectionInterface{
        public int $reads=0;public int $writes=0;public bool $exists=true;public bool $down=false;public ?array $stored=null;
        public bool $ready=false;public bool $active=false;public bool $failAudit=false;public array $audits=[];
        public function driver():string{return 'synthetic';}
        public function inTransaction():bool{return $this->active;}
        public function fetchOne(string $sql,array $params=[]):?array{
            ++$this->reads;if($this->down)throw new RuntimeException('Synthetic database unavailable.');
            return strpos($sql,'OBJECT_ID')!==false?['object_id'=>$this->exists?1:null]:($this->stored===null?null:['config_value'=>json_encode($this->stored)]);
        }
        public function fetchAll(string $sql,array $params=[]):array{
            if(!$this->ready)return [];
            if(strpos($sql,'SELECT version,checksum')===0)return (new \WebEngine\Backend\Database\Universal\Commerce\Migrations\Migrator($this))->plan();
            $types=['ZendaWeb_core_migrations'=>'version:varchar checksum:char','ZendaWeb_core_config'=>'config_key:varchar config_value:nvarchar','ZendaWeb_item_catalog_versions'=>'id:int is_active:bit',
                'ZendaWeb_item_catalog'=>'id:int version_id:int width:tinyint height:tinyint item_group:tinyint item_index:smallint',
                'ZendaWeb_item_locks'=>'id:bigint account_id:varchar source_type:varchar container_key:varchar slot_index:smallint item_serial:decimal item_binary:varbinary',
                'ZendaWeb_currencies'=>'code:varchar','ZendaWeb_transactions'=>'id:bigint idempotency_key:varchar request_hash:char account_id:varchar status:varchar payload:nvarchar',
                'ZendaWeb_delivery_queue'=>'id:bigint transaction_id:bigint delivery_key:varchar status:varchar item_binary:varbinary payload:nvarchar','ZendaWeb_recipes'=>'id:int code:varchar','ZendaWeb_recipe_components'=>'id:int recipe_id:int','ZendaWeb_audit_logs'=>'id:bigint actor_id:varchar'];
            $rows=[];
            if(strpos($sql,'ty.name AS type_name')!==false){
                foreach($types as $table=>$fields)foreach(explode(' ',$fields) as $field){[$name,$type]=explode(':',$field);$rows[]=['table_name'=>$table,'column_name'=>$name,'type_name'=>$type,'max_length'=>64,'precision'=>20,'scale'=>0];}
                return $rows;
            }
            $keys=['ZendaWeb_core_migrations'=>[['version']],'ZendaWeb_core_config'=>[['config_key']],'ZendaWeb_item_catalog_versions'=>[['id']],'ZendaWeb_item_catalog'=>[['id'],['version_id','item_group','item_index']],
                'ZendaWeb_item_locks'=>[['id'],['account_id','source_type','container_key','slot_index'],['item_serial']],'ZendaWeb_currencies'=>[['code']],'ZendaWeb_transactions'=>[['id'],['idempotency_key']],
                'ZendaWeb_delivery_queue'=>[['id'],['delivery_key']],'ZendaWeb_recipes'=>[['id'],['code']],'ZendaWeb_recipe_components'=>[['id']],'ZendaWeb_audit_logs'=>[['id']]];
            foreach($keys as $table=>$sets)foreach($sets as $id=>$fields)foreach($fields as $ordinal=>$field)$rows[]=['table_name'=>$table,'index_id'=>$id+1,'is_disabled'=>0,'is_hypothetical'=>0,'has_filter'=>0,'column_name'=>$field,'key_ordinal'=>$ordinal+1];
            return $rows;
        }
        public function execute(string $sql,array $params=[]):int{
            if(!$this->active)throw new LogicException('Write requires owning transaction.');++$this->writes;
            if(strpos($sql,'ZendaWeb_audit_logs')!==false){if($this->failAudit)throw new RuntimeException('Synthetic audit failure.');$this->audits[]=$params;}
            else $this->stored=json_decode($params['value'],true);
            return 1;
        }
        public function transaction(callable $operation){
            if($this->active)throw new LogicException('No nested transactions.');
            $before=[$this->stored,$this->writes,$this->audits];$this->active=true;
            try{return $operation($this);}catch(Throwable $error){[$this->stored,$this->writes,$this->audits]=$before;throw $error;}finally{$this->active=false;}
        }
    };
    try{
        $config=new Repository($directory);$config->save('commerce-core',Settings::defaults());
        $before=file_get_contents($directory.'/commerce-core.json');$connections=0;$gates=0;$refuse=false;
        $create=static function()use($config,$db,&$connections,&$gates,&$refuse):ItemCommerceSettings{
            return new ItemCommerceSettings($config,static function()use($db,&$connections){++$connections;return $db;},static function(array $next)use(&$gates,&$refuse):void{++$gates;if($refuse)throw new DomainException('Synthetic activation refusal.');});
        };
        $operation=$create();$check($connections===0&&$db->reads===0,'Construction is connection-free.');
        $db->stored=Settings::defaults();$db->stored['disconnect_grace_seconds']=73;
        $check($operation->read()['disconnect_grace_seconds']===73,'Website settings override file settings.');
        $reads=$db->reads;$operation->read();$check($db->reads===$reads,'Only successfully initialized settings are cached.');
        $db->stored['enabled']='1';$operation=$create();
        $throws(static function()use($operation){$operation->read();},'Invalid retrieved settings refuse instead of switching to file authority.',DomainException::class);
        $db->stored['enabled']=false;$check($operation->read()['disconnect_grace_seconds']===73,'Refused reads do not poison cache; corrected data can retry.');
        $db->down=true;$operation=$create();$check($operation->read()===Settings::defaults(),'Unavailable bootstrap database retains compatibility fallback.');$db->down=false;
        $operation=$create();$refuse=true;$reads=$db->reads;
        $throws(static function()use($operation){$operation->save(Settings::defaults(),'owner','');},'Activation refusal propagates.',DomainException::class);
        $check($db->reads===$reads&&$db->writes===0&&file_get_contents($directory.'/commerce-core.json')===$before,'Activation refusal touches neither persistence surface.');
        $refuse=false;$bad=Settings::defaults();$bad['format_verified']=true;$bad['format_evidence']='test';$g=$gates;
        $throws(static function()use($operation,$bad){$operation->save($bad,'owner','');},'Placeholder approval refuses before activation.',DomainException::class);
        $check($gates===$g,'Format evidence is validated before the deployment gate.');
        $throws(static function()use($operation){$operation->save(Settings::defaults(),'owner','');},'Missing migrations refuse before writing.',DomainException::class);
        $check($db->writes===0&&file_get_contents($directory.'/commerce-core.json')===$before,'Schema refusal leaves configuration unchanged.');
        $db->exists=false;$operation=$create();$next=Settings::defaults();$next['disconnect_grace_seconds']=91;
        $operation->read();$operation->save($next,'owner','');
        $check($operation->read()['disconnect_grace_seconds']===91,'Successful pre-migration draft save invalidates cached settings.');
        $check(json_decode(file_get_contents($directory.'/commerce-core.json'),true)===$next&&$db->writes===0,'Disabled draft can be saved without creating or mutating database tables.');
        $check($gates>0,'Successful saves execute the shared deployment gate.');
        $db->exists=true;$db->ready=true;$db->stored=$next;$operation=$create();$operation->read();
        $next['disconnect_grace_seconds']=102;$db->failAudit=true;$before=file_get_contents($directory.'/commerce-core.json');
        $throws(static function()use($operation,$next){$operation->save($next,'owner','127.0.0.1');},'Audit failure aborts SDK-owned settings save.',RuntimeException::class);
        $check($db->stored['disconnect_grace_seconds']===91&&$db->writes===0&&$db->audits===[]&&!$db->active,'Database settings and audit roll back together.');
        $check(file_get_contents($directory.'/commerce-core.json')===$before&&$operation->read()['disconnect_grace_seconds']===91,'Failed transaction changes neither file mirror nor successful read cache.');
        $db->failAudit=false;$operation->save($next,'owner','127.0.0.1');
        $check($db->stored===$next&&$db->writes===2&&count($db->audits)===1&&!$db->active,'Successful save commits settings and one audit on the same session.');
        $check($operation->read()===$next&&json_decode(file_get_contents($directory.'/commerce-core.json'),true)===$next,'Committed save invalidates cache and updates file mirror.');
        $check($db->audits[0]['actor']==='owner'&&$db->audits[0]['ip']==='127.0.0.1'&&$db->audits[0]['action']==='CONFIG_SAVE','Actor, address and historical audit action survive delegation.');
    }finally{foreach(glob($directory.'/*') as $file)if(is_file($file))unlink($file);rmdir($directory);}
};