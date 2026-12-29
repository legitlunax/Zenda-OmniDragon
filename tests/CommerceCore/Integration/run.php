<?php
declare(strict_types=1);
/** Opt-in actual MSSQL fixture. Every row/procedure/mutation is in one generated owned schema. */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$arguments=array_slice($argv,1);
if (count($arguments)!==2 || !in_array('--database=MuOnline97D',$arguments,true) || !in_array('--allow-isolated-schema',$arguments,true)) {
    fwrite(STDERR,"Usage: php tests/CommerceCore/Integration/run.php --database=MuOnline97D --allow-isolated-schema\n");exit(2);
}
require_once dirname(__DIR__,3).'/includes/backend/autoload.php';
use ZendaMod\CommerceCore\Adapters\AdapterFactory;
use ZendaMod\CommerceCore\Adapters\Presets;
use ZendaMod\CommerceCore\Contracts\SqlConnectionInterface;
use ZendaMod\CommerceCore\Domain\Economy\TransactionCoordinator;
use ZendaMod\CommerceCore\Domain\Items\Hex10ByteCodec;
use ZendaMod\CommerceCore\Domain\Items\ItemCatalogService;
use ZendaMod\CommerceCore\Domain\Storage\StorageService;
use ZendaMod\CommerceCore\Migrations\Migrator;
use ZendaMod\CommerceCore\Persistence\CatalogRepository;
use ZendaMod\CommerceCore\Persistence\CoreSchema;
use ZendaMod\CommerceCore\Persistence\RecipeRepository;

