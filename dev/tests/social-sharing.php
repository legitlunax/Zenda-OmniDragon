<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\SocialSharing\Campaigns;
use WebEngine\Backend\SocialSharing\Rewards;
use WebEngine\Backend\SocialSharing\Cooldown;
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Http\Request;
$checks=0;
function socialCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException('FAIL: '.$message);$checks++;}
function socialThrows(callable $fn,string $class,string $message):void{try{$fn();}catch(Throwable $error){socialCheck($error instanceof $class,$message);return;}throw new RuntimeException('No exception: '.$message);}
final class SocialFixtureDatabase
{
    public array $balances=[], $history=[];
    public bool $failHistory=false;
    public function transaction(callable $operation){$snapshot=[$this->balances,$this->history];try{return $operation($this);}catch(Throwable $error){[$this->balances,$this->history]=$snapshot;throw $error;}}
    public function fetchOneOrFail(string $sql,array $params){
        if(strpos($sql,'SELECT points')===0)return isset($this->balances[$params[0]])?['points'=>$this->balances[$params[0]]]:null;
        $matches=array_filter($this->history,static function($row)use($params){return $row['user_id']===$params[0]&&$row['platform']===$params[1];});
        usort($matches,static function($a,$b){return $b['claimed_at']<=>$a['claimed_at'];});return $matches?['claimed_at'=>$matches[0]['claimed_at']]:null;
    }
    public function executeOrFail(string $sql,array $params){
        if(strpos($sql,'INSERT INTO dbo.ZendaWeb_VOTESHOP_POINTS')===0){$this->balances[$params[0]]=0;return 1;}
        if(strpos($sql,'UPDATE')===0){$this->balances[$params[1]]+=$params[0];return 1;}
        if($this->failHistory)throw new RuntimeException('Synthetic history failure.');
        // The deployed history keeps the currency the points were granted in,
        // so a player reads the reward in the currency they were given it in.
        $this->history[]=['user_id'=>$params[0],'username'=>$params[1],'campaign_id'=>$params[2],'platform'=>$params[3],'points'=>$params[4],'claimed_at'=>$params[5],'credit_name'=>'Vote Points'];return 1;
    }
    public function fetchAllOrFail(string $sql,array $params):array{
        $rows=array_values(array_filter($this->history,static function($row)use($params){return $row['user_id']===$params[0];}));
        if(strpos($sql,'SELECT platform')===0){$result=[];foreach($rows as $row)$result[$row['platform']]=max($result[$row['platform']]??0,$row['claimed_at']);$rows=[];foreach($result as $platform=>$at)$rows[]=['platform'=>$platform,'last_at'=>$at];return $rows;}
        return array_map(static function($row){return array_intersect_key($row,array_flip(['campaign_id','platform','points','claimed_at']));},array_slice(array_reverse($rows),0,12));
    }
}
/** The reward currency name is a Community Rewards answer, not a template lookup. */
final class SocialSharingCommunityCurrency
{
    public function pointsName():string{return 'Community Coins';}
}
// The fixture owns its configuration. Reading the installed one would make
// the result depend on what this deployment currently has the community
// sharing switch set to, which an offline fixture must never do.
$post=static function(string $text):array{return ['active'=>true,'text'=>['en'=>$text.' (en)','es'=>$text.' (es)','pt'=>$text.' (pt)'],'asset_url'=>''];};
$config=['active'=>true,'campaigns'=>[[
    'id'=>'zendamu-community','title'=>'Join the ZendaMU community','url'=>'https://www.zendamu.com/','active'=>true,
    'posts'=>[
        'facebook'=>$post('Join me on ZendaMU'),
        'x'=>$post('Your next MU Online adventure starts at ZendaMU'),
        'whatsapp'=>$post('Want to play MU Online together?'),
        'telegram'=>$post('Looking for your next MU Online adventure?'),
        'reddit'=>$post('Join me on ZendaMU'),
    ],
]]];
// Pin the fixture independently of the administrator's current live reward setting.
unset($config['reward_points']);
socialCheck((new Campaigns($config))->rewardPoints()===2,'Older configurations without a reward amount keep the two-coin default.');
$config['reward_points']=2;
foreach([null,0,-1,1.5,'7',true,false,[],2100000001] as $invalid){
    $bad=$config;$bad['reward_points']=$invalid;
    socialThrows(static function()use($bad){new Campaigns($bad);},DomainException::class,'Reward amounts require a positive integer within the supported balance range.');
}
foreach([1,2100000000] as $allowed){$bounded=$config;$bounded['reward_points']=$allowed;socialCheck((new Campaigns($bounded))->rewardPoints()===$allowed,'Reward range includes its valid boundary.');}
$campaigns=new Campaigns($config);$db=new SocialFixtureDatabase();$now=1800000000;
$rewards=new Rewards($db,$campaigns,true,static function()use(&$now){return $now;});
socialCheck(count($campaigns->posts())===5,'All five supported platforms are prepared.');
socialCheck(array_column($campaigns->posts(),'platform')===['facebook','x','whatsapp','telegram','reddit'],'Sharing offers replace Instagram and TikTok with Reddit.');

