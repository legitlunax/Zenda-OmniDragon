<?php
declare(strict_types=1);

/** Subprocess keeps the global fallback autoload trap independent of other suites' globals. */
return static function(callable $check, callable $throws): void {
    $path = dirname(__DIR__, 3) . '/dev/tests/draft-capability-authority.php';
    $process = proc_open([PHP_BINARY, $path], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated capability authority fixture.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    $check($status === 0 && $errors === '', 'Isolated capability authority passes without inheriting a global capability default: ' . $output . $errors);
    $check(strpos($output, 'capability authority checks.') !== false, 'Isolated capability authority fixture reports successful completion.');
};
