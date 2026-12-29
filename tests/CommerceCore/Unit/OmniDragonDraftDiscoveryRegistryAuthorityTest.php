<?php
declare(strict_types=1);

/** Subprocess keeps the published authority constants independent of other suites' globals. */
return static function(callable $check, callable $throws): void {
    $path = dirname(__DIR__, 3) . '/dev/tests/draft-discovery-registry-authority.php';
    $process = proc_open([PHP_BINARY, $path], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated discovery registry authority fixture.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    $check($status === 0 && $errors === '', 'Isolated discovery registry authority passes with the draft as the sole capability authority: ' . $output . $errors);
    $check(strpos($output, 'discovery registry authority modes passed') !== false, 'Isolated discovery registry authority fixture reports successful completion.');
};
