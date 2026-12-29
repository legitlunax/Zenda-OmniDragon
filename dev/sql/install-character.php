<?php
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__, 2); require_once $root.'/includes/classes/class.database.php';
$c=json_decode(file_get_contents($root.'/includes/config/webengine.json'),true);
$db=new dB($c['SQL_DB_HOST'],$c['SQL_DB_PORT'],$c['SQL_DB_NAME'],$c['SQL_DB_USER'],$c['SQL_DB_PASS'],$c['SQL_PDO_DRIVER']);
if($db->dead){fwrite(STDERR,"Database connection failed.\n");exit(1);}
try { $db->db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION); $db->db->exec(file_get_contents(__DIR__.'/7 - WEBENGINE CHARACTER.sql')); echo "Character module schema installed.\n"; }
catch(Throwable $e){fwrite(STDERR,"Character module schema installation failed.\n");exit(1);}