// Deployed six-platform JSON is adapted in memory without rewriting its settings.
$legacyPlatforms=$config;$legacyPlatforms['reward_points']=9;
unset($legacyPlatforms['campaigns'][0]['posts']['reddit']);
$legacyPlatforms['campaigns'][0]['posts']['instagram']=$legacyPlatforms['campaigns'][0]['posts']['facebook'];
$legacyPlatforms['campaigns'][0]['posts']['tiktok']=$legacyPlatforms['campaigns'][0]['posts']['x'];
$legacyPlatforms['campaigns'][0]['posts']['facebook']['active']=false;
$legacyPlatforms['campaigns'][0]['url']='https://legacy.example/community?from=mu&language=es';
$legacyBefore=$legacyPlatforms;$normalized=Campaigns::normalize($legacyPlatforms);$legacyCampaigns=new Campaigns($legacyPlatforms);
socialCheck($legacyPlatforms===$legacyBefore&&$normalized['reward_points']===9&&$normalized['active']===$legacyBefore['active'],'Legacy normalization does not mutate input, reward amount or global status.');
foreach(['facebook','x','whatsapp','telegram'] as $platform)socialCheck($normalized['campaigns'][0]['posts'][$platform]===$legacyBefore['campaigns'][0]['posts'][$platform],'Existing captions, media and toggles are preserved: '.$platform);
socialCheck(!isset($normalized['campaigns'][0]['posts']['instagram'],$normalized['campaigns'][0]['posts']['tiktok'])&&$normalized['campaigns'][0]['posts']['reddit']['text']===$legacyBefore['campaigns'][0]['posts']['facebook']['text'],'Retired posts are removed and Reddit inherits the existing multilingual campaign content.');
socialCheck(Campaigns::normalize($normalized)===$normalized,'Platform normalization is idempotent.');
$legacyReddit=$legacyCampaigns->find('zendamu-community','reddit');
parse_str((string)parse_url($legacyReddit['share_url'],PHP_URL_QUERY),$redditParams);
socialCheck($redditParams['url']===$legacyBefore['campaigns'][0]['url']&&$legacyCampaigns->rewardPoints()===9,'A migrated Reddit offer keeps the configured public URL and reward.');
$allOff=$legacyPlatforms;foreach($allOff['campaigns'][0]['posts'] as &$post)$post['active']=false;unset($post);
socialCheck(!(Campaigns::normalize($allOff)['campaigns'][0]['posts']['reddit']['active'])&&(new Campaigns($allOff))->posts()===[],'An entirely disabled legacy campaign does not gain an enabled Reddit offer.');
$redditOff=$normalized;$redditOff['campaigns'][0]['posts']['reddit']['active']=false;
socialCheck(Campaigns::normalize($redditOff)===$redditOff&&(new Campaigns($redditOff))->find('zendamu-community','reddit')===null,'An explicitly disabled Reddit offer stays disabled.');
$unknownPlatform=$normalized;$unknownPlatform['campaigns'][0]['posts']['unknown']=$normalized['campaigns'][0]['posts']['facebook'];
socialThrows(static function()use($unknownPlatform){new Campaigns($unknownPlatform);},DomainException::class,'Normalization only removes the two retired platforms; unknown configuration remains invalid.');

