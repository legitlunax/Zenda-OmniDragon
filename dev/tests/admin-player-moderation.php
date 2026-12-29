<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2).'/includes/backend/autoload.php';
require dirname(__DIR__, 2).'/includes/config/xteam.tables.php';
require dirname(__DIR__, 2).'/includes/config/webengine.tables.php';

use WebEngine\Backend\Admin\PlayerModeration;

$checks = 0;
$twoDatabases = false;
function config($key, $unused = false) { return ['SQL_USE_2_DB' => $GLOBALS['twoDatabases'], 'SQL_DB_NAME' => 'GameFixture'][$key] ?? null; }
function moderationCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    ++$checks;
}
function moderationThrows(callable $operation, string $class, string $label): void {
    try { $operation(); } catch (Throwable $error) { moderationCheck($error instanceof $class, $label); return; }
    throw new RuntimeException('FAIL: '.$label.' did not throw.');
}

/** In-memory SQL Server model; never opens the configured database or game files. */
final class ModerationPdo
{
    public array $data;
    public array $queries = [];
    public array $writes = [];
    public array $offlineTables = [];
    public bool $offlinePlayer = false;
    public bool $active = false;
    public bool $failCommit = false;
    public ?int $failWrite = null;
    public ?string $failRead = null;
    public int $rollbacks = 0;
    public int $closed = 0;
    private array $before = [];

