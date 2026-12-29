<?php
declare(strict_types=1);
// Filesystem/cryptography only. Never boots the CMS, scheduler or SQL.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$website=dirname(__DIR__,3);
require $website.'/includes/backend/src/Licensing/Crypto.php';
try {
    \WebEngine\Backend\Licensing\Crypto::initialize();
    $checks=[];
    foreach (['curl','gd','mbstring','SimpleXML','json','session','openssl','zip','PDO'] as $extension) $checks[$extension]=extension_loaded($extension);
    $checks['php_74_or_newer']=PHP_VERSION_ID>=70400;
    // RFC 8032, section 7.1: independent Ed25519 verification vector.
    $checks['ed25519']=sodium_crypto_sign_verify_detached(
        hex2bin('e5564300c360ac729086e2cc806e828a84877f1eb8e5d974d873e065224901555fb8821590a33bacc61e39701cf9b46bd25bf5f0595bbe24655141438e7a100b'),
        '',hex2bin('d75a980182b10ab7d54bfed3c964073a0ee172f3daa62325af021a68f707511a'));
    $ready=!in_array(false,$checks,true);
    echo json_encode(['ready'=>$ready,'checks'=>$checks,'native_sodium'=>extension_loaded('sodium'),'runtime_loader_required'=>false,'build_tools_required'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
    exit($ready?0:1);
} catch (Throwable $error) { fwrite(STDERR,"Bundled license runtime verification failed.\n"); exit(1); }
