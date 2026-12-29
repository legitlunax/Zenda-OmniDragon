<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/includes/backend/autoload.php';

use WebEngine\Backend\Tasks\Scheduler;

final class IntegrationTaskDatabase
{
    public $rows = [];
    public $queries = [];
    public $singleQueries = [];
    public $listReads = 0;
    public $failNext = false;
    public $error = 'Fixture database rejected the mutation.';

    public function query_fetch(string $sql, array $parameters = []): array
    {
        if (stripos($sql, 'SELECT * FROM ZendaWeb_CRON') !== 0) throw new RuntimeException('Unexpected fixture read.');
        $this->listReads++;
        return array_values($this->rows);
    }

    public function query_fetch_single(string $sql, array $parameters = [])
    {
        if (stripos($sql, 'SELECT * FROM ZendaWeb_CRON') !== 0 || count($parameters) !== 1) throw new RuntimeException('Unexpected fixture row read.');
        $this->singleQueries[] = [$sql, $parameters];
        if ($this->comparesFilename($sql)) {
            foreach ($this->rows as $row) if ($row['cron_file_run'] === $parameters[0]) return $row;
            return false;
        }
        return $this->rows[(int)$parameters[0]] ?? false;
    }

    public function query(string $sql, array $parameters = []): bool
    {
        $this->queries[] = [$sql, $parameters];
        if ($this->failNext) { $this->failNext = false; return false; }
        if (stripos($sql, 'INSERT INTO ZendaWeb_CRON') === 0) {
            $id = $this->rows ? max(array_keys($this->rows)) + 1 : 1;
            $this->rows[$id] = integrationRow($id, (string)$parameters[1], (int)$parameters[2], (int)$parameters[3]);
            $this->rows[$id]['cron_name'] = $parameters[0];
            return true;
        }
        if (stripos($sql, 'DELETE FROM ZendaWeb_CRON') === 0) { unset($this->rows[(int)$parameters[0]]); return true; }
        if (stripos($sql, 'UPDATE ZendaWeb_CRON') !== 0) throw new RuntimeException('Unexpected fixture mutation.');
        if (stripos($sql, 'SET cron_status = ?') !== false) {
            $this->rows[(int)$parameters[1]]['cron_status'] = (int)$parameters[0];
        } elseif (stripos($sql, 'SET cron_status =') !== false) {
            $status = stripos($sql, 'cron_status = 1') !== false ? 1 : 0;
            foreach ($this->rows as &$row) $row['cron_status'] = $status;
            unset($row);
        } elseif (stripos($sql, 'SET cron_run_time') !== false) {
            $this->rows[(int)$parameters[1]]['cron_run_time'] = (int)$parameters[0];
        } elseif (stripos($sql, 'SET cron_last_run = NULL') !== false) {
            if ($parameters) $this->rows[(int)$parameters[0]]['cron_last_run'] = null;
            else { foreach ($this->rows as &$row) $row['cron_last_run'] = null; unset($row); }
        } elseif (stripos($sql, 'SET cron_last_run = ?') !== false) {
            if ($this->comparesFilename($sql)) {
                foreach ($this->rows as &$row) {
                    if ($row['cron_file_run'] === $parameters[1]) $row['cron_last_run'] = (int)$parameters[0];
                }
                unset($row);
            } elseif (stripos($sql, 'WHERE cron_id') !== false) {
                $this->rows[(int)$parameters[1]]['cron_last_run'] = (int)$parameters[0];
            } else throw new RuntimeException('Unexpected fixture completion update.');
        } else throw new RuntimeException('Unexpected fixture update: ' . $sql);
        return true;
    }

    private function comparesFilename(string $sql): bool
    {
        if (!preg_match('/\bWHERE\b.*\bcron_file_run\b/i', $sql)) return false;
        // Model the deployed legacy SQL Server TEXT column: raw '=' is unsupported.
        if (!preg_match('/CAST\s*\(\s*cron_file_run\s+AS\s+N?VARCHAR\s*\(\s*(?:[0-9]+|MAX)\s*\)\s*\)\s*=\s*\?/i', $sql)) {
            throw new RuntimeException('Fixture SQL Server error 402: TEXT cannot be compared directly with varchar.');
        }
        return true;
    }
}

