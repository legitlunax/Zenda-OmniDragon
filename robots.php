<?php
declare(strict_types=1);
require __DIR__.'/includes/backend/autoload.php';
try {
    $config=json_decode(file_get_contents(__DIR__.'/includes/config/webengine.json'),true,64,JSON_THROW_ON_ERROR);
    // The published origin is the configured public URL, or the detected one.
    // The maintenance page is an offline destination and never an origin.
    $base=\WebEngine\Backend\PublicSite\Seo::origin($config,$_SERVER,__DIR__);
    $path=rtrim((string)parse_url($base,PHP_URL_PATH),'/');
    header('Content-Type: text/plain; charset=UTF-8');header('Cache-Control: public, max-age=300');
    echo "User-agent: *\n";
    foreach(['admincp','api','includes','dev','install','tebex'] as $private)echo 'Disallow: '.$path.'/'.$private."/\n";
    echo 'Sitemap: '.$base."sitemap.xml\n";
}catch(Throwable $error){http_response_code(503);echo 'Robots configuration temporarily unavailable.';}
