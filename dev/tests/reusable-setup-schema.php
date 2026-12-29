<?php
/** Synthetic setup-schema contracts. Never boots the installed website or opens SQL. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2).'/install/lib/SetupSchema.php';

$checks = 0;
function schemaAssert($condition, $message) {
    global $checks;
    $checks++;
    if (!$condition) throw new RuntimeException('Setup schema assertion failed: '.$message);
}
class SetupSchemaMemoryPDO {
    public $active = false;
    public function inTransaction() { return $this->active; }
}
class SetupSchemaMemoryDB {
    public $dead = false;
    public $db;
    public $tables = array();
    public $tasks = array();
    public $writes = array();
    public $reads = array();
    public $failOn = null;
    public $rollbacks = 0;
    public function __construct() { $this->db = new SetupSchemaMemoryPDO(); }
    public function transaction($operation) {
        schemaAssert(!$this->db->active, 'transaction has one owner');
        $snapshot = array($this->tables, $this->tasks, $this->writes);
        $this->db->active = true;
        try { return $operation($this); }
        catch (Throwable $error) {
            list($this->tables, $this->tasks, $this->writes) = $snapshot;
            $this->rollbacks++;
            throw $error;
        } finally { $this->db->active = false; }
    }
    public function fetchOneOrFail($sql, $params) {
        $this->reads[] = array($sql, $params);
        $table = isset($params[0]) ? preg_replace('/^dbo\./', '', $params[0]) : '';
        if (strpos($sql, 'OBJECT_ID') !== false) return array('object_id' => isset($this->tables[$table]) ? 1 : null);
        if (strpos($sql, 'COL_LENGTH') !== false) return array('column_length' => in_array($params[1], $this->tables[$table] ?? array(), true) ? 4 : null);
        throw new RuntimeException('Unexpected fake metadata query.');
    }
    public function fetchAllOrFail($sql, $params) {
        $this->reads[] = array($sql, $params);
        schemaAssert(strpos($sql, 'cron_id') !== false, 'only scheduler definitions selected');
        return $this->tasks[$params[0]] ?? array();
    }
    public function executeOrFail($sql, $params = array()) {
        schemaAssert($this->db->active, 'every schema/task write owns a transaction');
        if ($this->failOn !== null && strpos($sql, $this->failOn) !== false) throw new RuntimeException('Secret SQL driver exception must never escape.');
        $this->writes[] = array($sql, $params);
        if (strpos($sql, '(cron_name,cron_description,cron_file_run') !== false) {
            $this->tasks[$params[2]] = array(array('cron_id' => count($this->tasks) + 1, 'cron_status' => (int)$params[4], 'parameters' => $params));
            return 1;
        }
        if (strpos($sql, 'UPDATE') !== false && strpos($sql, 'cron_status=1') !== false) {
            foreach ($this->tasks as $file => $rows) foreach ($rows as $index => $row) {
                if ((int)$row['cron_id'] === (int)$params[0]) {
                    $this->tasks[$file][$index]['cron_status'] = 1;
                    $this->tasks[$file][$index]['parameters'][4] = 1;
                }
            }
            return 1;
        }
        preg_match_all('/\bCREATE\s+TABLE\s+(?:\[?dbo\]?\.)?\[?([A-Za-z_][A-Za-z0-9_]*)\]?\s*\(/i', $sql, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        foreach ($matches as $match) {
            $table = $match[1][0];
            if (isset($this->tables[$table])) continue;
            $offset = $match[0][1] + strlen($match[0][0]);
            $depth = 1; $body = ''; $quoted = false;
            for ($i = $offset; $i < strlen($sql); $i++) {
                $char = $sql[$i];
                if ($char === "'") { if ($quoted && ($sql[$i + 1] ?? '') === "'") { $body .= "''"; $i++; continue; } $quoted = !$quoted; }
                if (!$quoted && $char === '(') $depth++;
                if (!$quoted && $char === ')') { $depth--; if ($depth === 0) break; }
                $body .= $char;
            }
            $body = str_replace(array('[',']'), '', $body);
            preg_match_all('/\b([A-Za-z_][A-Za-z0-9_]*)\s+(?:int|bigint|tinyint|smallint|bit|varchar|nvarchar|char|text|decimal|datetime2?|float|varbinary|binary|money|smallmoney|numeric)\b/i', $body, $fields);
            $this->tables[$table] = $fields[1];
        }
        preg_match_all('/\bALTER TABLE\s+(?:\[?dbo\]?\.)?\[?([A-Za-z_][A-Za-z0-9_]*)\]?\s+ADD\s+\[?([A-Za-z_][A-Za-z0-9_]*)\]?\s+(?:varchar|nvarchar|int)\b/i', $sql, $alters, PREG_SET_ORDER);
        foreach ($alters as $alter) if (isset($this->tables[$alter[1]])) $this->tables[$alter[1]][] = $alter[2];
        return 1;
    }
}

$root = dirname(__DIR__, 2);
$setup = new SetupSchema($root);
$manifest = $setup->manifest();
schemaAssert(count($manifest) === 18, 'core plus all seventeen custom schemas are catalogued');
schemaAssert($setup->selectedIds(array('xsolla')) === array('core','vipshop','xsolla'), 'ordered payment dependencies');
schemaAssert($setup->selectedIds(array()) === array(), 'empty recovery selection writes nothing');
schemaAssert(count($setup->batches('core')) === 18, 'all historical core tables are bundled');
schemaAssert(in_array('gateway_txn_id', $manifest['vipshop']['columns']['ZendaWeb_VIPSHOP_ORDERS'], true), 'existing order evidence columns are verified');
schemaAssert(in_array('payload', $manifest['castle-siege']['columns']['ZendaWeb_CASTLE_SIEGE_CYCLES'], true), 'existing Castle Siege evidence columns are verified');
schemaAssert(in_array('item_binary', $manifest['commerce-core']['columns']['ZendaWeb_market_listings'], true), 'existing Commerce Core market listings evidence columns are verified');
foreach ($manifest as $id => $entry) {
    $batches = $setup->batches($id);
    schemaAssert(count($batches) >= 1, $id.' bundled source readable');
    schemaAssert(in_array($entry['connection'], array('MuOnline','Me_MuOnline','ZendaWeb'), true), $id.' owning connection explicit');
    $sql = implode("\n", $batches);
    schemaAssert(!preg_match('/^\s*GO\s*$/mi', $sql), $id.' client GO separators removed');
    schemaAssert(!preg_match('/\b(?:BEGIN|COMMIT) TRANSACTION\b/i', $sql), $id.' PHP helper owns transactions');
    schemaAssert(!preg_match('/\b(?:DROP|TRUNCATE) TABLE\b/i', $sql), $id.' tables cannot be reset');
}
$vip = implode("\n", $setup->batches('vipshop'));
schemaAssert(!preg_match('/^\s*USE\s/m', $vip), 'VIP database hardcode removed');
schemaAssert(!preg_match('/\bALTER TABLE.*CashShopData/i', $vip), 'native Ruud alteration excluded');
schemaAssert(strpos(implode("\n", $setup->batches('social')), 'DROP CONSTRAINT') !== false, 'documented social constraint upgrade retained');
schemaAssert(count(SetupSchema::splitBatches("SELECT 'start\nGO\nend';\nGO\n/* first\nGO\n*/\nSELECT 2;\nGO -- separator")) === 2, 'GO inside quotes/comments does not split');
schemaAssert(count(SetupSchema::splitBatches("SELECT [start\nGO\nend];\nGO\nSELECT 2;")) === 2, 'GO inside bracketed identifiers does not split');
foreach (array("SELECT 1;\nGO 3", "SELECT 'unfinished") as $badSql) {
    try { SetupSchema::splitBatches($badSql); schemaAssert(false, 'invalid SQL separator/quote must fail'); }
    catch (SetupSchemaException $error) { schemaAssert(true, 'invalid batch rejected'); }
}
try { $setup->selectedIds(array('../arbitrary.sql')); schemaAssert(false, 'unknown selection fails'); }
catch (SetupSchemaException $error) { schemaAssert(true, 'unknown selection rejected'); }
try { new SetupSchema($root, array('ZendaWeb_CRON' => 'unsafe]; DROP TABLE anything;--')); schemaAssert(false, 'unsafe map fails'); }
catch (SetupSchemaException $error) { schemaAssert(true, 'unsafe mapping rejected'); }
$mapped = new SetupSchema($root, array('ZendaWeb_VIPSHOP_ORDERS' => 'TEST_STORE_ORDERS', 'ZendaWeb_CRON' => 'TEST_TASKS'));
schemaAssert(strpos(implode("\n", $mapped->batches('vipshop')), '[TEST_STORE_ORDERS]') !== false, 'configured table destinations used');
schemaAssert(strpos(implode("\n", $mapped->batches('xsolla')), 'dbo.TEST_STORE_ORDERS') !== false, 'dependent foreign keys follow mapped destination');
$prefixed = new SetupSchema($root, array('ZendaWeb_VIPSHOP_ORDERS' => 'Z_WEBENGINE_VIPSHOP_ORDERS', 'ZendaWeb_XSOLLA_ORDERS' => 'Z_WEBENGINE_XSOLLA_ORDERS', 'ZendaWeb_XSOLLA_EVENTS' => 'Z_WEBENGINE_XSOLLA_EVENTS'));
schemaAssert(strpos(implode("\n", $prefixed->batches('vipshop')), '[Z_DF_VIPSHOP_STATUS]') !== false, 'prefixed store constraints cannot collide with another installation');
schemaAssert(strpos(implode("\n", $prefixed->batches('xsolla')), 'CONSTRAINT Z_PK_ZendaWeb_XSOLLA_ORDERS') !== false || strpos(implode("\n", $prefixed->batches('xsolla')), 'CONSTRAINT Z_PK_WEBENGINE_XSOLLA_ORDERS') !== false, 'prefixed Xsolla constraints match standalone installer convention');
$longTable = 'Z'.str_repeat('a', 127);
$longMapped = new SetupSchema($root, array('ZendaWeb_CREDITS_CONFIG' => $longTable));
$longSql = implode("\n", $longMapped->batches('core'));
schemaAssert(strpos($longSql, '[dbo].['.$longTable.']') !== false, 'full SQL Server identifier length accepted');
preg_match('/CONSTRAINT \[(PK_Za+)_[0-9a-f]{24}\]/', $longSql, $longConstraint);
schemaAssert(isset($longConstraint[1]) && strlen($longConstraint[1]) + 25 === 128, 'long schema constraint name shortened without collision');
$nativeMapped = new SetupSchema($root, array('_TBL_GUILD_' => 'CustomGuild', '_TBL_GUILDMEMB_' => 'CustomGuildMember'));
$nativeSql = implode("\n", $nativeMapped->batches('guilds'));
schemaAssert(strpos($nativeSql, "'dbo.CustomGuild'") !== false && strpos($nativeSql, "'dbo.CustomGuildMember'") !== false, 'selected committed native mappings replace default guild guards');
$nativeAccount = new SetupSchemaMemoryDB(); $nativeGame = new SetupSchemaMemoryDB();
$nativeGame->tables['CustomGuild'] = array('Number'); $nativeGame->tables['CustomGuildMember'] = array('Name');
$nativeResult = $nativeMapped->apply(array('Me_MuOnline' => $nativeAccount, 'MuOnline' => $nativeGame), array('guilds'));
schemaAssert($nativeResult['guilds']['success'], 'mapped guild requirements use game owning connection');
$nativeInspect = $nativeMapped->inspect(array('Me_MuOnline' => $nativeAccount, 'MuOnline' => $nativeGame), array('guilds'));
schemaAssert($nativeInspect['guilds']['native_tables']['Guild']['mapped'] === 'CustomGuild' && $nativeInspect['guilds']['native_tables']['Guild']['connection'] === 'MuOnline', 'native metadata reports actual selected mapping and connection');
$sameDatabase = new SetupSchemaMemoryDB();
$sameResults = $setup->apply(array('Me_MuOnline' => $sameDatabase, 'MuOnline' => $sameDatabase), array('vipshop'));
schemaAssert($sameResults['vipshop']['success'] && isset($sameDatabase->tables['ZendaWeb_CREDITS_CONFIG'], $sameDatabase->tables['ZendaWeb_VIPSHOP_ORDERS']), 'single database connections remain supported');