final class IntegrationServices
{
    public $scheduler;
    public $resolutions = 0;
    public function get(string $name): Scheduler
    {
        if ($name !== 'tasks') throw new RuntimeException('Unexpected service requested by integration fixture.');
        $this->resolutions++;
        return $this->scheduler;
    }
}
final class IntegrationConfiguration
{
    public function legacy(): array { return ['language_debug' => false]; }
}
final class IntegrationBackend
{
    public $catalog;
    public function __construct() { $this->catalog = new IntegrationServices(); }
    public function services(): IntegrationServices { return $this->catalog; }
    public function config(): IntegrationConfiguration { return new IntegrationConfiguration(); }
}
function backend(): IntegrationBackend { return $GLOBALS['integrationBackend']; }
class Connection
{
    public static $database;
    public static $calls = [];
    public static function Database(string $name): IntegrationTaskDatabase
    {
        if (!in_array($name, ['Me_MuOnline', 'ZendaWeb'], true)) throw new RuntimeException('Only the fixture task database is available.');
        self::$calls[] = $name;
        return self::$database;
    }
}

function integrationRow(int $id, string $file, int $interval = 60, int $status = 1, $lastRun = null): array
{
    return ['cron_id' => $id, 'cron_name' => 'Fixture ' . $id, 'cron_file_run' => $file,
        'cron_run_time' => $interval, 'cron_status' => $status, 'cron_last_run' => $lastRun,
        'cron_protected' => 0, 'cron_file_md5' => 'fixture'];
}

$root = __DIR__ . '/runtime-automatic-integration-' . getmypid() . '-' . bin2hex(random_bytes(4));
mkdir($root . '/cache', 0700, true);
mkdir($root . '/tasks', 0700, true);
register_shutdown_function(static function () use ($root): void {
    if (!is_dir($root)) return;
    $remove = static function (string $directory) use (&$remove): void {
        foreach (scandir($directory) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $path = $directory . '/' . $entry;
            if (is_dir($path) && !is_link($path)) $remove($path); else @unlink($path);
        }
        @rmdir($directory);
    };
    $remove($root);
});
define('access', 'index');
define('__PATH_CACHE__', $root . '/cache/');
define('__PATH_CRON__', $root . '/tasks/');
define('ZendaWeb_CRON', 'ZendaWeb_CRON');
foreach (['online_characters.php', 'server_info.php', 'custom.php', 'other.php', 'cron.php', 'readme.txt'] as $file) {
    file_put_contents(__PATH_CRON__ . $file, '<?php /* Fixture: injected executor, never included. */');
}
$integrationBackend = new IntegrationBackend();
$integrationDatabase = new IntegrationTaskDatabase();
Connection::$database = $integrationDatabase;
$lang = ['error_49' => 'Invalid ID.', 'error_50' => 'Invalid deployed task.', 'error_106' => 'Missing task field.', 'error_107' => 'Task already exists.'];
// The guarded legacy bootstrap sees the fixture backend() above, never creates a Kernel.
require_once dirname(__DIR__, 2) . '/includes/functions.php';

