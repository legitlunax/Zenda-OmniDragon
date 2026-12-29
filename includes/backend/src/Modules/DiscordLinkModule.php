<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Kernel;
final class DiscordLinkModule implements ModuleInterface
{
    public function manifest():array { return ['id'=>'discord-link','name'=>'Discord community rewards','version'=>'1.0.0','api_version'=>1,'required'=>false,'depends'=>['system'],'description'=>'Verified permanent Discord identity and a one-time Community Rewards award.']; }
    public function register(Kernel $kernel):void
    {
        $kernel->router()->add('GET','/me/discord-link',static function()use($kernel):Response {
            $user=$kernel->identity()->user();
            return Response::data($kernel->services()->get('discord.links')->state((int)$user['id'],$user['username']));
        },'session');
        $kernel->router()->add('POST','/me/discord-link/start',static function(Request $request)use($kernel):Response {
            $user=$kernel->identity()->user();
            if(empty($kernel->config()->json('voteshop')['active']))throw new Exception(503,'Community Rewards is unavailable.');
            if(!$request->boolean('confirm_permanent'))throw new Exception(422,'Confirm the permanent, public Discord link before continuing.');
            $kernel->services()->get('rate_limiter')->consume('discord-start:'.$user['id'],10,600);
            try { return Response::data(['authorization_url'=>$kernel->services()->get('discord.flow')->begin((int)$user['id'],$user['username'])]); }
            catch(\DomainException $error) { throw new Exception(422,$error->getMessage()); }
        },'session',['confirm_permanent'=>'boolean']);
    }
}
