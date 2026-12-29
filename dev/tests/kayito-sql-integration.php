<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Explicit test-database integration, separate from every offline runner. No DDL. */
$usage="Usage: php dev/tests/kayito-sql-integration.php --run --database MuOnline97k\nRequires process-local KAYITO_SQL_HOST, KAYITO_SQL_USER and KAYITO_SQL_PASSWORD.\nUses only uniquely owned synthetic accounts; native schemas remain unchanged.\n";
if(array_slice($argv,1)!==['--run','--database','MuOnline97k']){echo $usage;exit(count($argv)>1?1:0);}
$root=dirname(__DIR__,2);
require $root.'/includes/backend/autoload.php';
require $root.'/includes/config/kayito97k.tables.php';
$webengine=[];require $root.'/includes/config/compatibility.php';$adapter=$webengine['file_compatibility']['kayito97k'];
require $root.'/includes/classes/class.database.php';
require $root.'/includes/classes/class.validator.php';
require $root.'/includes/classes/class.common.php';
require $root.'/includes/classes/class.characterpanel.php';
require $root.'/includes/classes/class.guilds.php';
use WebEngine\Backend\Account\GiftCodes;
use WebEngine\Backend\Character\Market;
use WebEngine\Backend\Commerce\CreditCurrencies;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\ConnectionProvider;
use WebEngine\Backend\Game\KayitoAccountIdentity;
use WebEngine\Backend\Game\PasswordCodec;
use WebEngine\Backend\Game\ReadService;

