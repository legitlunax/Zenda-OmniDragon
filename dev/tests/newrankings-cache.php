<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/classes/class.newrankings.php';
$directory=__DIR__.'/runtime-rankings-'.bin2hex(random_bytes(6));mkdir($directory,0700);
define('__PATH_CACHE__',$directory.'/');
class RankingCacheFixture extends NewRankings {
    public $definition;public $rows;public $fetches=0;
    public function __construct(){
        $this->definition=['slug'=>'fixture','query_type'=>'table','query_select'=>'G_Name,G_Score','query_from'=>'Guild','query_join'=>'','query_where'=>'','query_orderby'=>'G_Score DESC','results_limit'=>5,'cache_ttl'=>60,'display_template'=>'guild_list','columns_definition'=>'[{"col":"G_Score"},{"col":"G_Name"}]'];
        $this->rows=[['G_Name'=>'Alpha','G_Score'=>12],['G_Name'=>'Beta','G_Score'=>8]];
    }
    public function getBySlug($slug){return $slug===$this->definition['slug']?$this->definition:null;}
    public function fetchData($definition){++$this->fetches;return $this->rows;}
}
$checks=0;
function rankingCacheCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function loadCache($file){return json_decode(file_get_contents(__PATH_CACHE__.$file),true);}
try{
    $service=new RankingCacheFixture();$file=$directory.'/newrankings_fixture.cache';
    file_put_contents($file,time()."\nOldGuild¦99\n");
    rankingCacheCheck($service->getOrFetch('fixture')===$service->rows,'Old positional cache must be replaced');
    rankingCacheCheck($service->fetches===1,'Fetch current data during cache upgrade');
    rankingCacheCheck($service->getOrFetch('fixture')===$service->rows&&$service->fetches===1,'Repeat requests share the snapshot');
    rankingCacheCheck($service->loadFromCache('fixture')[0]['G_Name']==='Alpha','Column order changes cannot scramble cached rows');
    $service->definition['query_orderby']='G_Name ASC';$service->rows=array_reverse($service->rows);
    rankingCacheCheck($service->getOrFetch('fixture')===$service->rows&&$service->fetches===2,'Definition changes invalidate a fresh cache');
    $payload=json_decode(file_get_contents($file),true);$payload['generated_at']=time()-61;file_put_contents($file,json_encode($payload));
    $service->rows=[];rankingCacheCheck($service->getOrFetch('fixture')===[]&&$service->fetches===3,'Expired rankings can become empty');
    rankingCacheCheck($service->getOrFetch('fixture')===[]&&$service->fetches===3,'Empty cache never resurrects old guilds');
    file_put_contents($file,'{broken');rankingCacheCheck($service->getOrFetch('fixture')===[]&&$service->fetches===4,'Malformed cache is rebuilt');
    $queryDb=new class {public $sql;public function query_fetch($sql){$this->sql=$sql;return [];}};
    $reflection=new ReflectionClass(NewRankings::class);$native=$reflection->newInstanceWithoutConstructor();$mu=$reflection->getProperty('_mu');$mu->setAccessible(true);$mu->setValue($native,$queryDb);
    $definition=$service->definition;$definition['query_orderby']='G_Score DESC';$native->fetchData($definition);
    rankingCacheCheck(strpos($queryDb->sql,'ORDER BY G_Score DESC, G_Name ASC')!==false,'Guild ties have deterministic names');
    $definition['query_orderby']='G_Score DESC,G_Name DESC';$native->fetchData($definition);
    rankingCacheCheck(substr_count($queryDb->sql,'G_Name DESC')===1&&strpos($queryDb->sql,'G_Name ASC')===false,'Explicit tie ordering is preserved');

    $definitionDb=new class {
        public $reads=0;public $active=true;
        public function query_fetch($sql,$params=[]){
            ++$this->reads;
            if(strpos($sql,'WHERE id=')!==false)return [['id'=>1,'slug'=>'fixture','is_active'=>$this->active?1:0]];
            return $this->active?[['id'=>1,'slug'=>'fixture','is_active'=>1]]:[];
        }
        public function query($sql,$params=[]){$this->active=false;return true;}
    };
    $definitions=$reflection->newInstanceWithoutConstructor();$me=$reflection->getProperty('_me');$me->setAccessible(true);$me->setValue($definitions,$definitionDb);
    rankingCacheCheck(count($definitions->loadAll())===1,'Active definitions are loaded');
    $definitions->loadAll();$definitions->getBySlug('fixture');$definitions->getBySlug('fixture');
    rankingCacheCheck($definitionDb->reads===1,'Homepage and ranking data reuse one definition query');
    $definitions->toggleActive(1);
    rankingCacheCheck($definitions->loadAll()===[]&&$definitions->getBySlug('fixture')===null,'Admin mutations invalidate definition snapshots');

    $onlineDb=new class {
        public $queries=[];public $rows=[['Name'=>'alpha','cLevel'=>500],['Name'=>'Alpha','cLevel'=>400],['Name'=>'Beta','cLevel'=>300]];
        public function query_fetch($sql,$params=[]){$this->queries[]=[$sql,$params];return $this->rows;}
    };
    $mu->setValue($native,$onlineDb);file_put_contents($directory.'/online_characters.cache',json_encode(['Alpha','Beta']));
    $onlineDefinition=['query_type'=>'online','query_select'=>'Name,cLevel','query_from'=>'Character','query_orderby'=>'cLevel DESC','results_limit'=>2];
    rankingCacheCheck($native->fetchData($onlineDefinition)===[['Name'=>'Alpha','cLevel'=>400],['Name'=>'Beta','cLevel'=>300]],'Online ranking keeps exact cached names and ranking order even with case-insensitive SQL matches');
    rankingCacheCheck(strpos($onlineDb->queries[0][0],'WHERE [Name] IN (?,?) ORDER BY cLevel DESC')!==false&&$onlineDb->queries[0][1]===['Alpha','Beta'],'Only online names are requested with bound parameters');
    rankingCacheCheck(strpos($onlineDb->queries[0][0],'TOP')===false,'SQL limit cannot let differently cased matches displace online players');
    $onlineDefinition['query_from']='Character C';$native->fetchData($onlineDefinition);
    rankingCacheCheck($onlineDb->queries[1][0]==='SELECT Name,cLevel FROM Character C ORDER BY cLevel DESC'&&$onlineDb->queries[1][1]===[],'Custom online FROM expressions retain their existing query');
    file_put_contents($directory.'/online_characters.cache',json_encode(array_map(static function($i){return 'Player'.$i;},range(1,2101))));$onlineDefinition['query_from']='Character';$native->fetchData($onlineDefinition);
    rankingCacheCheck(strpos($onlineDb->queries[2][0],'WHERE')===false&&$onlineDb->queries[2][1]===[],'Large online lists stay below SQL Server parameter limits');
    file_put_contents($directory.'/online_characters.cache','[]');
    rankingCacheCheck($native->fetchData($onlineDefinition)===[]&&count($onlineDb->queries)===3,'Empty online lists avoid a database query');

    $guildDb=new class {
        public $queries=[];
        public function query_fetch($sql,$params=[]){
            $this->queries[]=[$sql,$params];
            return strpos($sql,'SELECT TOP 200')===0?[['G_Name'=>'AlphaGuild'],['G_Name'=>'NoOnline']]:[['Name'=>'alpha','G_Name'=>'AlphaGuild'],['Name'=>'Beta','G_Name'=>'ALPHAGUILD']];
        }
    };
    $mu->setValue($native,$guildDb);file_put_contents($directory.'/online_characters.cache',json_encode(['Alpha','Beta']));
    $guildDirectory=$reflection->getMethod('_guildDirectoryData');$guildDirectory->setAccessible(true);$guildRows=$guildDirectory->invoke($native);
    rankingCacheCheck($guildRows[0]['Online']===2&&$guildRows[1]['Online']===0,'Guild counts retain case-insensitive member and guild matching');
    rankingCacheCheck(strpos($guildDb->queries[1][0],'WHERE LOWER([Name]) IN (?,?)')!==false&&$guildDb->queries[1][1]===['alpha','beta'],'Guild directory only loads memberships of online characters');
    file_put_contents($directory.'/online_characters.cache','[]');$guildRows=$guildDirectory->invoke($native);
    rankingCacheCheck($guildRows[0]['Online']===0&&count($guildDb->queries)===3,'Empty online lists skip guild roster queries');

    // Tier 1 Zero-Freeze Read (`WITH (NOLOCK)`) hint injection on SQL Server
    $sqlServerHinted=$native->applyReadTierHints('SELECT TOP 50 C.Name, C.cLevel FROM Character C LEFT JOIN GuildMember GM ON GM.Name = C.Name WHERE C.CtlCode = 0 ORDER BY C.cLevel DESC', true);
    rankingCacheCheck(strpos($sqlServerHinted,'FROM Character C WITH (NOLOCK)')!==false&&strpos($sqlServerHinted,'LEFT JOIN GuildMember GM WITH (NOLOCK)')!==false,'Live SQL Server ranking reads inject Tier 1 WITH (NOLOCK) hints across FROM and JOIN clauses');
    rankingCacheCheck($native->applyReadTierHints('SELECT TOP 50 Name FROM Character ORDER BY cLevel DESC', false)==='SELECT TOP 50 Name FROM Character ORDER BY cLevel DESC','Non-MSSQL/synthetic ranking handles keep unhinted SQL untouched');
    echo "PASS: $checks isolated ranking cache checks. No database writes.\n";
}finally{
    // Only this generated test directory is removed.
    if(strpos(str_replace('\\','/',realpath($directory)),str_replace('\\','/',__DIR__).'/runtime-rankings-')!==0)throw new RuntimeException('Unsafe fixture cleanup path.');
    foreach(glob($directory.'/*') as $file)unlink($file);rmdir($directory);
}
