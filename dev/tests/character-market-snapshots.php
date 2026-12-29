<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';require $root.'/includes/config/xteam.tables.php';require $root.'/dev/fixtures/service-database.php';
use WebEngine\Backend\Character\Market;
use WebEngine\Backend\Commerce\CreditCurrencies;
$checks=0;
foreach(['unchanged','changed','changed-stats','missing-snapshot','corrupt-hash','cancel-legacy','commit-failure'] as $scenario){
    $db=new ServiceDatabaseFixture();$market=new Market($db,new CreditCurrencies($db,['SQL_DB_NAME'=>'FixtureGame']),['active'=>1,'credit_config'=>'credit:1','precio_min'=>1]);
    $id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));
    $listing=&$db->data['ZendaWeb_CHARACTER_MARKET_V2'][0];
    if(strlen($listing['inventory_sha256'])!==64||empty($listing['snapshot_metadata']))throw new RuntimeException('Snapshot was not persisted.');
    if($scenario==='changed')$db->data[_TBL_CHR_][0]['Inventory'][0]=chr(1);
    if($scenario==='changed-stats')$db->data[_TBL_CHR_][0][_CLMN_CHR_STAT_STR_]++;
    if(in_array($scenario,['missing-snapshot','cancel-legacy'],true))$listing['inventory_snapshot']=null;
    if($scenario==='corrupt-hash')$listing['inventory_sha256']=str_repeat('0',64);
    if($scenario==='commit-failure')$db->failCommit=true;
    $before=serialize($db->data);$rejected=false;
    try{if($scenario==='cancel-legacy')$market->cancel('Seller',$id);else $market->buy('Buyer',$id,true);}catch(DomainException|RuntimeException $error){$rejected=true;}
    $mustReject=!in_array($scenario,['unchanged','cancel-legacy'],true);
    if($rejected!==$mustReject)throw new RuntimeException('Unexpected outcome: '.$scenario);
    if($mustReject&&serialize($db->data)!==$before)throw new RuntimeException('Partial transaction: '.$scenario);
    if($db->inTransaction())throw new RuntimeException('Open transaction: '.$scenario);
    if($scenario==='unchanged'&&$db->data[_TBL_CHR_][0][_CLMN_CHR_ACCID_]!=='Buyer')throw new RuntimeException('Ownership was not transferred.');
    ++$checks;
}
foreach(['malformed-inventory','unknown-format','silent-listing'] as $scenario){
    $db=new ServiceDatabaseFixture();
    $market=new Market($db,new CreditCurrencies($db,['SQL_DB_NAME'=>'FixtureGame']),['active'=>1,'credit_config'=>'credit:1','precio_min'=>1]);
    if($scenario==='malformed-inventory')$db->data[_TBL_CHR_][0]['Inventory']='bad';
    if($scenario==='unknown-format')\WebEngine\Backend\Database\Universal\CapabilityRegistry::setActive(null);
    if($scenario==='silent-listing')$db->ignoreWrite='INSERT INTO';
    $before=serialize($db->data);$rejected=false;
    try{$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));}catch(DomainException|RuntimeException $error){$rejected=true;}
    if(!$rejected||serialize($db->data)!==$before||$db->inTransaction())throw new RuntimeException('Listing safety failed: '.$scenario);
    ++$checks;
}
// Reproduce a missing/incomplete discovery cache using the real configured format provider.
foreach(['missing-cache','incomplete-cache','invalid-configured-layout'] as $scenario){
    $db=new ServiceDatabaseFixture();
    \WebEngine\Backend\Database\Universal\CapabilityRegistry::setActive($scenario==='missing-cache'?null:new \WebEngine\Backend\Database\Universal\CapabilityRegistry(['item_format'=>['codec'=>'muemu-16']]));
    $settings=\ZendaMod\CommerceCore\Adapters\Presets::defaults('muemu');
    $settings['mappings']['character']['slots']=76;$settings['mappings']['character']['height']=8;
    if($scenario==='invalid-configured-layout')unset($settings['mappings']['character']['offset']);
    // Commerce never works by itself: the character market is configured by
    // the activated universal draft, so its proof runs against that authority
    // and not against the profile preset it was written from.
    require_once dirname(__DIR__, 2).'/dev/tests/Support/DraftCommerce.php';
    if($scenario==='invalid-configured-layout'){
        // A contract without the character offset is incomplete, so the draft
        // refuses it before the market is ever composed. The failure is a
        // deployment state, and it is reported as one.
        $refused='';
        try{\DraftCommerce::activate($settings,['SQL_DB_NAME'=>'MuOnline','SQL_USE_2_DB'=>false]);}
        catch(DomainException $error){$refused=$error->getMessage();}
        if($refused===''||strpos($refused,'character.offset')===false)throw new RuntimeException('Invalid configured geometry was not refused by the draft.');
        ++$checks;
        continue;
    }
    $settings=\DraftCommerce::activate($settings,['SQL_DB_NAME'=>'MuOnline','SQL_USE_2_DB'=>false])['settings'];
    $market=new Market($db,new CreditCurrencies($db,['SQL_DB_NAME'=>'FixtureGame']),['active'=>1,'credit_config'=>'credit:1','precio_min'=>1],[],static function()use($settings):array{return \WebEngine\Backend\Character\Armory::commerceMetadata($settings);});
    $before=serialize($db->data);$rejected=false;
    try{$id=$market->listCharacter('Seller','Hero',100,bin2hex(random_bytes(24)));}catch(DomainException $error){$rejected=true;}
    if($scenario==='invalid-configured-layout'){
        if(!$rejected||serialize($db->data)!==$before)throw new RuntimeException('Invalid configured geometry was not rolled back.');
    }else{
        if($rejected)throw new RuntimeException('Configured layout depended on discovery cache: '.$scenario);
        $market->buy('Buyer',$id,true);
        if($db->data[_TBL_CHR_][0][_CLMN_CHR_ACCID_]!=='Buyer')throw new RuntimeException('Configured snapshot purchase failed.');
    }
    if($db->inTransaction())throw new RuntimeException('Configured layout left an open transaction.');
    ++$checks;
}
echo 'PASS: '.$checks.' transactional snapshot scenarios. In-memory database only.'.PHP_EOL;