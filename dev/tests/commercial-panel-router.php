<?php
declare(strict_types=1);
// Only the owner panel and its CSS are reachable; no installed CMS/SQL/scheduler runs.
if(PHP_SAPI!=='cli-server'){http_response_code(404);exit;}
$storage=getenv('ZENDAMU_OWNER_STORAGE');
$workspace=str_replace('\\','/',realpath(dirname(__DIR__,3).'/workspaces'));
$resolved=str_replace('\\','/',(string)realpath((string)$storage));
if(!$storage||strpos($resolved,$workspace.'/test-')!==0){http_response_code(403);exit;}
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/license/panel/panel.css'){header('Content-Type: text/css');readfile(dirname(__DIR__,5).'/panel/panel.css');exit;}
if($path!=='/license/panel/'){http_response_code(404);exit;}
$_SERVER['SCRIPT_NAME']='/license/panel/index.php';
require dirname(__DIR__,3).'/src/panel.php';
