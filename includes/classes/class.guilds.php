<?php
require_once __DIR__.'/class.guildslanguage.php';
require_once dirname(__DIR__).'/backend/src/Game/Features.php';
/** Guild UserCP for verified native Guild / GuildMember schema capabilities. */
class Guilds {
    private $pdo;
    private $cfg;
    private $statusTable;
    private $nativeMappings;
    private $nativeColumns = array();
    private $webPrefix;

    public function __construct($pdo = null, $settings = null, $webConfig = null) {
        $this->cfg = $settings === null ? json_decode(file_get_contents(__PATH_CONFIGS__.'guilds.json'), true) : $settings;
        if(!is_array($this->cfg) || empty($this->cfg['active'])) throw new RuntimeException((GuildsLanguage::text('El módulo de guilds está desactivado.')));
        $memberLimit=\WebEngine\Backend\Game\Features::limit('guild_members');
        if($memberLimit!==null)$this->cfg['max_members']=min((int)($this->cfg['max_members']??$memberLimit),$memberLimit);
        $this->pdo = $pdo === null ? Connection::Database('MuOnline')->db : $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $config = $webConfig === null ? webengineConfigs() : $webConfig;
        $database = !empty($config['SQL_USE_2_DB']) ? $config['SQL_DB_2_NAME'] : $config['SQL_DB_NAME'];
        $this->nativeMappings = $this->mappingDefinitions();
        $this->statusTable = '['.str_replace(']', ']]', $database).'].dbo.'.self::identifier(self::mapped('_TBL_MS_','MEMB_STAT'));
        $use3 = !empty($config['SQL_USE_3_DB']) || !empty($config['SQL_USE_WEB_DB']);
        $db3 = (string)($config['SQL_DB_3_NAME'] ?? $config['SQL_DB_WEB_NAME'] ?? '');
        $webDatabase = $use3 && $db3 !== '' ? $db3 : (!empty($config['SQL_USE_2_DB']) ? (string)($config['SQL_DB_2_NAME'] ?? '') : (string)($config['SQL_DB_NAME'] ?? ''));
        $this->webPrefix = '['.str_replace(']', ']]', $webDatabase).'].dbo.';
        $schema = $this->one("SELECT OBJECT_ID('dbo.ZendaWeb_GUILD_AUDIT','U') AS Installed, COL_LENGTH(?,?) AS NativeSchema",array('dbo.'.$this->nativeMappings['Guild']['table'],$this->nativeMappings['Guild']['columns']['Number']));
        if(empty($schema['Installed']) || empty($schema['NativeSchema'])) throw new RuntimeException((GuildsLanguage::text('Guilds requiere instalar el script SQL del módulo en la base de MuOnline.')));
    }

