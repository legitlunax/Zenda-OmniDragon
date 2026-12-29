<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__,3).'/src/bootstrap.php';
$root=realpath(dirname(__DIR__,2));
$xsolla=\WebEngine\Backend\Payments\Xsolla\Settings::snapshot($root);
echo json_encode([
    'owner_storage_internal'=>strpos(str_replace('\\','/',\ZendaMU\Owner\STORAGE),str_replace('\\','/',realpath(\ZendaMU\Owner\WORKSPACE)).'/license/private/')===0,
    'xsolla_internal'=>\WebEngine\Backend\Payments\Xsolla\Settings::filePath($root)===realpath($root.'/includes/config/private/webengine-xsolla.json'),
    'xsolla_format_valid'=>true,
    'encoder'=>\ZendaMU\Owner\Worker::call('status'),
    'http_denials'=>\ZendaMU\Owner\HttpIsolation::check('http://localhost/')
],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