    public function __construct() {
        $this->data = [
            'MEMB_INFO' => [['memb___id' => 'Player', 'bloc_code' => 0]],
            'MEMB_STAT' => [['memb___id' => 'Player', 'ConnectStat' => 0]],
            'ZendaWeb_BANS' => [], 'ZendaWeb_BAN_LOG' => [],
            'ZendaWeb_CRON' => [], 'ZendaWeb_BLOCKED_IP' => [],
        ];
    }
    public function prepare(string $sql) { return new ModerationStatement($this, $sql); }
    public function beginTransaction(): bool { $this->before = $this->data; $this->active = true; return true; }
    public function inTransaction(): bool { return $this->active; }
    public function commit(): bool { if ($this->failCommit) return false; $this->active = false; return true; }
    public function rollBack(): bool { $this->data = $this->before; $this->active = false; ++$this->rollbacks; return true; }
    public function execute(string $sql, array $parameters): array {
        $this->queries[] = [$sql, $parameters, $this->active];
        if ($this->failRead !== null && strpos($sql, $this->failRead) !== false) throw new RuntimeException('Injected read failure.');
        if (strpos($sql, 'INFORMATION_SCHEMA.COLUMNS') !== false) return isset($this->offlineTables[$parameters[1]]) ? [['COLUMN_NAME' => 'Name']] : [];
        if (strpos($sql, 'SELECT TOP 1 o.[Name]') === 0) return $this->offlinePlayer ? [['Name' => 'Hero']] : [];
        if (!preg_match('/(?:FROM|UPDATE|INTO) (?:\[[^\]]+\]\.)?dbo\.\[([^\]]+)\]/', $sql, $tableMatch)) throw new RuntimeException('Unexpected fixture SQL: '.$sql);
        $table = $tableMatch[1];
        $rows = $this->data[$table] ?? [];
        if (strpos($sql, 'SELECT ') === 0 || strpos($sql, 'WITH blocks AS') === 0) {
            if (strpos($sql, 'WITH blocks AS') === 0) {
                usort($rows, static fn(array $a, array $b): int => $b['id'] <=> $a['id']);
                if (!preg_match('/WHERE row_num>([0-9]+) AND row_num<=([0-9]+)/', $sql, $paging)) throw new RuntimeException('Paging bounds must be validated integer literals for legacy ODBC.');
                return array_slice($rows, (int)$paging[1], (int)$paging[2] - (int)$paging[1]);
            }
            if (strpos($sql, 'CAST([cron_file_run] AS VARCHAR(260))=?') !== false) $rows = array_values(array_filter($rows, static fn(array $row): bool => $row['cron_file_run'] === $parameters[0]));
            elseif (preg_match('/WHERE \[([^\]]+)\]=\?/', $sql, $where)) $rows = array_values(array_filter($rows, static fn(array $row): bool => (string)($row[$where[1]] ?? '') === (string)$parameters[0]));
            if (strpos($sql, 'ORDER BY [ban_date] DESC') !== false) usort($rows, static fn(array $a, array $b): int => $b['ban_date'] <=> $a['ban_date']);
            preg_match('/SELECT (?:TOP 1 )?(.+?) FROM /', $sql, $select);
            $selected = [];
            foreach ($rows as $row) {
                $result = [];
                foreach (explode(',', $select[1]) as $column) {
                    if (!preg_match('/\[([^\]]+)\](?: AS ([a-z_]+))?/', $column, $field)) throw new RuntimeException('Unexpected selected field.');
                    $result[$field[2] ?? $field[1]] = $row[$field[1]] ?? null;
                }
                $selected[] = $result;
            }
            return strpos($sql, 'SELECT TOP 1') === 0 ? array_slice($selected, 0, 1) : $selected;
        }
        if (!$this->active) throw new RuntimeException('Mutation outside a transaction.');
        $this->writes[] = [$sql, $parameters];
        if ($this->failWrite === count($this->writes)) throw new RuntimeException('Injected write failure.');
        if (strpos($sql, 'DELETE FROM ') === 0) {
            preg_match('/WHERE \[([^\]]+)\]=\?/', $sql, $where);
            $this->data[$table] = array_values(array_filter($rows, static fn(array $row): bool => (string)$row[$where[1]] !== (string)$parameters[0]));
        } elseif (strpos($sql, 'UPDATE ') === 0) {
            preg_match('/SET (.+?) WHERE \[([^\]]+)\]=\?/', $sql, $update);
            $assignments = explode(',', $update[1]);
            foreach ($this->data[$table] as &$row) if ((string)$row[$update[2]] === (string)$parameters[count($assignments)]) {
                foreach ($assignments as $index => $column) { preg_match('/\[([^\]]+)\]/', $column, $field); $row[$field[1]] = $parameters[$index]; }
            }
            unset($row);
        } elseif (strpos($sql, 'INSERT INTO ') === 0) {
            preg_match('/\((.+?)\) VALUES/', $sql, $insert);
            $row = [];
            foreach (explode(',', $insert[1]) as $index => $column) $row[trim($column, '[] ')] = $parameters[$index];
            if ($table === 'ZendaWeb_CRON') $row['cron_id'] = 1;
            if ($table === 'ZendaWeb_BLOCKED_IP') $row['id'] = count($rows) + 1;
            $this->data[$table][] = $row;
        } else throw new RuntimeException('Unexpected fixture mutation.');
        return [];
    }
}
final class ModerationStatement
{
    private ModerationPdo $pdo;
    private string $sql;
    private array $rows = [];
    public function __construct(ModerationPdo $pdo, string $sql) { $this->pdo = $pdo; $this->sql = $sql; }
    public function execute(array $parameters): bool { $this->rows = $this->pdo->execute($this->sql, $parameters); return true; }
    public function fetchAll($mode): array { return $this->rows; }
    public function closeCursor(): void { ++$this->pdo->closed; }
}
final class ModerationFacade
{
    public ModerationPdo $pdo;
    public int $transactions = 0;
    public function __construct(ModerationPdo $pdo) { $this->pdo = $pdo; }
    public function fetchAllOrFail(string $sql, array $parameters): array { return $this->pdo->execute($sql, $parameters); }
    public function fetchOneOrFail(string $sql, array $parameters): ?array { return $this->fetchAllOrFail($sql, $parameters)[0] ?? null; }
    public function executeOrFail(string $sql, array $parameters): int { $this->pdo->execute($sql, $parameters); return 1; }
    public function transaction(callable $operation): void {
        if ($this->pdo->inTransaction()) throw new LogicException('Nested fixture transaction.');
        ++$this->transactions;
        $this->pdo->beginTransaction();
        try { $operation($this); if (!$this->pdo->commit()) throw new RuntimeException('Fixture commit failed.'); }
        catch (Throwable $error) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $error; }
    }
}

