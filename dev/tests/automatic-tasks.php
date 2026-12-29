<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';
if (!defined('ZendaWeb_CRON')) define('ZendaWeb_CRON', 'ZendaWeb_CRON');

use WebEngine\Backend\Tasks\Scheduler;

/** All task execution, database rows and writable caches in this suite are fixtures. */
final class AutomaticTaskDatabase
{
    public $rows = [];
    public $listReads = 0;
    public $rowReads = 0;
    public $updates = [];
    public $beforeRowRead;

    public function query_fetch(string $sql, array $parameters = []): array
    {
        if (stripos($sql, 'SELECT') !== 0 || stripos($sql, 'ZendaWeb_CRON') === false) {
            throw new RuntimeException('Unexpected fixture list query: ' . $sql);
        }
        $this->listReads++;
        $rows = array_values($this->rows);
        usort($rows, static function (array $a, array $b): int { return $a['cron_id'] <=> $b['cron_id']; });
        return $rows;
    }

    public function query_fetch_single(string $sql, array $parameters = [])
    {
        if (stripos($sql, 'SELECT') !== 0 || count($parameters) !== 1) {
            throw new RuntimeException('Unexpected fixture row query: ' . $sql);
        }
        $this->rowReads++;
        if (is_callable($this->beforeRowRead)) ($this->beforeRowRead)($this, (int)$parameters[0]);
        return $this->rows[(int)$parameters[0]] ?? false;
    }

    public function query(string $sql, array $parameters = []): bool
    {
        if (stripos($sql, 'UPDATE') !== 0 || stripos($sql, 'cron_last_run') === false || count($parameters) !== 2) {
            throw new RuntimeException('Unexpected fixture mutation: ' . $sql);
        }
        $id = (int)$parameters[1];
        if (!isset($this->rows[$id])) return false;
        $this->updates[] = $parameters;
        $this->rows[$id]['cron_last_run'] = (int)$parameters[0];
        return true;
    }
}

$checks = 0;
function taskCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

function taskRow(int $id, string $file, int $interval = 60, int $status = 1, $lastRun = null): array
{
    return ['cron_id' => $id, 'cron_name' => 'Fixture ' . $id, 'cron_file_run' => $file,
        'cron_run_time' => $interval, 'cron_status' => $status, 'cron_last_run' => $lastRun,
        'cron_protected' => 0, 'cron_file_md5' => 'fixture'];
}

$fixtureRoot = __DIR__ . '/runtime-automatic-tasks-' . getmypid() . '-' . bin2hex(random_bytes(4));
if (!mkdir($fixtureRoot, 0700, true)) throw new RuntimeException('Cannot create isolated task fixture.');
register_shutdown_function(static function () use ($fixtureRoot): void {
    // The exact directory was created above; never traverse outside this fixture.
    if (!is_dir($fixtureRoot)) return;
    $remove = static function (string $directory) use (&$remove): void {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $path = $directory . '/' . $entry;
            if (is_dir($path) && !is_link($path)) $remove($path); else @unlink($path);
        }
        @rmdir($directory);
    };
    $remove($fixtureRoot);
});

