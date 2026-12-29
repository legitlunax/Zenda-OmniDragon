<?php
declare(strict_types=1);
require __DIR__.'/includes/backend/autoload.php';
use WebEngine\Backend\PublicSite\Seo;
try {
    $config=json_decode(file_get_contents(__DIR__.'/includes/config/webengine.json'),true,64,JSON_THROW_ON_ERROR);
    // The published origin is the configured public URL, or the detected one.
    // The maintenance page is an offline destination and never an origin.
    $base=Seo::origin($config,$_SERVER,__DIR__);
    $pages=[''];
    foreach(['news','info','downloads','rankings','events','guides','changelogs','castlesiege','rules','tos','privacy','refunds'] as $page)if(is_file(__DIR__.'/modules/'.$page.'.php')){
        $moduleConfig=__DIR__.'/includes/config/modules/'.($page==='rankings'?'newrankings':$page).'.xml';
        $settings=is_file($moduleConfig)?simplexml_load_file($moduleConfig):null;
        if($settings!==null&&isset($settings->active)&&(string)$settings->active!=='1')continue;
        $pages[]=$page;
    }
    $news=in_array('news',$pages,true)?(json_decode((string)@file_get_contents(__DIR__.'/includes/cache/news.cache'),true)??[]):[];
    header('Content-Type: application/xml; charset=UTF-8');header('Cache-Control: public, max-age=300');
    echo Seo::sitemap($base,$pages,$news);
} catch(Throwable $error) { http_response_code(503);header('Content-Type: text/plain; charset=UTF-8');echo 'Sitemap temporarily unavailable.'; }
