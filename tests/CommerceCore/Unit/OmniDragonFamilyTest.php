<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\ModuleInterface;
use WebEngine\Backend\Modules\Registry;
use WebEngine\Backend\Omniversal\OmniversalSdk;

return static function(callable $check,callable $throws):void {
    $root=sys_get_temp_dir().'/omni-family-'.bin2hex(random_bytes(8));
    mkdir($root,0700,true);
    $unused=static function(){throw new LogicException('Unexpected data resolution.');};
    try {
        $config=new Repository($root);
        // A deployment may still carry the retired lifecycle list; it must stay inert.
        $config->save('backend',['modules'=>['disabled'=>['listed','anchor']]]);
        $kernel=new Kernel($root,$config);
        $kernel->services()->replace('connections',$unused);
        $registry=new Registry($kernel);$executed=[];
        $module=static function(string $id,bool $required,array $depends=[])use(&$executed):ModuleInterface {
            return new class($id,$required,$depends,$executed) implements ModuleInterface {
                private string $id;private bool $required;private array $depends;private $executed;
                public function __construct($id,$required,$depends,&$executed){$this->id=$id;$this->required=$required;$this->depends=$depends;$this->executed=&$executed;}
                public function manifest():array{return ['id'=>$this->id,'name'=>ucfirst($this->id),'api_version'=>1,'required'=>$this->required,'depends'=>$this->depends,'enabled'=>false,'registered'=>true,'secret'=>'must not project'];}
                public function register(Kernel $kernel):void{$this->executed[]=$this->id;}
            };
        };
        $registry->add($module('anchor',true));
        $registry->add($module('commerce-child',false,['anchor']));
        $registry->add($module('listed',false));
        $calls=0;
        $sdk=new OmniversalSdk($unused,$unused,null,null,null,null,static function()use($registry,&$calls){++$calls;return $registry;});
        $check($calls===0,'Family composition stays lazy.');
        $before=$sdk->family();
        $check($before['guardian']['name']==='OmniDragon'&&$before['guardian']['role']==='guardian','Family names its coordinator.');
        $check($before['scope']==='registered_backend_modules'&&!$before['grants_authority'],'Family scope is explicit and grants no privilege.');
        $members=array_column($before['members'],null,'id');
        $check(count($members)===3&&$executed===[],'Inspection reports actual registry without booting modules.');
        $check($members['anchor']['enabled']&&!$members['anchor']['registered'],'Required module enabled state ignores forged manifest flags.');
        $check($members['listed']['enabled']&&!$members['listed']['registered'],'A member listed in a stale disabled list stays visible and active.');
        $check($members['commerce-child']['depends']===['anchor'],'Family preserves dependency relationships.');
        foreach($members as $member)$check(!isset($member['secret']),'Family allowlists manifest fields.');
        $registry->boot();
        $check($executed===['anchor','commerce-child','listed'],'Boot retains dependency order and registers every registered member.');
        $after=$sdk->family();$members=array_column($after['members'],null,'id');
        $check($members['anchor']['registered']&&$members['commerce-child']['registered']&&$members['listed']['registered'],'Roster follows actual boot state.');
        $check($calls===1,'Family shares one authoritative registry but returns fresh snapshots.');
        $after['members']=[];
        $check(count($sdk->family()['members'])===3&&$before['members'][0]['registered']===false,'Snapshots cannot mutate registry or earlier evidence.');
        $production=$kernel->omniversalSdk()->family();
        $check(count($production['members'])===count($kernel->modules()->all()),'Kernel family is composed from its existing registry.');
        $check($production===$kernel->universalSdk()->family(),'Legacy and canonical accessors share family state.');
        $missing=new OmniversalSdk($unused,$unused);
        $throws(static function()use($missing):void{$missing->family();},'Missing family source fails closed.',LogicException::class);
        $invalid=new OmniversalSdk($unused,$unused,null,null,null,null,static function(){return new stdClass();});
        $throws(static function()use($invalid):void{$invalid->family();},'Invalid family source fails closed.',LogicException::class);
    } finally {
        foreach(new DirectoryIterator($root) as $file)if(!$file->isDot())unlink($file->getPathname());
        rmdir($root);
    }
};