$fixtureCount = 0;
function taskFixture(array $rows): array
{
    global $fixtureRoot, $fixtureCount;
    $root = $fixtureRoot . '/case-' . ++$fixtureCount;
    mkdir($root . '/tasks', 0700, true);
    mkdir($root . '/cache', 0700, true);
    foreach (['online_characters.php', 'server_info.php', 'custom.php', 'other.php', 'cron.php'] as $file) {
        file_put_contents($root . '/tasks/' . $file, '<?php /* Never included: injected fixture executor only. */');
    }
    $db = new AutomaticTaskDatabase();
    foreach ($rows as $row) $db->rows[$row['cron_id']] = $row;
    $context = (object)['root' => $root, 'now' => time(), 'calls' => [], 'reports' => [], 'mode' => 'success', 'during' => null];
    $executor = static function (string $path) use ($context) {
        $context->calls[] = $path;
        if (is_callable($context->during)) ($context->during)($path);
        if ($context->mode === 'false') return false;
        if ($context->mode === 'throw') throw new RuntimeException('Fixture execution failure.');
        if ($context->mode === 'output') echo 'private fixture task output';
        $cache = ['online_characters.php' => 'online_characters.cache', 'server_info.php' => 'server_info.cache'][basename($path)] ?? null;
        if ($cache && $context->mode !== 'missing-output' && $context->mode !== 'stale-output') {
            file_put_contents($context->root . '/cache/' . $cache, $context->mode === 'empty-output' ? '' : 'fixture-cache');
            touch($context->root . '/cache/' . $cache, $context->now);
        }
        return true;
    };
    $clock = static function () use ($context): int { return $context->now; };
    $reporter = static function (...$arguments) use ($context): void { $context->reports[] = $arguments; };
    $scheduler = new Scheduler($db, $root . '/tasks', $root . '/cache', $executor, $clock, $reporter);
    return [$scheduler, $db, $context, $executor, $clock, $reporter];
}

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'online_characters.php')]);
taskCheck(!$scheduler->isRunning(), 'The scheduler starts outside task execution.');
taskCheck($scheduler->runDue() === ['online_characters.php'], 'A due enabled task executes once.');
taskCheck(count($context->calls) === 1, 'Task execution invokes the injected executor once.');
taskCheck($context->calls[0] === realpath($context->root . '/tasks/online_characters.php'), 'Executors receive the canonical direct task path.');
taskCheck($db->rows[1]['cron_last_run'] === $context->now, 'Successful execution records the injected current time.');
taskCheck(($scheduler->state(1)['status'] ?? '') === 'completed', 'Admin task status records a successful result.');
taskCheck($scheduler->runDue() === [] && count($context->calls) === 1, 'An unexpired task interval prevents duplicate runs.');
$context->now += 59;
taskCheck($scheduler->runDue() === [], 'The task remains idle immediately before its interval expires.');
$context->now++;
taskCheck($scheduler->runDue() === ['online_characters.php'], 'The task runs when its interval expires.');
taskCheck(!$scheduler->isRunning(), 'Execution restores the scheduler running flag.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php', 60, 0), taskRow(2, 'other.php', 60, 1)]);
taskCheck($scheduler->runDue() === ['other.php'], 'Disabled automatic tasks are skipped.');
taskCheck($db->rows[1]['cron_last_run'] === null, 'Disabled tasks keep their original last-run value.');
taskCheck($scheduler->runNow(1), 'Administrators may explicitly run a disabled task.');
taskCheck($db->rows[1]['cron_status'] === 0, 'A manual run preserves disabled status.');
taskCheck(!$scheduler->runNow(999), 'Manual execution rejects a missing task.');
taskCheck($scheduler->runNow(1), 'Manual execution may deliberately bypass a recent successful run.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php')]);
taskCheck(count($scheduler->tasks()) === 1, 'Registered tasks are loaded from the fixture database.');
$reads = $db->listReads;
$scheduler->tasks();
taskCheck($db->listReads === $reads, 'The schedule snapshot avoids repeated list queries.');
$db->rows[2] = taskRow(2, 'other.php');
taskCheck(count($scheduler->tasks()) === 1, 'A fresh cached snapshot remains stable until invalidated.');
$scheduler->invalidate();
taskCheck(count($scheduler->tasks()) === 2 && $db->listReads > $reads, 'Schedule invalidation immediately exposes configuration changes.');
$reads = $db->listReads;
$scheduler->tasks(true);
taskCheck($db->listReads > $reads, 'Explicit fresh reads bypass the cached schedule.');
$db->rows[3] = taskRow(3, 'server_info.php');
$context->now += 31;
taskCheck(count($scheduler->tasks()) === 3, 'The schedule cache expires after its short freshness interval.');

[$scheduler, $db, $context, $executor, $clock, $reporter] = taskFixture([taskRow(1, 'custom.php')]);
$db->rows[1]['cron_last_run'] = $context->now;
$scheduler->tasks();
$connections = 0;
$lazyDatabase = static function () use ($db, &$connections) { $connections++; return $db; };
$nextRequest = new Scheduler($lazyDatabase, $context->root . '/tasks', $context->root . '/cache', $executor, $clock, $reporter);
taskCheck($connections === 0, 'Constructing a scheduler does not open its lazy database.');
taskCheck(count($nextRequest->tasks()) === 1 && $nextRequest->runDue() === [] && $connections === 0, 'A warm idle schedule serves a new request without opening a database.');
taskCheck($db->listReads === 1 && $db->rowReads === 0, 'Warm schedule reads and idle maintenance execute no database queries.');
taskCheck($nextRequest->runNow(1) && $connections === 1, 'Manual execution resolves the lazy database after acquiring its execution lock.');
$nextRequest->tasks(true);
$nextRequest->tasks(true);
taskCheck($connections === 1, 'Schedule reloads and task execution reuse the one resolved scheduler database.');
$reads = $db->listReads;
$context->now += 30;
$nextRequest->tasks();
taskCheck($db->listReads === $reads + 1, 'The in-request schedule catalog still expires at the original thirty-second boundary.');

