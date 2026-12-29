<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
date_default_timezone_set('UTC');
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';
$mode=$argv[1]??'xteam';if(!in_array($mode,['xteam','igcn','custom','spk','igcn-s21','mudevs-s21'],true))throw new RuntimeException('Unknown fixture adapter.');
require $root.'/includes/config/'.$mode.'.tables.php';require $root.'/dev/fixtures/service-database.php';
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Character\Market;
use WebEngine\Backend\Account\GiftCodes;
$checks=0;
function gmCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);++$checks;}
function gmReject(ServiceDatabaseFixture $db,callable $operation,string $label):void{$before=unserialize(serialize($db->data));try{$operation();}catch(Throwable $error){gmCheck(($error instanceof DomainException||($error instanceof RuntimeException&&strpos($error->getMessage(),'Unhandled')!==0))&&$db->data===$before&&!$db->active,$label.' leaves all records unchanged ('.get_class($error).': '.$error->getMessage().')');return;}throw new RuntimeException('FAIL: '.$label.' was accepted');}
function gmWallet(ServiceDatabaseFixture $db):CreditCurrencies{return new CreditCurrencies($db,['SQL_DB_NAME'=>'FixtureGame','SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'FixtureAccounts']);}
function gmGifts(ServiceDatabaseFixture $db,array $config=[],?callable $clock=null):GiftCodes{return new GiftCodes($db,gmWallet($db),array_replace(['active'=>true],$config),['vip_database'=>'MuOnline','vip_table'=>'Vip','vip_id_col'=>'Account','vip_level_col'=>'Tier','vip_expire_col'=>'Until','vip_user_id'=>'username'],$clock??static function():DateTimeImmutable{return new DateTimeImmutable('2030-06-01 12:00:00');});}
function gmMarket(ServiceDatabaseFixture $db,array $change=[]):Market{return new Market($db,gmWallet($db),array_replace(['active'=>1,'credit_config'=>'credit:1','comission'=>1,'comission_porc'=>5,'precio_min'=>100,'precio_level'=>300,'precio_reset'=>1,'precio_mreset'=>0],$change));}
function gmRequest():string{return bin2hex(random_bytes(24));}
function backend(){return new class{public function config(){return $this;}public function json($name,$default=[]){return [];}};}
function gmCode(ServiceDatabaseFixture $db,int $limit=10,array $rewards=[]):string{return gmGifts($db)->create('Seller',['title'=>'Starter gift','max_uses'=>$limit],$rewards?:[['type'=>'currency','reference'=>'credit:1','amount'=>'25']]);}
function gmBalance(ServiceDatabaseFixture $db,string $owner):int{foreach($db->data['Wallet'] as $row)if($row['Owner']===$owner)return (int)$row['Balance'];throw new RuntimeException('Fixture balance missing');}

$db=new ServiceDatabaseFixture();$gifts=gmGifts($db);$code=gmCode($db,2);
gmCheck(strlen($code)===32&&ctype_xdigit($code),'Generated code has 128 bits of random material');
gmCheck(strpos(json_encode($db->data,JSON_INVALID_UTF8_SUBSTITUTE),$code)===false&&$db->data['ZendaWeb_GIFT_CODES_V2'][0]['code_hash']===hash('sha256',$code),'Only a code hash is stored');
gmCheck($gifts->redeem('Seller',strtolower($code),null,gmRequest())==='Starter gift'&&gmBalance($db,'Seller')===125,'Case-insensitive redemption credits configured currency');
gmReject($db,static function()use($gifts,$code){$gifts->redeem('Seller',$code,null,gmRequest());},'Repeat account redemption');
$gifts->redeem('Buyer',$code,null,gmRequest());gmCheck($db->data['ZendaWeb_GIFT_CODES_V2'][0]['used_count']===2&&count($db->data['ZendaWeb_GIFT_REDEMPTIONS_V2'])===2,'Global cap records both distinct redemptions');
gmReject($db,static function()use($gifts,$code){$gifts->redeem('Other',$code,null,gmRequest());},'Exhausted global cap');
gmCheck(count($gifts->history('Buyer'))===1&&count($gifts->codeHistory(1))===2,'Account and administrator redemption history');
foreach(['blocked','expired','future','disabled','foreign-character','duplicate-character','invalid-request','unknown-code','invalid-code','overflow','write-failure','silent-ledger','commit-failure','lost-transaction'] as $scenario){
    $db=new ServiceDatabaseFixture();$code=gmCode($db);$character=null;$request=gmRequest();
    switch($scenario){
      case 'blocked':$db->data[_TBL_MI_][0][_CLMN_BLOCCODE_]=1;break;
      case 'expired':$db->data['ZendaWeb_GIFT_CODES_V2'][0]['expires_at']='2000-01-01 00:00:00';break;
      case 'future':$db->data['ZendaWeb_GIFT_CODES_V2'][0]['starts_at']='2099-01-01 00:00:00';break;
      case 'disabled':$db->data['ZendaWeb_GIFT_CODES_V2'][0]['enabled']=0;break;
      case 'foreign-character':$db->data[_TBL_CHR_][0][_CLMN_CHR_ACCID_]='Buyer';$character='Hero';break;
      case 'duplicate-character':$db->data[_TBL_CHR_][]=$db->data[_TBL_CHR_][0];$character='Hero';break;
      case 'invalid-request':$request='forged';break;
      case 'unknown-code':$code='UNKNOWN-CODE-1234';break;
      case 'invalid-code':$code=['invalid'];break;
      case 'overflow':$db->data['Wallet'][0]['Balance']=2147483640;break;
      case 'write-failure':$db->failWrite=' SET used_count=';break;
      case 'silent-ledger':$db->ignoreWrite='[ZendaWeb_GIFT_REDEMPTIONS_V2]';break;
      case 'commit-failure':$db->failCommit=true;break;
      case 'lost-transaction':$db->lostTransaction=true;break;
    }
    $gifts=gmGifts($db);gmReject($db,static function()use($gifts,$code,$character,$request){$gifts->redeem('Seller',$code,$character,$request);},'Gift '.$scenario);
}
foreach(['online','missing-status','offline-attack'] as $scenario){
    $db=new ServiceDatabaseFixture();$code=gmCode($db);$gifts=gmGifts($db);
    if($scenario==='online')$db->data[_TBL_MS_][0][_CLMN_CONNSTAT_]=1;
    if($scenario==='missing-status')$db->data[_TBL_MS_]=[];
    if($scenario==='offline-attack'){$db->schema['CustomAttackOffline']=['Name'=>'varchar'];$db->data['CustomAttackOffline']=[['Name'=>'Hero']];}
    $gifts->redeem('Seller',$code,null,gmRequest());
    gmCheck(gmBalance($db,'Seller')===125&&count($db->data['ZendaWeb_GIFT_REDEMPTIONS_V2'])===1,'Account currency allowing online delivery redeems with '.$scenario);
}
foreach(['zen','character-currency','checked-currency','vip'] as $type){
    foreach(['online','missing-status','offline-attack'] as $scenario){
        $db=new ServiceDatabaseFixture();
        if($type==='checked-currency')$db->data['ZendaWeb_CREDITS_CONFIG'][0]['config_checkonline']=1;
        $reward=$type==='zen'?['type'=>'zen','amount'=>100]:($type==='vip'?['type'=>'vip','level'=>2,'days'=>7]:['type'=>'currency','reference'=>$type==='character-currency'?'credit:2':'credit:1','amount'=>25]);
        $code=gmCode($db,10,[$reward]);$gifts=gmGifts($db);
        if($scenario==='online')$db->data[_TBL_MS_][0][_CLMN_CONNSTAT_]=1;
        if($scenario==='missing-status')$db->data[_TBL_MS_]=[];
        if($scenario==='offline-attack'){$db->schema['CustomAttackOffline']=['Name'=>'varchar'];$db->data['CustomAttackOffline']=[['Name'=>'Hero']];}
        gmReject($db,static function()use($gifts,$code){$gifts->redeem('Seller',$code,'Hero',gmRequest());},$type.' requires disconnection: '.$scenario);
    }
}
foreach([false,true] as $vipOffline){
    $db=new ServiceDatabaseFixture();$gifts=gmGifts($db,['vip_require_offline'=>$vipOffline]);
    $code=gmCode($db,10,[['type'=>'vip','level'=>2,'days'=>7]]);$db->data[_TBL_MS_][0][_CLMN_CONNSTAT_]=1;
    if($vipOffline)gmReject($db,static function()use($gifts,$code){$gifts->redeem('Seller',$code,null,gmRequest());},'VIP disconnection setting enforced');
    else{$gifts->redeem('Seller',$code,null,gmRequest());gmCheck($db->data['Vip'][0]['Tier']===2&&count($db->data['ZendaWeb_GIFT_REDEMPTIONS_V2'])===1,'VIP can be redeemed online when allowed');}
}
$db=new ServiceDatabaseFixture();$code=gmCode($db,10,[['type'=>'currency','reference'=>'credit:1','amount'=>25],['type'=>'zen','amount'=>100],['type'=>'vip','level'=>2,'days'=>7]]);
$gifts=gmGifts($db,['vip_require_offline'=>false]);$db->data[_TBL_MS_][0][_CLMN_CONNSTAT_]=1;
gmReject($db,static function()use($gifts,$code){$gifts->redeem('Seller',$code,'Hero',gmRequest());},'Online VIP permission does not bypass Zen guards or partially deliver mixed gifts');
$db=new ServiceDatabaseFixture();$code=gmCode($db,10,[['type'=>'currency','reference'=>'credit:2','amount'=>10],['type'=>'zen','amount'=>100],['type'=>'vip','level'=>2,'days'=>7]]);$gifts=gmGifts($db);
gmReject($db,static function()use($gifts,$code){$gifts->redeem('Seller',$code,null,gmRequest());},'Missing character for character rewards');
$gifts->redeem('Seller',$code,'Hero',gmRequest());gmCheck(gmBalance($db,'Hero')===60&&(int)$db->data[_TBL_CHR_][0][_CLMN_CHR_ZEN_]===600&&$db->data['Vip'][0]['Tier']===2,'Mixed character currency, Zen and VIP gift');
$until=$db->data['Vip'][0]['Until'];$code=gmCode($db,10,[['type'=>'vip','level'=>2,'days'=>7]]);$gifts->redeem('Seller',$code,null,gmRequest());gmCheck(strtotime($db->data['Vip'][0]['Until'])-strtotime($until)===7*86400,'Same-tier VIP adds to current expiry');
$code=gmCode($db,10,[['type'=>'vip','level'=>1,'days'=>7]]);gmReject($db,static function()use($gifts,$code){$gifts->redeem('Seller',$code,null,gmRequest());},'Active VIP tier mismatch');
foreach(['15'=>'2031-01-01 23:59:00','45'=>'2031-01-02 00:00:00'] as $seconds=>$expected){
    $db=new ServiceDatabaseFixture();$db->schema['Vip']['Until']='smalldatetime';
    $code=gmCode($db,10,[['type'=>'currency','reference'=>'credit:1','amount'=>25],['type'=>'vip','level'=>2,'days'=>1]]);
    $gifts=gmGifts($db,[],static function()use($seconds):DateTimeImmutable{return new DateTimeImmutable('2030-12-31 23:59:'.$seconds);});
    $gifts->redeem('Seller',$code,null,gmRequest());
    gmCheck($db->data['Vip'][0]['Until']===$expected&&gmBalance($db,'Seller')===125&&count($db->data['ZendaWeb_GIFT_REDEMPTIONS_V2'])===1&&$db->data['ZendaWeb_GIFT_CODES_V2'][0]['used_count']===1,'Minute-precision VIP rounding '.$seconds.' commits mixed gifts across date/year rollover');
    gmReject($db,static function()use($gifts,$code){$gifts->redeem('Seller',$code,null,gmRequest());},'Rounded VIP gift still rejects duplicate redemption');
}
$db=new ServiceDatabaseFixture();$db->schema['Vip']['Until']='smalldatetime';$gifts=gmGifts($db);
$code=gmCode($db,10,[['type'=>'vip','level'=>2,'days'=>7]]);$gifts->redeem('Seller',$code,null,gmRequest());
gmCheck(substr($db->data['Vip'][0]['Until'],-2)==='00'&&count($db->data['ZendaWeb_GIFT_REDEMPTIONS_V2'])===1,'New minute-precision VIP membership commits its redemption');
foreach(['silent-expiry','silent-insert'] as $scenario){
    $db=new ServiceDatabaseFixture();$db->schema['Vip']['Until']='smalldatetime';
    if($scenario==='silent-expiry')$db->data['Vip']=[['Account'=>'Seller','Tier'=>2,'Until'=>'2030-12-31 23:59:00']];
    $code=gmCode($db,10,[['type'=>'currency','reference'=>'credit:1','amount'=>25],['type'=>'vip','level'=>2,'days'=>1]]);$gifts=gmGifts($db);
    $db->ignoreWrite=$scenario==='silent-expiry'?'UPDATE [FixtureGame].[dbo].[Vip]':'INSERT INTO [FixtureGame].[dbo].[Vip]';
    gmReject($db,static function()use($gifts,$code){$gifts->redeem('Seller',$code,null,gmRequest());},'VIP storage verification still rejects '.$scenario.' and rolls back every reward');
}
foreach([
    [['type'=>'zen','amount'=>100]],
    [['type'=>'currency','reference'=>'credit:1','amount'=>25],['type'=>'zen','amount'=>100]],
    [['type'=>'currency','reference'=>'credit:2','amount'=>10]]
] as $rewards){
    $db=new ServiceDatabaseFixture();$code=gmCode($db,10,$rewards);$gifts=gmGifts($db);$before=$db->data;
    try{$gifts->redeem('Seller',$code,null,gmRequest());throw new RuntimeException('Missing character was accepted.');}
    catch(WebEngine\Backend\Account\GiftCharacterRequiredException $error){gmCheck($db->data===$before&&!$db->active,'Character selection prompt preserves all rewards, usage and redemption records');}
    $gifts->redeem('Seller',$code,'Hero',gmRequest());
    gmCheck($db->data['ZendaWeb_GIFT_CODES_V2'][0]['used_count']===1&&count($db->data['ZendaWeb_GIFT_REDEMPTIONS_V2'])===1,'Gift remains redeemable after selecting the recipient');
}
foreach([[],[['type'=>'currency','reference'=>'credit:999','amount'=>1]],[['type'=>'currency','reference'=>'credit:1','amount'=>0]],[['type'=>'zen','amount'=>-1]],[['type'=>'vip','level'=>1,'days'=>0]],[['type'=>'unknown','amount'=>1]]] as $rewards){$db=new ServiceDatabaseFixture();$gifts=gmGifts($db);gmReject($db,static function()use($gifts,$rewards){$gifts->create('Seller',['title'=>'Bad','max_uses'=>1],$rewards);},'Invalid gift definition');}

foreach(['unused','redeemed','write-failure','silent-code','silent-history','commit-failure','missing'] as $scenario){
    $db=new ServiceDatabaseFixture();$gifts=gmGifts($db);$code=gmCode($db);$otherCode=gmCode($db);
    if($scenario!=='unused')$gifts->redeem('Seller',$code,null,gmRequest());
    $balances=$db->data['Wallet'];
    if($scenario==='write-failure')$db->failWrite='DELETE FROM [FixtureAccounts].[dbo].[ZendaWeb_GIFT_CODES_V2]';
    if($scenario==='silent-code')$db->ignoreWrite='DELETE FROM [FixtureAccounts].[dbo].[ZendaWeb_GIFT_CODES_V2]';
    if($scenario==='silent-history')$db->ignoreWrite='DELETE FROM [FixtureAccounts].[dbo].[ZendaWeb_GIFT_REDEMPTIONS_V2]';
    if($scenario==='commit-failure')$db->failCommit=true;
    if(in_array($scenario,['unused','redeemed'],true)){
        $gifts->delete(1);
        gmCheck(count($db->data['ZendaWeb_GIFT_CODES_V2'])===1&&$db->data['ZendaWeb_GIFT_CODES_V2'][0]['id']===2&&!$db->data['ZendaWeb_GIFT_REDEMPTIONS_V2'],'Deleting '.$scenario.' gift removes only its code and associated history');
        gmCheck($db->data['Wallet']===$balances&&!$db->active,'Deleting a gift preserves delivered rewards');
    }else gmReject($db,static function()use($gifts,$scenario){$gifts->delete($scenario==='missing'?999:1);},'Gift deletion '.$scenario);
}

$db=new ServiceDatabaseFixture();$market=gmMarket($db);$request=gmRequest();$id=$market->listCharacter('Seller','Hero','101',$request);
gmCheck($db->data[_TBL_CHR_][0]['CtlCode']===1&&$db->data['ZendaWeb_CHARACTER_MARKET_V2'][0]['seller_amount']===96,'Listing reserves character and uses integer commission rounding');
gmCheck(count($market->browse('Buyer')['rows'])===1&&$market->selected('Seller','Hero')['id']===$id,'Mapped browsing and selected listing');
$browseCharacter=$market->browse('Buyer')['rows'][0];
foreach(['Strength'=>1234,'Dexterity'=>2345,'Vitality'=>3456,'Energy'=>4567,'Leadership'=>5678,'Money'=>500] as $stat=>$expected)gmCheck($browseCharacter[$stat]===$expected,'Market reads native mapped '.$stat.' for '.$mode);
gmReject($db,static function()use($market,$request){$market->listCharacter('Seller','Hero','101',$request);},'Duplicate listing');
gmReject($db,static function()use($market,$id){$market->buy('Seller',$id,true);},'Self purchase');
gmReject($db,static function()use($market,$id){$market->buy('Buyer',$id,false);},'Purchase without confirmation');
$changed=gmMarket($db,['credit_config'=>'credit:2','comission_porc'=>99]);$changed->buy('Buyer',$id,true);
gmCheck(gmBalance($db,'Buyer')===899&&gmBalance($db,'Seller')===196,'Purchase uses saved account currency and commission');
gmCheck($db->data[_TBL_CHR_][0][_CLMN_CHR_ACCID_]==='Buyer'&&$db->data[_TBL_CHR_][0]['CtlCode']===0&&$db->data[_TBL_AC_][0]['GameID20']===null&&$db->data[_TBL_AC_][1]['GameID20']==='Hero','Ownership, reservation and actual slot 20 transfer together');
gmCheck($db->data[_TBL_AC_][0][_CLMN_GAMEIDC_]===null&&$db->data[_TBL_AC_][1][_CLMN_GAMEIDC_]==='OtherHero','Seller selection clears while buyer selection is preserved');
if(defined('_CLMN_CHR_CHARIDX_'))gmCheck($db->data[_TBL_AC_][1]['CharacterIndex_20']==='9223372036854770000'&&$db->data[_TBL_AC_][0]['CharacterIndex_20']===-1,'S21 bigint character indices transfer without integer conversion and clear using the native sentinel');
gmCheck($db->data[_TBL_CHR_][0][_CLMN_CHR_CLASS_]===0&&$db->data[_TBL_CHR_][0][_CLMN_CHR_LVL_]===400&&$db->data[_TBL_CHR_][0][_CLMN_CHR_ZEN_]===500,'Transferred character retains class, progression and Zen');
gmCheck($db->data[_TBL_CHR_][0]['Inventory']===str_repeat(chr(255),1216)&&$db->data[_TBL_CHR_][0]['MagicList']==='SYNTHETIC-SKILLS'&&$db->data[_TBL_CHR_][0]['Quest']==='SYNTHETIC-QUESTS','Items, learned skills and quests survive a market transfer');
gmReject($db,static function()use($market,$id){$market->buy('Other',$id,true);},'Sold listing replay');
gmCheck(count($market->purchases('Buyer'))===1&&$market->owned('Seller')[0]['state']==='sold','Buyer and seller market histories');
foreach(['buyer-online','seller-online','offline-store','guild','missing-slot','full-buyer','index-mismatch','blocked','ownership','insufficient','seller-overflow','slot-failure','silent-slot','complete-failure','silent-complete','commit-failure','lost-transaction'] as $scenario){
    $db=new ServiceDatabaseFixture();$id=gmMarket($db)->listCharacter('Seller','Hero','100',gmRequest());
    switch($scenario){
      case 'buyer-online':$db->data[_TBL_MS_][1][_CLMN_CONNSTAT_]=1;break;
      case 'seller-online':$db->data[_TBL_MS_][0][_CLMN_CONNSTAT_]=1;break;
      case 'offline-store':$db->schema['CustomStoreOffline']=['Name'=>'varchar'];$db->data['CustomStoreOffline']=[['Name'=>'Hero']];break;
      case 'guild':$db->data[_TBL_GUILDMEMB_][]=[_CLMN_GUILDMEMB_CHAR_=>'Hero'];break;
      case 'missing-slot':$db->data[_TBL_AC_][0]['GameID20']=null;break;
      case 'full-buyer':$db->data[_TBL_AC_][1]['GameID20']='Full';break;
      case 'index-mismatch':if(defined('_CLMN_CHR_CHARIDX_'))$db->data[_TBL_AC_][0]['CharacterIndex_20']='99';else $db->data[_TBL_AC_][0]['GameID20']='Mismatch';break;
      case 'blocked':$db->data[_TBL_CHR_][0]['CtlCode']=32;break;
      case 'ownership':$db->data[_TBL_CHR_][0][_CLMN_CHR_ACCID_]='Other';break;
      case 'insufficient':$db->data['Wallet'][1]['Balance']=50;break;
      case 'seller-overflow':$db->data['Wallet'][0]['Balance']=2147483640;break;
      case 'slot-failure':$db->failWrite='[AccountCharacter] SET';break;
      case 'silent-slot':$db->ignoreWrite='[AccountCharacter] SET';break;
      case 'complete-failure':$db->failWrite=' SET state=';break;
      case 'silent-complete':$db->ignoreWrite=' SET state=';break;
      case 'commit-failure':$db->failCommit=true;break;
      case 'lost-transaction':$db->lostTransaction=true;break;
    }
    $market=gmMarket($db);gmReject($db,static function()use($market,$id){$market->buy('Buyer',$id,true);},'Market '.$scenario);
}
$db=new ServiceDatabaseFixture();$market=gmMarket($db);$id=$market->listCharacter('Seller','Hero',100,gmRequest());
gmReject($db,static function()use($market,$id){$market->cancel('Buyer',$id);},'Forged cancellation');$market->cancel('Seller',$id);
gmCheck($db->data[_TBL_CHR_][0]['CtlCode']===0&&gmBalance($db,'Seller')===100&&$market->owned('Seller')[0]['state']==='cancelled','Withdrawal unlocks without charging or paying');
gmReject($db,static function()use($market,$id){$market->cancel('Seller',$id);},'Withdrawal replay');
// Real S21 variants can expose native indexes even without an explicit mapping.
$db=new ServiceDatabaseFixture();
if(!defined('_CLMN_CHR_CHARIDX_')){
    $db->schema[_TBL_CHR_]['CharacterIndex']='bigint';
    $db->data[_TBL_CHR_][0]['CharacterIndex']='9223372036854770000';
    foreach($db->data[_TBL_AC_] as $i=>&$row){$row['CharacterIndex_1']=$i===1?'42':0;$row['CharacterIndex_20']=$i===0?'9223372036854770000':0;$row['AccountIndex']='922337203685400000'.($i+1);}unset($row);
    $db->schema[_TBL_AC_]+=['CharacterIndex_1'=>'bigint','CharacterIndex_20'=>'bigint','AccountIndex'=>'bigint'];
}
$db->schema[_TBL_CHR_]['AccountIndex']='bigint';$db->data[_TBL_CHR_][0]['AccountIndex']='9223372036854000001';
$market=gmMarket($db);$id=$market->listCharacter('Seller','Hero',100,gmRequest());$market->buy('Buyer',$id,true);
gmCheck($db->data[_TBL_AC_][1]['CharacterIndex_20']==='9223372036854770000'&&$db->data[_TBL_CHR_][0]['AccountIndex']==='9223372036854000002','Native S21 indexes are transferred from schema metadata as well as explicit mappings');
foreach(['missing-index','zero-index','oversized-index','occupied-index','missing-index-slot','bad-account-index'] as $scenario){
    $db=new ServiceDatabaseFixture();
    if(!defined('_CLMN_CHR_CHARIDX_'))continue;
    if($scenario==='bad-account-index'){$db->schema[_TBL_CHR_]['AccountIndex']='bigint';$db->data[_TBL_CHR_][0]['AccountIndex']='9223372036854000001';}
    $market=gmMarket($db);
    if($scenario==='missing-index')$db->data[_TBL_CHR_][0][_CLMN_CHR_CHARIDX_]=null;
    if($scenario==='zero-index')$db->data[_TBL_CHR_][0][_CLMN_CHR_CHARIDX_]='0';
    if($scenario==='oversized-index')$db->data[_TBL_CHR_][0][_CLMN_CHR_CHARIDX_]='9223372036854775808';
    if(in_array($scenario,['missing-index','zero-index','oversized-index'],true)){gmReject($db,static function()use($market){$market->listCharacter('Seller','Hero',100,gmRequest());},'S21 listing '.$scenario);continue;}
    $id=$market->listCharacter('Seller','Hero',100,gmRequest());
    if($scenario==='occupied-index')$db->data[_TBL_AC_][1]['CharacterIndex_20']='44';
    if($scenario==='missing-index-slot'){unset($db->schema[_TBL_AC_]['CharacterIndex_20']);$market=gmMarket($db);}
    if($scenario==='bad-account-index')$db->data[_TBL_AC_][1]['AccountIndex']='0';
    gmReject($db,static function()use($market,$id){$market->buy('Buyer',$id,true);},'S21 purchase '.$scenario);
}
foreach(['0','99','-1','1e5',[],"100;DROP TABLE Character"] as $price){$db=new ServiceDatabaseFixture();$market=gmMarket($db);gmReject($db,static function()use($market,$price){$market->listCharacter('Seller','Hero',$price,gmRequest());},'Invalid listing price');}
$db=new ServiceDatabaseFixture();unset($db->data['ZendaWeb_CHARACTER_MARKET_V2']);gmReject($db,static function()use($db){gmMarket($db)->listCharacter('Seller','Hero',100,gmRequest());},'Missing marketplace schema');
$db=new ServiceDatabaseFixture();unset($db->data['ZendaWeb_GIFT_CODES_V2']);gmReject($db,static function()use($db){gmGifts($db)->redeem('Seller','NOT-INSTALLED',null,gmRequest());},'Missing gift schema');
$db=new ServiceDatabaseFixture();$code=gmCode($db);gmMarket($db)->listCharacter('Seller','Hero',100,gmRequest());$wallet=gmWallet($db);
$usage=$wallet->usage('credit:1');gmCheck(in_array('Saved gift code rewards',$usage,true)&&in_array('Saved character market listings',$usage,true),'Saved gifts and listings protect their currency mapping');
gmReject($db,static function()use($db,$wallet){$db->beginTransaction();try{$wallet->assertDefinitionChangeAllowed(1);}finally{$db->rollBack();}},'Deleting a currency referenced by gifts or listings');
$changed=$db->data['ZendaWeb_CREDITS_CONFIG'][0];$changed['config_credits_col']='OtherBalance';
gmReject($db,static function()use($db,$wallet,$changed){$db->beginTransaction();try{$wallet->assertDefinitionChangeAllowed(1,$changed);}finally{$db->rollBack();}},'Redirecting a currency referenced by gifts or listings');
gmCheck(gmMarket($db,['credit_config'=>'','tabla_moneda'=>'[dbo].[Wallet]','moneda'=>'[Balance]'])->currency()['reference']==='credit:1','Legacy physical currency settings normalize qualified table names');
// Real ODBC describes parameters in this ROW_NUMBER subquery as SQL text.
$db=new ServiceDatabaseFixture();$market=gmMarket($db);$market->listCharacter('Seller','Hero',100,gmRequest());
$listing=$db->data['ZendaWeb_CHARACTER_MARKET_V2'][0];$character=$db->data[_TBL_CHR_][0];
$db->data['ZendaWeb_CHARACTER_MARKET_V2']=[];$db->data[_TBL_CHR_]=[];$db->legacyOdbcParameters=true;
$names=[];for($i=1;$i<=25;$i++)$names[]='Hero'.str_pad((string)$i,2,'0',STR_PAD_LEFT);$names[]='A_B';$names[]='AxB';
foreach($names as $i=>$name){$db->data['ZendaWeb_CHARACTER_MARKET_V2'][]=array_replace($listing,['id'=>$i+1,'character_name'=>$name]);$db->data[_TBL_CHR_][]=array_replace($character,[_CLMN_CHR_NAME_=>$name]);}
$before=serialize($db->data);$first=$market->browse('Buyer');$second=$market->browse('Buyer','',2);$third=$market->browse('Buyer','',3);
gmCheck(array_column($first['rows'],'id')===range(27,16)&&$first['has_more'],'ODBC-compatible first page returns twelve newest listings and indicates more');
gmCheck(array_column($second['rows'],'id')===range(15,4)&&$second['has_more'],'Market second page advances without overlap');
gmCheck(array_column($third['rows'],'id')===[3,2,1]&&!$third['has_more'],'Final market page returns remaining listings');
gmCheck(array_column($market->browse('Buyer','A_')['rows'],'character_name')===['A_B'],'Underscore search is literal and does not match another character');
$market->browse('Buyer','__________');$queries=$db->queries;$last=end($queries);
gmCheck(strlen($last[1][1])===21&&$last[1]===['listed',str_repeat('!_',10).'%'],'Bound search supports the longest escaped character prefix');
gmCheck($market->browse('Buyer','',0)['page']===1&&$market->browse('Buyer','',10001)['page']===10000,'Pagination clamps integer bounds before SQL construction');
gmReject($db,static function()use($market){$market->browse('Buyer',"';DROP");},'Invalid market search');
gmCheck(serialize($db->data)===$before,'Market browsing never changes fixture records');

echo 'PASS: '.$checks.' '.$mode.' gift delivery and market atomicity checks. In-memory connections only.'.PHP_EOL;
