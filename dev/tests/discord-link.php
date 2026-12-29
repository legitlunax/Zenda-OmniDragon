<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/backend/autoload.php';
use WebEngine\Backend\Discord\Settings;
use WebEngine\Backend\Discord\Client;
use WebEngine\Backend\Discord\Links;
use WebEngine\Backend\Discord\LinkFlow;
$checks=0;
function discordCheck(bool $ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);++$checks;}
function discordThrows(callable $operation,string $class,string $message):Throwable{try{$operation();}catch(Throwable $error){discordCheck($error instanceof $class,$message);return $error;}throw new RuntimeException('Expected exception: '.$message);}
final class DiscordDatabaseFixture
{
    public array $links=[],$balances=[];
    public bool $failLink=false,$failUpdate=false;
    public function transaction(callable $operation){$snapshot=[$this->links,$this->balances];try{return $operation($this);}catch(Throwable $error){[$this->links,$this->balances]=$snapshot;throw $error;}}
    public function fetchOneOrFail(string $sql,array $parameters){
        if(strpos($sql,'SELECT points')===0)return isset($this->balances[$parameters[0]])?['points'=>$this->balances[$parameters[0]]]:null;
        foreach($this->links as $row){
            if(strpos($sql,'WHERE discord_id')!==false&&$row['discord_id']===$parameters[0])return $row;
            if(strpos($sql,'WHERE username')!==false&&strcasecmp($row['username'],$parameters[0])===0)return $row;
            if(strpos($sql,'OR username')!==false&&($row['user_id']===$parameters[0]||strcasecmp($row['username'],$parameters[1])===0))return $row;
            if(strpos($sql,'AND username')!==false&&$row['user_id']===$parameters[0]&&strcasecmp($row['username'],$parameters[1])===0)return $row;
        }
        return null;
    }
    public function executeOrFail(string $sql,array $parameters):int{
        if(strpos($sql,'INSERT INTO dbo.ZendaWeb_VOTESHOP_POINTS')===0){$this->balances[$parameters[0]]=0;return 1;}
        if(strpos($sql,'UPDATE')===0){if($this->failUpdate)throw new RuntimeException('Fixture balance failure.');$this->balances[$parameters[1]]+=$parameters[0];return 1;}
        if($this->failLink)throw new RuntimeException('Fixture mapping failure.');
        $row=array_combine(['user_id','username','discord_id','discord_username','display_name','avatar_url','linked_at','awarded_points'],$parameters);
        foreach($this->links as $existing)if($existing['user_id']===$row['user_id']||strcasecmp($existing['username'],$row['username'])===0||$existing['discord_id']===$row['discord_id'])throw new RuntimeException('Fixture uniqueness failure.');
        $this->links[$row['user_id']]=$row;return 1;
    }
}
$config=array_replace(Settings::defaults(),['client_id'=>'123456789012345678','client_secret'=>'fixture-client-secret','redirect_uri'=>'https://fixture.invalid/api/discord.php']);
$settings=new Settings($config);
discordCheck((new Settings([]))->enabled()&&!(new Settings([]))->configured()&&(new Settings([]))->rewardPoints()===50,'Default Discord reward is 50 and unavailable until app configuration.');
foreach(['https://example.com/api/discord.php','http://localhost/webengineExample/api/discord.php','http://127.0.0.1:8080/callback','http://[::1]/callback'] as $url)discordCheck(Settings::validRedirect($url),'HTTPS and loopback callbacks are allowed.');
foreach(['http://example.com/callback','https://user:secret@example.com/callback','https://example.com/callback?x=1','https://example.com/callback#fragment','javascript:alert(1)','//example.com/callback'] as $url)discordCheck(!Settings::validRedirect($url),'Unsafe callback is rejected.');
foreach([0,-1,'50',true,2100000001] as $reward)discordThrows(static function()use($config,$reward){new Settings(array_replace($config,['reward_points'=>$reward]));},DomainException::class,'Invalid rewards are rejected.');
parse_str((string)parse_url($settings->authorizeUrl(str_repeat('a',64)),PHP_URL_QUERY),$authorization);
discordCheck($authorization['scope']==='identify'&&$authorization['response_type']==='code'&&$authorization['redirect_uri']===$config['redirect_uri']&&!isset($authorization['client_secret']),'Authorization requests only identity and never disclose the secret.');
discordCheck($settings->configurationFingerprint()!==(new Settings(array_replace($config,['reward_points'=>51])))->configurationFingerprint(),'Changing configuration invalidates pending authorization fingerprints.');

