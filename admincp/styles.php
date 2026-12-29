<?php
/** Compatibility endpoint for bundled AdminCP stylesheet URLs. */
$asset = $_GET['asset'] ?? '';
$assets = json_decode(file_get_contents(__DIR__.'/assets.json'), true);
if (!is_string($asset) || !is_array($assets) || !in_array($asset, $assets, true) || !is_file(__DIR__.'/'.$asset)) {
    http_response_code(404);
    exit;
}
header('Content-Type: text/css; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
readfile(__DIR__.'/'.$asset);
