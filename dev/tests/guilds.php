<?php
/** CLI only. --integration creates/drops an isolated SQL Server test database. */
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/includes/classes/class.guilds.php';
$GLOBALS['lang']['guilds']=require dirname(__DIR__, 2).'/includes/languages/es/guilds.php';
$checks=0;
function guildCheck($condition,$label) {
    global $checks;
    if(!$condition) throw new RuntimeException('FAIL: '.$label);
    $checks++; echo "OK: $label\n";
}
function guildDenied($callback,$label) {
    try { $callback(); } catch(DomainException $e) { guildCheck(true,$label); return; }
    throw new RuntimeException('FAIL (was not denied): '.$label);
}
guildCheck(Guilds::text('  Hola guild  ',20,true)==='Hola guild','Trim valid text');
guildCheck(Guilds::text(str_repeat('ñ',500),500,true)===str_repeat('ñ',500),'Unicode character limit');
guildDenied(function(){ Guilds::text(str_repeat('ñ',501),500); },'Oversized Unicode message');
guildDenied(function(){ Guilds::text("abc\0def",500); },'Control characters');
guildDenied(function(){ Guilds::text("\xff",500); },'Invalid UTF-8');
guildDenied(function(){ Guilds::text(array(),500); },'Array input');
guildDenied(function(){ Guilds::text('   ',500,true); },'Empty message');
guildCheck(Guilds::role(64)==='Assistant Master' && Guilds::role(128)==='Guild Master','Native rank codes');
$root=dirname(__DIR__, 2);
$settings=json_decode(file_get_contents($root.'/includes/config/guilds.json'),true);
guildCheck(is_array($settings) && is_bool($settings['native_writes_enabled']??null) && is_bool($settings['creation_enabled']??null),'Installed creation and native admission switches have valid boolean settings');
foreach(Guilds::emblems() as $emblem) guildCheck((bool)preg_match('/^[A-F0-9]{64}$/D',$emblem[1]),'Emblem is exactly 32 native bytes');
$menu=json_decode(file_get_contents($root.'/includes/config/usercp.json'),true);
guildCheck(count(array_filter($menu,function($entry){return $entry['link']==='usercp/guilds';}))===1,'UserCP menu integration');
if(!in_array('--integration',$argv,true)) { echo "$checks checks passed. Use --integration for isolated MSSQL integration tests.\n"; exit; }

