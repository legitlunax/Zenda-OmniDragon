<?php
/** Default ranking choices and guarded persistence; no writes on reads. */
if(!defined('access'))exit;
require_once __DIR__.'/module-config.php';

function admincp_ranking_choices($rankings,bool $castleEnabled): array
{
    $choices=[''=>'Overview (ranking cards)'];
    foreach(['hall-of-fame'=>'Hall of Fame','hall-of-honor'=>'Hall of Honor','castlesiege'=>'Castle Siege'] as $slug=>$title){
        if($rankings->rankingVisible($slug,$castleEnabled))$choices[$slug]=$title;
    }
    foreach($rankings->loadAll() as $ranking){
        $slug=$ranking['slug']??null;
        if(!is_string($slug)||!preg_match('/\A[a-zA-Z0-9_-]+\z/',$slug)||array_key_exists($slug,$choices))continue;
        if($rankings->rankingVisible($slug,$castleEnabled))$choices[$slug]=(string)$ranking['title'].' ('.$slug.')';
    }
    return $choices;
}

function admincp_save_ranking_settings(string $path,array $post,array $choices): void
{
    $values=admincp_validate_module_post('newrankings',$post);
    if(!array_key_exists($values['setting_2'],$choices))throw new DomainException('That ranking is no longer available. Reload and choose an available page or Overview.');
    $revision=$post['settings_revision']??null;
    if(!is_string($revision)||!preg_match('/\A[a-f0-9]{64}\z/',$revision))throw new DomainException('Reload Rankings Settings before saving.');

    if(function_exists('backend')&&method_exists(backend(),'omniversalSdk')){
        try{
            // The command gateway answers through the API router, and the
            // router only knows the module routes once the API is booted. The
            // API also protects a mutating command with the CSRF token of the
            // session the form was signed with.
            backend()->bootApi();
            backend()->omniversalSdk()->commands()->dispatch(new \WebEngine\Backend\Http\Request('PUT','/admin/ranking-settings',[
                'active'=>($values['setting_1']==='1'),
                'default_ranking'=>(string)$values['setting_2'],
                'revision'=>$revision,
                'allowed_choices'=>$choices,
            ],admincfg_csrf_headers(),[],admincfg_client_ip()));
            return;
        }catch(\WebEngine\Backend\Http\Exception $e){
            throw new DomainException($e->getMessage(),$e->getCode(),$e);
        }
    }
    $lock=fopen($path.'.lock','c');
    if(!$lock)throw new RuntimeException('Could not lock Rankings Settings.');
    $temporary=null;
    try{
        if(!flock($lock,LOCK_EX))throw new RuntimeException('Could not lock Rankings Settings.');
        $raw=file_get_contents($path);
        if($raw===false)throw new RuntimeException('Could not read Rankings Settings.');
        if(!hash_equals(hash('sha256',$raw),$revision))throw new DomainException('Rankings Settings changed in another tab. Reload before saving.');
        $before=libxml_use_internal_errors(true);
        try{
            if(stripos($raw,'<!DOCTYPE')!==false||stripos($raw,'<!ENTITY')!==false)throw new RuntimeException('Unsafe Rankings Settings XML.');
            $xml=simplexml_load_string($raw,'SimpleXMLElement',LIBXML_NONET);
            if($xml===false)throw new RuntimeException('Could not load Rankings Settings.');
            unset($xml->active,$xml->default_ranking);
            $xml->addChild('active',$values['setting_1']);
            $xml->addChild('default_ranking',$values['setting_2']);
            $contents=$xml->asXML();
            if($contents===false)throw new RuntimeException('Could not encode Rankings Settings.');
        }finally{libxml_clear_errors();libxml_use_internal_errors($before);}
        $temporary=tempnam(dirname($path),'.ranking-settings-');
        if($temporary===false||file_put_contents($temporary,$contents,LOCK_EX)!==strlen($contents))throw new RuntimeException('Could not write Rankings Settings.');
        @chmod($temporary,fileperms($path)&0777);
        if(!rename($temporary,$path))throw new RuntimeException('Could not replace Rankings Settings. Check configuration directory permissions.');
        $temporary=null;
    }finally{
        if($temporary!==null&&is_file($temporary))unlink($temporary);
        flock($lock,LOCK_UN);fclose($lock);
    }
}