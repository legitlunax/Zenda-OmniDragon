<?php
declare(strict_types=1);
// A separate, opt-in document root. The installed index.php remains the existing entry point.
ini_set('display_errors', '0');
require dirname(__DIR__).'/bootstrap.php';

use WebEngine\Backend\Http\Response;
use WebEngine\Backend\Native\Application;
use WebEngine\Backend\Support\RequestContext;

$context=RequestContext::start('native', 'bootstrap');
try {
    $configured=getenv('OMNIDRAGON_BOOTSTRAP');
    $path=is_string($configured) ? realpath($configured) : false;
    $public=realpath(__DIR__);
    if (!$path || !is_file($path) || strpos(str_replace('\\','/',$path), str_replace('\\','/',$public).'/')===0) {
        throw new RuntimeException('A private native composition is required.');
    }
    // This path is trusted operator configuration, never a URL, header or request parameter.
    $application=(static function (string $file) { return require $file; })($path);
    if (!$application instanceof Application) throw new LogicException('Invalid native composition.');
    $application->run($_SERVER);
} catch (Throwable $error) {
    (new Response(['error'=>['message'=>'OmniDragon CMS is unavailable. Contact the website operator.',
        'request_id'=>$context->id()]], 503))->send($context->id(), ($_SERVER['REQUEST_METHOD'] ?? '')==='HEAD');
}
