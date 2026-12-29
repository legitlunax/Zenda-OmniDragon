<?php
declare(strict_types=1);

/** Subprocess keeps the published authority constants independent of other suites' globals. */
return static function(callable $check, callable $throws): void {
    $path = dirname(__DIR__, 3) . '/dev/tests/draft-player-moderation.php';
    $process = proc_open([PHP_BINARY, $path], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start isolated player moderation fixture.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $status = proc_close($process);
    $check($status === 0 && $errors === '', 'The admin player moderation answers under the legacy profile and the activated draft, refuses the mappings the draft did not review before it opens a transaction or writes, and never names a guessed column: ' . $output . $errors);
    $check(strpos($output, 'draft player moderation checks') !== false, 'Isolated player moderation fixture reports successful completion.');
};