$checks = 0;
function integrationCheck(bool $condition, string $message): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}
function integrationException(callable $action): bool
{
    try { $action(); return false; } catch (Throwable $error) { return true; }
}
function integrationFixture(array $rows): array
{
    global $integrationDatabase, $integrationBackend;
    $integrationDatabase->rows = [];
    foreach ($rows as $row) $integrationDatabase->rows[$row['cron_id']] = $row;
    $context = (object)['now' => time(), 'calls' => [], 'paths' => [], 'mode' => 'success', 'during' => null, 'reports' => []];
    $executor = static function (string $path) use ($context) {
        $context->calls[] = basename($path);
        $context->paths[] = $path;
        if (is_callable($context->during)) ($context->during)();
        if ($context->mode === 'false') return false;
        if (basename($path) === 'online_characters.php') {
            $data = $context->mode === 'empty' ? [] : ['Knight', 'Wizard'];
            if (!updateCacheFile('online_characters.cache', encodeCache($data))) return false;
            touch(__PATH_CACHE__ . 'online_characters.cache', $context->now);
        } elseif (basename($path) === 'server_info.php') {
            if (!UpdateCache('server_info.cache', BuildCacheData([['12', '34']]))) return false;
            touch(__PATH_CACHE__ . 'server_info.cache', $context->now);
        }
        return true;
    };
    $scheduler = new Scheduler($integrationDatabase, __PATH_CRON__, __PATH_CACHE__, $executor,
        static function () use ($context): int { return $context->now; },
        static function (Throwable $error) use ($context): void { $context->reports[] = $error; });
    $scheduler->invalidate();
    $integrationBackend->catalog->scheduler = $scheduler;
    return [$scheduler, $context];
}

integrationCheck(!class_exists('WebEngine\\Backend\\Kernel', false), 'The integration suite never initializes the real application kernel.');
integrationCheck(updateCacheFile('missing.cache', '{"old":"long original contents"}'), 'The cache writer creates a previously missing snapshot.');
integrationCheck(is_file(__PATH_CACHE__ . 'missing.cache'), 'Created snapshots reside only in the private fixture cache.');
integrationCheck(updateCacheFile('missing.cache', '{}') && file_get_contents(__PATH_CACHE__ . 'missing.cache') === '{}', 'Atomic replacement removes old trailing content.');
integrationCheck(glob(__PATH_CACHE__ . '.cache-*') === [], 'Atomic writes leave no temporary snapshots behind.');
integrationCheck(!updateCacheFile('../escaped.cache', 'unsafe') && !is_file($root . '/escaped.cache'), 'Cache writes reject paths outside the cache directory.');
integrationCheck(updateCacheFile('zero-byte.cache', '') && filesize(__PATH_CACHE__ . 'zero-byte.cache') === 0, 'An intentional empty snapshot can be written atomically.');
mkdir(__PATH_CACHE__ . 'occupied.cache');
set_error_handler(static function (): bool { return true; });
try { $failedReplacement = updateCacheFile('occupied.cache', 'new snapshot'); }
finally { restore_error_handler(); }
integrationCheck(!$failedReplacement && is_dir(__PATH_CACHE__ . 'occupied.cache'), 'A failed replacement reports failure and preserves the original target.');
integrationCheck(glob(__PATH_CACHE__ . '.cache-*') === [], 'A failed cache replacement cleans its temporary snapshot.');
$timestamp = time();
integrationCheck(UpdateCache('legacy.cache', BuildCacheData([['Knight', '120'], ['Wizard', '99']])), 'Legacy snapshots use the same atomic cache writer.');
$lines = LoadCacheData('legacy.cache');
integrationCheck((int)$lines[0][0] >= $timestamp && (int)$lines[0][0] <= time(), 'Legacy snapshot timestamps remain compatible.');
integrationCheck($lines[1] === ['Knight', '120'] && $lines[2] === ['Wizard', '99'], 'Legacy cache loading preserves its row and column format.');
integrationCheck(updateCacheFile('empty-json.cache', encodeCache([])) && loadCache('empty-json.cache') === [], 'An encoded empty JSON array remains an empty successful cache read.');
integrationCheck(loadCache('nonexistent.cache') === null, 'A missing unrelated cache retains its existing null result.');
integrationCheck($integrationBackend->catalog->resolutions === 0, 'Unmapped cache reads never resolve the automatic task service.');

