<?php
declare(strict_types=1);
namespace WebEngine\Backend\Modules;
use WebEngine\Backend\Http\Request;
use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Http\Exception;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\SocialSharing\Cooldown;
final class SocialSharingModule implements ModuleInterface
{
    public function manifest(): array { return ['id'=>'social-sharing','name'=>'Social sharing rewards','version'=>'1.0.0','api_version'=>1,'required'=>false,'depends'=>['system'],'description'=>'Prepared posts and goodwill rewards using the Community Rewards balance.']; }
    public function register(Kernel $k): void
    {
        $k->router()->add('GET','/me/social-shares',static function(Request $r)use($k):Response{
            $user=$k->identity()->user();
            try{return Response::data($k->services()->get('social.rewards')->state((int)$user['id'],$user['username'],(string)($_SESSION['language_display']??'en')));}
            catch(\DomainException $error){throw new Exception(422,$error->getMessage());}
        },'session');
        $k->router()->add('POST','/me/social-shares/claim',static function(Request $r)use($k):Response{
            $user=$k->identity()->user();
            try{return Response::data($k->services()->get('social.rewards')->claim((int)$user['id'],$user['username'],$r->string('campaign'),$r->string('platform'),$r->boolean('shared')));}
            catch(Cooldown $error){throw new Exception(409,$error->getMessage(),['Retry-After'=>(string)$error->seconds]);}
            catch(\DomainException $error){throw new Exception(422,$error->getMessage());}
        },'session',['campaign'=>'string','platform'=>'string','shared'=>'boolean']);
    }
}
