<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__, 2) . '/includes/backend/autoload.php';
require dirname(__DIR__, 2) . '/includes/config/xteam.tables.php';
require dirname(__DIR__, 2) . '/includes/config/webengine.tables.php';
use WebEngine\Backend\Admin\PlayerDirectory;

$checks = 0;
function directoryCheck(bool $ok, string $label): void
{
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
}
function directoryDenied(callable $operation, string $label): void
{
    try { $operation(); } catch (DomainException $expected) { directoryCheck(true, $label); return; }
    throw new RuntimeException('FAIL: ' . $label);
}
final class DirectoryDatabase
{
    public array $queries = [];
    public array $rows = [];
    public bool $fail = false;
    public function fetchAllOrFail(string $sql, array $params): array
    {
        $this->queries[] = [$sql, $params];
        if ($this->fail) throw new RuntimeException('Injected database failure.');
        return $this->rows;
    }
}
$game = new DirectoryDatabase(); $accounts = new DirectoryDatabase();
$directory = new PlayerDirectory($game, $accounts);
$accounts->rows = [['account' => 'Example', 'id' => 1, 'directory_row' => 1]];
foreach (['A', 'ab', 'Example', 'Under_scr'] as $term) {
    $result = $directory->search('account', ' ' . $term . ' ');
    $query = end($accounts->queries);
    directoryCheck($result['term'] === $term, 'Trims account term ' . $term);
    directoryCheck($query[1] === ['%' . strtr($term, ['_' => '[_]']) . '%'], 'Bound literal partial term ' . $term);
    directoryCheck(strpos($query[0], 'TOP 51') !== false && strpos($query[0], 'ROW_NUMBER()') !== false, 'Bounded SQL Server paging');
    directoryCheck(!isset($result['rows'][0]['directory_row']), 'Does not leak paging field');
}
$query = end($accounts->queries);
directoryCheck(strpos($query[0], 'memb__pwd') === false && strpos($query[0], 'sno__numb') === false, 'No password or recovery identifiers selected');
$result = $directory->search('account', '', 2); $query = end($accounts->queries);
directoryCheck($result['page'] === 2 && strpos($query[0], 'directory_row>50') !== false && $query[1] === [], 'Empty term browse and second page');
directoryCheck($directory->search('account', '', -20)['page'] === 1, 'Negative pages clamp to first');
directoryCheck($directory->search('account', '', PHP_INT_MAX)['page'] === 10000, 'Extreme pages remain bounded');
$accounts->rows = array_fill(0, 51, ['account' => 'Example']);
$result = $directory->search('account');
directoryCheck(count($result['rows']) === 50 && $result['has_more'] && $result['limit'] === 50, 'One extra row identifies next page');
$accounts->rows = [];
$result = $directory->search('account', 'missing');
directoryCheck($result['rows'] === [] && !$result['has_more'], 'Empty successful read is normal');
$before = count($accounts->queries);
directoryCheck($directory->search('ip')['rows'] === [] && count($accounts->queries) === $before, 'Blank IP waits for input');
foreach (['127.0.0.1', '2001:db8::1'] as $ip) {
    $directory->search('ip', $ip); $query = end($accounts->queries);
    directoryCheck($query[1] === [$ip] && strpos($query[0], 's.[IP]=CAST(? AS VARCHAR(45))') !== false, 'Validated exact IP binding');
}
$directory->search('online', 'A'); $query = end($accounts->queries);
directoryCheck(strpos($query[0], 's.[ConnectStat]=1') !== false && $query[1] === ['%A%'], 'Online filter and account term combine');
$before = count($accounts->queries);
$game->rows = [['name' => 'Hero', 'account' => 'Example', 'level' => 400, 'class' => 0]];
$result = $directory->search('character', 'He');
directoryCheck(count($accounts->queries) === $before && count($game->queries) === 1 && $result['rows'][0]['name'] === 'Hero', 'Character search stays on game connection');
$query = end($game->queries);
directoryCheck(strpos($query[0], 'dbo.[Character]') !== false && $query[1] === ['%He%'], 'Character columns mapped and short term accepted');
$directory->search('bans', '_'); $query = end($accounts->queries);
directoryCheck(strpos($query[0], 'dbo.[ZendaWeb_BAN_LOG]') !== false && strpos($query[0], 'scheduled_until') !== false && $query[1] === ['%[_]%'], 'Ban history current access and scheduled expiry');
directoryCheck(strpos($query[0], '[MuOnline]') === false && strpos($query[0], '[Me_MuOnline]') === false, 'No cross-database connection assumption');
foreach (['%', 'a[b]', 'hello world', "' OR 1=1", 'elevenchars1', "A\0"] as $term) directoryDenied(fn() => $directory->search('account', $term), 'Rejects invalid player input');
foreach (['127.0.0', 'localhost', '1.2.3.4%', '::gg', '127.0.0.1;SELECT'] as $term) directoryDenied(fn() => $directory->search('ip', $term), 'Rejects incomplete or injected IP');
directoryDenied(fn() => $directory->search('unknown'), 'Rejects unknown search kind');
$accounts->fail = true;
try { $directory->search('account'); throw new LogicException('FAIL: database failure silently passed'); }
catch (RuntimeException $error) { directoryCheck($error->getPrevious() !== null && strpos($error->getMessage(), 'unavailable') !== false, 'Database failure differs from no matches'); }

if (in_array('--live-read-only', $argv ?? [], true)) {
    require dirname(__DIR__, 2) . '/includes/backend/bootstrap.php';
    $live = new PlayerDirectory(backend()->connections()->get('MuOnline'), backend()->connections()->get('Me_MuOnline'));
    foreach (['account', 'character', 'online', 'bans'] as $kind) {
        $result = $live->search($kind);
        directoryCheck(count($result['rows']) <= 50, 'Live bounded ' . $kind . ' query');
        echo 'Read-only ' . $kind . ' query: ' . count($result['rows']) . ' rows; next page ' . ($result['has_more'] ? 'yes' : 'no') . ".\n";
    }
    foreach (['account', 'character', 'online', 'bans'] as $kind) {
        directoryCheck(count($live->search($kind, 'A')['rows']) <= 50, 'Live bound short ' . $kind . ' search');
        directoryCheck(count($live->search($kind, '_')['rows']) <= 50, 'Live literal underscore ' . $kind . ' search');
    }
    $firstPage = $live->search('account');
    $secondPage = $live->search('account', '', 2);
    directoryCheck(count($secondPage['rows']) <= 50, 'Live second page stays bounded');
    $firstIds = array_column($firstPage['rows'], 'id');
    $secondIds = array_column($secondPage['rows'], 'id');
    directoryCheck(array_intersect($firstIds, $secondIds) === [], 'Live adjacent account pages do not repeat');
    $live->search('ip', '127.0.0.1');
    directoryCheck(true, 'Live parameter-bound exact IP query');
}
echo "PASS: $checks player directory validation, paging, connection routing and failure checks. No live writes.\n";