[$scheduler, $context] = integrationFixture([integrationRow(101, 'online_characters.php')]);
updateCacheFile('online_characters.cache', encodeCache(['OldKnight']));
touch(__PATH_CACHE__ . 'online_characters.cache', $context->now - 600);
integrationCheck(loadCache('online_characters.cache') === ['Knight', 'Wizard'], 'Mapped JSON cache reads refresh stale data before returning it.');
integrationCheck($context->calls === ['online_characters.php'], 'The cache read invokes exactly its registered producer.');
integrationCheck($context->paths[0] === realpath(__PATH_CRON__ . 'online_characters.php'), 'The integrated cache hook executes only the canonical deployed task path.');
integrationCheck(loadCache('online_characters.cache') === ['Knight', 'Wizard'] && count($context->calls) === 1, 'Repeated fresh JSON cache reads do not rerun a producer.');
integrationCheck($integrationDatabase->rows[101]['cron_last_run'] === $context->now, 'Integrated cache refresh records successful task completion.');

[$scheduler, $context] = integrationFixture([integrationRow(102, 'server_info.php')]);
UpdateCache('server_info.cache', BuildCacheData([['1', '2']]));
touch(__PATH_CACHE__ . 'server_info.cache', $context->now - 600);
$lines = LoadCacheData('server_info.cache');
integrationCheck($lines[1] === ['12', '34'] && $context->calls === ['server_info.php'], 'Legacy cache loading also refreshes its mapped producer before reading.');

[$scheduler, $context] = integrationFixture([integrationRow(103, 'online_characters.php')]);
$context->mode = 'empty';
updateCacheFile('online_characters.cache', encodeCache(['OldKnight']));
touch(__PATH_CACHE__ . 'online_characters.cache', $context->now - 600);
integrationCheck(loadCache('online_characters.cache') === [], 'A successful refresh can clear the previous online list.');
integrationCheck(loadCache('online_characters.cache') === [] && count($context->calls) === 1, 'An empty refreshed online list remains valid without a refresh loop.');

[$scheduler, $context] = integrationFixture([integrationRow(104, 'online_characters.php')]);
$context->mode = 'false';
updateCacheFile('online_characters.cache', encodeCache(['PreviousGoodKnight']));
touch(__PATH_CACHE__ . 'online_characters.cache', $context->now - 600);
integrationCheck(loadCache('online_characters.cache') === ['PreviousGoodKnight'], 'A failed producer preserves the last usable snapshot for readers.');
integrationCheck(loadCache('online_characters.cache') === ['PreviousGoodKnight'] && count($context->calls) === 1, 'Integrated cache reads respect failure retry backoff.');
integrationCheck($integrationDatabase->rows[104]['cron_last_run'] === null && count($context->reports) === 1, 'A failed integrated refresh reports failure without recording success.');

[$scheduler, $context] = integrationFixture([integrationRow(105, 'online_characters.php'), integrationRow(106, 'server_info.php')]);
updateCacheFile('online_characters.cache', encodeCache(['BeforeRefresh']));
touch(__PATH_CACHE__ . 'online_characters.cache', $context->now - 600);
UpdateCache('server_info.cache', BuildCacheData([['5', '6']]));
touch(__PATH_CACHE__ . 'server_info.cache', $context->now - 600);
$insideJson = null; $insideLegacy = null;
$context->during = static function () use (&$insideJson, &$insideLegacy): void {
    $insideJson = loadCache('online_characters.cache');
    $insideLegacy = LoadCacheData('server_info.cache');
};
integrationCheck(loadCache('online_characters.cache') === ['Knight', 'Wizard'], 'The outer cache read finishes when a producer reads caches itself.');
integrationCheck($insideJson === ['BeforeRefresh'] && $insideLegacy[1] === ['5', '6'], 'Nested cache readers receive existing snapshots while the task runs.');
integrationCheck($context->calls === ['online_characters.php'], 'Recursive cache hooks do not trigger nested or duplicate producer execution.');

