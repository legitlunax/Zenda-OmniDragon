<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Task bodies run against memory fixtures, never the configured game database.
foreach([
    '_TBL_MS_' => 'AccountStatus', '_TBL_MI_' => 'Accounts', '_CLMN_MS_MEMBID_' => 'Account', '_CLMN_CONNSTAT_' => 'Online', '_CLMN_MS_IP_' => 'Address',
    '_TBL_AC_' => 'AccountCharacters', '_CLMN_AC_ID_' => 'Account', '_CLMN_GAMEIDC_' => 'Playing',
    '_TBL_CHR_' => 'Characters', '_CLMN_CHR_NAME_' => 'Name', '_CLMN_CHR_ACCID_' => 'Account', '_CLMN_CHR_CLASS_' => 'Class',
    '_CLMN_CHR_DEVID_' => 'Seller', '_CLMN_CHR_RSTS_' => 'Resets', '_CLMN_CHR_LVL_' => 'Level', '_CLMN_CHR_PRICE_' => 'Price',
    '_CLMN_CHR_MLEVEL_' => 'MasterLevel', '_CLMN_CHR_ONSELL_' => 'ForSale', '_CLMN_CHR_GOLDSCORE_' => 'GoldenScore', '_TBL_GUILD_' => 'Guilds',
    'ZendaWeb_ACCOUNT_COUNTRY' => 'AccountCountry', 'ZendaWeb_BANS' => 'TemporaryBans', 'ZendaWeb_BAN_LOG' => 'BanLog',
    '_CLMN_BLOCCODE_' => 'Blocked', '_CLMN_USERNM_' => 'Username',
] as $constant => $value) define($constant, $value);

final class SchedulerTaskDatabaseFixture {
    public array $responses = [];
    public array $reads = [];
    public array $writes = [];
    public bool $writeOk = true;
    public ?int $failWrite = null;
    public int $transactions = 0;
    public int $rollbacks = 0;
    public array $committed = [];
    public function query_fetch($sql, $parameters = []) {
        $this->reads[] = [$sql, $parameters];
        if(!$this->responses) throw new RuntimeException('Unexpected database fixture read.');
        return array_shift($this->responses);
    }
    public function query($sql, $parameters = []) {
        $this->writes[] = [$sql, $parameters];
        return $this->writeOk && $this->failWrite !== count($this->writes);
    }
    public function query_fetch_single($sql, $parameters = []) {
        $rows = $this->query_fetch($sql, $parameters);
        return is_array($rows) ? ($rows[0] ?? null) : null;
    }
    public function fetchAllOrFail($sql, $parameters = []) {
        $rows = $this->query_fetch($sql, $parameters);
        if($rows === false) throw new RuntimeException('Fixture read failed.');
        return is_array($rows) ? $rows : [];
    }
    public function fetchOneOrFail($sql, $parameters = []) {
        return $this->fetchAllOrFail($sql, $parameters)[0] ?? null;
    }
    public function transaction(callable $operation) {
        ++$this->transactions;
        $start = count($this->writes);
        try {
            $result = $operation($this);
            $this->committed = array_merge($this->committed, array_slice($this->writes, $start));
            return $result;
        } catch(Throwable $error) {
            ++$this->rollbacks;
            throw $error;
        }
    }
}
final class Connection {
    public static array $databases = [];
    public static function Database($name) { return self::$databases[$name]; }
}
function encodeCache($value) { return json_encode($value); }
function BuildCacheData($rows) {
    $contents = '';
    foreach($rows as $row) $contents .= implode('|', $row)."\n";
    return $contents;
}
function UpdateCache($name, $contents) { return updateCacheFile($name, $contents); }
function updateCacheFile($name, $contents) {
    if(!$GLOBALS['cacheWriteOk']) return false;
    $GLOBALS['taskCache'][$name] = $contents;
    return true;
}
function updateCronLastRun($name) {
    if(!$GLOBALS['timestampWriteOk']) return false;
    $GLOBALS['completedTasks'][] = $name;
    return true;
}
function getCountryCodeFromIp($ip) {
    $GLOBALS['lookupIps'][] = $ip;
    return $GLOBALS['countryResponses'][$ip] ?? null;
}
function taskFixture(array $mu = [], array $me = []): void {
    Connection::$databases = ['MuOnline' => new SchedulerTaskDatabaseFixture(), 'Me_MuOnline' => new SchedulerTaskDatabaseFixture()];
    Connection::$databases['ZendaWeb'] = Connection::$databases['Me_MuOnline'];
    Connection::$databases['MuOnline']->responses = $mu;
    Connection::$databases['Me_MuOnline']->responses = $me;
    $GLOBALS['taskCache'] = ['online_characters.cache' => '["OldOnline"]', 'character_country.cache' => '{"OldCharacter":"AR"}'];
    $GLOBALS['cacheWriteOk'] = true;
    $GLOBALS['timestampWriteOk'] = true;
    $GLOBALS['completedTasks'] = [];
    $GLOBALS['lookupIps'] = [];
    $GLOBALS['countryResponses'] = [];
}
function runTaskFixture(string $name) {
    return (static function($path) { return include $path; })(dirname(__DIR__, 2).'/includes/cron/'.$name.'.php');
}
$checks = 0;
function taskCheck(bool $condition, string $message): void {
    global $checks;
    if(!$condition) throw new RuntimeException($message);
    ++$checks;
}

