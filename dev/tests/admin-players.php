<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__,2);require $root.'/includes/backend/autoload.php';require $root.'/includes/config/xteam.tables.php';require $root.'/includes/classes/class.validator.php';
use WebEngine\Backend\Admin\PlayerEditor;
use WebEngine\Backend\Security\AdminPolicy;
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
$checks=0;$messages=[];$validCsrf=true;$role=100;
function playerCheck(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$label);++$checks;}
function playerDenied(callable $action,string $label):void{try{$action();throw new RuntimeException('Unexpected success: '.$label);}catch(DomainException $expected){playerCheck(true,$label);}}
function config($key,$unused=false){return ['admins'=>['Staff'=>$GLOBALS['role'],'Owner'=>100],'SQL_USE_2_DB'=>false,'password_min_len'=>4,'password_max_len'=>10][$key]??false;}
function check_value($v){return $v!==null&&$v!==''&&$v!==false;}
function csrf_validate(){return $GLOBALS['validCsrf'];}
function csrf_field(){return '<input name="csrf_token" type="hidden" value="fixture">';}
function admincp_base($module=''){return __BASE_URL__.'admincp/?module='.$module;}
function message($type,$text,$unused=null){$GLOBALS['messages'][]=[$type,$text];}
function admin_players_editor(){return $GLOBALS['editor'];}
class PlayerPdo
{
    public array $data,$schema,$writes=[];public bool $active=false,$failWrite=false,$fkBlocked=false,$equipped=false,$offlineStore=false,$failCommit=false;public int $rollbacks=0,$failWriteAt=0;private array $before=[];
    public function __construct(){
        $this->data=[
            'MEMB_INFO'=>[['memb___id'=>'Player','memb_guid'=>1,'memb__pwd'=>'oldsecret','mail_addr'=>'player@example.com','memb_name'=>'Player','sno__numb'=>'1111111111111','bloc_code'=>0,'ctl1_code'=>0,'AccountLevel'=>1,'AccountExpireDate'=>'2026-12-01 00:00:00']],
            'MEMB_STAT'=>[['memb___id'=>'Player','ConnectStat'=>0]],
            'Character'=>[['Name'=>'Hero','AccountID'=>'Player','Class'=>0,'cLevel'=>400,'Experience'=>'100','NextExperience'=>'1000','ResetCount'=>5,'MasterResetCount'=>2,'Money'=>5000,'LevelUpPoint'=>50,'Strength'=>100,'Dexterity'=>100,'Vitality'=>100,'Energy'=>100,'Leadership'=>0,'MapNumber'=>0,'MapPosX'=>125,'MapPosY'=>125,'PkCount'=>0,'PkTime'=>0,'PkLevel'=>3,'CtlCode'=>0,'Inventory'=>'FF','MagicList'=>null,'Quest'=>null]],
            'MasterSkillTree'=>[['Name'=>'Hero','MasterLevel'=>10,'MasterExperience'=>'100','MasterPoint'=>20]],
            'CashShopData'=>[['AccountID'=>'Player','WCoinC'=>10,'WCoinP'=>20,'GoblinPoint'=>30]],
            'GuildMember'=>[['Name'=>'Hero']], 'AccountCharacter'=>[['Id'=>'Player','GameID1'=>'Hero','GameIDC'=>'Hero']],
            'Guild'=>[['G_Master'=>'Hero','G_Name'=>'Alpha']], 'ZendaWeb_GUILD_SETTINGS'=>[['MasterName'=>'Hero']],
            'ZendaWeb_CREDITS_CONFIG'=>[['config_id'=>1,'config_title'=>'Vote points','config_database'=>'MuOnline','config_table'=>'MEMB_INFO','config_credits_col'=>'VotePoints','config_user_col'=>'memb___id','config_user_col_id'=>'username','config_checkonline'=>1]],
        ];$this->data['MEMB_INFO'][0]['VotePoints']=50;
        foreach($this->data as $table=>$rows)foreach($rows[0] as $column=>$value)$this->schema[$table][$column]=['COLUMN_NAME'=>$column,'DATA_TYPE'=>is_int($value)?'int':'varchar','CHARACTER_MAXIMUM_LENGTH'=>100,'IS_NULLABLE'=>'YES'];
        foreach(['Strength','Dexterity','Vitality','Energy','Leadership','cLevel'] as $column)$this->schema['Character'][$column]['DATA_TYPE']='smallint';
        $this->schema['Character']['Experience']['DATA_TYPE']='bigint';$this->schema['MEMB_INFO']['AccountExpireDate']['DATA_TYPE']='datetime';
    }
    public function prepare($sql){return new PlayerStatement($this,$sql);}
    public function beginTransaction(){$this->active=true;$this->before=$this->data;return true;}
    public function inTransaction(){return $this->active;}
    public function commit(){if($this->failCommit)return false;$this->active=false;return true;}
    public function rollBack(){$this->data=$this->before;$this->active=false;++$this->rollbacks;return true;}
    public function execute(string $sql,array $args):array{
        if(strpos($sql,'sys.columns c JOIN')!==false){$result=[];foreach($this->schema[$args[1]]??[] as $column=>$meta)$result[]=['name'=>$column,'type'=>$meta['DATA_TYPE'],'precision'=>10,'scale'=>0,'computed'=>0,'identity_col'=>0,'nullable'=>1,'default_id'=>0];return $result;}
        if(strpos($sql,'INFORMATION_SCHEMA')!==false)return array_values($this->schema[$args[1]]??[]);
        if(strpos($sql,'sys.foreign_key_columns')!==false)return $this->fkBlocked?[['table_name'=>'Extension','column_name'=>'Name','cascade'=>0]]:[];
        if(strpos($sql,'CONVERT(varchar(8000),SUBSTRING')!==false)return [['worn'=>$this->equipped?'00'.str_repeat('F',382):str_repeat('F',384)]];
        if(strpos($sql,'SELECT TOP 1 o.Name')!==false)return $this->offlineStore?[['Name'=>'Hero']]:[];
        if(!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?\[?dbo\]?\.\[([^\]]+)\]/',$sql,$match))throw new RuntimeException('Unhandled SQL: '.$sql);
        $table=$match[1];$rows=$this->data[$table]??[];
        if(strpos($sql,'SELECT ')===0){
            if(preg_match('/WHERE \[([^\]]+)\](?: COLLATE [A-Za-z0-9_]+)?(?:=| = )\?/',$sql,$where))$rows=array_values(array_filter($rows,fn($r)=>(string)($r[$where[1]]??'')===(string)$args[0]));
            if(preg_match('/AND \[([^\]]+)\]<>\?/',$sql,$exclude))$rows=array_values(array_filter($rows,fn($r)=>(string)$r[$exclude[1]]!==(string)$args[1]));
            if(preg_match('/AND \[([^\]]+)\]=\?/',$sql,$owner))$rows=array_values(array_filter($rows,fn($r)=>(string)$r[$owner[1]]===(string)$args[1]));
            if(preg_match('/WHERE config_id=\?/',$sql))$rows=array_values(array_filter($rows,fn($r)=>(int)$r['config_id']===(int)$args[0]));
            preg_match('/SELECT (?:TOP [0-9]+ )?(.+?) FROM /',$sql,$select);$result=[];
            if($select[1]==='*')return $rows;
            foreach($rows as $row){$selected=[];foreach(explode(',',$select[1]) as $column){if(preg_match('/\[([^\]]+)\](?: AS ([A-Za-z_]+))?/',$column,$field))$selected[$field[2]??$field[1]]=$row[$field[1]]??null;else{$key=trim($column);$selected[$key]=$row[$key]??null;}} $result[]=$selected;}return $result;
        }
        if($this->failWrite||($this->failWriteAt>0&&count($this->writes)+1===$this->failWriteAt))throw new RuntimeException('Injected write failure');$this->writes[]=[$sql,$args];
        if(strpos($sql,'UPDATE ')===0){
            preg_match('/SET (.+?) WHERE \[([^\]]+)\]=\?/',$sql,$update);$columns=explode(',',$update[1]);$key=$update[2];$identity=$args[count($columns)];
            foreach($this->data[$table] as &$row)if((string)$row[$key]===(string)$identity){foreach($columns as $i=>$column){preg_match('/\[([^\]]+)\]/',$column,$field);$row[$field[1]]=$args[$i];}}unset($row);
        }elseif(strpos($sql,'DELETE ')===0){if(preg_match('/WHERE \[([^\]]+)\]=\?/',$sql,$where))$this->data[$table]=array_values(array_filter($rows,fn($r)=>(string)$r[$where[1]]!==(string)$args[0]));}
        elseif(strpos($sql,'INSERT ')===0){preg_match('/\((.+?)\) VALUES/',$sql,$columns);$row=[];foreach(explode(',',$columns[1]) as $i=>$column)$row[trim($column,'[] ')]=$args[$i];$this->data[$table][]=$row;}
        return [];
    }
}
class PlayerStatement {private PlayerPdo $pdo;private string $sql;private array $rows=[];public function __construct($pdo,$sql){$this->pdo=$pdo;$this->sql=$sql;}public function execute($args){$this->rows=$this->pdo->execute($this->sql,$args);return true;}public function fetchAll($unused){return $this->rows;}public function closeCursor(){}}
class PlayerCurrencyDatabase {
    public PlayerPdo $db;public array $queries=[];
    public function __construct(PlayerPdo $pdo){$this->db=$pdo;}
    public function fetchAllOrFail(string $sql,array $args=[]):array{$this->queries[]=[$sql,$args,$this->db->inTransaction()];return $this->db->execute($sql,$args);}
}
function playerFixtureEditor(PlayerPdo $pdo,array $web=[]):\WebEngine\Backend\Omniversal\PlayerEditorInterface{
    global $shop,$layout,$custom;
    $web+=['SQL_DB_NAME'=>'FixtureGame','SQL_USE_2_DB'=>false];
    $unused=static function(){throw new LogicException('Unrelated SDK gateway resolved during editor fixture.');};
    $factory=static function()use($pdo,$web,$shop,$layout,$custom){return new \WebEngine\Backend\Omniversal\PlayerEditor($pdo,$web,$shop,$layout,$custom['character_class'],new \WebEngine\Backend\Commerce\CreditCurrencies(new PlayerCurrencyDatabase($pdo),$web));};
    $sdk=new \WebEngine\Backend\Omniversal\OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,$factory);
    return $sdk->playerEditor();
}
$shop=['vips'=>[['level'=>1,'name'=>'Bronze'],['level'=>2,'name'=>'Silver']]];
$layout=['rename_references'=>[['GuildMember','Name']], 'classchange'=>['item_bytes'=>16,'equipment_slots'=>12]];
$pdo=new PlayerPdo();$editor=playerFixtureEditor($pdo);
function playerSave(string $group,array $values,string $account='Player',string $name='Hero'){
    $editor=$GLOBALS['editor'];$state=$editor->group($group,$account,$name);return $editor->save($account,$name,$group,$values,$state['version']);
}
playerCheck(count($editor->fields('coins'))===3&&!isset($editor->fields('coins')['ruud']),'Absent Ruud is not exposed or queried');
playerSave('stats',['points'=>'60','strength'=>'200','agility'=>'300','vitality'=>'400','energy'=>'500','command'=>'0']);
playerCheck($pdo->data['Character'][0]['Strength']==='200'&&$pdo->data['Character'][0]['Money']===5000,'Stat edits update only selected section');
playerDenied(fn()=>playerSave('stats',['points'=>'0','strength'=>'32768','agility'=>'0','vitality'=>'0','energy'=>'0','command'=>'0']),'SQL smallint limits enforced');
$pdo->data['MEMB_STAT'][0]['ConnectStat']=1;playerDenied(fn()=>playerSave('coins',['wcoinc'=>'50','wcoinp'=>'60','goblinpoint'=>'70']),'Online wallets cannot be edited');$pdo->data['MEMB_STAT'][0]['ConnectStat']=0;
$state=$editor->group('coins','Player');$pdo->data['CashShopData'][0]['WCoinC']=99;
playerDenied(fn()=>$editor->save('Player','','coins',['wcoinc'=>'50','wcoinp'=>'60','goblinpoint'=>'70'],$state['version']),'Concurrent wallet changes reject stale forms');
playerSave('coins',['wcoinc'=>'50','wcoinp'=>'60','goblinpoint'=>'70']);playerCheck($pdo->data['CashShopData'][0]['WCoinC']==='50','Native wallet final balances save');
playerSave('credits_1',['balance'=>'80']);playerCheck($pdo->data['MEMB_INFO'][0]['VotePoints']==='80','Configured website currencies save');
playerSave('vip',['vip_level'=>'2','vip_expiry'=>'2026-12-31T23:00']);playerCheck($pdo->data['MEMB_INFO'][0]['AccountLevel']==='2','Configured VIP ranks save');
playerDenied(fn()=>playerSave('vip',['vip_level'=>'255','vip_expiry'=>'2026-12-31T23:00']),'Unknown VIP ranks rejected');
playerDenied(fn()=>playerSave('vip',['vip_level'=>'1','vip_expiry'=>'2026-02-30T00:00']),'Impossible dates rejected');
playerSave('account',['email'=>'updated@example.com','display_name'=>'New display','serial'=>'1111111111111']);playerCheck($pdo->data['MEMB_INFO'][0]['mail_addr']==='updated@example.com','Account details save');
playerDenied(fn()=>playerSave('identity',['class'=>'999','new_name'=>'Hero']),'Unknown classes rejected');
playerDenied(fn()=>playerSave('identity',['class'=>'0','new_name'=>'Bad<script>']),'Unsafe names rejected');
$pdo->failWrite=true;$before=$pdo->data;try{playerSave('location',['map'=>'2','x'=>'100','y'=>'100']);throw new LogicException('Failure expected');}catch(RuntimeException $expected){}$pdo->failWrite=false;playerCheck($pdo->data===$before&&$pdo->rollbacks>0,'Failed edits roll back');
$pdo->fkBlocked=true;playerDenied(fn()=>playerSave('identity',['class'=>'0','new_name'=>'NewHero']),'Unmigrated foreign keys block unsafe renaming');$pdo->fkBlocked=false;
playerSave('identity',['class'=>'0','new_name'=>'NewHero']);playerCheck($pdo->data['Character'][0]['Name']==='NewHero'&&$pdo->data['GuildMember'][0]['Name']==='NewHero'&&$pdo->data['AccountCharacter'][0]['GameID1']==='NewHero','Rename updates character, guild and account slots atomically');
playerCheck($pdo->data['Guild'][0]['G_Master']==='NewHero'&&$pdo->data['ZendaWeb_GUILD_SETTINGS'][0]['MasterName']==='NewHero','Guild master rename preserves website guild settings');
playerDenied(fn()=>playerSave('identity',['class'=>'16','new_name'=>'NewHero'],'Player','NewHero'),'Race changes require class progression confirmation');
playerSave('identity',['class'=>'16','new_name'=>'NewHero','reset_class_progress'=>'1'],'Player','NewHero');playerCheck($pdo->data['Character'][0]['Class']==='16'&&$pdo->data['MasterSkillTree']===[],'Race changes clear incompatible master progression');
playerSave('master',['master_level'=>'10','master_experience'=>'100','master_points'=>'30'],'Player','NewHero');playerCheck(count($pdo->data['MasterSkillTree'])===1,'Missing master rows can be initialized');
playerDenied(fn()=>PlayerEditor::number('9223372036854775808','9223372036854775807'),'Bigint overflow rejected without float rounding');playerCheck(PlayerEditor::number('9223372036854775807','9223372036854775807')==='9223372036854775807','Bigint exact values preserved');
playerCheck(AdminPolicy::allows(['Staff'=>1,'Owner'=>100],'Staff','players','GET')&&!AdminPolicy::allows(['Staff'=>1,'Owner'=>100],'Staff','players','POST'),'Moderators have read-only player manager');
playerSave('progression',['level'=>'350','experience'=>'9223372036854775807','next_experience'=>'1000','resets'=>'10','grand_resets'=>'3','zen'=>'500000'],'Player','NewHero');
playerCheck($pdo->data['Character'][0]['ResetCount']==='10'&&$pdo->data['Character'][0]['Experience']==='9223372036854775807','Level, experience, reset and Zen edits retain exact values');
playerSave('location',['map'=>'2','x'=>'100','y'=>'120'],'Player','NewHero');playerCheck($pdo->data['Character'][0]['MapNumber']==='2','Map and location save');
playerDenied(fn()=>playerSave('location',['map'=>'2','x'=>'256','y'=>'120'],'Player','NewHero'),'Coordinates reject values outside game byte range');
playerSave('control',['pk_level'=>'3','pk_count'=>'0','pk_time'=>'0','control_code'=>'8'],'Player','NewHero');playerCheck($pdo->data['Character'][0]['CtlCode']==='8','PK and GM control codes save');
playerSave('access',['blocked'=>'1','account_control'=>'0'],'Player','NewHero');playerCheck($pdo->data['MEMB_INFO'][0]['bloc_code']==='1','Account can be blocked');
playerSave('access',['blocked'=>'0','account_control'=>'0'],'Player','NewHero');playerCheck($pdo->data['MEMB_INFO'][0]['bloc_code']==='0','Account can be restored');
$pdo->equipped=true;playerDenied(fn()=>playerSave('identity',['class'=>'0','new_name'=>'NewHero','reset_class_progress'=>'1'],'Player','NewHero'),'Equipped characters cannot change race');$pdo->equipped=false;
$pdo->schema['CustomStoreOffline']['Name']=['COLUMN_NAME'=>'Name','DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>10,'IS_NULLABLE'=>'NO'];
$offlineEditor=playerFixtureEditor($pdo);$pdo->offlineStore=true;
playerDenied(fn()=>$offlineEditor->save('Player','NewHero','coins',['wcoinc'=>'1','wcoinp'=>'2','goblinpoint'=>'3'],$offlineEditor->group('coins','Player')['version']),'Offline stores block account edits');$pdo->offlineStore=false;
$splitEditor=playerFixtureEditor($pdo,['SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'AccountsDB']);$splitState=$splitEditor->group('account','Player');
$splitEditor->save('Player','','account',['email'=>'split@example.com','display_name'=>'Player','serial'=>'1111111111111'],$splitState['version']);
playerCheck(strpos(end($pdo->writes)[0],'[AccountsDB].dbo.[MEMB_INFO]')!==false,'Separate account database writes share the game transaction');
$pdo->data['CashShopData']=[];playerSave('coins',['wcoinc'=>'50','wcoinp'=>'60','goblinpoint'=>'70'],'Player','NewHero');playerCheck(count($pdo->data['CashShopData'])===1,'Missing coin records can be initialized');
$editor->password('Player','newsecret');playerCheck($pdo->data['MEMB_INFO'][0]['memb__pwd']==='newsecret','Offline password reset shares the edit transaction');
$pdo->data['MEMB_STAT'][0]['ConnectStat']=1;playerDenied(fn()=>$editor->password('Player','newsecret'),'Password resets also require offline account');$pdo->data['MEMB_STAT'][0]['ConnectStat']=0;
$emailPdo=new PlayerPdo();
$emailPdo->data['ZendaWeb_CREDITS_CONFIG'][]=['config_id'=>2,'config_title'=>'Email points','config_database'=>'Me_MuOnline','config_table'=>'EmailBalances','config_credits_col'=>'Points','config_user_col'=>'EmailAddress','config_user_col_id'=>'email','config_checkonline'=>1];
$emailPdo->data['EmailBalances']=[['EmailAddress'=>'player@example.com','Points'=>20]];
$emailPdo->schema['EmailBalances']=['EmailAddress'=>['COLUMN_NAME'=>'EmailAddress','DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>100,'IS_NULLABLE'=>'NO'],'Points'=>['COLUMN_NAME'=>'Points','DATA_TYPE'=>'int','CHARACTER_MAXIMUM_LENGTH'=>null,'IS_NULLABLE'=>'NO']];
$emailEditor=playerFixtureEditor($emailPdo,['SQL_USE_2_DB'=>true,'SQL_DB_2_NAME'=>'AccountsDB']);
$emailState=$emailEditor->group('credits_2','Player');
playerCheck($emailState['row']['Points']===20&&$emailState['row']['EmailAddress']==='player@example.com','Email currency resolves the selected account mapped email address');
$emailEditor->save('Player','','credits_2',['balance'=>'45'],$emailState['version']);
playerCheck($emailPdo->data['EmailBalances'][0]['Points']==='45'&&end($emailPdo->writes)[1]===['45','player@example.com'],'Email currency final balance saves through the account email identifier');
playerCheck(strpos(end($emailPdo->writes)[0],'[AccountsDB].dbo.[EmailBalances]')!==false,'Email currency honors its configured account database');
$emailState=$emailEditor->group('credits_2','Player');$emailPdo->data['EmailBalances'][0]['Points']=46;
playerDenied(fn()=>$emailEditor->save('Player','','credits_2',['balance'=>'50'],$emailState['version']),'Concurrent email currency changes reject stale forms');
$emailPdo->data['MEMB_STAT'][0]['ConnectStat']=1;
playerDenied(fn()=>$emailEditor->save('Player','','credits_2',['balance'=>'50'],$emailEditor->group('credits_2','Player')['version']),'Email currency saves require the selected account to be offline');$emailPdo->data['MEMB_STAT'][0]['ConnectStat']=0;
playerDenied(fn()=>$emailEditor->fields('credits_3'),'Unknown currency configuration IDs remain rejected');
foreach(['','invalid-email',null] as $invalidEmail){$emailPdo->data['MEMB_INFO'][0]['mail_addr']=$invalidEmail;playerDenied(fn()=>$emailEditor->group('credits_2','Player'),'Email currency cannot resolve a missing or invalid account email');}
$emailPdo->data['MEMB_INFO'][0]['mail_addr']='player@example.com';$emailState=$emailEditor->group('credits_2','Player');$emailPdo->data['MEMB_INFO'][0]['mail_addr']='changed@example.com';$emailBefore=$emailPdo->data;
playerDenied(fn()=>$emailEditor->save('Player','','credits_2',['balance'=>'50'],$emailState['version']),'Changing account email cannot redirect a previously opened currency form');
playerCheck($emailPdo->data===$emailBefore,'Rejected email identifier changes preserve every balance');
playerDenied(fn()=>$emailEditor->save('Player','OtherHero','credits_2',['balance'=>'50'],$emailState['version']),'Email currency retains selected character ownership guards');

playerCheck(!is_file($root.'/admincp/inc/omnidragon-editor-controller.php'),'Alternate HTML editor controller is removed');
echo 'PASS: '.$checks." player editor transaction and SDK safety checks. No live writes.\n";