$config=json_decode(file_get_contents($root.'/includes/config/webengine.json'),true);
require_once $root.'/includes/classes/class.database.php';
$database='WebEngineGuildTest_'.bin2hex(random_bytes(6));
$server=null; $pdo=null; $created=false;
try {
    $db=new dB($config['SQL_DB_HOST'],$config['SQL_DB_PORT'],$config['SQL_DB_NAME'],$config['SQL_DB_USER'],$config['SQL_DB_PASS'],$config['SQL_PDO_DRIVER']);
    if($db->dead) throw new RuntimeException('Unable to connect to MSSQL for isolated tests.');
    $server=$db->db;
    $server->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $schemaQuery=$server->query("SELECT COLUMNPROPERTY(OBJECT_ID('dbo.Guild'),'Number','IsIdentity')");
    guildCheck((int)$schemaQuery->fetchColumn()===1,'Production Guild.Number supports native identity creation (read-only check)');
    $schemaQuery->closeCursor();
    $server->exec('CREATE DATABASE ['.$database.']'); $created=true;
    $testConnection=new dB($config['SQL_DB_HOST'],$config['SQL_DB_PORT'],$database,$config['SQL_DB_USER'],$config['SQL_DB_PASS'],$config['SQL_PDO_DRIVER']);
    if($testConnection->dead) throw new RuntimeException('Unable to connect to isolated test database.');
    $pdo=$testConnection->db; $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE dbo.Character (Name varchar(10) PRIMARY KEY,AccountID varchar(10) NOT NULL,cLevel int,Class tinyint DEFAULT 0,ResetCount int DEFAULT 0);
        CREATE TABLE dbo.MEMB_STAT (memb___id varchar(10) PRIMARY KEY,ConnectStat tinyint);
        CREATE TABLE dbo.Guild (Number int IDENTITY(1,1) PRIMARY KEY,G_Name varchar(8) UNIQUE,G_Master varchar(10),G_Mark varbinary(32),G_Score int DEFAULT 0,G_Count int DEFAULT 1,MemberCount int DEFAULT 1,G_Notice varchar(60),G_Type int DEFAULT 0,G_Union int DEFAULT 0,G_Rival int DEFAULT 0,GuildPoint int DEFAULT 0);
        CREATE TABLE dbo.GuildMember (Name varchar(10) PRIMARY KEY,G_Name varchar(8),G_Level tinyint,G_Status tinyint DEFAULT 0);
        INSERT dbo.Character(Name,AccountID,cLevel) VALUES ('MasterA','ma',400),('MasterB','mb',400),('Alice','alice',100),('Bob','bob',100),('Eve','eve',100),('AltAlice','alice',100);
        INSERT dbo.MEMB_STAT VALUES ('ma',0),('mb',0),('alice',0),('bob',0),('eve',0);
        INSERT dbo.Guild(G_Name,G_Master) VALUES ('Alpha','MasterA'),('Beta','MasterB');
        INSERT dbo.GuildMember VALUES ('MasterA','Alpha',0,128),('MasterB','Beta',0,128);");
    $migration=file_get_contents($root.'/dev/sql/5 - WEBENGINE GUILDS.sql');
    $pdo->exec($migration); $pdo->exec($migration);
    guildCheck(true,'MSSQL migration installs and can be repeated');
    $settings['native_writes_enabled']=true;
    $web=array('SQL_USE_2_DB'=>false,'SQL_DB_NAME'=>$database);
    $service=new Guilds($pdo,$settings,$web);
    $value=function($sql) use ($pdo) { $q=$pdo->query($sql); $v=$q->fetchColumn(); $q->closeCursor(); return $v; };
    $act=function($account,$name,$action,$guild,$extra=array()) use ($service) { $service->act($account,$name,$action,array_merge(array('guild'=>$guild),$extra)); };
    guildCheck(count($service->characters('alice'))===2,'Character selection is account scoped');
    guildCheck(count($service->directory('',1))===2 && $service->directory('',1)[0]['Admission']==='open','Guilds default to open admission');
    guildCheck(count($service->directory('%',1))===0,'Directory treats SQL wildcards literally');
    guildDenied(function() use($act){$act('alice','MasterA','settings',1,array('admission'=>'invite'));},'Cannot impersonate another account character');
    $act('ma','MasterA','settings',1,array('admission'=>'invite','description'=>'Equipo','bulletin'=>'Privado'));
    guildDenied(function() use($act){$act('alice','Alice','join',1);},'Invite-only blocks direct join');
    guildDenied(function() use($act){$act('alice','Alice','request',1);},'Invite-only blocks applications');
    $act('ma','MasterA','settings',1,array('admission'=>'approval'));
    $act('alice','Alice','request',1,array('note'=>'Quiero entrar'));
    $id=$service->inbox('alice','Alice')[0]['Id'];
    guildDenied(function() use($act){$act('alice','Alice','request',1);},'Duplicate pending request rejected');
    guildDenied(function() use($act,$id){$act('bob','Bob','accept',1,array('id'=>$id));},'Unrelated account cannot approve request');
    $act('ma','MasterA','accept',1,array('id'=>$id));
    guildCheck($service->home('alice','Alice')['guild']['G_Name']==='Alpha','Master approval joins native GuildMember');
    guildCheck((int)$value('SELECT G_Count FROM dbo.Guild WHERE Number=1')===2 && (int)$value('SELECT MemberCount FROM dbo.Guild WHERE Number=1')===2,'Native counts updated atomically');
    guildCheck($value('SELECT State FROM dbo.ZendaWeb_GUILD_REQUESTS WHERE Id='.$id)==='accepted','Request accepted once');
    guildDenied(function() use($act,$id){$act('ma','MasterA','accept',1,array('id'=>$id));},'Cannot replay accepted invitation/request');
    guildDenied(function() use($act){$act('alice','Alice','join',2);},'Cannot join multiple guilds');
    guildDenied(function() use($act){$act('alice','Alice','settings',1,array('admission'=>'open'));},'Ordinary member cannot configure guild');
    guildDenied(function() use($act){$act('alice','Alice','chat',2,array('body'=>'Not my guild'));},'Chat is guild scoped');
    $act('alice','Alice','chat',1,array('body'=>'Hola <script>alert(1)</script>'));
    guildCheck(count($service->home('ma','MasterA')['chat'])===1,'Guild members see chat');
    guildDenied(function() use($act){$act('alice','Alice','chat',1,array('body'=>'Spam'));},'Chat rate limit enforced');
    guildCheck(count($service->home('mb','MasterB')['chat'])===0,'Other guild cannot read chat');
    $message=$service->home('ma','MasterA')['chat'][0]['Id'];
    guildDenied(function() use($act,$message){$act('mb','MasterB','delete_chat',2,array('id'=>$message));},'Other guild master cannot moderate chat');
    $act('ma','MasterA','delete_chat',1,array('id'=>$message));
    guildCheck(count($service->home('alice','Alice')['chat'])===0,'Master moderation hides message');
    $act('ma','MasterA','invite',1,array('target'=>'Bob'));
    $invite=$service->inbox('bob','Bob')[0]['Id'];
    guildDenied(function() use($act,$invite){$act('eve','Eve','accept',1,array('id'=>$invite));},'Only invite recipient can accept');
    $pdo->exec("UPDATE dbo.MEMB_STAT SET ConnectStat=1 WHERE memb___id='alice'");
    guildDenied(function() use($act,$invite){$act('bob','Bob','accept',1,array('id'=>$invite));},'Any online guild account blocks native change');
    guildCheck($value('SELECT State FROM dbo.ZendaWeb_GUILD_REQUESTS WHERE Id='.$invite)==='pending','Failed acceptance rolls back invitation state');
    $pdo->exec("UPDATE dbo.MEMB_STAT SET ConnectStat=0 WHERE memb___id='alice'");
    $act('bob','Bob','accept',1,array('id'=>$invite));
    $act('ma','MasterA','rank',1,array('target'=>'Alice','rank'=>'64'));
    guildDenied(function() use($act){$act('ma','MasterA','rank',1,array('target'=>'Bob','rank'=>'64'));},'At most one Assistant Master');
    guildDenied(function() use($act){$act('ma','MasterA','rank',1,array('target'=>'Bob','rank'=>'128'));},'Cannot promote another Guild Master');
    guildDenied(function() use($act){$act('ma','MasterA','kick',1,array('target'=>'MasterA'));},'Cannot expel Guild Master');
    guildDenied(function() use($act){$act('ma','MasterA','kick',1,array('target'=>'MasterB'));},'Cannot expel another guild member');
    $act('ma','MasterA','kick',1,array('target'=>'Alice'));
    guildCheck($service->home('alice','Alice')===null,'Expelled member loses private guild view');
    guildDenied(function() use($act){$act('alice','Alice','chat',1,array('body'=>'After removal'));},'Expelled member cannot publish');
    $act('bob','Bob','leave',1);
    guildCheck((int)$value('SELECT MemberCount FROM dbo.Guild WHERE Number=1')===1,'Leaving updates guild count');
    $act('eve','Eve','join',2);
    guildCheck($service->home('eve','Eve')['guild']['G_Name']==='Beta','Open admission joins without approval');
    $act('ma','MasterA','invite',1,array('target'=>'Bob'));
    $pdo->exec("UPDATE dbo.ZendaWeb_GUILD_REQUESTS SET ExpiresAt=DATEADD(day,-1,SYSUTCDATETIME()) WHERE CharacterName='Bob' AND State='pending'");
    guildCheck(count($service->inbox('bob','Bob'))===0,'Expired invitation disappears immediately');
    $act('alice','Alice','request',1);
    $act('ma','MasterA','settings',1,array('admission'=>'invite'));
    guildCheck(count($service->inbox('alice','Alice'))===0,'Invite-only cancels existing requests');
    $act('ma','MasterA','invite',1,array('target'=>'Alice'));
    $pdo->exec("UPDATE dbo.Character SET AccountID='bob' WHERE Name='Alice'");
    guildCheck(count($service->inbox('alice','Alice'))===0 && count($service->inbox('bob','Alice'))===0,'Transferred character cannot inherit old invitation');
    $settings['native_writes_enabled']=false;
    $disabled=new Guilds($pdo,$settings,$web);
    guildDenied(function() use($disabled){$disabled->act('bob','Bob','join',array('guild'=>2));},'Native edits disabled by configuration');
    $settings['native_writes_enabled']=true; $settings['max_members']=2;
    $full=new Guilds($pdo,$settings,$web);
    guildDenied(function() use($full){$full->act('bob','Bob','join',array('guild'=>2));},'Guild capacity enforced');
    guildCheck(!$pdo->inTransaction(),'Rejected commands leave no transaction open');
    $unicode='¡Mañana habrá acción! 🛡️ 中文';
    $act('ma','MasterA','settings',1,array('admission'=>'open','description'=>$unicode,'bulletin'=>str_repeat('🛡',1000)));
    $unicodeHome=$service->home('ma','MasterA');
    guildCheck($unicodeHome['settings']['Description']===$unicode && $unicodeHome['settings']['Bulletin']===str_repeat('🛡',1000),'Unicode settings survive legacy ODBC without data loss');
    guildCheck($service->directory('Alpha',1)[0]['Description']===$unicode,'Directory preserves Unicode description');
    $act('ma','MasterA','chat',1,array('body'=>str_repeat('🛡',500)));
    guildCheck($service->home('ma','MasterA')['chat'][0]['Body']===str_repeat('🛡',500),'500 supplementary Unicode characters fit chat storage');
    $pdo->exec("UPDATE dbo.ZendaWeb_GUILD_CHAT SET CreatedAt=DATEADD(minute,-1,SYSUTCDATETIME())");
    $act('ma','MasterA','chat',1,array('body'=>'<script>alert("xss")</script> '.$unicode));
    $act('ma','MasterA','invite',1,array('target'=>'Bob','note'=>$unicode));
    guildCheck($service->inbox('bob','Bob')[0]['Note']===$unicode,'Invitations preserve Unicode');

    // Render the actual module against the isolated database, without the website bootstrap.
    define('__PATH_CONFIGS__',$root.'/includes/config/');
    define('__PATH_CLASSES__',$root.'/includes/classes/');
    define('__BASE_URL__','http://localhost/');
    $GLOBALS['guildTestPdo']=$pdo; $GLOBALS['guildTestWeb']=$web;
    function isLoggedIn() { return true; }
    function webengineConfigs() { return $GLOBALS['guildTestWeb']; }
    function csrf_field() { return '<input type="hidden" name="csrf_token" value="test-token">'; }
    class Connection { public static function Database($name) { return (object)array('db'=>$GLOBALS['guildTestPdo']); } }
    $render=function($tab,$who='MasterA',$account='ma',$language='es') use($root) {
        $GLOBALS['lang']['guilds']=require $root.'/includes/languages/'.$language.'/guilds.php';
        $_SESSION=array('username'=>$account);
        $_GET=array('tab'=>$tab,'character'=>$who); $_POST=array(); $_SERVER['REQUEST_METHOD']='GET';
        ob_start(); include $root.'/modules/usercp/guilds.php'; return ob_get_clean();
    };
    foreach(array('home'=>'Miembros','directory'=>'Buscar por nombre','inbox'=>'Invitaciones y solicitudes pendientes','chat'=>'Enviar mensaje','manage'=>'Guardar configuración') as $tab=>$expected) {
        $html=$render($tab);
        guildCheck(strpos($html,$expected)!==false && strpos($html,'No se pudo cargar')===false,'UserCP renders '.$tab.' tab');
        $dom=new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath=new DOMXPath($dom);
        guildCheck($xpath->query('//form[@method="post" and not(.//input[@name="csrf_token"])]')->length===0,'All '.$tab.' POST forms carry CSRF token');
        guildCheck($xpath->query('//form//form')->length===0,'No nested forms in '.$tab);
        if($tab==='chat') guildCheck(strpos($html,'&lt;script&gt;')!==false && strpos($html,'<script>')===false,'Chat escapes stored HTML');
    }
    guildCheck(strpos($render('manage','Eve','eve'),'Sólo el Guild Master puede administrar')!==false,'Non-master cannot render administration');
    guildCheck(strpos($render('home','Bob','bob'),'Todavía no tenés guild')!==false,'Guildless character gets onboarding view');
    guildCheck(strpos($render('create','Bob','bob'),'Crear mi guild')!==false,'Creation form available to guildless character');
    guildCheck(strpos($render('directory','Bob','bob'),'Entrar a la guild')!==false,'Open guilds offer direct admission button');
    foreach(array('en'=>'Find a guild','es'=>'Buscar guild','pt'=>'Buscar guild') as $language=>$heading) {
        $html=$render('directory','Bob','bob',$language);
        guildCheck(strpos($html,$heading)!==false,'Directory uses website language '.$language);
        guildCheck(strpos($html,'http://localhost/profile/guild/req/Alpha/')!==false,'Guild name links to public profile in '.$language);
        $dom=new DOMDocument(); @$dom->loadHTML('<?xml encoding="UTF-8">'.$html); $xp=new DOMXPath($dom);
        guildCheck($xp->query('//select[@id="wg-character"]/../button')->length===0,'Character selector has no second step in '.$language);
        guildCheck($xp->query('//*[@id="wg-panel"]')->length===1,'Panel supports partial refresh in '.$language);
        $translated=require $root.'/includes/languages/'.$language.'/guilds.php';
        guildCheck(strpos($render('create','Bob','bob',$language),htmlspecialchars($translated['Crear tu propia guild'],ENT_QUOTES,'UTF-8'))!==false,'Creation uses website language '.$language);
    }
    $GLOBALS['lang']['guilds']=require $root.'/includes/languages/es/guilds.php';
    guildDenied(function() use($act){$act('bob','Bob','create',0,array('guild_name'=>'Alpha'));},'Duplicate guild name rejected');
    guildDenied(function() use($act){$act('bob','Bob','create',0,array('guild_name'=>'Bad Name'));},'Invalid guild name rejected');
    guildDenied(function() use($act){$act('ma','MasterA','create',0,array('guild_name'=>'NewGuild'));},'Existing guild master cannot create another guild');
    $pdo->exec("UPDATE dbo.Character SET cLevel=1 WHERE Name='Bob'");
    guildDenied(function() use($act){$act('bob','Bob','create',0,array('guild_name'=>'NewGuild'));},'Creation minimum level enforced');
    $pdo->exec("UPDATE dbo.Character SET cLevel=100 WHERE Name='Bob'; UPDATE dbo.MEMB_STAT SET ConnectStat=1 WHERE memb___id='bob'");
    guildDenied(function() use($act){$act('bob','Bob','create',0,array('guild_name'=>'NewGuild'));},'Online account cannot create guild');
    guildCheck((int)$value("SELECT COUNT(*) FROM dbo.Guild WHERE G_Name='NewGuild'")===0,'Rejected creation leaves no native guild');
    $pdo->exec("UPDATE dbo.MEMB_STAT SET ConnectStat=0 WHERE memb___id='bob'");
    $act('bob','Bob','create',0,array('guild_name'=>'NewGuild','description'=>'Mi equipo'));
    $createdHome=$service->home('bob','Bob');
    guildCheck($createdHome['master'] && $createdHome['settings']['Admission']==='open','Creator becomes Guild Master with open admission by default');
    guildCheck((int)$createdHome['members'][0]['G_Status']===128 && strlen($createdHome['guild']['Mark'])===64 && (int)$createdHome['guild']['MemberCount']===1,'Creation stores master rank, native emblem and member count');
    $act('bob','Alice','join',$createdHome['guild']['Number']);
    guildCheck(count($service->home('bob','Bob')['members'])===2,'New open guild accepts member without an invitation');
    $act('alice','AltAlice','create',0,array('guild_name'=>'Private','admission'=>'invite','emblem'=>'red'));
    $privateHome=$service->home('alice','AltAlice');
    guildCheck($privateHome['settings']['Admission']==='invite','Guild can be created in invitation-only mode');
    $act('eve','Eve','leave',2);
    guildDenied(function() use($act,$privateHome){$act('eve','Eve','join',$privateHome['guild']['Number']);},'New invitation-only guild blocks free admission');
    $act('alice','AltAlice','invite',$privateHome['guild']['Number'],array('target'=>'Eve'));
    $privateInvite=$service->inbox('eve','Eve')[0]['Id'];
    $act('eve','Eve','accept',$privateHome['guild']['Number'],array('id'=>$privateInvite));
    guildCheck($service->home('eve','Eve')['guild']['G_Name']==='Private','Invitation accepted into newly created private guild');
    echo "$checks checks passed against isolated MSSQL.\n";
} finally {
    if($pdo && $pdo->inTransaction()) $pdo->rollBack();
    // The name is generated above, never supplied by config or user input.
    if($created && preg_match('/^WebEngineGuildTest_[a-f0-9]{12}$/D',$database)) {
        $server->exec('ALTER DATABASE ['.$database.'] SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
        $server->exec('DROP DATABASE ['.$database.']');
        echo "Isolated test database removed.\n";
    }
}