$redditConfig=$config;
$redditConfig['campaigns'][0]['posts']['reddit']['text']['es']="¡Únete a ZendaMU!\n  Aventuras 🙂 & guilds";
$redditSpanish=(new Campaigns($redditConfig))->posts('es');
$redditSpanish=array_values(array_filter($redditSpanish,static function($post){return $post['platform']==='reddit';}))[0];
parse_str((string)parse_url($redditSpanish['share_url'],PHP_URL_QUERY),$redditParams);
socialCheck(strpos($redditSpanish['share_url'],'https://www.reddit.com/submit?')===0&&$redditParams['url']===$config['campaigns'][0]['url']&&$redditParams['title']==='¡Únete a ZendaMU! Aventuras 🙂 & guilds','Reddit receives the production link and localized meaningful Unicode title.');
socialCheck(strpos($redditSpanish['share_url'],'%20')!==false&&strpos($redditSpanish['share_url'],'%26')!==false&&strpos($redditSpanish['share_url'],'+')===false&&!$redditSpanish['manual'],'Reddit parameters use RFC3986 encoding and a prepared submission destination.');
$redditConfig['campaigns'][0]['posts']['reddit']['text']['en']=str_repeat('á🙂',170).' trailing text';
$longReddit=(new Campaigns($redditConfig))->find('zendamu-community','reddit');
parse_str((string)parse_url($longReddit['share_url'],PHP_URL_QUERY),$redditParams);
socialCheck(preg_match_all('/./us',$redditParams['title'])===300&&$redditParams['title']===str_repeat('á🙂',150),'Reddit titles cap at 300 Unicode characters without splitting encoded characters.');
$redditConfig['campaigns'][0]['posts']['reddit']['text']['en']=$config['campaigns'][0]['url'];
$urlOnlyReddit=(new Campaigns($redditConfig))->find('zendamu-community','reddit');
parse_str((string)parse_url($urlOnlyReddit['share_url'],PHP_URL_QUERY),$redditParams);
socialCheck($redditParams['title']===$config['campaigns'][0]['title'],'A URL-only caption uses the campaign title for the Reddit submission.');

