<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/backend/autoload.php';
try {
    $configuration=new WebEngine\Backend\Config\Repository($root.'/includes/config');
    $connections=new WebEngine\Backend\Database\ConnectionProvider($configuration);
    $database=$connections->get('Me_MuOnline');
    $sql=file_get_contents(__DIR__.'/9 - WEBENGINE DISCORD LINKS.sql');
    if($sql===false)throw new RuntimeException('Discord link schema is unavailable.');
    $database->transaction(static function($database)use($sql){$database->executeOrFail($sql);});
    echo "Permanent Discord link storage installed. Existing vote balances and account data preserved.\n";
} catch(Throwable $error) { fwrite(STDERR,'Discord link installation failed: '.$error->getMessage()."\n");exit(1); }