foreach ([false, true] as $facade) {
    $pdo = new ModerationPdo();
    $database = $facade ? new ModerationFacade($pdo) : $pdo;
    $refreshes = $invalidations = 0;
    $moderation = new PlayerModeration($database, static function () use (&$refreshes, $pdo): void { moderationCheck(!$pdo->active, 'IP cache refresh follows commit.'); ++$refreshes; }, static function () use (&$invalidations, $pdo): void { moderationCheck(!$pdo->active, 'Scheduler invalidation follows commit.'); ++$invalidations; });
    $pdo->data['ZendaWeb_BANS'][] = ['account_id' => 'Player', 'banned_by' => 'Staff', 'ban_days' => 1, 'ban_date' => 1, 'ban_reason' => 'Stale'];
    $moderation->ban('Player', 0, 'Rule violation', 'Staff');
    moderationCheck($pdo->data['MEMB_INFO'][0]['bloc_code'] === 1 && !$pdo->data['ZendaWeb_BANS'] && $pdo->data['ZendaWeb_BAN_LOG'][0]['ban_type'] === 'permanent', 'Permanent ban clears stale timers and logs history atomically.');
    moderationCheck($moderation->banState('Player')['blocked'] && $moderation->banState('Player')['scheduled'] === null, 'Permanent ban state is available to the form.');
    moderationThrows(static fn() => $moderation->ban('Player', 1, '', 'Staff'), DomainException::class, 'Already blocked accounts cannot be banned twice.');
    $moderation->unban('Player', 'Staff');
    moderationCheck($pdo->data['MEMB_INFO'][0]['bloc_code'] === 0 && count($pdo->data['ZendaWeb_BAN_LOG']) === 1, 'Unban restores access and preserves history.');
    $moderation->ban('Player', 36500, 'Timed reason', 'Staff');
    moderationCheck($moderation->banState('Player')['scheduled']['ban_days'] === 36500 && count($pdo->data['ZendaWeb_CRON']) === 1 && $invalidations === 1, 'Timed ban installs its protected task and invalidates the scheduler.');
    $moderation->unban('Player', 'Staff');
    $pdo->data['ZendaWeb_CRON'][0]['cron_status'] = 0;
    $moderation->ban('Player', 1, '', 'Staff');
    moderationCheck(count($pdo->data['ZendaWeb_CRON']) === 1 && $pdo->data['ZendaWeb_CRON'][0]['cron_status'] === 1 && $invalidations === 2, 'A disabled existing unban task is enabled without duplication.');
    $moderation->unban('Player', 'Staff');
    $moderation->blockIp('2001:0db8:0000:0000:0000:0000:0000:0001', 'Staff');
    moderationCheck($pdo->data['ZendaWeb_BLOCKED_IP'][0]['block_ip'] === '2001:db8::1' && $refreshes === 1, 'IPv6 blocks are canonical and refresh the website cache.');
    moderationThrows(static fn() => $moderation->blockIp('2001:db8::1', 'Staff'), DomainException::class, 'Duplicate IPv6 block is rejected.');
    $moderation->unblockIp(1, 'Staff');
    moderationCheck(!$pdo->data['ZendaWeb_BLOCKED_IP'] && $refreshes === 2, 'Unblock deletes only its existing entry and refreshes cache.');
    moderationThrows(static fn() => $moderation->unblockIp(1, 'Staff'), DomainException::class, 'Stale unblock entries are rejected.');
    if ($facade) moderationCheck($database->transactions > 0, 'Compatibility facade transaction is used.');
    else moderationCheck($pdo->closed > 0, 'Raw PDO cursors are closed.');
}