foreach(['en','es','pt'] as $locale)foreach($campaigns->posts($locale) as $post){socialCheck(strpos($post['caption'],'https://www.zendamu.com/')!==false,'Every caption uses the production URL.');socialCheck(Campaigns::httpsUrl($post['share_url']),'Share links use HTTPS.');}
foreach(Campaigns::PLATFORMS as $platform=>$definition){
    $award=$rewards->claim(7,'Fixture','zendamu-community',$platform,true);
    socialCheck($award['awarded']===2&&$award['next_at']===$now+86400,'Two coins and a rolling 24-hour cooldown: '.$platform);
    socialThrows(static function()use($rewards,$platform){$rewards->claim(7,'Fixture','zendamu-community',$platform,true);},Cooldown::class,'Immediate duplicate cannot award: '.$platform);
}
socialCheck($db->balances[7]===10,'Five platforms credit the existing exchange balance by ten.');
$state=$rewards->state(7,'Fixture');socialCheck(count($state['history'])===5&&!isset($state['history'][0]['username']),'Private account history exposes display fields only.');
socialCheck(count(array_filter($state['posts'],static function($post){return $post['cooldown_left']===86400;}))===5,'All claimed platforms show their cooldown.');
$other=$rewards->state(8,'Second');socialCheck(!$other['history']&&$other['posts'][0]['cooldown_left']===0,'Cooldowns and history are isolated by account.');
$now+=86399;socialThrows(static function()use($rewards){$rewards->claim(7,'Fixture','zendamu-community','facebook',true);},Cooldown::class,'The final cooldown second cannot award.');
$now++;socialCheck($rewards->claim(7,'Fixture','zendamu-community','facebook',true)['balance']===12,'A new reward is available at exactly 24 hours.');
$expanded=$config;$second=$config['campaigns'][0];$second['id']='second-post';$expanded['campaigns'][]=$second;
$secondRewards=new Rewards($db,new Campaigns($expanded),true,static function()use(&$now){return $now;});
socialThrows(static function()use($secondRewards){$secondRewards->claim(7,'Fixture','second-post','facebook',true);},Cooldown::class,'A different campaign cannot bypass a platform cooldown.');
socialThrows(static function()use($rewards){$rewards->claim(7,'Fixture','zendamu-community','invalid',true);},DomainException::class,'Unknown platform rejected.');
foreach(['instagram','tiktok'] as $removed)socialThrows(static function()use($rewards,$removed){$rewards->claim(7,'Fixture','zendamu-community',$removed,true);},DomainException::class,'Removed platform cannot receive new rewards: '.$removed);
socialThrows(static function()use($rewards){$rewards->claim(7,'Fixture','unknown','facebook',true);},DomainException::class,'Unknown post rejected.');
socialThrows(static function()use($rewards){$rewards->claim(8,'Second','zendamu-community','facebook',false);},DomainException::class,'Sharing confirmation is required.');
socialThrows(static function()use($rewards){$rewards->claim(0,'','zendamu-community','facebook',true);},DomainException::class,'Invalid account rejected.');
$disabled=$config;$disabled['active']=false;
socialThrows(static function()use($db,$disabled){(new Rewards($db,new Campaigns($disabled)))->claim(8,'Second','zendamu-community','facebook',true);},DomainException::class,'Disabled rewards cannot award.');
socialThrows(static function()use($db,$campaigns){(new Rewards($db,$campaigns,false))->claim(8,'Second','zendamu-community','facebook',true);},DomainException::class,'Disabled Vote Exchange cannot award.');
$before=$db->balances;$beforeHistory=$db->history;$db->failHistory=true;
socialThrows(static function()use($rewards){$rewards->claim(8,'Second','zendamu-community','facebook',true);},RuntimeException::class,'Failed history write aborts reward.');
socialCheck($db->balances===$before&&$db->history===$beforeHistory,'History failure rolls back balance creation, reward and cooldown together.');$db->failHistory=false;
socialCheck($rewards->claim(8,'Second','zendamu-community','facebook',true)['balance']===2,'Retry after failure awards once.');
foreach(['http://example.com','javascript:alert(1)','https://user:pass@example.com','https://example.com/ bad'] as $url)socialCheck(!Campaigns::httpsUrl($url),'Unsafe URL rejected.');
$duplicate=$expanded;$duplicate['campaigns'][1]['id']=$duplicate['campaigns'][0]['id'];socialThrows(static function()use($duplicate){new Campaigns($duplicate);},DomainException::class,'Duplicate campaign IDs rejected.');

