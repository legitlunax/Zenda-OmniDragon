<?php
declare(strict_types=1);

/** Subprocess keeps each published-constant mode isolated from other suites' globals. */
return static function(callable $check, callable $throws): void {
    $path = dirname(__DIR__, 3) . '/dev/tests/draft-feature-authority.php';
    $process = proc_open([PHP_BINARY, $path], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated capability and limit authority fixture.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    $check($status === 0 && $errors === '', 'Isolated capability and limit authority modes pass: ' . $output . $errors);
    $check(strpos($output, 'capability and limit authority modes passed in isolated processes.') !== false, 'Isolated authority fixture reports successful completion.');
};