[$scheduler, $context] = integrationFixture([integrationRow(107, 'custom.php')]);
$connectionsBeforeManager=count(Connection::$calls);
$manager = new CronManager();
integrationCheck(count(Connection::$calls)===$connectionsBeforeManager, 'Task administration construction cannot open an independent database connection.');
$manager->setId(107);
$scheduler->tasks();
$snapshotBeforeFailure=file_get_contents(__PATH_CACHE__.'automatic-tasks/schedule.json');
$integrationDatabase->failNext=true;
integrationCheck(integrationException(static function()use($manager):void{$manager->disableCron();}), 'SDK task administration propagates a rejected database mutation.');
integrationCheck($integrationDatabase->rows[107]['cron_status']===1&&file_get_contents(__PATH_CACHE__.'automatic-tasks/schedule.json')===$snapshotBeforeFailure, 'A rejected mutation preserves task state and the shared schedule snapshot.');
$manager->disableCron();
integrationCheck($scheduler->tasks()[0]['cron_status'] === 0, 'Disabling a task immediately invalidates the cached schedule catalog.');
$manager->enableCron();
integrationCheck($scheduler->tasks()[0]['cron_status'] === 1, 'Enabling a task immediately invalidates the cached schedule catalog.');
$manager->setInterval(300);
integrationCheck($manager->updateInterval() && $scheduler->tasks()[0]['cron_run_time'] === 300, 'Saved refresh intervals become visible without waiting for schedule cache expiry.');
$manager->setInterval(13);
integrationCheck(integrationException(static function () use ($manager): void { $manager->updateInterval(); }), 'Task interval changes reject unsupported refresh choices.');
integrationCheck($integrationDatabase->rows[107]['cron_run_time'] === 300, 'A rejected refresh interval preserves the stored setting.');
integrationCheck($manager->taskAvailable('custom.php') && !$manager->taskAvailable('../custom.php') && !$manager->taskAvailable('cron.php'), 'Task selection accepts direct deployed PHP files and rejects unsafe paths and the dispatcher.');
integrationCheck(integrationException(static function () use ($manager): void { $manager->setFile('readme.txt'); }), 'Non-PHP deployed files cannot be registered as tasks.');
$manager->setName('Additional fixture task');
$manager->setFile('other.php');
$manager->setInterval(600);
$scheduler->tasks();
integrationCheck($manager->addCron() && count($scheduler->tasks()) === 2, 'Adding a deployed task invalidates the schedule snapshot.');
$beforeDuplicate = count($integrationDatabase->queries);
integrationCheck(integrationException(static function () use ($manager): void { $manager->addCron(); }), 'The same deployed task cannot be registered twice when filename columns use SQL Server TEXT.');
integrationCheck(count($integrationDatabase->rows) === 2 && count($integrationDatabase->queries) === $beforeDuplicate, 'A duplicate task is rejected before any insertion or schedule mutation.');
$duplicateLookup = end($integrationDatabase->singleQueries);
integrationCheck($duplicateLookup[1] === ['other.php'], 'Duplicate detection binds the selected canonical task filename as a parameter.');
$manager->deleteCron();
integrationCheck(count($scheduler->tasks()) === 1 && $scheduler->tasks()[0]['cron_file_run'] === 'other.php', 'Deleting a task invalidates the schedule snapshot.');
$manager->disableAll();
integrationCheck($scheduler->tasks()[0]['cron_status'] === 0, 'Disabling all tasks invalidates the schedule snapshot.');
$manager->enableAll();
integrationCheck($scheduler->tasks()[0]['cron_status'] === 1, 'Enabling all tasks invalidates the schedule snapshot.');
$integrationDatabase->rows[108]['cron_last_run'] = $context->now;
$scheduler->invalidate(); $scheduler->tasks();
$manager->resetAllLastRun();
integrationCheck($scheduler->tasks()[0]['cron_last_run'] === null, 'Resetting all task run times invalidates the schedule snapshot.');
$manager->setId(108);
$integrationDatabase->rows[108]['cron_last_run']=$context->now;
$scheduler->invalidate();$scheduler->tasks();
integrationCheck($manager->resetCronLastRun()&&$scheduler->tasks()[0]['cron_last_run']===null, 'SDK single-task reset invalidates the same schedule snapshot.');
$writesBeforeInvalid=count($integrationDatabase->queries);
foreach([['setTaskEnabled',[0,true]],['deleteTask',[0]],['resetTaskLastRun',[0]],['setTaskInterval',[108,0]],['registerTask',['Unsafe','../custom.php',60]],['registerTask',['Dispatcher','cron.php',60]],['registerTask',['Empty interval','custom.php',0]]] as [$operation,$arguments]){
    integrationCheck(integrationException(static function()use($scheduler,$operation,$arguments):void{$scheduler->$operation(...$arguments);}), 'SDK rejects invalid task administration command: '.$operation);
}
integrationCheck(count($integrationDatabase->queries)===$writesBeforeInvalid, 'Invalid SDK administration commands never submit writes.');
$managerSource=(string)file_get_contents(dirname(__DIR__,2).'/includes/classes/class.cron.php');
integrationCheck(!preg_match('/Connection::Database|->(?:query|query_fetch|query_fetch_single)\s*\(|SELECT |INSERT INTO |UPDATE |DELETE FROM /',$managerSource), 'Legacy task manager cannot bypass SDK persistence.');

