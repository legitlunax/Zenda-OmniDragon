<?php
require_once dirname(__DIR__).'/inc/module-workspace.php';
if(defined('__PATH_ADMINCP_MODULES__')&&empty($GLOBALS['admin_module_workspace_rendering'])){adminmodules_render('discordlink');return;}
if(!defined('access')||access!=='admincp'){http_response_code(404);exit;}
if(!isLoggedIn()||!admincp_allowed('discordlink')){http_response_code(403);exit;}
require_once dirname(__DIR__).'/inc/actions.php';
require_once dirname(__DIR__).'/inc/configuration.php';

use WebEngine\Backend\Discord\Settings;

$discordConfig=array_replace(Settings::defaults(),backend()->config()->json('discordlink',Settings::defaults()));
$currentCallback=__BASE_URL__.'api/discord/callback.php';
if(isset($_POST['save_discord'])){
    try{
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'||!csrf_validate())throw new DomainException('Invalid request token. Reload this page and submit the form again.');
        $active=admincfg_bool($_POST['discord_active']??null,'Discord linking status');
        $reward=admincfg_integer($_POST['reward_points']??null,'One-time reward',1,Settings::MAX_REWARD_POINTS);
        $clientId=admincfg_text($_POST['client_id']??'','Client ID',20,false);
        $mode=admincfg_choice($_POST['callback_mode']??null,'callback location',['current','custom']);
        $callback=$mode==='current'?$currentCallback:admincfg_text($_POST['custom_callback']??'','Callback URL',500);
        $callbackPath=parse_url($callback,PHP_URL_PATH);
        if(!is_string($callbackPath)||!preg_match('~/api/discord/callback\.php\z~D',$callbackPath))throw new DomainException('The callback must end with /api/discord/callback.php. A homepage URL cannot complete Discord linking.');
        $clear=admincfg_choice($_POST['clear_secret']??'0','clear client secret',['0','1']);
        $replacement=$_POST['client_secret']??'';
        if(!is_string($replacement))throw new DomainException('The client secret must be text.');
        // Preserve a saved secret under the configuration lock, never through a rendered input.
        $discordConfig=backend()->config()->update('discordlink',static function(array $stored)use($active,$reward,$clientId,$callback,$clear,$replacement):array{
            $stored=array_replace(Settings::defaults(),$stored);
            $updated=['active'=>$active,'reward_points'=>$reward,'client_id'=>$clientId,'client_secret'=>$clear==='1'?'':admincfg_secret($replacement,$stored['client_secret'],'Client secret',512),'redirect_uri'=>$callback];
            Settings::validate($updated);
            return $updated;
        },Settings::defaults());
        try{backend()->logger()->audit('discord.configure',(string)$_SESSION['username'],'discordlink',['enabled'=>$active,'reward_points'=>$reward]);}catch(Throwable $ignored){}
        message('success','Discord settings saved. Previously awarded rewards and permanent links are preserved.');
    }catch(DomainException $error){message('error',admincp_e($error->getMessage()));}
    catch(Throwable $error){message('error','Could not save Discord settings. Reload the page and try again.');try{backend()->logger()->error(bin2hex(random_bytes(8)),$error);}catch(Throwable $ignored){}}
}
$discordReady=(new Settings($discordConfig))->configured();
$savedCallback=(string)$discordConfig['redirect_uri'];
$callbackMode=$savedCallback===''||$savedCallback===$currentCallback?'current':'custom';
$shownCallback=$savedCallback!==''?$savedCallback:$currentCallback;
$communityCurrency='Community currency';
try{$communityCurrency=backend()->services()->get('community.rewards')->pointsName();}catch(Throwable $error){message('error',admincp_e($error->getMessage()));}
?>
<h1 class="page-header">Community Rewards &mdash; Discord linking</h1>
<section class="card admin-config-card"><div class="card-body">
    <div class="d-flex align-items-center justify-content-between mb-2"><h2 class="h5 mb-0">Discord application</h2><span class="badge <?php echo $discordReady&&$discordConfig['active']?'bg-success':'bg-secondary'; ?>"><?php echo $discordReady?($discordConfig['active']?'Ready':'Disabled'):'Setup required'; ?></span></div>
    <div class="small mb-3">In Discord Developer Portal, open <strong>OAuth2 &rarr; Redirects</strong> and register the exact callback below. Linking requests only <strong>identify</strong>. Start from the website's Discord button; no generated authorization URL is needed.</div>
    <form method="post" action="" autocomplete="off">
        <?php echo csrf_field(); ?>
        <div class="admin-config-grid">
            <?php
            echo admincfg_field('discord_active','Discord linking','',admincfg_select('discord_active',['1'=>'Enabled','0'=>'Disabled'],$discordConfig['active']?'1':'0',false));
            echo admincfg_field('reward_points','One-time reward ('.$communityCurrency.')','Uses the currency selected in Community Rewards settings.',admincfg_input('reward_points',$discordConfig['reward_points'],'number',['min'=>1,'max'=>Settings::MAX_REWARD_POINTS,'step'=>1,'required'=>true]));
            echo admincfg_field('client_id','Application client ID','',admincfg_input('client_id',$discordConfig['client_id'],'text',['maxlength'=>20,'inputmode'=>'numeric','pattern'=>'[1-9][0-9]{16,19}']));
            echo admincfg_field('client_secret','Client secret','Blank keeps the saved secret.',admincfg_input('client_secret','','password',['maxlength'=>512,'autocomplete'=>'new-password','placeholder'=>$discordConfig['client_secret']!==''?'Secret saved':'Enter application secret']));
            echo admincfg_field('callback_mode','Callback location','',admincfg_select('callback_mode',['current'=>'Use this website','custom'=>'Use a different website URL'],$callbackMode,false));
            echo admincfg_field('custom_callback','Different website callback URL','HTTPS required outside localhost.',admincfg_input('custom_callback',$callbackMode==='custom'?$savedCallback:'','url',['maxlength'=>500,'placeholder'=>'https://your-server.com/api/discord/callback.php']));
            echo admincfg_field('registered_callback','Callback to register in Discord','Paste this into the application\'s OAuth2 redirects.',admincfg_input('registered_callback',$shownCallback,'url',['readonly'=>true]));
            ?>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
            <button class="btn btn-primary" type="submit" name="save_discord" value="1">Save Discord settings</button>
            <a href="https://discord.com/developers/applications" target="_blank" rel="noopener noreferrer">Open Discord applications</a>
            <label class="small mb-0"><input type="checkbox" name="clear_secret" value="1"> Clear saved secret</label>
        </div>
    </form>
    <p class="small mt-3 mb-0">Verified linking awards points once. One Discord account per game account; links are permanent. Discord identity is public on all character profiles.</p>
</div></section>
