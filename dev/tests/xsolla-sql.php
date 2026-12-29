<?php
/**
 * Explicit CLI-only MSSQL integration test. Reads connection credentials only.
 * All reward/order/schema writes use one freshly created disposable database.
 * Workers require its random guard and can never target the configured databases.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$root = dirname(__DIR__, 2);
require_once $root.'/includes/classes/class.database.php';
require_once $root.'/includes/classes/class.validator.php';
require_once $root.'/includes/classes/class.vipshop.php';
require_once $root.'/includes/config/webengine.tables.php';

use WebEngine\Backend\Payments\Xsolla\Settings;
use WebEngine\Backend\Payments\Xsolla\Client;
use WebEngine\Backend\Payments\Xsolla\Service;

define('access', 'fixture');
date_default_timezone_set('UTC');
function check_value($value) { return $value !== null && $value !== ''; }
function canAccessAdminCP($username) { return true; }
function backend() {
    return new class {
        public function config() { return new class {
            public function legacy() { return ['SQL_USE_2_DB' => false, 'SQL_DB_NAME' => $GLOBALS['xsollaFixtureDatabase']]; }
        }; }
    };
}

final class XsollaSqlFailure extends RuntimeException {}
$checks = 0;
function xsSqlCheck(bool $ok, string $label): void {
    if (!$ok) throw new XsollaSqlFailure($label);
    ++$GLOBALS['checks'];
}
function xsSqlReject(callable $operation, string $label): void {
    try { $operation(); } catch (Throwable $expected) { ++$GLOBALS['checks']; return; }
    throw new XsollaSqlFailure($label);
}
function xsSqlName(string $name): string {
    if ($name === '' || strlen($name) > 128 || preg_match('/[\x00-\x1f\x7f]/', $name)) throw new XsollaSqlFailure('Invalid database identifier.');
    return '['.str_replace(']', ']]', $name).']';
}
function xsSqlFixtureName(string $name, array $connection): string {
    if (!preg_match('/\AXsollaSqlTest_[a-f0-9]{16}\z/D', $name)
        || strcasecmp($name, (string)$connection['SQL_DB_NAME']) === 0
        || strcasecmp($name, (string)($connection['SQL_DB_2_NAME'] ?? '')) === 0) {
        throw new XsollaSqlFailure('Refusing a database outside the generated Xsolla test prefix.');
    }
    return xsSqlName($name);
}
function xsSqlTable(string $constant): string {
    $table = (string)constant($constant);
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,127}\z/D', $table)) throw new XsollaSqlFailure('Invalid fixture table mapping.');
    return '[dbo].['.$table.']';
}
function xsSqlConnect(array $connection, string $database): dB {
    $db = new dB($connection['SQL_DB_HOST'], $connection['SQL_DB_PORT'], $database,
        $connection['SQL_DB_USER'], $connection['SQL_DB_PASS'], $connection['SQL_PDO_DRIVER']);
    if ($db->dead) throw new XsollaSqlFailure('SQL Server test connection unavailable.');
    $db->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}
function xsSqlOptions(dB $db): void {
    $db->db->exec('SET ANSI_NULLS ON; SET QUOTED_IDENTIFIER ON; SET ANSI_PADDING ON; SET ANSI_WARNINGS ON; SET CONCAT_NULL_YIELDS_NULL ON; SET ARITHABORT ON; SET NUMERIC_ROUNDABORT OFF;');
}
function xsSqlSettings(bool $sandbox = false, string $model = 'combined'): Settings {
    // These in-memory fixture keys never load or modify Xsolla host configuration.
    return new Settings(['enabled' => true, 'sandbox' => $sandbox, 'project_id' => 18404,
        'production_enabled' => true, 'sandbox_verified' => true, 'security_review_passed' => true,
        'api_key' => 'offline-sql-fixture', 'webhook_secret' => 'offline-xsolla-sql-secret',
        'webhook_model' => $model, 'country' => 'US', 'return_url' => 'https://fixture.invalid/return',
        'packages' => ['xscoin:1' => ['sku' => 'webengine_wcoin_1000', 'amount' => '10.00', 'currency' => 'USD'],
            'xsvip:30' => ['sku' => 'webengine_vip_30', 'amount' => '10.00', 'currency' => 'USD']]]);
}
function xsSqlShop(dB $db): VIPShop {
    return new VIPShop($db, ['active' => true, 'vip_table' => 'Members', 'vips' => [
        ['level' => 1, 'name' => 'Bronze', 'days' => 30, 'price' => 10],
        ['level' => 2, 'name' => 'Silver', 'days' => 30, 'price' => 20],
        ['level' => 3, 'name' => 'Gold', 'days' => 30, 'price' => 30]]]);
}
function xsSqlService(dB $db, bool $sandbox = false, string $model = 'combined'): Service {
    $settings = xsSqlSettings($sandbox, $model);
    $client = new Client($settings, static function (): array {
        throw new XsollaSqlFailure('The native SQL test attempted a network payment request.');
    });
    return new Service($db, xsSqlShop($db), $settings, $client);
}
function xsSqlRaw(array $event): string { return json_encode($event, JSON_THROW_ON_ERROR); }
function xsSqlDeliver(Service $service, array $event): string {
    $raw = xsSqlRaw($event);
    return $service->handleRaw($raw, 'Signature '.sha1($raw.'offline-xsolla-sql-secret'), bin2hex(random_bytes(16)));
}
function xsSqlEvent(array $order, string $type = 'combined-order-paid'): array {
    $path = __DIR__.'/fixtures/xsolla/'.$type.'.json';
    $event = json_decode((string)file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
    $event['custom_parameters'] = ['webengine_order' => $order['token']];
    if (isset($event['order'])) {
        $event['order']['id'] = $order['provider'];
        $event['order']['invoice_id'] = (string)$order['transaction'];
        $event['order']['mode'] = $order['sandbox'] ? 'sandbox' : 'default';
        $event['user']['external_id'] = (string)$order['user_id'];
        $event['items'][0]['sku'] = $order['sku'];
    }
    if (isset($event['billing'])) {
        $event['billing']['transaction']['id'] = $order['transaction'];
        $event['billing']['transaction']['external_id'] = $order['token'];
        $event['billing']['transaction']['dry_run'] = $order['sandbox'] ? 1 : 0;
    } elseif (isset($event['transaction'])) {
        $event['transaction']['id'] = $order['transaction'];
        $event['transaction']['external_id'] = $order['token'];
        $event['transaction']['dry_run'] = $order['sandbox'] ? 1 : 0;
        $event['user']['id'] = (string)$order['user_id'];
        if (isset($event['purchase']['order'])) {
            $event['purchase']['order']['id'] = $order['provider'];
            $event['purchase']['order']['lineitems'][0]['sku'] = $order['sku'];
        }
    }
    return $event;
}
function xsSqlCreate(dB $db, string $kind, int $userId = 42, bool $sandbox = false, string $model = 'combined'): array {
    static $next = 800000;
    ++$next;
    $names = [42 => 'Player', 43 => 'VipPlayer', 44 => 'SandPlayer', 45 => 'RaceCoin', 46 => 'RaceVip', 47 => 'FailVip'];
    $order = ['token' => bin2hex(random_bytes(32)), 'provider' => $next, 'transaction' => $next + 100000,
        'user_id' => $userId, 'username' => $names[$userId], 'sandbox' => $sandbox,
        'sku' => $kind === 'coins' ? 'webengine_wcoin_1000' : 'webengine_vip_30'];
    $service = xsSqlService($db, $sandbox, $model);
    $db->transaction(static function () use ($db, $order, $kind, $service): void {
        $db->executeOrFail('INSERT INTO '.xsSqlTable('ZendaWeb_VIPSHOP_ORDERS').' (order_token,user_id,username,product_code,product_type,product_name,credits_type,credits_amount,vip_level,vip_days,price,currency,gateway,status,delivered,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,GETDATE())',
            [$order['token'], $order['user_id'], $order['username'], $kind === 'coins' ? 'xscoin' : 'xsvip', $kind, 'Xsolla SQL fixture',
                $kind === 'coins' ? 'credit:1' : null, $kind === 'coins' ? 1000 : null,
                $kind === 'vip' ? 3 : null, $kind === 'vip' ? 30 : null, '10.00', 'USD', 'xsolla', 'pending', 0]);
        $service->bind($order['token'], $kind === 'coins' ? 1 : 30);
        $db->executeOrFail('UPDATE '.xsSqlTable('ZendaWeb_XSOLLA_ORDERS')." SET provider_order_id=?,checkout_state='ready' WHERE order_token=?", [(string)$order['provider'], $order['token']]);
    });
    return $order;
}
function xsSqlBalance(dB $db, string $username): int {
    $row = $db->fetchOneOrFail('SELECT WCoinC FROM dbo.CashShopData WHERE AccountID=?', [$username]);
    return (int)$row['WCoinC'];
}
function xsSqlLedger(dB $db, string $token): array {
    return $db->fetchOneOrFail('SELECT o.status,o.delivered,x.fulfilled,x.payment_seen,x.items_seen,x.canceled,x.transaction_id FROM '.xsSqlTable('ZendaWeb_VIPSHOP_ORDERS').' o JOIN '.xsSqlTable('ZendaWeb_XSOLLA_ORDERS').' x ON x.order_token=o.order_token WHERE o.order_token=?', [$token]);
}
function xsSqlCount(dB $db, string $table, string $where = '', array $parameters = []): int {
    $row = $db->fetchOneOrFail('SELECT COUNT(*) AS n FROM '.$table.($where !== '' ? ' WHERE '.$where : ''), $parameters);
    return (int)$row['n'];
}

/** Two real PHP processes contend on the same database order lock. */
function xsSqlConcurrent(dB $db, string $database, string $guard, array $order): void {
    if (!function_exists('proc_open')) throw new XsollaSqlFailure('Concurrent PHP workers are unavailable.');
    $raw = xsSqlRaw(xsSqlEvent($order));
    $db->executeOrFail('INSERT INTO dbo.XsollaFixtureReplay (order_token,event_json) VALUES (?,?)', [$order['token'], $raw]);
    $workers = [];
    $db->db->beginTransaction();
    try {
        $db->fetchOneOrFail('SELECT order_token FROM '.xsSqlTable('ZendaWeb_VIPSHOP_ORDERS').' WITH (UPDLOCK,HOLDLOCK) WHERE order_token=?', [$order['token']]);
        for ($i = 0; $i < 2; ++$i) {
            $pipes = [];
            $process = proc_open([PHP_BINARY, __FILE__, '--worker', $database, $guard, $order['token'], (string)$i],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
            if (!is_resource($process)) throw new XsollaSqlFailure('Could not start an isolated concurrency worker.');
            fclose($pipes[0]);
            $workers[] = ['process' => $process, 'out' => $pipes[1], 'err' => $pipes[2], 'text' => '', 'error' => '', 'exit' => null];
        }
        $deadline = microtime(true) + 20;
        while (true) {
            // Windows anonymous pipes do not reliably support nonblocking reads.
            // Poll committed SQL readiness rows, leaving the small stdout pipes
            // unread until workers finish after the held order lock is released.
            foreach ($workers as $worker) {
                $state = proc_get_status($worker['process']);
                if (!$state['running']) throw new XsollaSqlFailure('A concurrency worker failed before reaching the order lock. '.trim((string)stream_get_contents($worker['err'])));
            }
            $ready = xsSqlCount($db, 'dbo.XsollaFixtureWorkers', 'order_token=?', [$order['token']]) === 2;
            if ($ready) break;
            if (microtime(true) > $deadline) throw new XsollaSqlFailure('Concurrency workers did not become ready.');
            usleep(20000);
        }
        $db->db->commit();
        $deadline = microtime(true) + 30;
        do {
            $running = false;
            foreach ($workers as $index => $worker) {
                if ($worker['exit'] !== null) continue;
                $state = proc_get_status($worker['process']);
                if ($state['running']) $running = true; else $workers[$index]['exit'] = $state['exitcode'];
            }
            if ($running && microtime(true) > $deadline) throw new XsollaSqlFailure('Concurrency workers timed out.');
            if ($running) usleep(20000);
        } while ($running);
        $outcomes = [];
        foreach ($workers as $worker) {
            $worker['text'] = (string)stream_get_contents($worker['out']);
            $worker['error'] = (string)stream_get_contents($worker['err']);
            xsSqlCheck($worker['exit'] === 0 && trim($worker['error']) === '', 'Concurrent worker failed.');
            if (!preg_match('/RESULT (fulfilled|already_fulfilled)\r?\n/', $worker['text'], $match)) throw new XsollaSqlFailure('Unexpected concurrency outcome.');
            $outcomes[] = $match[1];
        }
        sort($outcomes);
        xsSqlCheck($outcomes === ['already_fulfilled', 'fulfilled'], 'Concurrent requests must deliver one time.');
    } finally {
        unset($worker);
        if ($db->db->inTransaction()) $db->db->rollBack();
        foreach ($workers as $worker) {
            $state = proc_get_status($worker['process']);
            if ($state['running']) proc_terminate($worker['process']);
            fclose($worker['out']); fclose($worker['err']); proc_close($worker['process']);
        }
    }
}

$server = null; $db = null; $created = false; $database = ''; $guard = ''; $phase = 'read connection configuration'; $failure = null;
try {
    $connection = json_decode((string)file_get_contents($root.'/includes/config/webengine.json'), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($connection)) throw new XsollaSqlFailure('Database connection configuration unavailable.');
    $arguments = array_slice($argv, 1);
    if (($arguments[0] ?? '') === '--worker') {
        if (count($arguments) !== 5) throw new XsollaSqlFailure('Invalid worker arguments.');
        [, $database, $guard, $token, $variant] = $arguments;
        xsSqlFixtureName($database, $connection);
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $guard) || !preg_match('/\A[a-f0-9]{64}\z/D', $token) || !in_array($variant, ['0','1'], true)) throw new XsollaSqlFailure('Invalid worker guard.');
        $GLOBALS['xsollaFixtureDatabase'] = $database;
        $db = xsSqlConnect($connection, $database); xsSqlOptions($db);
        $sentinel = $db->fetchOneOrFail('SELECT guard_value FROM dbo.XsollaFixtureGuard WHERE purpose=?', ['isolated-xsolla-sql-test']);
        if (!$sentinel || !hash_equals($guard, $sentinel['guard_value'])) throw new XsollaSqlFailure('Worker database guard mismatch.');
        $saved = $db->fetchOneOrFail('SELECT event_json FROM dbo.XsollaFixtureReplay WHERE order_token=?', [$token]);
        if (!$saved) throw new XsollaSqlFailure('Worker fixture missing.');
        $event = json_decode($saved['event_json'], true, 32, JSON_THROW_ON_ERROR);
        $event['order']['comment'] = 'concurrent-fixture-'.$variant;
        $service = xsSqlService($db);
        $db->executeOrFail('INSERT INTO dbo.XsollaFixtureWorkers (order_token,worker_index) VALUES (?,?)', [$token, (int)$variant]);
        echo "READY\n"; fflush(STDOUT);
        echo 'RESULT '.xsSqlDeliver($service, $event)."\n";
        exit(0);
    }
    if ($arguments) throw new XsollaSqlFailure('Usage: php dev/tests/xsolla-sql.php');

    $database = 'XsollaSqlTest_'.bin2hex(random_bytes(8)); $guard = bin2hex(random_bytes(16));
    $quoted = xsSqlFixtureName($database, $connection);
    $GLOBALS['xsollaFixtureDatabase'] = $database;
    $phase = 'create disposable database';
    $server = xsSqlConnect($connection, (string)$connection['SQL_DB_NAME']);
    // SELECT INTO preserves source column collations. Match its database collation
    // so foreign keys to the newly created Xsolla table use the same text rules.
    $sourceCollation = $server->fetchOneOrFail("SELECT CAST(DATABASEPROPERTYEX(DB_NAME(),'Collation') AS varchar(128)) AS collation_name");
    $collation = (string)($sourceCollation['collation_name'] ?? '');
    if (!preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,127}\z/D', $collation)) throw new XsollaSqlFailure('Source database collation unavailable.');
    $server->db->exec('CREATE DATABASE '.$quoted.' COLLATE '.$collation); $created = true;
    // Read the existing order schema only; no rows or provider settings are copied.
    $server->db->exec('SELECT TOP 0 * INTO '.$quoted.'.'.xsSqlTable('ZendaWeb_VIPSHOP_ORDERS').' FROM '.xsSqlTable('ZendaWeb_VIPSHOP_ORDERS'));
    $db = xsSqlConnect($connection, $database); xsSqlOptions($db);
    $db->db->exec('CREATE UNIQUE INDEX IX_VIPSHOP_TOKEN ON '.xsSqlTable('ZendaWeb_VIPSHOP_ORDERS').' (order_token)');
    $phase = 'repeatable Xsolla migration';
    $migration = (string)file_get_contents($root.'/dev/sql/12 - WEBENGINE XSOLLA.sql');
    if ((string)WE_PREFIX !== '') {
        $prefix = (string)WE_PREFIX;
        if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,79}\z/D', $prefix)) throw new XsollaSqlFailure('Unsafe configured test table prefix.');
        $migration = preg_replace_callback('/\bWEBENGINE_(?:VIPSHOP_ORDERS|XSOLLA_ORDERS|XSOLLA_EVENTS)\b/', static function (array $m) use ($prefix): string { return $prefix.$m[0]; }, $migration);
        $migration = preg_replace_callback('/\b(CONSTRAINT\s+)([A-Za-z_][A-Za-z0-9_]*)/i', static function (array $m) use ($prefix): string { return $m[1].$prefix.$m[2]; }, $migration);
    }
    $phase = 'first Xsolla migration apply'; $db->db->exec($migration);
    $phase = 'second Xsolla migration apply'; $db->db->exec($migration);
    $phase = 'verify repeatable migration tables';
    xsSqlCheck(xsSqlCount($db, 'sys.tables', 'name IN (?,?)', [ZendaWeb_XSOLLA_ORDERS, ZendaWeb_XSOLLA_EVENTS]) === 2, 'Migration must apply twice without losing tables.');
    $phase = 'verify Xsolla unique index metadata';
    xsSqlCheck(xsSqlCount($db, 'sys.indexes i JOIN sys.tables t ON t.object_id=i.object_id', "t.name=? AND i.name IN ('UX_XSOLLA_PROVIDER_ORDER','UX_XSOLLA_TRANSACTION') AND i.is_unique=1 AND i.has_filter=1", [ZendaWeb_XSOLLA_ORDERS]) === 2, 'Provider order and transaction indexes must both enforce native uniqueness.');
    $phase = 'verify shared order index metadata';
    xsSqlCheck(xsSqlCount($db, 'sys.indexes i JOIN sys.tables t ON t.object_id=i.object_id', 't.name=? AND i.has_filter=1', [ZendaWeb_VIPSHOP_ORDERS]) === 0, 'Shared order table must not gain a filtered index that changes legacy write requirements.');

    $phase = 'create native reward fixtures';
    $db->db->exec("CREATE TABLE dbo.XsollaFixtureGuard(purpose varchar(40) PRIMARY KEY,guard_value char(32) NOT NULL);
        CREATE TABLE dbo.XsollaFixtureReplay(order_token varchar(64) PRIMARY KEY,event_json varchar(8000) NOT NULL);
        CREATE TABLE dbo.XsollaFixtureWorkers(order_token varchar(64) NOT NULL,worker_index int NOT NULL,PRIMARY KEY(order_token,worker_index));
        CREATE TABLE dbo.MEMB_INFO(memb_guid int PRIMARY KEY,memb___id varchar(10) UNIQUE,mail_addr varchar(80));
        CREATE TABLE dbo.CashShopData(AccountID varchar(10) PRIMARY KEY,WCoinC int NOT NULL DEFAULT 0);
        CREATE TABLE dbo.Members(memb___id varchar(10) PRIMARY KEY,AccountLevel int NOT NULL,AccountExpireDate datetime NOT NULL);");
    $db->executeOrFail('INSERT INTO dbo.XsollaFixtureGuard VALUES (?,?)', ['isolated-xsolla-sql-test', $guard]);
    foreach ([42 => 'Player',43 => 'VipPlayer',44 => 'SandPlayer',45 => 'RaceCoin',46 => 'RaceVip',47 => 'FailVip'] as $id => $username) {
        $db->executeOrFail('INSERT INTO dbo.MEMB_INFO VALUES (?,?,?)', [$id, $username, $username.'@fixture.invalid']);
        $db->executeOrFail('INSERT INTO dbo.CashShopData(AccountID) VALUES (?)', [$username]);
        $db->executeOrFail("INSERT INTO dbo.Members VALUES (?,0,'19000101')", [$username]);
    }
    $db->db->exec('CREATE TABLE '.xsSqlTable('ZendaWeb_CREDITS_CONFIG')." (config_id int PRIMARY KEY,config_title varchar(50),config_database varchar(20),config_table varchar(128),config_credits_col varchar(128),config_user_col varchar(128),config_user_col_id varchar(20),config_checkonline int,config_display int);
        CREATE TABLE ".xsSqlTable('ZendaWeb_CREDITS_LOGS').' (log_id int IDENTITY PRIMARY KEY,log_config varchar(50),log_identifier varchar(320),log_credits int,log_transaction varchar(20),log_date int,log_inadmincp int,log_module varchar(50),log_ip varchar(45));');
    $db->executeOrFail('INSERT INTO '.xsSqlTable('ZendaWeb_CREDITS_CONFIG')." VALUES (1,'WCoinC','MuOnline','CashShopData','WCoinC','AccountID','username',0,1)");
    $service = xsSqlService($db);

    $phase = 'native coin delivery and duplicate payment';
    $coin = xsSqlCreate($db, 'coins'); $coinEvent = xsSqlEvent($coin);
    xsSqlCheck(xsSqlDeliver($service, $coinEvent) === 'fulfilled', 'Combined payment must fulfill WCoin.');
    xsSqlCheck(xsSqlDeliver($service, $coinEvent) === 'duplicate', 'Identical webhook must be acknowledged once.');
    $replay = $coinEvent; $replay['order']['comment'] = 'different JSON bytes';
    xsSqlCheck(xsSqlDeliver($service, $replay) === 'already_fulfilled', 'Changed JSON bytes cannot recredit the same payment.');
    xsSqlCheck(xsSqlBalance($db, 'Player') === 1000 && xsSqlCount($db, xsSqlTable('ZendaWeb_CREDITS_LOGS'), 'log_identifier=?', ['Player']) === 1, 'Native WCoin and its credit log must commit one time.');
    $ledger = xsSqlLedger($db, $coin['token']);
    xsSqlCheck($ledger['status'] === 'paid' && (int)$ledger['delivered'] === 1 && (int)$ledger['fulfilled'] === 1, 'Coin reward and permanent ledger must agree.');

    $phase = 'native VIP renewal and duplicates';
    $vip = xsSqlCreate($db, 'vip', 43); $vipEvent = xsSqlEvent($vip);
    xsSqlCheck(xsSqlDeliver($service, $vipEvent) === 'fulfilled', 'VIP payment must fulfill.');
    $member = $db->fetchOneOrFail('SELECT * FROM dbo.Members WHERE memb___id=?', ['VipPlayer']); $expiry = strtotime($member['AccountExpireDate']);
    xsSqlCheck((int)$member['AccountLevel'] === 3 && abs($expiry-time()-30*86400) < 10, 'Native Gold VIP must grant 30 days.');
    xsSqlDeliver($service, $vipEvent); $vipEvent['order']['comment'] = 'VIP duplicate'; xsSqlDeliver($service, $vipEvent);
    $member = $db->fetchOneOrFail('SELECT * FROM dbo.Members WHERE memb___id=?', ['VipPlayer']);
    xsSqlCheck(strtotime($member['AccountExpireDate']) === $expiry, 'Neither exact nor semantic duplicate can extend VIP twice.');
    $renewal = xsSqlCreate($db, 'vip', 43); xsSqlDeliver($service, xsSqlEvent($renewal));
    $member = $db->fetchOneOrFail('SELECT * FROM dbo.Members WHERE memb___id=?', ['VipPlayer']);
    xsSqlCheck(abs(strtotime($member['AccountExpireDate'])-$expiry-30*86400) < 2, 'An independent paid VIP purchase must stack 30 days.');

    $phase = 'sandbox and separate evidence';
    $sandbox = xsSqlCreate($db, 'coins', 44, true); $sandboxService = xsSqlService($db, true);
    xsSqlCheck(xsSqlDeliver($sandboxService, xsSqlEvent($sandbox)) === 'sandbox_fulfilled', 'Sandbox payment must fulfill its saved rewards.');
    $ledger = xsSqlLedger($db, $sandbox['token']);
    xsSqlCheck(xsSqlBalance($db, 'SandPlayer') === 1000 && $ledger['status'] === 'sandbox_paid' && (int)$ledger['fulfilled'] === 1 && (int)$ledger['delivered'] === 1, 'Sandbox rewards commit with a distinct sandbox payment status.');
    xsSqlReject(static function () use ($db, $sandbox): void { $db->executeOrFail('UPDATE '.xsSqlTable('ZendaWeb_XSOLLA_ORDERS').' SET payment_seen=0 WHERE order_token=?', [$sandbox['token']]); }, 'Database still requires payment evidence for fulfilled sandbox rewards.');
    $separate = xsSqlCreate($db, 'coins', 42, false, 'separate'); $separateService = xsSqlService($db, false, 'separate');
    xsSqlCheck(xsSqlDeliver($separateService, xsSqlEvent($separate, 'separate-order-paid')) === 'awaiting_evidence' && xsSqlBalance($db, 'Player') === 1000, 'Purchased items alone cannot grant rewards.');
    xsSqlCheck(xsSqlDeliver($separateService, xsSqlEvent($separate, 'separate-payment')) === 'fulfilled' && xsSqlBalance($db, 'Player') === 2000, 'Separate payment and item evidence must fulfill once.');

    $phase = 'invalid signatures and native uniqueness';
    $raw = xsSqlRaw($coinEvent); $eventCount = xsSqlCount($db, xsSqlTable('ZendaWeb_XSOLLA_EVENTS'));
    xsSqlReject(static function () use ($service, $raw): void { $service->handleRaw($raw, 'Signature '.str_repeat('0',40), bin2hex(random_bytes(16))); }, 'Invalid signature must be rejected.');
    xsSqlCheck(xsSqlCount($db, xsSqlTable('ZendaWeb_XSOLLA_EVENTS')) === $eventCount && xsSqlBalance($db, 'Player') === 2000, 'Invalid signature cannot mutate order, event or reward records.');
    $reuse = xsSqlCreate($db, 'coins');
    xsSqlReject(static function () use ($db, $reuse, $coin): void { $db->executeOrFail('UPDATE '.xsSqlTable('ZendaWeb_XSOLLA_ORDERS').' SET provider_order_id=? WHERE order_token=?', [(string)$coin['provider'],$reuse['token']]); }, 'Provider order IDs must be unique per project and mode.');
    $reusedEvent = xsSqlEvent($reuse); $reusedEvent['order']['invoice_id'] = (string)$coin['transaction']; $reusedEvent['billing']['transaction']['id'] = $coin['transaction'];
    xsSqlReject(static function () use ($service, $reusedEvent): void { xsSqlDeliver($service, $reusedEvent); }, 'One transaction cannot fulfill another order.');
    $ledger = xsSqlLedger($db, $reuse['token']);
    xsSqlCheck($ledger['transaction_id'] === null && (int)$ledger['fulfilled'] === 0 && xsSqlBalance($db, 'Player') === 2000, 'Transaction reuse must roll back all evidence and rewards.');
    xsSqlReject(static function () use ($db, $coin): void { $db->executeOrFail('INSERT INTO '.xsSqlTable('ZendaWeb_XSOLLA_EVENTS')." (body_hash,event_type,order_token,request_id,outcome) SELECT body_hash,event_type,order_token,request_id,outcome FROM ".xsSqlTable('ZendaWeb_XSOLLA_EVENTS').' WHERE order_token=?', [$coin['token']]); }, 'Event body hashes must be unique.');

    $phase = 'native rollback after reward delivery';
    $rollback = xsSqlCreate($db, 'coins'); $rollbackEvent = xsSqlEvent($rollback);
    $db->db->exec('CREATE TRIGGER dbo.XsollaFailLedger ON '.xsSqlTable('ZendaWeb_XSOLLA_ORDERS')." AFTER UPDATE AS BEGIN SET NOCOUNT ON; IF EXISTS (SELECT 1 FROM inserted WHERE fulfilled=1) BEGIN RAISERROR ('Fixture ledger failure',16,1); ROLLBACK TRANSACTION; END; END");
    $logs = xsSqlCount($db, xsSqlTable('ZendaWeb_CREDITS_LOGS'));
    xsSqlReject(static function () use ($service, $rollbackEvent): void { xsSqlDeliver($service, $rollbackEvent); }, 'Native ledger failure must abort fulfillment.');
    $ledger = xsSqlLedger($db, $rollback['token']);
    xsSqlCheck(xsSqlBalance($db, 'Player') === 2000 && xsSqlCount($db, xsSqlTable('ZendaWeb_CREDITS_LOGS')) === $logs && (int)$ledger['fulfilled'] === 0 && (int)$ledger['delivered'] === 0 && $ledger['transaction_id'] === null, 'Ledger trigger rollback must undo WCoin, credit log, evidence and order state.');
    xsSqlCheck(xsSqlCount($db, xsSqlTable('ZendaWeb_XSOLLA_EVENTS'), 'order_token=?', [$rollback['token']]) === 0, 'Failed delivery must leave no successful webhook audit.');
    $db->db->exec('DROP TRIGGER dbo.XsollaFailLedger');
    xsSqlCheck(xsSqlDeliver($service, $rollbackEvent) === 'fulfilled' && xsSqlBalance($db, 'Player') === 3000, 'Retry after SQL rollback must deliver exactly once.');
    $failedVip = xsSqlCreate($db, 'vip', 47); $failedVipEvent = xsSqlEvent($failedVip);
    $db->db->exec('CREATE TRIGGER dbo.XsollaFailAudit ON '.xsSqlTable('ZendaWeb_XSOLLA_EVENTS')." AFTER INSERT AS BEGIN SET NOCOUNT ON; RAISERROR ('Fixture audit failure',16,1); ROLLBACK TRANSACTION; END");
    xsSqlReject(static function () use ($service, $failedVipEvent): void { xsSqlDeliver($service, $failedVipEvent); }, 'Native audit failure must abort VIP fulfillment.');
    $member = $db->fetchOneOrFail('SELECT * FROM dbo.Members WHERE memb___id=?', ['FailVip']); $ledger = xsSqlLedger($db, $failedVip['token']);
    xsSqlCheck((int)$member['AccountLevel'] === 0 && (int)$ledger['fulfilled'] === 0 && (int)$ledger['delivered'] === 0 && $ledger['transaction_id'] === null, 'Audit trigger rollback must undo native VIP and payment ledger writes.');
    $db->db->exec('DROP TRIGGER dbo.XsollaFailAudit');
    xsSqlCheck(xsSqlDeliver($service, $failedVipEvent) === 'fulfilled', 'VIP retry after native audit rollback must succeed.');

    $phase = 'concurrent native coin and VIP delivery';
    $raceCoin = xsSqlCreate($db, 'coins', 45); xsSqlConcurrent($db, $database, $guard, $raceCoin);
    xsSqlCheck(xsSqlBalance($db, 'RaceCoin') === 1000 && xsSqlCount($db, xsSqlTable('ZendaWeb_CREDITS_LOGS'), 'log_identifier=?', ['RaceCoin']) === 1, 'Concurrent webhooks must credit native WCoin one time.');
    $raceVip = xsSqlCreate($db, 'vip', 46); xsSqlConcurrent($db, $database, $guard, $raceVip);
    $member = $db->fetchOneOrFail('SELECT * FROM dbo.Members WHERE memb___id=?', ['RaceVip']);
    xsSqlCheck((int)$member['AccountLevel'] === 3 && abs(strtotime($member['AccountExpireDate'])-time()-30*86400) < 10, 'Concurrent webhooks must grant native VIP one time.');
} catch (Throwable $error) {
    // Never print provider credentials, connection strings, SQL errors or raw bodies.
    $failure = $error instanceof XsollaSqlFailure ? $error->getMessage() : 'Unexpected failure during '.$phase.'.';
    if (!$error instanceof XsollaSqlFailure) $failure .= ' '.get_class($error).' at line '.$error->getLine().'.';
    if ($error instanceof PDOException && is_array($error->errorInfo)) {
        $sqlstate = (string)($error->errorInfo[0] ?? '');
        $native = (string)($error->errorInfo[1] ?? '');
        if (preg_match('/\A[A-Z0-9]{5}\z/D', $sqlstate) && preg_match('/\A[0-9]+\z/D', $native)) $failure .= ' SQLSTATE '.$sqlstate.', native code '.$native.'.';
    }
} finally {
    if ($created) {
        try {
            // A trigger can roll back SQL Server before an old ODBC PDO notices it.
            // Cleanup must still reach the exact-name forced disconnect and drop.
            if ($db && $db->db->inTransaction()) {
                try { $db->db->rollBack(); } catch (Throwable $alreadyRolledBack) {}
            }
            $db = null; $service = null; $sandboxService = null; $separateService = null;
            // Exact generated identifier only; no enumeration, wildcard, or computed parent deletion.
            $quoted = xsSqlFixtureName($database, $connection);
            $server->db->exec('USE [master]');
            $server->db->exec('ALTER DATABASE '.$quoted.' SET SINGLE_USER WITH ROLLBACK IMMEDIATE');
            $server->db->exec('DROP DATABASE '.$quoted);
        } catch (Throwable $cleanupError) {
            $failure = ($failure ? $failure.' ' : '').'Disposable database cleanup failed: '.$database.'.';
        }
    }
}
if ($failure !== null) { fwrite(STDERR, 'FAIL: '.$failure.PHP_EOL); exit(1); }
echo 'PASS: '.$checks.' native Xsolla MSSQL checks; disposable database removed; no production reward or configuration writes.'.PHP_EOL;