$calls=[];$responseProfile=['id'=>'234567890123456789','username'=>'mu_player','global_name'=>'MU Player','avatar'=>str_repeat('a',32),'bot'=>false];
$transport=static function($method,$url,$headers,$body)use(&$calls,&$responseProfile){$calls[]=[$method,$url,$headers,$body];return ['status'=>200,'body'=>json_encode($method==='POST'?['token_type'=>'Bearer','access_token'=>'fixture-access-token','scope'=>'identify']:$responseProfile)];};
$client=new Client($settings,$transport);$profile=$client->verifiedProfile('fixture-code');
discordCheck($profile['id']===$responseProfile['id']&&$profile['username']==='mu_player'&&$profile['display_name']==='MU Player','Verified current-user response supplies the identity.');
discordCheck(count($calls)===2&&$calls[0][1]==='https://discord.com/api/oauth2/token'&&$calls[1][1]==='https://discord.com/api/v10/users/@me','Verification uses only fixed Discord OAuth and current-user endpoints.');
parse_str($calls[0][3],$tokenParameters);
discordCheck($tokenParameters['grant_type']==='authorization_code'&&$tokenParameters['client_secret']===$config['client_secret']&&$tokenParameters['redirect_uri']===$config['redirect_uri'],'Code exchange uses form credentials and the registered callback.');
discordCheck(!isset($profile['access_token'],$profile['refresh_token'],$profile['email'])&&$profile['profile_url']==='https://discord.com/users/'.$profile['id'],'Stored profile excludes tokens and email.');
discordCheck($profile['avatar_url']==='https://cdn.discordapp.com/avatars/'.$profile['id'].'/'.str_repeat('a',32).'.png?size=128','Avatar URLs are built from validated Discord data.');
$malformedClient=new Client($settings,static function(){return ['status'=>400,'body'=>'fixture-client-secret raw Discord error'];});
$error=discordThrows(static function()use($malformedClient){$malformedClient->verifiedProfile('valid-code');},RuntimeException::class,'Discord errors fail verification.');
discordCheck(strpos($error->getMessage(),'fixture-client-secret')===false&&$error->getPrevious()===null,'Provider errors cannot expose credentials through exception details.');
foreach([['id'=>'bad'],['bot'=>true],['username'=>"bad\nname"],['global_name'=>'']] as $invalid){$responseProfile=array_replace(['id'=>'234567890123456789','username'=>'mu_player','global_name'=>'MU Player'],$invalid);discordThrows(static function()use($client){$client->verifiedProfile('valid-code');},RuntimeException::class,'Malformed or bot identities cannot be linked.');}
$responseProfile=['id'=>'234567890123456789','username'=>'mu_player','global_name'=>null];
discordCheck($client->verifiedProfile('valid-code')['display_name']==='mu_player','Missing global display name falls back to the Discord username.');

$database=new DiscordDatabaseFixture();$now=1900000000;$links=new Links($database,$settings,static function()use(&$now){return $now;});
discordCheck(!$links->state(7,'Fixture')['linked']&&$links->state(7,'Fixture')['reward_points']===50,'Unlinked state exposes the configured reward.');
$database->balances[7]=9;$first=$links->link(7,'Fixture',$profile);
discordCheck($first['linked']&&$first['awarded']===50&&$first['awarded_points']===50&&$database->balances[7]===59,'First link credits 50 to the existing balance atomically.');
$before=[$database->links,$database->balances];
discordCheck($links->link(7,'Fixture',$profile)['awarded']===0&&[$database->links,$database->balances]===$before,'Repeated identical verification never awards or changes the permanent mapping.');
$otherProfile=$profile;$otherProfile['id']='345678901234567890';$otherProfile['avatar_url']='';
discordThrows(static function()use($links,$otherProfile){$links->link(7,'Fixture',$otherProfile);},DomainException::class,'Linked accounts cannot switch Discord identity.');
discordThrows(static function()use($links,$profile){$links->link(8,'Second',$profile);},DomainException::class,'One Discord identity cannot link another MU account.');
discordThrows(static function()use($links,$otherProfile){$links->link(9,'Fixture',$otherProfile);},DomainException::class,'A linked MU username cannot receive a second identity or account ID.');
$public=$links->findForAccount('Fixture');
discordCheck($public['discord_username']==='mu_player'&&!isset($public['username'],$public['user_id'],$public['awarded_points'],$public['discord_id']),'Public profiles receive only Discord display details.');
foreach(['failLink','failUpdate'] as $failure){$fixture=new DiscordDatabaseFixture();$fixture->$failure=true;$failedLinks=new Links($fixture,$settings);discordThrows(static function()use($failedLinks,$otherProfile){$failedLinks->link(9,'Failed',$otherProfile);},RuntimeException::class,'A failed mapping or balance write aborts linking.');discordCheck(!$fixture->links&&!$fixture->balances,'Failure rolls back new ledger creation, mapping and coins together.');}
$full=new DiscordDatabaseFixture();$full->balances[10]=2100000000;$fullLinks=new Links($full,$settings);
discordThrows(static function()use($fullLinks,$otherProfile){$fullLinks->link(10,'Full',$otherProfile);},DomainException::class,'A full vote balance cannot accept an uncredited permanent link.');
discordCheck(!$full->links&&$full->balances[10]===2100000000,'Balance overflow leaves the account unlinked.');
$changedLinks=new Links($database,new Settings(array_replace($config,['reward_points'=>80])));
discordCheck($changedLinks->state(7,'Fixture')['reward_points']===80&&$changedLinks->state(7,'Fixture')['awarded_points']===50&&$changedLinks->link(7,'Fixture',$profile)['awarded']===0,'Reward changes preserve the original award and cannot reward existing links twice.');