$pdo = new ModerationPdo();
$moderation = new PlayerModeration($pdo);
foreach ([[-1, ''], [36501, ''], [0, str_repeat('r', 101)], [0, "Bad\nReason"], [0, "\xFF"]] as [$days, $reason]) moderationThrows(static fn() => $moderation->ban('Player', $days, $reason, 'Staff'), DomainException::class, 'Invalid ban input is rejected before mutation.');
foreach (['Bad<script>', '', 'NameTooLong11'] as $account) moderationThrows(static fn() => $moderation->ban($account, 1, '', 'Staff'), DomainException::class, 'Invalid account input is rejected.');
moderationThrows(static fn() => $moderation->ban('Player', 1, '', '<Staff>'), DomainException::class, 'Invalid staff identity is rejected.');
moderationThrows(static fn() => $moderation->ban('Missing', 1, '', 'Staff'), DomainException::class, 'Missing accounts cannot be banned.');
moderationCheck(!$pdo->writes, 'Invalid input has no database writes.');
foreach ([1, null] as $online) {
    $pdo->data['MEMB_STAT'][0]['ConnectStat'] = $online;
    moderationThrows(static fn() => $moderation->ban('Player', 1, '', 'Staff'), DomainException::class, 'Online or unknown account status cannot be banned.');
    moderationThrows(static fn() => $moderation->unban('Player', 'Staff'), DomainException::class, 'Online or unknown account status cannot be unbanned.');
}
$pdo->data['MEMB_STAT'] = [];
moderationThrows(static fn() => $moderation->ban('Player', 0, '', 'Staff'), DomainException::class, 'Missing account status cannot be treated as offline.');
foreach (['CustomAttackOffline', 'CustomStoreOffline'] as $offlineTable) {
    $pdo = new ModerationPdo(); $pdo->offlineTables[$offlineTable] = true; $pdo->offlinePlayer = true;
    $moderation = new PlayerModeration($pdo);
    moderationThrows(static fn() => $moderation->ban('Player', 0, '', 'Staff'), DomainException::class, 'Active '.$offlineTable.' blocks account moderation.');
    moderationCheck(!$pdo->writes && $pdo->rollbacks === 1, 'Offline activity leaves the account unchanged.');
}
foreach ([1, 2, 3, 4, 5] as $failWrite) {
    $pdo = new ModerationPdo(); $pdo->failWrite = $failWrite; $before = $pdo->data;
    $invalidations = 0;
    $moderation = new PlayerModeration($pdo, null, static function () use (&$invalidations): void { ++$invalidations; });
    moderationThrows(static fn() => $moderation->ban('Player', 1, 'Atomic test', 'Staff'), RuntimeException::class, 'Temporary ban mutation failure rolls back.');
    moderationCheck($pdo->data === $before && $pdo->rollbacks === 1 && $invalidations === 0, 'Failed write '.$failWrite.' cannot leave a ban, timer, task or log.');
}
$pdo = new ModerationPdo(); $pdo->failCommit = true; $before = $pdo->data;
$moderation = new PlayerModeration($pdo);
moderationThrows(static fn() => $moderation->ban('Player', 0, '', 'Staff'), RuntimeException::class, 'Commit failure is reported.');
moderationCheck($pdo->data === $before && $pdo->rollbacks === 1, 'Commit failure restores all ban records.');
foreach ([1, 2] as $failWrite) {
    $pdo = new ModerationPdo();
    $pdo->data['MEMB_INFO'][0]['bloc_code'] = 1;
    $pdo->data['ZendaWeb_BANS'][] = ['account_id' => 'Player', 'banned_by' => 'Staff', 'ban_date' => 1, 'ban_days' => 1, 'ban_reason' => 'Original'];
    $pdo->data['ZendaWeb_BAN_LOG'][] = ['account_id' => 'Player', 'ban_type' => 'temporal'];
    $before = $pdo->data; $pdo->failWrite = $failWrite;
    $moderation = new PlayerModeration(new ModerationFacade($pdo));
    moderationThrows(static fn() => $moderation->unban('Player', 'Staff'), RuntimeException::class, 'Unban mutation failure rolls back through the database facade.');
    moderationCheck($pdo->data === $before && $pdo->rollbacks === 1, 'Failed unban '.$failWrite.' retains the original timer, access and history.');
}
$pdo = new ModerationPdo(); $pdo->beginTransaction();
$moderation = new PlayerModeration($pdo);
moderationThrows(static fn() => $moderation->ban('Player', 0, '', 'Staff'), LogicException::class, 'Moderation cannot join an unrelated raw PDO transaction.');
moderationCheck(!$pdo->writes && $pdo->inTransaction(), 'Nested transaction rejection leaves the owning transaction intact.');
$pdo->rollBack();
$pdo = new ModerationPdo(); $pdo->failRead = 'INFORMATION_SCHEMA';
$moderation = new PlayerModeration($pdo);
moderationThrows(static fn() => $moderation->ban('Player', 0, '', 'Staff'), RuntimeException::class, 'Failed offline table discovery cannot silently bypass the safety check.');
moderationCheck(!$pdo->writes, 'Failed safety read writes nothing.');
$twoDatabases = true;
$pdo = new ModerationPdo(); $pdo->offlineTables['CustomStoreOffline'] = true;
$moderation = new PlayerModeration($pdo); $moderation->ban('Player', 0, '', 'Staff');
$sql = implode("\n", array_column($pdo->queries, 0));
moderationCheck(strpos($sql, '[GameFixture].INFORMATION_SCHEMA.COLUMNS') !== false && strpos($sql, '[GameFixture].dbo.[Character]') !== false, 'Two-database moderation checks game offline tables through the account transaction.');
$twoDatabases = false;
$pdo = new ModerationPdo(); $moderation = new PlayerModeration($pdo);
for ($id = 1; $id <= 101; ++$id) $pdo->data['ZendaWeb_BLOCKED_IP'][] = ['id' => $id, 'block_ip' => '192.0.2.'.($id % 255), 'block_by' => 'Staff', 'block_date' => 1];
$first = $moderation->blockedIps(); $second = $moderation->blockedIps(2); $third = $moderation->blockedIps(3);
moderationCheck(count($first['rows']) === 50 && $first['has_more'] && $first['rows'][0]['id'] === 101 && $second['rows'][0]['id'] === 51 && count($third['rows']) === 1 && !$third['has_more'], 'IP blocks paginate deterministically with 50 rows and one lookahead.');
moderationCheck(strpos($pdo->queries[0][0], 'WHERE row_num>0 AND row_num<=51') !== false && !$pdo->queries[0][1], 'IP block reads fetch one bounded page compatible with legacy ODBC.');
foreach ([0, 100001] as $page) moderationThrows(static fn() => $moderation->blockedIps($page), DomainException::class, 'Invalid pagination is rejected.');
foreach (['999.1.1.1', 'example.com', '1.2.3.4<script>'] as $ip) moderationThrows(static fn() => $moderation->blockIp($ip, 'Staff'), DomainException::class, 'Invalid IP input is rejected.');
$pdo = new ModerationPdo(); $refreshes = 0; $pdo->failWrite = 1;
$moderation = new PlayerModeration($pdo, static function () use (&$refreshes): void { ++$refreshes; });
moderationThrows(static fn() => $moderation->blockIp('192.0.2.1', 'Staff'), RuntimeException::class, 'Failed IP insertion is reported.');
moderationCheck(!$pdo->data['ZendaWeb_BLOCKED_IP'] && $refreshes === 0, 'Failed IP insertion does not refresh cache or retain a block.');
$pdo = new ModerationPdo(); $pdo->data['ZendaWeb_BLOCKED_IP'][] = ['id' => 1, 'block_ip' => '192.0.2.1', 'block_by' => 'Staff', 'block_date' => 1];
$before = $pdo->data; $pdo->failWrite = 1; $refreshes = 0;
$moderation = new PlayerModeration($pdo, static function () use (&$refreshes): void { ++$refreshes; });
moderationThrows(static fn() => $moderation->unblockIp(1, 'Staff'), RuntimeException::class, 'Failed IP removal is reported.');
moderationCheck($pdo->data === $before && $refreshes === 0 && $pdo->rollbacks === 1, 'Failed IP removal retains the block and leaves the cache intact.');
foreach ([0, 2147483648] as $id) moderationThrows(static fn() => $moderation->unblockIp($id, 'Staff'), DomainException::class, 'Invalid block entry IDs are rejected.');
$pdo = new ModerationPdo();
$moderation = new PlayerModeration($pdo, static fn(): bool => false);
try { $moderation->blockIp('192.0.2.1', 'Staff'); throw new LogicException('Cache failure expected.'); }
catch (RuntimeException $error) { moderationCheck(strpos($error->getMessage(), 'change was saved') !== false && count($pdo->data['ZendaWeb_BLOCKED_IP']) === 1, 'Post-commit cache failure clearly reports the persisted IP change.'); }
// Exercise the canonical SDK, not just the historical constructor identity.
$unused=static function(){throw new LogicException('Unrelated SDK gateway resolved.');};
$pdo=new ModerationPdo();$cachePayloads=[];$invalidations=0;
$native=new \WebEngine\Backend\Omniversal\PlayerModeration($pdo,null,
    static function()use(&$invalidations,$pdo):void{moderationCheck(!$pdo->active,'Canonical scheduler invalidates only after commit.');++$invalidations;},
    static function(array $ips)use(&$cachePayloads,$pdo):void{moderationCheck(!$pdo->active,'Canonical cache writer runs only after commit.');$cachePayloads[]=$ips;});