    private static function identifier($value) {
        if(!is_string($value)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,127}$/D',$value)) throw new RuntimeException('Invalid guild database mapping.');
        return '['.$value.']';
    }
    private static function mapped($constant,$fallback) {
        $value=defined($constant)?constant($constant):$fallback;self::identifier($value);return $value;
    }
    private function mappingDefinitions() {
        return array(
            'Guild'=>array('table'=>self::mapped('_TBL_GUILD_','Guild'),'columns'=>array(
                'Number'=>self::mapped('_CLMN_GUILD_NUMBER_','Number'),'G_Name'=>self::mapped('_CLMN_GUILD_NAME_','G_Name'),
                'G_Master'=>self::mapped('_CLMN_GUILD_MASTER_','G_Master'),'G_Mark'=>self::mapped('_CLMN_GUILD_LOGO_','G_Mark'),
                'G_Score'=>self::mapped('_CLMN_GUILD_SCORE_','G_Score'),'G_Notice'=>self::mapped('_CLMN_GUILD_NOTICE_','G_Notice'),
                'G_Union'=>self::mapped('_CLMN_GUILD_UNION_','G_Union'))),
            'GuildMember'=>array('table'=>self::mapped('_TBL_GUILDMEMB_','GuildMember'),'columns'=>array(
                'Name'=>self::mapped('_CLMN_GUILDMEMB_CHAR_','Name'),'G_Name'=>self::mapped('_CLMN_GUILDMEMB_NAME_','G_Name'),
                'G_Level'=>self::mapped('_CLMN_GUILDMEMB_LEVEL_','G_Level'),'G_Status'=>self::mapped('_CLMN_GUILDMEMB_STATUS_','G_Status'))),
            'Character'=>array('table'=>self::mapped('_TBL_CHR_','Character'),'columns'=>array(
                'Name'=>self::mapped('_CLMN_CHR_NAME_','Name'),'AccountID'=>self::mapped('_CLMN_CHR_ACCID_','AccountID'),
                'cLevel'=>self::mapped('_CLMN_CHR_LVL_','cLevel'),'Class'=>self::mapped('_CLMN_CHR_CLASS_','Class'),
                'ResetCount'=>self::mapped('_CLMN_CHR_RSTS_','ResetCount')))
        );
    }
    /** Adapt only this class's trusted native SQL; addon tables and SQL literals keep their names. */
    private function nativeSql($sql) {
        $parts=preg_split("/('(?:[^']|'')*')/s",$sql,-1,PREG_SPLIT_DELIM_CAPTURE);
        $code='';foreach($parts as $index=>$part)$code.=($index%2===0?$part:str_repeat(' ',strlen($part)));
        $aliases=array();$primary=null;
        preg_match_all('/\b(?:FROM|JOIN|UPDATE|INTO)\s+dbo\.(GuildMember|Guild|Character)\b(?:\s+(?:AS\s+)?([A-Za-z_][A-Za-z0-9_]*))?/i',$code,$tables,PREG_SET_ORDER);
        foreach($tables as $table){
            $group=null;foreach($this->nativeMappings as $name=>$mapping)if(strcasecmp($name,$table[1])===0)$group=$name;
            if($group===null)continue;if($primary===null)$primary=$group;$aliases[$group]=$group;
            $alias=$table[2]??'';
            if($alias!==''&&!in_array(strtoupper($alias),array('WHERE','WITH','SET','ON','LEFT','INNER','JOIN','ORDER','UNION','VALUES','COLLATE','DATABASE_DEFAULT'),true))$aliases[$alias]=$group;
        }
        foreach($parts as $index=>$part){
            if($index%2!==0)continue;
            $part=preg_replace_callback('/\bAS\s+[A-Za-z_][A-Za-z0-9_]*\b|(?:\b([A-Za-z_][A-Za-z0-9_]*)\.)?\b([A-Za-z_][A-Za-z0-9_]*)\b/',function($token)use($aliases,$primary){
                if(preg_match('/^AS\s/i',$token[0]))return $token[0];
                $prefix=$token[1]??'';$field=$token[2]??'';$group=$prefix!==''?($aliases[$prefix]??null):$primary;
                if($group===null||!isset($this->nativeMappings[$group]['columns'][$field]))return $token[0];
                return ($prefix!==''?$prefix.'.':'').self::identifier($this->nativeMappings[$group]['columns'][$field]);
            },$part);
            $parts[$index]=preg_replace_callback('/\bdbo\.(GuildMember|Guild|Character)\b/i',function($table){
                foreach($this->nativeMappings as $name=>$mapping)if(strcasecmp($name,$table[1])===0)return 'dbo.'.self::identifier($mapping['table']);
                return $table[0];
            },$part);
        }
        return implode('',$parts);
    }
    private function columns($group) {
        if(!isset($this->nativeColumns[$group])) {
            $columns=$this->rows("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dbo' AND TABLE_NAME=?",array($this->nativeMappings[$group]['table']));
            $idx = array();
            foreach($columns as $col) {
                if(isset($col['COLUMN_NAME'])) $idx[strtolower($col['COLUMN_NAME'])] = $col['COLUMN_NAME'];
            }
            $this->nativeColumns[$group]=$idx;
        }
        return $this->nativeColumns[$group];
    }
    private function hasColumn($group,$alias) {
        $physical=$this->nativeMappings[$group]['columns'][$alias]??$alias;
        return isset($this->columns($group)[strtolower($physical)]);
    }
    private function insertMember($name,$guild,$master=false) {
        $columns=array('Name','G_Name');$values=array('?','?');$params=array($name,$guild);
        if($this->hasColumn('GuildMember','G_Level')){$columns[]='G_Level';$values[]=$master?'1':'0';}
        if($this->hasColumn('GuildMember','G_Status')){$columns[]='G_Status';$values[]=$master?'128':'0';}
        $this->run('INSERT INTO dbo.GuildMember ('.implode(',',$columns).') VALUES ('.implode(',',$values).')',$params);
    }
    private function guildIdentity() {
        return $this->one("SELECT COLUMNPROPERTY(OBJECT_ID(?),?,'IsIdentity') AS IsIdentity",array('dbo.'.$this->nativeMappings['Guild']['table'],$this->nativeMappings['Guild']['columns']['Number']));
    }