// Legacy validation reads only these memory settings. No installed config/loader is included.
$fixtureSettings=['server_files'=>'kayito97k','username_min_len'=>4,'username_max_len'=>10,'password_min_len'=>4,'password_max_len'=>10,'SQL_ENABLE_MD5'=>false,'SQL_PASSWORD_ENCRYPTION'=>'none','SQL_SHA256_SALT'=>'','error_reporting'=>false,'SQL_USE_2_DB'=>false,'SQL_DB_NAME'=>'MuOnline97k'];
function config($key,$return=false){return $GLOBALS['fixtureSettings'][$key]??null;}
function check_value($value){return is_scalar($value)&&trim((string)$value)!=='';}
final class KayitoSqlCommon extends common
{
    public function __construct(dB $database){$this->muonline=$database;$this->memuonline=$database;$this->_serverFiles='kayito97k';$this->_md5Enabled=false;$this->_passwordCodec=PasswordCodec::fromConfig($GLOBALS['fixtureSettings']);}
}
/** Retains only the native last statement handle for sanitized failure diagnostics. */
final class KayitoSqlPdo extends PDO
{
    public ?PDOStatement $lastStatement=null;
    public function prepare($statement,$options=[])
    {
        $this->lastStatement=null;$result=parent::prepare($statement,$options);
        if($result instanceof PDOStatement)$this->lastStatement=$result;
        return $result;
    }
}
function kayitoSqlDiagnostic(Throwable $error,?PDO $pdo):string
{
    $info=null;
    for($cause=$error;$cause!==null;$cause=$cause->getPrevious())if($cause instanceof PDOException&&is_array($cause->errorInfo)){$info=$cause->errorInfo;break;}
    if($info===null&&$pdo instanceof KayitoSqlPdo&&$pdo->lastStatement instanceof PDOStatement)$info=$pdo->lastStatement->errorInfo();
    if(!is_array($info)&&$pdo instanceof PDO)$info=$pdo->errorInfo();
    $state=is_array($info)?($info[0]??'unknown'):'unknown';$code=is_array($info)?($info[1]??null):null;
    $state=is_string($state)&&preg_match('/^[A-Z0-9]{5}$/D',$state)?$state:'unknown';
    $code=(is_int($code)||(is_string($code)&&preg_match('/^-?[0-9]+$/D',$code)))?(string)(int)$code:'unknown';
    return $state.' / driver '.$code;
}
$stage='environment';$checks=0;$pdo=null;$db=null;$owned=false;$temporary=null;$schemaBefore=null;$cleanupOk=true;$failure=null;
$cleanupStage='not-started';$cleanupFailure=null;$recoveryPath=null;
$token=bin2hex(random_bytes(4));$accounts=['K'.$token.'1','K'.$token.'2'];
$characters=['C'.$token.'1','C'.$token.'2','R'.$token.'1','R'.$token.'2'];$title='KayitoTest'.$token;$currencyId=null;
$request=static function():string{return bin2hex(random_bytes(24));};
function kayitoSqlCheck(bool $condition):void{global $checks;if(!$condition)throw new RuntimeException('Integration assertion failed.');++$checks;}
function kayitoSqlQuery(PDO $pdo,string $sql,array $args=[]):array
{
    $statement=$pdo->prepare($sql);
    if(!$statement)throw new RuntimeException('Integration prepare failed.');
    foreach($args as $i=>$arg)$statement->bindValue($i+1,$arg,$arg===null?PDO::PARAM_NULL:(is_int($arg)?PDO::PARAM_INT:PDO::PARAM_STR));
    try{if(!$statement->execute())throw new RuntimeException('Integration execute failed.');return $statement->columnCount()>0?$statement->fetchAll(PDO::FETCH_ASSOC):[];}
    finally{$statement->closeCursor();}
}
function kayitoSqlOne(PDO $pdo,string $sql,array $args=[]):?array{return kayitoSqlQuery($pdo,$sql,$args)[0]??null;}
function kayitoSqlSchema(PDO $pdo):string
{
    $columns=kayitoSqlQuery($pdo,"SELECT s.name AS schema_name,t.name AS table_name,c.column_id,c.name AS column_name,ty.name AS sql_type,c.max_length,c.precision,c.scale,c.is_nullable,c.is_identity,c.is_computed,c.collation_name,d.definition AS default_definition FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.columns c ON c.object_id=t.object_id JOIN sys.types ty ON ty.user_type_id=c.user_type_id LEFT JOIN sys.default_constraints d ON d.object_id=c.default_object_id WHERE t.name NOT LIKE 'WEBENGINE[_]%' ORDER BY s.name,t.name,c.column_id");
    $indexes=kayitoSqlQuery($pdo,"SELECT s.name AS schema_name,t.name AS table_name,i.name AS index_name,i.type,i.is_unique,i.is_primary_key,i.is_unique_constraint,i.is_disabled,i.filter_definition,k.key_ordinal,k.is_included_column,c.name AS column_name FROM sys.tables t JOIN sys.schemas s ON s.schema_id=t.schema_id JOIN sys.indexes i ON i.object_id=t.object_id LEFT JOIN sys.index_columns k ON k.object_id=i.object_id AND k.index_id=i.index_id LEFT JOIN sys.columns c ON c.object_id=k.object_id AND c.column_id=k.column_id WHERE t.name NOT LIKE 'WEBENGINE[_]%' ORDER BY s.name,t.name,i.index_id,k.index_column_id");
    $constraints=kayitoSqlQuery($pdo,"SELECT s.name AS schema_name,t.name AS table_name,o.name AS object_name,o.type,m.definition,cc.definition AS check_definition,cc.is_disabled AS check_disabled,tr.is_disabled AS trigger_disabled FROM sys.objects o JOIN sys.tables t ON t.object_id=o.parent_object_id JOIN sys.schemas s ON s.schema_id=t.schema_id LEFT JOIN sys.sql_modules m ON m.object_id=o.object_id LEFT JOIN sys.check_constraints cc ON cc.object_id=o.object_id LEFT JOIN sys.triggers tr ON tr.object_id=o.object_id WHERE t.name NOT LIKE 'WEBENGINE[_]%' AND o.type IN ('C','F','TR') ORDER BY s.name,t.name,o.name");
    $foreign=kayitoSqlQuery($pdo,"SELECT f.name,p.name AS parent_table,pc.name AS parent_column,r.name AS referenced_table,rc.name AS referenced_column,k.constraint_column_id,f.delete_referential_action,f.update_referential_action,f.is_disabled,f.is_not_trusted FROM sys.foreign_keys f JOIN sys.foreign_key_columns k ON k.constraint_object_id=f.object_id JOIN sys.tables p ON p.object_id=f.parent_object_id JOIN sys.columns pc ON pc.object_id=k.parent_object_id AND pc.column_id=k.parent_column_id JOIN sys.tables r ON r.object_id=f.referenced_object_id JOIN sys.columns rc ON rc.object_id=k.referenced_object_id AND rc.column_id=k.referenced_column_id WHERE p.name NOT LIKE 'WEBENGINE[_]%' ORDER BY p.name,f.name,k.constraint_column_id");
    return hash('sha256',json_encode([$columns,$indexes,$constraints,$foreign],JSON_THROW_ON_ERROR));
}
function kayitoSqlCharacter(PDO $pdo,string $name):?array
{return kayitoSqlOne($pdo,'SELECT Name,AccountID,Class,cLevel,ResetCount,GrandResetCount,LevelUpPoint,Strength,Dexterity,Vitality,Energy,Money,PkLevel,PkCount,PkTime,MapNumber,MapPosX,MapPosY,CtlCode,CONVERT(varchar(max),Inventory,2) AS inventory_hex,CONVERT(varchar(max),MagicList,2) AS skills_hex,CONVERT(varchar(max),Quest,2) AS quest_hex FROM dbo.Character WHERE Name=?',[$name]);}
function kayitoSqlReject(PDO $pdo,callable $operation):void
{try{$operation();}catch(DomainException $error){kayitoSqlCheck(!$pdo->inTransaction());return;}throw new RuntimeException('Expected integration rejection did not occur.');}
try{
    $host=getenv('KAYITO_SQL_HOST');$user=getenv('KAYITO_SQL_USER');$password=getenv('KAYITO_SQL_PASSWORD');
    if(!is_string($host)||!preg_match('/^[A-Za-z0-9_.\\\\,-]{1,200}$/D',$host)||!is_string($user)||$user===''||!is_string($password)||$password==='')throw new RuntimeException('Process-local connection settings are required.');
    $stage='connect';$pdo=new KayitoSqlPdo('odbc:Driver={SQL Server};Server='.$host.';Database=MuOnline97k;',$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);unset($password);
    $db=dB::fromPdo($pdo);$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    // Exercise the normal PDO connection defaults used by production. Cleanup owns its session options.
    $stage='ownership';$database=kayitoSqlOne($pdo,'SELECT DB_NAME() AS database_name');
    kayitoSqlCheck(($database['database_name']??null)==='MuOnline97k');
    $marker=kayitoSqlOne($pdo,'SELECT id,OwnerTag,Format,source_database FROM dbo.ZendaWeb_KAYITO_SETTINGS WHERE id=1');
    kayitoSqlCheck(($marker['OwnerTag']??null)==='webengine-kayito-v1'&&(int)($marker['Format']??0)===1&&($marker['source_database']??null)==='MuOnline97k');
    foreach(['ZendaWeb_KAYITO_ACCOUNT_IDS','ZendaWeb_CREDITS_CONFIG','ZendaWeb_CREDITS_LOGS','ZendaWeb_CHARACTER_ACTIONS','ZendaWeb_CHARACTER_MARKET_V2','ZendaWeb_GIFT_CODES_V2','ZendaWeb_GIFT_REDEMPTIONS_V2','ZendaWeb_GUILD_SETTINGS','ZendaWeb_GUILD_REQUESTS','ZendaWeb_GUILD_CHAT','ZendaWeb_GUILD_AUDIT'] as $table){$row=kayitoSqlOne($pdo,"SELECT OBJECT_ID(?, 'U') AS id",['dbo.'.$table]);kayitoSqlCheck(!empty($row['id']));}
    kayitoSqlCheck(_TBL_MI_==='ZendaWeb_KAYITO_ACCOUNTS'&&!defined('_CLMN_CHR_STAT_CMD_')&&!defined('_TBL_MASTERLVL_'));
    $stage='native-schema-before';$schemaBefore=kayitoSqlSchema($pdo);
    $stage='owned-key-collision-check';
    // Lock exact candidate ranges through staging. Failed staging owns no committed keys.
    if(!$pdo->beginTransaction())throw new RuntimeException('Could not begin owned staging transaction.');
    foreach(['MEMB_INFO'=>'memb___id','MEMB_STAT'=>'memb___id','AccountCharacter'=>'Id','GoldenArcherCoin'=>'AccountID','ZendaWeb_KAYITO_ACCOUNT_IDS'=>'AccountID'] as $table=>$column){$row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.['.$table.'] WITH (UPDLOCK,HOLDLOCK) WHERE ['.$column.'] IN (?,?)',$accounts);kayitoSqlCheck((int)$row['found']===0);}
    foreach(['Character'=>'Name','GuildMember'=>'Name','Guild'=>'G_Master','OptionData'=>'Name','ResetInfo'=>'Name','RankingBloodCastle'=>'Name','RankingDevilSquare'=>'Name'] as $table=>$column){$row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.['.$table.'] WITH (UPDLOCK,HOLDLOCK) WHERE ['.$column.'] IN (?,?,?,?)',$characters);kayitoSqlCheck((int)$row['found']===0);}
    $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.Character WITH (UPDLOCK,HOLDLOCK) WHERE AccountID IN (?,?)',$accounts);kayitoSqlCheck((int)$row['found']===0);
    $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_CREDITS_CONFIG WITH (UPDLOCK,HOLDLOCK) WHERE config_title=?',[$title]);kayitoSqlCheck((int)$row['found']===0);
    $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_CREDITS_LOGS WITH (UPDLOCK,HOLDLOCK) WHERE log_config=?',[$title]);kayitoSqlCheck((int)$row['found']===0);
    foreach(['ZendaWeb_CHARACTER_ACTIONS'=>'AccountID','ZendaWeb_GIFT_CODES_V2'=>'created_by','ZendaWeb_GIFT_REDEMPTIONS_V2'=>'account_id'] as $table=>$column){$row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.['.$table.'] WITH (UPDLOCK,HOLDLOCK) WHERE ['.$column.'] IN (?,?)',$accounts);kayitoSqlCheck((int)$row['found']===0);}
    $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_CHARACTER_MARKET_V2 WITH (UPDLOCK,HOLDLOCK) WHERE seller IN (?,?) OR buyer IN (?,?)',array_merge($accounts,$accounts));kayitoSqlCheck((int)$row['found']===0);
    $stage='stage-owned-records';
    $nativePassword='Ka97Aa1Z';$buyerPassword='Kb97Bb2Y';
    $stage='stage-native-account';
    kayitoSqlQuery($pdo,"INSERT INTO dbo.MEMB_INFO (memb___id,memb__pwd,memb_name,mail_addr,sno__numb,AccountLevel,AccountExpireDate,bloc_code,Bloc_Expire) VALUES (?,?,?,?,?,0,GETDATE(),'0',GETDATE())",[$accounts[0],$nativePassword,$accounts[0],$accounts[0].'@example.test','111111111111111111']);
    $stage='stage-website-account-view';
    kayitoSqlQuery($pdo,'INSERT INTO dbo.ZendaWeb_KAYITO_ACCOUNTS (memb___id,memb__pwd,memb_name,mail_addr,sno__numb,bloc_code) VALUES (?,?,?,?,?,?)',[$accounts[1],$buyerPassword,$accounts[1],$accounts[1].'@example.test','222222222222222222','0']);
    $stage='stage-native-status-slots-wallet';
    foreach($accounts as $i=>$account){
        kayitoSqlQuery($pdo,"INSERT INTO dbo.MEMB_STAT (memb___id,ConnectStat,ServerName,IP,OnlineHours) VALUES (?,0,'fixture','127.0.0.1',0)",[$account]);
        kayitoSqlQuery($pdo,'INSERT INTO dbo.AccountCharacter (Id,GameID1,GameIDC) VALUES (?,?,?)',[$account,$i===0?$characters[0]:null,$i===0?$characters[0]:null]);
        kayitoSqlQuery($pdo,'INSERT INTO dbo.GoldenArcherCoin (AccountID,Renas,Stones) VALUES (?,?,0)',[$account,$i===0?100:1000]);
    }
    $classes=$custom['character_class'];$base=$classes[0]['base_stats'];
    $stage='stage-native-character-binaries';
    foreach(array_slice($characters,0,2) as $name)kayitoSqlQuery($pdo,"INSERT INTO dbo.Character (AccountID,Name,cLevel,LevelUpPoint,Class,Experience,Strength,Dexterity,Vitality,Energy,Inventory,MagicList,Money,MapNumber,MapPosX,MapPosY,PkCount,PkLevel,PkTime,CtlCode,Quest) VALUES (?,?,400,10,0,123,?,?,?,?,CONVERT(varbinary(760),CAST(? AS varchar(1522)),1),CONVERT(varbinary(180),CAST(? AS varchar(362)),1),1000000000,0,125,125,3,6,50,0,CONVERT(varbinary(50),CAST(? AS varchar(102)),1))",[$accounts[0],$name,$base['str'],$base['agi'],$base['vit'],$base['ene'],'0x'.str_repeat('FF',760),'0x'.str_repeat('FF',180),'0x'.str_repeat('FF',50)]);
    kayitoSqlQuery($pdo,'UPDATE dbo.AccountCharacter SET GameID2=? WHERE Id=?',[$characters[1],$accounts[0]]);
    $stage='stage-native-rename-references';
    foreach(['OptionData','ResetInfo','RankingBloodCastle','RankingDevilSquare'] as $table)kayitoSqlQuery($pdo,'INSERT INTO dbo.['.$table.'] (Name) VALUES (?)',[$characters[0]]);
    $stage='stage-owned-currency-definition';$currency=kayitoSqlOne($pdo,'INSERT INTO dbo.ZendaWeb_CREDITS_CONFIG (config_title,config_database,config_table,config_credits_col,config_user_col,config_user_col_id,config_checkonline,config_display) OUTPUT inserted.config_id VALUES (?,?,?,?,?,?,?,?)',[$title,'MuOnline','GoldenArcherCoin','Renas','AccountID','username',0,0]);$currencyId=(int)$currency['config_id'];
    if(!$pdo->commit())throw new RuntimeException('Could not commit owned staged records.');$owned=true;
    $stage='auth-seller-id-not-assigned';$common=new KayitoSqlCommon($db);
    $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_KAYITO_ACCOUNT_IDS WHERE AccountID=?',[$accounts[0]]);kayitoSqlCheck((int)$row['found']===0);
    $stage='auth-wrong-password-case';
    kayitoSqlCheck($common->validateUser(strtolower($accounts[0]),strtolower($nativePassword))===false);
    $stage='auth-wrong-password-no-id-write';
    $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_KAYITO_ACCOUNT_IDS WHERE AccountID=?',[$accounts[0]]);kayitoSqlCheck((int)$row['found']===0);
    $stage='auth-canonical-name-correct-password';kayitoSqlCheck($common->validateUser(strtolower($accounts[0]),$nativePassword)===true);
    $stage='auth-retrieve-seller-id';$sellerId=(int)$common->retrieveUserID($accounts[0]);kayitoSqlCheck($sellerId>0);
    $stage='auth-retrieve-buyer-id';$buyerId=(int)$common->retrieveUserID($accounts[1]);kayitoSqlCheck($buyerId>0);
    $stage='auth-idempotent-existing-id';
    kayitoSqlCheck($sellerId>0&&$buyerId>0&&$sellerId!==$buyerId&&KayitoAccountIdentity::ensure($db,strtolower($accounts[0]))===$sellerId);
    $stage='account-view-password-update';$before=kayitoSqlOne($pdo,'SELECT * FROM dbo.MEMB_INFO WHERE memb___id=?',[$accounts[0]]);
    kayitoSqlCheck($common->changePassword($sellerId,$accounts[0],'NewAa97Z')===true);
    $after=kayitoSqlOne($pdo,'SELECT * FROM dbo.MEMB_INFO WHERE memb___id=?',[$accounts[0]]);$expected=$before;$expected['memb__pwd']='NewAa97Z';kayitoSqlCheck($after===$expected);
    kayitoSqlCheck($common->validateUser($accounts[0],'newaa97z')===false&&$common->validateUser($accounts[0],'NewAa97Z')===true);
    $stage='account-view-email-update';$email=$accounts[0].'x@example.test';kayitoSqlQuery($pdo,'UPDATE dbo.ZendaWeb_KAYITO_ACCOUNTS SET mail_addr=? WHERE memb_guid=?',[$email,$sellerId]);
    $next=kayitoSqlOne($pdo,'SELECT * FROM dbo.MEMB_INFO WHERE memb___id=?',[$accounts[0]]);$expected['mail_addr']=$email;kayitoSqlCheck($next===$expected);
    $stage='account-view-vip-update';kayitoSqlQuery($pdo,"UPDATE dbo.ZendaWeb_KAYITO_ACCOUNTS SET AccountLevel=1,AccountExpireDate=CAST('2030-01-01' AS smalldatetime) WHERE memb_guid=?",[$sellerId]);
    $next=kayitoSqlOne($pdo,'SELECT * FROM dbo.MEMB_INFO WHERE memb___id=?',[$accounts[0]]);$expected['AccountLevel']=$next['AccountLevel'];$expected['AccountExpireDate']=$next['AccountExpireDate'];kayitoSqlCheck((int)$next['AccountLevel']===1&&$next===$expected);
    $stage='api-account-scoped-reads';$temporaryCandidate=sys_get_temp_dir().'/webengine-kayito-sql-'.$token;if(!@mkdir($temporaryCandidate,0700))throw new RuntimeException('Owned configuration directory unavailable.');$temporary=$temporaryCandidate;
    $repo=new Repository($temporary);$repo->save('webengine',['SQL_USE_2_DB'=>false,'SQL_DB_HOST'=>'fixture','SQL_DB_PORT'=>1433,'SQL_DB_NAME'=>'MuOnline97k','SQL_DB_2_NAME'=>'MuOnline97k','SQL_DB_USER'=>'','SQL_DB_PASS'=>'','SQL_PDO_DRIVER'=>3]);
    $provider=new ConnectionProvider($repo,false,static function()use($db):dB{return $db;});$reads=new ReadService($provider);
    $rows=$reads->characters($accounts[0]);kayitoSqlCheck(count($rows)===2&&$reads->characters($accounts[1])===[]);
    $stage='character-native-services';
    $cfg=['active'=>true,'classchange'=>['allowed_classes'=>[0,16,32,48],'equipment_slots'=>12,'item_bytes'=>10,'inventory_bytes'=>760],'rename_references'=>[],'actions'=>[]];
    foreach(['addstats','resetstats','reset','grandreset','clearpk','unstick','rename','classchange','clearskilltree'] as $action)$cfg['actions'][$action]=['active'=>true,'zen_cost'=>0,'credit_cost'=>0,'reward_credits'=>0,'required_level'=>1,'required_master_level'=>1,'minimum_limit'=>1,'max_stats'=>32767,'maximum_resets'=>100,'required_resets'=>1,'points_reward'=>700,'multiply_points'=>true,'keep_stats'=>false,'clear_inventory'=>false,'revert_class'=>false,'map'=>0,'x'=>125,'y'=>125];
    $cfg['actions']['classchange']['zen_cost']=125;
    $panel=new CharacterPanel($db,$cfg,$classes,$fixtureSettings,$adapter);$rows=$panel->characters($accounts[0]);kayitoSqlCheck(count($rows)===2&&(int)$rows[0]['Leadership']===0);
    $stage='character-four-stat-allocation';$panel->execute($accounts[0],$sellerId,$characters[0],'addstats',['Strength'=>'5'],$request());$character=kayitoSqlCharacter($pdo,$characters[0]);kayitoSqlCheck((int)$character['Strength']===$base['str']+5&&(int)$character['LevelUpPoint']===5);
    kayitoSqlReject($pdo,static function()use($panel,$accounts,$sellerId,$characters,$request):void{$panel->execute($accounts[0],$sellerId,$characters[0],'addstats',['Leadership'=>'1'],$request());});
    $stage='character-reset-policy';$panel->execute($accounts[0],$sellerId,$characters[0],'resetstats',[],$request());$panel->execute($accounts[0],$sellerId,$characters[0],'reset',[],$request());
    $character=kayitoSqlCharacter($pdo,$characters[0]);kayitoSqlCheck((int)$character['ResetCount']===1&&(int)$character['LevelUpPoint']===700);
    $panel->execute($accounts[0],$sellerId,$characters[0],'grandreset',[],$request());$character=kayitoSqlCharacter($pdo,$characters[0]);kayitoSqlCheck((int)$character['GrandResetCount']===1&&(int)$character['ResetCount']===0);
    // Immutable fixture bytes are SQL binary literals; only the owned name is bound.
    $stage='character-full-inventory-rejection';kayitoSqlQuery($pdo,'UPDATE dbo.Character SET Inventory=0x'.str_repeat('FF',759).'00 WHERE Name=CAST(? AS varchar(10))',[$characters[0]]);
    kayitoSqlReject($pdo,static function()use($panel,$accounts,$sellerId,$characters,$request):void{$panel->execute($accounts[0],$sellerId,$characters[0],'classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());});
    kayitoSqlQuery($pdo,'UPDATE dbo.Character SET Inventory=0x'.str_repeat('FF',760).' WHERE Name=CAST(? AS varchar(10))',[$characters[0]]);
    $stage='character-native-class-change';$panel->execute($accounts[0],$sellerId,$characters[0],'classchange',['new_class'=>'16','confirm_class_reset'=>'1'],$request());$character=kayitoSqlCharacter($pdo,$characters[0]);kayitoSqlCheck((int)$character['Class']===16&&(int)$character['Strength']===$classes[16]['base_stats']['str']&&$character['skills_hex']===null&&$character['quest_hex']===null);
    kayitoSqlCheck((int)$character['Money']===999999875);
    $id=$request();$panel->execute($accounts[0],$sellerId,$characters[0],'unstick',[],$id);kayitoSqlReject($pdo,static function()use($panel,$accounts,$sellerId,$characters,$id):void{$panel->execute($accounts[0],$sellerId,$characters[0],'unstick',[],$id);});
    $stage='native-rename-rollback';$before=kayitoSqlCharacter($pdo,$characters[0]);$failedCfg=$cfg;$failedCfg['actions']['rename']['credit_cost']=1;
    $max=kayitoSqlOne($pdo,'SELECT ISNULL(MAX(config_id),0) AS maximum FROM dbo.ZendaWeb_CREDITS_CONFIG');$failedCfg['actions']['rename']['credit_config']=(int)$max['maximum']+1;
    $failing=new CharacterPanel($db,$failedCfg,$classes,$fixtureSettings,$adapter);$failedRequest=$request();
    kayitoSqlReject($pdo,static function()use($failing,$accounts,$sellerId,$characters,$failedRequest):void{$failing->execute($accounts[0],$sellerId,$characters[0],'rename',['new_name'=>$characters[2]],$failedRequest);});
    kayitoSqlCheck(kayitoSqlCharacter($pdo,$characters[0])===$before&&kayitoSqlCharacter($pdo,$characters[2])===null);
    $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_CHARACTER_ACTIONS WHERE RequestID=?',[$failedRequest]);kayitoSqlCheck((int)$row['found']===0);
    $stage='native-rename';$panel->execute($accounts[0],$sellerId,$characters[0],'rename',['new_name'=>$characters[2]],$request());
    foreach(['OptionData','ResetInfo','RankingBloodCastle','RankingDevilSquare'] as $table){$row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.['.$table.'] WHERE Name=?',[$characters[2]]);kayitoSqlCheck((int)$row['found']===1);}
    $stage='native-market';$wallet=new CreditCurrencies($db,$fixtureSettings);$market=new Market($db,$wallet,['active'=>true,'credit_config'=>'credit:'.$currencyId,'precio_min'=>1,'precio_level'=>1,'precio_reset'=>0,'precio_mreset'=>0,'comission'=>1,'comission_porc'=>10],$adapter);
    $listing=$market->listCharacter($accounts[0],$characters[2],100,$request());$market->cancel($accounts[0],$listing);kayitoSqlCheck((int)kayitoSqlCharacter($pdo,$characters[2])['CtlCode']===0);
    $listing=$market->listCharacter($accounts[0],$characters[2],100,$request());$before=kayitoSqlCharacter($pdo,$characters[2]);
    $browse=$market->browse($accounts[1],$characters[2]);kayitoSqlCheck(count($browse['rows'])===1&&(int)$browse['rows'][0]['Leadership']===0);
    $stage='native-market-sale';kayitoSqlCheck($market->buy($accounts[1],$listing,true)===$characters[2]);$sold=kayitoSqlCharacter($pdo,$characters[2]);
    kayitoSqlCheck($sold['AccountID']===$accounts[1]&&(int)$sold['CtlCode']===0&&$sold['inventory_hex']===$before['inventory_hex']&&$sold['skills_hex']===$before['skills_hex']);
    kayitoSqlCheck($wallet->balance('credit:'.$currencyId,$accounts[0])===190&&$wallet->balance('credit:'.$currencyId,$accounts[1])===900);
    $sellerSlots=kayitoSqlOne($pdo,'SELECT GameID1,GameIDC FROM dbo.AccountCharacter WHERE Id=?',[$accounts[0]]);$buyerSlots=kayitoSqlOne($pdo,'SELECT GameID1 FROM dbo.AccountCharacter WHERE Id=?',[$accounts[1]]);
    kayitoSqlCheck(empty($sellerSlots['GameID1'])&&empty($sellerSlots['GameIDC'])&&$buyerSlots['GameID1']===$characters[2]);
    kayitoSqlReject($pdo,static function()use($market,$accounts,$listing):void{$market->buy($accounts[1],$listing,true);});
    $stage='market-atomic-wallet-rollback';kayitoSqlQuery($pdo,'UPDATE dbo.GoldenArcherCoin SET Renas=2147483597 WHERE AccountID=?',[$accounts[0]]);
    $listing=$market->listCharacter($accounts[0],$characters[1],100,$request());$buyerBalance=$wallet->balance('credit:'.$currencyId,$accounts[1]);
    kayitoSqlReject($pdo,static function()use($market,$accounts,$listing):void{$market->buy($accounts[1],$listing,true);});
    kayitoSqlCheck($wallet->balance('credit:'.$currencyId,$accounts[1])===$buyerBalance&&kayitoSqlCharacter($pdo,$characters[1])['AccountID']===$accounts[0]);$market->cancel($accounts[0],$listing);
    $stage='gift-code-native-wallet';kayitoSqlQuery($pdo,'UPDATE dbo.GoldenArcherCoin SET Renas=190 WHERE AccountID=?',[$accounts[0]]);
    $gift=new GiftCodes($db,$wallet,['active'=>true]);$giftCode=$gift->create($accounts[0],['code'=>'KAYITO-'.$token,'title'=>$title,'max_uses'=>2,'enabled'=>1],[['type'=>'currency','reference'=>'credit:'.$currencyId,'amount'=>25]]);
    $gift->redeem($accounts[1],$giftCode,null,$request());kayitoSqlCheck($wallet->balance('credit:'.$currencyId,$accounts[1])===$buyerBalance+25);
    kayitoSqlReject($pdo,static function()use($gift,$accounts,$giftCode,$request):void{$gift->redeem($accounts[1],$giftCode,null,$request());});
    $stage='guild-setup-readiness';$guilds=new Guilds($pdo,['active'=>true,'max_members'=>40],$fixtureSettings);kayitoSqlCheck($guilds instanceof Guilds);
    $stage='native-schema-after';kayitoSqlCheck(kayitoSqlSchema($pdo)===$schemaBefore);
}catch(Throwable $error){
    $failure=$stage.' / '.kayitoSqlDiagnostic($error,$pdo);
}finally{
    if($pdo instanceof PDO){
        try{
            $cleanupStage='rollback-uncommitted-operation';
            if($pdo->inTransaction())$pdo->rollBack();
            if($owned){
                $cleanupStage='restore-session-options';kayitoSqlQuery($pdo,'SET XACT_ABORT ON; SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;');
                $cleanupStage='begin-owned-cleanup';
                $pdo->beginTransaction();
                $cleanupStage='capture-owned-character-parents';
                // Rename candidates become owned only when their actual parent belongs to us.
                $cleanupRows=kayitoSqlQuery($pdo,'SELECT Name FROM dbo.Character WITH (UPDLOCK,HOLDLOCK) WHERE AccountID IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))) AND Name IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)),CAST(? AS varchar(10)),CAST(? AS varchar(10)))',array_merge($accounts,$characters));
                $cleanupNames=array_values(array_unique(array_column($cleanupRows,'Name')));
                $cleanupStage='gift-redemptions';kayitoSqlQuery($pdo,'DELETE r FROM dbo.ZendaWeb_GIFT_REDEMPTIONS_V2 r JOIN dbo.ZendaWeb_GIFT_CODES_V2 c ON c.id=r.code_id WHERE c.created_by IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))) AND c.title=CAST(? AS nvarchar(80))',array_merge($accounts,[$title]));
                $cleanupStage='gift-codes';
                kayitoSqlQuery($pdo,'DELETE FROM dbo.ZendaWeb_GIFT_CODES_V2 WHERE created_by IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))) AND title=CAST(? AS nvarchar(80))',array_merge($accounts,[$title]));
                $cleanupStage='market-listings';
                kayitoSqlQuery($pdo,'DELETE FROM dbo.ZendaWeb_CHARACTER_MARKET_V2 WHERE seller IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))) OR buyer IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',array_merge($accounts,$accounts));
                $cleanupStage='character-action-ledger';
                kayitoSqlQuery($pdo,'DELETE FROM dbo.ZendaWeb_CHARACTER_ACTIONS WHERE AccountID IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',$accounts);
                $cleanupStage='credit-logs';
                kayitoSqlQuery($pdo,'DELETE FROM dbo.ZendaWeb_CREDITS_LOGS WHERE log_config=CAST(? AS varchar(50)) AND log_identifier IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',array_merge([$title],$accounts));
                $cleanupStage='owned-currency-definition';
                if($currencyId!==null)kayitoSqlQuery($pdo,'DELETE FROM dbo.ZendaWeb_CREDITS_CONFIG WHERE config_id=CAST(? AS int) AND config_title=CAST(? AS varchar(50))',[$currencyId,$title]);
                foreach(['OptionData','ResetInfo','RankingBloodCastle','RankingDevilSquare','GuildMember'] as $table){$cleanupStage='native-reference-'.strtolower($table);kayitoSqlQuery($pdo,'DELETE r FROM dbo.['.$table.'] r JOIN dbo.Character c ON c.Name=r.Name WHERE c.AccountID IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))) AND c.Name IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)),CAST(? AS varchar(10)),CAST(? AS varchar(10)))',array_merge($accounts,$characters));}
                $cleanupStage='native-characters';
                kayitoSqlQuery($pdo,'DELETE FROM dbo.Character WHERE AccountID IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))) AND Name IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)),CAST(? AS varchar(10)),CAST(? AS varchar(10)))',array_merge($accounts,$characters));
                foreach(['GoldenArcherCoin'=>'AccountID','AccountCharacter'=>'Id','MEMB_STAT'=>'memb___id'] as $table=>$column){$cleanupStage='native-'.strtolower($table);kayitoSqlQuery($pdo,'DELETE FROM dbo.['.$table.'] WHERE ['.$column.'] IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',$accounts);}
                // Deleting via the website view removes only these owned native accounts and IDs.
                $cleanupStage='native-accounts-through-website-view';
                kayitoSqlQuery($pdo,'DELETE FROM dbo.ZendaWeb_KAYITO_ACCOUNTS WHERE memb___id IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',$accounts);
                $cleanupStage='website-account-identities';
                kayitoSqlQuery($pdo,'DELETE FROM dbo.ZendaWeb_KAYITO_ACCOUNT_IDS WHERE AccountID IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',$accounts);
                $cleanupStage='commit-owned-cleanup';if(!$pdo->commit())throw new RuntimeException('Could not commit owned cleanup.');
                $cleanupStage='verify-owned-record-absence';
                foreach(['MEMB_INFO'=>'memb___id','ZendaWeb_KAYITO_ACCOUNT_IDS'=>'AccountID','MEMB_STAT'=>'memb___id','AccountCharacter'=>'Id','GoldenArcherCoin'=>'AccountID'] as $table=>$column){$row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.['.$table.'] WHERE ['.$column.'] IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',$accounts);if((int)$row['found']!==0)throw new RuntimeException('Owned cleanup did not complete.');}
                $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.Character WHERE AccountID IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))) AND Name IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)),CAST(? AS varchar(10)),CAST(? AS varchar(10)))',array_merge($accounts,$characters));if((int)$row['found']!==0)throw new RuntimeException('Owned character cleanup did not complete.');
                if($cleanupNames){
                    $marks=implode(',',array_fill(0,count($cleanupNames),'CAST(? AS varchar(10))'));
                    foreach(['OptionData','ResetInfo','RankingBloodCastle','RankingDevilSquare','GuildMember'] as $table){$row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.['.$table.'] r WHERE r.Name IN ('.$marks.') AND NOT EXISTS (SELECT 1 FROM dbo.Character c WHERE c.Name=r.Name AND c.AccountID NOT IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))))',array_merge($cleanupNames,$accounts));if((int)$row['found']!==0)throw new RuntimeException('Owned native reference cleanup did not complete.');}
                }
                foreach(['ZendaWeb_CHARACTER_ACTIONS'=>'AccountID','ZendaWeb_GIFT_CODES_V2'=>'created_by','ZendaWeb_GIFT_REDEMPTIONS_V2'=>'account_id'] as $table=>$column){$row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.['.$table.'] WHERE ['.$column.'] IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',$accounts);if((int)$row['found']!==0)throw new RuntimeException('Owned website ledger cleanup did not complete.');}
                $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_CHARACTER_MARKET_V2 WHERE seller IN (CAST(? AS varchar(10)),CAST(? AS varchar(10))) OR buyer IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',array_merge($accounts,$accounts));if((int)$row['found']!==0)throw new RuntimeException('Owned listing cleanup did not complete.');
                $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_CREDITS_CONFIG WHERE config_title=CAST(? AS varchar(50))',[$title]);if((int)$row['found']!==0)throw new RuntimeException('Owned currency cleanup did not complete.');
                $row=kayitoSqlOne($pdo,'SELECT COUNT(*) AS found FROM dbo.ZendaWeb_CREDITS_LOGS WHERE log_config=CAST(? AS varchar(50)) AND log_identifier IN (CAST(? AS varchar(10)),CAST(? AS varchar(10)))',array_merge([$title],$accounts));if((int)$row['found']!==0)throw new RuntimeException('Owned credit-log cleanup did not complete.');
            }
            $cleanupStage='verify-native-schema';if($schemaBefore!==null&&kayitoSqlSchema($pdo)!==$schemaBefore)throw new RuntimeException('Native schema signature changed.');
        }catch(Throwable $cleanupError){
            $cleanupOk=false;$cleanupFailure=$cleanupStage.' / '.kayitoSqlDiagnostic($cleanupError,$pdo);
            try{if($pdo->inTransaction())$pdo->rollBack();}
            catch(Throwable $rollbackError){$cleanupFailure.='; rollback / '.kayitoSqlDiagnostic($rollbackError,$pdo);}
        }
    }
    if($temporary!==null){
        // Only this invocation's two known harmless files are removed; never recurse.
        foreach(['webengine.json','webengine.json.lock'] as $name)if(is_file($temporary.'/'.$name))unlink($temporary.'/'.$name);
        if(is_dir($temporary)&&!rmdir($temporary))$cleanupOk=false;
    }
    if(!$cleanupOk&&$owned){
        // Recovery evidence contains only random synthetic keys, never credentials or player rows.
        $directory=$root.'/dev/artifacts';
        if(is_dir($directory)||@mkdir($directory,0700,true)){
            $candidate=$directory.'/kayito-owned-test-recovery-'.$token.'-'.bin2hex(random_bytes(4)).'.json';$handle=@fopen($candidate,'x');
            if($handle){$recovery=['token'=>$token,'account_names'=>$accounts,'character_candidates'=>$characters,'currency_title'=>$title];fwrite($handle,json_encode($recovery,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL);fclose($handle);$recoveryPath=$candidate;}
        }
    }
}
if($failure!==null||!$cleanupOk){fwrite(STDERR,'Kayito integration failed at '.($failure??'cleanup').' / owned cleanup '.($cleanupOk?'complete':('failed at '.($cleanupFailure??'owned-temporary-files'))).". No driver messages or account credentials are printed.\n");if($recoveryPath!==null)fwrite(STDERR,'Synthetic key recovery artifact: '.$recoveryPath."\n");exit(1);}
echo 'PASS: '.$checks.' Kayito PDO ODBC integration checks. Owned records cleaned; native schema signature unchanged.'.PHP_EOL;