$threeDbWebsite = new SetupSchemaMemoryDB();
$threeDbAccount = new SetupSchemaMemoryDB();
$threeDbGame = new SetupSchemaMemoryDB();
$threeDbGame->tables['Guild'] = array('Number'); $threeDbGame->tables['GuildMember'] = array('Name');
$threeConnections = array('Me_MuOnline' => $threeDbAccount, 'MuOnline' => $threeDbGame, 'ZendaWeb' => $threeDbWebsite);
$threeResults = $setup->apply($threeConnections, array('core', 'vipshop', 'voteshop', 'guilds'));
schemaAssert($threeResults['core']['success'] && isset($threeDbWebsite->tables['ZendaWeb_CREDITS_CONFIG']) && !isset($threeDbAccount->tables['ZendaWeb_CREDITS_CONFIG']), 'website tables route to dedicated ZendaWeb connection in 3-DB mode');
schemaAssert(isset($threeDbWebsite->tables['ZendaWeb_VIPSHOP_ORDERS']) && !isset($threeDbGame->tables['ZendaWeb_VIPSHOP_ORDERS']), 'website tables route to ZendaWeb connection in 3-DB mode');
schemaAssert($threeResults['guilds']['success'] && isset($threeDbWebsite->tables['ZendaWeb_GUILD_SETTINGS']) && !isset($threeDbGame->tables['ZendaWeb_GUILD_SETTINGS']), 'guild tables route to dedicated ZendaWeb connection in 3-DB mode');

