<?php
declare(strict_types=1);
/** Reproducible baseline. External schema evidence is explicitly separate, never fabricated. */
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$options=array_slice($argv,1);
if ($options!==[] && $options!==['--complete']) { fwrite(STDERR,"Usage: php dev/verify.php [--complete]\n"); exit(2); }
$complete=$options===['--complete'];
$root=dirname(__DIR__);
foreach (['pdo_sqlite','SimpleXML','mbstring'] as $extension) if (!extension_loaded($extension)) {
    fwrite(STDERR,'Required extension missing: '.$extension.PHP_EOL); exit(2);
}
$units=[PHP_BINARY,$root.'/tests/CommerceCore/run.php','--keep-going'];
if (!$complete) $units[]='--portable';
$commands=[$units,[PHP_BINARY,$root.'/dev/run.php','--offline','--node'],[PHP_BINARY,$root.'/OmniDragon_UI_Kit/tests/contracts.php']];
foreach ($commands as $command) {
    $process=proc_open($command,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['pipe','w'],2=>['redirect',1]],$pipes,$root,null,['bypass_shell'=>true]);
    if (!is_resource($process)) { fwrite(STDERR,"Cannot start validation process.\n"); exit(2); }
    $output=stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status=proc_close($process);
    echo $output;
    if ($status!==0) exit($status>0?$status:1);
}
echo $complete ? "Complete offline validation passed. Browser integration, live SQL Server credential login and deployment validation require separate gates.\n"
    : "Portable baseline passed. Four external-catalog unit suites were NOT RUN and remain required for complete validation. Browser integration, live SQL Server credential login and deployment validation require separate gates.\n";