    public function config($key) {
        // Existing installations keep recruitment enabled until explicitly configured.
        if($key === 'recruitment_enabled') return $this->cfg[$key] ?? true;
        return $this->cfg[$key];
    }
    private function statement($sql, $params) {
        $sql = preg_replace('/(?<!\]\.)\bdbo\.(?:ZendaWeb|WEBENGINE)_GUILD_/i', $this->webPrefix.'ZendaWeb_GUILD_', $sql);
        $sql=$this->nativeSql($sql);
        // Legacy SQL Server ODBC cannot infer types reliably in subqueries and DATEADD.
        // Transfer strings as ASCII hex of UTF-16LE, independent of the ODBC ANSI codepage.
        $parts = explode('?',$sql); $typed = array_shift($parts); $bound = array();
        foreach(array_values($params) as $i=>$value) {
            $integer = is_int($value);
            if($integer) {
                $typed .= 'CAST(CAST(? AS varchar(32)) AS bigint)';
                $bound[] = (string)$value;
            } else {
                $hex = bin2hex(mb_convert_encoding((string)$value,'UTF-16LE','UTF-8'));
                // Small bindings avoid PDO_ODBC's long-data SQLParamData sequence bug.
                $chunks = $hex === '' ? array('') : str_split($hex,1000);
                $typed .= 'CONVERT(nvarchar(4000),CONVERT(varbinary(8000),'.implode('+',array_fill(0,count($chunks),'CAST(? AS varchar(1000))')).',2))';
                foreach($chunks as $chunk) $bound[] = $chunk;
            }
            $typed .= $parts[$i];
        }
        $s = $this->pdo->prepare($typed);
        foreach($bound as $i=>$value) $s->bindValue($i+1,$value,PDO::PARAM_STR);
        $s->execute();
        return $s;
    }
    private function rows($sql, $params = array()) {
        $s = $this->statement($sql,$params);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        $s->closeCursor();
        // PDO_ODBC returns numeric columns as strings. Bind native identifiers as integers.
        foreach($rows as &$row) {
            foreach($this->nativeMappings as $mapping)foreach($mapping['columns'] as $alias=>$physical)if($alias!==$physical&&array_key_exists($physical,$row)&&!array_key_exists($alias,$row))$row[$alias]=$row[$physical];
            foreach(array('Number','GuildId','Id','G_Union','G_Rival') as $key) if(isset($row[$key])) $row[$key] = (int)$row[$key];
            foreach(array('Description','Bulletin','Body','Note') as $key) if(isset($row[$key.'Utf16'])) {
                $row[$key] = mb_convert_encoding(hex2bin($row[$key.'Utf16']),'UTF-8','UTF-16LE');
                unset($row[$key.'Utf16']);
            }
        }
        unset($row);
        return $rows;
    }
    private function one($sql, $params = array()) { $r = $this->rows($sql, $params); return $r ? $r[0] : null; }
    private function run($sql, $params = array()) {
        $s = $this->statement($sql,$params); $n = $s->rowCount(); $s->closeCursor(); return $n;
    }
    public static function text($value, $max, $required = false) {
        if(!is_string($value) || !preg_match('//u', $value)) throw new DomainException((GuildsLanguage::text('Texto inválido.')));
        $value = trim($value);
        if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value) || mb_strlen($value, 'UTF-8') > $max || ($required && $value === '')) throw new DomainException((GuildsLanguage::text('Revisá el texto: máximo').' ').$max.(' '.GuildsLanguage::text('caracteres.')));
        return $value;
    }
    public static function role($status) {
        if(!\WebEngine\Backend\Game\Features::supports('guild_ranks')&&(int)$status!==128)$status=0;
        $roles = array(0=>(GuildsLanguage::text('Miembro')), 32=>'Battle Master', 64=>'Assistant Master', 128=>'Guild Master');
        return isset($roles[(int)$status]) ? $roles[(int)$status] : (GuildsLanguage::text('Miembro'));
    }
    public static function emblems() {
        return array(
            'blue'=>array((GuildsLanguage::text('Escudo azul')),'00BBBB000BBAABB00BA33AB00BA33AB00BAAAAB000BAAB00000BB00000000000'),
            'red'=>array((GuildsLanguage::text('Escudo rojo')),'0044440004455440045335400453354004555540004554000004400000000000'),
            'green'=>array((GuildsLanguage::text('Escudo verde')),'0088880008877880087337800873378008777780008778000008800000000000')
        );
    }
    private function createGuild($c, $input) {
        if(empty($this->cfg['creation_enabled'])) throw new DomainException((GuildsLanguage::text('La creación de guilds está desactivada.')));
        $name = self::text($input['guild_name'] ?? '',8,true);
        if(!preg_match('/^[A-Za-z0-9]{2,8}$/D',$name)) throw new DomainException((GuildsLanguage::text('El nombre debe tener entre 2 y 8 letras o números, sin espacios.')));
        if((int)$c['cLevel'] < (int)$this->cfg['min_create_level']) throw new DomainException((GuildsLanguage::text('Necesitás nivel').' ').(int)$this->cfg['min_create_level'].(' '.GuildsLanguage::text('para crear una guild.')));
        if($this->member($c['Name']) || $this->one('SELECT Number FROM dbo.Guild WITH (UPDLOCK,HOLDLOCK) WHERE G_Master=?',array($c['Name']))) throw new DomainException((GuildsLanguage::text('El personaje ya pertenece a una guild.')));
        if($this->one('SELECT Number FROM dbo.Guild WITH (UPDLOCK,HOLDLOCK) WHERE G_Name=?',array($name))) throw new DomainException((GuildsLanguage::text('Ya existe una guild con ese nombre.')));
        $mode = $input['admission'] ?? 'open';
        if(!in_array($mode,array('open','approval','invite'),true)) throw new DomainException((GuildsLanguage::text('Modo de ingreso inválido.')));
        $emblems = self::emblems(); $emblem = $input['emblem'] ?? 'blue';
        if(!isset($emblems[$emblem])) throw new DomainException((GuildsLanguage::text('Elegí un emblema válido.')));
        $description = self::text($input['description'] ?? '',500);
        $this->nativeGuard(array('G_Name'=>$name,'G_Master'=>$c['Name']),$c['AccountID']);
        $schema = $this->guildIdentity();
        if((int)$schema['IsIdentity'] !== 1) throw new DomainException((GuildsLanguage::text('La creación requiere Guild.Number autoincremental en este servidor.')));
        $columns=array('G_Name','G_Master','G_Mark','G_Score');$values=array('?','?','CONVERT(varbinary(32),CONVERT(varchar(64),?),2)','0');
        foreach(array('G_Count'=>'1','MemberCount'=>'1','G_Notice'=>"''",'G_Type'=>'0','G_Rival'=>'0','G_Union'=>'0','GuildPoint'=>'0') as $column=>$value)if($this->hasColumn('Guild',$column)){$columns[]=$column;$values[]=$value;}
        $this->run('INSERT INTO dbo.Guild ('.implode(',',$columns).') VALUES ('.implode(',',$values).')',array($name,$c['Name'],$emblems[$emblem][1]));
        $g = $this->one('SELECT * FROM dbo.Guild WHERE G_Name=?',array($name));
        $this->insertMember($c['Name'],$name,true);
        $this->run("INSERT INTO dbo.ZendaWeb_GUILD_SETTINGS (GuildId,GuildName,MasterName,Admission,Description,Bulletin) VALUES (?,?,?,?,?,N'')",array($g['Number'],$name,$c['Name'],$mode,$description));
        $this->run("UPDATE dbo.ZendaWeb_GUILD_REQUESTS SET State='cancelled',ResolvedAt=SYSUTCDATETIME() WHERE CharacterName=? AND State='pending'",array($c['Name']));
        $level=$this->hasColumn('GuildMember','G_Level');$status=$this->hasColumn('GuildMember','G_Status');
        $native = $this->one('SELECT g.Number,DATALENGTH(g.G_Mark) AS MarkBytes'.($level?',m.G_Level':'').($status?',m.G_Status':'').' FROM dbo.Guild g JOIN dbo.GuildMember m ON m.G_Name=g.G_Name COLLATE DATABASE_DEFAULT AND m.Name=g.G_Master COLLATE DATABASE_DEFAULT WHERE g.Number=? AND g.G_Name=? AND g.G_Master=?',array($g['Number'],$name,$c['Name']));
        if(!$native || (int)$native['MarkBytes'] !== 32 || ($level&&(int)$native['G_Level'] !== 1) || ($status&&(int)$native['G_Status'] !== 128)) throw new RuntimeException('Native guild persistence verification failed.');
        return $g;
    }
    public function characters($account) {
        return $this->rows('SELECT c.Name,c.cLevel,c.Class,m.G_Name FROM dbo.Character c LEFT JOIN dbo.GuildMember m ON m.Name=c.Name COLLATE DATABASE_DEFAULT WHERE c.AccountID=? ORDER BY c.Name', array($account));
    }
    private function character($account, $name) {
        $c = $this->one('SELECT Name,AccountID,cLevel FROM dbo.Character WITH (UPDLOCK,HOLDLOCK) WHERE AccountID=? AND Name=?', array($account,$name));
        if(!$c) throw new DomainException((GuildsLanguage::text('El personaje no pertenece a tu cuenta.')));
        return $c;
    }
    private function member($name) { return $this->one('SELECT * FROM dbo.GuildMember WITH (UPDLOCK,HOLDLOCK) WHERE Name=?',array($name)); }
    private function guild($id) {
        $g = $this->one('SELECT * FROM dbo.Guild WITH (UPDLOCK,HOLDLOCK) WHERE Number=?',array($id));
        if(!$g) throw new DomainException((GuildsLanguage::text('La guild ya no existe.')));
        return $g;
    }
    private function settings($g) {
        $s = $this->one('SELECT *,CONVERT(varchar(8000),CONVERT(varbinary(4000),Description),2) AS DescriptionUtf16,CONVERT(varchar(8000),CONVERT(varbinary(4000),Bulletin),2) AS BulletinUtf16 FROM dbo.ZendaWeb_GUILD_SETTINGS WHERE GuildId=? AND GuildName=? AND MasterName=?',array($g['Number'],$g['G_Name'],$g['G_Master']));
        return $s ?: array('Admission'=>'open','Description'=>'','Bulletin'=>'');
    }
    private function isMaster($g, $name) { return strcasecmp(trim($g['G_Master']),trim($name)) === 0; }
    private function requireMaster($g, $name) { if(!$this->isMaster($g,$name)) throw new DomainException((GuildsLanguage::text('Sólo el Guild Master puede realizar esta acción.'))); }
    private function requireMember($g, $name) {
        $m = $this->member($name);
        if(!$m || strcasecmp(trim($m['G_Name']),trim($g['G_Name'])) !== 0) throw new DomainException((GuildsLanguage::text('Necesitás pertenecer a esta guild.')));
        return $m;
    }
    private function nativeGuard($g, $account) {
        if(empty($this->cfg['native_writes_enabled'])) throw new DomainException((GuildsLanguage::text('Los cambios dentro del juego están pendientes de habilitación por el administrador. Las solicitudes, invitaciones y el chat están disponibles.')));
        // Lock account status rows until commit; an unknown status is deliberately not considered offline.
        $accounts = $this->rows('SELECT DISTINCT c.AccountID FROM dbo.Character c JOIN dbo.GuildMember m ON m.Name=c.Name COLLATE DATABASE_DEFAULT WHERE m.G_Name=? UNION SELECT AccountID FROM dbo.Character WHERE Name=? UNION SELECT CAST(? AS varchar(10)) AS AccountID',array($g['G_Name'],$g['G_Master'],$account));
        foreach($accounts as $a) {
            $s = $this->one('SELECT ConnectStat FROM '.$this->statusTable.' WITH (UPDLOCK,HOLDLOCK) WHERE memb___id=?',array($a['AccountID']));
            if(!$s || $s['ConnectStat'] === null || (int)$s['ConnectStat'] !== 0) throw new DomainException((GuildsLanguage::text('Para modificar la guild, las cuentas de todos sus miembros y del personaje afectado deben estar desconectadas del juego.')));
        }
    }
    private function joinGuild($g, $c) {
        $this->nativeGuard($g,$c['AccountID']);
        if($this->member($c['Name'])) throw new DomainException((GuildsLanguage::text('El personaje ya pertenece a una guild.')));
        if($this->one('SELECT Number FROM dbo.Guild WHERE G_Master=?',array($c['Name']))) throw new DomainException((GuildsLanguage::text('Este personaje ya es Guild Master.')));
        if((int)$c['cLevel'] < (int)$this->cfg['min_join_level']) throw new DomainException((GuildsLanguage::text('El personaje no cumple el nivel mínimo.')));
        $n = $this->one('SELECT COUNT(*) AS Total FROM dbo.GuildMember WITH (UPDLOCK,HOLDLOCK) WHERE G_Name=?',array($g['G_Name']));
        if((int)$n['Total'] >= (int)$this->cfg['max_members']) throw new DomainException((GuildsLanguage::text('La guild está completa.')));
        $this->insertMember($c['Name'],$g['G_Name']);
        $this->syncCount($g);
        $counters=array();foreach(array('G_Count','MemberCount') as $column)if($this->hasColumn('Guild',$column))$counters[]=$column;
        $select='m.Name';foreach($counters as $column)$select.=',g.'.$column;
        $native = $this->one('SELECT '.$select.' FROM dbo.GuildMember m JOIN dbo.Guild g ON g.G_Name=m.G_Name COLLATE DATABASE_DEFAULT WHERE m.Name=? AND m.G_Name=? AND g.Number=?',array($c['Name'],$g['G_Name'],$g['Number']));
        if(!$native)throw new RuntimeException('Native guild membership persistence verification failed.');
        foreach($counters as $column)if((int)$native[$column]<1)throw new RuntimeException('Native guild membership persistence verification failed.');
        $this->run("UPDATE dbo.ZendaWeb_GUILD_REQUESTS SET State='cancelled',ResolvedAt=SYSUTCDATETIME() WHERE CharacterName=? AND State='pending'",array($c['Name']));
    }
    private function syncCount($g) {
        $sets=$params=array();foreach(array('G_Count','MemberCount') as $column)if($this->hasColumn('Guild',$column)){$sets[]=$column.'=(SELECT COUNT(*) FROM dbo.GuildMember WHERE G_Name=?)';$params[]=$g['G_Name'];}
        if(!$sets)return;$params[]=$g['Number'];
        $this->run('UPDATE dbo.Guild SET '.implode(',',$sets).' WHERE Number=?',$params);
    }
    private function pending($g, $c, $kind, $note) {
        if($this->member($c['Name'])) throw new DomainException((GuildsLanguage::text('El personaje ya pertenece a una guild.')));
        if((int)$c['cLevel'] < (int)$this->cfg['min_join_level']) throw new DomainException((GuildsLanguage::text('El personaje no cumple el nivel mínimo.')));
        if($this->one("SELECT Id FROM dbo.ZendaWeb_GUILD_REQUESTS WHERE GuildId=? AND CharacterName=? AND Kind=? AND State='pending'",array($g['Number'],$c['Name'],$kind))) throw new DomainException((GuildsLanguage::text('Ya hay una solicitud o invitación pendiente de este tipo.')));
        $n = $this->one("SELECT COUNT(*) AS Total FROM dbo.ZendaWeb_GUILD_REQUESTS WHERE AccountId=? AND Kind=? AND State='pending'",array($c['AccountID'],$kind));
        if($n['Total'] >= 20) throw new DomainException((GuildsLanguage::text('Se alcanzó el límite de 20 pendientes para esta cuenta.')));
        $this->run('INSERT INTO dbo.ZendaWeb_GUILD_REQUESTS (GuildId,GuildName,MasterName,CharacterName,AccountId,Kind,Note,ExpiresAt) VALUES (?,?,?,?,?,?,?,DATEADD(day,?,SYSUTCDATETIME()))',array($g['Number'],$g['G_Name'],$g['G_Master'],$c['Name'],$c['AccountID'],$kind,self::text($note,300),(int)$this->cfg['request_days']));
    }

    /** Each command revalidates ownership, membership and master rights inside the transaction. */
    public function act($account, $name, $action, $input) {
        $allowed = array('create','join','request','invite','accept','reject','cancel','settings','leave','kick','rank','chat','delete_chat');
        if(!in_array($action,$allowed,true)) throw new DomainException((GuildsLanguage::text('Acción inválida.')));
        if($action === 'create' && empty($this->cfg['creation_enabled'])) throw new DomainException(GuildsLanguage::text('La creación de guilds está desactivada.'));
        if($action==='rank'&&!\WebEngine\Backend\Game\Features::supports('guild_ranks')&&(string)($input['rank']??'')!=='0')throw new DomainException(GuildsLanguage::text('Rango inválido.'));
        if(in_array($action,array('join','request','invite','accept'),true) && !$this->config('recruitment_enabled')) throw new DomainException(GuildsLanguage::text('El ingreso y las invitaciones a guilds desde la web están desactivados.'));
        $this->pdo->beginTransaction();
        try {
            // Serialize web commands, including cross-guild joins and per-account chat rate limits.
            $this->run("DECLARE @r int; EXEC @r=sys.sp_getapplock @Resource='WebEngine.Guilds',@LockMode='Exclusive',@LockOwner='Transaction',@LockTimeout=5000; IF @r<0 RAISERROR('Guild lock timeout',16,1);");
            $c = $this->character($account,$name);
            $g = $action === 'create' ? $this->createGuild($c,$input) : $this->guild((int)($input['guild'] ?? 0));
            $this->run("UPDATE r SET State='expired',ResolvedAt=SYSUTCDATETIME() FROM dbo.ZendaWeb_GUILD_REQUESTS r WHERE State='pending' AND (ExpiresAt<=SYSUTCDATETIME() OR NOT EXISTS(SELECT 1 FROM dbo.Guild g WHERE g.Number=r.GuildId AND g.G_Name=r.GuildName COLLATE DATABASE_DEFAULT AND g.G_Master=r.MasterName COLLATE DATABASE_DEFAULT) OR NOT EXISTS(SELECT 1 FROM dbo.Character c WHERE c.Name=r.CharacterName COLLATE DATABASE_DEFAULT AND c.AccountID=r.AccountId COLLATE DATABASE_DEFAULT))");
            $target = '';
            switch($action) {
                case 'create':
                    break;
                case 'join':
                    if($this->settings($g)['Admission'] !== 'open') throw new DomainException((GuildsLanguage::text('Esta guild no permite ingreso libre.')));
                    $this->joinGuild($g,$c);
                    break;
                case 'request':
                    if($this->settings($g)['Admission'] === 'invite') throw new DomainException((GuildsLanguage::text('Esta guild sólo admite invitaciones del Guild Master.')));
                    $this->pending($g,$c,'request',$input['note'] ?? '');
                    break;
                case 'invite':
                    $this->requireMember($g,$name); $this->requireMaster($g,$name);
                    $target = self::text($input['target'] ?? '',10,true);
                    $candidate = $this->one('SELECT Name,AccountID,cLevel FROM dbo.Character WITH (UPDLOCK,HOLDLOCK) WHERE Name=?',array($target));
                    if(!$candidate) throw new DomainException((GuildsLanguage::text('El personaje no existe.')));
                    $this->pending($g,$candidate,'invite',$input['note'] ?? '');
                    break;
                case 'accept': case 'reject': case 'cancel':
                    $r = $this->one("SELECT * FROM dbo.ZendaWeb_GUILD_REQUESTS WHERE Id=? AND GuildId=? AND State='pending'",array((int)($input['id'] ?? 0),$g['Number']));
                    if(!$r) throw new DomainException((GuildsLanguage::text('La solicitud ya fue resuelta o venció.')));
                    $owner = strcasecmp($r['AccountId'],$account) === 0 && strcasecmp($r['CharacterName'],$name) === 0;
                    if(($r['Kind'] === 'invite' && $action !== 'cancel') || ($r['Kind'] === 'request' && $action === 'cancel')) {
                        if(!$owner) throw new DomainException((GuildsLanguage::text('No podés gestionar esta solicitud.')));
                    } else { $this->requireMember($g,$name); $this->requireMaster($g,$name); }
                    $target = $r['CharacterName'];
                    if($action === 'accept') $this->joinGuild($g,$this->character($r['AccountId'],$target));
                    $state = $action === 'accept' ? 'accepted' : ($action === 'cancel' ? 'cancelled' : 'rejected');
                    $this->run('UPDATE dbo.ZendaWeb_GUILD_REQUESTS SET State=?,ResolvedAt=SYSUTCDATETIME() WHERE Id=?',array($state,$r['Id']));
                    break;
                case 'settings':
                    $this->requireMember($g,$name); $this->requireMaster($g,$name);
                    $mode = $input['admission'] ?? '';
                    if(!in_array($mode,array('open','approval','invite'),true)) throw new DomainException((GuildsLanguage::text('Modo de ingreso inválido.')));
                    $this->run('DELETE FROM dbo.ZendaWeb_GUILD_SETTINGS WHERE GuildId=?',array($g['Number']));
                    $this->run('INSERT INTO dbo.ZendaWeb_GUILD_SETTINGS (GuildId,GuildName,MasterName,Admission,Description,Bulletin) VALUES (?,?,?,?,?,?)',array($g['Number'],$g['G_Name'],$g['G_Master'],$mode,self::text($input['description'] ?? '',500),self::text($input['bulletin'] ?? '',1000)));
                    if($mode === 'invite') $this->run("UPDATE dbo.ZendaWeb_GUILD_REQUESTS SET State='cancelled',ResolvedAt=SYSUTCDATETIME() WHERE GuildId=? AND Kind='request' AND State='pending'",array($g['Number']));
                    break;
                case 'leave': case 'kick': case 'rank':
                    $this->requireMember($g,$name);
                    $target = $action === 'leave' ? $name : self::text($input['target'] ?? '',10,true);
                    if($action !== 'leave') $this->requireMaster($g,$name);
                    if($this->isMaster($g,$target)) throw new DomainException((GuildsLanguage::text('El Guild Master no puede abandonar la guild ni cambiar su propio rango desde la web.')));
                    $this->requireMember($g,$target);
                    $tc = $this->one('SELECT AccountID FROM dbo.Character WHERE Name=?',array($target));
                    if(!$tc) throw new DomainException((GuildsLanguage::text('El personaje no existe.')));
                    $this->nativeGuard($g,$tc['AccountID']);
                    if($action === 'rank') {
                        if(!$this->hasColumn('GuildMember','G_Status')) throw new DomainException((GuildsLanguage::text('Los rangos de guild no están disponibles en este servidor.')));
                        $rank = (string)($input['rank'] ?? '');
                        if(!in_array($rank,array('0','32','64'),true)) throw new DomainException((GuildsLanguage::text('Rango inválido.')));
                        $count = $this->one('SELECT COUNT(*) AS Total FROM dbo.GuildMember WHERE G_Name=? AND G_Status=? AND Name<>?',array($g['G_Name'],(int)$rank,$target));
                        if(($rank === '64' && $count['Total'] >= 1) || ($rank === '32' && $count['Total'] >= (int)$this->cfg['max_battle_masters'])) throw new DomainException((GuildsLanguage::text('No hay cupos para ese rango.')));
                        $this->run('UPDATE dbo.GuildMember SET G_Status=? WHERE Name=? AND G_Name=?',array((int)$rank,$target,$g['G_Name']));
                    } else {
                        $this->run('DELETE FROM dbo.GuildMember WHERE Name=? AND G_Name=?',array($target,$g['G_Name']));
                        $this->syncCount($g);
                    }
                    break;
                case 'chat':
                    $this->requireMember($g,$name);
                    $body = self::text($input['body'] ?? '',500,true);
                    $recent = $this->one('SELECT TOP 1 Id FROM dbo.ZendaWeb_GUILD_CHAT WHERE AccountId=? AND CreatedAt>DATEADD(second,?,SYSUTCDATETIME())',array($account,-max(1,(int)$this->cfg['chat_cooldown_seconds'])));
                    if($recent) throw new DomainException((GuildsLanguage::text('Esperá unos segundos antes de enviar otro mensaje.')));
                    $this->run('INSERT INTO dbo.ZendaWeb_GUILD_CHAT (GuildId,CharacterName,AccountId,Body) VALUES (?,?,?,?)',array($g['Number'],$name,$account,$body));
                    break;
                case 'delete_chat':
                    $this->requireMember($g,$name);
                    $msg = $this->one('SELECT * FROM dbo.ZendaWeb_GUILD_CHAT WHERE Id=? AND GuildId=? AND DeletedAt IS NULL',array((int)($input['id'] ?? 0),$g['Number']));
                    if(!$msg || (!$this->isMaster($g,$name) && (strcasecmp($msg['AccountId'],$account) !== 0 || strcasecmp($msg['CharacterName'],$name) !== 0))) throw new DomainException((GuildsLanguage::text('No podés eliminar este mensaje.')));
                    $this->run('UPDATE dbo.ZendaWeb_GUILD_CHAT SET DeletedAt=SYSUTCDATETIME() WHERE Id=?',array($msg['Id']));
                    break;
            }
            if($action !== 'chat') $this->run('INSERT INTO dbo.ZendaWeb_GUILD_AUDIT (GuildId,Actor,Action,Target) VALUES (?,?,?,?)',array($g['Number'],$name,$action,$target));
            $this->pdo->commit();
        } catch(Exception $e) {
            if($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function directory($search, $page) {
        $search = self::text($search,30);
        $search = str_replace(array('[','%','_'),array('[[]','[%]','[_]'),$search);
        $start = (max(1,min(10000,(int)$page))-1)*12;
        return $this->rows("SELECT * FROM (SELECT g.Number,g.G_Name,g.G_Master,g.G_Score,CONVERT(varchar(64),g.G_Mark,2) AS Mark,COALESCE(s.Admission,'open') AS Admission,CONVERT(varchar(8000),CONVERT(varbinary(4000),COALESCE(s.Description,N'')),2) AS DescriptionUtf16,(SELECT COUNT(*) FROM dbo.GuildMember m WHERE m.G_Name=g.G_Name COLLATE DATABASE_DEFAULT) AS Members,ROW_NUMBER() OVER(ORDER BY g.G_Score DESC,g.G_Name) AS RowNum FROM dbo.Guild g LEFT JOIN dbo.ZendaWeb_GUILD_SETTINGS s ON s.GuildId=g.Number AND s.GuildName=g.G_Name COLLATE DATABASE_DEFAULT AND s.MasterName=g.G_Master COLLATE DATABASE_DEFAULT WHERE g.G_Name LIKE ?) d WHERE RowNum>? AND RowNum<=? ORDER BY RowNum",array('%'.$search.'%',$start,$start+13));
    }
    public function inbox($account,$name) {
        return $this->rows("SELECT TOP 40 r.*,CONVERT(varchar(8000),CONVERT(varbinary(4000),r.Note),2) AS NoteUtf16 FROM dbo.ZendaWeb_GUILD_REQUESTS r JOIN dbo.Guild g ON g.Number=r.GuildId AND g.G_Name=r.GuildName COLLATE DATABASE_DEFAULT AND g.G_Master=r.MasterName COLLATE DATABASE_DEFAULT JOIN dbo.Character c ON c.Name=r.CharacterName COLLATE DATABASE_DEFAULT AND c.AccountID=r.AccountId COLLATE DATABASE_DEFAULT WHERE r.AccountId=? AND r.CharacterName=? AND r.State='pending' AND r.ExpiresAt>SYSUTCDATETIME() ORDER BY r.Id DESC",array($account,$name));
    }
    public function home($account,$name,$before=0) {
        // Keep authorization and private reads in one transaction to prevent removal/read races.
        $this->pdo->beginTransaction();
        try {
            $this->character($account,$name);
            $m = $this->member($name);
            if(!$m) { $this->pdo->commit(); return null; }
            $g = $this->one('SELECT *,CONVERT(varchar(64),G_Mark,2) AS Mark FROM dbo.Guild WITH (HOLDLOCK) WHERE G_Name=?',array($m['G_Name']));
            if(!$g) { $this->pdo->commit(); return null; }
            $data = array('guild'=>$g,'settings'=>$this->settings($g),'master'=>$this->isMaster($g,$name));
            $statusSelect = $this->hasColumn('GuildMember','G_Status')
                ? 'm.G_Status'
                : ($this->hasColumn('GuildMember','G_Level') ? '(CASE WHEN m.G_Level=1 THEN 128 ELSE 0 END) AS G_Status' : '0 AS G_Status');
            $statusOrder = $this->hasColumn('GuildMember','G_Status')
                ? 'm.G_Status DESC,m.Name'
                : ($this->hasColumn('GuildMember','G_Level') ? 'm.G_Level DESC,m.Name' : 'm.Name');
            $resetSelect = $this->hasColumn('Character','ResetCount')
                ? 'c.ResetCount'
                : ($this->hasColumn('Character','Resets') ? 'c.Resets AS ResetCount' : '0 AS ResetCount');
            $data['members'] = $this->rows('SELECT m.Name,'.$statusSelect.',c.cLevel,c.Class,'.$resetSelect.' FROM dbo.GuildMember m LEFT JOIN dbo.Character c ON c.Name=m.Name COLLATE DATABASE_DEFAULT WHERE m.G_Name=? ORDER BY '.$statusOrder,array($g['G_Name']));
            $data['relations']=array();
            if(\WebEngine\Backend\Game\Features::supports('guild_unions')&&$this->hasColumn('Guild','G_Union')&&$this->hasColumn('Guild','G_Rival'))$data['relations']=$this->rows('SELECT G_Name,Number,G_Union FROM dbo.Guild WHERE (Number=? OR (G_Union<>0 AND (G_Union=? OR G_Union=?)) OR Number=?) AND Number<>?',array($g['G_Union'],$g['G_Union'],$g['Number'],$g['G_Rival'],$g['Number']));
            // Optional native relationships/counters keep the established presentation shape.
            foreach(array('G_Union','G_Rival','GuildPoint') as $field)if(!isset($data['guild'][$field]))$data['guild'][$field]=0;
            $data['chat'] = $this->rows('SELECT TOP 31 Id,CharacterName,AccountId,CONVERT(varchar(8000),CONVERT(varbinary(4000),Body),2) AS BodyUtf16,CreatedAt FROM dbo.ZendaWeb_GUILD_CHAT WHERE GuildId=? AND DeletedAt IS NULL AND (?=0 OR Id<?) ORDER BY Id DESC',array($g['Number'],(int)$before,(int)$before));
            $data['requests'] = $data['master'] ? $this->rows("SELECT TOP 100 r.*,CONVERT(varchar(8000),CONVERT(varbinary(4000),r.Note),2) AS NoteUtf16 FROM dbo.ZendaWeb_GUILD_REQUESTS r JOIN dbo.Character c ON c.Name=r.CharacterName COLLATE DATABASE_DEFAULT AND c.AccountID=r.AccountId COLLATE DATABASE_DEFAULT WHERE r.GuildId=? AND r.GuildName=? AND r.MasterName=? AND r.State='pending' AND r.ExpiresAt>SYSUTCDATETIME() ORDER BY r.Id DESC",array($g['Number'],$g['G_Name'],$g['G_Master'])) : array();
            $data['audit'] = $data['master'] ? $this->rows('SELECT TOP 30 Actor,Action,Target,CreatedAt FROM dbo.ZendaWeb_GUILD_AUDIT WHERE GuildId=? ORDER BY Id DESC',array($g['Number'])) : array();
            $this->pdo->commit(); return $data;
        } catch(Exception $e) { if($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }
}
