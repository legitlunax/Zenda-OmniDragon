<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2); $routes=[];
foreach(['modules'=>'public','admincp/modules'=>'admin','api'=>'api'] as $directory=>$surface) {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory,FilesystemIterator::SKIP_DOTS)) as $file) {
        if(!$file->isFile()||$file->getExtension()!=='php')continue;
        $source=str_replace('\\','/',substr($file->getPathname(),strlen($root)+1)); $text=file_get_contents($file->getPathname());
        $route=$surface==='public'?substr($source,strlen('modules/'),-4).'/':($surface==='admin'?'admincp/?module='.substr($source,strlen('admincp/modules/'),-4):$source);
        $routes[]=['surface'=>$surface,'path'=>$route,'source'=>$source,'methods'=>preg_match('/\$_POST|\$_REQUEST|REQUEST_METHOD|dispatch\(/',$text)?['GET','POST']:['GET'],'parameters'=>$surface==='public'?['page','subpage','request']:(($surface==='admin')?['module','config']:[]),'permissions'=>$surface==='admin'?'AdminPolicy / CSRF / elevation':(strpos($source,'modules/usercp/')===0?'Session / CSRF / ownership':($surface==='api'||$surface==='callback'?'Endpoint-specific authentication; inspect referenced dispatcher':'Existing per-module guards')),'method_note'=>'Static inventory. Dispatchers and included handlers can refine or reject methods; existing API Router remains authoritative.'];
    }
}
foreach(['index.php','robots.php','sitemap.php','install/index.php','install/install.php','install/setup.php'] as $source)$routes[]=['surface'=>'entry','path'=>$source,'source'=>$source,'methods'=>['GET','POST'],'permissions'=>strpos($source,'install/')===0?'Setup key / CSRF; setup.php CLI only':'Existing entry contract'];
$routes[]=['surface'=>'owner','path'=>'/license/panel/index.php','source'=>'license/panel/index.php','source_root'=>'workspace','methods'=>['GET','POST'],'permissions'=>'Loopback owner session + CSRF'];
$api=[];
foreach(glob($root.'/includes/backend/src/Modules/*.php') as $file) {
    $text=file_get_contents($file);
    preg_match_all('/(?:\$r|\$(?:k|kernel)->router\(\))->add\(\s*[\x27\x22]([A-Z]+)[\x27\x22],\s*[\x27\x22]([^\x27\x22]+)[\x27\x22]/',$text,$matches,PREG_SET_ORDER);
    foreach($matches as $match)$api[]=['method'=>$match[1],'path'=>'api/v1'.$match[2],'controller'=>'includes/backend/src/Modules/'.basename($file),'permissions'=>'Existing registration guard; see docs/API.md and controller source'];
}
$inventory=['date'=>'2026-10-13','legacy_query_compatible'=>true,'routes'=>$routes,'api_v1'=>$api,'inventory_note'=>'Metadata only; does not execute modules, bootstrap, SQL or schedulers.'];
file_put_contents($root.'/dev/documentation/route-inventory.json',json_encode($inventory,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
echo 'Static route entries: '.count($routes).'; API v1 registrations: '.count($api)."\n";
