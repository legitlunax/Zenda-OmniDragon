<?php
declare(strict_types=1);
/** Fixed, reviewed Kayito children only. No SQL integration, installed bootstrap or discovery. */
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(count($argv)!==1)throw new RuntimeException('This offline aggregate takes no arguments.');
$root=dirname(__DIR__,2);
$files=['kayito-account-schema.php','kayito-account-identity.php','kayito-installer-plan.php','kayito-inventory.php','kayito-public-reads.php','kayito-admin-guilds.php','kayito-character-services.php','kayito-server-mode.php','kayito-setup-accounts.php','kayito-setup-schema.php','kayito-setup-wizard.php'];
$checks=0;$jobs=[];
foreach($files as $file){
    $process=proc_open([PHP_BINARY,__DIR__.'/'.$file],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('Could not start reviewed Kayito fixture.');
    fclose($pipes[0]);
    $jobs[]=['process'=>$process,'pipes'=>$pipes,'file'=>$file];
}
foreach($jobs as $job){
    $output=stream_get_contents($job['pipes'][1]);$error=stream_get_contents($job['pipes'][2]);
    fclose($job['pipes'][1]);fclose($job['pipes'][2]);$code=proc_close($job['process']);
    if($code!==0||$error!=='')throw new RuntimeException('Kayito fixture failed: '.$job['file']."\n".$output.$error);
    if(!preg_match('/^PASS: ([0-9]+) [^\r\n]*checks\b/m',$output,$match))throw new RuntimeException('Kayito fixture did not report its reviewed checks: '.$job['file']);
    $checks+=(int)$match[1];
}
echo 'PASS: '.$checks.' Kayito support checks across '.count($files).' reviewed offline workers. No installed SQL, HTTP or configuration writes.'.PHP_EOL;
