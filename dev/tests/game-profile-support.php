<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
/** Explicitly reviewed profile workers: fake databases/static config, no SQL/HTTP transports. */
$root=dirname(__DIR__,2);$cases=[];
foreach(['xteam','igcn','custom','spk','igcn-s21','mudevs-s21'] as $profile){
    $cases[]=['gift-market.php',$profile];
    $cases[]=['character-market-profiles.php',$profile];
    $cases[]=['character-market-profiles.php',$profile,'aliases'];
    $cases[]=['character-profile-services.php',$profile];
    $cases[]=['character-profile-services.php',$profile,'--renamed'];
    $cases[]=['character-profile-services.php',$profile,'--fee-only'];
}
$cases[]=['character-profile-services.php','spk','--duplicate-slot'];
$cases[]=['character-profile-services.php','mudevs-s21','--renamed','--selection-slot'];
$cases[]=['castlesiege-profiles.php'];
$cases[]=['server-modes.php'];
$cases[]=['season21-server-modes.php'];
$cases[]=['server-mode-admin.php'];
$cases[]=['server-mode-draft-creator.php'];
$assertions=0;
foreach(array_chunk($cases,12) as $batch){
    $jobs=[];
    foreach($batch as $case){
        $file=array_shift($case);$command=array_merge([PHP_BINARY,__DIR__.'/'.$file],$case);
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Could not launch reviewed game profile fixture.');
        fclose($pipes[0]);
        $jobs[]=['process'=>$process,'pipes'=>$pipes,'file'=>$file,'args'=>$case];
    }
    foreach($jobs as $job){
        $output=stream_get_contents($job['pipes'][1]);$errors=stream_get_contents($job['pipes'][2]);
        fclose($job['pipes'][1]);fclose($job['pipes'][2]);
        if(proc_close($job['process'])!==0)throw new RuntimeException('Profile fixture failed: '.$job['file'].' '.implode(' ',$job['args'])."\n".$output.$errors);
        preg_match_all('/PASS: ([0-9]+) [^\r\n]*(?:checks?|contracts?|slot guard)\b/',$output,$matches);
        foreach($matches[1] as $count)$assertions+=(int)$count;
    }
}
echo 'PASS: '.$assertions.' game-profile checks across '.count($cases).' reviewed workers and all six native/renamed profiles. No installed SQL, HTTP or configuration writes.'.PHP_EOL;