$account = new SetupSchemaMemoryDB(); $game = new SetupSchemaMemoryDB();
$game->tables['Guild'] = array('Number'); $game->tables['GuildMember'] = array('Name');
$connections = array('Me_MuOnline' => $account, 'MuOnline' => $game);
$inspect = $setup->inspect($connections);
schemaAssert(!$inspect['core']['ready'] && !$inspect['vipshop']['ready'], 'metadata accurately reports absent schemas');
schemaAssert(!$account->writes && !$game->writes, 'construction/inspection never writes SQL');
$results = $setup->apply($connections, array_keys($manifest));
foreach ($results as $id => $row) schemaAssert($row['success'], 'fresh '.$id.' applies with fake metadata');
schemaAssert(isset($account->tables['ZendaWeb_VOTESHOP_POINTS']) && !isset($game->tables['ZendaWeb_VOTESHOP_POINTS']), 'website points live on account database');
schemaAssert(isset($account->tables['ZendaWeb_VIPSHOP_ORDERS']) && !isset($game->tables['ZendaWeb_VIPSHOP_ORDERS']), 'store orders live on account database in 2-DB mode');
schemaAssert(!isset($game->tables['CashShopData']), 'native balance tables never created');
$account->tables['ZendaWeb_VIPSHOP_ORDERS'][] = 'existing_custom_column';
$again = $setup->apply($connections, array_keys($manifest));
foreach ($again as $id => $row) schemaAssert($row['success'], 'repeat '.$id.' remains safe');
schemaAssert($again['core']['status'] === 'exists', 'repeat core reports existing shape');
schemaAssert(in_array('existing_custom_column', $account->tables['ZendaWeb_VIPSHOP_ORDERS'], true), 'existing custom columns survive repeat');
$before = count($account->writes);
schemaAssert($setup->apply($connections, array()) === array() && count($account->writes) === $before, 'empty apply leaves state unchanged');
schemaAssert($setup->seedTasks(array(), array()) === array(), 'empty task selection requires no database');
$tasks = $setup->seedTasks($connections, array_keys($manifest));
schemaAssert(count($tasks) === 8, 'only current generic and selected feature tasks seeded');
foreach ($account->tasks as $file => $rows) {
    schemaAssert($rows[0]['parameters'][4] === 1, $file.' new task enabled');
    schemaAssert($rows[0]['cron_status'] === 1, $file.' new task reports the enabled status');
    schemaAssert($rows[0]['parameters'][6] === md5_file($root.'/includes/cron/'.$file), $file.' current source checksum');
}
$saved = $account->tasks;
$againTasks = $setup->seedTasks($connections, array_keys($manifest));
schemaAssert($account->tasks === $saved, 'repeat task seeding leaves every existing setting unchanged');
foreach ($againTasks as $row) schemaAssert($row['status'] === 'exists', 'repeat task marked existing');
// A task an earlier setup left paused starts running when the option is ticked again.
$account->tasks['rankings.php'][0]['cron_status'] = 0;
$account->tasks['rankings.php'][0]['parameters'][4] = 0;
$pausedInterval = $account->tasks['rankings.php'][0]['parameters'][3];
$enabledTasks = $setup->seedTasks($connections, array('rankings'));
schemaAssert($account->tasks['rankings.php'][0]['cron_status'] === 1, 'a paused task is enabled again');
schemaAssert($account->tasks['rankings.php'][0]['parameters'][4] === 1, 'the enabled task row carries the enabled status');
schemaAssert($account->tasks['rankings.php'][0]['parameters'][3] === $pausedInterval, 'the enabled task keeps its own interval');
schemaAssert($enabledTasks['rankings.php']['status'] === 'enabled', 'the enabled task is reported as enabled');
// A task the installer does not own keeps its own status.
$account->tasks['custom.php'] = array(array('cron_id' => 500, 'cron_status' => 0, 'parameters' => array('Custom', '', 'custom.php', '300', 0, 0, 'fixture')));
$setup->seedTasks($connections, array_keys($manifest));
schemaAssert($account->tasks['custom.php'][0]['cron_status'] === 0, 'a task the installer does not own is never enabled');
$account->tasks['rankings.php'][] = array('cron_id' => 999);
$duplicateTasks = $setup->seedTasks($connections, array('rankings'));
schemaAssert(!$duplicateTasks['rankings.php']['success'], 'duplicate task rows rejected');