set_error_handler(static function($severity, $message, $file, $line) { throw new ErrorException($message, 0, $severity, $file, $line); });
try {
    taskFixture([], [null]);
    taskCheck(runTaskFixture('online_characters') === true, 'A successful empty online read completes.');
    taskCheck(json_decode($GLOBALS['taskCache']['online_characters.cache'], true) === [], 'No online accounts clears the stale online cache.');
    taskCheck(!Connection::$databases['MuOnline']->reads, 'An empty account list does not issue an invalid IN query.');

    taskFixture([], [false]);
    taskCheck(runTaskFixture('online_characters') === false, 'Failed account reads report failure.');
    taskCheck($GLOBALS['taskCache']['online_characters.cache'] === '["OldOnline"]' && !$GLOBALS['completedTasks'], 'Failed account reads retain cache and last-success timestamp.');

    $accounts = [];
    for($i = 0; $i < 1001; ++$i) $accounts[] = ['Account' => 'Account'.$i];
    $accounts[0]['Account'] = "Account' OR 1=1--";
    taskFixture([[['Playing' => 'Alice'], ['Playing' => 'Alice']], [['Playing' => 'Bob']], null], [$accounts]);
    taskCheck(runTaskFixture('online_characters') === true, 'Chunked online lookup succeeds.');
    $reads = Connection::$databases['MuOnline']->reads;
    taskCheck(array_map(static function($row) { return count($row[1]); }, $reads) === [500, 500, 1], 'Online account lookups remain below SQL Server parameter limits.');
    taskCheck(strpos($reads[0][0], "Account' OR") === false && $reads[0][1][0] === "Account' OR 1=1--", 'Account identifiers are bound rather than interpolated.');
    taskCheck(json_decode($GLOBALS['taskCache']['online_characters.cache'], true) === ['Alice', 'Bob'], 'Online character names are deduplicated and reindexed.');

    taskFixture([false], [[['Account' => 'Account']]]);
    taskCheck(runTaskFixture('online_characters') === false && $GLOBALS['taskCache']['online_characters.cache'] === '["OldOnline"]', 'Failed character lookup retains the previous online snapshot.');
    taskFixture([[['Playing' => 'Alice']]], [[['Account' => 'Account']]]);
    $GLOBALS['cacheWriteOk'] = false;
    taskCheck(runTaskFixture('online_characters') === false && !$GLOBALS['completedTasks'], 'Cache write failure does not report successful refresh.');

    taskFixture([null]);
    taskCheck(runTaskFixture('character_country') === true && json_decode($GLOBALS['taskCache']['character_country.cache'], true) === [], 'Empty character reads clear the old country snapshot without warnings.');
    taskCheck(!Connection::$databases['Me_MuOnline']->reads, 'Empty characters do not require a country query.');
    taskFixture([false]);
    taskCheck(runTaskFixture('character_country') === false && $GLOBALS['taskCache']['character_country.cache'] === '{"OldCharacter":"AR"}', 'Failed character reads retain country flags.');
    taskFixture([[['Name' => 'Current', 'Account' => "Owner'Quote"], ['Name' => 'Unmapped', 'Account' => 'Other']]], [[['account' => "Owner'Quote", 'country' => ' br '], ['account' => 'Other', 'country' => '<bad>']]]);
    taskCheck(runTaskFixture('character_country') === true && json_decode($GLOBALS['taskCache']['character_country.cache'], true) === ['Current' => 'BR'], 'Country snapshots normalize valid countries and remove deleted or unmapped characters.');
    $countryRead = Connection::$databases['Me_MuOnline']->reads[0];
    taskCheck(strpos($countryRead[0], "Owner'Quote") === false && $countryRead[1][0] === "Owner'Quote", 'Country account lookup uses bound parameters.');
    taskFixture([[['Name' => 'Current', 'Account' => 'Owner']]], [false]);
    taskCheck(runTaskFixture('character_country') === false && !$GLOBALS['completedTasks'] && $GLOBALS['taskCache']['character_country.cache'] === '{"OldCharacter":"AR"}', 'Failed country lookup retains cache and completion state.');

    $characters = [];
    for($i = 0; $i < 1001; ++$i) $characters[] = ['Name' => 'Character'.$i, 'Account' => 'Account'.$i];
    taskFixture([$characters], [null, null, null]);
    taskCheck(runTaskFixture('character_country') === true, 'Chunked country lookup succeeds for accounts without known countries.');
    taskCheck(array_map(static function($row) { return count($row[1]); }, Connection::$databases['Me_MuOnline']->reads) === [500, 500, 1], 'Country lookups remain below SQL Server parameter limits.');

    taskFixture([], [[], null]);
    taskCheck(runTaskFixture('account_country') === true && !$GLOBALS['lookupIps'], 'No pending accounts completes without network calls.');
    taskFixture([], [[], false]);
    taskCheck(runTaskFixture('account_country') === false && !$GLOBALS['completedTasks'], 'Failed enrichment reads do not advance completion.');
    taskFixture([], [[], [['Account' => 'Local', 'Address' => '127.0.0.1'], ['Account' => 'Private', 'Address' => '192.168.1.1'], ['Account' => 'Invalid', 'Address' => 'not-an-ip']]]);
    taskCheck(runTaskFixture('account_country') === true && !$GLOBALS['lookupIps'], 'Private, reserved, and invalid IPs do not trigger external lookups.');
    taskFixture([], [[['account' => 'A']], [['Account' => 'A', 'Address' => '8.8.8.8'], ['Account' => 'B', 'Address' => '1.1.1.1']]]);
    $GLOBALS['countryResponses'] = ['1.1.1.1' => 'AU'];
    taskCheck(runTaskFixture('account_country') === true && count($GLOBALS['lookupIps']) === 1 && Connection::$databases['Me_MuOnline']->writes[0][1][0] === 'B', 'Accounts already recorded in AccountCountry are skipped during enrichment.');
    taskFixture([], [[], [['Account' => 'A', 'Address' => '8.8.8.8'], ['Account' => 'B', 'Address' => '1.1.1.1'], ['Account' => 'C', 'Address' => '9.9.9.9']]]);
    $GLOBALS['countryResponses'] = ['8.8.8.8' => 'us', '1.1.1.1' => 'AU', '9.9.9.9' => 'CH'];
    taskCheck(runTaskFixture('account_country') === true && count($GLOBALS['lookupIps']) === 2, 'Enrichment performs at most two external calls per invocation.');
    taskCheck(Connection::$databases['Me_MuOnline']->writes[0][1] === ['A', 'US', 'A'] && strpos(Connection::$databases['Me_MuOnline']->writes[0][0], 'NOT EXISTS') !== false, 'Enrichment binds normalized countries and avoids duplicate mapping inserts.');
    taskFixture([], [[], [['Account' => 'A', 'Address' => '8.8.8.8'], ['Account' => 'B', 'Address' => '8.8.8.8']]]);
    $GLOBALS['countryResponses'] = ['8.8.8.8' => 'US'];
    taskCheck(runTaskFixture('account_country') === true && count($GLOBALS['lookupIps']) === 1 && count(Connection::$databases['Me_MuOnline']->writes) === 2, 'Accounts sharing an IP reuse one lookup.');
    taskFixture([], [[], [['Account' => 'A', 'Address' => '8.8.8.8']]]);
    taskCheck(runTaskFixture('account_country') === false && !$GLOBALS['completedTasks'] && !Connection::$databases['Me_MuOnline']->writes, 'Network failure is reported without creating an invalid country.');
    taskFixture([], [[], [['Account' => 'A', 'Address' => '8.8.8.8']]]);
    $GLOBALS['countryResponses'] = ['8.8.8.8' => 'US'];
    Connection::$databases['Me_MuOnline']->writeOk = false;
    taskCheck(runTaskFixture('account_country') === false && !$GLOBALS['completedTasks'], 'Country insert failure does not report completion.');

    $legacyCaches = [
        'marketlist' => 'marketlist.cache', 'hunt_ranking' => 'HuntPoints.cache', 'hunt_ranking_wek' => 'HuntPoints_wek.cache',
        'rankings_golden' => 'goldenscore.cache', 'top3bc' => 'rankings_top3bc.cache', 'top3cc' => 'rankings_top3cc.cache', 'top3ds' => 'rankings_top3ds.cache',
    ];
    foreach($legacyCaches as $task => $cache) {
        taskFixture([null]);
        $GLOBALS['taskCache'][$cache] = 'old-row';
        taskCheck(runTaskFixture($task) === true && $GLOBALS['taskCache'][$cache] === '', $task.': successful empty results clear stale rows.');
        taskCheck($GLOBALS['completedTasks'] === [$task.'.php'], $task.': empty results record completion rather than rerun on every visit.');
        taskFixture([false]);
        $GLOBALS['taskCache'][$cache] = 'old-row';
        taskCheck(runTaskFixture($task) === false && $GLOBALS['taskCache'][$cache] === 'old-row' && !$GLOBALS['completedTasks'], $task.': failed reads preserve the previous cache.');
        taskFixture([[['name' => 'Current', 'class' => 1]]]);
        taskCheck(runTaskFixture($task) === true && $GLOBALS['taskCache'][$cache] !== '', $task.': nonempty snapshots still refresh.');
        taskFixture([null]);
        $GLOBALS['cacheWriteOk'] = false;
        taskCheck(runTaskFixture($task) === false && !$GLOBALS['completedTasks'], $task.': failed cache writes never report completion.');
        if(strpos($task, 'top3') === 0) taskCheck(strpos(Connection::$databases['MuOnline']->reads[0][0], 'INNER JOIN Characters') !== false, $task.': names and classes are fetched as one complete snapshot.');
    }

    taskFixture([[['totalCharacters' => 0]], [['totalGuilds' => 0]]], [[['totalAccounts' => 0]], [['totalOnline' => 0]]]);
    taskCheck(runTaskFixture('server_info') === true && $GLOBALS['taskCache']['server_info.cache'] === '0|0|0|0', 'Zero server counts are a valid complete snapshot.');
    foreach(['account', 'characters', 'guilds', 'online'] as $failure) {
        $mu = [[['totalCharacters' => 1]], [['totalGuilds' => 1]]];
        $me = [[['totalAccounts' => 1]], [['totalOnline' => 1]]];
        if($failure === 'account') $me[0] = false;
        if($failure === 'characters') $mu[0] = false;
        if($failure === 'guilds') $mu[1] = false;
        if($failure === 'online') $me[1] = false;
        taskFixture($mu, $me);
        $GLOBALS['taskCache']['server_info.cache'] = '10|20|30|40';
        taskCheck(runTaskFixture('server_info') === false && $GLOBALS['taskCache']['server_info.cache'] === '10|20|30|40' && !$GLOBALS['completedTasks'], 'Failed '.$failure.' count preserves all previous server counts.');
    }
    taskFixture([[['totalCharacters' => 1]], [['totalGuilds' => 1]]], [[['totalAccounts' => 1]], [['totalOnline' => 1]]]);
    $GLOBALS['cacheWriteOk'] = false;
    taskCheck(runTaskFixture('server_info') === false && !$GLOBALS['completedTasks'], 'Server-info cache failure is reported.');

    taskFixture([], [null]);
    taskCheck(runTaskFixture('temporal_bans') === true && !Connection::$databases['Me_MuOnline']->writes, 'No temporary bans completes without game mutations.');
    taskFixture([], [false]);
    taskCheck(runTaskFixture('temporal_bans') === false && !$GLOBALS['completedTasks'], 'Failed ban reads do not report successful unbanning.');
    $expired = ['account_id' => 'Expired', 'ban_days' => '1', 'ban_date' => (string)(time() - 86401)];
    $active = ['account_id' => 'Active', 'ban_days' => '1', 'ban_date' => (string)time()];
    taskFixture([], [[$active]]);
    taskCheck(runTaskFixture('temporal_bans') === true && !Connection::$databases['Me_MuOnline']->transactions, 'Unexpired bans do not open mutation transactions.');
    taskFixture([], [[$expired, $active], [['Blocked' => 1]], [$expired]]);
    taskCheck(runTaskFixture('temporal_bans') === true && Connection::$databases['Me_MuOnline']->transactions === 1 && count(Connection::$databases['Me_MuOnline']->committed) === 2, 'Expired account unblocking and timer deletion commit together while ban history is preserved.');
    foreach(Connection::$databases['Me_MuOnline']->committed as $write) taskCheck($write[1] === ['Expired'], 'Only the expired account is mutated through bound parameters.');
    taskCheck(strpos(Connection::$databases['Me_MuOnline']->reads[1][0], 'UPDLOCK,HOLDLOCK') !== false && strpos(Connection::$databases['Me_MuOnline']->reads[2][0], 'UPDLOCK,HOLDLOCK') !== false, 'Expiry locks the account before rechecking its timer.');
    foreach([1, 2] as $failWrite) {
        taskFixture([], [[$expired], [['Blocked' => 1]], [$expired]]);
        $database = Connection::$databases['Me_MuOnline'];
        $database->failWrite = $failWrite;
        taskCheck(runTaskFixture('temporal_bans') === false && $database->rollbacks === 1 && !$database->committed && !$GLOBALS['completedTasks'], 'Failure in ban mutation '.$failWrite.' rolls back all changes without recording completion.');
    }
    foreach([['ban_days' => 0], ['ban_days' => -1], ['ban_days' => 'invalid'], ['ban_date' => null], ['account_id' => '']] as $invalid) {
        taskFixture([], [[array_replace($expired, $invalid)]]);
        taskCheck(runTaskFixture('temporal_bans') === false && !Connection::$databases['Me_MuOnline']->writes && !$GLOBALS['completedTasks'], 'Invalid ban expiry or identity cannot unblock a game account.');
    }
    taskFixture([], [[array_replace($expired, ['account_id' => 'Permanent', 'ban_days' => 0]), $expired], [['Blocked' => 1]], [$expired]]);
    taskCheck(runTaskFixture('temporal_bans') === false && count(Connection::$databases['Me_MuOnline']->committed) === 2 && Connection::$databases['Me_MuOnline']->committed[0][1] === ['Expired'] && !$GLOBALS['completedTasks'], 'An invalid entry still reports failure while allowing unrelated valid expired bans to commit.');
    taskFixture([], [[$expired], [['Blocked' => 1]], []]);
    taskCheck(runTaskFixture('temporal_bans') === true && !Connection::$databases['Me_MuOnline']->writes, 'A timer removed by a permanent ban or manual unban cannot unblock the account.');
    taskFixture([], [[$expired], [['Blocked' => 1]], [array_replace($expired, ['ban_date' => (string)time()])]]);
    taskCheck(runTaskFixture('temporal_bans') === true && !Connection::$databases['Me_MuOnline']->writes, 'A renewed timer cannot be lifted by an expired snapshot.');
    foreach([false, null] as $accountResponse) {
        taskFixture([], [[$expired], $accountResponse]);
        taskCheck(runTaskFixture('temporal_bans') === false && Connection::$databases['Me_MuOnline']->rollbacks === 1 && !Connection::$databases['Me_MuOnline']->writes, 'A failed or missing locked account read cannot lift a ban.');
    }
    taskFixture([], [[$expired], [['Blocked' => 1]], false]);
    taskCheck(runTaskFixture('temporal_bans') === false && !Connection::$databases['Me_MuOnline']->writes, 'A failed locked timer read does not appear to be a removed timer.');
    taskFixture([], [[$expired], [['Blocked' => 1]], [array_replace($expired, ['ban_days' => 0])]]);
    taskCheck(runTaskFixture('temporal_bans') === false && !Connection::$databases['Me_MuOnline']->writes, 'A current malformed timer keeps the account blocked.');

    echo "PASS: $checks isolated task checks. No real database, cache, or network changes.\n";
} finally {
    restore_error_handler();
}
