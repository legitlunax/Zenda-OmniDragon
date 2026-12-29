<?php
declare(strict_types=1);

return static function (callable $check, callable $throws): void {
    $path=dirname(__DIR__,3).'/dev/tests/draft-profile-details.php';
    $process=proc_open([PHP_BINARY,$path], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated profile detail fixture.');
    fclose($pipes[0]);
    $output=stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors=stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status=proc_close($process);
    $check($status===0 && $errors==='', 'Optional public profile details follow the authority and preserve privacy, SQL parity and unavailable data: '.$output.$errors);
    $check(strpos($output,'profile detail checks across 9 isolated modes')!==false, 'All isolated profile detail modes complete.');
};