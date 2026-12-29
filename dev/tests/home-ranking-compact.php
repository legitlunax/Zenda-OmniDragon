<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Isolated ranking metadata/data and real template; no CMS bootstrap or I/O. */
$root=dirname(__DIR__,2);require_once $root.'/includes/backend/autoload.php';
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
use WebEngine\Backend\PublicSite\HomeRankings;
$checks=0;
function compactCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL: '.$label);++$GLOBALS['checks'];}
function config($key,$return=true){return true;}
function getPlayerClassAvatar($class,$a,$b,$css){return '<img class="'.$css.'" alt="" src="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2728%27 height=%2728%27%3E%3Crect width=%2728%27 height=%2728%27 fill=%27%232e799f%27/%3E%3C/svg%3E">';}
function returnGuildLogo($mark,$size){return '<span class="fixture-guild-mark">G</span>';}
set_error_handler(static function($severity,$message){throw new RuntimeException($message);});
$columns=[['col'=>'Name','type'=>'character_name','label'=>'Player'],['col'=>'cLevel','type'=>'number','label'=>'Level'],['col'=>'ResetCount','type'=>'number','label'=>'Resets']];
$guildColumns=[['col'=>'G_Name','type'=>'guild_name','label'=>'Guild'],['col'=>'G_Master','type'=>'text','label'=>'Master'],['col'=>'G_Score','type'=>'number','label'=>str_repeat('Guild score ',12)]];
$reader=new class{
    public array $definitions=[],$data=[];
    public function loadAll(){return $this->definitions;}
    public function rankingVisible($slug){return $slug!=='hidden';}
    public function getOrFetch($slug){if($slug==='broken')throw new RuntimeException('Unavailable synthetic ranking.');return $this->data[$slug]??[];}
};
$definition=static function($slug,$cols,$order=''){return ['slug'=>$slug,'title'=>str_repeat($slug.' ',12),'columns_definition'=>json_encode($cols),'query_orderby'=>$order];};
$reader->definitions=[$definition('resets',$columns,'C.ResetCount DESC, C.cLevel DESC'),$definition('guilds',$guildColumns,'G.G_Score DESC'),$definition('custom',[['col'=>'Name','type'=>'character_name'],['col'=>'PrivateNotes','type'=>'text'],['col'=>'AccountID','type'=>'number']]),$definition('broken',$columns),$definition('hidden',$columns),$definition('bad/route',$columns),$definition('empty',$columns),$definition('bad-number',$columns),$definition('no-columns',[])];
$reader->data['resets']=[];
for($i=0;$i<15;$i++)$reader->data['resets'][]=['Name'=>str_repeat('VeryLongPlayer',8).'<'.$i.'>','Class'=>0,'cLevel'=>400,'ResetCount'=>1234+$i];
$reader->data['guilds']=[['G_Name'=>str_repeat('GuildName',20),'G_Score'=>999999999999999999,'G_Master'=>'Private master','G_Mark'=>str_repeat('a',64)]];
$reader->data['custom']=[['Name'=>'IdentityOnly','PrivateNotes'=>'NEVER-SHOW-THIS','AccountID'=>12345]];
$reader->data['hidden']=[['Name'=>'HiddenPlayer']];
$reader->data['bad-number']=[['Name'=>'InvalidNumber','cLevel'=>['unsafe'],'ResetCount'=>null]];
$reader->data['no-columns']=[['Name'=>'FallbackName']];
$homeRankingData=(new HomeRankings(static function()use($reader){return $reader;}))->read();
$groups=$homeRankingData['groups'];
compactCheck(count($groups)===5,'Visible players, guilds and custom rankings survive independently.');
compactCheck(count($groups[0]['rows'])===10,'Homepage limits each ranking to ten rows.');
compactCheck(count($groups[0]['rows'][0]['values'])===1&&$groups[0]['rows'][0]['values'][0]['col']==='ResetCount','Leading sort statistic wins over first numeric column.');
compactCheck($groups[0]['rows'][0]['values'][0]['value']==='1,234','Score formatting is bounded and readable.');
compactCheck($groups[1]['rows'][0]['kind']==='guild'&&$groups[1]['rows'][0]['mark']===str_repeat('a',64),'Guild identity and logo prepared separately from players.');
compactCheck($groups[2]['rows'][0]['values']===[],'Unknown text and account metadata never fill score slot.');
compactCheck($groups[3]['rows'][0]['values']===[],'Malformed numeric data is omitted, not cast.');
compactCheck($groups[4]['rows'][0]['name']==='FallbackName','Missing column metadata still supports standard names.');
$homeLocale='en';$he=static function($value){return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');};
ob_start();require $root.'/templates/default/inc/modules/home-rankings.php';$rankingHtml=ob_get_clean();
$dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML('<!doctype html>'.$rankingHtml);libxml_clear_errors();$xpath=new DOMXPath($dom);
compactCheck($xpath->query('//li[count(span[contains(@class,"gb-ranking-value")])>1]')->length===0,'Real template emits at most one metric per row.');
compactCheck($xpath->query('//a[contains(@href,"profile/guild/req/")]')->length===1,'Guilds link to guild profiles.');
compactCheck($xpath->query('//a[contains(@href,"profile/player/req/")]')->length===13,'Other identities link to player profiles.');
compactCheck(strpos($rankingHtml,'NEVER-SHOW-THIS')===false&&strpos($rankingHtml,'Private master')===false,'Unselected data stays out of markup.');
compactCheck(strpos($rankingHtml,'&lt;0&gt;')!==false,'Names are escaped.');
compactCheck((new HomeRankings(static function(){throw new RuntimeException('Unavailable.');}))->read()['groups']===[],'Reader failure produces empty panel.');
if(($argv[1]??'')!=='--html'){echo 'PASS: '.$checks." compact homepage ranking checks; synthetic data only.\n";exit;}
$sheets=['vendor/bootstrap-3.4.1.css','muex-theme.css','modules.css','global-blue.css','components/home-events.css','components/home-rankings.css','site-experience.css','components/containers.css','palettes/blue.css'];
echo '<!doctype html><html data-theme-color="blue"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
foreach($sheets as $sheet)echo '<link rel="stylesheet" href="file:///'.str_replace('\\','/',$root).'/templates/default/css/'.$sheet.'">';
echo '<style>body{margin:0;background:#07101c;color:#eff6ff;font-family:Arial;--gb-line:#28435a;--gb-cyan:#54cfff;--gb-muted:#899eb4;--gb-panel:#0b1727;--gb-panel-2:#12243a;--gb-text:#eef6ff;--font-body:Arial;--font-mono:monospace}main{max-width:1100px;padding:16px;margin:auto}*{box-sizing:border-box}</style></head><body><main><section class="gb-home-grid gb-home-grid-events"><section class="gb-home-card gb-events-card" data-home-events><header><h2>Events &amp; Invasions</h2><a href="#">All events</a></header><div class="gb-events-grid">';
for($i=0;$i<8;$i++)echo '<article><img class="hk-event-art" alt=""><div><strong>'.str_repeat('Long event name ',6).'</strong><small>20:00</small><em data-event-active>Active</em></div><time><span>Starts in</span><b>123:59:59</b></time></article>';
echo '</div><p class="mu-event-zone">UTC</p><nav class="gb-events-pager"><button>Previous</button><span>1 / 4</span><button>Next</button></nav></section>'.$rankingHtml.'</section></main><script src="file:///'.str_replace('\\','/',$root).'/templates/default/js/home-rankings.js"></script>';
echo <<<'HTML'
<script>
addEventListener('load',function(){
 let checks=0;const check=(ok,label)=>{if(!ok)throw Error(label);checks++};
 try{
 const events=document.querySelector('.gb-events-card'),rankings=document.querySelector('.gb-rankings-card');
 check(Math.abs(events.getBoundingClientRect().height-rankings.getBoundingClientRect().height)<1,'Matched panel heights');
 check(document.documentElement.scrollWidth<=innerWidth,'No page overflow');
 const initial=rankings.getBoundingClientRect().height;
 document.querySelectorAll('[data-ranking-group]').forEach((group,index)=>{
   if(index)document.querySelector('[data-ranking-next]').click();
   check(!group.hidden,'Ranking switch '+index);
   check(rankings.getBoundingClientRect().height===initial,'Stable height '+index);
   check(Math.abs(events.getBoundingClientRect().height-initial)<1,'Events remains matched '+index);
   group.querySelectorAll('.gb-ranking-row').forEach(row=>{
     check(row.scrollWidth<=row.clientWidth,'Row contained');
     check(row.getBoundingClientRect().right<=rankings.getBoundingClientRect().right,'Row stays inside panel');
   });
 });
 document.querySelectorAll('.gb-events-grid article').forEach(row=>check(row.scrollWidth<=row.clientWidth,'Event contained'));
 document.title='PASS: '+checks+' homepage layout checks at '+innerWidth+'px';
 }catch(error){document.title='FAIL: '+error.message;}
});
</script></body></html>
HTML;