$failedAccount = new SetupSchemaMemoryDB(); $failedGame = new SetupSchemaMemoryDB();
$failedAccount->failOn = 'ZendaWeb_VIPSHOP_ORDERS';
$failure = $setup->apply(array('Me_MuOnline' => $failedAccount, 'MuOnline' => $failedGame), array('xsolla','support'));
schemaAssert($failure['vipshop']['status'] === 'error' && $failure['xsolla']['status'] === 'blocked', 'failed dependency blocks payment schema');
schemaAssert($failure['support']['success'], 'independent schema can still apply');
schemaAssert($failedAccount->rollbacks === 1 && !isset($failedAccount->tables['ZendaWeb_VIPSHOP_ORDERS']), 'failed script transaction rolls back all additions');
schemaAssert(strpos($failure['vipshop']['message'], 'Secret SQL driver') === false, 'driver details never rendered');
$missingNative = $setup->apply(array('Me_MuOnline' => new SetupSchemaMemoryDB(), 'MuOnline' => new SetupSchemaMemoryDB()), array('guilds'));
schemaAssert(!$missingNative['guilds']['success'], 'missing emulator schema rejected without native writes');
$account->tables['ZendaWeb_SUPPORT_TICKETS'] = array('id');
$incompatible = $setup->apply($connections, array('support'));
schemaAssert(!$incompatible['support']['success'], 'an incompatible existing custom ledger cannot be accepted');
schemaAssert($account->tables['ZendaWeb_SUPPORT_TICKETS'] === array('id'), 'incompatible schema receives no invented columns');
$account->db->active = true;
$foreignTransaction = $setup->apply($connections, array('vipshop'));
schemaAssert(!$foreignTransaction['vipshop']['success'] && $account->db->active, 'caller-owned transaction is never committed or rolled back');
$account->db->active = false;