// Configuration changes affect future awards without rewriting history or cooldowns.
$customConfig=$config;$customConfig['reward_points']=7;$customDb=new SocialFixtureDatabase();$customNow=1900000000;
$customRewards=new Rewards($customDb,new Campaigns($customConfig),true,static function()use(&$customNow){return $customNow;});
$customState=$customRewards->state(27,'Custom');
socialCheck($customState['points']===7&&count(array_filter($customState['posts'],static function($post){return $post['points']===7;}))===5,'State and every prepared post expose the configured reward.');
$customAward=$customRewards->claim(27,'Custom','zendamu-community','facebook',true);
socialCheck($customAward['awarded']===7&&$customAward['balance']===7&&$customDb->history[0]['points']===7,'Custom reward is credited and recorded as actually awarded.');
$changedConfig=$customConfig;$changedConfig['reward_points']=11;
$changedRewards=new Rewards($customDb,new Campaigns($changedConfig),true,static function()use(&$customNow){return $customNow;});
$changedState=$changedRewards->state(27,'Custom');
socialCheck($changedState['points']===11&&$changedState['history'][0]['points']===7&&$changedState['posts'][0]['cooldown_left']===86400,'Changing the amount updates current offers while preserving older awards and cooldowns.');
socialThrows(static function()use($changedRewards){$changedRewards->claim(27,'Custom','zendamu-community','facebook',true);},Cooldown::class,'Changing the amount cannot bypass an existing platform cooldown.');
$changedAward=$changedRewards->claim(27,'Custom','zendamu-community','x',true);
socialCheck($changedAward['awarded']===11&&$changedAward['balance']===18&&$customDb->history[1]['points']===11,'Another available platform credits the new amount.');
$customNow+=86400;
socialCheck($changedRewards->claim(27,'Custom','zendamu-community','facebook',true)['balance']===29,'After the original cooldown expires, the new configured amount is awarded.');
socialCheck($changedRewards->state(27,'Custom')['history'][2]['points']===7,'Later claims do not rewrite historical reward amounts.');
$maxConfig=$config;$maxConfig['reward_points']=2100000000;$maxDb=new SocialFixtureDatabase();
$maxRewards=new Rewards($maxDb,new Campaigns($maxConfig),true,static function(){return 1900000000;});
socialCheck($maxRewards->claim(28,'MaxReward','zendamu-community','facebook',true)['balance']===2100000000,'The largest valid reward can fill an empty balance.');
socialThrows(static function()use($maxRewards){$maxRewards->claim(28,'MaxReward','zendamu-community','x',true);},DomainException::class,'An award exceeding the remaining balance capacity is rejected.');
socialCheck($maxDb->balances[28]===2100000000&&count($maxDb->history)===1,'A rejected oversized award changes neither balance nor cooldown history.');

