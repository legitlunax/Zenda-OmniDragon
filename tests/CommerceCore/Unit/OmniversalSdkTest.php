<?php
declare(strict_types=1);

use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Database\Universal\UniversalSdk;
use WebEngine\Backend\Database\Universal\UniversalSdkInterface;
use WebEngine\Backend\Kernel;
use WebEngine\Backend\Omniversal\OmniversalSdk;
use WebEngine\Backend\Omniversal\OmniversalSdkInterface;

return static function(callable $check,callable $throws):void {
    $resolutions=0;
    $unused=static function()use(&$resolutions){++$resolutions;throw new LogicException('Fixture dependency refused.');};
    $sdk=new OmniversalSdk($unused,$unused);
    $report=$sdk->architecture();
    $check($report['name']==='Omniversal SDK'&&$report['codename']==='OmniDragon','Canonical identity and codename are explicit.');
    $check($report['contract_version']===1&&$report['evidence']==='composition_only','Architecture identifies its evidence and contract version.');
    $check($report['parent_platform']==='OmniDragon'&&$report['sdk_authority']==='Omniversal SDK','OmniDragon is the parent and Omniversal is its sole SDK authority.');
    $contract=new ReflectionClass(OmniversalSdkInterface::class);
    $check($contract->getInterfaceNames()===[],'Canonical SDK never inherits a historical SDK contract.');
    $check((new ReflectionClass(UniversalSdkInterface::class))->getName()===$contract->getName(),'Historical interface is identical to the canonical contract, not a second SDK.');
    foreach(['data','connectionHistory','gameData','worldData','commands','tasks'] as $method){
        $check($contract->getMethod($method)->getDeclaringClass()->getName()===$contract->getName(),'Omniversal declares the core gateway: '.$method);
    }
    $check(array_keys($report['components'])===['sdk','control_center','api','family'],'Architecture separates the four canonical responsibilities.');
    $check($report['components']['sdk']['name']==='Omniversal SDK'&&in_array('mappings',$report['components']['sdk']['responsibilities'],true),'Omniversal owns data understanding and mappings.');
    $check($report['components']['control_center']['replaces']==='AdminCP'&&$report['components']['api']['replaces']==='all_apis','Control Center and API replacement targets are distinct.');
    $check($report['components']['family']['name']==='OmniDragon Family'&&$report['components']['family']['replaces']==='all_modules','Family is the target module replacement model.');
    foreach($report['components'] as $component)$check($component['migration']==='partial','Replacement targets are not advertised as completed migrations.');
    $check($resolutions===0,'Architecture inspection never resolves services or connections.');
    $check($report['site_wide_exclusive_control']===false&&in_array('payment_callbacks',$report['remaining_boundaries'],true),'Incomplete site-wide isolation is never advertised as enforced.');
    foreach($report['gateways'] as $gateway)$check($gateway['resolved']===false,'Inspection never resolves a gateway.');
    $check($report['gateways']['commands']['configured']===false&&$report['gateways']['tasks']['configured']===false,'Optional composition is reported honestly.');
    $throws(static function()use($sdk):void{$sdk->commands();},'Missing command composition fails closed.',LogicException::class);
    $check($sdk->architecture()===$report,'Failed gateway resolution does not advertise a resolved service.');
    $report['gateways']['tasks']['configured']=true;
    $check(!$sdk->architecture()['gateways']['tasks']['configured'],'Report mutation cannot alter SDK composition.');
    $legacy=new UniversalSdk($unused,$unused);
    $check($legacy instanceof OmniversalSdk&&$legacy instanceof OmniversalSdkInterface&&$legacy instanceof UniversalSdkInterface,'Legacy construction uses the canonical implementation and both contracts.');
    $check(is_a(OmniversalSdk::class,UniversalSdk::class,true),'Historical concrete type remains compatible.');
    $directory=sys_get_temp_dir().'/omniversal-sdk-'.bin2hex(random_bytes(8));
    mkdir($directory,0700,true);
    try {
        foreach([true,false] as $canonicalFirst){
            $kernel=new Kernel($directory,new Repository($directory));
            $kernel->services()->replace('connections',$unused);
            $first=$canonicalFirst?$kernel->omniversalSdk():$kernel->universalSdk();
            $check($first===$kernel->omniversalSdk()&&$first===$kernel->universalSdk(),'Both accessor orders resolve one SDK.');
            $check($first===$kernel->services()->get('omniversal.sdk')&&$first===$kernel->services()->get('universal.sdk'),'Both service IDs resolve identical gateway state.');
            $before=$first->architecture();
            $check($before['gateways']['commands']['configured']&&$before['gateways']['tasks']['configured'],'Production command/task factories are configured.');
            $check(!$before['gateways']['commands']['resolved']&&!$before['gateways']['tasks']['resolved'],'Production architecture inspection remains lazy.');
            $check($kernel->omniversalSdk()->commands()===$kernel->universalSdk()->commands(),'Canonical and historical command gateways are identical.');
            $check($kernel->omniversalSdk()->tasks()===$kernel->services()->get('tasks'),'Canonical task gateway owns the existing scheduling service.');
            $after=$first->architecture();
            $check($after['gateways']['commands']['resolved']&&$after['gateways']['tasks']['resolved'],'Resolution evidence follows actual gateway state.');
            $check(!$after['gateways']['data']['resolved']&&!$after['gateways']['world_data']['resolved'],'Resolving control channels never resolves unrelated database data.');
        }
        $check($resolutions===0,'Evolution and gateway inspection never touch database factories.');
        $kernel=new Kernel($directory,new Repository($directory));
        $kernel->services()->replace('universal.sdk',$unused);
        $check($kernel->omniversalSdk() instanceof OmniversalSdkInterface,'Canonical composition never resolves the historical service.');
        $check($kernel->universalSdk()===$kernel->omniversalSdk(),'Historical accessor delegates inward even if the old service ID is overridden.');
        $check($resolutions===0,'A replaced historical service cannot execute through canonical accessors.');
    } finally { rmdir($directory); }
};