// Incomplete reusable distribution: preflight must fail before even creating core tables.
$temporary = sys_get_temp_dir().'/webengine-setup-schema-'.bin2hex(random_bytes(8));
mkdir($temporary.'/install/sql', 0700, true);
$ownedFiles = array();
try {
    foreach (glob($root.'/install/sql/ZendaWeb_*.sql') as $file) {
        $destination = $temporary.'/install/sql/'.basename($file);
        if (!copy($file, $destination)) throw new RuntimeException('Could not create owned fixture.');
        $ownedFiles[] = $destination;
    }
    $incomplete = new SetupSchema($temporary);
    $temporaryAccount = new SetupSchemaMemoryDB();
    try {
        $incomplete->apply(array('Me_MuOnline' => $temporaryAccount, 'MuOnline' => new SetupSchemaMemoryDB()), array('vipshop'));
        schemaAssert(false, 'missing bundle must fail');
    } catch (SetupSchemaException $error) {
        schemaAssert(!$temporaryAccount->writes, 'all sources preflight before first write');
    }
} finally {
    foreach ($ownedFiles as $file) unlink($file);
    rmdir($temporary.'/install/sql'); rmdir($temporary.'/install'); rmdir($temporary);
}
echo 'Reusable setup schema: '.$checks." synthetic assertions passed. No database connected.\n";