// Exercise the real root flow with synthetic sessions and a mock HTTP transport.
$flowDb=new DiscordDatabaseFixture();$flowLinks=new Links($flowDb,$settings,static function()use(&$now){return $now;});$flow=new LinkFlow($settings,$client,$flowLinks,static function()use(&$now){return $now;});
$_SESSION=[];$url=$flow->begin(21,'Flow');$pending=$_SESSION[LinkFlow::SESSION_KEY];$calls=[];
discordThrows(static function()use($flow){$flow->complete(21,'Flow',['state'=>'wrong','code'=>'valid']);},DomainException::class,'Forged OAuth state cannot verify or link.');
discordCheck(!$calls&&isset($_SESSION[LinkFlow::SESSION_KEY]),'Forged states do not consume the valid pending authorization or call Discord.');
discordThrows(static function()use($flow,$pending){$flow->complete(22,'Other',['state'=>$pending['state'],'code'=>'valid']);},DomainException::class,'Callback belongs exclusively to the initiating MU account.');
discordCheck(!$calls&&!isset($_SESSION[LinkFlow::SESSION_KEY])&&!$flowDb->links,'A mismatched MU identity consumes valid state without verification or rewards.');
$flow->begin(21,'Flow');$pending=$_SESSION[LinkFlow::SESSION_KEY];
discordThrows(static function()use($flow,$pending){$flow->complete(21,'Other',['state'=>$pending['state'],'code'=>'valid']);},DomainException::class,'A changed MU username cannot reuse the original account authorization.');
$flow->begin(21,'Flow');$pending=$_SESSION[LinkFlow::SESSION_KEY];$_SESSION[LinkFlow::SESSION_KEY]['issued_at']=$now+1;
discordThrows(static function()use($flow,$pending){$flow->complete(21,'Flow',['state'=>$pending['state'],'code'=>'valid']);},DomainException::class,'A future authorization timestamp is invalid.');
$flow->begin(21,'Flow');$pending=$_SESSION[LinkFlow::SESSION_KEY];
$changedSettings=new Settings(array_replace($config,['reward_points'=>80]));$changedFlow=new LinkFlow($changedSettings,new Client($changedSettings,$transport),new Links($flowDb,$changedSettings),static function()use(&$now){return $now;});
discordThrows(static function()use($changedFlow,$pending){$changedFlow->complete(21,'Flow',['state'=>$pending['state'],'code'=>'valid']);},DomainException::class,'Administrator changes to the pending reward invalidate authorization.');
discordCheck(!$calls&&!isset($_SESSION[LinkFlow::SESSION_KEY])&&!$flowDb->links,'Rejected bindings and setting changes do not call Discord or create links.');
$failureFlow=new LinkFlow($settings,$malformedClient,$flowLinks,static function()use(&$now){return $now;});$failureFlow->begin(21,'Flow');$pending=$_SESSION[LinkFlow::SESSION_KEY];
discordThrows(static function()use($failureFlow,$pending){$failureFlow->complete(21,'Flow',['state'=>$pending['state'],'code'=>'valid']);},RuntimeException::class,'Failed remote verification aborts callback delivery.');
discordCheck(!isset($_SESSION[LinkFlow::SESSION_KEY])&&!$flowDb->links&&!$flowDb->balances,'Remote failure consumes state while preserving game identity and balances.');
$flow->begin(21,'Flow');$pending=$_SESSION[LinkFlow::SESSION_KEY];$now+=600;
discordThrows(static function()use($flow,$pending){$flow->complete(21,'Flow',['state'=>$pending['state'],'code'=>'valid']);},DomainException::class,'Authorization expires at the 600-second boundary.');
$flow->begin(21,'Flow');$pending=$_SESSION[LinkFlow::SESSION_KEY];
discordThrows(static function()use($flow,$pending){$flow->complete(21,'Flow',['state'=>$pending['state'],'error'=>'access_denied']);},DomainException::class,'Declining consent leaves the account unlinked.');
discordCheck(!isset($_SESSION[LinkFlow::SESSION_KEY])&&!$flowDb->balances,'Cancelled consent cannot award coins or replay the nonce.');
$flow->begin(21,'Flow');$pending=$_SESSION[LinkFlow::SESSION_KEY];
$linked=$flow->complete(21,'Flow',['state'=>$pending['state'],'code'=>'valid']);
discordCheck($linked['awarded']===50&&$flowDb->balances[21]===50&&!isset($_SESSION[LinkFlow::SESSION_KEY]),'A valid verified callback links and rewards once.');
discordThrows(static function()use($flow,$pending){$flow->complete(21,'Flow',['state'=>$pending['state'],'code'=>'valid']);},DomainException::class,'Consumed callback state cannot be replayed.');
discordThrows(static function()use($flow){$flow->begin(21,'Flow');},DomainException::class,'Linked accounts cannot start a replacement OAuth link.');
discordCheck($flowDb->balances[21]===50,'Replays and replacement attempts preserve the original one-time reward.');

echo "PASS: $checks isolated Discord link checks. No real HTTP, account, or balance mutations.\n";