[$scheduler, $context] = integrationFixture([integrationRow(109, 'custom.php')]);
$scheduler->tasks();
mkdir(__PATH_CACHE__ . 'automatic-tasks/task-109.json');
set_error_handler(static function (): bool { return true; });
try { $failedStateWrite = $scheduler->runNow(109); }
finally { restore_error_handler(); }
integrationCheck(!$failedStateWrite && !$scheduler->isRunning(), 'A task-state storage failure is contained and releases the active runner.');
integrationCheck(count($context->reports) === 1 && count($context->calls) === 1, 'A task-state storage failure is reported without executing the task twice.');
integrationCheck(glob(__PATH_CACHE__ . 'automatic-tasks/.task-*') === [], 'A failed task-state write cleans its temporary files.');
rmdir(__PATH_CACHE__ . 'automatic-tasks/task-109.json');
integrationCheck($scheduler->runNow(109) && ($scheduler->state(109)['status'] ?? '') === 'completed', 'Task execution recovers after state storage becomes writable again.');

[$scheduler, $context] = integrationFixture([integrationRow(110, 'custom.php'), integrationRow(111, 'other.php')]);
$beforeCompletion = time();
integrationCheck(updateCronLastRun('custom.php') === true, 'Legacy task completion updates work with deployed SQL Server TEXT filenames.');
integrationCheck($integrationDatabase->rows[110]['cron_last_run'] >= $beforeCompletion && $integrationDatabase->rows[110]['cron_last_run'] <= time(), 'Legacy completion stores a current integer timestamp in the matching task.');
integrationCheck($integrationDatabase->rows[111]['cron_last_run'] === null, 'Filename-based completion leaves unrelated registered tasks untouched.');
$completionUpdate = end($integrationDatabase->queries);
integrationCheck(is_int($completionUpdate[1][0]) && $completionUpdate[1][1] === 'custom.php', 'Legacy completion binds the timestamp and canonical task filename separately.');
$originalCompletion = $integrationDatabase->rows[110]['cron_last_run'];
$integrationDatabase->failNext = true;
integrationCheck(updateCronLastRun('custom.php') !== true && $integrationDatabase->rows[110]['cron_last_run'] === $originalCompletion, 'A rejected completion update preserves the stored success time and reports failure.');
integrationCheck(integrationException(static function () use ($integrationDatabase): void {
    $integrationDatabase->query_fetch_single('SELECT * FROM ZendaWeb_CRON WHERE cron_file_run = ?', ['custom.php']);
}), 'The compatibility fixture rejects raw equality comparisons on its simulated SQL Server TEXT column.');

integrationCheck(in_array(array_unique(Connection::$calls), [['Me_MuOnline'], ['ZendaWeb']], true), 'Legacy task administration uses only the injected fixture database connection.');
integrationCheck(!class_exists('WebEngine\\Backend\\Kernel', false), 'Real cache and legacy administration functions never initialize production backend services.');
integrationCheck(glob(__PATH_CACHE__ . '.cache-*') === [], 'Integrated producers leave no temporary cache garbage behind.');
echo "PASS: $checks automatic task integration checks. Real cache functions and Scheduler, isolated fixtures only.\n";
