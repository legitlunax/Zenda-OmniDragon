<?php
declare(strict_types=1);
/** Source-only inventory: never boot the site, load configuration or execute scanned PHP. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
$scopes=['includes/backend/src','includes/commerce-core','includes/classes','admincp/inc','admincp/modules','modules'];
$findings=[];
foreach($scopes as $scope){
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$scope,FilesystemIterator::SKIP_DOTS));
    foreach($iterator as $file){
        if(!$file->isFile()||strtolower($file->getExtension())!=='php')continue;
        $path=str_replace('\\','/',substr($file->getPathname(),strlen($root)+1));
        $source=file_get_contents($file->getPathname());
        if($source===false)throw new RuntimeException('Cannot inspect source: '.$path);
        $categories=[];
        if(preg_match('/\b(?:class|interface)\s+\w*Sdk\w*/i',$source))$categories[]='sdk_declaration';
        if(preg_match('/UniversalSdk|universal\.sdk|universalSdk\(/',$source))$categories[]='historical_sdk_identity';
        if(strpos($source,'Omniversal')!==false||strpos($source,'omniversalSdk(')!==false)$categories[]='omniversal_consumer';
        if(strpos($source,'class_alias(')!==false)$categories[]='compatibility_alias';
        if(strpos($source,'CommerceCoreAPI')!==false||strpos($source,"'commerce.api'")!==false)$categories[]='commerce_gateway_review';
        if(preg_match('/\b(?:new\s+PDO|Connection::Database|->(?:prepare|executeOrFail|fetchAllOrFail|query_fetch|query)\s*\()/',$source))$categories[]='persistence_review';
        if(!$categories)continue;
        $findings[]=['path'=>$path,'sha256'=>hash('sha256',$source),'categories'=>$categories];
    }
}
usort($findings,static function(array $a,array $b):int{return strcmp($a['path'],$b['path']);});
echo json_encode(['parent_platform'=>'OmniDragon','sdk_authority'=>'Omniversal SDK','evidence'=>'static_source_candidates_not_exhaustive_call_graph','scopes'=>$scopes,'excludes'=>'configuration, caches, logs, databases, provider calls and runtime execution','files'=>$findings],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;