// Render the real selected-template partial with synthetic balances and history.
define('access','fixture');define('__BASE_URL__','https://fixture.invalid/');
function csrf_field(){return '<input type="hidden" name="csrf_token" value="fixture-token">';}
function backend():Kernel{return $GLOBALS['socialAdminKernel'];}
// Mirrors the real helper: an empty module is the bare workspace, and callers
// that append their own query string depend on that distinction.
function admincp_base($module=''){return $module===''?__BASE_URL__.'admincp/':__BASE_URL__.'admincp/?module='.$module;}
function csrf_validate():bool{return $GLOBALS['socialAdminCsrfValid']??false;}
function message(string $type,string $text):void{$GLOBALS['socialAdminMessages'][]=['type'=>$type,'text'=>$text];}
function socialAdminRender(array $post,bool $validCsrf=true):string{
    $_SERVER['REQUEST_METHOD']=$post?'POST':'GET';$_POST=$post;$GLOBALS['socialAdminCsrfValid']=$validCsrf;$GLOBALS['socialAdminMessages']=[];
    ob_start();require dirname(__DIR__,2).'/admincp/modules/socialshares.php';return ob_get_clean();
}
foreach(['en','es','pt'] as $locale){
    $_SESSION=['language_display'=>$locale];$socialView=$rewards->state(7,'Fixture',$locale);$socialAwarded=2;$pointsName='Vote Points';
    // The page includes the commerce helpers before this fragment, and the
    // fragment reads the shared copy from them.
    require dirname(__DIR__,2).'/templates/default/inc/commerce/helpers.php';
    ob_start();require dirname(__DIR__,2).'/templates/default/inc/commerce/social-shares.php';$html=ob_get_clean();
    $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();$xpath=new DOMXPath($doc);
    socialCheck($xpath->query('//article[@data-social-card]')->length===5,'Five social cards render: '.$locale);
    socialCheck($xpath->query('//textarea[@readonly]')->length===5,'Prepared text is available without JavaScript.');
    socialCheck($xpath->query('//form[@data-social-claim]')->length===4,'Only platforms out of cooldown can claim.');
    socialCheck($xpath->query('//form[not(.//input[@name="csrf_token"])]')->length===0,'Every claim form has CSRF.');
    socialCheck($xpath->query('//form[not(.//input[@name="shared" and @required])]')->length===0,'Every claim requires confirmation.');
    socialCheck(!preg_match('/<script\b|<style\b|\bstyle\s*=/i',$html),'Social content keeps CSS and JavaScript in the template.');
}
foreach(['en','es','pt'] as $locale){
    $_SESSION=['language_display'=>$locale];$socialView=$changedRewards->state(27,'Custom',$locale);$socialAwarded=7;$pointsName='Vote Points';
    ob_start();require dirname(__DIR__,2).'/templates/default/inc/commerce/social-shares.php';$html=ob_get_clean();
    $doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();$xpath=new DOMXPath($doc);
    $intro=$xpath->query('//div[@class="commerce-section-heading"]//p')->item(0);
    socialCheck($intro!==null&&strpos($intro->textContent,'11')!==false,'Translated introduction shows the configured amount: '.$locale);
    $badges=$xpath->query('//span[@class="social-reward"]');$validBadges=0;
    foreach($badges as $badge)if(strpos($badge->textContent,'+11 Vote Points')!==false)$validBadges++;
    socialCheck($validBadges===5,'All reward badges show the configured amount: '.$locale);
    $buttons=$xpath->query('//button[contains(@class,"social-claim")]');$validButtons=0;
    foreach($buttons as $button)if(strpos($button->textContent,'11')!==false)$validButtons++;
    socialCheck($validButtons===5,'Enabled and cooldown claim buttons show the configured amount: '.$locale);
    $notice=$xpath->query('//p[@class="social-notice"]')->item(0);
    socialCheck($notice!==null&&strpos($notice->textContent,'7')!==false&&strpos($notice->textContent,'11')===false,'Success notice preserves the actual award after a configuration change: '.$locale);
    socialCheck(strpos($xpath->query('//div[@class="social-history"]')->item(0)->textContent,'+7 Vote Points')!==false,'Reward history displays its original amount: '.$locale);
}
// A saved row names the currency it was paid in; only a row saved before that
// was recorded falls back to the currency this page is currently paying out.
$namedState=$changedRewards->state(27,'Custom','en');$namedHistory=$namedState['history'];$namedHistory[1]['credit_name']='Renamed Coins';
$_SESSION=['language_display'=>'en'];$socialView=$namedState;$socialView['history']=$namedHistory;$socialAwarded=0;$pointsName='Vote Points';
ob_start();require dirname(__DIR__,2).'/templates/default/inc/commerce/social-shares.php';$html=ob_get_clean();
$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();$xpath=new DOMXPath($doc);
$cells=[];foreach($xpath->query('//div[@class="social-history"]//tbody/tr/td[2]') as $cell)$cells[]=trim($cell->textContent);
socialCheck(count($cells)===3,'Every saved sharing reward reaches the history table.');
socialCheck(($cells[1]??'')==='+11 Renamed Coins','A saved row keeps the currency name it was awarded in.');
socialCheck(($cells[0]??'')==='+11 Vote Points'&&($cells[2]??'')==='+7 Vote Points','Rows without a recorded currency name fall back to the currency this page pays out.');

