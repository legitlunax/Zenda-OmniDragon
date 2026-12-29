<?php
declare(strict_types=1);
/** Customer WEBENGINE addon SQL preparation. Never applies SQL or bootstraps the CMS. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/includes/backend/autoload.php';
use WebEngine\Backend\Config\Repository;
use WebEngine\Backend\Game\KayitoInstallerPlan;
set_error_handler(static function($severity,$message,$file,$line){throw new ErrorException('Kayito metadata preparation failed.',0,$severity,$file,$line);});
try{
    $options=KayitoInstallerPlan::arguments(array_slice($argv,1));
    if($options===null){echo KayitoInstallerPlan::usage();exit(0);}
    $directory=dirname(__DIR__).'/includes/config';$installed=[];
    if(is_file($directory.'/webengine.json'))$installed=(new Repository($directory))->legacy();
    echo KayitoInstallerPlan::sql(KayitoInstallerPlan::build($options,$installed));
}catch(DomainException $error){fwrite(STDERR,'Kayito SQL plan: '.$error->getMessage().PHP_EOL);exit(1);}
catch(Throwable $error){fwrite(STDERR,'Kayito SQL plan: Could not inspect the native catalog. Check SQL connection settings and metadata read permissions.'.PHP_EOL);exit(1);}