$schema='zmtest_'.bin2hex(random_bytes(8));
if (!preg_match('/^zmtest_[a-f0-9]{16}$/D',$schema)) throw new RuntimeException('The fixture schema identity is invalid.');
$checks=0;$phase='connection';$failure=null;$cleanupFailure=null;$database=null;$schemaId=null;$schemaCreated=false;$before=null;
$check=static function(bool $condition,string $label)use(&$checks):void { if (!$condition) throw new RuntimeException('Fixture assertion failed: '.$label);++$checks; };
$reject=static function(callable $operation,string $label,string $class=DomainException::class)use($check):void {
    try { $operation(); } catch (Throwable $error) { $check($error instanceof $class,$label);return; }throw new RuntimeException('Expected fixture rejection: '.$label);
};
$signature=static function(SqlConnectionInterface $db,string $excluded):string {
    $columns=$db->fetchAll('SELECT s.name AS schema_name,t.name AS table_name,c.column_id,c.name AS column_name,c.system_type_id,c.max_length,c.precision,c.scale,c.is_nullable,c.is_identity,c.is_computed FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.columns c ON c.object_id=t.object_id WHERE s.name<>:excluded ORDER BY s.name,t.name,c.column_id',['excluded'=>$excluded]);
    $objects=$db->fetchAll("SELECT s.name AS schema_name,o.name,o.type,o.parent_object_id FROM sys.objects o JOIN sys.schemas s ON s.schema_id=o.schema_id WHERE s.name<>:excluded AND o.is_ms_shipped=0 ORDER BY s.name,o.type,o.name",['excluded'=>$excluded]);
    return hash('sha256',json_encode([$columns,$objects],JSON_THROW_ON_ERROR));
};
$q='['.$schema.']';
try {
    $factory=require __DIR__.'/Connection.php';$database=$factory('MuOnline97D');
    $identity=$database->fetchOne("SELECT DB_NAME() AS database_name,CONVERT(int,SERVERPROPERTY('ProductMajorVersion')) AS major_version");
    $check(is_array($identity)&&strcasecmp((string)$identity['database_name'],'MuOnline97D')===0,'The connection owns only the designated test database.');
    $check((int)$identity['major_version']>=13,'The test engine supports the requested JSON constraints.');
    $before=$signature($database,$schema);
    $check(!$database->fetchOne('SELECT schema_id FROM sys.schemas WHERE name=:schema',['schema'=>$schema]),'The generated schema did not exist before this fixture.');
    $phase='synthetic schema creation';$database->execute('CREATE SCHEMA '.$q);$schemaCreated=true;
    $owned=$database->fetchOne('SELECT schema_id FROM sys.schemas WHERE name=:schema',['schema'=>$schema]);$schemaId=(int)($owned['schema_id']??0);
    $check($schemaId>0,'The generated schema identity is captured before any fixture row is created.');
    $database->execute('CREATE TABLE '.$q.'.MEMB_INFO (memb___id VARCHAR(10) NOT NULL PRIMARY KEY,bloc_code INT NOT NULL,sno__numb VARCHAR(13) NOT NULL);');
    $database->execute('CREATE TABLE '.$q.'.MEMB_STAT (memb___id VARCHAR(10) NOT NULL PRIMARY KEY,ConnectStat INT NOT NULL,DisConnectTM DATETIME2 NULL);');
    $database->execute('CREATE TABLE '.$q.'.Character (Name VARCHAR(10) NOT NULL PRIMARY KEY,AccountID VARCHAR(10) NOT NULL,Class INT NOT NULL,cLevel INT NOT NULL,ResetCount INT NOT NULL,MasterResetCount INT NOT NULL,Inventory VARBINARY(760) NOT NULL,Money INT NOT NULL,CtlCode INT NOT NULL);');
    $database->execute('CREATE TABLE '.$q.'.warehouse (AccountID VARCHAR(10) NOT NULL PRIMARY KEY,Items VARBINARY(1200) NOT NULL,Money INT NOT NULL,pw INT NOT NULL);');
    $database->execute('CREATE TABLE '.$q.'.Wallet (AccountID VARCHAR(10) NOT NULL PRIMARY KEY,Balance INT NOT NULL);');
    $database->execute('CREATE SEQUENCE '.$q.'.SerialSequence AS BIGINT START WITH 100000 INCREMENT BY 1 MINVALUE 1 MAXVALUE 4294967295 NO CYCLE;');
    // These are fixture procedures in the generated schema, never a real GameServer procedure.
    $serialDefinition='CREATE PROCEDURE '.$q.'.WZ_GetItemSerial AS BEGIN SET NOCOUNT ON; SELECT NEXT VALUE FOR '.$q.'.SerialSequence AS ItemSerial; END;';
    $database->execute($serialDefinition);
    $trustedSerialContracts=[hash('sha256',$serialDefinition)=>['profile'=>'kayito97k','bits'=>32,'result_column'=>'ItemSerial']];
    $database->execute('CREATE PROCEDURE '.$q.'.WZ_DISCONNECT_MEMB AS BEGIN SET NOCOUNT ON; SELECT 1 AS fixture_only; END;');
    foreach (['CcOne','CcTwo'] as $account) {
        $database->execute('INSERT INTO '.$q.'.MEMB_INFO (memb___id,bloc_code,sno__numb) VALUES (:account,0,:personal)',['account'=>$account,'personal'=>'1234567890123']);
        $database->execute('INSERT INTO '.$q.'.MEMB_STAT (memb___id,ConnectStat,DisConnectTM) VALUES (:account,0,DATEADD(SECOND,-120,GETDATE()))',['account'=>$account]);
        $database->execute('INSERT INTO '.$q.'.warehouse (AccountID,Items,Money,pw) SELECT :account,CONVERT(varbinary(1200),:binary,2),1000,0',['account'=>$account,'binary'=>str_repeat('FF',1200)]);
        $database->execute('INSERT INTO '.$q.'.Wallet (AccountID,Balance) VALUES (:account,1000)',['account'=>$account]);
    }
    foreach (['CcHero'=>'CcOne','CcOther'=>'CcTwo'] as $character=>$account) $database->execute('INSERT INTO '.$q.'.Character (Name,AccountID,Class,cLevel,ResetCount,MasterResetCount,Inventory,Money,CtlCode) SELECT :character,:account,0,100,0,0,CONVERT(varbinary(760),:binary,2),1000,0',['character'=>$character,'account'=>$account,'binary'=>str_repeat('FF',760)]);

    $phase='Core migrations';$migrator=new Migrator($database,$schema);$migrator->apply('FixtureAdmin','127.0.0.1');
    $check($migrator->status()[0]['status']==='APPLIED'&&$migrator->status()[1]['status']==='APPLIED','Actual MSSQL migration checksums are recorded.');
    $migrator->apply('FixtureAdmin','127.0.0.1');$check(count($migrator->status())===2,'An explicit migration replay remains idempotent.');
    $coreTables=$database->fetchOne("SELECT COUNT_BIG(*) AS total FROM sys.tables WHERE schema_id=:schema AND (name LIKE 'ZendaWeb[_]%' OR name LIKE 'zm[_]%')",['schema'=>$schemaId]);
    $check((int)$coreTables['total']===12,'All twelve isolated Core and Market tables were created.');
    CoreSchema::assertReady($database,$schema);$check(true,'Fresh Core invariants match the migration.');
    $database->execute('DROP INDEX UX_ZendaWeb_item_locks_serial ON '.$q.'.ZendaWeb_item_locks');
    $reject(static function()use($database,$schema){CoreSchema::assertReady($database,$schema);},'A recorded migration cannot authorize operations after a required unique index is dropped.');
    $database->execute('CREATE UNIQUE INDEX UX_ZendaWeb_item_locks_serial ON '.$q.'.ZendaWeb_item_locks(item_serial)');
    CoreSchema::assertReady($database,$schema);$check(true,'Restoring the exact fixture index reestablishes fresh invariants.');
    $reject(static function()use($database,$q){$database->execute('INSERT INTO '.$q.'.ZendaWeb_core_config (config_key,config_value,updated_by) VALUES (:key,:value,:actor)',['key'=>'invalid_json','value'=>'invalid','actor'=>'FixtureAdmin']);},'Actual MSSQL rejects invalid JSON.',RuntimeException::class);

    $phase='adapter metadata verification';$settings=Presets::defaults('kayito97k');
    $settings['game_database']=$settings['account_database']='MuOnline97D';$settings['enabled']=$settings['format_verified']=true;
    foreach ($settings['mappings'] as &$mapping) $mapping['schema']=$schema;unset($mapping);
    $settings['serial']['schema']=$settings['disconnect_procedure']['schema']=$schema;
    $settings['currencies']=['CREDITS'=>['database'=>'game','schema'=>$schema,'table'=>'Wallet','key'=>'AccountID','column'=>'Balance','owner'=>'account','maximum'=>2000000000,'active'=>true]];
    $storedProcedure=$database->fetchOne('SELECT definition FROM sys.sql_modules WHERE object_id=OBJECT_ID(:procedure)',['procedure'=>$schema.'.WZ_GetItemSerial']);
    $check(is_string($storedProcedure['definition']??null)&&hash_equals(hash('sha256',$serialDefinition),hash('sha256',$storedProcedure['definition'])),'The allocator trust registry matches only the source-authored fixture sequence procedure.');
    $adapter=AdapterFactory::create($database,$settings,$trustedSerialContracts);$diagnostics=$adapter->diagnostics();
    $check($diagnostics['ok']&&!$diagnostics['read_only'],'Actual MSSQL metadata validates only the mapped synthetic schema.');
    $check(!empty($diagnostics['serial']['ok']),'Only the source-authored fixture allocator enables new serial generation.');
    $adapter->assertWritable();$check(true,'A verified synthetic adapter passes the write gate.');
    $bad=$settings;$bad['item_bytes']=16;$bad['codec']='muemu-16';$badAdapter=AdapterFactory::create($database,$bad,$trustedSerialContracts);
    $check(!$badAdapter->diagnostics()['ok'],'Mismatched binary lengths fail compatibility verification.');
    $reject(static function()use($badAdapter){$badAdapter->assertWritable();},'A byte-width mismatch blocks writes.');
    $check($adapter->characters()->find('CcOne','CcHero')!==null&&$adapter->characters()->find('CcOne','CcOther')===null,'Character repository enforces synthetic ownership.');

    $phase='offline and native storage CAS';$warehouse=$adapter->storage('warehouse');$snapshot=$warehouse->read('CcOne');
    $check(strlen($snapshot['binary'])===1200,'Raw VARBINARY warehouse capacity is exactly preserved.');
    $reject(static function()use($warehouse,$snapshot){$warehouse->compareAndSwap('CcOne',$snapshot['binary'],$snapshot['binary']);},'CAS requires its owning transaction.',LogicException::class);
    $database->transaction(static function()use($warehouse,$snapshot):void{$warehouse->compareAndSwap('CcOne',$snapshot['binary'],$snapshot['binary']);});
    $check(true,'A native prepared VARBINARY CAS succeeds for its exact prior snapshot.');
    $reject(static function()use($database,$warehouse,$snapshot){$database->transaction(static function()use($warehouse,$snapshot):void{$warehouse->compareAndSwap('CcOne',str_repeat("\0",1200),$snapshot['binary']);});},'A stale storage snapshot cannot overwrite the current binary.');
    $database->execute('UPDATE '.$q.'.MEMB_STAT SET ConnectStat=1 WHERE memb___id=:account',['account'=>'CcOne']);
    $reject(static function()use($database,$warehouse,$snapshot){$database->transaction(static function()use($warehouse,$snapshot):void{$warehouse->compareAndSwap('CcOne',$snapshot['binary'],$snapshot['binary']);});},'Online status blocks storage writes.');
    $database->execute('UPDATE '.$q.'.MEMB_STAT SET ConnectStat=0,DisConnectTM=GETDATE() WHERE memb___id=:account',['account'=>'CcOne']);
    $reject(static function()use($database,$adapter){$database->transaction(static function()use($adapter):void{$adapter->online()->assertOffline('CcOne',true);});},'Database-server disconnect grace is enforced.');
    $database->execute('UPDATE '.$q.'.MEMB_STAT SET DisConnectTM=DATEADD(SECOND,-120,GETDATE()) WHERE memb___id=:account',['account'=>'CcOne']);
    $database->execute('UPDATE '.$q.'.warehouse SET pw=123 WHERE AccountID=:account',['account'=>'CcOne']);
    $reject(static function()use($database,$warehouse,$snapshot){$database->transaction(static function()use($warehouse,$snapshot):void{$warehouse->compareAndSwap('CcOne',$snapshot['binary'],$snapshot['binary']);});},'A locked vault blocks mutation.');
    $database->execute('UPDATE '.$q.'.warehouse SET pw=0 WHERE AccountID=:account',['account'=>'CcOne']);
    $reject(static function()use($adapter){$adapter->storage('inventory')->read('CcOne','CcOther');},'Foreign character inventories cannot be read as owned.');

    $phase='currency atomicity and overflow';$currencies=$adapter->currencies();
    $check($currencies->balance('CREDITS','CcOne')===1000,'Synthetic balance is read through the mapped provider.');
    $database->transaction(static function()use($currencies,$check):void{$check($currencies->adjust('CREDITS','CcOne',-100)===900,'Native conditional debit persists once.');});
    $reject(static function()use($database,$currencies){$database->transaction(static function()use($currencies):void{$currencies->adjust('CREDITS','CcOne',-901);});},'Insufficient currency is rejected atomically.');
    $check($currencies->balance('CREDITS','CcOne')===900,'A rejected debit leaves the balance unchanged.');
    try { $database->transaction(static function()use($currencies):void{$currencies->adjust('CREDITS','CcOne',-50);throw new LogicException('fixture_rollback');}); } catch (LogicException $error) { if($error->getMessage()!=='fixture_rollback')throw $error; }
    $check($currencies->balance('CREDITS','CcOne')===900,'The actual PDO owner rolls a staged debit back after failure.');
    $database->execute('UPDATE '.$q.'.Wallet SET Balance=2000000000 WHERE AccountID=:account',['account'=>'CcOne']);
    $reject(static function()use($database,$currencies){$database->transaction(static function()use($currencies):void{$currencies->adjust('CREDITS','CcOne',1);});},'The 2B currency ceiling rejects overflow.');
    $database->execute('UPDATE '.$q.'.Wallet SET Balance=1000 WHERE AccountID=:account',['account'=>'CcOne']);
    $phase='two-session debit race';$second=$factory('MuOnline97D');$second->execute('SET LOCK_TIMEOUT 300');$secondAdapter=AdapterFactory::create($second,$settings,$trustedSerialContracts);
    $database->transaction(static function()use($database,$second,$secondAdapter,$q,$reject):void{
        $database->fetchOne('SELECT Balance FROM '.$q.'.Wallet WITH (UPDLOCK,HOLDLOCK,ROWLOCK) WHERE AccountID=:account',['account'=>'CcOne']);
        $reject(static function()use($second,$secondAdapter):void{$second->transaction(static function()use($secondAdapter):void{$secondAdapter->currencies()->adjust('CREDITS','CcOne',-900);});},'A second real session cannot debit a wallet held by its transaction owner.',RuntimeException::class);
    });
    $second->execute('SET LOCK_TIMEOUT -1');
    $second->transaction(static function()use($secondAdapter):void{$secondAdapter->currencies()->adjust('CREDITS','CcOne',-900);});
    $reject(static function()use($database,$currencies):void{$database->transaction(static function()use($currencies):void{$currencies->adjust('CREDITS','CcOne',-900);});},'Competing conditional debits cannot spend the same original balance twice.');
    $check($currencies->balance('CREDITS','CcOne')===100,'Exactly one competing debit persists after lock release.');
    $database->execute('UPDATE '.$q.'.Wallet SET Balance=1000 WHERE AccountID=:account',['account'=>'CcOne']);

    $phase='catalog versions and item delivery';$codec=new Hex10ByteCodec();$catalog=new ItemCatalogService(new CatalogRepository($database,$schema));
    $version=$catalog->importText("0\n0 1 1 1 1 0 1 0 \"Fixture Sword\"\nend\n",'kayito97k','integration-v1','FixtureAdmin','127.0.0.1', ['columns'=>9,'class_flags'=>[],'index'=>0,'slot'=>1,'width'=>2,'height'=>3,'name'=>8,'max_durability'=>6]);
    $catalog->activate($version['id'],'FixtureAdmin','127.0.0.1');
    $check($catalog->item(0,0)!==null&&count($catalog->versions())===1,'Catalog import and activation persist only synthetic item definitions.');
    $economy=new TransactionCoordinator($adapter,$codec,$catalog,$schema,['storage'=>true,'economy'=>true,'recipes'=>true]);
    $item=['group'=>0,'index'=>0,'level'=>0,'durability'=>1,'serial'=>'0','skill'=>false,'luck'=>false,'additional'=>0,'excellent'=>0,'ancient'=>0];
    $submitted=$economy->submit('fixture-purchase-1','CcOne','integration',['CREDITS'=>100],[['type'=>'ITEM','target'=>'warehouse','item'=>$item]]);
    $check($submitted['status']==='DEBITED'&&$currencies->balance('CREDITS','CcOne')===900,'Durable debit commits with a persistent item outbox.');
    $replayed=$economy->submit('fixture-purchase-1','CcOne','integration',['CREDITS'=>100],[['type'=>'ITEM','target'=>'warehouse','item'=>$item]]);
    $check($replayed['id']===$submitted['id']&&$currencies->balance('CREDITS','CcOne')===900,'Idempotency replay never debits twice.');
    $database->execute('UPDATE '.$q.'.MEMB_STAT SET ConnectStat=1 WHERE memb___id=:account',['account'=>'CcOne']);
    $onlineReplay=$economy->submit('fixture-purchase-1','CcOne','integration',['CREDITS'=>100],[['type'=>'ITEM','target'=>'warehouse','item'=>$item]]);
    $check($onlineReplay['id']===$submitted['id']&&$currencies->balance('CREDITS','CcOne')===900,'An identical replay while online returns the frozen ledger without another mutation.');
    $database->execute('UPDATE '.$q.'.MEMB_STAT SET ConnectStat=0,DisConnectTM=DATEADD(SECOND,-120,GETDATE()) WHERE memb___id=:account',['account'=>'CcOne']);
    $reject(static function()use($economy,$item){$economy->submit('fixture-purchase-1','CcOne','integration',['CREDITS'=>101],[['type'=>'ITEM','target'=>'warehouse','item'=>$item]]);},'Reusing an idempotency key for changed costs is rejected.');
    $delivered=$economy->deliver($submitted['id']);$check($delivered[0]['status']==='DELIVERED','An offline item is delivered with native serial allocation and CAS.');
    $afterItem=$warehouse->read('CcOne');$decoded=$codec->decode(substr($afterItem['binary'],0,10));
    $check(is_array($decoded)&&(int)$decoded['serial']>=100000,'The delivered item has a fresh fixture-procedure serial.');
    $check($economy->deliver($submitted['id'])===[]&&$currencies->balance('CREDITS','CcOne')===900,'Completed outbox processing cannot duplicate an item or debit.');
    $reject(static function()use($economy,$submitted){$economy->refund($submitted['id'],'FixtureAdmin','127.0.0.1');},'Delivered transactions cannot receive automatic compensation.');
    $pending=$economy->submit('fixture-refund-1','CcOne','integration',['CREDITS'=>50],[['type'=>'CURRENCY','code'=>'CREDITS','amount'=>10]]);
    $refunded=$economy->refund($pending['id'],'FixtureAdmin','127.0.0.1');
    $check($refunded['status']==='COMPENSATED'&&$currencies->balance('CREDITS','CcOne')===900,'Undelivered currency delivery compensates the exact original debit.');
    $economy->refund($pending['id'],'FixtureAdmin','127.0.0.1');$check($currencies->balance('CREDITS','CcOne')===900,'A compensation replay cannot refund twice.');
    $deferred=$economy->submit('fixture-retry-1','CcOne','integration',['CREDITS'=>10],[['type'=>'CURRENCY','code'=>'CREDITS','amount'=>10]]);
    $database->execute('UPDATE '.$q.'.MEMB_STAT SET ConnectStat=1 WHERE memb___id=:account',['account'=>'CcOne']);
    $deferredResult=$economy->deliver($deferred['id']);
    $check($deferredResult[0]['status']==='PENDING'&&$currencies->balance('CREDITS','CcOne')===890,'Login between debit and delivery safely defers the frozen outbox.');
    $queueEntry=$database->fetchOne('SELECT id,attempts,last_error FROM '.$q.'.ZendaWeb_delivery_queue WHERE transaction_id=:id',['id'=>$deferred['id']]);
    $check((int)$queueEntry['attempts']===1&&$queueEntry['last_error']==='DELIVERY_DEFERRED','A failed delivery records only a safe retry code.');
    $database->execute('UPDATE '.$q.'.MEMB_STAT SET ConnectStat=0,DisConnectTM=DATEADD(SECOND,-120,GETDATE()) WHERE memb___id=:account',['account'=>'CcOne']);
    $retried=$economy->retry((int)$queueEntry['id'],'FixtureAdmin','127.0.0.1');
    $check($retried['status']==='DELIVERED'&&$currencies->balance('CREDITS','CcOne')===900,'An audited manual retry delivers frozen currency exactly once.');
    $reject(static function()use($economy,$queueEntry){$economy->retry((int)$queueEntry['id'],'FixtureAdmin','127.0.0.1');},'Delivered queue entries cannot be manually replayed.');

    $phase='escrow and restore';$storage=new StorageService($adapter,$codec,$catalog,$schema,true);
    $reservation=$storage->reserve('CcOne','warehouse',0,'fixture');
    $check($codec->decode(substr($warehouse->read('CcOne')['binary'],0,10))===null,'Reservation removes its exact item inside the ledger transaction.');
    $reject(static function()use($storage,$reservation){$storage->restore($reservation['id'],'CcTwo','fixture','FixtureAdmin','127.0.0.1');},'Another account cannot restore a reserved item.');
    $storage->restore($reservation['id'],'CcOne','fixture','FixtureAdmin','127.0.0.1');
    $restored=$codec->decode(substr($warehouse->read('CcOne')['binary'],0,10));
    $check($restored['serial']===$decoded['serial'],'Escrow restoration preserves the original serial.');
    $reject(static function()use($storage,$reservation){$storage->restore($reservation['id'],'CcOne','fixture','FixtureAdmin','127.0.0.1');},'An escrow restore cannot be replayed twice.');

    $phase='persistent recipe evaluation';$recipeRepository=new RecipeRepository($database,$schema,$adapter->capabilities());
    $recipe=['code'=>'fixture_recipe','name'=>'Synthetic guaranteed recipe','base_success_rate'=>10000,'max_success_rate'=>10000,'failure_behavior'=>'KEEP','is_enabled'=>true,'active_from'=>null,'active_until'=>null,
        'restrictions'=>['classes'=>[0],'account_limit'=>1,'character_limit'=>1],'components'=>[
            ['role'=>'INGREDIENT','rules'=>['group'=>0,'index'=>0,'quantity'=>1,'min_level'=>0,'max_level'=>11],'weight'=>1],
            ['role'=>'CURRENCY','rules'=>['code'=>'CREDITS','amount'=>10],'weight'=>1],
            ['role'=>'REWARD','rules'=>['item'=>$item,'quantity'=>1],'weight'=>1]]];
    $savedRecipe=$recipeRepository->save($recipe,'FixtureAdmin','127.0.0.1');
    $check(count($savedRecipe['components'])===3&&$savedRecipe['is_enabled'],'Recipe components and restrictions persist in the isolated schema.');
    $invalidRecipe=$recipe;$invalidRecipe['components'][2]['rules']['item']['level']=12;
    $reject(static function()use($recipeRepository,$invalidRecipe){$recipeRepository->save($invalidRecipe,'FixtureAdmin','127.0.0.1');},'Kayito recipes reject outputs above +11 before persistence.');
    $ingredient=$storage->reserve('CcOne','warehouse',0,'fixture');
    $mix=$economy->executeRecipe('fixture-recipe-1','CcOne',$savedRecipe['id'],[$ingredient['id']],'fixture','CcHero');
    $check($mix['outcome']['success']&&$mix['outcome']['effective_rate']===10000&&$currencies->balance('CREDITS','CcOne')===890,'A backend recipe consumes escrow and debits its costs in one ledger transaction.');
    $mixReplay=$economy->executeRecipe('fixture-recipe-1','CcOne',$savedRecipe['id'],[$ingredient['id']],'fixture','CcHero');
    $check($mixReplay['id']===$mix['id']&&$currencies->balance('CREDITS','CcOne')===890,'A recipe replay returns its frozen outcome without another roll or debit.');
    $economy->deliver($mix['id']);$reward=$codec->decode(substr($warehouse->read('CcOne')['binary'],0,10));
    $check(is_array($reward)&&(int)$reward['serial']>(int)$restored['serial'],'Recipe rewards allocate a new fixture serial and deliver exactly once.');

    $phase='player item market integration';
    $market=new \ZendaMod\CommerceCore\Domain\Market\MarketService(
        $adapter,
        $codec,
        $catalog,
        $storage,
        $economy,
        $schema,
        [
            'enabled'=>true,
            'check_schema'=>false,
            'fee_percent'=>10,
            'min_price'=>10,
            'max_price'=>1000000,
            'allowed_currencies'=>['CREDITS'],
            'pin_enabled'=>true,
        ]
    );
    $marketListing=$market->list('CcOne','warehouse',0,'CREDITS',100,7);
    $check($marketListing['fee_percent']===10&&$marketListing['seller_payout']===90,'Market applies 10% fee.');
    $check($codec->decode(substr($warehouse->read('CcOne')['binary'],0,10))===null,'Seller warehouse slot is emptied upon listing.');
    $reject(static function()use($market,$marketListing){$market->buy('market-self-buy','CcOne',$marketListing['id']);},'Seller cannot purchase own listing.');
    $marketReceipt=$market->buy('market-buy-live-1','CcTwo',$marketListing['id']);
    $check($marketReceipt['status']==='COMPLETED'&&$marketReceipt['delivered_slot']===0,'Purchase completes and delivers item into buyer warehouse.');
    $check($currencies->balance('CREDITS','CcTwo')===900&&$currencies->balance('CREDITS','CcOne')===980,'Currencies atomically debited and credited with fee withheld.');
    $buyerItem=$codec->decode(substr($warehouse->read('CcTwo')['binary'],0,10));
    $check(is_array($buyerItem)&&(string)$buyerItem['serial']===(string)$reward['serial'],'Delivered item in buyer warehouse preserves exact serial.');

    $cancelListing=$market->list('CcTwo','warehouse',0,'CREDITS',50,7);
    $check($codec->decode(substr($warehouse->read('CcTwo')['binary'],0,10))===null,'Warehouse slot emptied for cancel test.');
    $market->cancel('CcTwo',$cancelListing['id'],'FixtureAdmin','127.0.0.1');
    $restoredToCcTwo=$codec->decode(substr($warehouse->read('CcTwo')['binary'],0,10));
    $check(is_array($restoredToCcTwo)&&(string)$restoredToCcTwo['serial']===(string)$reward['serial'],'Cancelled listing restores item back to seller warehouse.');

    $phase='native metadata preservation';$check(hash_equals($before,$signature($database,$schema)),'Native table/procedure/column metadata remains unchanged outside the fixture schema.');
} catch (Throwable $error) { $failure=$error; }
finally {
    if ($database instanceof SqlConnectionInterface&&$schemaCreated) {
        try {
            if (!preg_match('/^zmtest_[a-f0-9]{16}$/D',$schema)) throw new RuntimeException('Unsafe cleanup schema.');
            if ($database->inTransaction()) throw new RuntimeException('The fixture left an active transaction.');
            $current=$database->fetchOne('SELECT schema_id FROM sys.schemas WHERE name=:schema',['schema'=>$schema]);
            if ($schemaId===null) $schemaId=(int)($current['schema_id']??0);
            if ((int)($current['schema_id']??0)!==$schemaId) throw new RuntimeException('The fixture schema identity changed.');
            $tables=['ZendaWeb_market_listings','ZendaWeb_recipe_components','ZendaWeb_delivery_queue','ZendaWeb_item_catalog','ZendaWeb_item_locks','ZendaWeb_recipes','ZendaWeb_transactions','ZendaWeb_currencies','ZendaWeb_item_catalog_versions','ZendaWeb_core_config','ZendaWeb_audit_logs','ZendaWeb_core_migrations','Character','warehouse','Wallet','MEMB_STAT','MEMB_INFO'];
            $procedures=['WZ_GetItemSerial','WZ_DISCONNECT_MEMB'];$sequences=['SerialSequence'];
            $objects=$database->fetchAll("SELECT name,type FROM sys.objects WHERE schema_id=:schema AND type IN ('U','P','SO')",['schema'=>$schemaId]);
            $allowed=['U'=>$tables,'P'=>$procedures,'SO'=>$sequences];
            foreach ($objects as $object) if (!in_array($object['name'],$allowed[trim($object['type'])]??[],true)) throw new RuntimeException('Unexpected object in the owned fixture schema.');
            foreach ($tables as $table) $database->execute("IF OBJECT_ID(N'".$schema.'.'.$table."',N'U') IS NOT NULL DROP TABLE ".$q.'.['.$table.'];');
            foreach ($procedures as $procedure) $database->execute("IF OBJECT_ID(N'".$schema.'.'.$procedure."',N'P') IS NOT NULL DROP PROCEDURE ".$q.'.['.$procedure.'];');
            foreach ($sequences as $sequence) $database->execute("IF OBJECT_ID(N'".$schema.'.'.$sequence."',N'SO') IS NOT NULL DROP SEQUENCE ".$q.'.['.$sequence.'];');
            $database->execute('DROP SCHEMA '.$q);
            $check(!$database->fetchOne('SELECT schema_id FROM sys.schemas WHERE name=:schema',['schema'=>$schema]),'The exact owned integration schema is removed.');
            if ($before!==null) $check(hash_equals($before,$signature($database,$schema)),'Native metadata also remains unchanged after cleanup.');
        } catch (Throwable $error) { $cleanupFailure=$error; }
    }
}
if ($cleanupFailure!==null) { fwrite(STDERR,'FAIL: owned fixture cleanup needs review for '.$schema.".\n");exit(1); }
if ($failure!==null) { fwrite(STDERR,'FAIL: Commerce integration during '.$phase.' ('.get_class($failure).'): '.$failure->getMessage()."\n".$failure->getTraceAsString()."\n");exit(1); }
echo 'PASS: '.$checks." isolated MSSQL checks; owned schema removed; native metadata preserved.\n";
