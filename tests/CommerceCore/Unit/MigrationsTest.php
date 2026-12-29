<?php
declare(strict_types=1);
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Migrations\Migrator;

/** Recording SQL model only; MSSQL execution is a separately designated integration action. */
return static function(callable $check,callable $throws):void {
    $db=new class implements SqlConnectionInterface {
        public array $queries=[];public array $versions=[];public bool $exists=false;public bool $active=false;public bool $failAudit=false;public int $lockResult=0;
        public function driver():string{return 'synthetic';}public function inTransaction():bool{return $this->active;}
        public function fetchAll(string $sql,array $params=[]):array{$this->queries[]=[$sql,$params];return array_values($this->versions);}
        public function fetchOne(string $sql,array $params=[]):?array{$this->queries[]=[$sql,$params];return strpos($sql,'sp_getapplock')!==false?['lock_result'=>$this->lockResult]:['object_id'=>$this->exists?1:null];}
        public function execute(string $sql,array $params=[]):int{
            $this->queries[]=[$sql,$params];
            if(strpos($sql,'CREATE TABLE')!==false)$this->exists=true;
            if(strpos($sql,'ZendaWeb_core_migrations] (version')!==false)$this->versions[$params['version']]=['version'=>$params['version'],'checksum'=>$params['checksum']];
            if(strpos($sql,'ZendaWeb_core_migrations] SET checksum')!==false)$this->versions[$params['version']]['checksum']=$params['checksum'];
            if($this->failAudit&&strpos($sql,'ZendaWeb_audit_logs] (actor_id')!==false)throw new RuntimeException('Synthetic audit failure.');
            return 1;
        }
        public function transaction(callable $operation){if($this->active)throw new LogicException('Nested synthetic transaction.');$snapshot=[$this->exists,$this->versions];$this->active=true;try{return $operation($this);}catch(Throwable $error){[$this->exists,$this->versions]=$snapshot;throw $error;}finally{$this->active=false;}}
    };
    $migrator=new Migrator($db);$plan=$migrator->plan();
    $check($db->queries===[],'Migration construction and planning perform no SQL.');
    $check(array_column($plan,'version')===['001_core','002_item_market','003_webshop','004_global_catalog','005_global_catalog_constraints','006_webshop_catalog_unification'],'Migration plan includes the ordered core, market, webshop, global catalog and global constraint versions.');
    $sql=$plan[0]['sql'];
    foreach (['ZendaWeb_core_migrations','ZendaWeb_core_config','ZendaWeb_item_catalog_versions','ZendaWeb_item_catalog','ZendaWeb_item_locks','ZendaWeb_currencies','ZendaWeb_transactions','ZendaWeb_delivery_queue','ZendaWeb_recipes','ZendaWeb_recipe_components','ZendaWeb_audit_logs'] as $table) $check(strpos($sql,'CREATE TABLE [dbo].'.$table.' (')!==false,'Isolated Core table is planned: '.$table);
    $check(strpos($plan[1]['sql'],'CREATE TABLE [dbo].ZendaWeb_market_listings (')!==false,'Player Market listings table is planned in 002_item_market.');
    foreach(array_slice($plan,2) as $entry){
        $check((strpos($entry['sql'],'CREATE TABLE')!==false||strpos($entry['sql'],'ALTER TABLE')!==false)&&strpos($entry['sql'],'{{')===false,'Additional migration has rendered table DDL: '.$entry['version']);
        $check(!preg_match('/\b(?:ALTER|DROP|TRUNCATE)\s+TABLE\s+(?:\[?dbo\]?\.)?\[?(?:Character|warehouse|MEMB_INFO)\b/i',$entry['sql']),'Additional migration does not alter native game tables: '.$entry['version']);
    }
    $constraints=$plan[4]['sql'];
    $check(strpos($constraints, "EXEC sys.sp_executesql N'ALTER TABLE [dbo].ZendaWeb_core_products WITH CHECK") !== false,
        'Migration 005 defers constraint compilation until its new columns exist.');
    $check(strpos($constraints, "parent_object_id = OBJECT_ID(N'dbo.ZendaWeb_core_products')") !== false,
        'Migration constraint discovery is scoped to the configured table.');
    foreach(['min_exc_options','max_exc_options','allowed_exc_mask'] as $column) $check(strpos($constraints,'ADD '.$column.' ')!==false,'The global product gains the excellent options constraint column: '.$column);
    $check(strpos($constraints,'CHECK(min_exc_options <= max_exc_options')!==false,'The global product enforces the same excellent options rule the WebShop catalogue does.');
    $check(strpos($constraints,'DEFAULT 15 FOR max_level')!==false,'The global product level default is the highest item level, not the old 255 placeholder.');
    $check(strpos($constraints,'UPDATE ')===false,'The global constraint migration never rewrites an existing product.');
    $check(!preg_match('/\b(?:ALTER|DROP|TRUNCATE)\s+TABLE\b/i',$sql),'Core migration never alters native game tables.');
    $check(substr_count($sql,'ISJSON(')>=8,'Configuration, item, recipe, transaction and audit JSON have database constraints.');
    $check(strpos($sql,'UNIQUE(account_id,source_type,container_key,slot_index)')!==false,'Escrow identity includes character/vault container and slot.');
    $check(strpos($sql,'UNIQUE INDEX UX_ZendaWeb_item_locks_serial')!==false&&strpos($sql,'DECIMAL(20,0)')!==false,'Escrow serials cover unsigned64 values and reject duplicate reservations.');
    $check(strpos($sql,'UQ_ZendaWeb_delivery_key UNIQUE')!==false&&strpos($sql,"delivery_type='CURRENCY'")!==false,'Delivery idempotency covers both items and currencies.');
    $check($migrator->status()[0]['status']==='PENDING'&&!$db->exists,'Status does not apply a missing schema.');
    $result=$migrator->apply('Owner','127.0.0.1');
    $check(array_column($result,'version')===array_column($plan,'version')&&array_unique(array_column($result,'status'))===['APPLIED']&&$db->exists&&count($db->versions)===count($plan),'An explicit apply writes every planned migration to the ledger atomically.');
    $queries=array_column($db->queries,0);$joined=implode("\n",$queries);
    $check(strpos($joined,'SET XACT_ABORT ON')!==false&&strpos($joined,"@LockOwner='Transaction'")!==false,'Migration uses XACT_ABORT and a transaction-owned application lock.');
    $check(strpos($joined,'ZendaWeb_audit_logs] (actor_id')!==false,'Migration application is audited on its transaction owner.');
    $check(array_unique(array_column($migrator->status(),'status'))===['APPLIED'],'All matching checksums are reported applied.');
    $db->versions['005_global_catalog_constraints']['checksum']='27d2c3bda5ee81ef41b67a83fa84c11a675b0818cdadc2e122a3d10f4a095427';
    $check($migrator->status()[4]['status']==='APPLIED','The exact reviewed pre-fix 005 checksum remains recognized.');
    $migrator->apply('Owner','127.0.0.1');
    $check($db->versions['005_global_catalog_constraints']['checksum']===$plan[4]['checksum'], 'A successful prior 005 installation is recognized without rerunning DDL.');
    $db->versions['005_global_catalog_constraints']['checksum']='37ea31c5a549e6cc292353d6ec6ea2fe74550af37b31bc85cc3354df9047f731';
    $check($migrator->status()[4]['status']==='APPLIED', 'The Windows-line-ending pre-fix 005 source is recognized as well.');
    $db->versions['005_global_catalog_constraints']['checksum']=str_repeat('e',64);
    $check($migrator->status()[4]['status']==='MISMATCH', 'Unknown migration-005 edits are still rejected.');
    $throws(static function()use($migrator){$migrator->apply('Owner','127.0.0.1');}, 'Migration-005 drift cannot bypass checksum enforcement.');
    $db->versions['005_global_catalog_constraints']['checksum']=$plan[4]['checksum'];
    $before=count(array_filter($queries,static function(string $query):bool{return strpos($query,'CREATE TABLE')!==false;}));
    $migrator->apply('Owner','127.0.0.1');
    $after=count(array_filter(array_column($db->queries,0),static function(string $query):bool{return strpos($query,'CREATE TABLE')!==false;}));
    $check($before===$after,'Reapplying a recorded version does not execute DDL again.');
    $db->versions['001_core']['checksum']='509dffda91839b5e76b830394c5ab4fa29977bff3a3a50bd0f516450b758ec5f';
    $check($migrator->status()[0]['status']==='APPLIED','Reviewed historical migration checksum is recognized as applied.');
    $migrator->apply('Owner','127.0.0.1');
    $check($db->versions['001_core']['checksum']===$plan[0]['checksum'],'Reapplying synchronizes historical checksum to canonical hash.');
    $db->versions['001_core']['checksum']=str_repeat('f',64);
    $check($migrator->status()[0]['status']==='MISMATCH','Checksum drift is visible.');
    $throws(static function()use($migrator){$migrator->apply('Owner','127.0.0.1');},'Changed migration contents cannot be silently reapplied.');
    $db->versions['001_core']['checksum']=$plan[0]['checksum'];$db->versions['999_future']=['version'=>'999_future','checksum'=>str_repeat('0',64)];
    $statusByVersion=array_column($migrator->status(),null,'version');
    $check($statusByVersion['999_future']['status']==='UNKNOWN','Future database versions remain visible independently of the known migration count.');
    $throws(static function()use($migrator){$migrator->apply('Owner','127.0.0.1');},'An older CMS cannot modify a newer Core schema.');
    $db->versions=[];$db->exists=false;$db->lockResult=-1;
    $throws(static function()use($migrator){$migrator->apply('Owner','127.0.0.1');},'Application-lock contention rejects migration.');
    $check(!$db->exists&&$db->versions===[],'Lock failure preserves a missing schema.');
    $db->lockResult=0;$db->failAudit=true;
    $throws(static function()use($migrator){$migrator->apply('Owner','127.0.0.1');},'Mandatory audit failure rolls migration back.');
    $check(!$db->exists&&$db->versions===[]&&!$db->inTransaction(),'DDL, migration history and audit are one atomic owner.');
    $throws(static function()use($db){new Migrator($db,'dbo];DROP TABLE Character--');},'Schema identifiers cannot inject SQL.');
    $isolated=(new Migrator($db,'test_core_123'))->plan()[0]['sql'];
    $check(strpos($isolated,'CREATE TABLE [test_core_123].ZendaWeb_core_config')!==false&&strpos($isolated,'{{')===false,'An explicitly isolated integration schema is consistently substituted.');
};