// Exercise real API routing, identity and CSRF with an isolated service/configuration.
$temporary=__DIR__.'/runtime-social-'.bin2hex(random_bytes(6));mkdir($temporary.'/includes/config',0700,true);mkdir($temporary.'/includes/logs',0700,true);
try{
    $repo=new Repository($temporary.'/includes/config');$repo->save('webengine',['webengine_cms_installed'=>true,'system_active'=>true,'admins'=>[]]);$repo->save('backend',['api'=>['requests_per_minute'=>10000]]);
    $kernel=new Kernel($temporary,$repo);$kernel->services()->replace('social.rewards',static function()use($rewards){return $rewards;});
    $_SESSION=[];socialCheck($kernel->handle(new Request('GET','/me/social-shares'))->status===401,'Anonymous users cannot read social claims.');
    $_SESSION=['valid'=>true,'userid'=>9,'username'=>'ApiUser','timeout'=>time(),'csrf_token'=>str_repeat('c',64)];
    socialCheck($kernel->handle(new Request('POST','/me/social-shares/claim',['campaign'=>'zendamu-community','platform'=>'x','shared'=>true]))->status===419,'Missing CSRF cannot award.');
    $response=$kernel->handle(new Request('POST','/me/social-shares/claim',['campaign'=>'zendamu-community','platform'=>'x','shared'=>true,'userid'=>999],['X-CSRF-Token'=>str_repeat('c',64)]));
    socialCheck($response->status===200&&$db->balances[9]===2&&!isset($db->balances[999]),'The authenticated account owns the reward.');
    $response=$kernel->handle(new Request('POST','/me/social-shares/claim',['campaign'=>'zendamu-community','platform'=>'x','shared'=>true],['X-CSRF-Token'=>str_repeat('c',64)]));
    socialCheck($response->status===409&&$response->headers['Retry-After']==='86400'&&$db->balances[9]===2,'API duplicate returns conflict without extra coins.');
    socialCheck($kernel->handle(new Request('POST','/me/social-shares/claim',['campaign'=>[],'platform'=>'x','shared'=>true],['X-CSRF-Token'=>str_repeat('c',64)]))->status===422,'Malformed campaign input rejected.');
    foreach(['instagram','tiktok'] as $removed){
        $beforeBalance=$db->balances;$beforeHistory=$db->history;
        $response=$kernel->handle(new Request('POST','/me/social-shares/claim',['campaign'=>'zendamu-community','platform'=>$removed,'shared'=>true],['X-CSRF-Token'=>str_repeat('c',64)]));
        socialCheck($response->status===422&&$db->balances===$beforeBalance&&$db->history===$beforeHistory,'API rejects removed platform without awarding or writing history: '.$removed);
    }
    $customKernel=new Kernel($temporary,$repo);$customKernel->services()->replace('social.rewards',static function()use($customRewards){return $customRewards;});
    $response=$customKernel->handle(new Request('GET','/me/social-shares'));
    socialCheck($response->status===200&&$response->payload['data']['points']===7&&$response->payload['data']['posts'][0]['points']===7,'Private API reports the administrator-configured reward amount.');
    $response=$customKernel->handle(new Request('POST','/me/social-shares/claim',['campaign'=>'zendamu-community','platform'=>'telegram','shared'=>true,'points'=>999999,'reward_points'=>1,'amount'=>999999],['X-CSRF-Token'=>str_repeat('c',64)]));
    socialCheck($response->status===200&&$response->payload['data']['awarded']===7&&$customDb->balances[9]===7,'Client-supplied reward overrides cannot change the server-configured award.');

    // Render and submit the actual AdminCP controller against this temporary repository.
    $legacyConfig=$config;unset($legacyConfig['reward_points']);$repo->save('socialshares',$legacyConfig);
    $GLOBALS['socialAdminKernel']=new Kernel($temporary,$repo);$_SESSION=['username'=>'FixtureAdmin'];
    $GLOBALS['socialAdminKernel']->services()->replace('community.rewards',static function(){return new SocialSharingCommunityCurrency();});
    $html=socialAdminRender([]);$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML('<meta charset="utf-8">'.$html);libxml_clear_errors();$xpath=new DOMXPath($doc);
    socialCheck($xpath->query('//input[@name="reward_points" and @type="number" and @required and @min="1" and @max="2100000000" and @step="1" and @value="2"]')->length===1,'AdminCP renders a required bounded whole-number reward field with the older-config default.');
    socialCheck(strpos($html,'Reward (Community Coins)')!==false&&strpos($html,'Reward (Community currency)')===false,'The reward field names the currency Community Rewards actually pays.');
    socialCheck(strpos($html,'admincp/?module=voteshop')!==false,'The reward field links to the settings page that chooses the currency.');
    socialCheck(!array_key_exists('reward_points',$repo->json('socialshares')),'Rendering the administration form does not rewrite configuration.');
    socialCheck(strpos($html,'Reddit')!==false&&strpos($html,'Instagram')===false&&strpos($html,'TikTok')===false,'AdminCP configures Reddit and omits retired sharing platforms.');
    $postedCampaigns=$config['campaigns'];
    foreach($postedCampaigns as &$row){$row['active']=$row['active']?'1':'0';foreach($row['posts'] as &$post)$post['active']=$post['active']?'1':'0';unset($post);}unset($row);
    $adminPost=['save_social'=>'1','social_active'=>'1','reward_points'=>'7','campaigns'=>$postedCampaigns];
    socialAdminRender($adminPost);
    $readAdmin=static function()use($temporary):array{return (new Repository($temporary.'/includes/config'))->json('socialshares');};
    $saved=$readAdmin();
    socialCheck($saved['reward_points']===7&&$saved['active']===true&&$saved['campaigns']==$config['campaigns'],'AdminCP saves seven coins as an integer while preserving prepared content and platform settings.');
    socialCheck(($GLOBALS['socialAdminMessages'][0]['type']??'')==='success','A valid reward configuration save reports success.');
    $auditLines=explode("\n",trim(file_get_contents($temporary.'/includes/logs/backend.jsonl')));$audit=json_decode(end($auditLines),true,64,JSON_THROW_ON_ERROR);
    socialCheck($audit['action']==='social-sharing.configure'&&$audit['context']['reward_points']===7,'The administration audit records the configured award amount.');
    $configurationPath=$temporary.'/includes/config/socialshares.json';$savedBytes=file_get_contents($configurationPath);
    foreach(['0','1.5',[], '2100000001'] as $invalid){
        $badPost=$adminPost;$badPost['reward_points']=$invalid;socialAdminRender($badPost);
        socialCheck(file_get_contents($configurationPath)===$savedBytes&&($GLOBALS['socialAdminMessages'][0]['type']??'')==='error','An invalid AdminCP reward input cannot overwrite the saved configuration.');
    }
    $blockedPost=$adminPost;$blockedPost['reward_points']='9';socialAdminRender($blockedPost,false);
    socialCheck(file_get_contents($configurationPath)===$savedBytes&&($GLOBALS['socialAdminMessages'][0]['type']??'')==='error','An invalid CSRF token cannot change the configured reward.');
    $disabledPost=$adminPost;$disabledPost['social_active']='0';$disabledPost['reward_points']='3';socialAdminRender($disabledPost);
    $disabledSaved=$readAdmin();
    socialCheck($disabledSaved['active']===false&&$disabledSaved['reward_points']===3&&$disabledSaved['campaigns']==$config['campaigns'],'Disabling sharing rewards preserves the amount, captions and campaign settings.');
    socialCheck(($GLOBALS['socialAdminMessages'][0]['type']??'')==='success','A valid disabled configuration remains editable.');
}finally{
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $entry){if($entry->isDir())rmdir($entry->getPathname());else unlink($entry->getPathname());}rmdir($temporary);
}
echo 'PASS: '.$checks." social sharing checks. Synthetic accounts only; no production balance writes.\n";
