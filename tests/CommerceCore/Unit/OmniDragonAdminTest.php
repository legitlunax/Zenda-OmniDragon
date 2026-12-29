<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Modules\Registry;
use WebEngine\Backend\Modules\ModuleInterface;
use WebEngine\Backend\Omniversal\OmniversalSdk;

return static function(callable $check,callable $throws):void {
    if(!defined('access'))define('access','admincp');
    require_once dirname(__DIR__,3).'/admincp/inc/omnidragon.php';
    $root=sys_get_temp_dir().'/omni-admin-'.bin2hex(random_bytes(6));mkdir($root);
    $unused=static function(){throw new LogicException('Unexpected persistence or gateway resolution.');};
    try {
        $kernel=new Kernel($root,new Repository($root));
        $kernel->services()->replace('connections',$unused);
        $registry=new Registry($kernel);
        $registry->add(new class implements ModuleInterface {
            public function manifest():array{return ['id'=>'fixture','name'=>'<img src=x onerror=alert(1)>','required'=>true,'api_version'=>1,'depends'=>[]];}
            public function register(Kernel $kernel):void{throw new LogicException('Inspection must not register modules.');}
        });
        $sdk=new OmniversalSdk($unused,$unused,null,null,$unused,$unused,static function()use($registry){return $registry;});
        $runtime=new class($sdk){private $sdk;public function __construct($sdk){$this->sdk=$sdk;}public function omniversalSdk(){return $this->sdk;}};
        $snapshot=admin_omnidragon_snapshot($runtime);
        $check($snapshot['available']&&count($snapshot['family']['members'])===1,'Admin projection uses the canonical SDK and actual registry.');
        $check(!$snapshot['architecture']['gateways']['commands']['resolved'],'Admin snapshot leaves command factories lazy.');
        // The minimal fixture has no global AdminCP URL helper; operational links are tested by the page fixture.
        ob_start();admin_omnidragon_render($snapshot,'?module=backend');$html=ob_get_clean();
        $check(strpos($html,'&lt;img src=x onerror=alert(1)&gt;')!==false&&strpos($html,'<img')===false,'Registry labels are escaped in the SDK roster.');
        $check(strpos($html,'Incomplete')!==false&&strpos($html,'Not registered this kernel')!==false,'Dashboard distinguishes incomplete isolation and registration state.');
        $check(strpos($html,'Configured')!==false&&strpos($html,'Lazy / not resolved')!==false,'Gateway configuration is not presented as live readiness.');
        foreach(['Omniversal SDK','OmniDragon Control Center','OmniDragon API','OmniDragon Family'] as $component)$check(strpos($html,$component)!==false,'Control Center displays canonical responsibility: '.$component);
        $missing=admin_omnidragon_snapshot(new stdClass());
        $check(!$missing['available'],'Missing composition fails closed.');
        $broken=new class{public function omniversalSdk(){throw new RuntimeException('SECRET-CONNECTION-STRING');}};
        ob_start();admin_omnidragon_render(admin_omnidragon_snapshot($broken),'?module=backend');$html=ob_get_clean();
        $check(strpos($html,'SECRET')===false&&strpos($html,'SDK composition unavailable')!==false,'Composition failure is safe and does not leak exception details.');
    } finally {foreach(glob($root.'/*')?:[] as $file)if(is_file($file))unlink($file);rmdir($root);}
};