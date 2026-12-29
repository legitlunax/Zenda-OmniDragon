<?php
declare(strict_types=1);

/** The cache binding is a pure configuration fact; no published constants are involved. */
return static function(callable $check, callable $throws): void {
    $path = dirname(__DIR__, 3) . '/dev/tests/draft-cache-binding.php';
    $process = proc_open([PHP_BINARY, $path], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated cache binding fixture.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    $check($status === 0 && $errors === '', 'Isolated cache binding passes with the envelope bound to the contract in force: ' . $output . $errors);
    $check(strpos($output, 'draft cache binding checks.') !== false, 'Isolated cache binding fixture reports successful completion.');
};
