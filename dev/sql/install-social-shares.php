<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/backend/autoload.php';
try {
    $configuration=new WebEngine\Backend\Config\Repository($root.'/includes/config');
    $connections=new WebEngine\Backend\Database\ConnectionProvider($configuration);
    $db=$connections->get('Me_MuOnline');
    $db->transaction(static function($db)use($root){$db->executeOrFail(file_get_contents($root.'/dev/sql/8 - WEBENGINE SOCIAL SHARES.sql'));});
    echo "Social sharing history installed or upgraded, including Reddit rewards. Existing claims and account balances preserved.\n";
}catch(Throwable $error){fwrite(STDERR,"Social sharing installation failed: ".$error->getMessage()."\n");exit(1);}
