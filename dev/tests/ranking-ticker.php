<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/classes/class.newrankings.php';
class TickerRankingsFixture extends NewRankings {
    public $definitions=[];public $snapshots=[];public $reads=[];
    public function __construct(){}
    public function loadAll(){return $this->definitions;}
    public function getOrFetch($slug){$this->reads[]=$slug;if($slug==='unavailable')throw new RuntimeException('Fixture unavailable.');return $this->snapshots[$slug]??[];}
}
$checks=0;
function tickerCheck($ok,$message){global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
$rankings=new TickerRankingsFixture();
foreach(['guilds','levels','empty','resets','unavailable','invalid'] as $slug)$rankings->definitions[]=['slug'=>$slug,'title'=>ucfirst($slug),'display_template'=>$slug==='guilds'?'guild_list':'simple_list','columns_definition'=>'[]'];
$rankings->snapshots=['guilds'=>[['G_Name'=>'WinningGuild'],['G_Name'=>'SecondGuild']], 'levels'=>[['Name'=>'Champion','AccountID'=>'PRIVATE-ACCOUNT'],['Name'=>'RunnerUp']], 'resets'=>[['Name'=>'ResetWinner']], 'invalid'=>[['Name'=>['invalid']]]];
$entries=$rankings->tickerLeaders();
tickerCheck(count($entries)===4,'Only populated valid rankings and the Hall of Fame feature are listed.');
tickerCheck(array_column($entries,'name')===['WinningGuild','Champion','ResetWinner','Champion'],'Leaders preserve the published first-place ordering without inventing scores.');
tickerCheck($entries[0]['guild']===true&&$entries[1]['guild']===false,'Guild and player winners are distinguished.');
tickerCheck($entries[3]['fame']===true&&$entries[3]['slug']==='hall-of-fame'&&$entries[3]['title']==='Levels','Hall of Fame matches its first featured player champion, never a guild.');
tickerCheck(strpos(json_encode($entries),'PRIVATE-ACCOUNT')===false,'Private account fields never enter the public ticker.');
tickerCheck($rankings->reads===['guilds','levels','empty','resets','unavailable','invalid'],'Each active ranking snapshot is read once and individual failures do not hide others.');
$rankings->snapshots=[];tickerCheck($rankings->tickerLeaders()===[],'Empty ranking data does not invent winners.');
$rankings->definitions=[$rankings->definitions[0]];$rankings->snapshots=['guilds'=>[['G_Name'=>'GuildOnly']]];
tickerCheck(count($rankings->tickerLeaders())===1,'Guild-only rankings cannot invent a Hall of Fame player.');
echo 'PASS: '.$checks.' ranking ticker checks. Isolated snapshots only.'.PHP_EOL;