[$scheduler, $db, $context, $executor, $clock, $reporter] = taskFixture([taskRow(1, 'custom.php')]);
$scheduler->tasks();
$connections = 0;
$lockedRequest = new Scheduler(static function () use ($db, &$connections) { $connections++; return $db; },
    $context->root . '/tasks', $context->root . '/cache', $executor, $clock, $reporter);
$lock = fopen($context->root . '/cache/automatic-tasks/runner.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Cannot acquire fixture runner lock.');
try { taskCheck(!$lockedRequest->runNow(1) && $connections === 0, 'A busy runner skips work without opening the lazy database.'); }
finally { flock($lock, LOCK_UN); fclose($lock); }

[$scheduler, $db, $context, $executor, $clock, $reporter] = taskFixture([taskRow(1, 'online_characters.php')]);
$cacheFile = $context->root . '/cache/online_characters.cache';
file_put_contents($cacheFile, 'previous-good-cache');
touch($cacheFile, $context->now - 600);
$context->mode = 'false';
taskCheck($scheduler->runDue() === [], 'An executor returning false is not a successful task.');
taskCheck($db->rows[1]['cron_last_run'] === null, 'Failed execution does not advance the success timestamp.');
taskCheck(($scheduler->state(1)['status'] ?? '') === 'failed' && ($scheduler->state(1)['retry_at'] ?? 0) === $context->now + 60, 'Admin task state exposes failure and its next permitted retry.');
taskCheck(file_get_contents($cacheFile) === 'previous-good-cache', 'A failed refresh leaves the last usable cache available.');
$nextRequest = new Scheduler($db, $context->root . '/tasks', $context->root . '/cache', $executor, $clock, $reporter);
taskCheck($nextRequest->runDue() === [] && count($context->calls) === 1, 'Failure backoff survives a new request/scheduler instance.');
$context->now += 59;
taskCheck($nextRequest->runDue() === [] && count($context->calls) === 1, 'Failure backoff suppresses retries for sixty seconds.');
$context->now++;
$context->mode = 'success';
taskCheck($nextRequest->runDue() === ['online_characters.php'], 'A failed task may retry when backoff expires.');
taskCheck(file_get_contents($cacheFile) === 'fixture-cache', 'A successful retry replaces the stale cache.');
taskCheck(count($context->reports) >= 1, 'Execution failures are reported through the injected reporter.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php')]);
$context->mode = 'throw';
ob_start(); $result = $scheduler->runDue(); $output = ob_get_clean();
taskCheck($result === [] && $output === '', 'Task exceptions are contained without corrupting page output.');
taskCheck(!$scheduler->isRunning() && $db->rows[1]['cron_last_run'] === null, 'Exception cleanup restores state without recording success.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php')]);
$context->mode = 'output';
ob_start(); $result = $scheduler->runDue(); $output = ob_get_clean();
taskCheck($result === ['custom.php'] && $output === '', 'Successful task output is discarded rather than leaking into responses.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'online_characters.php')]);
taskCheck(!$scheduler->refreshCache('unknown.cache') && $context->calls === [], 'Unknown cache names never trigger a task.');
taskCheck($scheduler->refreshCache('online_characters.cache'), 'A missing known cache triggers its enabled producer.');
taskCheck(is_file($context->root . '/cache/online_characters.cache'), 'The producer writes its private fixture cache.');
taskCheck(!$scheduler->refreshCache('online_characters.cache') && count($context->calls) === 1, 'A fresh cache does not rerun its producer.');
$context->now += 60;
taskCheck($scheduler->refreshCache('online_characters.cache') && count($context->calls) === 2, 'An expired cache refreshes at the configured task interval.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'online_characters.php', 60, 0)]);
taskCheck(!$scheduler->refreshCache('online_characters.cache') && $context->calls === [], 'Cache loading respects a disabled producer.');
[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php')]);
taskCheck(!$scheduler->refreshCache('online_characters.cache') && $context->calls === [], 'A known cache cannot run an unregistered producer.');
[$scheduler, $db, $context] = taskFixture([taskRow(1, 'server_info.php')]);
taskCheck($scheduler->refreshCache('server_info.cache'), 'The server information cache maps to its registered producer.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'online_characters.php')]);
$context->mode = 'empty-output';
taskCheck($scheduler->refreshCache('online_characters.cache'), 'An empty generated cache is a valid successful result.');
taskCheck(!$scheduler->refreshCache('online_characters.cache') && count($context->calls) === 1, 'An empty cache does not cause a refresh loop.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'online_characters.php')]);
$context->mode = 'missing-output';
$scheduler->refreshCache('online_characters.cache');
$scheduler->refreshCache('online_characters.cache');
taskCheck(count($context->calls) === 1, 'A producer leaving no cache does not rerun on every request.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'online_characters.php')]);
$context->mode = 'stale-output';
$cacheFile = $context->root . '/cache/online_characters.cache';
file_put_contents($cacheFile, 'previous-good-cache');
touch($cacheFile, $context->now - 600);
$scheduler->refreshCache('online_characters.cache');
$scheduler->refreshCache('online_characters.cache');
taskCheck(count($context->calls) === 1, 'A producer leaving a stale cache does not rerun on every request.');
taskCheck(file_get_contents($cacheFile) === 'previous-good-cache', 'An unchanged stale cache remains usable while the producer cools down.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'online_characters.php')]);
$innerResult = null; $runningDuringTask = null;
$context->during = static function () use ($scheduler, &$innerResult, &$runningDuringTask): void {
    $runningDuringTask = $scheduler->isRunning();
    $innerResult = $scheduler->refreshCache('online_characters.cache');
};
taskCheck($scheduler->refreshCache('online_characters.cache'), 'A producer may load other caches without recursive task execution.');
taskCheck($runningDuringTask === true && $innerResult === false && count($context->calls) === 1, 'Reentrant cache refresh is suppressed while a task runs.');

[$scheduler, $db, $context, $executor, $clock, $reporter] = taskFixture([taskRow(1, 'custom.php')]);
$contender = new Scheduler($db, $context->root . '/tasks', $context->root . '/cache', $executor, $clock, $reporter);
$contenderResult = null;
$context->during = static function () use ($contender, &$contenderResult): void { $contenderResult = $contender->runDue(); };
taskCheck($scheduler->runDue() === ['custom.php'], 'The first scheduler acquires the runner lock.');
taskCheck($contenderResult === [] && count($context->calls) === 1, 'A concurrent runner skips execution without waiting or duplicating tasks.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php')]);
$scheduler->tasks();
$db->rows[1]['cron_last_run'] = $context->now;
taskCheck($scheduler->runDue() === [] && $context->calls === [], 'A locked task rereads its latest success timestamp before execution.');
taskCheck($db->rowReads >= 1, 'Task execution verifies the current database row after acquiring the lock.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php')]);
$scheduler->tasks();
$db->rows[1]['cron_status'] = 0;
taskCheck($scheduler->runDue() === [] && $context->calls === [], 'A task disabled after schedule loading is not executed.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php')]);
$scheduler->tasks();
$db->rows[1]['cron_file_run'] = '../custom.php';
taskCheck($scheduler->runDue() === [] && $context->calls === [], 'Execution validates the latest task filename after locking.');

foreach (['cron.php', '../custom.php', 'tasks/custom.php', '..\\custom.php', 'custom.php/extra', 'custom.PHP', 'missing.php', "custom.php\0.php"] as $unsafeFile) {
    [$scheduler, $db, $context] = taskFixture([taskRow(1, $unsafeFile)]);
    taskCheck(!$scheduler->runNow(1) && $context->calls === [], 'Unsafe, non-deployed or dispatcher task names are rejected: ' . str_replace("\0", '[NUL]', $unsafeFile));
}

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php'), taskRow(2, 'other.php'), taskRow(3, 'server_info.php')]);
taskCheck(count($scheduler->runDue(1)) === 1 && count($context->calls) === 1, 'Automatic work obeys the configured task-count limit.');
taskCheck(count($scheduler->runDue(1)) === 1 && count($context->calls) === 2, 'The next request progresses to another due task.');
taskCheck(is_array($scheduler->state(1)), 'The admin interface can inspect a task state without executing it.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php'), taskRow(2, 'other.php'), taskRow(3, 'server_info.php')]);
$context->during = static function (): void { usleep(30000); };
taskCheck(count($scheduler->runDue(3, 0.02)) === 1 && count($context->calls) === 1, 'The request time budget prevents starting more tasks after a slow task.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'custom.php', 1)]);
$scheduler->runDue();
$context->now += 1;
taskCheck($scheduler->runDue() === [], 'Very small configured intervals are bounded to protect request-driven execution.');
$context->now += 59;
taskCheck($scheduler->runDue() === ['custom.php'], 'A bounded short interval becomes due after one minute.');

[$scheduler, $db, $context] = taskFixture([taskRow(1, 'external.php')]);
$outside = $context->root . '/outside.php';
file_put_contents($outside, '<?php /* Isolated outside-task-directory fixture. */');
if (@symlink($outside, $context->root . '/tasks/external.php')) {
    taskCheck(!$scheduler->runNow(1) && $context->calls === [], 'A direct-looking symlink cannot execute outside the deployed task directory.');
} else {
    echo "NOTE: External-file symlink fixture skipped; this environment cannot create file symlinks.\n";
}

echo "PASS: $checks automatic task checks. Isolated fixture database, task files and caches only.\n";