$sdk=new \WebEngine\Backend\Omniversal\OmniversalSdk($unused,$unused,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,static function()use($native){return $native;});
$service=$sdk->playerModeration();
moderationCheck($service===$native&&$sdk->playerModeration()===$native,'SDK returns one canonical moderation operation owner.');
$service->ban('Player',1,'SDK timed ban','Staff');
moderationCheck($service->banState('Player')['blocked']&&$invalidations===1,'Canonical timed ban persists access and scheduled invalidation.');
$service->unban('Player','Staff');
$service->blockIp('2001:0db8::1','Staff');
moderationCheck($cachePayloads===[['2001:db8::1']],'SDK cache projection uses canonical persisted IP rows.');
$service->unblockIp(1,'Staff');
moderationCheck($cachePayloads===[['2001:db8::1'],[]],'Canonical unblock refreshes the complete committed projection.');
$before=$cachePayloads;$pdo->failWrite=count($pdo->writes)+1;
moderationThrows(static function()use($service){$service->blockIp('192.0.2.1','Staff');},RuntimeException::class,'Canonical failed block propagates its rollback.');
moderationCheck($cachePayloads===$before&&!$pdo->data['ZendaWeb_BLOCKED_IP'],'Rolled-back canonical block never writes the cache.');
$pdo->failWrite=null;$pdo->data['MEMB_STAT'][0]['ConnectStat']=1;$before=count($pdo->writes);
moderationThrows(static function()use($service){$service->ban('Player',0,'','Staff');},DomainException::class,'Canonical ban refuses an online account.');
moderationCheck(count($pdo->writes)===$before&&!$pdo->active,'Canonical offline refusal writes nothing and closes transaction.');
$pdo=new ModerationPdo();$native=new \WebEngine\Backend\Omniversal\PlayerModeration($pdo,null,null,static function(array $ips):bool{return false;});
try{$native->blockIp('192.0.2.2','Staff');throw new LogicException('Expected cache projection failure.');}
catch(RuntimeException $error){moderationCheck(strpos($error->getMessage(),'change was saved')!==false&&count($pdo->data['ZendaWeb_BLOCKED_IP'])===1,'Canonical post-commit cache failure never claims the persisted change rolled back.');}
moderationThrows(static function()use($pdo){new \WebEngine\Backend\Omniversal\PlayerModeration($pdo,static function(){},null,static function(array $ips){});},InvalidArgumentException::class,'Two cache refresh owners are refused.');
$pdo=new ModerationPdo();$calls=0;
$native=new \WebEngine\Backend\Omniversal\PlayerModeration($pdo,null,null,static function(array $ips)use(&$calls):void{++$calls;});
$pdo->failRead='SELECT [block_ip]';
try{$native->blockIp('192.0.2.3','Staff');throw new LogicException('Expected cache projection read failure.');}
catch(RuntimeException $error){moderationCheck(strpos($error->getMessage(),'change was saved')!==false&&$calls===0&&count($pdo->data['ZendaWeb_BLOCKED_IP'])===1,'Failed post-commit cache read retains the committed block and never writes a guessed cache.');}
echo "PASS: $checks player moderation checks. No live account, database, cache or network changes.\n";
